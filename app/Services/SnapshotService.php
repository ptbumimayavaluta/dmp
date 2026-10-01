<?php

namespace App\Services;

use App\Models\MonthlyBalanceSnapshot;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\ChartOfAccount;
use App\Models\InitialCapital;
use App\Models\Expense;
use App\Models\InternalMutation;
use App\Models\EquityMutation;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SnapshotService
{
    /**
     * Generate & Kunci Saldo Akhir Bulan ke Tabel Snapshot
     */
    public static function generateMonthlySnapshot($month, $year, $branchId = null)
    {
        $branches = $branchId ? Branch::where('id', $branchId)->get() : Branch::all();
        $targetEndDate = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
        // Tanggal batas transaksi: awal hari berikutnya (pukul 00:00:00)
        $nextDayStr = Carbon::createFromDate($year, $month, 1)->endOfMonth()->addDay()->format('Y-m-d');

        $currencies = Currency::where('is_active', 1)->orderBy('id', 'asc')->get();
        $bankAccounts = self::getBankAccounts();
        $bankIds = $bankAccounts->pluck('id')->toArray();

        foreach ($branches as $branch) {
            $bId = $branch->id;

            // 1. CARI CHECKPOINT TERDEKAT (Prioritas: Snapshot bulan sebelumnya, Fallback: InitialCapital)
            $prevSnapshot = MonthlyBalanceSnapshot::where('branch_id', $bId)
                ->where(function ($q) use ($year, $month) {
                    $q->where('year', '<', $year)
                      ->orWhere(function ($sub) use ($year, $month) {
                          $sub->where('year', $year)->where('month', '<', $month);
                      });
                })
                ->orderBy('year', 'desc')
                ->orderBy('month', 'desc')
                ->first();

            if ($prevSnapshot) {
                $startCash = (float) $prevSnapshot->ending_cash;
                $dateCash  = Carbon::createFromDate($prevSnapshot->year, $prevSnapshot->month, 1)->endOfMonth()->addDay()->format('Y-m-d');
                $capStocks = $prevSnapshot->forex_stocks ?? [];
            } else {
                $lastCap = InitialCapital::where('branch_id', $bId)
                    ->whereDate('date', '<=', $targetEndDate)
                    ->orderBy('date', 'desc')
                    ->first();

                $startCash = $lastCap ? (float) $lastCap->amount : 0;
                $dateCash  = $lastCap ? $lastCap->date->format('Y-m-d') : '2000-01-01';
                $capStocks = ($lastCap && $lastCap->forex_stocks) 
                    ? (is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks) 
                    : [];
            }

            // 2. HITUNG KAS FISIK BERJALAN HINGGA AKHIR BULAN TARGET
            $cashFlow = DB::table('transactions')
                ->where('status', 'done')
                ->where('branch_id', $bId)
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->where('created_at', '<', $nextDayStr . ' 00:00:00')
                ->where('payment_method', 'CASH')
                ->selectRaw("type, SUM(total_idr) as total")
                ->groupBy('type')
                ->pluck('total', 'type');

            $cashIn  = $cashFlow['sell'] ?? 0;
            $cashOut = $cashFlow['buy'] ?? 0;

            $expenses = Expense::where('branch_id', $bId)
                ->where('date', '>=', $dateCash)
                ->where('date', '<=', $targetEndDate)
                ->sum('amount');

            $qMut = InternalMutation::where('branch_id', $bId)
                ->where('transaction_date', '>=', $dateCash)
                ->where('transaction_date', '<=', $targetEndDate);
            $bankToCash = (clone $qMut)->where('type', 'bank_to_cash')->sum('amount');
            $cashToBank = (clone $qMut)->where('type', 'cash_to_bank')->sum('amount');

            $qEqMut = EquityMutation::where('branch_id', $bId)
                ->where('date', '>=', $dateCash)
                ->where('date', '<=', $targetEndDate)
                ->whereNotIn('account_id', $bankIds);
            $eqSetorKas = (clone $qEqMut)->where('type', 'SETOR_MODAL')->sum('amount');
            $eqPriveKas = (clone $qEqMut)->where('type', 'PRIVE')->sum('amount');

            $endingCash = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank + $eqSetorKas - $eqPriveKas;

            // 3. HITUNG STOK & KURS VALAS AKHIR BULAN
            $trxGaps = DB::table('transactions')
                ->where('status', 'done')
                ->where('branch_id', $bId)
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->where('created_at', '<', $nextDayStr . ' 00:00:00')
                ->select('currency', 'type', 'amount_foreign', 'total_idr')
                ->orderBy('created_at')
                ->get()
                ->groupBy('currency');

            $finalForexStocks = [];
            $totalValuation = 0;

            foreach ($currencies as $curr) {
                $code = $curr->code;
                $sData = $capStocks[$code] ?? ['qty' => 0, 'rate' => 0];
                $qty = (float) ($sData['qty'] ?? 0);
                $avgRate = (float) ($sData['rate'] ?? 0);

                $trxList = $trxGaps->get($code, collect());
                foreach ($trxList as $t) {
                    if ($t->type === 'buy') {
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

                $valuation = $qty > 0 ? ($qty * $avgRate) : 0;
                $finalForexStocks[$code] = [
                    'qty'       => $qty,
                    'rate'      => $avgRate,
                    'valuation' => $valuation
                ];
                $totalValuation += $valuation;
            }

            // 4. HITUNG SALDO BANK AKHIR BULAN
            $bankBalances = [];
            foreach ($bankAccounts as $bank) {
                $bankId = $bank->id;
                $manualOpening = $bank->opening_balance ?? 0;

                $bankTrxIn = Transaction::where('status', 'done')
                    ->where('bank_account_id', $bankId)
                    ->where('payment_method', 'TRANSFER')
                    ->where('branch_id', $bId)
                    ->where('created_at', '<', $nextDayStr . ' 00:00:00')
                    ->where('type', 'sell')
                    ->sum('total_idr');

                $bankTrxOut = Transaction::where('status', 'done')
                    ->where('bank_account_id', $bankId)
                    ->where('payment_method', 'TRANSFER')
                    ->where('branch_id', $bId)
                    ->where('created_at', '<', $nextDayStr . ' 00:00:00')
                    ->where('type', 'buy')
                    ->sum('total_idr');

                $bankMutIn = InternalMutation::where('bank_account_id', $bankId)
                    ->where('branch_id', $bId)
                    ->where('transaction_date', '<=', $targetEndDate)
                    ->where('type', 'cash_to_bank')
                    ->sum('amount');

                $bankMutOut = InternalMutation::where('bank_account_id', $bankId)
                    ->where('branch_id', $bId)
                    ->where('transaction_date', '<=', $targetEndDate)
                    ->where('type', 'bank_to_cash')
                    ->sum('amount');

                $bankEqIn = EquityMutation::where('account_id', $bankId)
                    ->where('branch_id', $bId)
                    ->where('date', '<=', $targetEndDate)
                    ->where('type', 'SETOR_MODAL')
                    ->sum('amount');

                $bankEqOut = EquityMutation::where('account_id', $bankId)
                    ->where('branch_id', $bId)
                    ->where('date', '<=', $targetEndDate)
                    ->where('type', 'PRIVE')
                    ->sum('amount');

                $bankEndingBalance = $manualOpening + ($bankTrxIn - $bankTrxOut) + ($bankMutIn - $bankMutOut) + ($bankEqIn - $bankEqOut);

                $bankBalances[] = [
                    'account_id' => $bankId,
                    'name'       => $bank->name,
                    'balance'    => $bankEndingBalance
                ];
            }

            // 5. SIMPAN KE TABEL SNAPSHOT (Update or Create)
            MonthlyBalanceSnapshot::updateOrCreate(
                [
                    'year'      => $year,
                    'month'     => $month,
                    'branch_id' => $bId,
                ],
                [
                    'ending_cash'           => $endingCash,
                    'forex_stocks'          => $finalForexStocks,
                    'total_forex_valuation' => $totalValuation,
                    'bank_balances'         => $bankBalances,
                    'closed_by'             => auth()->id(),
                    'closed_at'             => now(),
                ]
            );
        }
    }

    private static function getBankAccounts()
    {
        return ChartOfAccount::where('type', 'ASSET')
            ->where(function($q) {
                $q->where('name', 'LIKE', '%BANK%')
                  ->orWhere('name', 'LIKE', '%BCA%')
                  ->orWhere('name', 'LIKE', '%MANDIRI%')
                  ->orWhere('name', 'LIKE', '%BNI%')
                  ->orWhere('name', 'LIKE', '%BRI%');
            })->get();
    }
}