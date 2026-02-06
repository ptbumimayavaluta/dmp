<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Branch;
use App\Models\User;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\InitialCapital;
use App\Models\Expense;
use App\Models\InternalMutation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    // ==========================================
    // 0. DASHBOARD UTAMA (EXECUTIVE DASHBOARD)
    // ==========================================
    public function index(Request $request)
    {
        $user = auth()->user();
        
        // 1. Filter Cabang
        $branches = Branch::all();
        
        // [PERBAIKAN LOGIKA CABANG UNTUK DASHBOARD]
        if ($user->role == 'cashier') {
            // A. Cek kolom branch_id dulu
            $branchId = $user->branch_id;
            
            // B. Jika kosong, cek tabel relasi (user_branches)
            if (!$branchId) {
                $firstBranch = $user->branches->first();
                if ($firstBranch) {
                    $branchId = $firstBranch->id;
                }
            }
            
            // C. Pengaman Terakhir: Jika masih tidak punya cabang, blokir akses data
            if (!$branchId) {
                $branchId = -1; // ID Palsu agar query return kosong (tidak bocor)
            }
        } else {
            // Admin/Owner bebas pilih
            $branchId = $request->input('branch_id');
        }

        // Ambil Nama Cabang untuk Tampilan
        $filterBranch = ($branchId && $branchId != -1) ? Branch::find($branchId) : null;
        if ($branchId == -1) {
            $branchName = 'TIDAK ADA AKSES CABANG';
        } else {
            $branchName = $filterBranch ? $filterBranch->name : 'SEMUA CABANG';
        }

        // 2. Ringkasan Harian (Today Stats)
        $today = date('Y-m-d');
        
        $qTrxToday = Transaction::whereDate('created_at', $today);
        if ($branchId && $branchId != -1) $qTrxToday->where('branch_id', $branchId);
        
        // Jika ID -1 (Kasir tanpa cabang), paksa hasil kosong
        if ($branchId == -1) {
            $todayStats = ['count' => 0, 'buy_idr' => 0, 'sell_idr' => 0];
        } else {
            $todayStats = [
                'count' => (clone $qTrxToday)->count(),
                'buy_idr' => (clone $qTrxToday)->where('type', 'buy')->sum('total_idr'),
                'sell_idr' => (clone $qTrxToday)->where('type', 'sell')->sum('total_idr'),
            ];
        }

        // 3. Hitung Stok Valas Real-time
        $customOrder = ['USD', 'AUD', 'EUR', 'GBP', 'CHF', 'JPY', 'SGD', 'CAD', 'MYR', 'NZD', 'HKD', 'CNY', 'BND', 'SAR', 'AED', 'THB', 'PHP', 'SEK', 'NOK', 'DKK', 'KRW', 'TWD'];
        $allCurrencies = Currency::where('is_active', 1)->get();
        $currencies = $allCurrencies->sortBy(function($model) use ($customOrder) {
            $pos = array_search($model->code, $customOrder);
            return $pos === false ? 999 : $pos;
        });

        $liveStocks = [];
        $totalValuation = 0; 

        // Skip kalkulasi berat jika Kasir tidak punya akses cabang (-1)
        if ($branchId != -1) {
            foreach ($currencies as $curr) {
                // Checkpoint Modal Terakhir
                $lastCap = InitialCapital::when($branchId, fn($q) => $q->where('branch_id', $branchId))
                            ->orderBy('date', 'desc')
                            ->first();
                
                $startQty = 0; $avgRate = 0; $checkpointDate = '2000-01-01'; 

                if ($lastCap && $lastCap->forex_stocks) {
                    $checkpointDate = $lastCap->date;
                    $stocks = is_string($lastCap->forex_stocks) ? json_decode($lastCap->forex_stocks, true) : $lastCap->forex_stocks;
                    $startQty = $stocks[$curr->code]['qty'] ?? 0;
                    $avgRate  = $stocks[$curr->code]['rate'] ?? 0;
                }

                // Hitung Mutasi Sejak Checkpoint
                $trxQuery = Transaction::where('currency', $curr->code)
                            ->where('created_at', '>=', $checkpointDate . ' 00:00:00');
                if ($branchId) $trxQuery->where('branch_id', $branchId);

                $buyQty  = (clone $trxQuery)->where('type', 'buy')->sum('amount_foreign');
                $buyIdr  = (clone $trxQuery)->where('type', 'buy')->sum('total_idr');
                $sellQty = (clone $trxQuery)->where('type', 'sell')->sum('amount_foreign');

                $currentQty = $startQty + $buyQty - $sellQty;
                
                // Hitung Average Rate
                $totalQtyIn = $startQty + $buyQty;
                $totalValIn = ($startQty * $avgRate) + $buyIdr;
                $currentAvgRate = ($totalQtyIn > 0) ? ($totalValIn / $totalQtyIn) : $avgRate;

                $valuation = $currentQty * $currentAvgRate;
                $totalValuation += $valuation;

                $liveStocks[] = [
                    'code' => $curr->code,
                    'name' => $curr->name,
                    'qty' => $currentQty,
                    'avg_rate' => $currentAvgRate,
                    'valuation' => $valuation
                ];
            }
        }

        // 4. Hitung Saldo Kas Fisik (Rupiah) Real-time
        $currentCash = 0;
        if ($branchId != -1) {
            $lastCapIdr = InitialCapital::when($branchId, fn($q) => $q->where('branch_id', $branchId))
                            ->orderBy('date', 'desc')
                            ->first();
            
            $startCash = $lastCapIdr ? $lastCapIdr->amount : 0;
            $dateCash  = $lastCapIdr ? $lastCapIdr->date : '2000-01-01';

            $cashIn = Transaction::where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->where('type', 'sell')->sum('total_idr');

            $cashOut = Transaction::where('created_at', '>=', $dateCash . ' 00:00:00')
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->where('type', 'buy')->sum('total_idr');
            
            $expenses = Expense::where('date', '>=', $dateCash)
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->sum('amount');

            $mutations = InternalMutation::where('transaction_date', '>=', $dateCash)
                        ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
                        ->get();
            
            $bankToCash = $mutations->where('type', 'bank_to_cash')->sum('amount');
            $cashToBank = $mutations->where('type', 'cash_to_bank')->sum('amount');

            $currentCash = $startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank;
        }

        // 5. Data Grafik 7 Hari Terakhir
        $chartData = [];
        if ($branchId != -1) {
            for ($i = 6; $i >= 0; $i--) {
                $d = Carbon::now()->subDays($i)->format('Y-m-d');
                $tQuery = Transaction::whereDate('created_at', $d);
                if ($branchId) $tQuery->where('branch_id', $branchId);
                
                $chartData['labels'][] = Carbon::parse($d)->format('d M');
                $chartData['buy'][] = (clone $tQuery)->where('type', 'buy')->sum('total_idr');
                $chartData['sell'][] = (clone $tQuery)->where('type', 'sell')->sum('total_idr');
            }
        } else {
            $chartData['labels'] = [];
            $chartData['buy'] = [];
            $chartData['sell'] = [];
        }

        return view('admin.dashboard', compact(
            'branches', 'branchId', 'branchName',
            'todayStats', 'liveStocks', 'currentCash', 'totalValuation',
            'chartData'
        )); 
    }

    // ==========================================
    // MODULE 1: MANAJEMEN KANTOR (BRANCHES)
    // ==========================================
    public function branchIndex()
    {
        $branches = Branch::withCount('users')->orderBy('created_at', 'desc')->get();
        return view('admin.branches.index', compact('branches'));
    }

    public function branchCreate()
    {
        return view('admin.branches.create');
    }

    public function branchStore(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:branches,name',
            'address' => 'required|string|max:500',
        ]);

        Branch::create([
            'name' => strtoupper($request->name),
            'address' => strtoupper($request->address),
        ]);

        return redirect()->route('admin.branches.index')
                         ->with('success', 'Kantor Cabang Baru Berhasil Ditambahkan!');
    }

    public function branchEdit($id)
    {
        $branch = Branch::findOrFail($id);
        return view('admin.branches.edit', compact('branch'));
    }

    public function branchUpdate(Request $request, $id)
    {
        $branch = Branch::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255|unique:branches,name,'.$branch->id,
            'address' => 'required|string|max:500',
        ]);

        $branch->update([
            'name' => strtoupper($request->name),
            'address' => strtoupper($request->address),
        ]);

        return redirect()->route('admin.branches.index')
                         ->with('success', 'Data Kantor Cabang Diperbarui!');
    }

    public function branchDestroy($id)
    {
        $branch = Branch::findOrFail($id);
        $branch->delete();

        return redirect()->route('admin.branches.index')
                         ->with('success', 'Kantor Cabang Telah Dihapus.');
    }

    // ==========================================
    // MODULE 2: MANAJEMEN PENGGUNA (USERS)
    // ==========================================
    public function userIndex()
    {
        $users = User::where('role', '!=', 'owner')
                    ->orderByRaw("FIELD(role, 'admin', 'cashier')")
                    ->orderBy('name', 'asc')
                    ->get();

        return view('admin.users.index', compact('users'));
    }

    public function userCreate()
    {
        $branches = Branch::all();
        return view('admin.users.create', compact('branches'));
    }

    public function userStore(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'confirmed', 'min:8'],
            'role' => ['required', 'in:admin,cashier'], 
            'branches' => $request->role === 'cashier' ? ['required', 'array'] : ['nullable'],
        ]);

        $user = new User();
        $user->name = strtoupper($request->name);
        $user->username = $request->username;
        $user->email = $request->email;
        $user->password = Hash::make($request->password);
        $user->role = $request->role; 
        
        // [PERBAIKAN 1] Jika Kasir, langsung set branch_id dari pilihan pertama
        if ($request->role === 'cashier' && $request->has('branches')) {
            $user->branch_id = $request->branches[0]; 
        }

        $user->save();

        if ($request->role === 'cashier' && $request->has('branches')) {
            $user->branches()->sync($request->branches);
        }

        return redirect()->route('admin.users.index')
                         ->with('success', 'Pengguna Baru Berhasil Dibuat.');
    }
    
    public function userEdit($id)
    {
        $user = User::with('branches')->findOrFail($id);
        $currentUser = Auth::user();

        if ($user->role === 'owner' && $currentUser->role !== 'owner') {
             return redirect()->route('admin.users.index')->with('success', 'Akses Ditolak: Anda tidak bisa mengedit data Owner.');
        }

        if ($currentUser->role === 'admin' && $user->role === 'admin' && $user->id !== $currentUser->id) {
            return redirect()->route('admin.users.index')->with('success', 'Akses Ditolak: Sesama Admin tidak boleh saling mengedit.');
        }

        $branches = Branch::all();
        $selectedBranches = $user->branches->pluck('id')->toArray();

        return view('admin.users.edit', compact('user', 'branches', 'selectedBranches'));
    }

    public function userUpdate(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $currentUser = Auth::user();

        // (Validasi keamanan tetap sama...)
        if ($user->id == 1 && $currentUser->id != 1) {
            return back()->withErrors(['email' => 'ANDA TIDAK MEMILIKI AKSES UNTUK MENGUBAH DATA OWNER (SUPER ADMIN)!']);
        }
        if ($currentUser->role === 'admin' && $user->role === 'admin' && $user->id !== $currentUser->id) {
             return back()->withErrors(['msg' => 'Akses Ditolak: Sesama Admin tidak boleh saling mengubah data.']);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username,'.$id],
            'email' => ['nullable', 'email', 'unique:users,email,'.$id],
        ]);

        $dataToUpdate = [
            'name' => strtoupper($request->name),
            'username' => $request->username,
            'email' => $request->email,
        ];

        if ($request->filled('password')) {
            $request->validate([
                'password' => ['confirmed', Rules\Password::defaults()],
            ]);
            $dataToUpdate['password'] = Hash::make($request->password);
        }

        // Simpan data dasar dulu
        $user->update($dataToUpdate);

        // [PERBAIKAN UTAMA DISINI]
        if ($request->has('branches')) {
            // 1. Update Surat Tugas (Relasi)
            $user->branches()->sync($request->branches);
            
            // 2. UPDATE JUGA KTP UTAMANYA (branch_id)
            // Ambil cabang pertama yang dipilih sebagai Homebase
            $mainBranch = $request->branches[0]; 
            
            // Paksa update kolom branch_id
            $user->branch_id = $mainBranch;
            $user->save(); 
            
        } else {
            // Jika cabang dikosongkan (misal jadi admin), hapus juga ID-nya
            $user->branches()->detach(); 
            $user->branch_id = null;
            $user->save();
        }

        return redirect()->route('admin.users.index')
                         ->with('success', 'Data Pengguna & Lokasi Cabang Berhasil Diperbarui!');
    }

    public function userDestroy($id)
    {
        $user = User::findOrFail($id);
        $currentUser = Auth::user();

        if ($currentUser->id == $id) {
            return back()->with('success', 'Anda tidak bisa menghapus akun Anda sendiri saat sedang login.');
        }

        if ($id == 1 || $user->role === 'owner') {
            return back()->with('success', 'PELANGGARAN: Akun SUPER ADMIN (Owner) tidak bisa dihapus oleh siapapun!');
        }
        
        if ($currentUser->role === 'admin' && $user->role === 'admin') {
             return back()->with('success', 'Akses Ditolak: Admin tidak boleh menghapus sesama Admin.');
        }

        $user->delete();
        
        return redirect()->route('admin.users.index')
                         ->with('success', 'Akun Pengguna Telah Dihapus.');
    }

    // ==========================================
    // MODULE 3: MASTER MATA UANG (CURRENCIES)
    // ==========================================
    public function currencyIndex()
    {
        $currencies = Currency::orderBy('code', 'asc')->get();
        return view('admin.currencies.index', compact('currencies'));
    }

    public function currencyStore(Request $request)
    {
        $request->validate([
            'code' => 'required|string|max:10|unique:currencies',
            'name' => 'required|string|max:100',
        ]);

        Currency::create([
            'code' => strtoupper($request->code),
            'name' => strtoupper($request->name),
            'is_active' => true,
        ]);

        return redirect()->route('admin.currencies.index')
                         ->with('success', 'Mata Uang Baru Ditambahkan!');
    }

    public function currencyUpdate(Request $request, $id)
    {
        $currency = Currency::findOrFail($id);

        $request->validate([
            'code' => 'required|string|max:10|unique:currencies,code,'.$id,
            'name' => 'required|string|max:100',
        ]);

        $currency->update([
            'code' => strtoupper($request->code),
            'name' => strtoupper($request->name),
            'is_active' => $request->has('is_active') ? 1 : 0, 
        ]);

        return redirect()->route('admin.currencies.index')
                         ->with('success', 'Data Mata Uang Diperbarui!');
    }

    public function currencyDestroy($id)
    {
        $currency = Currency::findOrFail($id);
        $currency->delete();

        return redirect()->route('admin.currencies.index')
                         ->with('success', 'Mata Uang Dihapus.');
    }
}