<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AccountingService;
use App\Models\Branch;
use App\Models\JournalEntry; // Tambahkan ini
use App\Models\JournalItem;  // Tambahkan ini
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
            // [FIXED] BERSIHKAN DULU JURNAL TUTUP BUKU LAMA (RE-CLOSING)
            // Agar tidak double jika admin menekan tombol 2x
            // Kita cari jurnal dengan deskripsi khas Closing
            
            // 1. Hapus Jurnal HPP Lama
            $oldHPP = JournalEntry::whereMonth('date', $month)
                ->whereYear('date', $year)
                ->where('description', 'LIKE', '%JURNAL HPP OTOMATIS%');
            
            if ($branchId) $oldHPP->where('branch_id', $branchId);
            
            $oldHPPIds = $oldHPP->pluck('id');
            if ($oldHPPIds->count() > 0) {
                JournalItem::whereIn('journal_entry_id', $oldHPPIds)->delete();
                JournalEntry::whereIn('id', $oldHPPIds)->delete();
            }

            // 2. Hapus Jurnal Penyusutan Lama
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
            // BARU GENERATE YANG BARU
            // ===========================================
            
            // 1. Generate Jurnal HPP
            $hppAmount = AccountingService::generateMonthlyHPPJournal($month, $year, $branchId);

            // 2. Generate Jurnal Penyusutan
            $depAmount = AccountingService::generateMonthlyDepreciation($month, $year, $branchId);

            DB::commit();

            return back()->with('success', "Tutup Buku Periode $month/$year SELESAI! \n" .
                "Data lama (jika ada) telah diperbarui. \n" .
                "Jurnal HPP: Rp " . number_format($hppAmount) . "\n" .
                "Jurnal Penyusutan: Rp " . number_format($depAmount));

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal Tutup Buku: ' . $e->getMessage()]);
        }
    }
}