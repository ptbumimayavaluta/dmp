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
        
        // Range Tanggal: Tgl 1 s/d Akhir Bulan
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
        $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

        // ---------------------------------------------------------------------
        // STEP 1: HITUNG SALDO AKHIR REAL (THE TRUTH)
        // Kita hitung saldo per "Besok Pagi" (Awal bulan depan) untuk mendapatkan
        // saldo akhir bulan ini yang paling akurat, termasuk jika ada reset modal di tgl 5/6.
        // ---------------------------------------------------------------------
        // Menggunakan helper yang sudah ada di file Anda
        $endData = $this->getAccumulatedStart($endDate->copy()->addDay()->format('Y-m-d'), $branchId);
        $realEndCash = $endData['cash'];
        $realEndStocks = $endData['stocks']; // Array Stok Akhir Valas Real

        // ---------------------------------------------------------------------
        // STEP 2: HITUNG FLOW (PERGERAKAN) SELAMA BULAN INI
        // ---------------------------------------------------------------------
        
        // A. Transaksi
        $qTrx = Transaction::whereBetween('created_at', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qTrx->where('branch_id', $branchId);
        $trxAll = $qTrx->get();
        
        // B. Arus Kas Real (Tunai Only)
        $realCashBuy  = $trxAll->where('type', 'buy')->where('payment_method', 'CASH')->sum('total_idr');
        $realCashSell = $trxAll->where('type', 'sell')->where('payment_method', 'CASH')->sum('total_idr');
        
        // C. Biaya & Mutasi Internal
        $qCost = Expense::whereBetween('date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qCost->where('branch_id', $branchId);
        $expense = $qCost->sum('amount'); 

        $qMut = InternalMutation::whereBetween('transaction_date', [$startDate, $endDate]);
        if($branchId && $branchId != -1) $qMut->where('branch_id', $branchId);
        
        $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount'); 
        $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount'); 

        // Total Flow Kas Fisik
        $totalCashIn  = $realCashSell + $bankToCash; // Uang Masuk
        $totalCashOut = $realCashBuy + $cashToBank + $expense; // Uang Keluar

        // ---------------------------------------------------------------------
        // STEP 3: BACK-CALCULATION (HITUNG MUNDUR SALDO AWAL)
        // Rumus: Awal = Akhir - Masuk + Keluar
        // Ini memastikan matematika tabel selalu benar: Awal + Masuk - Keluar = Akhir
        // Dan otomatis menyesuaikan jika ada reset modal di tengah bulan.
        // ---------------------------------------------------------------------
        $derivedStartCash = $realEndCash - $totalCashIn + $totalCashOut;

        // Data Tampilan (Volume)
        $displayPembelian = $trxAll->where('type', 'buy')->sum('total_idr'); 
        $displayPenjualan = $trxAll->where('type', 'sell')->sum('total_idr');

        // ---------------------------------------------------------------------
        // STEP 4: MUTASI BANK
        // ---------------------------------------------------------------------
        // Menggunakan helper yang sudah ada
        $bankReport = $this->calculateBankMutation($startDate, $endDate, $branchId, $userId);
        $totalBankStart = collect($bankReport)->sum('start');
        $totalBankIn    = collect($bankReport)->sum('in');
        $totalBankOut   = collect($bankReport)->sum('out');
        $totalBankEnd   = collect($bankReport)->sum('end');

        // ---------------------------------------------------------------------
        // STEP 5: VALAS (DENGAN KOREKSI STOK AKHIR)
        // ---------------------------------------------------------------------
        // Kita hitung dulu pergerakan normal (forward)
        $startDataDummy = $this->getAccumulatedStart($startDate->format('Y-m-d'), $branchId);
        $dummyStocks = $startDataDummy['stocks'];
        
        // Menggunakan helper yang sudah ada
        $tempCurrencyReport = $this->calculateForexMutation($trxAll, $dummyStocks, $startDate->format('Y-m-d'), $startDate, $endDate, $branchId);
        
        // Patching/Koreksi Laporan Valas agar Stok Akhir sesuai Realita (Reset Modal)
        $currencyReport = [];
        $valEndTotal = 0;
        $valStartTotal = 0;

        foreach ($tempCurrencyReport as $row) {
            $code = $row['currency'];
            
            // Ambil Stok Akhir Real dari Step 1
            $realQtyEnd = $realEndStocks[$code]['qty'] ?? 0;
            $realRateEnd = $realEndStocks[$code]['rate'] ?? 0;
            $realValEnd = $realQtyEnd * $realRateEnd;

            // Ambil Flow Beli/Jual dari perhitungan normal
            $qtyBeli = $row['beli']['qty'];
            $qtyJual = $row['jual']['qty'];
            
            // Hitung Mundur Stok Awal (Qty)
            // Awal = Akhir - Beli + Jual
            $derivedQtyStart = $realQtyEnd - $qtyBeli + $qtyJual;
            
            // Perkiraan Valuasi Awal
            $rateStart = $row['awal']['rate']; 
            if ($rateStart == 0 && $derivedQtyStart > 0) $rateStart = $realRateEnd;
            $derivedValStart = $derivedQtyStart * $rateStart;

            // Update Row dengan data hasil hitung mundur
            $row['awal']['qty'] = $derivedQtyStart;
            $row['awal']['total'] = $derivedValStart;
            
            $row['akhir']['qty'] = $realQtyEnd;
            $row['akhir']['avgRate'] = $realRateEnd;
            $row['akhir']['valuation'] = $realValEnd;

            $currencyReport[] = $row;
            
            $valEndTotal += $realValEnd;
            $valStartTotal += $derivedValStart;
        }

        // Data Ringkasan Final
        $brankas = [
            'start' => $derivedStartCash, // Hasil Hitung Mundur
            'in' => $displayPembelian, 
            'out' => $displayPenjualan, 
            'expense' => $expense, 
            'end' => $realEndCash,        // Hasil Cek Fisik Terbaru (Real)
            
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
}