<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\JournalItem;
use App\Models\ChartOfAccount;
use App\Models\Branch;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CashFlowController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        
        // 1. FILTER TANGGAL (HARIAN)
        // Default hari ini jika tidak ada input
        $filterDate = $request->input('date', date('Y-m-d'));
        
        // 2. LOGIKA HAK AKSES CABANG
        $branchId = null;
        $branchName = 'SEMUA CABANG';
        $isRestricted = false;

        if ($user->role == 'cashier') {
            // KASIR: Wajib Lock ke Cabangnya
            $branchId = $user->branch_id;
            
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : -1;
            }
            
            $isRestricted = true; // Kunci View
            
            $b = Branch::find($branchId);
            $branchName = $b ? $b->name : 'TIDAK ADA CABANG';

        } else {
            // ADMIN/OWNER: Ambil dari Input Filter
            $branchId = $request->input('branch_id');
            $isRestricted = false; // Buka Dropdown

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

        // 4. HITUNG SALDO AWAL (Opening Balance)
        // Saldo Awal = Total Masuk - Total Keluar (SEBELUM tanggal filter)
        // [OPTIMIZED] Menggunakan DB::raw sum agar ringan
        $saldoAwal = JournalItem::where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($filterDate, $branchId) {
                $q->whereDate('date', '<', $filterDate); // Sebelum hari ini
                if ($branchId && $branchId != -1) $q->where('branch_id', $branchId);
            })
            ->sum(DB::raw('debit - credit'));

        // 5. AMBIL MUTASI (HANYA TANGGAL TERPILIH)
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