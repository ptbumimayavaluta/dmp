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
     * Menampilkan Halaman Input Transaksi
     */
    public function index()
    {
        // 1. Ambil Mata Uang yang AKTIF
        $currencies = Currency::where('is_active', 1)->orderBy('code', 'asc')->get(); 
        
        // 2. Ambil Daftar Akun Bank (Untuk Dropdown Transfer)
        $bankAccounts = ChartOfAccount::where('type', 'ASSET')
                        ->where(function($q) {
                            $q->where('name', 'LIKE', '%BANK%')
                              ->orWhere('name', 'LIKE', '%BCA%')
                              ->orWhere('name', 'LIKE', '%MANDIRI%')
                              ->orWhere('name', 'LIKE', '%BNI%')
                              ->orWhere('name', 'LIKE', '%BRI%');
                        })
                        ->get();

        // --- LOGIKA SESI SHIFT (UTUH) ---
        $shiftId = session('shift_id');
        
        // Restore sesi jika hilang
        if (!$shiftId) {
            $lastShift = Shift::where('user_id', Auth::id())
                            ->where('status', 'open') 
                            ->latest('start_time')
                            ->first();

            if ($lastShift) {
                session([
                    'shift_id' => $lastShift->id,
                    'branch_id' => $lastShift->branch_id,
                    'branch_name' => $lastShift->branch->name ?? 'CABANG',
                    'selected_branch_id' => $lastShift->branch_id
                ]);
                $shiftId = $lastShift->id;
            } else {
                return redirect()->route('cashier.dashboard');
            }
        }
        // -----------------------------------------------------------------------

        // 3. Ambil Histori Transaksi Hari Ini
        $todayTransactions = Transaction::select(
                'id', 'shift_id', 'branch_id', 'no_nota', 'transaction_code', 
                'customer_name', 'customer_country', 'customer_address', 
                'customer_identity_no', 'customer_id_type', 
                'customer_type', 'representative_name', 
                'type', 'currency', 'amount_foreign', 'rate', 'total_idr', 'created_at',
                'payment_method'
            )
            ->with('branch:id,name,address') 
            ->where('shift_id', $shiftId)
            ->orderBy('created_at', 'desc')
            ->get();

        // 4. Data Pelanggan Lama (Autocomplete Lengkap)
        // [FIXED] Mengambil semua kolom & memperbaiki syntax error
        $existingCustomers = Transaction::select(
                        'customer_name', 'customer_identity_no', 'customer_id_type', 
                        'customer_address', 'customer_job', 'customer_country',
                        'customer_type', 'customer_gender', 'customer_dob', // Data Pribadi
                        'representative_name', 'representative_id_type', 'representative_id_no', // Data PIC
                        'source_of_funds', 'transaction_purpose' // Data APU-PPT
                    )
                    ->whereNotNull('customer_identity_no')
                    ->orderBy('created_at', 'desc') 
                    ->get()
                    ->unique('customer_identity_no')
                    ->values(); // Reset index array agar bersih saat jadi JSON

        $sessionData = session()->all(); 

        return view('cashier.transactions.index', compact('currencies', 'sessionData', 'todayTransactions', 'existingCustomers', 'bankAccounts'));
    }

    /**
     * Proses Simpan Transaksi
     */
    public function store(Request $request)
    {
        // 1. VALIDASI
        $rules = [
            'items' => 'required|array|min:1',
            'items.*.currency_code' => 'required|exists:currencies,code',
            'items.*.amount_foreign' => 'required|numeric|min:0.01',
            'items.*.rate' => 'required|numeric|min:1',
            'items.*.type' => 'required|in:buy,sell',
            
            'customer_name' => 'required|string',
            'customer_identity_no' => 'required|string',
            'customer_id_type' => 'required|string',
            
            // Validasi Tipe Nasabah
            'customer_type' => 'required|in:INDIVIDUAL,CORPORATE',
            'customer_dob'  => 'required|date', 
            
            'source_of_funds' => 'required|string',
            'transaction_purpose' => 'required|string',
            'payment_method' => 'required|in:CASH,TRANSFER',
            'bank_account_id' => 'required_if:payment_method,TRANSFER',
        ];

        // Validasi Tambahan: Korporasi WAJIB isi Pengurus
        if ($request->customer_type == 'CORPORATE') {
            $rules['representative_name'] = 'required|string';
            $rules['representative_id_no'] = 'required|string';
        } 
        // Validasi Tambahan: Perorangan WAJIB isi Gender
        else {
            $rules['customer_gender'] = 'required|in:L,P';
        }

        $request->validate($rules);

        // ... (LOGIKA CEK DTTOT TETAP SAMA) ...
        $cleanName = strtoupper($request->customer_name);
        try {
            $dttotMatch = DttotList::where('name', 'LIKE', '%'.$cleanName.'%')->first();
            if ($dttotMatch) {
                return back()->with('dttot_block', [
                    'name' => $cleanName,
                    'match' => $dttotMatch->name,
                    'source' => $dttotMatch->source_doc ?? 'Database Pemerintah'
                ])->withInput();
            }
        } catch (\Exception $e) { }

        $noNota = $request->no_nota ? strtoupper($request->no_nota) : 'INV-' . strtoupper(Str::random(6));

        DB::beginTransaction();
        try {
            $shiftId = session('shift_id');
            $branchId = session('branch_id');
            $userId = Auth::id();
            $totalIDRAll = 0;

            foreach ($request->items as $item) {
                $totalIDR = $item['amount_foreign'] * $item['rate'];
                $totalIDRAll += $totalIDR;

                do { $trxCode = 'TRX-' . strtoupper(Str::random(6)); } 
                while (Transaction::where('transaction_code', $trxCode)->exists());

                $transaction = Transaction::create([
                    'transaction_code' => $trxCode,
                    'branch_id' => $branchId, 
                    'user_id' => $userId,
                    'shift_id' => $shiftId,   
                    'type' => $item['type'],
                    'currency' => strtoupper($item['currency_code']), 
                    'amount_foreign' => $item['amount_foreign'],
                    'rate' => $item['rate'],
                    'total_idr' => $totalIDR,
                    'no_nota' => $noNota,
                    
                    // --- PENYIMPANAN DATA NASABAH (LENGKAP) ---
                    'customer_type' => $request->customer_type, 
                    
                    'customer_name' => strtoupper($request->customer_name),
                    'customer_identity_no' => strtoupper($request->customer_identity_no),
                    'customer_id_type' => strtoupper($request->customer_id_type),
                    
                    // Gender: Null jika Korporasi
                    'customer_gender' => $request->customer_type == 'INDIVIDUAL' ? $request->customer_gender : null,
                    'customer_dob' => $request->customer_dob,
                    
                    // Data Pengurus (PIC) - Hanya jika Korporasi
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

                AccountingService::recordTransaction($transaction);
            }

            DB::commit();
            return redirect()->route('transaction.index')
                             ->with('transaction_success', 'Transaksi Berhasil. Total: Rp ' . number_format($totalIDRAll));

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Error: ' . $e->getMessage()])->withInput();
        }
    }

    /**
     * Hapus Transaksi (Owner)
     */
    public function destroy($id)
    {
        $trx = Transaction::findOrFail($id);
        if (auth()->user()->role !== 'owner') {
             return back()->withErrors(['msg' => 'Akses Ditolak.']);
        }
        AccountingService::deleteTransactionJournal($trx->transaction_code);
        $trx->delete();
        return back()->with('success', 'Data dihapus.');
    }

    /**
     * PROSES TUTUP SHIFT (END SHIFT)
     */
    public function endShift(Request $request)
    {
        $shiftId = session('shift_id'); 
        if ($shiftId) {
            $currentShift = Shift::find($shiftId);
            if ($currentShift && $currentShift->status == 'open') {
                $startCash = $currentShift->start_cash; 
                $transactions = Transaction::where('shift_id', $currentShift->id)->where('payment_method', 'CASH')->get();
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