<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ChartOfAccount;
use App\Services\LedgerService;
use Carbon\Carbon;

class LedgerController extends Controller
{
    protected $ledgerService;

    public function __construct(LedgerService $ledgerService)
    {
        $this->ledgerService = $ledgerService;
    }

    public function index(Request $request)
    {
        // 1. Filter Default (Awal Bulan s/d Hari Ini)
        $defaultStart = date('Y-m-01');
        $defaultEnd   = date('Y-m-d');

        $startDate = $request->input('start_date', $defaultStart);
        $endDate   = $request->input('end_date', $defaultEnd);
        $accountId = $request->input('account_id');

        // [VALIDASI] Pastikan End Date tidak sebelum Start Date
        if ($endDate < $startDate) {
            $endDate = $startDate;
        }

        // Ambil Daftar Akun untuk Dropdown
        $accounts = ChartOfAccount::orderBy('code', 'asc')->get();
        $selectedAccount = null;
        $ledgerData = null;

        // Jika User sudah memilih Akun, jalankan Service
        if ($accountId) {
            $selectedAccount = $accounts->where('id', $accountId)->first();
            
            if ($selectedAccount) {
                // [PENGAMAN] Cek Logic Service
                // Pastikan Service Anda menangani pagination atau chunking jika data > 1000
                $ledgerData = $this->ledgerService->getAccountLedger($accountId, $startDate, $endDate);
            }
        }

        return view('admin.accounting.ledger.index', compact(
            'accounts', 'selectedAccount', 'ledgerData', 'startDate', 'endDate', 'accountId'
        ));
    }
}