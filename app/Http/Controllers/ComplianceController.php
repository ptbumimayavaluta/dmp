<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
// --- IMPORT MODEL ---
use App\Models\Transaction;
use App\Models\DttotList;
use App\Models\SuspiciousReport;
// --- IMPORT FACADES ---
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB; 
// --- IMPORT LIBRARY PDF ---
use Smalot\PdfParser\Parser;

class ComplianceController extends Controller
{
    // ================= DTTOT (DAFTAR TERDUGA TERORIS) =================
    
    public function dttotIndex(Request $request) // Tambahkan Request $request
    {
        // Logika Pencarian
        $query = DttotList::query();

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', '%' . $search . '%')
                  ->orWhere('description', 'LIKE', '%' . $search . '%') // Cari juga di alias/keterangan
                  ->orWhere('birth_info', 'LIKE', '%' . $search . '%');
            });
        }

        $lists = $query->orderBy('created_at', 'desc')->paginate(50);
        
        // Append agar saat pindah halaman (pagination), hasil search tidak hilang
        $lists->appends(['search' => $request->search]);

        return view('admin.compliance.dttot', compact('lists'));
    }

    public function dttotStore(Request $request)
    {
        $request->validate([
            'pdf_file' => 'required|mimes:pdf|max:10000', // Max 10MB
        ]);

        try {
            if (!class_exists('Smalot\PdfParser\Parser')) {
                return back()->with('error', 'Library PDF Parser belum terinstall.');
            }

            $file = $request->file('pdf_file');
            $parser = new Parser();
            $pdf = $parser->parseFile($file->getPathname());
            
            // 1. Ambil Teks & Ratakan
            $text = $pdf->getText();
            $text = preg_replace('/\s+/', ' ', $text);
            
            // 2. Cari Pola "Angka. Nama :"
            preg_match_all('/(\d+\.\s*Nama\s*:.*?)(?=\d+\.\s*Nama\s*:|$)/i', $text, $matches);
            
            $entries = $matches[0]; 
            $count = 0;

            foreach ($entries as $entry) {
                // A. AMBIL NAMA (Potong max 250 karakter agar database aman)
                preg_match('/Nama\s*:\s*(.*?)(?=\s*Nama alias|\s*Tempat|\s*Kewarganegaraan)/i', $entry, $mName);
                $name = isset($mName[1]) ? substr(trim($mName[1]), 0, 250) : 'Unknown';

                // B. AMBIL ALIAS (Simpan terpisah)
                $aliasInfo = "";
                preg_match('/Nama alias\s*:\s*(.*?)(?=\s*Tempat|\s*Kewarganegaraan)/i', $entry, $mAlias);
                if (!empty($mAlias[1]) && trim($mAlias[1]) != '-') {
                    $aliasInfo = "ALIAS: " . trim($mAlias[1]);
                }

                // C. LAIN-LAIN
                preg_match('/Tempat.*?Lahir\s*:\s*(.*?)(?=\s*Kewarganegaraan|\s*Alamat|\s*Keterangan)/i', $entry, $mBirth);
                $birthInfo = isset($mBirth[1]) ? trim($mBirth[1]) : '-';

                preg_match('/Alamat\s*:\s*(.*?)(?=\s*Keterangan|$)/i', $entry, $mAddress);
                $address = isset($mAddress[1]) ? trim($mAddress[1]) : '-';

                preg_match('/Kewarganegaraan\s*:\s*(.*?)(?=\s*Alamat|\s*Keterangan|$)/i', $entry, $mNation);
                $nationality = isset($mNation[1]) ? trim($mNation[1]) : 'Indonesia';

                if (strlen($name) < 3) continue;

                // GABUNGKAN ALIAS KE DESCRIPTION (Agar muat banyak)
                $description = "Import Otomatis PDF. " . $aliasInfo;

                DttotList::create([
                    'name' => strtoupper($name), // Nama Utama saja
                    'birth_info' => $birthInfo,
                    'address' => $address,
                    'nationality' => $nationality,
                    'description' => $description, // Alias panjang masuk sini
                    'source_doc' => $file->getClientOriginalName()
                ]);
                
                $count++;
            }

            if ($count == 0) {
                return back()->with('error', 'Gagal membaca pola data. Pastikan format PDF sesuai standar DTTOT Polri.');
            }

            return back()->with('success', "BERHASIL! {$count} Data Terduga Teroris telah ditambahkan.");

        } catch (\Exception $e) {
            return back()->with('error', 'Error System: ' . $e->getMessage());
        }
    }

    // FITUR: HAPUS SEMUA DATA (RESET)
    public function dttotTruncate()
    {
        try {
            DttotList::truncate();
            return back()->with('success', 'DATABASE DTTOT BERHASIL DIKOSONGKAN. Silakan upload data update terbaru.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal reset database: ' . $e->getMessage());
        }
    }

    public function dttotDestroy($id)
    {
        DttotList::findOrFail($id)->delete();
        return back()->with('success', 'Data berhasil dihapus.');
    }

    // ================= LTKT =================
    public function ltktIndex(Request $request)
    {
        $month = $request->input('month', date('m'));
        $year  = $request->input('year', date('Y'));

        $singleTrx = Transaction::with('branch')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('total_idr', '>=', 100000000) 
                        ->orderBy('total_idr', 'desc')
                        ->get();

        $dailyAccumulation = Transaction::select(
                                'customer_name', 'customer_identity_no', 
                                DB::raw('DATE(created_at) as trx_date'), 
                                DB::raw('SUM(total_idr) as total_daily'),
                                DB::raw('COUNT(*) as freq'),
                                DB::raw('MAX(branch_id) as branch_id')
                            )
                            ->whereMonth('created_at', $month)
                            ->whereYear('created_at', $year)
                            ->groupBy('customer_identity_no', 'customer_name', DB::raw('DATE(created_at)'))
                            ->having('total_daily', '>=', 100000000)
                            ->having('freq', '>', 1) 
                            ->get();

        $highRiskProfiles = Transaction::select(
                                'customer_name', 'customer_identity_no',
                                DB::raw('SUM(total_idr) as total_volume'),
                                DB::raw('COUNT(*) as total_freq'),
                                DB::raw('MAX(created_at) as last_trx')
                            )
                            ->whereMonth('created_at', $month)
                            ->whereYear('created_at', $year)
                            ->groupBy('customer_identity_no', 'customer_name')
                            ->orderBy('total_volume', 'desc')
                            ->limit(10) 
                            ->get();

        return view('admin.compliance.ltkt', compact('singleTrx', 'dailyAccumulation', 'highRiskProfiles', 'month', 'year'));
    }

    // ================= LTKM =================
    public function ltkmIndex()
    {
        $reports = SuspiciousReport::with('user')->orderBy('created_at', 'desc')->get();
        return view('admin.compliance.ltkm', compact('reports'));
    }

    public function ltkmStore(Request $request)
    {
        $request->validate([
            'customer_name' => 'required',
            'suspicious_reason' => 'required',
        ]);

        SuspiciousReport::create([
            'customer_name' => strtoupper($request->customer_name),
            'identity_no' => $request->identity_no ?? '-',
            'suspicious_reason' => $request->suspicious_reason,
            'status' => 'PENDING',
            'reported_by' => Auth::id()
        ]);

        return back()->with('success', 'Laporan LTKM Berhasil Dibuat.');
    }
}