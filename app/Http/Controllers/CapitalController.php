<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\InitialCapital;
use App\Models\Branch;
use App\Models\Currency;
use Illuminate\Support\Facades\Auth;
use App\Services\AccountingService;
use App\Models\JournalEntry;
use App\Models\JournalItem;

class CapitalController extends Controller
{
    public function index(Request $request)
    {
        $branches = Branch::all();
        
        // Urutan Mata Uang Custom
        $customOrder = ['USD', 'AUD', 'EUR', 'GBP', 'CHF', 'JPY', 'SGD', 'CAD', 'MYR', 'NZD', 'HKD', 'CNY', 'BND', 'SAR', 'AED', 'THB', 'PHP', 'SEK', 'NOK', 'DKK', 'KRW', 'TWD'];
        $allCurrencies = Currency::where('is_active', 1)->get();
        $currencies = $allCurrencies->sortBy(function($model) use ($customOrder) {
            $pos = array_search($model->code, $customOrder);
            return $pos === false ? 999 : $pos;
        });

        $selectedDate = $request->input('date', date('Y-m-d'));
        $selectedBranch = $request->input('branch_id');

        $existingCapital = null;
        $existingStocks = collect([]); 

        if ($selectedBranch) {
            $existingCapital = InitialCapital::where('date', $selectedDate)
                                ->where('branch_id', $selectedBranch)
                                ->first();
            
            if ($existingCapital && $existingCapital->forex_stocks) {
                $existingStocks = collect($existingCapital->forex_stocks)->map(function($item) {
                    return (object) [
                        'amount' => $item['qty'] ?? 0,
                        'average_rate' => $item['rate'] ?? 0 
                    ];
                });
            }
        }

        return view('admin.capital.index', compact('branches', 'currencies', 'selectedDate', 'selectedBranch', 'existingCapital', 'existingStocks'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'branch_id' => 'required|exists:branches,id',
            'amount_idr' => 'required|numeric|min:0',
            'stocks' => 'array',
        ]);

        // Format stok valas menjadi JSON Array
        $formattedStocks = [];
        if ($request->has('stocks')) {
            foreach ($request->stocks as $code => $data) {
                $formattedStocks[$code] = [
                    'qty' => $data['qty'] ?? 0,
                    'rate' => $data['rate'] ?? 0
                ];
            }
        }

        // 2. SIMPAN KE DATABASE & TANGKAP HASILNYA KE VARIABEL $capital
        // (Sebelumnya Anda tidak menangkap hasilnya ke variabel)
        $capital = InitialCapital::updateOrCreate(
            [
                'date' => $request->date,
                'branch_id' => $request->branch_id
            ],
            [
                'amount' => $request->amount_idr,
                'forex_stocks' => $formattedStocks,
                'description' => 'Setoran Modal Awal Harian',
                'user_id' => Auth::id()
            ]
        );

        // 3. PANGGIL SERVICE AKUNTANSI (AUTO JURNAL)
        // Ini akan otomatis membuat Jurnal: Debit Kas/Valas, Kredit Modal Disetor
        AccountingService::recordCapital($capital);

        return redirect()->route('admin.capital.index', [
            'date' => $request->date, 
            'branch_id' => $request->branch_id
        ])->with('success', 'Modal & Stok Awal Berhasil Disimpan serta Tercatat di Pembukuan!');
    }
    
    public function destroy($id)
    {
        $capital = \App\Models\InitialCapital::findOrFail($id);

        // 1. HAPUS JURNAL TERKAIT
        // Format Ref Modal: CAP-000XXX (Sesuai logic di AccountingService)
        $refNo = 'CAP-' . str_pad($capital->id, 6, '0', STR_PAD_LEFT);

        $journal = JournalEntry::where('reference_no', $refNo)->first();

        if ($journal) {
            // Hapus Item Jurnal (Debit/Kredit)
            JournalItem::where('journal_entry_id', $journal->id)->delete();
            // Hapus Header Jurnal
            $journal->delete();
        }

        // 2. Hapus Data Modal
        $capital->delete();

        return back()->with('success', 'Data Modal Harian & Jurnal Akuntansi berhasil dihapus.');
    }
}