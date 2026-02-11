<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FixedAsset;
use App\Models\AssetDepreciation;
use App\Models\Branch;
use App\Models\JournalEntry; 
use App\Models\JournalItem;  
use App\Services\AccountingService; 
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AssetController extends Controller
{
    public function index()
    {
        $assets = FixedAsset::with('depreciations')->orderBy('purchase_date', 'desc')->get();
        $branches = Branch::all();
        return view('admin.accounting.assets.index', compact('assets', 'branches'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'purchase_date' => 'required|date',
            'purchase_cost' => 'required|numeric|min:0',
            'useful_life_months' => 'required|integer|min:1',
            'residual_value' => 'nullable|numeric|min:0',
            'branch_id' => 'required|exists:branches,id', // Validasi tambahan
        ]);

        DB::beginTransaction();
        try {
            // 1. Simpan Data Aset Header
            $asset = FixedAsset::create([
                'name' => strtoupper($request->name),
                'serial_number' => $request->serial_number,
                'purchase_date' => $request->purchase_date,
                'purchase_cost' => $request->purchase_cost,
                'useful_life_months' => $request->useful_life_months,
                'residual_value' => $request->residual_value ?? 0,
                'book_value' => $request->purchase_cost, 
                'branch_id' => $request->branch_id,
                'status' => 'ACTIVE'
            ]);

            // 2. Hitung Penyusutan (Straight Line)
            $depreciableAmount = $asset->purchase_cost - $asset->residual_value;
            // Gunakan pembulatan 2 desimal agar rapi
            $monthlyDepreciation = round($depreciableAmount / $asset->useful_life_months, 2);

            // 3. [OPTIMASI SQL] Generate Array untuk Bulk Insert
            // Daripada insert 60x ke database, kita tumpuk di array lalu insert 1x
            $schedule = [];
            $currentDate = Carbon::parse($asset->purchase_date);

            for ($i = 1; $i <= $asset->useful_life_months; $i++) {
                // Clone tanggal agar tidak bergeser referensinya
                $depDate = $currentDate->copy()->addMonths($i)->endOfMonth();

                $schedule[] = [
                    'fixed_asset_id' => $asset->id,
                    'date' => $depDate->format('Y-m-d'), // Format string untuk SQL
                    'amount' => $monthlyDepreciation,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // Eksekusi Bulk Insert (Sangat Cepat)
            if (count($schedule) > 0) {
                // Pecah jadi chunk 500 baris jaga-jaga kalau aset umurnya 100 tahun
                foreach (array_chunk($schedule, 500) as $chunk) {
                    AssetDepreciation::insert($chunk);
                }
            }

            // 4. Auto Jurnal
            if (class_exists(AccountingService::class)) {
                AccountingService::recordAssetPurchase($asset);
            }

            DB::commit();
            return back()->with('success', 'Aset Berhasil Disimpan & Dijurnalkan ke Neraca!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal menyimpan aset: ' . $e->getMessage()]);
        }
    }

    public function destroy($id)
    {
        $asset = FixedAsset::findOrFail($id);

        // Hapus Jurnal Terkait (Reference: AST-ID)
        $refNo = 'AST-' . str_pad($asset->id, 6, '0', STR_PAD_LEFT);
        
        $journal = JournalEntry::where('reference_no', $refNo)->first();
        if ($journal) {
            JournalItem::where('journal_entry_id', $journal->id)->delete();
            $journal->delete();
        }

        $asset->delete(); 
        
        return back()->with('success', 'Data Aset & Jurnal Akuntansi Berhasil Dihapus.');
    }
}