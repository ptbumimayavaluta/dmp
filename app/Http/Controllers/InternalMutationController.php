<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\InternalMutation;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry; // Wajib
use App\Models\JournalItem;  // Wajib
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InternalMutationController extends Controller
{
    public function index()
    {
        // KITA TES DULU:
        // return "BERHASIL MASUK CONTROLLER"; // <--- Uncomment baris ini jika masih error
        
        $branches = Branch::all();
        $banks = ChartOfAccount::where('type', 'ASSET')
                ->where(function($q) {
                    $q->where('name', 'LIKE', '%BANK%')
                    ->orWhere('name', 'LIKE', '%BCA%')
                    ->orWhere('name', 'LIKE', '%MANDIRI%')
                    ->orWhere('name', 'LIKE', '%BNI%')
                    ->orWhere('name', 'LIKE', '%BRI%');
                })->get();

        return view('admin.accounting.mutation.index', compact('branches', 'banks'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'type' => 'required|in:bank_to_cash,cash_to_bank',
            'branch_id' => 'required|exists:branches,id',
            'bank_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:1',
        ]);

        // 1. Cek Akun Kas Fisik (Kode 1-1002)
        $kasAccount = ChartOfAccount::where('code', '1-1002')->first();
        if (!$kasAccount) {
            return back()->withErrors(['msg' => 'Akun Kas Kasir (1-1002) tidak ditemukan di COA. Harap buat terlebih dahulu.']);
        }

        DB::beginTransaction();
        try {
            // A. Simpan Data Mutasi (Untuk Laporan Harian/Bulanan)
            $mutation = InternalMutation::create([
                'transaction_date' => $request->date,
                'type' => $request->type,
                'branch_id' => $request->branch_id,
                'bank_account_id' => $request->bank_account_id,
                'amount' => $request->amount,
                'description' => $request->description,
                'user_id' => Auth::id()
            ]);

            // B. Buat Jurnal Akuntansi (Untuk Cash Flow & Buku Besar)
            // Tentukan Deskripsi Otomatis
            $bankName = ChartOfAccount::find($request->bank_account_id)->name;
            $desc = $request->description ?? ($request->type == 'bank_to_cash' 
                    ? "Tarik Tunai Bank ($bankName) ke Kas Fisik" 
                    : "Setor Tunai Kas Fisik ke Bank ($bankName)");

            // Buat Header Jurnal
            $journal = JournalEntry::create([
                'branch_id' => $request->branch_id,
                'reference_no' => 'MUT-' . time(), // Kode Unik
                'date' => $request->date,
                'description' => $desc,
                'user_id' => Auth::id(),
            ]);

            // Tentukan Debit & Kredit
            if ($request->type == 'bank_to_cash') {
                // Tarik Tunai: Kas Bertambah (Debit), Bank Berkurang (Kredit)
                $debitAcc = $kasAccount->id;
                $creditAcc = $request->bank_account_id;
            } else {
                // Setor Tunai: Bank Bertambah (Debit), Kas Berkurang (Kredit)
                $debitAcc = $request->bank_account_id;
                $creditAcc = $kasAccount->id;
            }

            // Simpan Item Debit
            JournalItem::create([
                'journal_entry_id' => $journal->id,
                'account_id' => $debitAcc,
                'debit' => $request->amount,
                'credit' => 0,
            ]);

            // Simpan Item Kredit
            JournalItem::create([
                'journal_entry_id' => $journal->id,
                'account_id' => $creditAcc,
                'debit' => 0,
                'credit' => $request->amount,
            ]);

            DB::commit();
            return back()->with('success', 'Mutasi & Jurnal Akuntansi berhasil disimpan!');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['msg' => 'Gagal menyimpan: ' . $e->getMessage()]);
        }
    }
}