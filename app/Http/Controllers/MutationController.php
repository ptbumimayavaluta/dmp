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

        // --- 1. SALDO AWAL (GABUNGAN) ---
        $startData = $this->getAccumulatedStart($filterDate, $branchId);
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        $checkpointDate = $filterDate;

        // --- 2. TRANSAKSI HARIAN ---
        $qTrxCash = Transaction::whereDate('created_at', $filterDate)->where('payment_method', 'CASH');
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        if ($userId) $qTrxCash->where('user_id', $userId);
        
        $trxCash = $qTrxCash->get();
        
        // [CUSTOM DISPLAY] Hijau = Pembelian (Buy), Merah = Penjualan (Sell)
        $cashInDisplay  = $trxCash->where('type', 'buy')->sum('total_idr'); 
        $cashOutDisplay = $trxCash->where('type', 'sell')->sum('total_idr');
        
        $qCost = Expense::whereDate('date', $filterDate);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereDate('transaction_date', $filterDate);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        // Total Tampilan (Visual)
        $totalInDisplay = $cashInDisplay + $restockIn; 
        $totalOutDisplay = $cashOutDisplay + $depositOut;

        // [KOREKSI SALDO] Rumus Saldo Real: Awal + (Jual+Restock) - (Beli+Setor) - Biaya
        $realCashIn = $cashOutDisplay + $restockIn; 
        $realCashOut = $cashInDisplay + $depositOut;
        $endCash = $startCash + $realCashIn - $realCashOut - $expense;

        // --- 3. MUTASI BANK ---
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
        $qTrxAll = Transaction::whereDate('created_at', $filterDate);
        if($branchId && $branchId != -1) $qTrxAll->where('branch_id', $branchId);
        if ($userId) $qTrxAll->where('user_id', $userId);
        $allTransactions = $qTrxAll->get();

        $currencyReport = $this->calculateForexMutation($allTransactions, $checkpointStocks, $checkpointDate, $filterDate, $filterDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        $brankas = [
            'start' => $startCash, 'in' => $totalInDisplay, 'out' => $totalOutDisplay, 
            'expense' => $expense, 'end' => $endCash,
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
     * [FIXED] Akumulasi Modal Tengah Bulan & Tampilan Warna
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
        
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // --- 1. KAS FISIK & MODAL ---
        $startData = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        
        // [FIX LOGIC] Jika Saldo Awal 0, Cari Modal di Tengah Bulan Ini
        // Dan lakukan AKUMULASI jika pilih Semua Cabang
        if ($startData['cash'] == 0 && empty($startData['stocks'])) {
             $qCap = InitialCapital::whereBetween('date', [$startDate, $endDate]);
             
             if ($branchId && $branchId != -1) {
                 $qCap->where('branch_id', $branchId);
             }
             
             // Ambil semua modal yang ada di bulan ini
             $capsInMonth = $qCap->orderBy('date', 'asc')->get();
             
             // Proses Akumulasi Unik per Cabang
             $processedBranches = [];
             foreach ($capsInMonth as $cap) {
                 // Hanya ambil modal PERTAMA untuk setiap cabang
                 if (!in_array($cap->branch_id, $processedBranches)) {
                     $startData['cash'] += $cap->amount;
                     
                     // Gabung Stok Valas
                     $stocks = $cap->forex_stocks ?? [];
                     foreach ($stocks as $code => $val) {
                         if (!isset($startData['stocks'][$code])) {
                             $startData['stocks'][$code] = ['qty' => 0, 'val' => 0];
                         }
                         $startData['stocks'][$code]['qty'] += $val['qty'];
                         // Simpan valuasi sementara (Qty x Rate)
                         $startData['stocks'][$code]['val'] += ($val['qty'] * $val['rate']);
                     }
                     
                     $processedBranches[] = $cap->branch_id;
                 }
             }
             
             // Hitung balik rate rata-rata gabungan
             foreach ($startData['stocks'] as $code => $dt) {
                 if (isset($dt['val']) && $dt['qty'] > 0) {
                     $startData['stocks'][$code]['rate'] = $dt['val'] / $dt['qty'];
                     unset($startData['stocks'][$code]['val']);
                 } elseif (!isset($dt['rate'])) {
                     $startData['stocks'][$code]['rate'] = 0;
                 }
             }
        }
        
        $startCash = $startData['cash'];
        $checkpointStocks = $startData['stocks'];
        $checkpointDate = $startDate->format('Y-m-d');

        // --- TRANSAKSI BULAN INI ---
        $qTrxCash = Transaction::whereBetween('created_at', [$startDate, $endDate])->where('payment_method', 'CASH');
        // Jika branchId null, ini otomatis ambil SEMUA cabang (Akumulasi)
        if($branchId && $branchId != -1) $qTrxCash->where('branch_id', $branchId);
        $trxCash = $qTrxCash->get();
        
        // [CUSTOM DISPLAY] Hijau = Pembelian, Merah = Penjualan
        $cashInDisplay  = $trxCash->where('type', 'buy')->sum('total_idr'); 
        $cashOutDisplay = $trxCash->where('type', 'sell')->sum('total_idr');
        
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount');

        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $restockIn = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
        $depositOut = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

        $totalInDisplay = $cashInDisplay + $restockIn;
        $totalOutDisplay = $cashOutDisplay + $depositOut;

        // [KOREKSI SALDO AKHIR]
        $realCashIn = $cashOutDisplay + $restockIn;
        $realCashOut = $cashInDisplay + $depositOut;
        $endCash = $startCash + $realCashIn - $realCashOut - $expense;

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

        // --- 3. VALAS ---
        $qTrxAll = Transaction::whereBetween('created_at', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qTrxAll->where('branch_id', $branchId);
        $allTransactions = $qTrxAll->get();

        $currencyReport = $this->calculateForexMutation($allTransactions, $checkpointStocks, $checkpointDate, $startDate, $endDate, $branchId);
        $valEndTotal = collect($currencyReport)->sum('akhir.valuation');
        $valStartTotal = collect($currencyReport)->sum('awal.total');

        // DATA VIEW (Tampilan ditukar sesuai request)
        $brankas = [
            'start' => $startCash, 
            'in' => $totalInDisplay, // Hijau = Pembelian
            'out' => $totalOutDisplay, // Merah = Penjualan
            'expense' => $expense, 
            'end' => $endCash, // Saldo tetap Akurat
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

    // --- HELPER FUNCTIONS ---

    private function getBankAccounts() {
        return ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%BANK%')->orWhere('name', 'LIKE', '%BCA%')->orWhere('name', 'LIKE', '%MANDIRI%')->orWhere('name', 'LIKE', '%BNI%')->orWhere('name', 'LIKE', '%BRI%');
            })->get();
    }

    private function calculateForexMutation($transactions, $checkpointStocks, $checkpointDate, $periodStart, $periodEnd, $branchId) {
        // Ambil semua mata uang aktif
        $currencies = Currency::where('is_active', 1)->orderBy('id', 'asc')->get();

        $report = [];

        foreach($currencies as $curr) {
            $code = $curr->code;
            
            // 1. AMBIL DATA STOK AWAL (JANGAN DIHAPUS)
            $stockData = $checkpointStocks[$code] ?? ['qty' => 0, 'rate' => 0];
            $qtyAwal = $stockData['qty'];
            $rateModal = $stockData['rate'];

            // 2. HITUNG MUNDUR JIKA PERLU (Sama seperti logika asli Bapak)
            // Jika tanggal laporan > tanggal checkpoint, hitung transaksi diantaranya
            if (Carbon::parse($periodStart)->format('Y-m-d') > $checkpointDate) {
                $prevStockTrx = Transaction::where('currency', $code)
                                ->whereDate('created_at', '>=', $checkpointDate)
                                ->where('created_at', '<', $periodStart);
                if($branchId && $branchId != -1) $prevStockTrx->where('branch_id', $branchId);
                
                // Ambil data untuk penyesuaian stok awal
                $prevTrxGet = $prevStockTrx->get(); // Perbaikan: Ambil collection dulu
                
                // Loop untuk update rate modal periode gap (GAP PERIOD)
                foreach($prevTrxGet as $pTrx) {
                    if ($pTrx->type == 'buy') {
                        $totalVal = ($qtyAwal * $rateModal) + $pTrx->total_idr;
                        $totalQty = $qtyAwal + $pTrx->amount_foreign;
                        if ($totalQty > 0) $rateModal = $totalVal / $totalQty;
                        $qtyAwal += $pTrx->amount_foreign;
                    } elseif ($pTrx->type == 'sell') {
                        $qtyAwal -= $pTrx->amount_foreign;
                    }
                }
            }

            // 3. MULAI HITUNGAN UTAMA (MOVING AVERAGE - PER TRANSAKSI)
            $valStartItem = $qtyAwal * $rateModal;

            // Ambil transaksi hari ini & URUTKAN WAKTU
            $trxCurr = $transactions->where('currency', $code)->sortBy('created_at');
            
            // Variabel Laporan
            $beliQtyTotal = 0; $beliIdrTotal = 0;
            $jualQtyTotal = 0; $jualIdrTotal = 0;
            
            // Variabel Running (Bergerak)
            $runningQty = $qtyAwal;
            $runningRate = $rateModal;

            foreach ($trxCurr as $trx) {
                if ($trx->type === 'buy') {
                    // BELI: Update Rate Modal (Weighted Average)
                    $oldValuation = $runningQty * $runningRate;
                    $newBuyVal = $trx->total_idr; // Pakai Rate Deal
                    
                    $totalQty = $runningQty + $trx->amount_foreign;
                    
                    if ($totalQty != 0) {
                        $runningRate = ($oldValuation + $newBuyVal) / $totalQty;
                    } else {
                        $runningRate = 0; // Reset jika stok 0
                    }
                    
                    $runningQty += $trx->amount_foreign;

                    // Akumulasi Laporan
                    $beliQtyTotal += $trx->amount_foreign;
                    $beliIdrTotal += $trx->total_idr;

                } elseif ($trx->type === 'sell') {
                    // JUAL: Rate Modal TETAP, Stok Berkurang
                    $runningQty -= $trx->amount_foreign;

                    // Akumulasi Laporan
                    $jualQtyTotal += $trx->amount_foreign;
                    $jualIdrTotal += $trx->total_idr;
                }
            }

            // 4. HASIL AKHIR
            $qtyAkhir = $runningQty;
            $avgRateAkhir = $runningRate;
            $valEndItem = $qtyAkhir * $avgRateAkhir;
            
            // Hitung Profit Gross (Selisih Valuasi + Cash Masuk - Cash Keluar)
            // Rumus: (Nilai Aset Akhir + Uang Hasil Jual) - (Nilai Aset Awal + Uang Buat Beli)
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

    private function getAccumulatedStart($targetDate, $branchId) {
        // Tentukan lingkup cabang (Satu atau Semua)
        if ($branchId && $branchId != -1) {
            $branchIds = [$branchId];
        } else {
            $branchIds = Branch::pluck('id')->toArray();
        }

        $allCurrencies = Currency::where('is_active', 1)->get();
        
        $totalCash = 0;
        $totalStocks = []; 

        // LOOPING SETIAP CABANG (Penting agar perhitungan modal & mutasi tidak tercampur antar cabang)
        foreach ($branchIds as $bId) {
            // 1. Ambil Modal Awal Terakhir di Cabang Ini
            $lastCap = InitialCapital::where('branch_id', $bId)
                        ->whereDate('date', '<=', $targetDate)
                        ->orderBy('date', 'desc')
                        ->first();
            
            $startCash = $lastCap ? $lastCap->amount : 0;
            $dateCash  = $lastCap ? $lastCap->date : '2000-01-01'; // Titik Checkpoint
            
            // Parse Stok Valas Modal Awal
            $capStocks = ($lastCap && $lastCap->forex_stocks) 
                ? (is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks)
                : [];

            // 2. HITUNG MUTASI KAS (Sejak Modal Awal s/d Kemarin)
            
            // Masuk: Jual Valas (Sell) -> Uang Masuk Laci
            $cashIn = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->where('created_at', '<', $targetDate . ' 00:00:00') // Stop sebelum hari ini dimulai
                        ->where('payment_method', 'CASH')
                        ->where('type', 'sell')->sum('total_idr');

            // Keluar: Beli Valas (Buy) -> Uang Keluar Laci
            $cashOut = Transaction::where('branch_id', $bId)
                        ->where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->where('created_at', '<', $targetDate . ' 00:00:00')
                        ->where('payment_method', 'CASH')
                        ->where('type', 'buy')->sum('total_idr');
            
            // [FIX PENTING]: Biaya Operasional (Expense) -> Uang Keluar Laci
            // Sebelumnya ini mungkin terlewat atau salah filter tanggal
            $expenses = Expense::where('branch_id', $bId)
                        ->where('date', '>=', $dateCash)
                        ->where('date', '<', $targetDate)
                        ->sum('amount');

            // Mutasi Internal: Tarik/Setor Bank
            $mutations = InternalMutation::where('branch_id', $bId)
                        ->where('transaction_date', '>=', $dateCash)
                        ->where('transaction_date', '<', $targetDate)
                        ->get();
            
            $bankToCash = $mutations->where('type', 'bank_to_cash')->sum('amount'); // Masuk
            $cashToBank = $mutations->where('type', 'cash_to_bank')->sum('amount'); // Keluar
            
            // RUMUS SALDO AKHIR KEMARIN (Menjadi Saldo Awal Hari Ini)
            // Start + Masuk - Keluar - BIAYA + TarikBank - SetorBank
            $branchEndCash = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank;
            
            // Tambahkan ke Total Gabungan (Jika pilih semua cabang)
            $totalCash += $branchEndCash;

            // 3. HITUNG MUTASI STOK VALAS (Logic Average Rate)
            foreach ($allCurrencies as $curr) {
                $code = $curr->code;
                
                // Ambil Stok Modal
                $sData = $capStocks[$code] ?? ['qty' => 0, 'rate' => 0];
                $qty = $sData['qty'];
                $avgRate = $sData['rate'];

                // Ambil Transaksi Gap (Antara Modal s/d Kemarin)
                $trxGap = Transaction::where('branch_id', $bId)
                            ->where('currency', $code)
                            ->where('created_at', '>=', $dateCash . ' 00:00:00')
                            ->where('created_at', '<', $targetDate . ' 00:00:00')
                            ->orderBy('created_at')
                            ->get(); 

                foreach ($trxGap as $t) {
                    if ($t->type == 'buy') {
                        // Beli: Update Rate Rata-rata
                        $valBefore = $qty * $avgRate;
                        $valNew = $t->total_idr;
                        $qty += $t->amount_foreign;
                        
                        if ($qty > 0) $avgRate = ($valBefore + $valNew) / $qty;
                        else $avgRate = 0;

                    } else {
                        // Jual: Qty berkurang, Rate tetap
                        $qty -= $t->amount_foreign;
                    }
                }

                // Gabungkan ke Total Global
                if (!isset($totalStocks[$code])) $totalStocks[$code] = ['qty'=>0, 'val'=>0];
                
                $totalStocks[$code]['qty'] += $qty;
                // Kita simpan Valuasi Total (Qty * Rate) agar bisa dirata-rata ulang nanti
                $totalStocks[$code]['val'] += ($qty * $avgRate);
            }
        }

        // Finalisasi Stok Gabungan (Hitung Rate Rata-rata Global)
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