<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class AssessmentController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->input('year', date('Y'));

        // ============================================================
        // 1. ANALISIS TRANSAKSI KUPVA BB (Nominal Rp)
        // ============================================================
        $targetCurrencies = [
            'USD', 'SGD', 'EUR', 'AUD', 'MYR', 'JPY', 
            'CNY', 'HKD', 'THB', 'SAR', 'GBP'
        ];

        $rawCurrencyData = Transaction::select('currency', DB::raw('SUM(total_idr) as total_nominal'))
            ->whereYear('created_at', $year)
            ->groupBy('currency')
            ->pluck('total_nominal', 'currency')
            ->toArray();

        $currencyReport = [];
        $totalCurrencyNominal = 0;

        foreach ($targetCurrencies as $code) {
            $val = $rawCurrencyData[$code] ?? 0;
            $currencyReport[$code] = $val;
            $totalCurrencyNominal += $val;
            unset($rawCurrencyData[$code]);
        }
        
        $othersNominal = array_sum($rawCurrencyData);
        $currencyReport['Lainnya'] = $othersNominal;
        $totalCurrencyNominal += $othersNominal;


        // ============================================================
        // 2. MITRA KERJA SAMA BERDASARKAN NEGARA (Jumlah Orang)
        // ============================================================
        $rawCountryData = Transaction::select('customer_country', DB::raw('COUNT(DISTINCT customer_identity_no) as total_people'))
            ->whereYear('created_at', $year)
            ->whereNotNull('customer_country')
            ->groupBy('customer_country')
            ->get();

        $countryReport = [
            'Domestik' => 0,
            'Asing Australia' => 0,
            'Asing Amerika' => 0,
            'Asing Jepang' => 0,
            'Asing Lainnya' => 0
        ];

        foreach ($rawCountryData as $row) {
            $c = strtoupper(trim($row->customer_country));
            $val = $row->total_people;

            if ($c === 'INDONESIA' || $c === 'IDN') {
                $countryReport['Domestik'] += $val;
            } elseif (str_contains($c, 'AUSTRALIA')) {
                $countryReport['Asing Australia'] += $val;
            } elseif (str_contains($c, 'USA') || str_contains($c, 'AMERICA') || str_contains($c, 'UNITED STATES')) {
                $countryReport['Asing Amerika'] += $val;
            } elseif (str_contains($c, 'JAPAN') || str_contains($c, 'JEPANG')) {
                $countryReport['Asing Jepang'] += $val;
            } else {
                $countryReport['Asing Lainnya'] += $val;
            }
        }
        $totalPeopleCountry = array_sum($countryReport);


        // ============================================================
        // 3. PROFIL PEKERJAAN NASABAH (SESUAI LAMPIRAN GAMBAR)
        // ============================================================
        $rawJobData = Transaction::select('customer_job', DB::raw('COUNT(DISTINCT customer_identity_no) as total_people'))
            ->whereYear('created_at', $year)
            ->where('customer_type', 'INDIVIDUAL') // HANYA INDIVIDU
            ->groupBy('customer_job')
            ->get();

        // Inisialisasi Kategori Lengkap Sesuai Gambar
        $jobReport = [
            'Pejabat Negara' => 0,
            'Wirausaha/Wiraswasta' => 0,
            'Karyawan Swasta' => 0,
            'Pegawai Negeri Sipil (PNS)' => 0,
            'Profesi Keuangan Lainnya' => 0,
            'Profesional' => 0,
            'Pengurus/Pegawai BUMN/BUMD' => 0,
            'Ibu Rumah Tangga' => 0,
            'TNI' => 0,
            'Polri' => 0,
            'Pelajar/Mahasiswa' => 0,
            'Pengurus Yayasan/Lembaga Hukum' => 0,
            'Artis/Content Creator/Kreatif' => 0,
            'Pengajar' => 0,
            'Pengurus Ormas/LSM' => 0,
            'Sopir' => 0,
            'Asisten Rumah Tangga (ART)' => 0,
            'Buruh' => 0,
            'Tenaga Keamanan' => 0,
            'Atlet/Olahragawan' => 0,
            'Tokoh Agama' => 0,
            'Pengurus Partai Politik' => 0,
            'Lainnya' => 0
        ];

        foreach ($rawJobData as $row) {
            $j = strtoupper(trim($row->customer_job)); // Normalisasi huruf besar
            $val = $row->total_people;

            // --- LOGIKA MAPPING (INDONESIA + INGGRIS) ---

            // 1. PEJABAT NEGARA (Government Official/PEP)
            if (str_contains($j, 'PEJABAT') || str_contains($j, 'DPR') || str_contains($j, 'BUPATI') || str_contains($j, 'WALIKOTA') || str_contains($j, 'GUBERNUR') || str_contains($j, 'MENTERI') || str_contains($j, 'DUBES') || 
                str_contains($j, 'AMBASSADOR') || str_contains($j, 'DIPLOMAT') || str_contains($j, 'SENATOR') || str_contains($j, 'MAYOR')) {
                $jobReport['Pejabat Negara'] += $val;
            } 
            // 2. PNS / GOVERNMENT EMPLOYEE
            elseif (str_contains($j, 'PNS') || str_contains($j, 'ASN') || str_contains($j, 'NEGERI') || str_contains($j, 'PEMDA') || str_contains($j, 'DINAS') || str_contains($j, 'KEMENTERIAN') || 
                str_contains($j, 'CIVIL SERVANT') || str_contains($j, 'GOVERNMENT') || str_contains($j, 'PUBLIC SERVANT')) {
                $jobReport['Pegawai Negeri Sipil (PNS)'] += $val;
            } 
            // 3. TNI / MILITARY
            elseif (str_contains($j, 'TNI') || str_contains($j, 'TENTARA') || str_contains($j, 'ABRI') || 
                str_contains($j, 'ARMY') || str_contains($j, 'MILITARY') || str_contains($j, 'SOLDIER') || str_contains($j, 'NAVY') || str_contains($j, 'AIR FORCE')) {
                $jobReport['TNI'] += $val;
            } 
            // 4. POLRI / POLICE
            elseif (str_contains($j, 'POLRI') || str_contains($j, 'POLISI') || str_contains($j, 'BRIMOB') || 
                str_contains($j, 'POLICE') || str_contains($j, 'COP') || str_contains($j, 'DETECTIVE')) {
                $jobReport['Polri'] += $val;
            } 
            // 5. BUMN / BUMD (State Owned)
            elseif (str_contains($j, 'BUMN') || str_contains($j, 'BUMD') || str_contains($j, 'PERTAMINA') || str_contains($j, 'PLN') || 
                str_contains($j, 'STATE OWNED') || str_contains($j, 'STATE COMPANY')) {
                $jobReport['Pengurus/Pegawai BUMN/BUMD'] += $val;
            }
            // 6. IBU RUMAH TANGGA / HOUSEWIFE
            elseif (str_contains($j, 'RUMAH TANGGA') || str_contains($j, 'IRT') || $j === 'IBU' || $j === 'ISTRI' || 
                str_contains($j, 'HOUSEWIFE') || str_contains($j, 'HOMEMAKER')) {
                $jobReport['Ibu Rumah Tangga'] += $val;
            } 
            // 7. PELAJAR / MAHASISWA / STUDENT
            elseif (str_contains($j, 'PELAJAR') || str_contains($j, 'MAHASISWA') || str_contains($j, 'SISWA') || 
                str_contains($j, 'STUDENT') || str_contains($j, 'UNDERGRADUATE') || str_contains($j, 'SCHOLAR')) {
                $jobReport['Pelajar/Mahasiswa'] += $val;
            } 
            // 8. PROFESIONAL (Doctor, Engineer, Lawyer, dll)
            elseif (str_contains($j, 'DOKTER') || str_contains($j, 'BIDAN') || str_contains($j, 'PERAWAT') || str_contains($j, 'PENGACARA') || str_contains($j, 'NOTARIS') || str_contains($j, 'ARSITEK') || str_contains($j, 'KONSULTAN') || str_contains($j, 'INSINYUR') || str_contains($j, 'PROGRAMMER') || str_contains($j, 'IT ') || str_contains($j, 'PILOT') || 
                str_contains($j, 'DOCTOR') || str_contains($j, 'NURSE') || str_contains($j, 'LAWYER') || str_contains($j, 'ATTORNEY') || str_contains($j, 'ARCHITECT') || str_contains($j, 'CONSULTANT') || str_contains($j, 'ENGINEER') || str_contains($j, 'DEVELOPER')) {
                $jobReport['Profesional'] += $val;
            }
            // 9. PROFESI KEUANGAN / FINANCE
            elseif (str_contains($j, 'AKUNTAN') || str_contains($j, 'AUDITOR') || str_contains($j, 'FINANCE') || str_contains($j, 'BANK') || str_contains($j, 'BENDAHARA') || 
                str_contains($j, 'ACCOUNTANT') || str_contains($j, 'BANKER') || str_contains($j, 'FINANCIAL') || str_contains($j, 'TREASURER')) {
                $jobReport['Profesi Keuangan Lainnya'] += $val;
            }
            // 10. PENGAJAR / TEACHER
            elseif (str_contains($j, 'GURU') || str_contains($j, 'DOSEN') || str_contains($j, 'PENGAJAR') || str_contains($j, 'INSTRUKTUR') || 
                str_contains($j, 'TEACHER') || str_contains($j, 'LECTURER') || str_contains($j, 'PROFESSOR') || str_contains($j, 'INSTRUCTOR')) {
                $jobReport['Pengajar'] += $val;
            }
            // 11. ARTIS / CREATIVE
            elseif (str_contains($j, 'ARTIS') || str_contains($j, 'SENIMAN') || str_contains($j, 'CONTENT') || str_contains($j, 'YOUTUBER') || str_contains($j, 'DESAINER') || str_contains($j, 'PENULIS') || 
                str_contains($j, 'ARTIST') || str_contains($j, 'MUSICIAN') || str_contains($j, 'ACTOR') || str_contains($j, 'DESIGNER') || str_contains($j, 'WRITER') || str_contains($j, 'CREATOR')) {
                $jobReport['Artis/Content Creator/Kreatif'] += $val;
            }
            // 12. BURUH / WORKER
            elseif (str_contains($j, 'BURUH') || str_contains($j, 'TUKANG') || str_contains($j, 'KULI') || str_contains($j, 'FREELANCE') || 
                str_contains($j, 'WORKER') || str_contains($j, 'LABOR') || str_contains($j, 'FREELANCER')) {
                $jobReport['Buruh'] += $val;
            }
            // 13. SOPIR / DRIVER
            elseif (str_contains($j, 'SOPIR') || str_contains($j, 'DRIVER') || str_contains($j, 'SUPIR') || str_contains($j, 'OJEK') || str_contains($j, 'TAXI')) {
                $jobReport['Sopir'] += $val;
            }
            // 14. ART / MAID
            elseif (str_contains($j, 'ART') || str_contains($j, 'PEMBANTU') || str_contains($j, 'ASISTEN RUMAH') || 
                str_contains($j, 'MAID') || str_contains($j, 'HOUSEKEEPER') || str_contains($j, 'NANNY') || str_contains($j, 'BABYSITTER')) {
                $jobReport['Asisten Rumah Tangga (ART)'] += $val;
            }
            // 15. TOKOH AGAMA / RELIGIOUS
            elseif (str_contains($j, 'USTAD') || str_contains($j, 'PENDETA') || str_contains($j, 'ULAMA') || 
                str_contains($j, 'PRIEST') || str_contains($j, 'PASTOR') || str_contains($j, 'MONK') || str_contains($j, 'IMAM')) {
                $jobReport['Tokoh Agama'] += $val;
            }
            // 16. WIRAUSAHA / BUSINESSMAN / ENTREPRENEUR
            elseif (str_contains($j, 'WIRA') || str_contains($j, 'DAGANG') || str_contains($j, 'BISNIS') || str_contains($j, 'OWNER') || str_contains($j, 'PEMILIK') || str_contains($j, 'USAHA') || str_contains($j, 'TOKO') || 
                str_contains($j, 'BUSINESS') || str_contains($j, 'ENTREPRENEUR') || str_contains($j, 'SELF EMPLOYED') || str_contains($j, 'MERCHANT') || str_contains($j, 'FOUNDER') || str_contains($j, 'TRADER')) {
                $jobReport['Wirausaha/Wiraswasta'] += $val;
            }
            // 17. KARYAWAN SWASTA / EMPLOYEE (General Catch-All)
            elseif (str_contains($j, 'SWASTA') || str_contains($j, 'KARYAWAN') || str_contains($j, 'STAFF') || str_contains($j, 'MANAGER') || str_contains($j, 'ADMIN') || str_contains($j, 'DIREKTUR') || str_contains($j, 'SUPERVISOR') || str_contains($j, 'MARKETING') || str_contains($j, 'SALES') || str_contains($j, 'HOTEL') || str_contains($j, 'RESTORAN') || str_contains($j, 'CHEF') || 
                str_contains($j, 'EMPLOYEE') || str_contains($j, 'OFFICER') || str_contains($j, 'CLERK') || str_contains($j, 'DIRECTOR') || str_contains($j, 'CEO') || str_contains($j, 'COO') || str_contains($j, 'SECRETARY') || str_contains($j, 'PRIVATE') || str_contains($j, 'ASSISTANT')) {
                $jobReport['Karyawan Swasta'] += $val;
            }
            // 18. RETIRED (Pensiunan - biasanya turis lansia) -> Masuk Lainnya atau buat kategori baru, tapi disini masuk Lainnya/Swasta
            elseif (str_contains($j, 'RETIRED') || str_contains($j, 'PENSIUNAN')) {
                $jobReport['Lainnya'] += $val; // Atau masukkan ke Karyawan jika mau
            }
            // SISANYA MASUK LAINNYA
            else {
                $jobReport['Lainnya'] += $val;
            }
        }
        $totalPeopleJob = array_sum($jobReport);


        // ============================================================
        // 4. PENGGUNA JASA BADAN USAHA (HANYA KORPORASI)
        // ============================================================
        $rawCorpData = Transaction::select('customer_name', DB::raw('COUNT(DISTINCT customer_identity_no) as total_entity'))
            ->whereYear('created_at', $year)
            ->where('customer_type', 'CORPORATE') // Filter Kunci
            ->groupBy('customer_name')
            ->get();

        $corporateReport = [
            'Perseroan Terbatas (PT/BUMN)' => 0,
            'Persekutuan Komanditer (CV)' => 0,
            'Koperasi' => 0,
            'Yayasan' => 0,
            'Perkumpulan/Lainnya' => 0
        ];

        foreach ($rawCorpData as $row) {
            $name = strtoupper($row->customer_name);
            $val = $row->total_entity;
            
            // LOGIKA DETEKSI BADAN USAHA
            if (str_contains($name, 'PT ') || str_contains($name, 'PT.') || str_contains($name, 'PERSERO') || str_contains($name, 'TBK')) {
                $corporateReport['Perseroan Terbatas (PT/BUMN)'] += $val;
            } elseif (str_contains($name, 'CV ') || str_contains($name, 'CV.') || str_contains($name, 'KOMANDITER')) {
                $corporateReport['Persekutuan Komanditer (CV)'] += $val;
            } elseif (str_contains($name, 'KOPERASI') || str_contains($name, 'KUD ') || str_contains($name, 'KSP ')) {
                $corporateReport['Koperasi'] += $val;
            } elseif (str_contains($name, 'YAYASAN')) {
                $corporateReport['Yayasan'] += $val;
            } else {
                $corporateReport['Perkumpulan/Lainnya'] += $val;
            }
        }
        $totalCorporate = array_sum($corporateReport);

        // RETURN VIEW
        return view('admin.customers.assessment', compact(
            'year',
            'currencyReport', 'totalCurrencyNominal',
            'countryReport', 'totalPeopleCountry',
            'jobReport', 'totalPeopleJob',
            'corporateReport', 'totalCorporate'
        ));
    }
}