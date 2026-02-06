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
     */
    public function daily(Request $request)
    {
        $user = Auth::user();
        $filterDate = $request->input('date', date('Y-m-d'));
        
        // --- 1. FILTER CABANG (DIPERBAIKI DENGAN LOGIKA ANTI-BOCOR) ---
        $branches = Branch::select('id', 'name')->get();
        
        if ($user->role === 'cashier') {
            // A. Cek kolom branch_id di tabel users
            $branchId = $user->branch_id;
            // B. Jika kosong, cek tabel relasi
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                $branchId = $firstBranch ? $firstBranch->id : null;
            }
            // C. Jika masih kosong, set ke -1 (Agar hasil query KOSONG, bukan SEMUA)
            if (!$branchId) {
                $branchId = -1;
            }
        } else {
            // Admin/Owner bebas pilih
            $branchId = $request->input('branch_id');
        }

        $userId = $request->input('user_id');

        // Ambil list kasir yang aktif transaksi hari itu (Untuk Filter User)
        $activeCashiers = [];
        if ($user->role === 'admin' || $user->role === 'owner') {
            $cashierIds = Transaction::whereDate('created_at', $filterDate)
                            ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                            ->distinct()->pluck('user_id');
            $activeCashiers = User::select('id', 'name')->whereIn('id', $cashierIds)->get();
        }

        // --- 2. LOGIKA KAS FISIK ---
        // Query Modal Awal: Harus ketat pada branch_id
        $startData = $this->getAccumulatedStart($filterDate, $branchId);
        
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        
        // Kita set checkpointDate = filterDate karena fungsi di atas 
        // sudah memajukan (rollover) saldo tepat sampai jam 00:00 hari ini.
        $checkpointDate = $filterDate;

        // B. Mutasi Hari Ini
        // 1. Jual Beli
        $qTrxCash = Transaction::whereDate('created_at', $filterDate)->where('payment_method', 'CASH');
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        if ($userId) $qTrxCash->where('user_id', $userId);
        
        $trxCash = $qTrxCash->get();
        $cashIn  = $trxCash->where('type', 'sell')->sum('total_idr');
        $cashOut = $trxCash->where('type', 'buy')->sum('total_idr');
        
        // 2. Biaya Ops
        $qCost = Expense::whereDate('date', $filterDate);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        // 3. [INTERNAL] Mutasi Hari Ini (Restocking)
        $qMut = InternalMutation::whereDate('transaction_date', $filterDate);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        // Total
        $totalIn = $cashIn + $restockIn; 
        $totalOut = $cashOut + $depositOut;
        $endCash = $startCash + $totalIn - $totalOut - $expense;

        // --- 3. LOGIKA BANK ---
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        // Ambil Data Sekaligus (Optimasi N+1 Query)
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

            // A. Histori (Sebelum Hari Ini)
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

            // B. Hari Ini (Sesuai Filter Date)
            // Transaksi Hari Ini
            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(function ($item) use ($filterDate) {
                                return str_starts_with($item->created_at, $filterDate);
                            });
            
            $bankInTrx = $todayTrx->where('type', 'sell')->sum('total_idr');
            $bankOutTrx = $todayTrx->where('type', 'buy')->sum('total_idr');

            // Mutasi Internal Hari Ini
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

        // --- 4. LOGIKA VALAS ---
        $qTrxAll = Transaction::whereDate('created_at', $filterDate);
        if($branchId && $branchId != -1) $qTrxAll->where('branch_id', $branchId);
        if ($userId) $qTrxAll->where('user_id', $userId);
        $allTransactions = $qTrxAll->get();

        $currencyReport = $this->calculateForexMutation($allTransactions, $checkpointStocks, $checkpointDate, $filterDate, $filterDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        // DATA VIEW
        $brankas = [
            'start' => $startCash, 
            'in' => $totalIn,    
            'out' => $totalOut, 
            'expense' => $expense, 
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
     */
    public function monthly(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        $user = Auth::user();
        
        $branches = Branch::select('id', 'name')->get();
        
        // --- LOGIKA CABANG ANTI-BOCOR (SAMA DENGAN HARIAN) ---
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

        // --- 1. KAS FISIK ---
        $startData = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        
        // Checkpoint diset ke Awal Bulan, jadi rollover otomatis mati
        // dan sistem hanya menghitung transaksi bulan ini saja.
        $checkpointDate = $startDate->format('Y-m-d');

        // Mutasi Bulan Ini
        // 1. Jual Beli
        $qTrxCash = Transaction::whereBetween('created_at', [$startDate, $endDate])->where('payment_method', 'CASH');
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        $trxCash = $qTrxCash->get();
        $cashIn  = $trxCash->where('type', 'sell')->sum('total_idr');
        $cashOut = $trxCash->where('type', 'buy')->sum('total_idr');
        
        // 2. Biaya
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        // 3. [INTERNAL] Mutasi Internal Bulan Ini
        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        $totalIn = $cashIn + $restockIn;
        $totalOut = $cashOut + $depositOut;
        $endCash = $startCash + $totalIn - $totalOut - $expense;

        // =========================================================================
        // BAGIAN 2: MUTASI BANK
        // =========================================================================
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        // Ambil Data Sekaligus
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

            // A. Histori (Sebelum Awal Bulan Ini)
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

            // B. Hari Ini (Dalam Range Bulan Ini)
            // Transaksi Bulan Ini
            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(function ($item) use ($startDate, $endDate) {
                                return $item->created_at >= $startDate && $item->created_at <= $endDate;
                            });
            
            $bankInTrx = $todayTrx->where('type', 'sell')->sum('total_idr');
            $bankOutTrx = $todayTrx->where('type', 'buy')->sum('total_idr');

            // Mutasi Internal Bulan Ini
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
            'end_valas' => $valEndTotal,
            'end_bank' => $totalBankEnd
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

            // Logika Rollover Stok (Mundur ke belakang jika filter date > checkpoint opname)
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

            // Hitung Mutasi Periode Ini
            $valStartItem = $qtyAwal * $rateModal;
            
            // Filter transaksi berdasarkan mata uang loop saat ini
            $trxCurr = $transactions->where('currency', $code);
            
            $beliQty = $trxCurr->where('type', 'buy')->sum('amount_foreign');
            $beliIdr = $trxCurr->where('type', 'buy')->sum('total_idr');
            $jualQty = $trxCurr->where('type', 'sell')->sum('amount_foreign');
            $jualIdr = $trxCurr->where('type', 'sell')->sum('total_idr');

            $qtyAkhir = $qtyAwal + $beliQty - $jualQty;
            
            // Average Rate Calculation (Metode Average)
            $avgRate = $rateModal; 
            if ($beliQty > 0) { 
                $avgRate = (($qtyAwal * $rateModal) + $beliIdr) / ($qtyAwal + $beliQty); 
            }
            
            $valEndItem = $qtyAkhir * $avgRate;
            
            // Profit Gross (Harga Jual Total - (Qty Jual * Modal Rata2))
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
     * FUNGSI PINTAR: Menghitung Saldo Awal Gabungan (Cash & Valas)
     * secara akurat meski setiap cabang punya tanggal modal berbeda.
     */
    private function getAccumulatedStart($targetDate, $branchId) {
        // 1. Tentukan cabang mana yang mau dihitung
        $branches = ($branchId && $branchId != -1) 
                    ? Branch::where('id', $branchId)->get() 
                    : Branch::all();
        
        $totalCash = 0;
        $totalStocks = []; // Format: Code => ['qty'=>0, 'val'=>0]

        foreach ($branches as $branch) {
            // A. Cari Modal Terakhir untuk cabang ini
            $cap = InitialCapital::where('branch_id', $branch->id)
                    ->whereDate('date', '<=', $targetDate)
                    ->orderBy('date', 'desc')->first();
            
            if (!$cap) continue; // Skip jika cabang ini belum set modal

            $bCash = $cap->amount;
            $bStocks = $cap->forex_stocks ?? [];
            $capDate = $cap->date;

            // B. ROLLOVER: Majukan saldo dari Tgl Modal sampai Target Date
            if ($targetDate > $capDate) {
                // --- 1. CASH: Jual Beli ---
                $cashTrx = Transaction::where('branch_id', $branch->id)
                           ->whereDate('created_at', '>=', $capDate)
                           ->whereDate('created_at', '<', $targetDate)
                           ->where('payment_method', 'CASH')
                           ->get();
                $bCash += ($cashTrx->where('type', 'sell')->sum('total_idr') - $cashTrx->where('type', 'buy')->sum('total_idr'));

                // --- 2. CASH: Biaya Ops ---
                $ops = Expense::where('branch_id', $branch->id)
                       ->whereDate('date', '>=', $capDate)
                       ->whereDate('date', '<', $targetDate)
                       ->sum('amount');
                $bCash -= $ops;

                // --- 3. CASH: Mutasi Internal ---
                $muts = InternalMutation::where('branch_id', $branch->id)
                        ->whereDate('transaction_date', '>=', $capDate)
                        ->whereDate('transaction_date', '<', $targetDate)
                        ->get();
                $bCash += $muts->where('type', 'bank_to_cash')->sum('amount');
                $bCash -= $muts->where('type', 'cash_to_bank')->sum('amount');

                // --- 4. STOCKS: Hitung Pergerakan Valas ---
                foreach ($bStocks as $code => $stk) {
                    $fxTrx = Transaction::where('branch_id', $branch->id)
                             ->where('currency', $code)
                             ->whereDate('created_at', '>=', $capDate)
                             ->whereDate('created_at', '<', $targetDate)
                             ->get();
                    
                    $buyQty = $fxTrx->where('type', 'buy')->sum('amount_foreign');
                    $buyIdr = $fxTrx->where('type', 'buy')->sum('total_idr');
                    $sellQty = $fxTrx->where('type', 'sell')->sum('amount_foreign');

                    // Rumus Average Rate (Periodic)
                    $awalVal = $stk['qty'] * $stk['rate'];
                    $totalQtyIn = $stk['qty'] + $buyQty;
                    $totalValIn = $awalVal + $buyIdr;
                    
                    $avgRate = ($totalQtyIn != 0) ? ($totalValIn / $totalQtyIn) : 0;
                    $endQty = $stk['qty'] + $buyQty - $sellQty;

                    // Simpan Stok Terkini Cabang
                    $bStocks[$code]['qty'] = $endQty;
                    $bStocks[$code]['rate'] = $avgRate;
                }
            }

            // C. Akumulasi ke Global
            $totalCash += $bCash;
            foreach ($bStocks as $code => $stk) {
                if (!isset($totalStocks[$code])) $totalStocks[$code] = ['qty'=>0, 'val'=>0];
                $totalStocks[$code]['qty'] += $stk['qty'];
                $totalStocks[$code]['val'] += ($stk['qty'] * $stk['rate']);
            }
        }

        // D. Hitung Rate Rata-Rata Gabungan (Weighted Average)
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