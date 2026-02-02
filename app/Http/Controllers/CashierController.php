<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\InitialCapital; 
use App\Models\Transaction;    
use App\Models\Expense;        
use Illuminate\Support\Facades\Auth;

class CashierController extends Controller
{
    // =================================================================
    // 1. HALAMAN UTAMA KASIR (GATEWAY)
    // =================================================================
    public function index()
    {
        $user = Auth::user();
        
        // [PENTING] Cek Dulu: Apakah User ini SUDAH punya shift yang OPEN?
        $existingShift = Shift::where('user_id', $user->id)
                        ->where('status', 'open')
                        ->first();

        // Jika SUDAH punya shift, jangan suruh pilih cabang lagi.
        // Langsung lempar ke halaman Transaksi.
        if ($existingShift) {
            $this->setSession($existingShift); // Refresh session biar aman
            return redirect()->route('transaction.index');
        }

        // [LOGIKA CABANG OTOMATIS]
        // Jika User cuma punya akses ke 1 cabang, otomatis pilihkan.
        if ($user->role == 'cashier' && $user->branches->count() == 1) {
            $branch = $user->branches->first();
            session(['selected_branch_id' => $branch->id]);
            return redirect()->route('cashier.shift.create');
        }

        // Jika punya banyak cabang atau admin, tampilkan pilihan manual
        $branches = in_array($user->role, ['admin', 'owner']) 
                    ? Branch::all() 
                    : $user->branches;

        return view('cashier.select-branch', compact('branches'));
    }

    // =================================================================
    // 2. PROSES PILIH CABANG
    // =================================================================
    public function storeBranch(Request $request)
    {
        $request->validate(['branch_id' => 'required|exists:branches,id']);
        
        // Simpan pilihan cabang ke session sementara
        session(['selected_branch_id' => $request->branch_id]);
        
        // Lanjut ke langkah berikutnya: Konfirmasi Saldo Awal
        return redirect()->route('cashier.shift.create');
    }

    // =================================================================
    // 3. TAMPILKAN KONFIRMASI BUKA SHIFT
    // =================================================================
    public function createShift()
    {
        // [ANTI STUCK] Cek lagi, jangan sampai user yang sudah punya shift masuk sini
        $existingShift = Shift::where('user_id', Auth::id())
                        ->where('status', 'open')
                        ->first();
        
        if ($existingShift) {
            $this->setSession($existingShift);
            return redirect()->route('transaction.index');
        }

        // Jika user mencoba akses halaman ini tapi belum pilih cabang
        if (!session()->has('selected_branch_id')) {
            // Lempar BALIK ke halaman pilih cabang (index), BUKAN ke dashboard (penyebab loop)
            return redirect()->route('cashier.index'); 
        }

        $branchId = session('selected_branch_id');
        $branch = Branch::find($branchId);

        if (!$branch) {
            session()->forget('selected_branch_id');
            return redirect()->route('cashier.index')->withErrors(['msg' => 'Cabang tidak valid.']);
        }

        // Hitung Saldo Sistem Saat Ini (Sebagai Modal Awal)
        $currentSaldo = $this->calculateLiveBalance($branchId);

        return view('cashier.create-shift', compact('branch', 'currentSaldo'));
    }

    // =================================================================
    // 4. PROSES SIMPAN SHIFT BARU
    // =================================================================
    public function storeShift(Request $request)
    {
        // Double Check: Cegah double submit jika user menekan tombol berkali-kali
        $existingShift = Shift::where('user_id', Auth::id())->where('status', 'open')->first();
        if ($existingShift) {
            return redirect()->route('transaction.index');
        }

        $branchId = session('selected_branch_id');
        
        // Hitung ulang saldo di backend (Security)
        $currentSaldo = $this->calculateLiveBalance($branchId);

        // Buat Shift Baru di Database
        $shift = Shift::create([
            'user_id' => Auth::id(),
            'branch_id' => $branchId,
            'start_time' => now(),
            
            // Modal Awal diambil dari Saldo System saat ini
            'start_cash' => $currentSaldo, 
            'expected_cash' => $currentSaldo, 
            
            'status' => 'open',
        ]);

        // Set Session agar controller lain tahu user ini sedang aktif
        $this->setSession($shift);

        return redirect()->route('transaction.index')->with('success', 'Shift Dibuka! Selamat Bekerja.');
    }

    // =================================================================
    // 5. DASHBOARD ROUTER (PENCEGAH ERROR 404)
    // =================================================================
    public function dashboard()
    {
        // Fungsi ini bertugas mengarahkan user ke tempat yang benar
        // Jika punya shift -> Ke Transaksi
        // Jika belum -> Ke Pilih Cabang
        
        $activeShift = Shift::where('user_id', Auth::id())->where('status', 'open')->first();

        if ($activeShift) {
            return redirect()->route('transaction.index');
        } else {
            return redirect()->route('cashier.index');
        }
    }

    // =================================================================
    // HELPER FUNCTIONS
    // =================================================================

    private function setSession($shift)
    {
        session([
            'shift_id' => $shift->id,
            'branch_id' => $shift->branch_id,
            'branch_name' => $shift->branch->name ?? 'CABANG',
        ]);
    }

    // LOGIKA HITUNG SALDO (SAFE UPDATE: HANYA UANG TUNAI)
    private function calculateLiveBalance($branchId)
    {
        $today = date('Y-m-d');

        // 1. Ambil Modal Terakhir dari Admin
        $lastCapital = InitialCapital::where('branch_id', $branchId)
                        ->whereDate('date', '<=', $today)
                        ->orderBy('date', 'desc')
                        ->first();

        $saldo = $lastCapital ? $lastCapital->amount : 0;
        $checkpointDate = $lastCapital ? $lastCapital->date : '2000-01-01';

        // 2. Tambah Transaksi (HANYA CASH) sejak Modal Terakhir
        // [FIXED] Menambahkan filter payment_method agar Transfer tidak dianggap modal tunai
        $transactions = Transaction::where('branch_id', $branchId)
                        ->whereDate('created_at', '>=', $checkpointDate)
                        ->where('payment_method', 'CASH') // <--- INI KUNCI AGAR TIDAK SELISIH
                        ->get(); 
        
        $cashIn = $transactions->where('type', 'sell')->sum('total_idr');
        $cashOut = $transactions->where('type', 'buy')->sum('total_idr');

        // 3. Kurangi Biaya Operasional
        $expenses = Expense::where('branch_id', $branchId)
                    ->whereDate('date', '>=', $checkpointDate)
                    ->sum('amount');

        return $saldo + $cashIn - $cashOut - $expenses;
    }
}