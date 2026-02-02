@extends('layouts.app')

@section('content')
<div class="flex flex-col h-full bg-gray-50 pb-20">

    <style>
        /* --- CSS KHUSUS PRINT & EXPORT --- */
        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }
            body { 
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                background: white !important;
                font-family: sans-serif;
            }
            
            /* Sembunyikan elemen navigasi & web-only layout */
            aside, nav, .no-print, form, .btn-action, .screen-only { 
                display: none !important; 
            }
            
            /* Munculkan elemen khusus print */
            .print-only { display: block !important; }

            /* Reset Layout untuk Pagination */
            .flex-col, .overflow-hidden, .card-box, .main-container { 
                display: block !important;
                overflow: visible !important; 
                height: auto !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            /* Header Laporan Print */
            .print-header { 
                display: block !important; 
                text-align: center; 
                margin-bottom: 20px; 
                border-bottom: 2px solid #000; 
                padding-bottom: 10px; 
            }

            /* STANDARD TABLE STYLING (Agar Excel & PDF Rapi) */
            table { 
                width: 100% !important; 
                border-collapse: collapse !important; 
                font-size: 11px !important; 
                margin-bottom: 20px !important;
            }
            th, td { 
                border: 1px solid #000 !important; 
                padding: 6px !important; 
                color: #000 !important; 
                vertical-align: top;
            }
            thead { display: table-header-group; } 
            tr { page-break-inside: avoid; } 
            
            /* Paksa Hitam Putih saat Print */
            .text-primary { color: #000 !important; }
            .bg-primary { background-color: #eee !important; color: #000 !important; }
            .text-green-600, .text-red-600 { color: #000 !important; }
        }
        
        /* Helper Classes */
        .print-header { display: none; }
        .print-only { display: none; }
    </style>

    {{-- HEADER & FILTER SECTION (TAMPILAN WEB) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-8 no-print">
        <div class="flex flex-col md:flex-row justify-between items-center gap-4">
            
            {{-- JUDUL HALAMAN --}}
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight flex items-center gap-2">
                    <svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Laporan Mutasi Bulanan
                </h2>
                <p class="text-xs text-gray-500 mt-1 uppercase font-bold tracking-wide">
                    Periode: {{ date('F Y', mktime(0, 0, 0, $filterMonth, 1, $filterYear)) }}
                </p>
            </div>

            {{-- FORM FILTER --}}
            <form action="{{ route('mutasi.bulanan') }}" method="GET" class="flex flex-wrap items-center gap-3 justify-end">
                @if(Auth::user()->role == 'admin' || Auth::user()->role == 'owner')
                    <select name="branch_id" class="border-gray-300 rounded-lg text-xs font-bold text-gray-700 focus:ring-primary focus:border-primary bg-white cursor-pointer h-10" onchange="this.form.submit()">
                        <option value="">-- SEMUA CABANG --</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="month" class="border-gray-300 rounded-lg text-xs font-bold text-gray-700 focus:ring-primary focus:border-primary bg-white cursor-pointer h-10" onchange="this.form.submit()">
                    @foreach(range(1, 12) as $m)
                        <option value="{{ $m }}" {{ $filterMonth == $m ? 'selected' : '' }}>{{ date('F', mktime(0,0,0,$m, 1)) }}</option>
                    @endforeach
                </select>
                <select name="year" class="border-gray-300 rounded-lg text-xs font-bold text-gray-700 focus:ring-primary focus:border-primary bg-white cursor-pointer h-10" onchange="this.form.submit()">
                    @foreach(range(date('Y')-2, date('Y')+2) as $y)
                        <option value="{{ $y }}" {{ $filterYear == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endforeach
                </select>
                
                {{-- TOMBOL EXPORT --}}
                <div class="flex gap-2 ml-2">
                    <button type="button" onclick="exportToExcel()" class="bg-green-600 hover:bg-green-700 text-white px-3 py-2 rounded-lg transition shadow flex items-center gap-1 h-10" title="Download Excel">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                        <span class="text-xs font-bold">XLS</span>
                    </button>
                    <button type="button" onclick="window.print()" class="bg-primary hover:opacity-90 text-white px-3 py-2 rounded-lg transition shadow flex items-center gap-1 h-10" title="Cetak PDF">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        <span class="text-xs font-bold">PDF</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- LOGIKA PHP: HITUNG HPP & LABA RUGI --}}
    @php
        $hpp = $valuation['start'] + $brankas['out'] - $valuation['end'];
        $labaKotor = $brankas['in'] - $hpp;
        $biayaOps = $brankas['expense'];
        $labaBersih = $labaKotor - $biayaOps;
    @endphp

    {{-- CONTAINER UTAMA PRINT/EXPORT --}}
    <div id="printableArea" class="px-6 pb-10 space-y-8">

        {{-- HEADER SURAT (HANYA MUNCUL DI PRINT) --}}
        <div class="print-header">
            <h1 class="text-2xl font-bold uppercase">PT. DINAR MITRA PRATAMA</h1>
            <p class="text-sm">Authorized Money Changer</p>
            <hr class="my-2 border-black">
            <h2 class="text-xl font-bold mt-2">LAPORAN MUTASI BULANAN</h2>
            <p class="text-sm">
                Periode: {{ date('F Y', mktime(0, 0, 0, $filterMonth, 1, $filterYear)) }}
                @if(Auth::user()->role == 'admin' && request('branch_id')) | Cabang: {{ $branches->where('id', request('branch_id'))->first()->name ?? '-' }} @endif
            </p>
        </div>

        {{-- ====================================================== --}}
        {{-- BAGIAN 1: SUMMARY (Dual Mode: Screen vs Print/Table)   --}}
        {{-- ====================================================== --}}

        {{-- MODE A: LAYAR (KARTU STATISTIK) - DIHIDDEN SAAT PRINT --}}
        <div class="screen-only no-print">
            {{-- Baris 1: Arus Kas Fisik --}}
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                <div class="p-4 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <span class="text-[10px] text-gray-500 font-bold uppercase block tracking-wider">MODAL AWAL</span>
                    <span class="text-sm font-mono font-bold text-gray-800">Rp {{ number_format($brankas['start']) }}</span>
                </div>
                <div class="p-4 bg-white border border-green-200 rounded-xl shadow-sm">
                    <span class="text-[10px] text-green-600 font-bold uppercase block tracking-wider">PENJUALAN (IN)</span>
                    <span class="text-sm font-mono font-bold text-green-700">Rp {{ number_format($brankas['in']) }}</span>
                </div>
                <div class="p-4 bg-white border border-red-200 rounded-xl shadow-sm">
                    <span class="text-[10px] text-red-600 font-bold uppercase block tracking-wider">PEMBELIAN (OUT)</span>
                    <span class="text-sm font-mono font-bold text-red-700">Rp {{ number_format($brankas['out']) }}</span>
                </div>
                <div class="p-4 bg-white border border-orange-200 rounded-xl shadow-sm">
                    <span class="text-[10px] text-orange-600 font-bold uppercase block tracking-wider">BIAYA OPS</span>
                    <span class="text-sm font-mono font-bold text-orange-600">Rp {{ number_format($brankas['expense']) }}</span>
                </div>
                <div class="p-4 bg-primary text-white rounded-xl shadow-lg">
                    <span class="text-[10px] text-white/80 font-bold uppercase block tracking-wider">SALDO AKHIR (FISIK)</span>
                    <span class="text-lg font-mono font-bold">Rp {{ number_format($brankas['end']) }}</span>
                </div>
            </div>

            {{-- Baris 2: Analisa Laba Rugi (Card Style) --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="border border-gray-200 rounded-xl bg-white shadow-sm overflow-hidden">
                    <div class="bg-gray-50 px-6 py-3 border-b border-gray-100 font-bold text-gray-700 text-sm">HARGA POKOK PENJUALAN (HPP)</div>
                    <div class="p-6 text-xs space-y-3">
                        <div class="flex justify-between"><span>Persediaan Awal Valas</span><span class="font-mono font-bold text-gray-800">{{ number_format($valuation['start']) }}</span></div>
                        <div class="flex justify-between"><span>Pembelian (+)</span><span class="font-mono font-bold text-gray-800">{{ number_format($brankas['out']) }}</span></div>
                        <div class="flex justify-between border-b border-gray-100 pb-3"><span>Persediaan Akhir (-)</span><span class="font-mono font-bold text-gray-800">({{ number_format($valuation['end']) }})</span></div>
                        <div class="flex justify-between pt-1 font-bold text-sm"><span>TOTAL HPP</span><span class="font-mono text-gray-900">{{ number_format($hpp) }}</span></div>
                    </div>
                </div>
                <div class="border border-primary/20 rounded-xl bg-white shadow-sm overflow-hidden">
                    <div class="bg-primary px-6 py-3 font-bold text-white text-sm">LABA RUGI BERSIH</div>
                    <div class="p-6 text-xs space-y-3">
                        <div class="flex justify-between"><span>Penjualan</span><span class="font-mono font-bold text-green-700">{{ number_format($brankas['in']) }}</span></div>
                        <div class="flex justify-between"><span>HPP (-)</span><span class="font-mono font-bold text-red-600">({{ number_format($hpp) }})</span></div>
                        <div class="flex justify-between font-bold bg-gray-50 p-2 rounded"><span>Laba Kotor</span><span class="font-mono text-gray-900">{{ number_format($labaKotor) }}</span></div>
                        <div class="flex justify-between border-b border-gray-100 pb-3"><span>Biaya Ops (-)</span><span class="font-mono font-bold text-orange-600">({{ number_format($biayaOps) }})</span></div>
                        <div class="flex justify-between pt-1 font-black text-sm text-primary"><span>LABA BERSIH</span><span>Rp {{ number_format($labaBersih) }}</span></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- MODE B: PRINT/EXCEL (TABEL KHUSUS) - DIHIDDEN SAAT LAYAR BIASA --}}
        <div class="print-only">
             <table id="summaryTable" class="w-full">
                <thead>
                    <tr>
                        <th colspan="2" class="bg-white text-left font-bold border-b-2 border-primary text-primary">I. RINGKASAN ARUS KAS FISIK</th>
                        <th colspan="2" class="bg-white text-left font-bold border-b-2 border-primary text-primary">II. HPP & LABA RUGI</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Modal Awal (Tgl 1)</td>
                        <td class="text-right">Rp {{ number_format($brankas['start']) }}</td>
                        
                        <td>Persediaan Awal Valas</td>
                        <td class="text-right">{{ number_format($valuation['start']) }}</td>
                    </tr>
                    <tr>
                        <td>Penjualan (Masuk)</td>
                        <td class="text-right">Rp {{ number_format($brankas['in']) }}</td>
                        
                        <td>Pembelian Valas (+)</td>
                        <td class="text-right">{{ number_format($brankas['out']) }}</td>
                    </tr>
                    <tr>
                        <td>Pembelian (Keluar)</td>
                        <td class="text-right">Rp {{ number_format($brankas['out']) }}</td>
                        
                        <td>Persediaan Akhir (-)</td>
                        <td class="text-right">({{ number_format($valuation['end']) }})</td>
                    </tr>
                    <tr>
                        <td>Biaya Operasional</td>
                        <td class="text-right">Rp {{ number_format($brankas['expense']) }}</td>
                        
                        <td class="font-bold bg-gray-50">TOTAL HPP</td>
                        <td class="font-bold bg-gray-50 text-right">{{ number_format($hpp) }}</td>
                    </tr>
                    <tr>
                        <td class="font-bold bg-gray-50">SALDO AKHIR FISIK</td>
                        <td class="font-bold bg-gray-50 text-right">Rp {{ number_format($brankas['end']) }}</td>
                        
                        <td colspan="2" class="bg-gray-100"></td> 
                    </tr>
                    
                    {{-- TOTAL ASET ROW --}}
                    <tr>
                        <td class="font-black bg-primary text-white">TOTAL ASET (ALL)</td>
                        <td class="font-black bg-primary text-white text-right">Rp {{ number_format($brankas['end_asset']) }}</td>
                        <td colspan="2" class="text-xs text-gray-500 italic text-center">(Kas Fisik + Saldo Bank + Valuasi Valas)</td>
                    </tr>
                    
                    {{-- Section Laba Rugi --}}
                    <tr>
                        <td colspan="4" class="font-bold text-center border-t-2 border-gray-300">PERHITUNGAN LABA BERSIH</td>
                    </tr>
                    <tr>
                        <td colspan="2">Penjualan Valas</td>
                        <td colspan="2" class="text-right">{{ number_format($brankas['in']) }}</td>
                    </tr>
                    <tr>
                        <td colspan="2">Dikurangi HPP</td>
                        <td colspan="2" class="text-right">({{ number_format($hpp) }})</td>
                    </tr>
                    <tr>
                        <td colspan="2" class="font-bold">LABA KOTOR</td>
                        <td colspan="2" class="text-right font-bold">{{ number_format($labaKotor) }}</td>
                    </tr>
                    <tr>
                        <td colspan="2">Biaya Operasional</td>
                        <td colspan="2" class="text-right">({{ number_format($biayaOps) }})</td>
                    </tr>
                    <tr>
                        <td colspan="2" class="font-bold text-lg bg-gray-50">LABA BERSIH</td>
                        <td colspan="2" class="text-right font-bold text-lg bg-gray-50">Rp {{ number_format($labaBersih) }}</td>
                    </tr>
                </tbody>
            </table>
            <br>
        </div>

        {{-- BAGIAN 2: MUTASI BANK --}}
        <h3 class="print-only font-bold mb-2">III. MUTASI REKENING BANK</h3>
        <div class="screen-only no-print">
            <div class="px-6 py-4 border-b border-gray-100 bg-white">
                <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide flex items-center gap-2">
                    <span class="w-2 h-6 bg-primary rounded-sm"></span>
                    III. Mutasi Rekening Bank
                </h3>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden card-box">
            <div class="overflow-x-auto">
                <table id="bankTable" class="w-full text-sm text-left border-collapse">
                    <thead class="bg-white text-primary border-b-2 border-primary uppercase text-xs font-bold tracking-wider">
                        <tr>
                            <th class="px-6 py-4 text-left">Nama Bank</th>
                            <th class="px-6 py-4 text-center">Saldo Awal</th>
                            <th class="px-6 py-4 text-center">Masuk</th>
                            <th class="px-6 py-4 text-center">Keluar</th>
                            <th class="px-6 py-4 text-center font-black">Saldo Akhir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($bankReport as $bank)
                        <tr class="text-center font-mono text-xs hover:bg-blue-50 transition duration-150">
                            <td class="px-6 py-4 text-left font-bold text-gray-700">{{ $bank['name'] }}</td>
                            <td class="px-6 py-4 text-gray-900">{{ number_format($bank['start']) }}</td>
                            <td class="px-6 py-4 text-gray-900 font-bold">{{ $bank['in'] > 0 ? number_format($bank['in']) : '-' }}</td>
                            <td class="px-6 py-4 text-gray-900 font-bold">{{ $bank['out'] > 0 ? number_format($bank['out']) : '-' }}</td>
                            <td class="px-6 py-4 font-bold text-gray-900 bg-primary/5">{{ number_format($bank['end']) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="p-6 text-center text-gray-400 italic">Belum ada akun bank yang terdaftar.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-50 text-xs font-bold border-t border-gray-200">
                        <tr class="text-center">
                            <td class="px-6 py-4 text-right uppercase text-gray-600">TOTAL BANK:</td>
                            <td class="px-6 py-4 text-gray-900">{{ number_format($totalBankStart) }}</td>
                            <td class="px-6 py-4 text-gray-900">{{ number_format($totalBankIn) }}</td>
                            <td class="px-6 py-4 text-gray-900">{{ number_format($totalBankOut) }}</td>
                            <td class="px-6 py-4 bg-blue-100 text-gray-900">{{ number_format($totalBankEnd) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- BAGIAN 3: TABEL RINCIAN MUTASI VALAS --}}
        <h3 class="print-only font-bold mb-2">IV. RINCIAN MUTASI PER MATA UANG</h3>
        <div class="screen-only no-print">
            <div class="px-6 py-4 border-b border-gray-100 bg-white">
                <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide flex items-center gap-2">
                    <span class="w-2 h-6 bg-primary rounded-sm"></span>
                    IV. Rincian Mutasi Per Mata Uang
                </h3>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden card-box">
            <div class="overflow-x-auto">
                <table id="mutasiTable" class="w-full text-sm text-left border-collapse">
                    <thead class="bg-white text-primary uppercase text-xs font-bold tracking-wider">
                        <tr>
                            <th class="p-2 text-center align-middle border-b-2 border-primary text-primary bg-white sticky left-0 z-10" rowspan="2">KODE</th>
                            <th class="p-2 text-center border-b-2 border-primary border-l border-gray-100" colspan="2">STOK AWAL</th>
                            <th class="p-2 text-center border-b-2 border-primary border-l border-gray-100" colspan="2">BELI (MASUK)</th>
                            <th class="p-2 text-center border-b-2 border-primary border-l border-gray-100" colspan="2">JUAL (KELUAR)</th>
                            <th class="p-2 text-center border-b-2 border-primary border-l border-gray-100" colspan="3">STOK AKHIR</th>
                        </tr>
                        <tr class="text-[10px] text-gray-500">
                            {{-- Sub-header --}}
                            <th class="p-2 text-center border-b border-gray-100 border-l">Qty</th><th class="p-2 text-center border-b border-gray-100">IDR</th>
                            <th class="p-2 text-center border-b border-gray-100 border-l">Qty</th><th class="p-2 text-center border-b border-gray-100">IDR</th>
                            <th class="p-2 text-center border-b border-gray-100 border-l">Qty</th><th class="p-2 text-center border-b border-gray-100">IDR</th>
                            <th class="p-2 text-center border-b border-gray-100 border-l">Qty</th><th class="p-2 text-center border-b border-gray-100">Rate</th><th class="p-2 text-center border-b border-gray-100">Valuasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($currencyReport as $row)
                        <tr class="text-center font-mono text-xs hover:bg-blue-50 transition duration-150 group">
                            {{-- SEMUA KOLOM MENGGUNAKAN text-gray-900 (HITAM) --}}
                            <td class="p-3 font-bold text-center text-gray-900 border-r border-gray-100 bg-white sticky left-0 group-hover:bg-blue-50">
                                {{ $row['currency'] ?? $row['code'] }}
                            </td>
                            
                            {{-- Awal --}}
                            <td class="p-3 text-right text-gray-900">{{ number_format($row['awal']['qty']) }}</td>
                            <td class="p-3 text-right text-gray-900 border-r border-gray-100">{{ number_format($row['awal']['total']) }}</td>
                            
                            {{-- Beli --}}
                            <td class="p-3 text-right text-gray-900 font-bold bg-gray-50/50">{{ $row['beli']['qty'] > 0 ? number_format($row['beli']['qty']) : '-' }}</td>
                            <td class="p-3 text-right text-gray-900 bg-gray-50/50 border-r border-gray-100">{{ $row['beli']['total'] > 0 ? number_format($row['beli']['total']) : '-' }}</td>
                            
                            {{-- Jual --}}
                            <td class="p-3 text-right text-gray-900 font-bold bg-gray-50/50">{{ $row['jual']['qty'] > 0 ? number_format($row['jual']['qty']) : '-' }}</td>
                            <td class="p-3 text-right text-gray-900 bg-gray-50/50 border-r border-gray-100">{{ $row['jual']['total'] > 0 ? number_format($row['jual']['total']) : '-' }}</td>
                            
                            {{-- Akhir --}}
                            <td class="p-3 text-right font-bold text-gray-900 bg-blue-50/20">{{ number_format($row['akhir']['qty']) }}</td>
                            <td class="p-3 text-right text-gray-900 bg-blue-50/20">{{ number_format($row['akhir']['avgRate'], 2) }}</td>
                            <td class="p-3 text-right font-bold text-gray-900 bg-blue-50/20">{{ number_format($row['akhir']['valuation']) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 text-gray-900 text-xs font-bold border-t border-gray-200">
                       <tr>
                            <td colspan="9" class="p-4 text-right uppercase tracking-wider">Total Valuasi Aset Valas Akhir:</td>
                            <td class="p-4 text-right bg-blue-100 text-gray-900">Rp {{ number_format($valuation['end']) }}</td>
                       </tr>
                   </tfoot>
                </table>
            </div>
        </div>

        {{-- TANDA TANGAN (Hanya Print) --}}
        <div class="print-only mt-8 flex justify-end break-inside-avoid">
            <div class="text-center w-64">
                <p class="text-sm font-medium">Ubud, {{ date('d F Y') }}</p>
                <p class="text-sm font-bold mt-1">Mengetahui,</p>
                <br><br><br>
                <div class="border-b border-black w-full mb-2"></div>
                <p class="text-xs">Direktur / Branch Manager</p>
            </div>
        </div>

    </div>
</div>

<script>
    function exportToExcel() {
        var month = "{{ $filterMonth }}";
        var year = "{{ $filterYear }}";
        var fileName = 'Laporan_Bulanan_' + month + '_' + year + '.xls';
        
        var summaryHtml = document.getElementById('summaryTable').outerHTML;
        
        // Cek dulu apakah tabel bank ada isinya (antisipasi error)
        var bankTableEl = document.getElementById('bankTable');
        var bankHtml = bankTableEl ? bankTableEl.outerHTML : '';

        var mutasiHtml = document.getElementById('mutasiTable').outerHTML;
        
        var excelContent = `
            <html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
            <head>
                <style>
                    body { font-family: sans-serif; }
                    table { border-collapse: collapse; width: 100%; margin-bottom: 20px; }
                    th, td { border: 1px solid #000000; padding: 5px; }
                    th { background-color: #f0f0f0; font-weight: bold; }
                    .text-right { text-align: right; }
                    .text-center { text-align: center; }
                    .bg-navy { background-color: #0A2647; color: white; }
                </style>
            </head>
            <body>
                <h2>LAPORAN MUTASI BULANAN</h2>
                <p>Periode: ${month}/${year}</p>
                <br>
                <h3>I. RINGKASAN KEUANGAN</h3>
                ${summaryHtml}
                <br>
                <h3>II. MUTASI REKENING BANK</h3>
                ${bankHtml}
                <br>
                <h3>III. RINCIAN MUTASI VALAS</h3>
                ${mutasiHtml}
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