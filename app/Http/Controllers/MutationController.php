<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Expense;
use App\Models\InitialCapital;
use App\Models\User;
use App\Models\ChartOfAccount;
use App\Models\InternalMutation;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class MutationController extends Controller
{
    /**
     * 1. MUTASI HARIAN (Daily Mutation)
     * (Logika Tetap Sama, Tidak Diubah)
     */
    public function daily(Request $request)
    {
        $user = Auth::user();
        $filterDate = $request->input('date', date('Y-m-d'));
        
        $branches = Branch::select('id', 'name')->get();
        
        if ($user->role === 'cashier') {
            $branchId = $user->branch_id;
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : null;
            }
            if (!$branchId) $branchId = -1;
        } else {
            $branchId = $request->input('branch_id');
        }

        $userId = $request->input('user_id');

        $activeCashiers = [];
        if ($user->role === 'admin' || $user->role === 'owner') {
            $cashierIds = Transaction::whereDate('created_at', $filterDate)
                            ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                            ->distinct()->pluck('user_id');
            $activeCashiers = User::select('id', 'name')->whereIn('id', $cashierIds)->get();
        }

        $startData = $this->getAccumulatedStart($filterDate, $branchId);
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        $checkpointDate = $filterDate;

        $qTrxCash = Transaction::whereDate('created_at', $filterDate)->where('payment_method', 'CASH');
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        if ($userId) $qTrxCash->where('user_id', $userId);
        
        $trxCash = $qTrxCash->get();
        $cashIn  = $trxCash->where('type', 'sell')->sum('total_idr');
        $cashOut = $trxCash->where('type', 'buy')->sum('total_idr');
        
        $qCost = Expense::whereDate('date', $filterDate);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereDate('transaction_date', $filterDate);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        $totalIn = $cashIn + $restockIn; 
        $totalOut = $cashOut + $depositOut;
        $endCash = $startCash + $totalIn - $totalOut - $expense;

        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        $allBankTrx = Transaction::whereIn('bank_account_id', $bankIds)
                        ->where('payment_method', 'TRANSFER')
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->when($userId, fn($q) => $q->where('user_id', $userId))
                        ->get();

        $allBankMut = InternalMutation::whereIn('bank_account_id', $bankIds)
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->get();

        $bankReport = [];
        $totalBankStart = 0; $totalBankIn = 0; $totalBankOut = 0; $totalBankEnd = 0;

        foreach ($bankAccounts as $bank) {
            $manualOpening = $bank->opening_balance ?? 0;

            $histTrxSell = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $filterDate . ' 00:00:00')
                            ->where('type', 'sell')->sum('total_idr');
            
            $histTrxBuy = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $filterDate . ' 00:00:00')
                            ->where('type', 'buy')->sum('total_idr');

            $histMutIn = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $filterDate)
                            ->where('type', 'cash_to_bank')->sum('amount'); 

            $histMutOut = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $filterDate)
                            ->where('type', 'bank_to_cash')->sum('amount'); 

            $bankStart = $manualOpening + ($histTrxSell - $histTrxBuy) + ($histMutIn - $histMutOut);

            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(function ($item) use ($filterDate) {
                                return str_starts_with($item->created_at, $filterDate);
                            });
            
            $bankInTrx = $todayTrx->where('type', 'sell')->sum('total_idr');
            $bankOutTrx = $todayTrx->where('type', 'buy')->sum('total_idr');

            $todayMut = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', $filterDate);

            $bankInMut = $todayMut->where('type', 'cash_to_bank')->sum('amount');
            $bankOutMut = $todayMut->where('type', 'bank_to_cash')->sum('amount');

            $totalInBank = $bankInTrx + $bankInMut;
            $totalOutBank = $bankOutTrx + $bankOutMut;
            $bankEnd = $bankStart + $totalInBank - $totalOutBank;

            $bankReport[] = [
                'name' => $bank->name,
                'start' => $bankStart, 'in' => $totalInBank, 'out' => $totalOutBank, 'end' => $bankEnd
            ];

            $totalBankStart += $bankStart; $totalBankIn += $totalInBank; 
            $totalBankOut += $totalOutBank; $totalBankEnd += $bankEnd;
        }

        $qTrxAll = Transaction::whereDate('created_at', $filterDate);
        if($branchId && $branchId != -1) $qTrxAll->where('branch_id', $branchId);
        if ($userId) $qTrxAll->where('user_id', $userId);
        $allTransactions = $qTrxAll->get();

        $currencyReport = $this->calculateForexMutation($allTransactions, $checkpointStocks, $checkpointDate, $filterDate, $filterDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        $brankas = [
            'start' => $startCash, 'in' => $totalIn, 'out' => $totalOut, 'expense' => $expense, 'end' => $endCash,
            'start_asset' => $startCash + $totalBankStart + $valStartTotal, 
            'end_asset' => $endCash + $totalBankEnd + $valEndTotal,
            'end_valas' => $valEndTotal, 'end_bank' => $totalBankEnd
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
     * -> SUDAH DIPERBAIKI: DETEKSI MODAL AWAL TENGAH BULAN
     */
    public function monthly(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        $user = Auth::user();
        
        $branches = Branch::select('id', 'name')->get();
        
        if ($user->role === 'cashier') {
            $branchId = $user->branch_id;
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : null;
            }
            if (!$branchId) $branchId = -1;
        } else {
            $branchId = $request->input('branch_id'); 
        }
        
        $userId = $request->input('user_id'); 
        
        $filterMonth = $month; $filterYear = $year;
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // --- 1. KAS FISIK & MODAL ---
        // Hitung Saldo Awal per Tgl 1 (Normalnya ini 0 jika user baru mulai di tengah bulan)
        $startData = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        
        // --- FIX KHUSUS: DETEKSI INPUT MODAL DI TENGAH BULAN ---
        // Jika Saldo Awal Tgl 1 Kosong, kita cari apakah ada 'InitialCapital' yang diinput di bulan ini.
        // Jika ada, kita pakai itu sebagai Modal Awal Report ini.
        if ($startData['cash'] == 0 && empty($startData['stocks'])) {
             // Cari modal paling awal yang diinput di range bulan ini
             $firstCapInMonth = InitialCapital::whereBetween('date', [$startDate, $endDate])
                                ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                                ->orderBy('date', 'asc') // Ambil yang paling pagi/pertama
                                ->first();

             if ($firstCapInMonth) {
                 // TIMPA Saldo Awal dengan Modal tersebut
                 $startData['cash'] = $firstCapInMonth->amount;
                 $startData['stocks'] = $firstCapInMonth->forex_stocks ?? [];
             }
        }
        
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        
        // Checkpoint tetap Tgl 1 agar transaksi sebulan penuh (1-31) tetap terhitung semua.
        // (Asumsinya jika modal diinput tgl 5, transaksi tgl 1-4 memang tidak ada).
        $checkpointDate = $startDate->format('Y-m-d');

        // Mutasi Bulan Ini (1 s/d 31)
        $qTrxCash = Transaction::whereBetween('created_at', [$startDate, $endDate])->where('payment_method', 'CASH');
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        $trxCash = $qTrxCash->get();
        
        // Hitung Total Masuk & Keluar (Akumulasi Sebulan)
        $cashIn  = $trxCash->where('type', 'sell')->sum('total_idr');
        $cashOut = $trxCash->where('type', 'buy')->sum('total_idr');
        
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        $totalIn = $cashIn + $restockIn;
        $totalOut = $cashOut + $depositOut;
        $endCash = $startCash + $totalIn - $totalOut - $expense;

        // --- 2. MUTASI BANK ---
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        $allBankTrx = Transaction::whereIn('bank_account_id', $bankIds)
                        ->where('payment_method', 'TRANSFER')
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->when($userId, fn($q) => $q->where('user_id', $userId)) 
                        ->get();

        $allBankMut = InternalMutation::whereIn('bank_account_id', $bankIds)
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->get();

        $bankReport = [];
        $totalBankStart = 0; $totalBankIn = 0; $totalBankOut = 0; $totalBankEnd = 0;

        foreach ($bankAccounts as $bank) {
            $manualOpening = $bank->opening_balance ?? 0;

            $histTrxSell = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $startDate)
                            ->where('type', 'sell')->sum('total_idr');
            $histTrxBuy = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $startDate)
                            ->where('type', 'buy')->sum('total_idr');
            $histMutIn = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $startDate->format('Y-m-d'))
                            ->where('type', 'cash_to_bank')->sum('amount'); 
            $histMutOut = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $startDate->format('Y-m-d'))
                            ->where('type', 'bank_to_cash')->sum('amount');

            $bankStart = $manualOpening + ($histTrxSell - $histTrxBuy) + ($histMutIn - $histMutOut);

            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(fn($i) => $i->created_at >= $startDate && $i->created_at <= $endDate);
            $bankInTrx = $todayTrx->where('type', 'sell')->sum('total_idr');
            $bankOutTrx = $todayTrx->where('type', 'buy')->sum('total_idr');

            $todayMut = $allBankMut->where('bank_account_id', $bank->id)
                            ->filter(function ($item) use ($startDate, $endDate) {
                                $d = $item->transaction_date;
                                return $d >= $startDate->format('Y-m-d') && $d <= $endDate->format('Y-m-d');
                            });
            $bankInMut = $todayMut->where('type', 'cash_to_bank')->sum('amount');
            $bankOutMut = $todayMut->where('type', 'bank_to_cash')->sum('amount');

            $totalInBank = $bankInTrx + $bankInMut;
            $totalOutBank = $bankOutTrx + $bankOutMut;
            $bankEnd = $bankStart + $totalInBank - $totalOutBank;

            $bankReport[] = [
                'name' => $bank->name,
                'start' => $bankStart, 'in' => $totalInBank, 'out' => $totalOutBank, 'end' => $bankEnd
            ];
            $totalBankStart += $bankStart; $totalBankIn += $totalInBank; 
            $totalBankOut += $totalOutBank; $totalBankEnd += $bankEnd;
        }

        // --- 3. MUTASI VALAS ---
        $qTrxAll = Transaction::whereBetween('created_at', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qTrxAll->where('branch_id', $branchId);
        $allTransactions = $qTrxAll->get();

        $currencyReport = $this->calculateForexMutation($allTransactions, $checkpointStocks, $checkpointDate, $startDate, $endDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        $brankas = [
            'start' => $startCash, 
            'in' => $totalIn, 
            'out' => $totalOut, 
            'expense' => $expense, 
            'end' => $endCash,
            'start_asset' => $startCash + $totalBankStart + $valStartTotal,
            'end_asset' => $endCash + $totalBankEnd + $valEndTotal,
            'end_valas' => $valEndTotal, 'end_bank' => $totalBankEnd
        ];
        $valuation = ['start' => $valStartTotal, 'end' => $valEndTotal];

        return view('admin.reports.bulanan', compact(
            'month', 'year', 'filterMonth', 'filterYear', 'branches', 'branchId',
            'brankas', 'valuation', 'currencyReport',
            'bankReport', 'totalBankStart', 'totalBankIn', 'totalBankOut', 'totalBankEnd'
        ));
    }

    // --- HELPER FUNCTIONS ---

    private function getBankAccounts() {
        return ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%BANK%')->orWhere('name', 'LIKE', '%BCA%')->orWhere('name', 'LIKE', '%MANDIRI%')->orWhere('name', 'LIKE', '%BNI%')->orWhere('name', 'LIKE', '%BRI%');
            })->get();
    }

    private function calculateForexMutation($transactions, $checkpointStocks, $checkpointDate, $periodStart, $periodEnd, $branchId) {
        $currencies = Currency::where('is_active', 1)->orderBy('id', 'asc')->get();

        $report = [];
        foreach($currencies as $curr) {
            $code = $curr->code;
            $stockData = $checkpointStocks[$code] ?? ['qty' => 0, 'rate' => 0];
            $qtyAwal = $stockData['qty'];
            $rateModal = $stockData['rate'];

            // Logika Rollover Stok (Jika checkpoint lebih lama dari period start)
            if (Carbon::parse($periodStart)->format('Y-m-d') > $checkpointDate) {
                $prevStockTrx = Transaction::where('currency', $code)
                                ->whereDate('created_at', '>=', $checkpointDate)
                                ->where('created_at', '<', $periodStart);
                if($branchId && $branchId != -1) $prevStockTrx->where('branch_id', $branchId);
                
                $qtyPrevBuy = (clone $prevStockTrx)->where('type', 'buy')->sum('amount_foreign');
                $qtyPrevSell = (clone $prevStockTrx)->where('type', 'sell')->sum('amount_foreign');
                $idrPrevBuy = (clone $prevStockTrx)->where('type', 'buy')->sum('total_idr');
                
                if ($qtyPrevBuy > 0) {
                    $totalVal = ($qtyAwal * $rateModal) + $idrPrevBuy;
                    $totalQty = $qtyAwal + $qtyPrevBuy;
                    if($totalQty > 0) $rateModal = $totalVal / $totalQty;
                }
                $qtyAwal = $qtyAwal + $qtyPrevBuy - $qtyPrevSell;
            }

            // Hitung Mutasi Periode Ini (Bulanan)
            $valStartItem = $qtyAwal * $rateModal;
            $trxCurr = $transactions->where('currency', $code);
            
            // Perbaikan: sum() akan mengakumulasi seluruh transaksi di bulan ini
            // Contoh: Beli 100 + Beli 100 + Beli 100 = 300
            $beliQty = $trxCurr->where('type', 'buy')->sum('amount_foreign');
            $beliIdr = $trxCurr->where('type', 'buy')->sum('total_idr');
            $jualQty = $trxCurr->where('type', 'sell')->sum('amount_foreign');
            $jualIdr = $trxCurr->where('type', 'sell')->sum('total_idr');

            $qtyAkhir = $qtyAwal + $beliQty - $jualQty;
            
            // Average Rate Calculation
            $avgRate = $rateModal; 
            if ($beliQty > 0) { 
                $avgRate = (($qtyAwal * $rateModal) + $beliIdr) / ($qtyAwal + $beliQty); 
            }
            
            $valEndItem = $qtyAkhir * $avgRate;
            $profit = $jualIdr - ($jualQty * $avgRate); 

            $report[] = [
                'currency' => $code,
                'awal'     => ['qty' => $qtyAwal, 'rate' => $rateModal, 'total' => $valStartItem],
                'beli'     => ['qty' => $beliQty, 'total' => $beliIdr],
                'jual'     => ['qty' => $jualQty, 'total' => $jualIdr],
                'akhir'    => ['qty' => $qtyAkhir, 'avgRate' => $avgRate, 'valuation' => $valEndItem],
                'profit_gross' => $profit
            ];
        }
        return $report;
    }

    /**
     * FUNGSI PINTAR: Menghitung Saldo Awal Gabungan
     */
    private function getAccumulatedStart($targetDate, $branchId) {
        if ($branchId && $branchId != -1) {
            $branchIds = [$branchId];
        } else {
            $branchIds = Branch::pluck('id')->toArray();
        }

        // QUERY 1: Ambil Modal Terakhir SEMUA cabang
        $allCapitals = InitialCapital::whereIn('branch_id', $branchIds)
                        ->whereDate('date', '<=', $targetDate)
                        ->orderBy('date', 'desc')
                        ->get()
                        ->groupBy('branch_id');

        $minDate = $targetDate; 
        foreach ($allCapitals as $caps) {
            $firstCap = $caps->first();
            if ($firstCap && $firstCap->date < $minDate) {
                $minDate = $firstCap->date;
            }
        }

        if ($allCapitals->isEmpty()) return ['cash' => 0, 'stocks' => []];

        // QUERY 2: Ambil Transaksi Sekaligus
        $allTrx = Transaction::whereIn('branch_id', $branchIds)
                    ->whereDate('created_at', '>=', $minDate)
                    ->whereDate('created_at', '<', $targetDate)
                    ->get();

        // QUERY 3: Ambil Pengeluaran Sekaligus
        $allExpenses = Expense::whereIn('branch_id', $branchIds)
                    ->whereDate('date', '>=', $minDate)
                    ->whereDate('date', '<', $targetDate)
                    ->get();

        // QUERY 4: Ambil Mutasi Internal Sekaligus
        $allMutations = InternalMutation::whereIn('branch_id', $branchIds)
                    ->whereDate('transaction_date', '>=', $minDate)
                    ->whereDate('transaction_date', '<', $targetDate)
                    ->get();

        $totalCash = 0;
        $totalStocks = []; 

        foreach ($branchIds as $id) {
            $cap = isset($allCapitals[$id]) ? $allCapitals[$id]->first() : null;
            if (!$cap) continue; 

            $bCash = $cap->amount;
            $bStocks = $cap->forex_stocks ?? [];
            $capDate = $cap->date;

            $myTrx = $allTrx->where('branch_id', $id)->filter(function($item) use ($capDate) {
                return $item->created_at >= $capDate;
            });

            $bCash += ($myTrx->where('payment_method', 'CASH')->where('type', 'sell')->sum('total_idr'));
            $bCash -= ($myTrx->where('payment_method', 'CASH')->where('type', 'buy')->sum('total_idr'));

            $myExp = $allExpenses->where('branch_id', $id)->filter(function($item) use ($capDate) {
                return $item->date >= $capDate;
            });
            $bCash -= $myExp->sum('amount');

            $myMut = $allMutations->where('branch_id', $id)->filter(function($item) use ($capDate) {
                return $item->transaction_date >= $capDate;
            });
            $bCash += $myMut->where('type', 'bank_to_cash')->sum('amount');
            $bCash -= $myMut->where('type', 'cash_to_bank')->sum('amount');

            foreach ($bStocks as $code => $stk) {
                $fxTrx = $myTrx->where('currency', $code);
                $buyQty = $fxTrx->where('type', 'buy')->sum('amount_foreign');
                $buyIdr = $fxTrx->where('type', 'buy')->sum('total_idr');
                $sellQty = $fxTrx->where('type', 'sell')->sum('amount_foreign');

                $awalVal = $stk['qty'] * $stk['rate'];
                $totalQtyIn = $stk['qty'] + $buyQty;
                $totalValIn = $awalVal + $buyIdr;
                $avgRate = ($totalQtyIn != 0) ? ($totalValIn / $totalQtyIn) : 0;
                $endQty = $stk['qty'] + $buyQty - $sellQty;

                $bStocks[$code]['qty'] = $endQty;
                $bStocks[$code]['rate'] = $avgRate;
            }

            $totalCash += $bCash;
            foreach ($bStocks as $code => $stk) {
                if (!isset($totalStocks[$code])) $totalStocks[$code] = ['qty'=>0, 'val'=>0];
                $totalStocks[$code]['qty'] += $stk['qty'];
                $totalStocks[$code]['val'] += ($stk['qty'] * $stk['rate']);
            }
        }

        $finalStocks = [];
        foreach ($totalStocks as $code => $dt) {
            $finalStocks[$code] = [
                'qty' => $dt['qty'],
                'rate' => ($dt['qty'] != 0) ? ($dt['val'] / $dt['qty']) : 0
            ];
        }

        return ['cash' => $totalCash, 'stocks' => $finalStocks];
    }
}