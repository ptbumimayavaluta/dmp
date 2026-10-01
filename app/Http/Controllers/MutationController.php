<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Expense;
use App\Models\InitialCapital;
use App\Models\MonthlyBalanceSnapshot;
use App\Models\User;
use App\Models\ChartOfAccount;
use App\Models\InternalMutation;
use App\Models\EquityMutation;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB; 

class MutationController extends Controller
{
    /**
     * 1. MUTASI HARIAN (Daily Mutation)
     * Logika: MAJU (Forward). 
     * Mengambil saldo s/d kemarin, lalu ditambah transaksi hari ini.
     */
    public function daily(Request $request)
    {
        $user = Auth::user();
        $filterDate = $request->input('date', date('Y-m-d'));
        
        $branches = Branch::select('id', 'name')->get();
        
        // --- 1. CEK HAK AKSES CABANG ---
        if ($user->role === 'cashier') {
            $branchId = session('branch_id'); 
            if (!$branchId) {
                $activeShift = \App\Models\Shift::where('user_id', $user->id)->where('status', 'open')->first();
                $branchId = $activeShift ? $activeShift->branch_id : -1;
            }
        } else {
            $branchId = $request->input('branch_id');
        }

        $userId = $request->input('user_id');

        // Filter User (Kasir yang bertugas)
        $activeCashiers = [];
        if ($user->role === 'admin' || $user->role === 'owner') {
            $cashierIds = Transaction::where('status', 'done')->whereDate('created_at', $filterDate)
                            ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                            ->distinct()->pluck('user_id');
            $activeCashiers = User::select('id', 'name')->whereIn('id', $cashierIds)->get();
        }

        // --- 2. HITUNG SALDO AWAL (REAL FISIK) ---
        $startData = $this->getAccumulatedStart($filterDate, $branchId);
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        $checkpointDate = $filterDate;

        // --- 3. TRANSAKSI HARIAN ---
        $qTrx = Transaction::where('status', 'done')->whereDate('created_at', $filterDate);
        if($branchId && $branchId != -1) $qTrx->where('branch_id', $branchId);
        if ($userId) $qTrx->where('user_id', $userId);
        
        $trxAll = $qTrx->get(); 
        
        // A. Data Tampilan (Volume)
        $displayPembelian = $trxAll->where('type', 'buy')->sum('total_idr'); 
        $displayPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');
        
        // B. Data Real Cash (Hanya Tunai untuk Saldo Fisik)
        $realCashBuy  = $trxAll->where('type', 'buy')->where('payment_method', 'CASH')->sum('total_idr');
        $realCashSell = $trxAll->where('type', 'sell')->where('payment_method', 'CASH')->sum('total_idr');
        
        // C. Biaya & Mutasi Bank
        $qCost = Expense::whereDate('date', $filterDate);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereDate('transaction_date', $filterDate);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount'); 
        $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount'); 

        // D. [BARU] AMBIL DATA PRIVE & SETOR MODAL KHUSUS KAS FISIK
        $bankIds = $this->getBankAccounts()->pluck('id')->toArray();
        $qEqMutToday = EquityMutation::whereDate('date', $filterDate)->whereNotIn('account_id', $bankIds);
        if($branchId && $branchId != -1) $qEqMutToday->where('branch_id', $branchId);
        
        $eqSetorKasToday = (clone $qEqMutToday)->where('type', 'SETOR_MODAL')->sum('amount');
        $eqPriveKasToday = (clone $qEqMutToday)->where('type', 'PRIVE')->sum('amount');

        // --- 4. HITUNG SALDO AKHIR REAL (DITAMBAH PRIVE) ---
        $totalCashIn  = $realCashSell + $bankToCash + $eqSetorKasToday;
        $totalCashOut = $realCashBuy + $cashToBank + $expense + $eqPriveKasToday;
        
        $endCash = $startCash + $totalCashIn - $totalCashOut;

        // --- 5. MUTASI BANK & VALAS ---
        $bankReport = $this->calculateBankMutation($filterDate, $filterDate, $branchId, $userId);
        
        $totalBankStart = collect($bankReport)->sum('start');
        $totalBankIn    = collect($bankReport)->sum('in');
        $totalBankOut   = collect($bankReport)->sum('out');
        $totalBankEnd   = collect($bankReport)->sum('end');

        $currencyReport = $this->calculateForexMutation($trxAll, $checkpointStocks, $checkpointDate, $filterDate, $filterDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        // --- 6. PACKING DATA KE VIEW ---
        $brankas = [
            'start' => $startCash, 
            'in' => $displayPembelian, 
            'out' => $displayPenjualan, 
            'expense' => $expense, 
            'prive' => $eqPriveKasToday, // Data disisipkan untuk history
            'setor_modal' => $eqSetorKasToday, // Data disisipkan untuk history
            'end' => $endCash,
            'start_asset' => $startCash + $totalBankStart + $valStartTotal, 
            'end_asset' => $endCash + $totalBankEnd + $valEndTotal, 
            'end_valas' => $valEndTotal, 
            'end_bank' => $totalBankEnd
        ];
        $valuation = ['start' => $valStartTotal, 'end' => $valEndTotal];

        return view('admin.reports.harian', compact(
            'filterDate', 'branchId', 'branches', 'userId', 'activeCashiers',
            'brankas', 'valuation', 'currencyReport', 
            'bankReport', 'totalBankStart', 'totalBankIn', 'totalBankOut', 'totalBankEnd'
        )); 
    }

    /**
     * 2. MUTASI BULANAN (Monthly Mutation)
     * Logika: MUNDUR (Back-Calculation).
     */
    public function monthly(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        $user = Auth::user();
        
        $branches = Branch::select('id', 'name')->get();
        
        if ($user->role === 'cashier') {
            $branchId = session('branch_id');
            if (!$branchId) {
                $activeShift = \App\Models\Shift::where('user_id', $user->id)->where('status', 'open')->first();
                $branchId = $activeShift ? $activeShift->branch_id : -1;
            }
        } else {
            $branchId = $request->input('branch_id'); 
        }
        
        $userId = $request->input('user_id'); 
        
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // STEP 1: HITUNG SALDO AKHIR REAL
        $endData = $this->getAccumulatedStart($endDate->copy()->addDay()->format('Y-m-d'), $branchId);
        $realEndCash = $endData['cash'];
        $realEndStocks = $endData['stocks'];

        // STEP 2: HITUNG FLOW (PERGERAKAN) BULAN INI
        $qTrx = Transaction::where('status', 'done')->whereBetween('created_at', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qTrx->where('branch_id', $branchId);
        $trxAll = $qTrx->get();
        
        $realCashBuy = Transaction::where('status', 'done')->whereBetween('created_at', [$startDate, $endDate])
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->where('type', 'buy')->where('payment_method', 'CASH')->sum('total_idr');

        $realCashSell = Transaction::where('status', 'done')->whereBetween('created_at', [$startDate, $endDate])
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->where('type', 'sell')->where('payment_method', 'CASH')->sum('total_idr');
        
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount'); 

        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount'); 
        $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount'); 

        // [BARU] AMBIL DATA PRIVE & SETOR MODAL BULAN INI
        $bankIds = $this->getBankAccounts()->pluck('id')->toArray();
        $qEqMutMonth = EquityMutation::whereBetween('date', [$startDate, $endDate])->whereNotIn('account_id', $bankIds);
        if($branchId && $branchId != -1) $qEqMutMonth->where('branch_id', $branchId);
        
        $eqSetorKasMonth = (clone $qEqMutMonth)->where('type', 'SETOR_MODAL')->sum('amount');
        $eqPriveKasMonth = (clone $qEqMutMonth)->where('type', 'PRIVE')->sum('amount');

        // Total Flow Kas Fisik (DITAMBAH PRIVE & MODAL)
        $totalCashIn  = $realCashSell + $bankToCash + $eqSetorKasMonth; 
        $totalCashOut = $realCashBuy + $cashToBank + $expense + $eqPriveKasMonth; 

        // STEP 3: BACK-CALCULATION (HITUNG MUNDUR SALDO AWAL)
        $derivedStartCash = $realEndCash - $totalCashIn + $totalCashOut;

        $displayPembelian = $trxAll->where('type', 'buy')->sum('total_idr'); 
        $displayPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');

        // STEP 4: MUTASI BANK
        $bankReport = $this->calculateBankMutation($startDate, $endDate, $branchId, $userId);
        $totalBankStart = collect($bankReport)->sum('start');
        $totalBankIn    = collect($bankReport)->sum('in');
        $totalBankOut   = collect($bankReport)->sum('out');
        $totalBankEnd   = collect($bankReport)->sum('end');

        // STEP 5: VALAS
        $startDataDummy = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        $dummyStocks = $startDataDummy['stocks'];
        $tempCurrencyReport = $this->calculateForexMutation($trxAll, $dummyStocks, $startDate->format('Y-m-d'), $startDate, $endDate, $branchId);
        
        $currencyReport = [];
        $valEndTotal = 0; $valStartTotal = 0;

        foreach ($tempCurrencyReport as $row) {
            $code = $row['currency'];
            $realQtyEnd = $realEndStocks[$code]['qty'] ?? 0;
            $realRateEnd = $realEndStocks[$code]['rate'] ?? 0;
            $realValEnd = $realQtyEnd * $realRateEnd;

            $qtyBeli = $row['beli']['qty']; $qtyJual = $row['jual']['qty'];
            $derivedQtyStart = $realQtyEnd - $qtyBeli + $qtyJual;
            $rateStart = $row['awal']['rate']; 
            
            if ($rateStart == 0 && $derivedQtyStart > 0) {
                if ($realRateEnd > 0) $rateStart = $realRateEnd;
                elseif ($qtyBeli > 0) $rateStart = $row['beli']['total'] / $qtyBeli; 
                elseif ($qtyJual > 0) $rateStart = $row['jual']['total'] / $qtyJual; 
            }
            
            $derivedValStart = $derivedQtyStart * $rateStart;

            $row['awal']['qty'] = $derivedQtyStart;
            $row['awal']['total'] = $derivedValStart;
            $row['akhir']['qty'] = $realQtyEnd;
            $row['akhir']['avgRate'] = $realRateEnd;
            $row['akhir']['valuation'] = $realValEnd;

            $currencyReport[] = $row;
            $valEndTotal += $realValEnd;
            $valStartTotal += $derivedValStart;
        }

        $brankas = [
            'start' => $derivedStartCash,
            'in' => $displayPembelian, 
            'out' => $displayPenjualan, 
            'expense' => $expense, 
            'prive' => $eqPriveKasMonth, 
            'setor_modal' => $eqSetorKasMonth, 
            'end' => $realEndCash,        
            'start_asset' => $derivedStartCash + $totalBankStart + $valStartTotal,
            'end_asset' => $realEndCash + $totalBankEnd + $valEndTotal,
            'end_valas' => $valEndTotal, 
            'end_bank' => $totalBankEnd
        ];
        $valuation = ['start' => $valStartTotal, 'end' => $valEndTotal];

        $filterMonth = $month; $filterYear = $year;
        return view('admin.reports.bulanan', compact(
            'month', 'year', 'filterMonth', 'filterYear', 'branches', 'branchId',
            'brankas', 'valuation', 'currencyReport',
            'bankReport', 'totalBankStart', 'totalBankIn', 'totalBankOut', 'totalBankEnd'
        ));
    }

    // =========================================================================
    // HELPER FUNCTIONS
    // =========================================================================

    private function getBankAccounts() {
        return ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%BANK%')->orWhere('name', 'LIKE', '%BCA%')->orWhere('name', 'LIKE', '%MANDIRI%')->orWhere('name', 'LIKE', '%BNI%')->orWhere('name', 'LIKE', '%BRI%');
            })->get();
    }

    private function calculateBankMutation($startDate, $endDate, $branchId, $userId) {
        $startStr = $startDate instanceof Carbon ? $startDate->format('Y-m-d') : $startDate;
        $endStr   = $endDate instanceof Carbon ? $endDate->format('Y-m-d') : $endDate;
        
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        $bankReport = [];

        foreach ($bankAccounts as $bank) {
            $bankId = $bank->id;
            $manualOpening = $bank->opening_balance ?? 0;

            // Hitung Histori Saldo Awal Langsung di SQL Database (Sangat Cepat & Hemat RAM)
            $histTrxSell = Transaction::where('status', 'done')
                ->where('bank_account_id', $bankId)
                ->where('payment_method', 'TRANSFER')
                ->where('created_at', '<', $startStr . ' 00:00:00')
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->when($userId, fn($q) => $q->where('user_id', $userId))
                ->where('type', 'sell')->sum('total_idr');

            $histTrxBuy = Transaction::where('status', 'done')
                ->where('bank_account_id', $bankId)
                ->where('payment_method', 'TRANSFER')
                ->where('created_at', '<', $startStr . ' 00:00:00')
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->when($userId, fn($q) => $q->where('user_id', $userId))
                ->where('type', 'buy')->sum('total_idr');

            $histMutIn = InternalMutation::where('bank_account_id', $bankId)
                ->where('transaction_date', '<', $startStr)
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'cash_to_bank')->sum('amount');

            $histMutOut = InternalMutation::where('bank_account_id', $bankId)
                ->where('transaction_date', '<', $startStr)
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'bank_to_cash')->sum('amount');

            $histEqSetor = EquityMutation::where('account_id', $bankId)
                ->where('date', '<', $startStr)
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'SETOR_MODAL')->sum('amount');

            $histEqPrive = EquityMutation::where('account_id', $bankId)
                ->where('date', '<', $startStr)
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'PRIVE')->sum('amount');

            $bankStart = $manualOpening + ($histTrxSell - $histTrxBuy) + ($histMutIn - $histMutOut) + $histEqSetor - $histEqPrive;

            // Transaksi Periode Berjalan
            $bankInTrx = Transaction::where('status', 'done')
                ->where('bank_account_id', $bankId)
                ->where('payment_method', 'TRANSFER')
                ->whereBetween('created_at', [$startStr . ' 00:00:00', $endStr . ' 23:59:59'])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->when($userId, fn($q) => $q->where('user_id', $userId))
                ->where('type', 'sell')->sum('total_idr');

            $bankOutTrx = Transaction::where('status', 'done')
                ->where('bank_account_id', $bankId)
                ->where('payment_method', 'TRANSFER')
                ->whereBetween('created_at', [$startStr . ' 00:00:00', $endStr . ' 23:59:59'])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->when($userId, fn($q) => $q->where('user_id', $userId))
                ->where('type', 'buy')->sum('total_idr');

            $bankInMut = InternalMutation::where('bank_account_id', $bankId)
                ->whereBetween('transaction_date', [$startStr, $endStr])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'cash_to_bank')->sum('amount');

            $bankOutMut = InternalMutation::where('bank_account_id', $bankId)
                ->whereBetween('transaction_date', [$startStr, $endStr])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'bank_to_cash')->sum('amount');

            $todayEqSetor = EquityMutation::where('account_id', $bankId)
                ->whereBetween('date', [$startStr, $endStr])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'SETOR_MODAL')->sum('amount');

            $todayEqPrive = EquityMutation::where('account_id', $bankId)
                ->whereBetween('date', [$startStr, $endStr])
                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                ->where('type', 'PRIVE')->sum('amount');

            $totalInBank  = $bankInTrx + $bankInMut + $todayEqSetor;
            $totalOutBank = $bankOutTrx + $bankOutMut + $todayEqPrive;
            $bankEnd      = $bankStart + $totalInBank - $totalOutBank;

            $bankReport[] = [
                'name'  => $bank->name,
                'start' => $bankStart,
                'in'    => $totalInBank,
                'out'   => $totalOutBank,
                'end'   => $bankEnd
            ];
        }
        return $bankReport;
    }

    private function calculateForexMutation($transactions, $checkpointStocks, $checkpointDate, $periodStart, $periodEnd, $branchId) {
        $currencies = Currency::where('is_active', 1)->orderBy('id', 'asc')->get();
        $report = [];

        foreach($currencies as $curr) {
            $code = $curr->code;
            $stockData = $checkpointStocks[$code] ?? ['qty' => 0, 'rate' => 0];
            $qtyAwal = $stockData['qty'];
            $rateModal = $stockData['rate'];

            if (Carbon::parse($periodStart)->format('Y-m-d') > $checkpointDate) {
                $prevStockTrx = Transaction::where('status', 'done')
                    ->where('currency', $code)
                    ->where('created_at', '>=', $checkpointDate . ' 00:00:00')
                    ->where('created_at', '<', $periodStart)
                    ->select('type', 'amount_foreign', 'total_idr', 'created_at');
                    
                if($branchId && $branchId != -1) $prevStockTrx->where('branch_id', $branchId);
                $prevTrxGet = $prevStockTrx->get(); 
                
                foreach($prevTrxGet as $pTrx) {
                    if ($pTrx->type == 'buy') {
                         if ($qtyAwal <= 0) {
                             if ($pTrx->amount_foreign != 0) $rateModal = $pTrx->total_idr / $pTrx->amount_foreign;
                             $qtyAwal += $pTrx->amount_foreign;
                         } else {
                             $totalVal = ($qtyAwal * $rateModal) + $pTrx->total_idr; 
                             $totalQty = $qtyAwal + $pTrx->amount_foreign;
                             if ($totalQty > 0) $rateModal = $totalVal / $totalQty; 
                             $qtyAwal += $pTrx->amount_foreign;
                         }
                    } elseif ($pTrx->type == 'sell') { $qtyAwal -= $pTrx->amount_foreign; }
                }
            }

            $valStartItem = $qtyAwal * $rateModal;
            $trxCurr = $transactions->where('currency', $code)->sortBy('created_at');
            $beliQtyTotal = 0; $beliIdrTotal = 0; $jualQtyTotal = 0; $jualIdrTotal = 0;
            $runningQty = $qtyAwal; $runningRate = $rateModal;

            foreach ($trxCurr as $trx) {
                if ($trx->type === 'buy') {
                    if ($runningQty <= 0) {
                        if ($trx->amount_foreign != 0) {
                            $runningRate = $trx->total_idr / $trx->amount_foreign;
                        }
                    } else {
                        $oldValuation = $runningQty * $runningRate; 
                        $newBuyVal = $trx->total_idr; 
                        $totalQty = $runningQty + $trx->amount_foreign;
                        
                        if ($totalQty != 0) { 
                            $runningRate = ($oldValuation + $newBuyVal) / $totalQty; 
                        } 
                    }

                    $runningQty += $trx->amount_foreign; 
                    $beliQtyTotal += $trx->amount_foreign; 
                    $beliIdrTotal += $trx->total_idr;
                    
                } elseif ($trx->type === 'sell') {
                    $runningQty -= $trx->amount_foreign; 
                    $jualQtyTotal += $trx->amount_foreign; 
                    $jualIdrTotal += $trx->total_idr;
                }
            }
            $qtyAkhir = $runningQty; $avgRateAkhir = $runningRate; $valEndItem = $qtyAkhir * $avgRateAkhir;
            $profit = ($valEndItem + $jualIdrTotal) - ($valStartItem + $beliIdrTotal);

            $report[] = [
                'currency' => $code,
                'awal'     => ['qty' => $qtyAwal, 'rate' => $rateModal, 'total' => $valStartItem],
                'beli'     => ['qty' => $beliQtyTotal, 'total' => $beliIdrTotal],
                'jual'     => ['qty' => $jualQtyTotal, 'total' => $jualIdrTotal],
                'akhir'    => ['qty' => $qtyAkhir, 'avgRate' => $avgRateAkhir, 'valuation' => $valEndItem],
                'profit_gross' => $profit
            ];
        }
        return $report;
    }

    /**
     * [OPTIMIZED] FUNGSI HITUNG SALDO AWAL
     */
    private function getAccumulatedStart($targetDate, $branchId) {
        if ($branchId && $branchId != -1) { 
            $branchIds = [$branchId]; 
        } else { 
            $branchIds = Branch::pluck('id')->toArray(); 
        }
        
        $allCurrencies = Currency::where('is_active', 1)->get();
        $bankIds = $this->getBankAccounts()->pluck('id')->toArray(); 
        
        $targetCarbon = Carbon::parse($targetDate);
        $targetYear   = (int) $targetCarbon->year;
        $targetMonth  = (int) $targetCarbon->month;

        $totalCash = 0; 
        $totalStocks = []; 

        foreach ($branchIds as $bId) {
            // A. CARI SNAPSHOT TERDEKAT (Sebelum tanggal target)
            $snapshot = MonthlyBalanceSnapshot::where('branch_id', $bId)
                ->where(function ($q) use ($targetYear, $targetMonth) {
                    $q->where('year', '<', $targetYear)
                      ->orWhere(function ($sub) use ($targetYear, $targetMonth) {
                          $sub->where('year', $targetYear)->where('month', '<', $targetMonth);
                      });
                })
                ->orderBy('year', 'desc')
                ->orderBy('month', 'desc')
                ->first();

            if ($snapshot) {
                // Titik awal diambil dari Snapshot Bulan Kemarin
                $startCash = (float) $snapshot->ending_cash;
                $dateCash  = Carbon::createFromDate($snapshot->year, $snapshot->month, 1)->endOfMonth()->addDay()->format('Y-m-d');
                $capStocks = $snapshot->forex_stocks ?? [];
            } else {
                // Fallback jika belum pernah ada snapshot: Gunakan InitialCapital lama
                $lastCap   = InitialCapital::where('branch_id', $bId)->whereDate('date', '<=', $targetDate)->orderBy('date', 'desc')->first();
                $startCash = $lastCap ? (float) $lastCap->amount : 0;
                $dateCash  = $lastCap ? $lastCap->date->format('Y-m-d') : '2000-01-01';
                $capStocks = ($lastCap && $lastCap->forex_stocks) ? (is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks) : [];
            }

            // 1. Agregasi Uang Tunai (Hanya dari tanggal checkpoint sampai targetDate)
            $cashFlow = DB::table('transactions')
                ->where('status', 'done')
                ->where('branch_id', $bId)
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->where('created_at', '<', $targetDate . ' 00:00:00')
                ->where('payment_method', 'CASH')
                ->selectRaw("type, SUM(total_idr) as total")
                ->groupBy('type')
                ->pluck('total', 'type');
                
            $cashIn  = $cashFlow['sell'] ?? 0;
            $cashOut = $cashFlow['buy'] ?? 0;
            
            $expenses = Expense::where('branch_id', $bId)
                ->where('date', '>=', $dateCash)
                ->where('date', '<', $targetDate)
                ->sum('amount');
            
            $qMut = InternalMutation::where('branch_id', $bId)
                ->where('transaction_date', '>=', $dateCash)
                ->where('transaction_date', '<', $targetDate);
            $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
            $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');
            
            $qEqMut = EquityMutation::where('branch_id', $bId)
                ->where('date', '>=', $dateCash)
                ->where('date', '<', $targetDate)
                ->whereNotIn('account_id', $bankIds);
            $eqSetorKas = (clone $qEqMut)->where('type', 'SETOR_MODAL')->sum('amount');
            $eqPriveKas = (clone $qEqMut)->where('type', 'PRIVE')->sum('amount');
            
            $branchEndCash = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank + $eqSetorKas - $eqPriveKas;
            $totalCash += $branchEndCash;

            // 2. Optimasi Valas (Hanya membaca rentang tanggal kecil)
            $trxGaps = DB::table('transactions')
                ->where('status', 'done')
                ->where('branch_id', $bId)
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->where('created_at', '<', $targetDate . ' 00:00:00')
                ->select('currency', 'type', 'amount_foreign', 'total_idr')
                ->orderBy('created_at')
                ->get()
                ->groupBy('currency');

            foreach ($allCurrencies as $curr) {
                $code = $curr->code;
                $sData = $capStocks[$code] ?? ['qty' => 0, 'rate' => 0];
                $qty = (float) ($sData['qty'] ?? 0);
                $avgRate = (float) ($sData['rate'] ?? 0);
                
                $trxGap = $trxGaps->get($code, collect()); 
                
                foreach ($trxGap as $t) {
                    if ($t->type == 'buy') {
                        if ($qty <= 0) {
                            $avgRate = ($t->amount_foreign != 0) ? ($t->total_idr / $t->amount_foreign) : 0;
                        } else {
                            $valBefore = $qty * $avgRate; 
                            $valNew = $t->total_idr; 
                            $totalQty = $qty + $t->amount_foreign;
                            $avgRate = $totalQty > 0 ? (($valBefore + $valNew) / $totalQty) : 0; 
                        }
                        $qty += $t->amount_foreign;
                    } else { 
                        $qty -= $t->amount_foreign; 
                    }
                }
                
                if (!isset($totalStocks[$code])) $totalStocks[$code] = ['qty'=>0, 'pos_qty'=>0, 'pos_val'=>0];
                
                $totalStocks[$code]['qty'] += $qty;
                if ($qty > 0) {
                    $totalStocks[$code]['pos_qty'] += $qty;
                    $totalStocks[$code]['pos_val'] += ($qty * $avgRate);
                }
            }
        }
        
        $finalStocks = [];
        foreach ($totalStocks as $code => $dt) {
            $globalRate = ($dt['pos_qty'] > 0) ? ($dt['pos_val'] / $dt['pos_qty']) : 0;
            $finalStocks[$code] = ['qty' => $dt['qty'], 'rate' => $globalRate];
        }
        
        return ['cash' => $totalCash, 'stocks' => $finalStocks];
    }
}