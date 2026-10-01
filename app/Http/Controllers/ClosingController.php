<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AccountingService;
use App\Models\Branch;
use App\Models\JournalEntry;
use App\Models\JournalItem; 
use App\Services\SnapshotService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ClosingController extends Controller
{
    /**
     * Tampilkan Halaman Tutup Buku
     */
    public function index()
    {
        $branches = Branch::all();
        // Default tampilkan bulan lalu (biasanya tutup buku dilakukan awal bulan depan)
        $defaultMonth = date('n', strtotime('last month'));
        $defaultYear = date('Y', strtotime('last month'));
        
        return view('admin.accounting.closing.index', compact('branches', 'defaultMonth', 'defaultYear'));
    }

    /**
     * Proses Tutup Buku Bulanan (Safe Mode)
     */
    public function process(Request $request)
    {
        $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year'  => 'required|integer|min:2020',
        ]);

        $month = $request->month;
        $year = $request->year;
        $branchId = $request->branch_id; 

        DB::beginTransaction();
        try {
            // 1. Bersihkan Jurnal HPP Lama jika ada
            $oldHPP = JournalEntry::whereMonth('date', $month)
                ->whereYear('date', $year)
                ->where('description', 'LIKE', '%JURNAL HPP OTOMATIS%');
            
            if ($branchId) $oldHPP->where('branch_id', $branchId);
            
            $oldHPPIds = $oldHPP->pluck('id');
            if ($oldHPPIds->count() > 0) {
                JournalItem::whereIn('journal_entry_id', $oldHPPIds)->delete();
                JournalEntry::whereIn('id', $oldHPPIds)->delete();
            }

            // 2. Bersihkan Jurnal Penyusutan Lama jika ada
            $oldDep = JournalEntry::whereMonth('date', $month)
                ->whereYear('date', $year)
                ->where('description', 'LIKE', '%PENYUSUTAN ASET%');

            if ($branchId) $oldDep->where('branch_id', $branchId);
            
            $oldDepIds = $oldDep->pluck('id');
            if ($oldDepIds->count() > 0) {
                JournalItem::whereIn('journal_entry_id', $oldDepIds)->delete();
                JournalEntry::whereIn('id', $oldDepIds)->delete();
            }

            // ===========================================
            // GENERATE ULANG PENYESUAIAN & KUNCI SALDO
            // ===========================================
            
            // 1. Simpan Snapshot Saldo Akhir Bulan (Kas, Bank, Valas)
            SnapshotService::generateMonthlySnapshot($month, $year, $branchId);

            // 2. Generate Jurnal HPP
            $hppAmount = AccountingService::generateMonthlyHPPJournal($month, $year, $branchId);

            // 3. Generate Jurnal Penyusutan
            $depAmount = AccountingService::generateMonthlyDepreciation($month, $year, $branchId);

            DB::commit();

            return back()->with('success', "Tutup Buku Periode $month/$year SELESAI!\n" .
                "Snapshot saldo akhir kas, bank, dan valas berhasil dikunci.\n" .
                "Jurnal HPP: Rp " . number_format($hppAmount) . "\n" .
                "Jurnal Penyusutan: Rp " . number_format($depAmount));

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal Tutup Buku: ' . $e->getMessage()]);
        }
    }
}