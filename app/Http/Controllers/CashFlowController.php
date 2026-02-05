<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\JournalItem;
use App\Models\ChartOfAccount;
use App\Models\Branch;
use Illuminate\Support\Facades\Auth;

class CashFlowController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        
        // 1. FILTER TANGGAL
        $startDate = $request->start_date ?? date('Y-m-01');
        $endDate   = $request->end_date ?? date('Y-m-t');
        
        // 2. LOGIKA KEAMANAN CABANG (ANTI BOCOR)
        // Kasir WAJIB punya branch_id. Jika null, jangan tampilkan semua, tapi tampilkan kosong.
        
        if ($user->role == 'cashier') {
            // A. Cek kolom branch_id di tabel users (jika ada)
            $branchId = $user->branch_id;

            // B. Jika kosong, Cek tabel relasi (user_branches)
            // Ini biasanya terjadi jika assign cabang pakai fitur Multi-Cabang di Admin
            if (!$branchId) {
                // Ambil cabang pertama yang ditugaskan ke user ini
                $firstBranch = $user->branches->first();
                if ($firstBranch) {
                    $branchId = $firstBranch->id;
                }
            }

            // C. PENGAMAN TERAKHIR: 
            // Jika masih tidak ketemu cabangnya, isi dengan -1 (ID palsu) 
            // agar query tidak mereturn "Semua Data", melainkan "Data Kosong".
            if (!$branchId) {
                $branchId = -1; 
            }

        } else {
            // Untuk Admin/Owner, bebas pilih dari request
            $branchId = $request->branch_id; 
        }

        // [TAMPILAN] Ambil Nama Cabang untuk Judul Laporan
        $branchName = 'SEMUA CABANG (GABUNGAN)';
        if ($branchId && $branchId != -1) {
            $branch = Branch::find($branchId);
            if ($branch) {
                $branchName = $branch->name;
            }
        } elseif ($branchId == -1) {
            $branchName = 'TIDAK ADA AKSES CABANG';
        }

        // 3. CARI ID AKUN "KAS KASIR" (1-1002)
        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        if (!$kasAccount) {
            return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) belum dibuat di Master COA.']);
        }

        // 4. HITUNG SALDO AWAL
        // Query akan memaksa filter 'branch_id' jika user adalah kasir
        $saldoAwalQuery = JournalItem::where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $branchId) {
                $q->where('date', '<', $startDate);
                
                // Filter Wajib
                if ($branchId) $q->where('branch_id', $branchId);
            });

        $saldoAwal = $saldoAwalQuery->sum('debit') - $saldoAwalQuery->sum('credit');

        // 5. AMBIL MUTASI DATA
        $mutasi = JournalItem::with(['journalEntry', 'journalEntry.branch'])
            ->where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate, $branchId) {
                $q->whereBetween('date', [$startDate, $endDate]);
                
                // Filter Wajib
                if ($branchId) $q->where('branch_id', $branchId);
            })
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->select(
                'journal_items.*', 
                'journal_entries.date as trx_date', 
                'journal_entries.description as trx_desc', 
                'journal_entries.reference_no as trx_ref'
            )
            ->orderBy('trx_date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->get();

        // 6. HITUNG RUNNING BALANCE
        $data = [];
        $currentBalance = $saldoAwal;
        $totalMasuk = 0;
        $totalKeluar = 0;

        foreach ($mutasi as $item) {
            $masuk = $item->debit;
            $keluar = $item->credit;

            $currentBalance += ($masuk - $keluar);
            $totalMasuk += $masuk;
            $totalKeluar += $keluar;

            $data[] = [
                'date' => $item->trx_date,
                'ref'  => $item->trx_ref,
                'desc' => $item->trx_desc,
                'in'   => $masuk,
                'out'  => $keluar,
                'balance' => $currentBalance
            ];
        }

        return view('admin.reports.cashflow', compact(
            'data', 'saldoAwal', 'currentBalance', 
            'totalMasuk', 'totalKeluar', 
            'startDate', 'endDate', 'branchId', 'branchName'
        ));
    }
}