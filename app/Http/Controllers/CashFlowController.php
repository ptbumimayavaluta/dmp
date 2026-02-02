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
        // 1. ATURAN AKSES (SECURITY)
        $user = Auth::user();
        
        // Default filter tanggal: Bulan Ini
        $startDate = $request->start_date ?? date('Y-m-01');
        $endDate   = $request->end_date ?? date('Y-m-t');
        
        // Logika Branch ID:
        // Jika KASIR -> Paksa kunci ke cabang dia sendiri.
        // Jika ADMIN/OWNER -> Boleh pilih cabang dari dropdown (request).
        if ($user->role == 'cashier') {
            $branchId = $user->branch_id;
        } else {
            $branchId = $request->branch_id; 
        }

        // 2. CARI ID AKUN "KAS KASIR" (1-1002)
        // Pastikan kode akun ini ada di database chart_of_accounts Anda
        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        
        if (!$kasAccount) {
            return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) belum dibuat di Master COA.']);
        }

        // 3. HITUNG SALDO AWAL (Saldo sebelum Start Date)
        // Rumus: Total Debit - Total Kredit (sebelum tanggal filter)
        $saldoAwalQuery = JournalItem::where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $branchId) {
                $q->where('date', '<', $startDate);
                if ($branchId) $q->where('branch_id', $branchId);
            });

        $saldoAwal = $saldoAwalQuery->sum('debit') - $saldoAwalQuery->sum('credit');

        // 4. AMBIL MUTASI DATA (Antara Start Date s/d End Date)
        $mutasi = JournalItem::with(['journalEntry', 'journalEntry.branch'])
            ->where('account_id', $kasAccount->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate, $branchId) {
                $q->whereBetween('date', [$startDate, $endDate]);
                if ($branchId) $q->where('branch_id', $branchId);
            })
            // Join tabel jurnal header untuk ambil info tanggal & deskripsi
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->select(
                'journal_items.*', 
                'journal_entries.date as trx_date', 
                'journal_entries.description as trx_desc', 
                'journal_entries.reference_no as trx_ref'
            )
            // Urutkan berdasarkan Tanggal & ID agar runut
            ->orderBy('trx_date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->get();

        // 5. HITUNG RUNNING BALANCE (Saldo Berjalan)
        $data = [];
        $currentBalance = $saldoAwal;
        
        // Variabel Ringkasan Atas
        $totalMasuk = 0;
        $totalKeluar = 0;

        foreach ($mutasi as $item) {
            // Debit = Uang Masuk (Modal, Jual Valas)
            // Kredit = Uang Keluar (Beli Valas, Biaya, Setor ke Vault)
            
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
            'startDate', 'endDate', 'branchId'
        ));
    }
}