<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\JournalItem;
use App\Models\ChartOfAccount;
use App\Models\Branch;
use App\Models\Transaction;      // Tambahan Wajib
use App\Models\Expense;          // Tambahan Wajib
use App\Models\InitialCapital;   // Tambahan Wajib
use App\Models\InternalMutation; // Tambahan Wajib
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CashFlowController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        
        // 1. FILTER TANGGAL (HARIAN)
        $filterDate = $request->input('date', date('Y-m-d'));
        
        // 2. LOGIKA HAK AKSES CABANG
        $branchId = null;
        $branchName = 'SEMUA CABANG';
        $isRestricted = false;

        if ($user->role == 'cashier') {
            $branchId = $user->branch_id;
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : -1;
            }
            $isRestricted = true; 
            $b = Branch::find($branchId);
            $branchName = $b ? $b->name : 'TIDAK ADA CABANG';
        } else {
            $branchId = $request->input('branch_id');
            $isRestricted = false; 
            if ($branchId) {
                $b = Branch::find($branchId);
                $branchName = $b ? $b->name : '-';
            }
        }

        // 3. CARI AKUN KAS (1-1002)
        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        if (!$kasAccount) {
            return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) tidak ditemukan di COA.']);
        }

        // ==================================================================================
        // 4. HITUNG SALDO AWAL (MENGGUNAKAN LOGIKA MUTATION CONTROLLER AGAR TIDAK MINUS)
        // ==================================================================================
        
        // Tentukan daftar cabang yang akan dihitung
        if ($branchId && $branchId != -1) {
            $targetBranchIds = [$branchId];
        } else {
            $targetBranchIds = Branch::pluck('id')->toArray();
        }

        $saldoAwal = 0;

        foreach ($targetBranchIds as $bId) {
            // A. Cari Modal Awal Terakhir sebelum/pada tanggal filter
            $lastCap = InitialCapital::where('branch_id', $bId)
                        ->whereDate('date', '<', $filterDate) // Sebelum hari ini
                        ->orderBy('date', 'desc')
                        ->first();
            
            // Jika ada modal awal, start dari situ. Jika tidak, start dari 0 (atau 2000-01-01)
            $startCash = $lastCap ? $lastCap->amount : 0;
            $dateCheckpoint = $lastCap ? $lastCap->date : '2000-01-01';

            // B. Hitung Pergerakan Uang dari Tanggal Modal s/d Kemarin (Sebelum Filter Date)
            
            // 1. Transaksi Tunai (Jual = Masuk, Beli = Keluar)
            $cashIn = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCheckpoint . ' 00:00:00')
                        ->where('created_at', '<', $filterDate . ' 00:00:00') 
                        ->where('payment_method', 'CASH')
                        ->where('type', 'sell')->sum('total_idr');

            $cashOut = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCheckpoint . ' 00:00:00')
                        ->where('created_at', '<', $filterDate . ' 00:00:00')
                        ->where('payment_method', 'CASH')
                        ->where('type', 'buy')->sum('total_idr');

            // 2. Biaya Operasional (Keluar)
            $expenses = Expense::where('branch_id', $bId)
                        ->where('date', '>=', $dateCheckpoint)
                        ->where('date', '<', $filterDate)
                        ->sum('amount');

            // 3. Mutasi Internal (Tarik Bank = Masuk, Setor Bank = Keluar)
            $qMut = InternalMutation::where('branch_id', $bId)
                        ->where('transaction_date', '>=', $dateCheckpoint)
                        ->where('transaction_date', '<', $filterDate);
            
            $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
            $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

            // C. Total Saldo Awal Cabang Ini
            $branchStartBalance = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank;
            
            // Akumulasi ke Total Global
            $saldoAwal += $branchStartBalance;
        }

        // ==================================================================================
        // 5. AMBIL MUTASI HARI INI (TETAP PAKAI JURNAL AGAR DETAILNYA LENGKAP)
        // ==================================================================================
        $mutasi = JournalItem::with(['journalEntry'])
            ->where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($filterDate, $branchId) {
                $q->whereDate('date', $filterDate); // Hanya hari ini
                if ($branchId && $branchId != -1) $q->where('branch_id', $branchId);
            })
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->select(
                'journal_items.*', 
                'journal_entries.date as trx_date', 
                'journal_entries.description as trx_desc', 
                'journal_entries.reference_no as trx_ref',
                'journal_entries.created_at as entry_created_at'
            )
            ->orderBy('entry_created_at', 'asc') // Urutkan berdasarkan jam input
            ->get();

        // 6. SUSUN DATA (Running Balance)
        $data = [];
        $currentBalance = $saldoAwal;

        foreach ($mutasi as $item) {
            $masuk = $item->debit;
            $keluar = $item->credit;

            $currentBalance += ($masuk - $keluar);

            $data[] = [
                'time' => date('H:i', strtotime($item->entry_created_at)), // Ambil jam saja
                'ref'  => $item->trx_ref,
                'desc' => $item->trx_desc,
                'in'   => $masuk,
                'out'  => $keluar,
                'balance' => $currentBalance
            ];
        }

        // List cabang untuk dropdown Admin
        $branches = Branch::all();

        return view('admin.reports.cashflow', compact(
            'data', 'saldoAwal', 'currentBalance', 
            'filterDate', 'branchId', 'branchName', 
            'isRestricted', 'branches'
        ));
    }
}