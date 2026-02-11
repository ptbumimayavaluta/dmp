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
use Illuminate\Support\Facades\DB; 

class MutationController extends Controller
{
    /**
     * 1. MUTASI HARIAN (Daily Mutation)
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

        // Filter User
        $activeCashiers = [];
        if ($user->role === 'admin' || $user->role === 'owner') {
            $cashierIds = Transaction::whereDate('created_at', $filterDate)
                            ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                            ->distinct()->pluck('user_id');
            $activeCashiers = User::select('id', 'name')->whereIn('id', $cashierIds)->get();
        }

        // --- 1. SALDO AWAL (REAL FISIK) ---
        // Menggunakan Logic Akumulasi (Fix Saldo Awal Hari Esok)
        $startData = $this->getAccumulatedStart($filterDate, $branchId);
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        $checkpointDate = $filterDate;

        // --- 2. TRANSAKSI HARIAN ---
        $qTrx = Transaction::whereDate('created_at', $filterDate);
        if($branchId && $branchId != -1) $qTrx->where('branch_id', $branchId);
        if ($userId) $qTrx->where('user_id', $userId);
        
        $trxAll = $qTrx->get(); // Ambil SEMUA transaksi (Tunai & Transfer)
        
        // A. DATA TAMPILAN (VOLUME TOTAL - CASH + TRANSFER)
        // Sesuai request: Tampilkan TOTAL agar terlihat volume bisnis
        $displayPembelian = $trxAll->where('type', 'buy')->sum('total_idr'); 
        $displayPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');
        
        // B. DATA REAL CASH (HANYA YANG TUNAI)
        // Ini dipakai untuk menghitung Saldo Akhir Fisik yang benar
        $realCashBuy  = $trxAll->where('type', 'buy')->where('payment_method', 'CASH')->sum('total_idr');
        $realCashSell = $trxAll->where('type', 'sell')->where('payment_method', 'CASH')->sum('total_idr');
        
        // C. BIAYA & MUTASI BANK
        $qCost = Expense::whereDate('date', $filterDate);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereDate('transaction_date', $filterDate);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        // Tarik Bank = Uang Fisik MASUK
        $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        // Setor Bank = Uang Fisik KELUAR
        $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        // --- [HITUNG SALDO AKHIR REAL] ---
        // Rumus: Awal + (JualTunai + TarikBank) - (BeliTunai + SetorBank + Biaya)
        $totalCashIn  = $realCashSell + $bankToCash;
        $totalCashOut = $realCashBuy + $cashToBank + $expense;
        
        $endCash = $startCash + $totalCashIn - $totalCashOut;

        // --- 3. MUTASI BANK ---
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        // Ambil transaksi Transfer Khusus Bank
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

            // Histori Saldo Bank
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

            // Mutasi Hari Ini
            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(fn($i) => str_starts_with($i->created_at, $filterDate));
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

        // --- 4. VALAS ---
        $currencyReport = $this->calculateForexMutation($trxAll, $checkpointStocks, $checkpointDate, $filterDate, $filterDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        // --- DATA FINAL KE VIEW ---
        $brankas = [
            'start' => $startCash, 
            'in' => $displayPembelian,  // Tampilan: TOTAL PEMBELIAN (Volume)
            'out' => $displayPenjualan, // Tampilan: TOTAL PENJUALAN (Volume)
            'expense' => $expense, 
            'end' => $endCash, // Saldo Akhir: REAL FISIK (Akurat)
            
            // Asset Calculation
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
     * 2. MUTASI BULANAN
     */
    public function monthly(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));
        $user = Auth::user();
        
        $branches = Branch::select('id', 'name')->get();
        
        // Logika Hak Akses (Kasir Terkunci, Admin Bebas)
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
        
        // Tentukan Range Tanggal (Tgl 1 s/d Akhir Bulan)
        // PENTING: Start Date dikunci ke Tanggal 1 agar Stok Awal konsisten.
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // --- 1. HITUNG SALDO AWAL (GABUNGAN SQL) ---
        // Logic: Ambil akumulasi saldo sampai detik sebelum Tgl 1 Bulan ini.
        // Jika pilih SEMUA CABANG, fungsi ini otomatis menjumlahkan saldo real semua cabang.
        $startData = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks']; // Stok Real pada Tgl 1
        $checkpointDate = $startDate->format('Y-m-d');

        // --- 2. TRANSAKSI BULAN INI (In & Out) ---
        $qTrx = Transaction::whereBetween('created_at', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qTrx->where('branch_id', $branchId);
        $trxAll = $qTrx->get();
        
        // A. DATA TAMPILAN (VOLUME BISNIS)
        $displayPembelian = $trxAll->where('type', 'buy')->sum('total_idr'); 
        $displayPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');
        
        // B. DATA REAL CASH (Arus Kas Tunai)
        $realCashBuy  = $trxAll->where('type', 'buy')->where('payment_method', 'CASH')->sum('total_idr');
        $realCashSell = $trxAll->where('type', 'sell')->where('payment_method', 'CASH')->sum('total_idr');
        
        // C. BIAYA OPERASIONAL & MUTASI INTERNAL
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount'); 

        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        // Bank to Cash = Uang Tunai Masuk
        $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount'); 
        // Cash to Bank = Uang Tunai Keluar
        $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount'); 

        // HITUNG SALDO AKHIR REAL
        $totalCashIn  = $realCashSell + $bankToCash;
        $totalCashOut = $realCashBuy + $cashToBank + $expense;
        $endCash = $startCash + $totalCashIn - $totalCashOut;

        // --- 3. MUTASI BANK ---
        $bankReport = $this->calculateBankMutation($startDate, $endDate, $branchId, $userId);
        $totalBankStart = collect($bankReport)->sum('start');
        $totalBankIn    = collect($bankReport)->sum('in');
        $totalBankOut   = collect($bankReport)->sum('out');
        $totalBankEnd   = collect($bankReport)->sum('end');

        // --- 4. VALAS ---
        $currencyReport = $this->calculateForexMutation($trxAll, $checkpointStocks, $checkpointDate, $startDate, $endDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        // Data Ringkasan untuk View
        $brankas = [
            'start' => $startCash, 
            'in' => $displayPembelian, 
            'out' => $displayPenjualan, 
            'expense' => $expense, 
            'end' => $endCash,
            'start_asset' => $startCash + $totalBankStart + $valStartTotal,
            'end_asset' => $endCash + $totalBankEnd + $valEndTotal,
            'end_valas' => $valEndTotal, 'end_bank' => $totalBankEnd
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
    // HELPER FUNCTIONS (Fungsi Pendukung)
    // =========================================================================

    private function getBankAccounts() {
        return ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%BANK%')
                  ->orWhere('name', 'LIKE', '%BCA%')
                  ->orWhere('name', 'LIKE', '%MANDIRI%')
                  ->orWhere('name', 'LIKE', '%BNI%')
                  ->orWhere('name', 'LIKE', '%BRI%');
            })->get();
    }

    /**
     * HITUNG MUTASI BANK (REUSABLE UNTUK HARIAN & BULANAN)
     */
    private function calculateBankMutation($startDate, $endDate, $branchId, $userId) {
        // Normalisasi tanggal agar bisa dipakai untuk query 'between' dan 'compare'
        $startStr = $startDate instanceof Carbon ? $startDate->format('Y-m-d') : $startDate;
        $endStr   = $endDate instanceof Carbon ? $endDate->format('Y-m-d') : $endDate;
        
        $bankAccounts = $this->getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        // Query Transaksi Bank (Transfer)
        $allBankTrx = Transaction::whereIn('bank_account_id', $bankIds)
                        ->where('payment_method', 'TRANSFER')
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->when($userId, fn($q) => $q->where('user_id', $userId)) 
                        ->get();

        // Query Mutasi Internal (Setor/Tarik)
        $allBankMut = InternalMutation::whereIn('bank_account_id', $bankIds)
                        ->when($branchId && $branchId != -1, fn($q) => $q->where('branch_id', $branchId))
                        ->get();

        $bankReport = [];

        foreach ($bankAccounts as $bank) {
            $manualOpening = $bank->opening_balance ?? 0; // Saldo awal dari setting COA (biasanya 0 jika sudah jalan lama)

            // Hitung Histori (Saldo sebelum Start Date)
            // Logic: Awal = Manual + (Jual Transfer + Setor Tunai) - (Beli Transfer + Tarik Tunai)
            $histTrxSell = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $startStr . ' 00:00:00')
                            ->where('type', 'sell')->sum('total_idr');
            
            $histTrxBuy = $allBankTrx->where('bank_account_id', $bank->id)
                            ->where('created_at', '<', $startStr . ' 00:00:00')
                            ->where('type', 'buy')->sum('total_idr');
            
            $histMutIn = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $startStr)
                            ->where('type', 'cash_to_bank')->sum('amount'); 
            
            $histMutOut = $allBankMut->where('bank_account_id', $bank->id)
                            ->where('transaction_date', '<', $startStr)
                            ->where('type', 'bank_to_cash')->sum('amount');

            $bankStart = $manualOpening + ($histTrxSell - $histTrxBuy) + ($histMutIn - $histMutOut);

            // Hitung Mutasi Periode Ini
            $todayTrx = $allBankTrx->where('bank_account_id', $bank->id)
                            ->filter(fn($i) => $i->created_at >= $startStr . ' 00:00:00' && $i->created_at <= $endStr . ' 23:59:59');
            $bankInTrx = $todayTrx->where('type', 'sell')->sum('total_idr');
            $bankOutTrx = $todayTrx->where('type', 'buy')->sum('total_idr');

            $todayMut = $allBankMut->where('bank_account_id', $bank->id)
                            ->filter(function ($item) use ($startStr, $endStr) {
                                $d = $item->transaction_date;
                                return $d >= $startStr && $d <= $endStr;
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
        }
        return $bankReport;
    }

    /**
     * CALCULATE FOREX MUTATION
     * Menghitung Stok Awal, Beli, Jual, dan Stok Akhir Valas.
     * Menggunakan Weighted Average untuk Rate.
     */
    private function calculateForexMutation($transactions, $checkpointStocks, $checkpointDate, $periodStart, $periodEnd, $branchId) {
        $currencies = Currency::where('is_active', 1)->orderBy('id', 'asc')->get();
        $report = [];

        foreach($currencies as $curr) {
            $code = $curr->code;
            
            // Ambil stok dari Checkpoint (Hasil fungsi getAccumulatedStart)
            $stockData = $checkpointStocks[$code] ?? ['qty' => 0, 'rate' => 0];
            $qtyAwal = $stockData['qty'];
            $rateModal = $stockData['rate'];

            // Jika checkpoint date lebih lama dari periode start, kita perlu "memajukan" stok sampai periode start
            // Ini terjadi jika Modal Awal diset jauh di masa lalu.
            if (Carbon::parse($periodStart)->format('Y-m-d') > $checkpointDate) {
                $prevStockTrx = Transaction::where('currency', $code)
                                ->whereDate('created_at', '>=', $checkpointDate)
                                ->where('created_at', '<', $periodStart);
                if($branchId && $branchId != -1) $prevStockTrx->where('branch_id', $branchId);
                
                $prevTrxGet = $prevStockTrx->get(); 
                
                // Replay Transaksi Gap
                foreach($prevTrxGet as $pTrx) {
                    if ($pTrx->type == 'buy') {
                        $totalVal = ($qtyAwal * $rateModal) + $pTrx->total_idr;
                        $totalQty = $qtyAwal + $pTrx->amount_foreign;
                        if ($totalQty > 0) $rateModal = $totalVal / $totalQty; // Update Average Rate
                        $qtyAwal += $pTrx->amount_foreign;
                    } elseif ($pTrx->type == 'sell') {
                        $qtyAwal -= $pTrx->amount_foreign;
                    }
                }
            }

            $valStartItem = $qtyAwal * $rateModal;
            
            // Ambil Transaksi PERIODE INI untuk mata uang ini
            $trxCurr = $transactions->where('currency', $code)->sortBy('created_at');
            
            $beliQtyTotal = 0; $beliIdrTotal = 0;
            $jualQtyTotal = 0; $jualIdrTotal = 0;
            $runningQty = $qtyAwal;
            $runningRate = $rateModal;

            foreach ($trxCurr as $trx) {
                if ($trx->type === 'buy') {
                    $oldValuation = $runningQty * $runningRate;
                    $newBuyVal = $trx->total_idr; 
                    $totalQty = $runningQty + $trx->amount_foreign;
                    
                    // Hitung Rate Baru (Weighted Average)
                    if ($totalQty != 0) {
                        $runningRate = ($oldValuation + $newBuyVal) / $totalQty;
                    } else {
                        $runningRate = 0;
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

            $qtyAkhir = $runningQty;
            $avgRateAkhir = $runningRate;
            $valEndItem = $qtyAkhir * $avgRateAkhir;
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
     * [OPTIMIZED] FUNGSI HITUNG SALDO & STOK AWAL (GABUNGAN SEMUA CABANG)
     * * Logika:
     * 1. Jika Admin pilih "Semua Cabang" ($branchId null), fungsi ini akan me-looping SEMUA cabang.
     * 2. Untuk setiap cabang, ia mencari Modal Awal (InitialCapital) terakhir.
     * 3. Ia menjumlahkan semua transaksi sejak Modal Awal s/d Target Date.
     * 4. Hasil akhirnya adalah TOTAL Saldo Fisik & TOTAL Stok Valas gabungan seluruh perusahaan pada Target Date.
     */
    private function getAccumulatedStart($targetDate, $branchId) {
        // Jika branchId dipilih, gunakan array 1 item. Jika tidak, ambil semua ID cabang.
        if ($branchId && $branchId != -1) {
            $branchIds = [$branchId];
        } else {
            $branchIds = Branch::pluck('id')->toArray();
        }

        $allCurrencies = Currency::where('is_active', 1)->get();
        
        $totalCash = 0; // Penampung Total Uang Fisik (IDR)
        $totalStocks = []; // Penampung Total Stok Valas (Qty & Valuasi)

        // LOOPING SETIAP CABANG
        foreach ($branchIds as $bId) {
            // 1. Ambil Modal Awal Terakhir Cabang Ini
            $lastCap = InitialCapital::where('branch_id', $bId)
                        ->whereDate('date', '<=', $targetDate)
                        ->orderBy('date', 'desc')
                        ->first();
            
            $startCash = $lastCap ? $lastCap->amount : 0;
            $dateCash  = $lastCap ? $lastCap->date : '2000-01-01';
            
            // Stok bawaan dari Modal Awal
            $capStocks = ($lastCap && $lastCap->forex_stocks) 
                ? (is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks)
                : [];

            // 2. HITUNG PERGERAKAN KAS (Sejak Modal Awal s/d Target Date)
            
            // Masuk: Jual Valas Cash
            $cashIn = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->where('created_at', '<', $targetDate . ' 00:00:00') 
                        ->where('payment_method', 'CASH')
                        ->where('type', 'sell')->sum('total_idr');

            // Keluar: Beli Valas Cash
            $cashOut = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->where('created_at', '<', $targetDate . ' 00:00:00')
                        ->where('payment_method', 'CASH')
                        ->where('type', 'buy')->sum('total_idr');
            
            // Keluar: Biaya Operasional
            $expenses = Expense::where('branch_id', $bId)
                        ->where('date', '>=', $dateCash)
                        ->where('date', '<', $targetDate)
                        ->sum('amount');

            // Mutasi Internal: Tarik/Setor Bank
            $qMut = InternalMutation::where('branch_id', $bId)
                        ->where('transaction_date', '>=', $dateCash)
                        ->where('transaction_date', '<', $targetDate);
            
            $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount'); // Masuk
            $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount'); // Keluar
            
            // SALDO AKHIR CABANG INI PADA TARGET DATE
            $branchEndCash = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank;
            
            // Tambahkan ke Total Perusahaan
            $totalCash += $branchEndCash;

            // 3. HITUNG MUTASI STOK VALAS (Cabang Ini)
            foreach ($allCurrencies as $curr) {
                $code = $curr->code;
                $sData = $capStocks[$code] ?? ['qty' => 0, 'rate' => 0];
                $qty = $sData['qty'];
                $avgRate = $sData['rate'];

                // Cari transaksi valas di "Gap" waktu
                $trxGap = Transaction::where('branch_id', $bId)
                            ->where('currency', $code)
                            ->where('created_at', '>=', $dateCash . ' 00:00:00')
                            ->where('created_at', '<', $targetDate . ' 00:00:00')
                            ->orderBy('created_at')
                            ->get(); 

                foreach ($trxGap as $t) {
                    if ($t->type == 'buy') {
                        $valBefore = $qty * $avgRate;
                        $valNew = $t->total_idr;
                        $qty += $t->amount_foreign;
                        if ($qty > 0) $avgRate = ($valBefore + $valNew) / $qty;
                        else $avgRate = 0;
                    } else {
                        $qty -= $t->amount_foreign;
                    }
                }

                // Kumpulkan Stok ke Array Total
                if (!isset($totalStocks[$code])) $totalStocks[$code] = ['qty'=>0, 'val'=>0];
                
                $totalStocks[$code]['qty'] += $qty;
                // Kita simpan Valuasinya (IDR), bukan Rate-nya. 
                // Nanti Rate Rata-rata Global dihitung di akhir loop cabang.
                $totalStocks[$code]['val'] += ($qty * $avgRate);
            }
        }

        // REKAP AKHIR STOK GLOBAL (Rata-rata Tertimbang Antar Cabang)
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