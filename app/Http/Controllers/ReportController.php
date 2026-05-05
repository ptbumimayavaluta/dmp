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
use App\Models\AssetDepreciation; // [TAMBAHAN BARU] Import model penyusutan
use App\Services\AccountingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{

    // =======================================================================
    // BAGIAN 2: BIAYA OPERASIONAL
    // =======================================================================

    public function biayaOperasional(Request $request) {
        $month = $request->input('month', date('m'));
        $year = $request->input('year', date('Y'));
        $date = $request->input('date', date('Y-m-d'));
        
        $user = Auth::user();
        
        if ($user->role === 'admin' || $user->role === 'owner') {
            $branchId = $request->input('branch_id'); 
        } else {
            $branchId = session('branch_id');
            if (!$branchId) {
                $branchId = $user->branches->first()->id ?? null;
            }
        }

        $query = Expense::whereMonth('date', $month)->whereYear('date', $year);
        if ($branchId) $query->where('branch_id', $branchId);
        
        $expenses = $query->with('branch:id,name') 
                          ->select('id', 'branch_id', 'name', 'amount', 'date', 'category', 'description')
                          ->orderBy('date', 'desc')
                          ->get();
                          
        $total = $query->sum('amount'); 
        
        return view('admin.reports.operational_cost', compact('expenses', 'month', 'year', 'date', 'total'));
    }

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

        if ($user->role === 'admin' || $user->role === 'owner') {
            $branchId = $request->branch_id;
        } else {
            $branchId = session('branch_id');
            if (!$branchId) $branchId = $user->branches->first()->id ?? null;
        }

        if (!$branchId) return back()->with('error', 'Gagal: Lokasi Cabang tidak terdeteksi.');

        $expense = Expense::create([
            'branch_id' => $branchId,
            'created_by' => $user->id,
            'date' => $request->date,
            'name' => strtoupper($request->name),
            'category' => $request->category,
            'amount' => $request->amount,
            'description' => $request->description ?? ($request->name . ' (' . $request->category . ')'),
        ]);

        AccountingService::recordExpense($expense);

        return back()->with('success', 'Biaya Operasional berhasil disimpan di Cabang Aktif.');
    }

    public function biayaUpdate(Request $request, $id)
    {
        $expense = Expense::findOrFail($id);
        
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

        AccountingService::updateExpenseJournal($expense);

        return back()->with('success', 'Data Biaya berhasil diperbarui.');
    }

    public function biayaDestroy($id)
    {
        $expense = Expense::findOrFail($id);

        if (Auth::user()->role == 'cashier' && $expense->branch_id != session('branch_id')) {
            return back()->with('error', 'Akses Ditolak: Data ini milik cabang lain.');
        }

        AccountingService::deleteExpenseJournal($expense->id); 
        $expense->delete();

        return back()->with('success', 'Biaya Operasional dihapus.');
    }

    // =======================================================================
    // BAGIAN 3: LAPORAN KEUANGAN
    // =======================================================================

    public function labaRugi(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        
        $user = Auth::user();
        $branches = Branch::select('id', 'name')->get(); 
        
        $branchId = ($user->role === 'admin' || $user->role === 'owner') 
                    ? $request->input('branch_id') 
                    : ($user->branches->first()->id ?? null);
        
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // 1. FILTER TRANSAKSI DONE
        $qTrx = Transaction::where('status', 'done')->whereBetween('created_at', [$startDate, $endDate]);
        if($branchId) $qTrx->where('branch_id', $branchId);
        $trxAll = $qTrx->get();
        
        $totalPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');
        $totalPembelian = $trxAll->where('type', 'buy')->sum('total_idr');
        
        // 2. HITUNG BEBAN (UANG KELUAR)
        $expenses = Expense::select('category', DB::raw('SUM(amount) as total'))
                        ->whereMonth('date', $month)
                        ->whereYear('date', $year)
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->groupBy('category')
                        ->get();

        // [TAMBAHAN BARU] HITUNG PENYUSUTAN ASET BULAN INI (NON-TUNAI)
        $depreciationTotal = AssetDepreciation::whereMonth('date', $month)
            ->whereYear('date', $year)
            ->when($branchId, function($query) use ($branchId) {
                // Filter berdasarkan lokasi cabang tempat aset itu berada
                $query->whereHas('asset', fn($q) => $q->where('branch_id', $branchId));
            })
            ->sum('amount');

        // Jika ada penyusutan, susupkan ke dalam daftar Beban agar otomatis tercetak di HTML
        if ($depreciationTotal > 0) {
            $expenses->push((object)[
                'category' => 'PENYUSUTAN ASET TETAP',
                'total' => $depreciationTotal
            ]);
        }

        // Jumlahkan seluruh beban + penyusutan
        $totalBeban = $expenses->sum('total');

        // 3. HITUNG VALUASI AWAL DAN AKHIR REAL-TIME
        $currencies = Currency::where('is_active', 1)->get();
        $valuasiAwalBulan = 0;
        $nilaiStokAkhir = 0;

        foreach ($currencies as $curr) {
            $code = $curr->code;

            $lastCap = InitialCapital::whereDate('date', '<=', $endDate->format('Y-m-d'))
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->orderBy('date', 'desc')->first();
                        
            $capStocks = ($lastCap && $lastCap->forex_stocks) ? (is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks) : [];
            $qty = $capStocks[$code]['qty'] ?? 0;
            $avgRate = $capStocks[$code]['rate'] ?? 0;
            $dateCash = $lastCap ? $lastCap->date : '2000-01-01';

            $trxGap = Transaction::where('status', 'done')
                        ->where('currency', $code)
                        ->where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->where('created_at', '<=', $endDate->format('Y-m-d') . ' 23:59:59')
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->orderBy('created_at')->get();
            
            $trxBeforeStart = $trxGap->filter(fn($t) => $t->created_at < $startDate);
            $trxDuringMonth = $trxGap->filter(fn($t) => $t->created_at >= $startDate);

            // SIMULASI RATE MODAL SAMPAI TANGGAL 1
            foreach ($trxBeforeStart as $t) {
                if ($t->type == 'buy') {
                    if ($qty <= 0) {
                         if ($t->amount_foreign != 0) $avgRate = $t->total_idr / $t->amount_foreign;
                         $qty += $t->amount_foreign;
                    } else {
                         $valBefore = $qty * $avgRate; 
                         $valNew = $t->total_idr; 
                         $qty += $t->amount_foreign;
                         if ($qty > 0) $avgRate = ($valBefore + $valNew) / $qty; else $avgRate = 0;
                    }
                } else { $qty -= $t->amount_foreign; }
            }

            $rateAwal = $avgRate;

            // SIMULASI LANJUTAN UNTUK MENCARI STOK AKHIR
            $qtyAkhir = $qty;
            $avgRateAkhir = $avgRate;
            foreach ($trxDuringMonth as $t) {
                if ($t->type == 'buy') {
                    if ($qtyAkhir <= 0) {
                         if ($t->amount_foreign != 0) $avgRateAkhir = $t->total_idr / $t->amount_foreign;
                         $qtyAkhir += $t->amount_foreign;
                    } else {
                         $valBefore = $qtyAkhir * $avgRateAkhir; 
                         $valNew = $t->total_idr; 
                         $qtyAkhir += $t->amount_foreign;
                         if ($qtyAkhir > 0) $avgRateAkhir = ($valBefore + $valNew) / $qtyAkhir; else $avgRateAkhir = 0;
                    }
                } else { $qtyAkhir -= $t->amount_foreign; }
            }

            // HITUNG MUNDUR QTY AWAL
            $trxCurr = $trxAll->where('currency', $code);
            $qtyBeli = $trxCurr->where('type', 'buy')->sum('amount_foreign');
            $idrBeli = $trxCurr->where('type', 'buy')->sum('total_idr');
            $qtyJual = $trxCurr->where('type', 'sell')->sum('amount_foreign');
            $idrJual = $trxCurr->where('type', 'sell')->sum('total_idr');

            $derivedQtyStart = $qtyAkhir - $qtyBeli + $qtyJual;

            if ($rateAwal == 0 && $derivedQtyStart > 0) {
                if ($avgRateAkhir > 0) $rateAwal = $avgRateAkhir;
                elseif ($qtyBeli > 0) $rateAwal = $idrBeli / $qtyBeli;
                elseif ($qtyJual > 0) $rateAwal = $idrJual / $qtyJual;
            }

            $valuasiAwalBulan += ($derivedQtyStart * $rateAwal);
            $nilaiStokAkhir += ($qtyAkhir * $avgRateAkhir);
        }

        // 4. RUMUS FINAL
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
            
            if ($acc->normal_balance == 'DEBIT') {
                $acc->balance = ($acc->opening_balance + $debit) - $credit;
            } else { 
                $acc->balance = ($acc->opening_balance + $credit - $debit) * -1; 
            }
            $totalAssets += $acc->balance;
        }

        $liabilities = $accounts->where('type', 'LIABILITY');
        $totalLiabilities = 0;
        foreach ($liabilities as $acc) {
            $debit = $acc->debit_total ?? 0;
            $credit = $acc->credit_total ?? 0;
            
            $acc->balance = ($acc->opening_balance + $credit) - $debit;
            $totalLiabilities += $acc->balance;
        }

        $equities = $accounts->where('type', 'EQUITY');
        $totalEquity = 0;
        foreach ($equities as $acc) {
            $debit = $acc->debit_total ?? 0;
            $credit = $acc->credit_total ?? 0;
            
            $acc->balance = ($acc->opening_balance + $credit) - $debit;
            $totalEquity += $acc->balance;
        }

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

        $mutations = EquityMutation::whereMonth('date', $month)->whereYear('date', $year)
            ->leftJoin('branches', 'equity_mutations.branch_id', '=', 'branches.id')
            ->leftJoin('chart_of_accounts', 'equity_mutations.account_id', '=', 'chart_of_accounts.id')
            ->select('equity_mutations.*', 'branches.name as branch_name', 'chart_of_accounts.name as account_name')
            ->orderBy('equity_mutations.created_at', 'desc')
            ->get();
            
        $totalSetor = $mutations->where('type', 'SETOR_MODAL')->sum('amount');
        $totalPrive = $mutations->where('type', 'PRIVE')->sum('amount');

        $modalAkhir = $modalAwal + $labaBersihBulanIni + $totalSetor - $totalPrive;

        $branches = Branch::select('id', 'name')->get();
        $cashAccounts = ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%KAS%')->orWhere('name', 'LIKE', '%BANK%');
            })->get();
        
        return view('admin.reports.equity', compact(
            'mutations', 'month', 'year', 'branches',
            'modalAwal', 'labaBersihBulanIni', 
            'totalSetor', 'totalPrive', 'modalAkhir', 'cashAccounts'
        ));
    }

    public function ekuitasStore(Request $request) {
        $request->validate([
            'branch_id' => 'required|exists:branches,id', 
            'date' => 'required|date',
            'type' => 'required',
            'amount' => 'required|numeric',
            'description' => 'nullable|string',
            'account_id' => 'required|exists:chart_of_accounts,id' 
        ]);
        
        $mutation = EquityMutation::create($request->all());
        AccountingService::recordEquityMutation($mutation);

        return back()->with('success', 'Penarikan Modal Berhasil. Saldo lokasi cabang yang dipilih otomatis berkurang.');
    }

    public function ekuitasDestroy($id) {
        $mutation = EquityMutation::findOrFail($id);
        AccountingService::deleteEquityMutationJournal($mutation->id);
        $mutation->delete();
        return back()->with('success', 'Data berhasil dihapus dan jurnal dibatalkan.');
    }
}