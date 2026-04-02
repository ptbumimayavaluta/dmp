<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\Expense;
use App\Models\InitialCapital;
use App\Models\EquityMutation;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\ChartOfAccount;
use App\Models\FixedAsset;
use App\Models\AssetDepreciation;
use App\Models\Currency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AccountingService
{
    const ACC_KAS_BESAR       = '1-1001'; 
    const ACC_KAS_KASIR       = '1-1002'; 
    const ACC_PERSEDIAAN_VALAS= '1-1010';
    const ACC_AKUMULASI_PENY  = '1-2099'; 

    const ACC_MODAL_DISETOR   = '3-1001';
    const ACC_PRIVE           = '3-1002'; 
    
    const ACC_PENDAPATAN_JUAL = '4-1001';
    
    const ACC_HPP             = '5-1001'; 
    const ACC_BEBAN_PENYUSUTAN= '6-2001'; 
    const ACC_BEBAN_LAIN      = '6-1099';

    public static function recordTransaction($transaction)
    {
        try {
            $entry = JournalEntry::create([
                'date' => $transaction->created_at,
                'reference_no' => $transaction->transaction_code,
                'description' => "Transaksi " . ($transaction->type == 'buy' ? 'Beli' : 'Jual') . " " . $transaction->currency . " (" . $transaction->payment_method . ")",
                'branch_id' => $transaction->branch_id,
                'created_by' => $transaction->user_id,
            ]);

            $accKas = null;
            if ($transaction->payment_method == 'TRANSFER' && $transaction->bank_account_id) {
                $accKas = ChartOfAccount::find($transaction->bank_account_id);
            } else {
                $accKas = ChartOfAccount::where('code', self::ACC_KAS_KASIR)->first();
            }

            $accStokValas = ChartOfAccount::where('code', self::ACC_PERSEDIAAN_VALAS)->first();
            $accPendapatan = ChartOfAccount::where('code', self::ACC_PENDAPATAN_JUAL)->first();

            if (!$accKas || !$accStokValas) return;

            if ($transaction->type == 'buy') {
                self::insertItem($entry->id, $accStokValas->id, $transaction->total_idr, 0);
                self::insertItem($entry->id, $accKas->id, 0, $transaction->total_idr);
            } else {
                self::insertItem($entry->id, $accKas->id, $transaction->total_idr, 0);
                if ($accPendapatan) self::insertItem($entry->id, $accPendapatan->id, 0, $transaction->total_idr);
            }
        } catch (\Exception $e) { Log::error("Gagal menjurnal transaksi: " . $e->getMessage()); }
    }

    public static function deleteTransactionJournal($trxCode)
    {
        $journal = JournalEntry::where('reference_no', $trxCode)->first();
        if ($journal) {
            JournalItem::where('journal_entry_id', $journal->id)->delete();
            $journal->delete();
        }
    }

    public static function recordExpense($expense)
    {
        try {
            $code = match ($expense->category) {
                'GAJI'        => '6-1001',
                'LISTRIK'     => '6-1002',
                'SEWA'        => '6-1003',
                'ATK'         => '6-1004',
                'MAINTENANCE' => '6-1005',
                'TRANSPORT'   => '6-1006',
                'PAJAK'       => '6-1008',
                'ENTERTAINMENT'=> '6-1009',
                'SEMBAHYANG'  => '6-1010',
                default       => '6-1099' 
            };

            $expenseAccount = ChartOfAccount::where('code', $code)->first();
            if (!$expenseAccount) $expenseAccount = ChartOfAccount::where('code', self::ACC_BEBAN_LAIN)->first();

            $creditAccount = ChartOfAccount::where('code', self::ACC_KAS_KASIR)->first(); 

            if ($expenseAccount && $creditAccount) {
                $entry = JournalEntry::create([
                    'date' => $expense->date,
                    'reference_no' => 'EXP-' . str_pad($expense->id, 6, '0', STR_PAD_LEFT),
                    'description' => $expense->name . ' (' . $expense->category . ')',
                    'branch_id' => $expense->branch_id,
                    'created_by' => $expense->created_by,
                ]);

                self::insertItem($entry->id, $expenseAccount->id, $expense->amount, 0);
                self::insertItem($entry->id, $creditAccount->id, 0, $expense->amount);
            }
        } catch (\Exception $e) { Log::error("Gagal menjurnal biaya: " . $e->getMessage()); }
    }

    public static function updateExpenseJournal($expense)
    {
        $refNo = 'EXP-' . str_pad($expense->id, 6, '0', STR_PAD_LEFT);
        self::deleteExpenseJournal($refNo); 
        self::recordExpense($expense);      
    }

    public static function deleteExpenseJournal($referenceNoOrId)
    {
        $ref = is_numeric($referenceNoOrId) ? 'EXP-' . str_pad($referenceNoOrId, 6, '0', STR_PAD_LEFT) : $referenceNoOrId;
        $entry = JournalEntry::where('reference_no', $ref)->first();
        if ($entry) {
            JournalItem::where('journal_entry_id', $entry->id)->delete();
            $entry->delete();
        }
    }

    public static function recordCapital(InitialCapital $capital)
    {
        DB::transaction(function () use ($capital) {
            try {
                $entry = JournalEntry::updateOrCreate(
                    ['reference_no' => 'CAP-' . str_pad($capital->id, 6, '0', STR_PAD_LEFT)],
                    [
                        'date' => $capital->date,
                        'description' => "Setoran Modal Awal Harian",
                        'branch_id' => $capital->branch_id,
                        'created_by' => $capital->user_id,
                    ]
                );

                JournalItem::where('journal_entry_id', $entry->id)->delete();

                $accKasKasir    = ChartOfAccount::where('code', self::ACC_KAS_KASIR)->first()->id; 
                $accPersediaan  = ChartOfAccount::where('code', self::ACC_PERSEDIAAN_VALAS)->first()->id;
                $accModal       = ChartOfAccount::where('code', self::ACC_MODAL_DISETOR)->first()->id;

                if ($capital->amount > 0) {
                    self::insertItem($entry->id, $accKasKasir, $capital->amount, 0);
                    self::insertItem($entry->id, $accModal, 0, $capital->amount);
                }

                if (!empty($capital->forex_stocks)) {
                    $stocks = is_string($capital->forex_stocks) ? json_decode($capital->forex_stocks, true) : $capital->forex_stocks;

                    if (is_array($stocks)) {
                        foreach ($stocks as $currency => $data) {
                            $qty = isset($data['qty']) ? (float)$data['qty'] : 0;
                            $rate = isset($data['rate']) ? (float)$data['rate'] : 0;
                            
                            if ($qty > 0 && $rate > 0) {
                                $totalValuation = $qty * $rate;
                                self::insertItem($entry->id, $accPersediaan, $totalValuation, 0);
                                self::insertItem($entry->id, $accModal, 0, $totalValuation);
                            }
                        }
                    }
                }
            } catch (\Exception $e) { throw $e; }
        });
    }

    public static function recordEndOfShift($shift, $amount)
    {
        try {
            if ($amount <= 0) return;

            $entry = JournalEntry::create([
                'date' => now(),
                'reference_no' => 'EOS-' . str_pad($shift->id, 6, '0', STR_PAD_LEFT), 
                'description' => "Setoran Tutup Shift Kasir (Ke Vault)",
                'branch_id' => $shift->branch_id,
                'created_by' => $shift->user_id,
            ]);

            $accKasKasir = ChartOfAccount::where('code', self::ACC_KAS_KASIR)->first()->id;
            $accKasBesar = ChartOfAccount::where('code', self::ACC_KAS_BESAR)->first()->id;

            self::insertItem($entry->id, $accKasBesar, $amount, 0);
            self::insertItem($entry->id, $accKasKasir, 0, $amount);

        } catch (\Exception $e) { }
    }

    public static function recordAssetPurchase($asset)
    {
        try {
            $entry = JournalEntry::create([
                'date' => $asset->purchase_date,
                'reference_no' => 'AST-' . str_pad($asset->id, 6, '0', STR_PAD_LEFT),
                'description' => "Pembelian Aset Tetap: " . $asset->name,
                'branch_id' => $asset->branch_id,
                'created_by' => auth()->id(), 
            ]);

            $assetAccountCode = '1-2001'; 
            if (str_contains(strtoupper($asset->name), 'MOTOR') || str_contains(strtoupper($asset->name), 'MOBIL')) {
                $assetAccountCode = '1-2002'; 
            }

            $accAsset = ChartOfAccount::where('code', $assetAccountCode)->first();
            if (!$accAsset) $accAsset = ChartOfAccount::where('code', '1-2001')->first();

            $accKas = ChartOfAccount::where('code', self::ACC_KAS_BESAR)->first();

            if ($accAsset && $accKas) {
                self::insertItem($entry->id, $accAsset->id, $asset->purchase_cost, 0);
                self::insertItem($entry->id, $accKas->id, 0, $asset->purchase_cost);
            }

        } catch (\Exception $e) { }
    }

    public static function recordEquityMutation($mutation)
    {
        try {
            $refNo = 'EQT-' . str_pad($mutation->id, 6, '0', STR_PAD_LEFT);
            $desc  = ($mutation->type == 'PRIVE' ? 'Pengambilan Prive: ' : 'Setoran Modal Tambahan: ') . $mutation->description;

            $entry = JournalEntry::updateOrCreate(
                ['reference_no' => $refNo],
                [
                    'date' => $mutation->date,
                    'description' => $desc,
                    'branch_id' => $mutation->branch_id ?? (auth()->user()->branch_id ?? 1), 
                    'created_by' => auth()->id(),
                ]
            );

            JournalItem::where('journal_entry_id', $entry->id)->delete();

            $accKas = null;
            if (!empty($mutation->account_id)) {
                $accKas = ChartOfAccount::find($mutation->account_id);
            }
            if (!$accKas) $accKas = ChartOfAccount::where('code', self::ACC_KAS_BESAR)->first(); 
            
            $accModal  = ChartOfAccount::where('code', self::ACC_MODAL_DISETOR)->first();
            $accPrive  = ChartOfAccount::where('code', self::ACC_PRIVE)->first() ?? $accModal;

            if (!$accKas || !$accModal) return;

            if ($mutation->type == 'PRIVE') {
                self::insertItem($entry->id, $accPrive->id, $mutation->amount, 0);
                self::insertItem($entry->id, $accKas->id, 0, $mutation->amount);
            } else {
                self::insertItem($entry->id, $accKas->id, $mutation->amount, 0);
                self::insertItem($entry->id, $accModal->id, 0, $mutation->amount);
            }
        } catch (\Exception $e) { }
    }

    public static function deleteEquityMutationJournal($mutationId)
    {
        $refNo = 'EQT-' . str_pad($mutationId, 6, '0', STR_PAD_LEFT);
        $entry = JournalEntry::where('reference_no', $refNo)->first();
        
        if ($entry) {
            JournalItem::where('journal_entry_id', $entry->id)->delete();
            $entry->delete();
        }
    }

    /**
     * JURNAL HPP MENGGUNAKAN METODE HITUNG MUNDUR (SINKRON DENGAN LABA RUGI & MUTASI)
     */
    public static function generateMonthlyHPPJournal($month, $year, $branchId = null)
    {
        try {
            $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
            $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

            // 1. FILTER TRANSAKSI DONE BULAN INI
            $qTrx = Transaction::where('status', 'done')->whereBetween('created_at', [$startDate, $endDate]);
            if($branchId) $qTrx->where('branch_id', $branchId);
            $trxAll = $qTrx->get();
            $totalPembelian = $trxAll->where('type', 'buy')->sum('total_idr');

            // 2. HITUNG VALUASI AWAL DAN AKHIR REAL-TIME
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

                // A. SIMULASI RATE MODAL SAMPAI TANGGAL 1 Pagi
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

                // B. SIMULASI LANJUTAN STOK AKHIR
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

                // C. HITUNG MUNDUR QTY AWAL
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

            $hpp = ($valuasiAwalBulan + $totalPembelian) - $nilaiStokAkhir;

            if ($hpp > 0) {
                $refNo = "CLS-HPP-$year-$month"; 
                $entry = JournalEntry::updateOrCreate(
                    ['reference_no' => $refNo],
                    [
                        'date' => $endDate, 
                        'description' => "Penyesuaian HPP & Stok Valas Periode $month/$year",
                        'branch_id' => $branchId ?? 1,
                        'created_by' => auth()->id() ?? 1,
                    ]
                );

                JournalItem::where('journal_entry_id', $entry->id)->delete(); 

                $accHPP = ChartOfAccount::where('code', self::ACC_HPP)->first();
                $accPersediaan = ChartOfAccount::where('code', self::ACC_PERSEDIAAN_VALAS)->first();

                if ($accHPP && $accPersediaan) {
                    self::insertItem($entry->id, $accHPP->id, $hpp, 0);
                    self::insertItem($entry->id, $accPersediaan->id, 0, $hpp);
                }
            }

            return $hpp;

        } catch (\Exception $e) {
            Log::error("Gagal generate HPP: " . $e->getMessage());
            return 0;
        }
    }

    public static function generateMonthlyDepreciation($month, $year, $branchId = null)
    {
        try {
            $startDate = Carbon::createFromDate($year, $month, 1)->startOfDay();
            $endDate   = $startDate->copy()->endOfMonth()->endOfDay();

            $depreciations = AssetDepreciation::whereBetween('date', [$startDate, $endDate])
                                ->with('asset')
                                ->get();

            if ($depreciations->isEmpty()) return 0;

            $totalDepreciation = $depreciations->sum('amount');

            $refNo = "CLS-DEP-$year-$month";
            $entry = JournalEntry::updateOrCreate(
                ['reference_no' => $refNo],
                [
                    'date' => $endDate,
                    'description' => "Beban Penyusutan Aset Periode $month/$year",
                    'branch_id' => $branchId ?? 1,
                    'created_by' => auth()->id() ?? 1,
                ]
            );

            JournalItem::where('journal_entry_id', $entry->id)->delete();

            $accBebanPeny = ChartOfAccount::where('code', self::ACC_BEBAN_PENYUSUTAN)->first();
            $accAkumulasi = ChartOfAccount::where('code', self::ACC_AKUMULASI_PENY)->first();

            if (!$accBebanPeny) $accBebanPeny = ChartOfAccount::where('code', self::ACC_BEBAN_LAIN)->first();
            if (!$accAkumulasi) $accAkumulasi = ChartOfAccount::where('type', 'ASSET')->first(); 

            if ($accBebanPeny && $accAkumulasi) {
                self::insertItem($entry->id, $accBebanPeny->id, $totalDepreciation, 0);
                self::insertItem($entry->id, $accAkumulasi->id, 0, $totalDepreciation);
            }
            
            return $totalDepreciation;

        } catch (\Exception $e) { }
    }

    private static function insertItem($journalId, $accountId, $debit, $credit)
    {
        JournalItem::create([
            'journal_entry_id' => $journalId,
            'account_id' => $accountId,
            'debit' => $debit,
            'credit' => $credit,
        ]);
    }
}