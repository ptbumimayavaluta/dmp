<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\Currency;
use App\Models\Shift;          
use App\Models\DttotList;
use App\Models\Expense;
use App\Models\ChartOfAccount; 
use App\Services\AccountingService; 
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionController extends Controller
{
    /**
     * ========================================================
     * 1. API PENCARIAN NASABAH (Dipakai oleh CS & Kasir)
     * ========================================================
     */
    public function searchCustomers(Request $request)
    {
        $keyword = $request->input('q');
        if (strlen($keyword) < 2) return response()->json([]);

        $customers = Transaction::select(
                        'customer_name', 'customer_identity_no', 'customer_id_type', 
                        'customer_address', 'customer_job', 'customer_country',
                        'customer_type', 'customer_gender', 'customer_dob',
                        'representative_name', 'representative_id_type', 'representative_id_no',
                        'source_of_funds', 'transaction_purpose'
                    )
                    ->whereNotNull('customer_identity_no')
                    ->where(function($q) use ($keyword) {
                        $q->where('customer_name', 'LIKE', "%{$keyword}%")
                          ->orWhere('customer_identity_no', 'LIKE', "%{$keyword}%");
                    })
                    ->orderBy('created_at', 'desc') 
                    ->limit(20) 
                    ->get()
                    ->unique('customer_identity_no')
                    ->values();

        return response()->json($customers);
    }

    /**
     * ========================================================
     * 2. [CS] HALAMAN FORM INPUT NASABAH 
     * ========================================================
     */
    public function createPending()
    {
        if (!session('branch_id')) {
            return redirect()->route('cashier.dashboard')->with('error', 'Silakan pilih lokasi kerja Anda terlebih dahulu!');
        }

        date_default_timezone_set('Asia/Makassar');
        $currencies = Currency::where('is_active', 1)->orderBy('code', 'asc')->get(); 
        $bankAccounts = ChartOfAccount::where('type', 'ASSET')
                        ->where(function($q) {
                            $q->where('name', 'LIKE', '%BANK%')->orWhere('name', 'LIKE', '%BCA%')->orWhere('name', 'LIKE', '%MANDIRI%')->orWhere('name', 'LIKE', '%BNI%')->orWhere('name', 'LIKE', '%BRI%');
                        })->get();

        // Ambil riwayat ketikan CS hari ini untuk dipantau
        $todayTransactions = Transaction::select('id', 'status', 'no_nota', 'customer_name', 'currency', 'amount_foreign', 'total_idr', 'created_at')
            ->where('user_id', Auth::id())
            ->whereDate('created_at', date('Y-m-d'))
            ->orderBy('id', 'desc') 
            ->get();

        $existingCustomers = []; 
        $sessionData = session()->all(); 

        return view('cashier.transactions.index', compact('currencies', 'sessionData', 'todayTransactions', 'existingCustomers', 'bankAccounts'));
    }

    /**
     * ========================================================
     * 3. [CS] PROSES SIMPAN KE ANTREAN (PENDING)
     * ========================================================
     */
    public function storePending(Request $request)
    {
        date_default_timezone_set('Asia/Makassar');

        $rules = [
            'items' => 'required|array|min:1',
            'items.*.currency_code' => 'required|exists:currencies,code',
            'items.*.amount_foreign' => 'required|numeric|min:0.01',
            'items.*.rate' => 'required|numeric|min:1',
            'items.*.type' => 'required|in:buy,sell',
            'customer_name' => 'required|string',
            'customer_identity_no' => 'required|string',
            'customer_id_type' => 'required|string',
            'customer_type' => 'required|in:INDIVIDUAL,CORPORATE',
            'source_of_funds' => 'required|string',
            'transaction_purpose' => 'required|string',
            'payment_method' => 'required|in:CASH,TRANSFER',
            'bank_account_id' => 'required_if:payment_method,TRANSFER',
        ];

        if ($request->customer_type == 'CORPORATE') {
            $rules['representative_name'] = 'required|string';
            $rules['representative_id_no'] = 'required|string';
        } else {
            $rules['customer_gender'] = 'required|in:L,P';
        }
        $request->validate($rules);

        // Cek Teroris (DTTOT)
        $cleanName = strtoupper($request->customer_name);
        try {
            $dttotMatch = DttotList::where('name', 'LIKE', '%'.$cleanName.'%')->first();
            if ($dttotMatch) {
                return back()->with('dttot_block', ['name' => $cleanName, 'match' => $dttotMatch->name]);
            }
        } catch (\Exception $e) { }

        $customDate = $request->transaction_date ? $request->transaction_date . ' ' . date('H:i:s') : date('Y-m-d H:i:s');

        DB::beginTransaction();
        try {
            $userId = Auth::id();
            $branchId = session('branch_id');
            if (!$branchId) {
                return redirect()->route('cashier.dashboard')->with('error', 'Sesi hilang. Silakan pilih cabang kembali.');
            }
            $transactionType = strtoupper($request->items[0]['type'] == 'buy' ? 'IN' : 'OUT');
            $prefix = sprintf("%02d.%s-", $branchId, $transactionType);
            $lastTransaction = Transaction::where('no_nota', 'LIKE', $prefix . '%')
                                          ->orderBy('no_nota', 'desc')
                                          ->lockForUpdate()
                                          ->first();
            
            if ($lastTransaction) {
                $lastNumber = intval(substr($lastTransaction->no_nota, -6));
                $nextNumber = $lastNumber + 1;
            } else {
                $nextNumber = 1;
            }
            $noNota = $prefix . sprintf("%06d", $nextNumber);

            foreach ($request->items as $item) {
                $totalIDR = $item['amount_foreign'] * $item['rate'];
                do { $trxCode = 'TRX-' . strtoupper(Str::random(6)); } 
                while (Transaction::where('transaction_code', $trxCode)->exists());

                $transaction = Transaction::create([
                    'transaction_code' => $trxCode,
                    'branch_id' => $branchId, 
                    'user_id' => $userId, 
                    'shift_id' => null, 
                    'status' => 'pending', 
                    'type' => $item['type'],
                    'currency' => strtoupper($item['currency_code']), 
                    'amount_foreign' => $item['amount_foreign'],
                    'rate' => $item['rate'],
                    'total_idr' => $totalIDR,
                    'no_nota' => $noNota,
                    'customer_type' => $request->customer_type, 
                    'customer_name' => strtoupper($request->customer_name),
                    'customer_identity_no' => strtoupper($request->customer_identity_no),
                    'customer_id_type' => strtoupper($request->customer_id_type),
                    'customer_gender' => $request->customer_type == 'INDIVIDUAL' ? $request->customer_gender : null,
                    'customer_dob' => $request->customer_dob ? \Carbon\Carbon::createFromFormat('d-m-Y', $request->customer_dob)->format('Y-m-d') : null,
                    'representative_name' => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_name) : null,
                    'representative_id_type' => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_id_type) : null,
                    'representative_id_no' => $request->customer_type == 'CORPORATE' ? strtoupper($request->representative_id_no) : null,
                    'customer_address' => strtoupper($request->customer_address),
                    'customer_job' => strtoupper($request->customer_job),
                    'customer_country' => strtoupper($request->customer_country),
                    'source_of_funds' => strtoupper($request->source_of_funds),
                    'transaction_purpose' => strtoupper($request->transaction_purpose),
                    'payment_method' => $request->payment_method,
                    'bank_account_id' => ($request->payment_method == 'TRANSFER') ? $request->bank_account_id : null,
                ]);
                
                // HARD UPDATE (Pengunci Waktu & Status)
                DB::table('transactions')->where('id', $transaction->id)->update([
                    'created_at' => $customDate,
                    'status' => 'pending' 
                ]);
            }

            DB::commit();
            return back()->with('success', 'Data berhasil dikirim ke Antrean Kasir!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Error: ' . $e->getMessage()])->withInput();
        }
    }

    /**
     * ========================================================
     * 4. [KASIR] HALAMAN LAYAR ANTREAN
     * ========================================================
     */
    public function queue()
    {
        date_default_timezone_set('Asia/Makassar');
        $shiftId = session('shift_id');
        
        if (!$shiftId) {
            $lastShift = Shift::where('user_id', Auth::id())->where('status', 'open')->latest('start_time')->first();
            if ($lastShift) {
                session([
                    'shift_id' => $lastShift->id,
                    'branch_id' => $lastShift->branch_id,
                    'branch_name' => $lastShift->branch->name ?? 'CABANG'
                ]);
                $shiftId = $lastShift->id;
            } else {
                return redirect()->route('cashier.dashboard');
            }
        }

        // Tampilkan antrean sesuai cabang kasir
        $pendingTransactions = Transaction::with('user:id,name') 
            ->where('branch_id', session('branch_id'))
            ->where('status', 'pending')
            ->orderBy('created_at', 'asc')
            ->get()
            ->groupBy('no_nota');

        // Histori kasir hari ini (Yang sudah DONE)
        $todayTransactions = Transaction::with('branch:id,name,address', 'user:id,name')
            ->where('shift_id', $shiftId)
            ->where('status', 'done')
            ->orderBy('id', 'desc')
            ->get();

        return view('cashier.transactions.queue', compact('pendingTransactions', 'todayTransactions'));
    }

    /**
     * ========================================================
     * 5. [KASIR] EKSEKUSI ACC (KUNCI MUTASI HARIAN)
     * ========================================================
     */
    public function processQueue($no_nota)
    {
        date_default_timezone_set('Asia/Makassar');
        
        $activeShift = Shift::where('user_id', Auth::id())->where('branch_id', session('branch_id'))->where('status', 'open')->latest('id')->first();
        if (!$activeShift) {
            return back()->with('error', 'Shift Kasir belum dibuka!');
        }

        DB::beginTransaction();
        try {
            $transactions = Transaction::where('no_nota', $no_nota)->where('status', 'pending')->get();
            if ($transactions->isEmpty()) {
                return back()->with('error', 'Transaksi tidak ditemukan atau sudah dieksekusi.');
            }

            foreach($transactions as $trx) {
                // 1. HARD UPDATE: Paksa Database menyimpan Shift Kasir & Status Done
                DB::table('transactions')->where('id', $trx->id)->update([
                    'status' => 'done',
                    'shift_id' => $activeShift->id,
                    'updated_at' => now(),
                ]);

                // 2. [KUNCI RAHASIA LAMA BAPAK]: REFRESH MODEL!
                // Menarik kembali data dari Database agar wujudnya 100% up-to-date (Done & Shift masuk)
                $freshTrx = Transaction::find($trx->id);

                // 3. SEKARANG BARU TEMBAKKAN KE AKUNTANSI & MUTASI
                AccountingService::recordTransaction($freshTrx);
            }

            DB::commit();
            return back()->with('transaction_success', 'Transaksi Berhasil & Masuk Mutasi! Struk siap dicetak.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal mengeksekusi: ' . $e->getMessage());
        }
    }

    /**
     * ========================================================
     * 6. FUNGSI BAWAAN LAINNYA (Tutup Shift & Hapus)
     * ========================================================
     */
    public function destroy($id)
    {
        $trx = Transaction::findOrFail($id);
        
        // 1. JIKA MASIH DI ANTREAN KASIR (PENDING)
        // Sapu bersih semua valas yang ada di dalam nota tersebut
        if ($trx->status === 'pending') {
            $nota = $trx->no_nota;
            
            Transaction::where('no_nota', $nota)
                       ->where('status', 'pending')
                       ->delete();
            
            return back()->with('success', "Seluruh rincian valas untuk Nota $nota berhasil ditolak dan dihapus dari antrean.");
        }

        // 2. JIKA STATUS SUDAH DONE (Dihapus normal oleh Owner/Admin)
        if (class_exists('App\Services\AccountingService')) {
            AccountingService::deleteTransactionJournal($trx->transaction_code);
        }
        $trx->delete();
        
        return back()->with('success', 'Data transaksi berhasil dihapus.');
    }

    public function endShift(Request $request)
    {
        $shiftId = session('shift_id'); 
        if ($shiftId) {
            $currentShift = Shift::find($shiftId);
            if ($currentShift && $currentShift->status == 'open') {
                $startCash = $currentShift->start_cash; 
                $transactions = Transaction::where('shift_id', $currentShift->id)->where('status', 'done')->where('payment_method', 'CASH')->get();
                $cashIn  = $transactions->where('type', 'sell')->sum('total_idr');
                $cashOut = $transactions->where('type', 'buy')->sum('total_idr');
                
                $expenses = 0;
                if (class_exists('App\Models\Expense')) {
                     $expenses = \App\Models\Expense::where('branch_id', $currentShift->branch_id)
                                ->whereBetween('created_at', [$currentShift->start_time, now()])
                                ->sum('amount');
                }
                $expectedCash = $startCash + $cashIn - $cashOut - $expenses;
                $currentShift->update([
                    'end_time' => now(),
                    'expected_cash' => $expectedCash, 
                    'actual_cash' => $expectedCash,   
                    'status' => 'closed'              
                ]);
            }
            session()->forget(['shift_id', 'branch_id', 'branch_name', 'selected_branch_id']);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('success', 'Shift ditutup.');
    }
}