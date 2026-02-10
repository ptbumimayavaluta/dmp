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
     * MENAMPILKAN HALAMAN REKENING KORAN
     * (Tidak ada perubahan logika view, hanya menambahkan ID untuk tombol hapus nanti)
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $branchId = null;
        $isRestricted = false;

        if ($user->role == 'cashier') {
            $branchId = $user->branch_id;
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : -1;
            }
            $isRestricted = true; 
        } else {
            $branchId = $request->input('branch_id');
            $isRestricted = false; 
        }

        $branchName = 'SEMUA CABANG';
        if ($branchId && $branchId != -1) {
            $b = Branch::find($branchId);
            $branchName = $b ? $b->name : 'SEMUA CABANG';
        }

        $startDate = $request->input('start_date', date('Y-m-01')); 
        $endDate   = $request->input('end_date', date('Y-m-d'));   
        $bankId    = $request->input('bank_id'); 

        $branches = Branch::all();
        $banks = ChartOfAccount::where('type', 'ASSET')
                ->where(function($q) {
                    $q->where('name', 'LIKE', '%BANK%')
                    ->orWhere('name', 'LIKE', '%BCA%')
                    ->orWhere('name', 'LIKE', '%MANDIRI%')
                    ->orWhere('name', 'LIKE', '%BNI%')
                    ->orWhere('name', 'LIKE', '%BRI%');
                })->get();

        if (!$bankId && $banks->count() > 0) {
            $bankId = $banks->first()->id;
        }

        $history = collect([]); 
        $openingBalance = 0;
        $selectedBank = null;

        if ($bankId) {
            $selectedBank = ChartOfAccount::find($bankId);
            $coaOpen = ($branchId) ? 0 : ($selectedBank->opening_balance ?? 0);

            $qMutPast = InternalMutation::where('bank_account_id', $bankId)->where('transaction_date', '<', $startDate);
            if ($branchId && $branchId != -1) $qMutPast->where('branch_id', $branchId);
            $mutIn  = (clone $qMutPast)->where('type', 'cash_to_bank')->sum('amount');
            $mutOut = (clone $qMutPast)->where('type', 'bank_to_cash')->sum('amount');

            $qTrxPast = Transaction::where('bank_account_id', $bankId)->where('payment_method', 'TRANSFER')->where('created_at', '<', $startDate . ' 00:00:00');
            if ($branchId && $branchId != -1) $qTrxPast->where('branch_id', $branchId);
            $trxIn  = (clone $qTrxPast)->where('type', 'sell')->sum('total_idr');
            $trxOut = (clone $qTrxPast)->where('type', 'buy')->sum('total_idr');

            $openingBalance = $coaOpen + ($mutIn + $trxIn) - ($mutOut + $trxOut);

            // MUTASI MANUAL
            $qMutNow = InternalMutation::where('bank_account_id', $bankId)->whereBetween('transaction_date', [$startDate, $endDate]);
            if ($branchId && $branchId != -1) $qMutNow->where('branch_id', $branchId);

            $currentMutations = $qMutNow->orderBy('created_at', 'asc')->get()
                                ->map(function($item) {
                                    return [
                                        'id' => $item->id, // [PENTING] Butuh ID untuk hapus
                                        'date' => $item->transaction_date,
                                        'created_at' => $item->created_at,
                                        'type_label' => $item->type == 'cash_to_bank' ? 'Setor Tunai (Deposit)' : 'Tarik Tunai (Withdraw)',
                                        'description' => $item->description ?? 'Mutasi Internal',
                                        'debit' => $item->type == 'cash_to_bank' ? $item->amount : 0, 
                                        'credit' => $item->type == 'bank_to_cash' ? $item->amount : 0,
                                        'source' => 'INTERNAL' // Penanda biar muncul tombol hapus
                                    ];
                                });

            // MUTASI DARI TRANSAKSI
            $qTrxNow = Transaction::where('bank_account_id', $bankId)->where('payment_method', 'TRANSFER')->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            if ($branchId && $branchId != -1) $qTrxNow->where('branch_id', $branchId);

            $currentTrx = $qTrxNow->orderBy('created_at', 'asc')->get()
                                ->map(function($item) {
                                    return [
                                        'id' => $item->id,
                                        'date' => date('Y-m-d', strtotime($item->created_at)),
                                        'created_at' => $item->created_at,
                                        'type_label' => $item->type == 'sell' ? 'Terima Transfer (Jual Valas)' : 'Transfer Keluar (Beli Valas)',
                                        'description' => $item->customer_name . ' (' . $item->currency . ' ' . number_format($item->amount_foreign) . ')',
                                        'debit' => $item->type == 'sell' ? $item->total_idr : 0,
                                        'credit' => $item->type == 'buy' ? $item->total_idr : 0,
                                        'source' => 'TRANSACTION' // Transaksi jangan dihapus dari sini
                                    ];
                                });

            $history = $currentMutations->merge($currentTrx)->sortBy('created_at')->values();
        }

        return view('admin.accounting.mutation.index', compact(
            'branches', 'banks', 'history', 
            'openingBalance', 'startDate', 'endDate', 'bankId', 
            'selectedBank', 'branchId', 'isRestricted', 'branchName'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        $rules = [
            'date' => 'required|date',
            'type' => 'required|in:bank_to_cash,cash_to_bank',
            'bank_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:1',
        ];

        if ($user->role !== 'cashier') {
            $rules['branch_id'] = 'required|exists:branches,id';
        }

        $request->validate($rules);

        if ($user->role == 'cashier') {
            $branchId = $user->branch_id ?? $user->branches->first()->id;
            if (!$branchId) return back()->withErrors(['msg' => 'Error: Akun Anda tidak terhubung dengan cabang manapun.']);
        } else {
            $branchId = $request->branch_id;
        }

        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        if (!$kasAccount) return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) tidak ditemukan di COA.']);

        DB::beginTransaction();
        try {
            // 1. BUAT DATA MUTASI DULU
            $mutation = InternalMutation::create([
                'transaction_date' => $request->date,
                'type' => $request->type,
                'branch_id' => $branchId,
                'bank_account_id' => $request->bank_account_id,
                'amount' => $request->amount,
                'description' => $request->description,
                'user_id' => $user->id
            ]);

            // 2. BUAT JURNAL DENGAN REFERENSI PASTI (MUT-ID)
            // Ini kuncinya: Pakai ID Mutasi agar bisa dilacak & dihapus
            $refNo = 'MUT-' . str_pad($mutation->id, 6, '0', STR_PAD_LEFT);
            $bankName = ChartOfAccount::find($request->bank_account_id)->name;
            $desc = $request->description ?? ($request->type == 'bank_to_cash' 
                    ? "Tarik Tunai Bank ($bankName) ke Kas Fisik" 
                    : "Setor Tunai Kas Fisik ke Bank ($bankName)");

            // Hapus jurnal lama jika ada (Jaga-jaga duplikat)
            $oldJournal = JournalEntry::where('reference_no', $refNo)->first();
            if ($oldJournal) {
                JournalItem::where('journal_entry_id', $oldJournal->id)->delete();
                $oldJournal->delete();
            }

            $journal = JournalEntry::create([
                'branch_id' => $branchId,
                'reference_no' => $refNo, // <-- SUDAH AMAN SEKARANG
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
            return back()->with('success', 'Mutasi Berhasil Disimpan & Dijurnal!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal menyimpan: ' . $e->getMessage()]);
        }
    }

    /**
     * [BARU] FITUR HAPUS MUTASI
     * Menghapus Data Mutasi + Jurnal Terkait secara Otomatis
     */
    public function destroy($id)
    {
        $mutation = InternalMutation::findOrFail($id);

        // Hanya Owner/Admin yang boleh hapus (Opsional)
        // if (Auth::user()->role == 'cashier') return back()->withErrors(['msg' => 'Akses Ditolak.']);

        // 1. HAPUS JURNAL TERKAIT
        $refNo = 'MUT-' . str_pad($mutation->id, 6, '0', STR_PAD_LEFT);
        $journal = JournalEntry::where('reference_no', $refNo)->first();

        if ($journal) {
            JournalItem::where('journal_entry_id', $journal->id)->delete();
            $journal->delete();
        }

        // 2. HAPUS MUTASI
        $mutation->delete();

        return back()->with('success', 'Data Mutasi & Jurnal berhasil dihapus.');
    }
}