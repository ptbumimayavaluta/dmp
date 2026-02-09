<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\InternalMutation;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\Transaction; 
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class InternalMutationController extends Controller
{
    /**
     * MENAMPILKAN HALAMAN REKENING KORAN (HISTORY GABUNGAN)
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        // 1. FILTER CABANG (Role Based Access Control)
        if ($user->role == 'cashier') {
            // Jika Kasir: KUNCI ke cabang dia sendiri
            $branchId = $user->branch_id ?? $user->branches->first()->id ?? 0;
            $isRestricted = true; // Flag untuk view (tanda terkunci)
        } else {
            // Jika Admin/Owner: Ambil dari Filter Request (Bisa Null = Semua Cabang)
            $branchId = $request->input('branch_id');
            $isRestricted = false;
        }

        // 2. Filter Tanggal & Bank
        $startDate = $request->input('start_date', date('Y-m-01')); 
        $endDate   = $request->input('end_date', date('Y-m-d'));   
        $bankId    = $request->input('bank_id'); 

        // 3. Ambil Data Pendukung
        $branches = Branch::all();
        $banks = ChartOfAccount::where('type', 'ASSET')
                ->where(function($q) {
                    $q->where('name', 'LIKE', '%BANK%')
                    ->orWhere('name', 'LIKE', '%BCA%')
                    ->orWhere('name', 'LIKE', '%MANDIRI%')
                    ->orWhere('name', 'LIKE', '%BNI%')
                    ->orWhere('name', 'LIKE', '%BRI%');
                })->get();

        // Default Bank (Jika belum pilih, ambil pertama)
        if (!$bankId && $banks->count() > 0) {
            $bankId = $banks->first()->id;
        }

        $history = collect([]); 
        $openingBalance = 0;
        $selectedBank = null;

        if ($bankId) {
            $selectedBank = ChartOfAccount::find($bankId);
            
            // ==========================================================
            // A. HITUNG SALDO AWAL (Opening Balance)
            // ==========================================================
            // Catatan: Jika difilter per cabang, maka Saldo Awal adalah 
            // "Kontribusi Cabang Tersebut" terhadap Bank ini sebelum tanggal Start.
            
            // 1. Saldo Awal Manual (Hanya dihitung jika TIDAK filter cabang spesifik, atau logic khusus)
            // Namun agar konsisten, biasanya Opening Balance COA itu Global. 
            // Jika filter cabang aktif, Opening Balance COA biasanya diabaikan atau dianggap 0 
            // karena kita ingin melihat pergerakan murni cabang itu.
            $coaOpen = ($branchId) ? 0 : ($selectedBank->opening_balance ?? 0);

            // 2. Mutasi Internal Terdahulu (< StartDate)
            $qMutPast = InternalMutation::where('bank_account_id', $bankId)
                            ->where('transaction_date', '<', $startDate);
            if ($branchId) $qMutPast->where('branch_id', $branchId); // Filter Cabang
            
            $pastMutations = $qMutPast->get();
            $mutIn  = $pastMutations->where('type', 'cash_to_bank')->sum('amount');
            $mutOut = $pastMutations->where('type', 'bank_to_cash')->sum('amount');

            // 3. Transaksi Nasabah Terdahulu (< StartDate)
            $qTrxPast = Transaction::where('bank_account_id', $bankId)
                        ->where('payment_method', 'TRANSFER')
                        ->where('created_at', '<', $startDate . ' 00:00:00');
            if ($branchId) $qTrxPast->where('branch_id', $branchId); // Filter Cabang

            $pastTrx = $qTrxPast->get();
            $trxIn  = $pastTrx->where('type', 'sell')->sum('total_idr');
            $trxOut = $pastTrx->where('type', 'buy')->sum('total_idr');

            // Total Saldo Awal
            $openingBalance = $coaOpen + ($mutIn + $trxIn) - ($mutOut + $trxOut);

            // ==========================================================
            // B. AMBIL DATA PERIODE INI
            // ==========================================================
            
            // Sumber 1: Mutasi Internal
            $qMutNow = InternalMutation::where('bank_account_id', $bankId)
                                ->whereBetween('transaction_date', [$startDate, $endDate]);
            if ($branchId) $qMutNow->where('branch_id', $branchId); // Filter Cabang

            $currentMutations = $qMutNow->get()
                                ->map(function($item) {
                                    return [
                                        'date' => $item->transaction_date,
                                        'created_at' => $item->created_at,
                                        'type_label' => $item->type == 'cash_to_bank' ? 'Setor Tunai (Deposit)' : 'Tarik Tunai (Withdraw)',
                                        'description' => $item->description ?? 'Mutasi Internal',
                                        'debit' => $item->type == 'cash_to_bank' ? $item->amount : 0, 
                                        'credit' => $item->type == 'bank_to_cash' ? $item->amount : 0,
                                        'source' => 'INTERNAL'
                                    ];
                                });

            // Sumber 2: Transaksi Nasabah
            $qTrxNow = Transaction::where('bank_account_id', $bankId)
                                ->where('payment_method', 'TRANSFER')
                                ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            if ($branchId) $qTrxNow->where('branch_id', $branchId); // Filter Cabang

            $currentTrx = $qTrxNow->get()
                                ->map(function($item) {
                                    return [
                                        'date' => date('Y-m-d', strtotime($item->created_at)),
                                        'created_at' => $item->created_at,
                                        'type_label' => $item->type == 'sell' ? 'Terima Transfer (Jual Valas)' : 'Transfer Keluar (Beli Valas)',
                                        'description' => $item->customer_name . ' (' . $item->currency . ' ' . number_format($item->amount_foreign) . ')',
                                        'debit' => $item->type == 'sell' ? $item->total_idr : 0,
                                        'credit' => $item->type == 'buy' ? $item->total_idr : 0,
                                        'source' => 'TRANSACTION'
                                    ];
                                });

            $history = $currentMutations->merge($currentTrx)->sortBy('created_at')->values();
        }

        return view('admin.accounting.mutation.index', compact(
            'branches', 'banks', 'history', 
            'openingBalance', 'startDate', 'endDate', 'bankId', 
            'selectedBank', 'branchId', 'isRestricted'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        // VALIDASI DASAR
        $rules = [
            'date' => 'required|date',
            'type' => 'required|in:bank_to_cash,cash_to_bank',
            'bank_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:1',
        ];

        // Jika Admin/Owner, wajib pilih cabang. Jika Kasir, cabang otomatis.
        if ($user->role !== 'cashier') {
            $rules['branch_id'] = 'required|exists:branches,id';
        }

        $request->validate($rules);

        // TENTUKAN BRANCH ID
        if ($user->role == 'cashier') {
            // Paksa pakai cabang kasir yang sedang login
            $branchId = $user->branch_id ?? $user->branches->first()->id;
            if (!$branchId) {
                return back()->withErrors(['msg' => 'Error: Akun Anda tidak terhubung dengan cabang manapun.']);
            }
        } else {
            $branchId = $request->branch_id;
        }

        // Cek Akun Kas Fisik
        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        if (!$kasAccount) {
            return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) tidak ditemukan di COA.']);
        }

        DB::beginTransaction();
        try {
            // A. Simpan Mutasi
            InternalMutation::create([
                'transaction_date' => $request->date,
                'type' => $request->type,
                'branch_id' => $branchId, // Pakai yang sudah ditentukan
                'bank_account_id' => $request->bank_account_id,
                'amount' => $request->amount,
                'description' => $request->description,
                'user_id' => $user->id
            ]);

            // B. Jurnal Akuntansi
            $bankName = ChartOfAccount::find($request->bank_account_id)->name;
            $desc = $request->description ?? ($request->type == 'bank_to_cash' 
                    ? "Tarik Tunai Bank ($bankName) ke Kas Fisik" 
                    : "Setor Tunai Kas Fisik ke Bank ($bankName)");

            $journal = JournalEntry::create([
                'branch_id' => $branchId,
                'reference_no' => 'MUT-' . time(),
                'date' => $request->date,
                'description' => $desc,
                'user_id' => $user->id,
            ]);

            if ($request->type == 'bank_to_cash') {
                $debitAcc = $kasAccount->id;
                $creditAcc = $request->bank_account_id;
            } else {
                $debitAcc = $request->bank_account_id;
                $creditAcc = $kasAccount->id;
            }

            JournalItem::create(['journal_entry_id' => $journal->id, 'account_id' => $debitAcc, 'debit' => $request->amount, 'credit' => 0]);
            JournalItem::create(['journal_entry_id' => $journal->id, 'account_id' => $creditAcc, 'debit' => 0, 'credit' => $request->amount]);

            DB::commit();
            return back()->with('success', 'Mutasi Berhasil Disimpan!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal menyimpan: ' . $e->getMessage()]);
        }
    }
}