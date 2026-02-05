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
                // Decode JSON jika tersimpan sebagai string di database
                $stocksData = is_string($existingCapital->forex_stocks) 
                    ? json_decode($existingCapital->forex_stocks, true) 
                    : $existingCapital->forex_stocks;

                $existingStocks = collect($stocksData)->map(function($item) {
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

        // 1. Format stok valas menjadi JSON Array
        $formattedStocks = [];
        if ($request->has('stocks')) {
            foreach ($request->stocks as $code => $data) {
                // Pastikan nilai numeric untuk menghindari error JSON
                $qty = isset($data['qty']) ? (float) $data['qty'] : 0;
                $rate = isset($data['rate']) ? (float) $data['rate'] : 0;
                
                $formattedStocks[$code] = [
                    'qty' => $qty,
                    'rate' => $rate
                ];
            }
        }

        // 2. SIMPAN KE DATABASE (UPDATE OR CREATE)
        $capital = InitialCapital::updateOrCreate(
            [
                // Kunci Pencarian: Jika Tanggal & Cabang sama, maka UPDATE
                'date' => $request->date,
                'branch_id' => $request->branch_id
            ],
            [
                // Data yang diperbarui/disimpan
                'amount' => $request->amount_idr,
                'forex_stocks' => $formattedStocks, // Laravel otomatis cast array ke JSON jika di model di-cast
                'description' => 'Setoran Modal Awal Harian',
                'user_id' => Auth::id()
            ]
        );

        // 3. [PERBAIKAN LOGIKA] RESET JURNAL AKUNTANSI
        // Agar tidak terjadi double entry jurnal saat update, hapus dulu jurnal lama.
        
        // Buat Referensi No (Sesuaikan format ini dengan yang ada di AccountingService)
        // Biasanya formatnya: CAP-000001
        $refNo = 'CAP-' . str_pad($capital->id, 6, '0', STR_PAD_LEFT);
        
        // Cari Jurnal Lama & Hapus
        $oldJournal = JournalEntry::where('reference_no', $refNo)->first();
        if ($oldJournal) {
            JournalItem::where('journal_entry_id', $oldJournal->id)->delete();
            $oldJournal->delete();
        }

        // 4. BUAT JURNAL BARU (YANG SUDAH TERUPDATE)
        AccountingService::recordCapital($capital);

        return redirect()->route('admin.capital.index', [
            'date' => $request->date, 
            'branch_id' => $request->branch_id
        ])->with('success', 'Data Modal & Stok Valas berhasil diperbarui! Jurnal Akuntansi telah disesuaikan.');
    }
    
    public function destroy($id)
    {
        $capital = InitialCapital::findOrFail($id);

        // 1. HAPUS JURNAL TERKAIT
        $refNo = 'CAP-' . str_pad($capital->id, 6, '0', STR_PAD_LEFT);

        $journal = JournalEntry::where('reference_no', $refNo)->first();

        if ($journal) {
            JournalItem::where('journal_entry_id', $journal->id)->delete();
            $journal->delete();
        }

        // 2. Hapus Data Modal
        $capital->delete();

        return back()->with('success', 'Data Modal Harian & Jurnal Akuntansi berhasil dihapus.');
    }
}