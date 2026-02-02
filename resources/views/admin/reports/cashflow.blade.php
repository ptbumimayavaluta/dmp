@extends('layouts.app')

@section('content')
<div class="flex flex-col h-full bg-gray-50 pb-20">
    
    <style>
        /* --- GAYA KHUSUS CETAK & EXCEL --- */
        @media print {
            @page {
                size: A4 portrait; /* Potrait cukup untuk arus kas */
                margin: 10mm;
            }
            body { 
                background: white !important;
                font-family: sans-serif;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .no-print, aside, nav, header, footer, form, .btn-action, .screen-only { 
                display: none !important; 
            }
            
            /* RESET TAMPILAN */
            .main-container, .card-box { 
                box-shadow: none !important; 
                border: none !important; 
                margin: 0 !important; 
                padding: 0 !important;
            }

            /* HEADER PRINT */
            .print-header { 
                display: block !important; 
                text-align: center; 
                margin-bottom: 15px;
                border-bottom: 2px solid black;
                padding-bottom: 10px;
            }

            /* TABEL UTAMA */
            table { width: 100% !important; border-collapse: collapse !important; font-size: 11px !important; margin-bottom: 20px !important; }
            th, td { border: 1px solid #000 !important; padding: 4px !important; background: white !important; }
            
            /* Warna Header & Teks saat Print */
            .text-primary { color: #000 !important; }
            .bg-primary { background-color: #eee !important; color: #000 !important; }
            .text-green-600, .text-red-600 { color: #000 !important; }
        }
        
        /* Helper untuk layar biasa */
        .print-header { display: none; }
        
        /* Custom Table Border untuk Web */
        .table-bordered th, .table-bordered td {
            border: 1px solid #e2e8f0;
        }
    </style>

    {{-- 1. HEADER & FILTER (WEB ONLY) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-8 no-print">
        <div class="flex flex-col md:flex-row justify-between items-center gap-4">
            
            {{-- JUDUL --}}
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight flex items-center gap-2">
                    {{-- Ikon memakai text-primary --}}
                    <svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    Laporan Arus Kas (Rupiah)
                </h2>
                <p class="text-xs text-gray-500 mt-1 uppercase font-bold tracking-wide">
                    Rekapitulasi keluar masuk uang tunai (Cash Flow).
                </p>
            </div>

            {{-- FORM FILTER --}}
            <form action="{{ route('reports.cashflow') }}" method="GET" class="flex flex-wrap items-center gap-3 justify-end">
                @if(Auth::user()->role == 'admin' || Auth::user()->role == 'owner')
                    <select name="branch_id" class="border-gray-300 rounded-lg text-xs font-bold text-gray-700 h-10 focus:ring-primary focus:border-primary bg-white cursor-pointer" onchange="this.form.submit()">
                        <option value="">-- SEMUA CABANG --</option>
                        @foreach(\App\Models\Branch::all() as $b)
                            <option value="{{ $b->id }}" {{ (isset($branchId) && $branchId == $b->id) ? 'selected' : '' }}>
                                {{ $b->name }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <div class="flex items-center gap-2 bg-gray-50 p-1.5 rounded-lg border border-gray-200">
                    <input type="date" name="start_date" value="{{ $startDate }}" class="border-none bg-transparent text-xs font-bold text-gray-700 focus:ring-0 h-7 cursor-pointer">
                    <span class="text-gray-400 font-bold">-</span>
                    <input type="date" name="end_date" value="{{ $endDate }}" class="border-none bg-transparent text-xs font-bold text-gray-700 focus:ring-0 h-7 cursor-pointer">
                    <button type="submit" class="bg-primary text-white px-3 py-1.5 rounded-md text-xs font-bold hover:opacity-90 transition ml-1 shadow-sm">CARI</button>
                </div>

                <div class="flex gap-2 ml-2">
                    <button type="button" onclick="exportToExcel()" class="bg-green-600 hover:bg-green-700 text-white px-3 py-2 rounded-lg shadow transition flex items-center gap-1 h-10" title="Download Excel">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span class="text-xs font-bold">XLS</span>
                    </button>
                    <button type="button" onclick="window.print()" class="bg-gray-800 hover:bg-black text-white px-3 py-2 rounded-lg shadow transition flex items-center gap-1 h-10" title="Print PDF">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        <span class="text-xs font-bold">PDF</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- 2. AREA LAPORAN (PRINTABLE) --}}
    <div id="printableArea" class="bg-white p-8 shadow-sm rounded-xl border border-gray-200 mx-4 md:mx-0">
        
        {{-- Header Cetak --}}
        <div class="print-header">
            <h1 style="font-size: 18px; font-weight: bold; margin: 0; text-transform: uppercase;">PT. DINAR MITRA PRATAMA</h1>
            <p style="margin: 0; font-size: 12px;">Authorized Money Changer</p>
            <hr style="border: 0; border-top: 2px solid black; margin: 10px 0;">
            <h2 style="font-size: 16px; font-weight: bold; margin: 0;">LAPORAN ARUS KAS HARIAN (FISIK RUPIAH)</h2>
            <p style="margin: 5px 0; font-size: 12px;">
                Periode: {{ \Carbon\Carbon::parse($startDate)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->format('d/m/Y') }}
                @if(isset($branchId) && $branchId) | Cabang: {{ \App\Models\Branch::find($branchId)->name ?? 'Semua' }} @endif
            </p>
        </div>

        {{-- TABEL 1: RINGKASAN SALDO --}}
        <div class="mb-8">
            <div class="px-1 py-2 border-b border-gray-100 mb-2 no-print flex items-center gap-2">
                 <span class="w-1.5 h-5 bg-primary rounded-full"></span>
                 <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide">A. Ringkasan Pergerakan Kas</h3>
            </div>
            <h3 class="font-bold mb-2 hidden print-block" style="font-size: 14px; text-transform: uppercase;">A. Ringkasan Pergerakan Kas</h3>
            
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full text-sm text-left border-collapse">
                    <thead>
                        {{-- HEADER PUTIH CLEAN --}}
                        <tr class="bg-white text-primary text-xs uppercase font-bold text-center border-b-2 border-primary tracking-wider">
                            <th class="p-4" style="width: 25%;">SALDO AWAL</th>
                            <th class="p-4" style="width: 25%;">TOTAL MASUK (+)</th>
                            <th class="p-4" style="width: 25%;">TOTAL KELUAR (-)</th>
                            <th class="p-4" style="width: 25%;">SALDO AKHIR</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="text-center font-mono font-bold text-sm bg-white">
                            <td class="p-4 border-r border-gray-100 text-gray-900">Rp {{ number_format($saldoAwal) }}</td>
                            <td class="p-4 border-r border-gray-100 text-green-700">Rp {{ number_format($totalMasuk) }}</td>
                            <td class="p-4 border-r border-gray-100 text-red-700">Rp {{ number_format($totalKeluar) }}</td>
                            <td class="p-4 text-primary bg-blue-50/20">Rp {{ number_format($currentBalance) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- TABEL 2: RINCIAN MUTASI --}}
        <div class="mb-6">
            <div class="px-1 py-2 border-b border-gray-100 mb-2 no-print flex items-center gap-2">
                 <span class="w-1.5 h-5 bg-blue-400 rounded-full"></span>
                 <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide">B. Rincian Transaksi</h3>
            </div>
            <h3 class="font-bold mb-2 hidden print-block" style="font-size: 14px; text-transform: uppercase;">B. Rincian Transaksi</h3>

            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="w-full text-sm text-left border-collapse">
                    <thead>
                        {{-- HEADER PUTIH CLEAN --}}
                        <tr class="bg-white text-primary text-xs uppercase font-bold text-center border-b-2 border-primary tracking-wider">
                            <th class="p-3" style="width: 15%;">WAKTU</th>
                            <th class="p-3" style="width: 15%;">NO. REF</th>
                            <th class="p-3 text-left">KETERANGAN TRANSAKSI</th>
                            <th class="p-3" style="width: 15%;">MASUK (DEBIT)</th>
                            <th class="p-3" style="width: 15%;">KELUAR (KREDIT)</th>
                            <th class="p-3 bg-blue-50/50" style="width: 15%;">SALDO</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        {{-- Baris Saldo Awal --}}
                        <tr class="bg-gray-50 text-xs italic font-medium text-gray-500">
                            <td colspan="2" class="p-3 text-center border-r border-gray-100">-</td>
                            <td class="p-3 font-bold border-r border-gray-100 uppercase">SALDO AWAL (SISA SEBELUMNYA)</td>
                            <td class="p-3 text-center border-r border-gray-100">-</td>
                            <td class="p-3 text-center border-r border-gray-100">-</td>
                            <td class="p-3 text-right font-bold font-mono text-gray-900 bg-gray-100">Rp {{ number_format($saldoAwal) }}</td>
                        </tr>

                        @php $runningBalance = $saldoAwal; @endphp
                        
                        @foreach($data as $row)
                        @php $runningBalance = $row['balance']; @endphp
                        <tr class="text-xs hover:bg-blue-50 transition duration-150">
                            <td class="p-3 text-center text-gray-900 border-r border-gray-100">{{ \Carbon\Carbon::parse($row['date'])->format('d/m/Y H:i') }}</td>
                            <td class="p-3 text-center font-mono text-gray-500 border-r border-gray-100">{{ $row['ref'] }}</td>
                            <td class="p-3 text-gray-900 font-medium border-r border-gray-100">
                                {{ $row['desc'] }}
                                {{-- Label Kategori --}}
                                @if(str_contains($row['ref'], 'EXP')) <span class="text-[9px] font-bold text-red-600 bg-red-50 border border-red-200 px-1 rounded ml-1">BIAYA</span> @endif
                                @if(str_contains($row['ref'], 'CAP')) <span class="text-[9px] font-bold text-green-600 bg-green-50 border border-green-200 px-1 rounded ml-1">MODAL</span> @endif
                                @if(str_contains($row['ref'], 'EOS')) <span class="text-[9px] font-bold text-orange-600 bg-orange-50 border border-orange-200 px-1 rounded ml-1">SETOR</span> @endif
                            </td>
                            
                            {{-- Warna Amount Hitam (Font Bold untuk kontras) --}}
                            <td class="p-3 text-right font-mono font-bold text-gray-900 border-r border-gray-100">
                                {{ $row['in'] > 0 ? number_format($row['in']) : '-' }}
                            </td>
                            <td class="p-3 text-right font-mono font-bold text-gray-900 border-r border-gray-100">
                                {{ $row['out'] > 0 ? number_format($row['out']) : '-' }}
                            </td>
                            
                            <td class="p-3 text-right font-mono font-bold text-primary bg-blue-50/20">
                                Rp {{ number_format($row['balance']) }}
                            </td>
                        </tr>
                        @endforeach

                        @if(count($data) == 0)
                        <tr>
                            <td colspan="6" class="text-center p-8 text-gray-400 italic bg-gray-50">Tidak ada transaksi pada periode ini.</td>
                        </tr>
                        @endif
                    </tbody>
                    <tfoot class="bg-gray-50 border-t-2 border-primary">
                        <tr class="font-bold text-xs">
                            <td colspan="3" class="p-4 text-right uppercase text-gray-600 pr-4 tracking-wider">TOTAL PERGERAKAN PERIODE INI:</td>
                            <td class="p-4 text-right font-mono text-green-700 bg-white border-l border-gray-200">Rp {{ number_format($totalMasuk) }}</td>
                            <td class="p-4 text-right font-mono text-red-700 bg-white border-l border-gray-200">Rp {{ number_format($totalKeluar) }}</td>
                            <td class="bg-gray-100 border-l border-gray-200"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>
</div>

{{-- SCRIPT EXPORT --}}
<script>
    function exportToExcel() {
        var startDate = "{{ $startDate }}";
        var fileName = 'Laporan_Arus_Kas_' + startDate + '.xls';
        
        var content = document.getElementById('printableArea').innerHTML;
        
        var excelContent = `
            <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
            <head>
                <style>
                    body { font-family: sans-serif; }
                    table { border-collapse: collapse; width: 100%; margin-bottom: 20px; }
                    th, td { border: 1px solid #000000; padding: 5px; }
                    .text-center { text-align: center; }
                    .text-right { text-align: right; }
                    /* Paksa warna header Excel */
                    th { background-color: #f0f0f0; font-weight: bold; }
                </style>
            </head>
            <body>
                ${content}
            </body>
            </html>
        `;

        var blob = new Blob([excelContent], {type: "application/vnd.ms-excel"});
        var link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.download = fileName;
        link.click();
    }
</script>
@endsection