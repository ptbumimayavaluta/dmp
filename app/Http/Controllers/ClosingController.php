<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AccountingService;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;

class ClosingController extends Controller
{
    /**
     * Tampilkan Halaman Tutup Buku
     */
    public function index()
    {
        $branches = Branch::all();
        return view('admin.accounting.closing.index', compact('branches'));
    }

    /**
     * Proses Tutup Buku Bulanan
     */
    public function process(Request $request)
    {
        $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year'  => 'required|integer|min:2020',
        ]);

        $month = $request->month;
        $year = $request->year;
        // Jika Admin pilih cabang tertentu, atau null untuk semua (Global Closing)
        $branchId = $request->branch_id; 

        DB::beginTransaction();
        try {
            // 1. Generate Jurnal HPP (Agar Stok di Neraca Berkurang)
            $hppAmount = AccountingService::generateMonthlyHPPJournal($month, $year, $branchId);

            // 2. Generate Jurnal Penyusutan (Agar Aset di Neraca Menyusut)
            $depAmount = AccountingService::generateMonthlyDepreciation($month, $year, $branchId);

            DB::commit();

            return back()->with('success', "Tutup Buku Periode $month/$year Berhasil! \n" .
                "Jurnal HPP: Rp " . number_format($hppAmount) . "\n" .
                "Jurnal Penyusutan: Rp " . number_format($depAmount));

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal Tutup Buku: ' . $e->getMessage()]);
        }
    }
}