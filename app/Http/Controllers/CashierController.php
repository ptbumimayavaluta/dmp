<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\Transaction;
use App\Models\InitialCapital;
use App\Models\InternalMutation;
use App\Models\Expense;
use Illuminate\Support\Facades\Auth;

class CashierController extends Controller
{
    /**
     * ========================================================
     * 1. HALAMAN PILIH CABANG (Akses: Kasir & CS)
     * ========================================================
     */
    public function index()
    {
        $user = Auth::user();
        
        // Ambil daftar cabang khusus untuk user yang sedang login (Kasir / CS)
        // Menggunakan relasi pivot branches() yang sudah kita buat sebelumnya
        $branches = $user->branches;

        // Jika user belum ditugaskan ke cabang mana pun oleh Admin
        if ($branches->isEmpty()) {
            Auth::logout();
            return redirect()->route('login')->with('error', 'Akun Anda belum ditugaskan ke cabang mana pun oleh Admin.');
        }

        // Arahkan ke halaman pemilihan cabang (Sesuaikan nama folder view jika berbeda)
        // Umumnya bernama 'cashier.select-branch' atau 'select-branch'
        return view('cashier.select-branch', compact('branches')); 
    }

    /**
     * ========================================================
     * 2. SIMPAN LOKASI & PENYORTIR JALUR (Akses: Kasir & CS)
     * ========================================================
     */
    public function storeBranch(Request $request)
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
        ]);

        $branch = Branch::findOrFail($request->branch_id);

        // Simpan identitas cabang ke Memori Sesi (Session)
        session([
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
        ]);

        // LOGIKA PENYORTIR:
        // Jika CS, langsung lompat ke Form Input Nasabah (Membypass fitur Shift Kasir)
        if (Auth::user()->role === 'cs') {
            return redirect()->route('cs.transaction.create');
        }

        // Jika Kasir, lanjut ke halaman Buka Shift (Hitung Saldo Laci)
        return redirect()->route('cashier.shift.create');
    }

    /**
     * ========================================================
     * 3. HALAMAN BUKA SHIFT (Akses: KHUSUS KASIR)
     * ========================================================
     */
    public function createShift()
    {
        $branchId = session('branch_id');
        if (!$branchId) {
            return redirect()->route('cashier.dashboard')->with('error', 'Pilih cabang terlebih dahulu!');
        }

        $branch = Branch::findOrFail($branchId);

        // Cek apakah Kasir ini masih memiliki shift yang "Menggantung" / Lupa ditutup
        $activeShift = Shift::where('user_id', Auth::id())
                            ->where('branch_id', $branchId)
                            ->where('status', 'open')
                            ->first();
                            
        if ($activeShift) {
            // Langsung pulihkan sesi dan arahkan ke layar antrean
            session(['shift_id' => $activeShift->id]);
            return redirect()->route('transaction.index');
        }

        // Menghitung Saldo Awal (Fisik) Kasir Cabang Terkini
        $currentSaldo = 0;
        $lastCap = InitialCapital::where('branch_id', $branchId)->orderBy('date', 'desc')->first();
        
        if ($lastCap) {
            $startCash = $lastCap->amount;
            $dateCash = $lastCap->date;
            
            $trxCash = Transaction::selectRaw('SUM(CASE WHEN type="sell" THEN total_idr ELSE 0 END) as cash_in, SUM(CASE WHEN type="buy" THEN total_idr ELSE 0 END) as cash_out')
                ->where('branch_id', $branchId)
                ->where('status', 'done') // <--- KUNCI ANTI BOCOR: Abaikan Antrean CS!
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->first();
            
            $cashIn = $trxCash->cash_in ?? 0;
            $cashOut = $trxCash->cash_out ?? 0;

            $expenses = Expense::where('branch_id', $branchId)->where('date', '>=', $dateCash)->sum('amount');
            
            $mutations = InternalMutation::selectRaw('type, SUM(amount) as total')
                ->where('branch_id', $branchId)
                ->where('transaction_date', '>=', $dateCash)
                ->groupBy('type')
                ->pluck('total', 'type');

            $bankToCash = $mutations['bank_to_cash'] ?? 0;
            $cashToBank = $mutations['cash_to_bank'] ?? 0;
            
            $currentSaldo = ($startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank);
        }

        // Tampilkan halaman modal shift (Sesuaikan nama folder view jika berbeda)
        return view('cashier.create-shift', compact('branch', 'currentSaldo'));
    }

    /**
     * ========================================================
     * 4. PROSES MEMBUKA SHIFT (Akses: KHUSUS KASIR)
     * ========================================================
     */
    public function storeShift(Request $request)
    {
        $branchId = session('branch_id');
        if (!$branchId) {
            return redirect()->route('cashier.dashboard');
        }

        // Hitung ulang saldo laci untuk direkam ke database sebagai 'start_cash'
        $currentSaldo = 0;
        $lastCap = InitialCapital::where('branch_id', $branchId)->orderBy('date', 'desc')->first();
        
        if ($lastCap) {
            $startCash = $lastCap->amount;
            $dateCash = $lastCap->date;
            
            $trxCash = Transaction::selectRaw('SUM(CASE WHEN type="sell" THEN total_idr ELSE 0 END) as cash_in, SUM(CASE WHEN type="buy" THEN total_idr ELSE 0 END) as cash_out')
                ->where('branch_id', $branchId)
                ->where('created_at', '>=', $dateCash . ' 00:00:00')
                ->first();
            
            $cashIn = $trxCash->cash_in ?? 0;
            $cashOut = $trxCash->cash_out ?? 0;

            $expenses = Expense::where('branch_id', $branchId)->where('date', '>=', $dateCash)->sum('amount');
            
            $mutations = InternalMutation::selectRaw('type, SUM(amount) as total')
                ->where('branch_id', $branchId)
                ->where('transaction_date', '>=', $dateCash)
                ->groupBy('type')
                ->pluck('total', 'type');

            $bankToCash = $mutations['bank_to_cash'] ?? 0;
            $cashToBank = $mutations['cash_to_bank'] ?? 0;
            
            $currentSaldo = ($startCash + $cashIn - $cashOut - $expenses + $bankToCash - $cashToBank);
        }

        // Rekam Shift Baru ke Database
        $shift = Shift::create([
            'user_id' => Auth::id(),
            'branch_id' => $branchId,
            'start_time' => now(),
            'start_cash' => $currentSaldo,
            'status' => 'open'
        ]);

        // Simpan ID shift ke session memori agar kasir bisa mengeksekusi antrean
        session(['shift_id' => $shift->id]);

        return redirect()->route('transaction.index')->with('success', 'Shift kasir berhasil dibuka!');
    }
}