<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Expense;         
use App\Models\InitialCapital;
use App\Models\EquityMutation;
use App\Models\ChartOfAccount;
use App\Models\JournalItem;
use App\Models\User; 
use App\Services\AccountingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{

    // =======================================================================
    // BAGIAN 2: BIAYA OPERASIONAL (OPTIMIZED)
    // =======================================================================

    public function biayaOperasional(Request $request) {
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));
        $date = $request->input('date', date('Y-m-d'));
        
        $user = Auth::user();
        
        // LOGIKA PENENTUAN CABANG UNTUK VIEW
        if ($user->role === 'admin' || $user->role === 'owner') {
            // Admin/Owner: Bisa pilih cabang dari filter, atau null (Semua)
            $branchId = $request->input('branch_id'); 
        } else {
            // Kasir: Wajib ikut sesi login saat ini
            $branchId = session('branch_id');
            
            // Fallback: Jika sesi belum set (misal baru login), ambil cabang pertama
            if (!$branchId) {
                $branchId = $user->branches->first()->id ?? null;
            }
        }

        $query = Expense::whereMonth('date', $month)->whereYear('date', $year);
        
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        
        // OPTIMASI: Select kolom spesifik saja + Relasi Branch agar nama cabang muncul
        $expenses = $query->with('branch:id,name') // Tambahkan ini agar tidak error saat admin lihat tabel
                          ->select('id', 'branch_id', 'name', 'amount', 'date', 'category', 'description')
                          ->orderBy('date', 'desc')
                          ->get();
                          
        // Hitung total
        $total = $query->sum('amount'); 
        
        return view('admin.reports.operational_cost', compact('expenses', 'month', 'year', 'date', 'total'));
    }

    /**
     * SIMPAN BIAYA (Create) - [BAGIAN YANG DIPERBAIKI]
     */
    public function biayaStore(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'name' => 'required|string|max:255',
            'category' => 'required|string',
            'amount' => 'required|numeric|min:1',
        ]);

        $user = Auth::user();
        $branchId = null;

        // 1. LOGIKA CABANG YANG LEBIH CERDAS
        if ($user->role === 'admin' || $user->role === 'owner') {
            // Admin wajib kirim branch_id dari form
            $branchId = $request->branch_id;
        } else {
            // Kasir mengambil dari SESI LOGIN (Active Branch)
            $branchId = session('branch_id');
            
            // Fallback darurat jika sesi hilang: Ambil cabang pertama milik user
            if (!$branchId) {
                $branchId = $user->branches->first()->id ?? null;
            }
        }

        // 2. VALIDASI AKHIR (Mencegah Error Constraint)
        if (!$branchId) {
            return back()->with('error', 'Gagal: Lokasi Cabang tidak terdeteksi. Silakan Login Ulang atau Pilih Cabang.');
        }

        // 3. SIMPAN
        $expense = Expense::create([
            'branch_id' => $branchId,
            'created_by' => $user->id,
            'date' => $request->date,
            'name' => strtoupper($request->name),
            'category' => $request->category,
            'amount' => $request->amount,
            'description' => $request->description ?? ($request->name . ' (' . $request->category . ')'),
        ]);

        // Auto Jurnal
        AccountingService::recordExpense($expense);

        return back()->with('success', 'Biaya Operasional berhasil disimpan di Cabang Aktif.');
    }

    /**
     * UPDATE BIAYA (Edit)
     */
    public function biayaUpdate(Request $request, $id)
    {
        $expense = Expense::findOrFail($id);
        
        // Proteksi: Kasir hanya boleh edit data cabangnya sendiri
        if (Auth::user()->role == 'cashier' && $expense->branch_id != session('branch_id')) {
            return back()->with('error', 'Akses Ditolak: Data ini milik cabang lain.');
        }
        
        $request->validate([
            'date' => 'required|date',
            'name' => 'required|string',
            'amount' => 'required|numeric',
        ]);

        $expense->update([
            'date' => $request->date,
            'name' => strtoupper($request->name),
            'category' => $request->category,
            'amount' => $request->amount,
            'description' => $request->name . ' (' . $request->category . ')', 
        ]);

        // Update Jurnal
        AccountingService::updateExpenseJournal($expense);

        return back()->with('success', 'Data Biaya berhasil diperbarui.');
    }

    /**
     * HAPUS BIAYA (Delete)
     */
    public function biayaDestroy($id)
    {
        $expense = Expense::findOrFail($id);

        // Proteksi: Kasir hanya boleh hapus data cabangnya sendiri
        if (Auth::user()->role == 'cashier' && $expense->branch_id != session('branch_id')) {
            return back()->with('error', 'Akses Ditolak: Data ini milik cabang lain.');
        }

        // Hapus Jurnal Dulu
        AccountingService::deleteExpenseJournal($expense->id); 
        
        $expense->delete();

        return back()->with('success', 'Biaya Operasional dihapus.');
    }

    // =======================================================================
    // BAGIAN 3: LAPORAN KEUANGAN (OPTIMIZED AGGREGATION)
    // =======================================================================

    /**
     * 3. LABA RUGI (PROFIT & LOSS) - OPTIMIZED
     */
    public function labaRugi(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        
        $user = Auth::user();
        $branches = Branch::select('id', 'name')->get(); 
        
        $branchId = ($user->role === 'admin' || $user->role === 'owner') 
                    ? $request->input('branch_id') 
                    : ($user->branches->first()->id ?? null);
        
        // 1. Hitung Penjualan & Pembelian (LANGSUNG SUM DI SQL)
        $qTrx = Transaction::whereMonth('created_at', $month)->whereYear('created_at', $year);
        if($branchId) $qTrx->where('branch_id', $branchId);
        
        $totalPenjualan = (clone $qTrx)->where('type', 'sell')->sum('total_idr');
        $totalPembelian = (clone $qTrx)->where('type', 'buy')->sum('total_idr');
        
        // 2. Hitung Beban (Aggregat per Kategori)
        $expenses = Expense::select('category', DB::raw('SUM(amount) as total'))
                        ->whereMonth('date', $month)
                        ->whereYear('date', $year)
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->groupBy('category')
                        ->get();
        $totalBeban = $expenses->sum('total');

        // 3. Hitung Valuasi Stok untuk HPP
        $startDate = "$year-$month-01";
        $lastCapital = InitialCapital::whereDate('date', '<=', $startDate)
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->orderBy('date', 'desc')->first();
        
        $checkpointDate = $lastCapital ? $lastCapital->date : '2000-01-01';
        $checkpointStocks = ($lastCapital && $lastCapital->forex_stocks) ? $lastCapital->forex_stocks : [];
        
        $gapData = [];
        if ($startDate > $checkpointDate) {
            $gapStats = Transaction::select('currency', 'type', DB::raw('SUM(amount_foreign) as qty'), DB::raw('SUM(total_idr) as idr'))
                ->whereDate('created_at', '>', $checkpointDate)
                ->whereDate('created_at', '<', $startDate)
                ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                ->groupBy('currency', 'type')
                ->get();
            
            foreach($gapStats as $g) { $gapData[$g->currency][$g->type] = $g; }
        }

        $monthStatsData = [];
        $monthStats = Transaction::select('currency', 'type', DB::raw('SUM(amount_foreign) as qty'), DB::raw('SUM(total_idr) as idr'))
                ->whereMonth('created_at', $month)
                ->whereYear('created_at', $year)
                ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                ->groupBy('currency', 'type')
                ->get();
        
        foreach($monthStats as $m) { $monthStatsData[$m->currency][$m->type] = $m; }

        $valuasiAwalBulan = 0; 
        $nilaiStokAkhir = 0;
        $currencies = Currency::where('is_active', 1)->get();
        
        foreach($currencies as $curr){
            $code = $curr->code;
            $stockData = $checkpointStocks[$code] ?? ['qty' => 0, 'rate' => 0];
            $qtyAwal = $stockData['qty']; 
            $rateModal = $stockData['rate'];
            
            // A. Rollover (Gap)
            if (isset($gapData[$code])) {
                $gapBuyQty = $gapData[$code]['buy']->qty ?? 0;
                $gapBuyIdr = $gapData[$code]['buy']->idr ?? 0;
                $gapSellQty = $gapData[$code]['sell']->qty ?? 0;
                
                if ($gapBuyQty > 0) $rateModal = (($qtyAwal * $rateModal) + $gapBuyIdr) / ($qtyAwal + $gapBuyQty);
                $qtyAwal = $qtyAwal + $gapBuyQty - $gapSellQty;
            }
            $valuasiAwalBulan += ($qtyAwal * $rateModal);

            // B. Bulan Ini
            $beliQty = $monthStatsData[$code]['buy']->qty ?? 0;
            $beliIdr = $monthStatsData[$code]['buy']->idr ?? 0;
            $jualQty = $monthStatsData[$code]['sell']->qty ?? 0;
            
            $qtyAkhir = $qtyAwal + $beliQty - $jualQty;
            
            $avgRate = $rateModal;
            if ($beliQty > 0) $avgRate = (($qtyAwal * $rateModal) + $beliIdr) / ($qtyAwal + $beliQty);
            
            $nilaiStokAkhir += ($qtyAkhir * $avgRate);
        }

        $hpp = $valuasiAwalBulan + $totalPembelian - $nilaiStokAkhir;
        $grossProfit = $totalPenjualan - $hpp;
        $netProfit = $grossProfit - $totalBeban;

        $revenues = collect([]); 
        
        return view('admin.reports.profit_loss', compact(
            'month', 'year', 'branches', 
            'totalPenjualan', 'totalPembelian', 'totalBeban', 
            'valuasiAwalBulan', 'nilaiStokAkhir', 'grossProfit', 'netProfit',
            'expenses', 'revenues'
        ));
    }

    /**
     * 4. NERACA (BALANCE SHEET) - FIXED OPENING BALANCE
     */
   public function neraca(Request $request)
    {
        $year = $request->input('year', date('Y'));
        $date = \Carbon\Carbon::createFromDate($year, 12, 31)->endOfDay(); 

        $accounts = ChartOfAccount::whereIn('type', ['ASSET', 'LIABILITY', 'EQUITY'])
            ->withSum(['journalItems as debit_total' => function($q) use ($date) {
                $q->whereHas('journalEntry', fn($je) => $je->whereDate('date', '<=', $date));
            }], 'debit')
            ->withSum(['journalItems as credit_total' => function($q) use ($date) {
                $q->whereHas('journalEntry', fn($je) => $je->whereDate('date', '<=', $date));
            }], 'credit')
            ->get();

        $assets = $accounts->where('type', 'ASSET');
        $totalAssets = 0;
        foreach ($assets as $acc) {
            $debit = $acc->debit_total ?? 0;
            $credit = $acc->credit_total ?? 0;
            
            // [FIXED] Tambahkan Saldo Awal (Opening Balance)
            if ($acc->normal_balance == 'DEBIT') {
                $acc->balance = ($acc->opening_balance + $debit) - $credit;
            } else { 
                // Kontra Aset (misal Akumulasi Penyusutan), saldo normal kredit
                $acc->balance = ($acc->opening_balance + $credit - $debit) * -1; 
            }
            $totalAssets += $acc->balance;
        }

        $liabilities = $accounts->where('type', 'LIABILITY');
        $totalLiabilities = 0;
        foreach ($liabilities as $acc) {
            $debit = $acc->debit_total ?? 0;
            $credit = $acc->credit_total ?? 0;
            
            // [FIXED] Hutang Normal = Kredit
            $acc->balance = ($acc->opening_balance + $credit) - $debit;
            $totalLiabilities += $acc->balance;
        }

        $equities = $accounts->where('type', 'EQUITY');
        $totalEquity = 0;
        foreach ($equities as $acc) {
            $debit = $acc->debit_total ?? 0;
            $credit = $acc->credit_total ?? 0;
            
            // [FIXED] Modal Normal = Kredit
            $acc->balance = ($acc->opening_balance + $credit) - $debit;
            $totalEquity += $acc->balance;
        }

        // Laba Ditahan (Current Earnings)
        $revenueTotal = JournalItem::whereHas('chartOfAccount', fn($q) => $q->where('type', 'REVENUE'))
                        ->whereHas('journalEntry', fn($q) => $q->whereDate('date', '<=', $date))
                        ->sum(DB::raw('credit - debit'));
                        
        $expenseTotal = JournalItem::whereHas('chartOfAccount', fn($q) => $q->where('type', 'EXPENSE'))
                        ->whereHas('journalEntry', fn($q) => $q->whereDate('date', '<=', $date))
                        ->sum(DB::raw('debit - credit'));

        $currentEarnings = $revenueTotal - $expenseTotal;
        $totalPasiva = $totalLiabilities + $totalEquity + $currentEarnings;

        return view('admin.reports.balance_sheet', compact(
            'year', 'date', 
            'assets', 'totalAssets', 
            'liabilities', 'totalLiabilities', 
            'equities', 'totalEquity', 
            'currentEarnings', 'totalPasiva'
        ));
    }

   /**
     * 5. LAPORAN PERUBAHAN MODAL (EKUITAS)
     */
    public function ekuitas(Request $request) 
    {
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));
        
        $lastCapital = InitialCapital::orderBy('date', 'desc')->first();
        $modalAwal = $lastCapital ? $lastCapital->amount : 0;

        $startDate = "$year-$month-01";
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
        
        $revenue = JournalItem::whereHas('chartOfAccount', fn($q)=>$q->where('type','REVENUE'))
                    ->whereHas('journalEntry', fn($q)=>$q->whereBetween('date', [$startDate, $endDate]))
                    ->sum(DB::raw('credit - debit'));
                    
        $expense = JournalItem::whereHas('chartOfAccount', fn($q)=>$q->where('type','EXPENSE'))
                    ->whereHas('journalEntry', fn($q)=>$q->whereBetween('date', [$startDate, $endDate]))
                    ->sum(DB::raw('debit - credit'));

        $labaBersihBulanIni = $revenue - $expense;

        $mutations = EquityMutation::whereMonth('date', $month)->whereYear('date', $year)->get();
        $totalSetor = $mutations->where('type', 'SETOR_MODAL')->sum('amount');
        $totalPrive = $mutations->where('type', 'PRIVE')->sum('amount');

        $modalAkhir = $modalAwal + $labaBersihBulanIni + $totalSetor - $totalPrive;
        
        return view('admin.reports.equity', compact(
            'mutations', 'month', 'year', 
            'modalAwal', 'labaBersihBulanIni', 
            'totalSetor', 'totalPrive', 'modalAkhir'
        ));
    }

    public function ekuitasStore(Request $request) {
        $request->validate([
            'date' => 'required|date',
            'type' => 'required',
            'amount' => 'required|numeric',
            'description' => 'nullable|string'
        ]);
        
        // 1. Simpan Data ke Tabel Laporan Ekuitas
        $mutation = EquityMutation::create($request->all());

        // 2. [BARU] Buat Jurnal Otomatis agar Neraca Balance
        AccountingService::recordEquityMutation($mutation);

        return back()->with('success', 'Mutasi Ekuitas Berhasil Disimpan & Dijurnalkan');
    }

    /**
     * HAPUS MUTASI EKUITAS
     */
    public function ekuitasDestroy($id) {
        $mutation = EquityMutation::findOrFail($id);
        
        // 1. [BARU] Hapus Jurnal Terkait Dulu
        AccountingService::deleteEquityMutationJournal($mutation->id);
        
        // 2. Hapus Data
        $mutation->delete();
        
        return back()->with('success', 'Data berhasil dihapus dan jurnal dibatalkan.');
    }
}