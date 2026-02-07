<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\Branch;
use App\Models\User;
use App\Models\Currency;       
use App\Models\ChartOfAccount; 
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\AccountingService;

class MenuController extends Controller
{
    /**
     * 1. INDEX: MENAMPILKAN DATA NASABAH
     */
    public function nasabah(Request $request)
    {
        $user = Auth::user();
        
        // Setup Filter
        $startDate  = $request->input('start_date', date('Y-m-d'));
        $endDate    = $request->input('end_date', date('Y-m-d'));
        $search     = $request->input('search');
        $sort       = $request->input('sort', 'latest'); 
        $branchId   = $request->input('branch_id');
        $userId     = $request->input('user_id');

        // Query Utama
        $query = Transaction::query()
            ->with(['branch:id,name', 'user:id,name']) 
            ->select(
                'id', 'transaction_code', 'branch_id', 'user_id', 'created_at',
                'no_nota', 'type', 'currency', 'amount_foreign', 'rate', 'total_idr',
                'payment_method', 'bank_account_id',
                
                // --- [PERBAIKAN DISINI] ---
                // Menambahkan kolom Tipe & Pengurus agar terbaca di View
                'customer_type',          // <--- WAJIB ADA
                'representative_name',    // <--- WAJIB ADA (PIC)
                'representative_id_type', 
                'representative_id_no',   
                
                // Data Nasabah Lama
                'customer_name', 'customer_gender', 'customer_dob', 
                'customer_identity_no', 'customer_id_type', 
                'customer_address', 'customer_country', 'customer_job',
                'source_of_funds', 'transaction_purpose'
            );

        // Filter Role
        if ($user->role === 'owner') {
            $query->when($branchId, fn($q) => $q->where('branch_id', $branchId));
            $query->when($userId, fn($q) => $q->where('user_id', $userId));
        } elseif ($user->role === 'admin') {
             $query->when($branchId, fn($q) => $q->where('branch_id', $branchId));
        } else {
            // 1. Ambil semua ID Cabang yang dimiliki Kasir ini
            $myBranchIds = $user->branches->pluck('id')->toArray();

            // 2. Cek apakah ada cabang yang sedang aktif di SESSION (Lagi kerja dimana?)
            $activeBranchId = session('branch_id');

            // 3. Terapkan Filter
            if ($activeBranchId && in_array($activeBranchId, $myBranchIds)) {
                // Prioritas 1: Tampilkan data cabang tempat dia sedang login/kerja sekarang
                $query->where('branch_id', $activeBranchId);
            } else {
                // Prioritas 2: Jika tidak ada sesi aktif, tampilkan SEMUA cabang miliknya
                $query->whereIn('branch_id', $myBranchIds);
            }
        }

        // Filter Tanggal
        if ($request->has('filter_submit') || $request->has('export')) {
            $query->whereDate('created_at', '>=', $startDate)
                  ->whereDate('created_at', '<=', $endDate);
        } else {
            $query->whereDate('created_at', date('Y-m-d'));
        }

        // Filter Search
        $query->when($search, function($q) use ($search) {
            $q->where(function($sub) use ($search) {
                $sub->where('customer_name', 'LIKE', "%{$search}%")
                    ->orWhere('customer_identity_no', 'LIKE', "%{$search}%")
                    ->orWhere('no_nota', 'LIKE', "%{$search}%")
                    ->orWhere('representative_name', 'LIKE', "%{$search}%"); // Tambah cari nama PIC
            });
        });

        // Sortir
        if ($sort == 'oldest') {
            $query->orderBy('created_at', 'asc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        // === EXPORT POINT ===
        if ($request->has('export')) {
            return $this->processExport($query, $request->export);
        }

        // Paginasi View
        $transactions = $query->paginate(20)->withQueryString();
        $branches = Branch::select('id', 'name')->get();
        $activeCashiers = [];
        if ($user->role === 'owner' || $user->role === 'admin') {
            $activeCashiers = User::where('role', '!=', 'owner')->select('id', 'name')->get();
        }

        return view('admin.customers.index', compact(
            'transactions', 'branches', 'activeCashiers',
            'startDate', 'endDate', 'search', 'sort', 'branchId', 'userId'
        ));
    }

    /**
     * 2. HALAMAN EDIT
     */
    public function edit($id)
    {
        if (auth()->user()->role !== 'owner') {
            return back()->with('error', 'Akses Ditolak.');
        }
        $transaction = Transaction::findOrFail($id);
        $currencies = Currency::where('is_active', 1)->get();
        $bankAccounts = ChartOfAccount::where('type', 'ASSET')->where('name', 'LIKE', '%BANK%')->get();

        return view('admin.customers.edit', compact('transaction', 'currencies', 'bankAccounts'));
    }

    /**
     * 3. UPDATE TRANSAKSI
     */
    public function update(Request $request, $id)
    {
        if (auth()->user()->role !== 'owner') {
            return back()->with('error', 'Akses Ditolak.');
        }

        $trx = Transaction::findOrFail($id);
        
        // Validasi
        $rules = [
            'created_at'    => 'required|date', // <--- Validasi Tanggal Wajib Ada
            'no_nota'       => 'required|string', 
            'customer_name' => 'required|string',
            'amount_foreign'=> 'required|numeric|min:0',
            'rate'          => 'required|numeric|min:1',
            'currency'      => 'required|exists:currencies,code',
            'customer_type' => 'required|in:INDIVIDUAL,CORPORATE',
            'customer_dob'  => 'nullable|date',

        ];

        // Validasi Korporasi
        if ($request->customer_type == 'CORPORATE') {
            $rules['representative_name'] = 'required|string';
            $rules['representative_id_no'] = 'required|string';
        }

        $request->validate($rules);

        DB::beginTransaction();
        try {
            $newTotalIDR = $request->amount_foreign * $request->rate;

            // 1. UPDATE DATA BIASA (Pakai fill agar rapi)
            $trx->fill([
                'no_nota'             => strtoupper($request->no_nota),
                
                // Data Utama & Tipe
                'customer_type'       => $request->customer_type, 
                'customer_name'       => strtoupper($request->customer_name),
                'customer_identity_no'=> strtoupper($request->customer_identity_no),
                'customer_id_type'    => strtoupper($request->customer_id_type),
                'customer_gender'     => $request->customer_type == 'INDIVIDUAL' ? $request->customer_gender : null,
                'customer_dob'        => $request->customer_dob,
                
                // Data PIC (Pengurus)
                'representative_name'    => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_name) : null,
                'representative_id_type' => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_id_type) : null,
                'representative_id_no'   => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_id_no) : null,

                'customer_address'    => strtoupper($request->customer_address),
                'customer_country'    => strtoupper($request->customer_country),
                'customer_job'        => strtoupper($request->customer_job),
                'source_of_funds'     => strtoupper($request->source_of_funds),
                'transaction_purpose' => strtoupper($request->transaction_purpose),
                'currency'            => $request->currency,
                'amount_foreign'      => $request->amount_foreign,
                'rate'                => $request->rate,
                'total_idr'           => $newTotalIDR,
                'payment_method'      => $request->payment_method,
                'bank_account_id'     => ($request->payment_method == 'TRANSFER') ? $request->bank_account_id : null,
                'type'                => $request->type
            ]);

            // 2. PAKSA UPDATE TANGGAL (KUNCI RAHASIANYA DISINI)
            // Kita set manual properti created_at agar tidak diblokir oleh Laravel
            $trx->created_at = $request->created_at;

            // 3. SIMPAN KE DATABASE
            $trx->save();

            // Reset Jurnal Akuntansi dengan Data & Tanggal Baru
            AccountingService::deleteTransactionJournal($trx->transaction_code);
            AccountingService::recordTransaction($trx);

            DB::commit();
            return redirect()->route('nasabah.index')->with('success', 'Data & Tanggal berhasil diperbarui.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal update: ' . $e->getMessage());
        }
    }

    /**
     * 4. HAPUS DATA
     */
    public function destroy($id)
    {
        if (auth()->user()->role !== 'owner') {
             return back()->with('error', 'Akses Ditolak.');
        }
        $transaction = Transaction::findOrFail($id);
        AccountingService::deleteTransactionJournal($transaction->transaction_code);
        $transaction->delete();
        return back()->with('success', 'Data dihapus permanen.');
    }

    /**
     * 5. EXPORT (CSV LENGKAP)
     */
    private function processExport($query, $type)
    {
        $data = $query->orderBy('created_at', 'desc')->get();

        if ($type == 'pdf') {
            return view('admin.customers.print_nasabah', compact('data'));
        }

        if ($type == 'excel') {
            $fileName = 'Data_Nasabah_' . date('d-m-Y_His') . '.csv';
            $headers = [
                "Content-type" => "text/csv",
                "Content-Disposition" => "attachment; filename=$fileName",
                "Pragma" => "no-cache",
                "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
                "Expires" => "0"
            ];

            // HEADER LENGKAP
            $columns = [
                'Tanggal', 'Jam', 'No Nota', 'Tipe Nasabah', 'Nama Nasabah/Korporasi', 'Nama Pengurus (PIC)',
                'Tipe ID', 'No ID', 'Gender', 'Tgl Lahir/Pendirian', 'Alamat', 'Pekerjaan', 'Negara', 
                'Sumber Dana', 'Tujuan', 'Tipe', 'Valas', 'Jumlah', 'Rate', 'Total IDR', 'Kasir'
            ];

            $callback = function() use($data, $columns) {
                $file = fopen('php://output', 'w');
                fputcsv($file, $columns);

                foreach ($data as $row) {
                    fputcsv($file, [
                        $row->created_at->format('d/m/Y'),
                        $row->created_at->format('H:i'),
                        $row->no_nota,
                        $row->customer_type == 'CORPORATE' ? 'KORPORASI' : 'PERORANGAN', // Tipe
                        $row->customer_name,
                        $row->representative_name ?? '-', // PIC
                        $row->customer_id_type,
                        "'".$row->customer_identity_no,
                        $row->customer_gender,
                        $row->customer_dob,
                        $row->customer_address,
                        $row->customer_job,
                        $row->customer_country,
                        $row->source_of_funds,
                        $row->transaction_purpose,
                        strtoupper($row->type),
                        $row->currency,
                        $row->amount_foreign,
                        $row->rate,
                        $row->total_idr,
                        $row->user->name ?? '-'
                    ]);
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }
    }

    /**
     * 6. KYC
     */
    public function kyc(Request $request) 
    {
        $month = $request->input('month', date('m')); 
        $year = $request->input('year', date('Y'));
        
        $kycData = Transaction::select(
                        'customer_name', 'customer_identity_no', 'customer_country', 
                        'customer_address', 'customer_job',
                        DB::raw('COUNT(*) as freq'), 
                        DB::raw('SUM(total_idr) as total_volume')
                    )
                    ->whereMonth('created_at', $month)
                    ->whereYear('created_at', $year)
                    ->whereNotNull('customer_name')
                    ->groupBy('customer_name', 'customer_identity_no', 'customer_country', 'customer_address', 'customer_job')
                    ->orderByDesc('total_volume') 
                    ->get();

        $kycData->map(function ($row) {
            $riskLevel = 'LOW'; $riskColor = 'green'; $action = 'Wajar';
            if ($row->total_volume >= 100000000 || $row->freq >= 10) {
                $riskLevel = 'HIGH'; $riskColor = 'red'; $action = 'Lapor LTKT';
            } elseif ($row->total_volume >= 50000000 || $row->freq >= 5) {
                $riskLevel = 'MEDIUM'; $riskColor = 'yellow'; $action = 'Pantau';
            }
            $row->risk_level = $riskLevel; $row->risk_color = $riskColor; $row->action = $action;
            return $row;
        });

        return view('admin.customers.kyc', compact('month', 'year', 'kycData'));
    }

    /**
     * 7. PRINT STRUK ULANG (THERMAL) - [BARU]
     */
    public function printStruk($id)
    {
        // Hanya Owner dan Admin yang boleh reprint dari menu ini
        if (!in_array(auth()->user()->role, ['owner', 'admin'])) {
            abort(403);
        }

        $transaction = Transaction::with(['branch', 'user'])->findOrFail($id);
        
        return view('admin.customers.print_struk', compact('transaction'));
    }
}