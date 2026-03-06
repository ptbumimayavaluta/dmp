@extends('layouts.app')

@section('content')
    {{-- ================================================================= --}}
    {{-- STYLE KHUSUS NOTA (PRINT) -- MURNI DARI FILE LAMA BAPAK --}}
    {{-- ================================================================= --}}
    <style>
        /* Sembunyikan tampilan print saat mode web biasa */
        #receipt-area { display: none; }

        @media print {
            /* 1. RESET GLOBAL: Hapus elemen web, Tampilkan struk */
            body {
                margin: 0;      
                padding: 0;
            }

            body * { visibility: hidden; height: 0; overflow: hidden; }
            
            /* 2. SETTING KERTAS: Auto (Ikut Driver) & Lebar Penuh */
            @page { 
                size: auto;   
                margin: 0; 
            }

            /* 3. PENGATURAN AREA STRUK */
            #receipt-area, #receipt-area * { 
                visibility: visible; 
                height: auto;
                color: black !important;
                font-weight: normal !important; 
            }

            #receipt-area {
                display: block !important;
                position: absolute; 
                left: 0; 
                top: 0;
                width: 100%; 
                padding-top: 15px;
                padding-right: 5px; 
                font-family: 'Courier New', Courier, monospace; 
                font-size: 9pt;  
                line-height: 1.1; 
            }

            /* 4. HEADER & INFO */
            .receipt-header { 
                text-align: center; 
                margin-bottom: 5px; 
                border-bottom: 1px dashed #000; 
                padding-bottom: 5px; 
            }
            .receipt-title { 
                font-size: 11pt;
                margin: 0; 
                text-transform: uppercase;
            }
            .receipt-info { margin-bottom: 5px; }

            /* 5. TABEL TRANSAKSI */
            .receipt-table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 5px; 
            }
            .receipt-table th { 
                text-align: right; 
                border-bottom: 1px dashed #000; 
                border-top: 1px dashed #000;
                padding: 3px 0;
                font-size: 8pt;
            }
            .receipt-table th:first-child { text-align: left; }
            .receipt-table td { 
                padding: 1px 0; 
                text-align: right;
                vertical-align: top; 
            }
            .receipt-table td:first-child { text-align: left; }
            
            /* 6. TOTAL & FOOTER */
            .dashed-top { 
                border-top: 1px dashed #000; 
                padding-top: 5px; 
                margin-top: 5px;
            }
            .sign-area {
                margin-top: 15px; 
                display: flex; 
                justify-content: space-between; 
                font-size: 8pt;
            }
            .sign-box { 
                text-align: center; 
                width: 30%;
            }
            .sign-line {
                border-top: 1px solid #383737; 
                width: 90%;
                margin: 25px auto 0 auto; 
            }
            .receipt-footer { 
                text-align: center; 
                margin-top: 10px; 
                font-size: 7pt; 
                font-style: italic;
            }
        }
    </style>

    {{-- ================================================================= --}}
    {{-- LOGIKA DATA NOTA (PHP) --}}
    {{-- ================================================================= --}}
    @php
        $lastTrxGroup = collect([]);
        $printNota = null;
        
        // Ambil data jika Kasir baru saja menekan ACC (transaction_success)
        if(session('transaction_success') && isset($todayTransactions) && $todayTransactions->isNotEmpty()){
            $lastNota = $todayTransactions->first()->no_nota;
            $printNota = $lastNota;
            $lastTrxGroup = $todayTransactions->where('no_nota', $lastNota);
            $trxHeader = $lastTrxGroup->first(); 
        }
    @endphp

    {{-- ================================================================= --}}
    {{-- AREA NOTA (HANYA MUNCUL SAAT PRINT) --}}
    {{-- ================================================================= --}}
    <div id="receipt-area">
        @if($printNota && $trxHeader)
        <div style="padding: 0 2px;">
            
            {{-- HEADER CABANG --}}
            <div class="receipt-header">
                <h1 class="receipt-title">PT. DINAR MITRA PRATAMA</h1>
                <div class="receipt-title">{{ $trxHeader->branch->name ?? 'MONEY CHANGER' }}</div>
                <div style="font-size: 8pt;">{{ $trxHeader->branch->address ?? 'Alamat Cabang' }}</div>
            </div>

            {{-- INFO NOTA --}}
            <div class="receipt-info" style="display: flex; justify-content: space-between; border-bottom: 1px dashed #000; padding-bottom: 3px;">
                <div>No: {{ $trxHeader->no_nota }}</div>
                <div>{{ $trxHeader->created_at->format('d/m/Y H:i') }}</div>
            </div>

            {{-- INFO NASABAH --}}
            <div class="receipt-info" style="margin-top: 5px;">
                <table style="width: 100%;">
                    <tr>
                        <td width="15%">Name</td>
                        <td width="2%">:</td>
                        <td>{{ \Illuminate\Support\Str::limit($trxHeader->customer_name, 25) }}</td>
                    </tr>
                    <tr>
                        <td>ID No</td>
                        <td>:</td>
                        <td>{{ $trxHeader->customer_identity_no }}</td>
                    </tr>
                    @if($trxHeader->customer_type == 'CORPORATE' && $trxHeader->representative_name)
                    <tr>
                        <td>PIC</td>
                        <td>:</td>
                        <td>{{ $trxHeader->representative_name }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td>Addr</td>
                        <td>:</td>
                        <td>{{ \Illuminate\Support\Str::limit($trxHeader->customer_address, 30) }}</td>
                    </tr>
                    <tr>
                        <td>Ctry</td>
                        <td>:</td>
                        <td>{{ $trxHeader->customer_country }}</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 5px;">TYPE</td>
                        <td style="padding-top: 5px;">:</td>
                        <td style="padding-top: 5px;">
                            <span style="text-transform: uppercase;">
                                {{ $trxHeader->type == 'buy' ? 'PEMBELIAN (BUY)' : 'PENJUALAN (SELL)' }}
                            </span>
                        </td>
                    </tr>
                </table>
            </div>

            {{-- TABEL 4 KOLOM (CURR | AMT | RATE | TOTAL) --}}
            <table class="receipt-table">
                <thead>
                    <tr>
                        <th style="width: 15%;">CURR</th>
                        <th style="width: 25%;">AMOUNT</th>
                        <th style="width: 25%;">RATE</th>
                        <th style="width: 35%;">TOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    @php $grandTotal = 0; @endphp
                    @foreach($lastTrxGroup as $item)
                    @php $grandTotal += $item->total_idr; @endphp
                    <tr>
                        <td>{{ $item->currency }}</td>
                        {{-- Buka 2 angka desimal untuk Amount Asing dan Rate --}}
                        <td>{{ number_format($item->amount_foreign, 2, ',', '.') }}</td> 
                        <td>{{ number_format($item->rate, 2, ',', '.') }}</td>
                        <td>{{ number_format($item->total_idr, 0, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- TOTAL --}}
            <div class="dashed-top">
                <div style="display: flex; justify-content: space-between; font-size: 11pt;">
                    <span>TOTAL IDR</span>
                    <span>Rp {{ number_format($grandTotal, 0) }}</span>
                </div>
                <div style="font-size: 8pt; margin-top: 2px;">
                    Metode: {{ $trxHeader->payment_method }}
                </div>
            </div>

            {{-- TANDA TANGAN (Otomatis deteksi CS dan Kasir) --}}
            <div class="sign-area">
                <div class="sign-box">
                    <div>Customer</div> 
                    <div class="sign-line">{{ \Illuminate\Support\Str::limit($trxHeader->customer_name, 15) }}</div>
                </div>

                <div class="sign-box">
                    <div>CS / Checker</div> 
                    <div class="sign-line">{{ $trxHeader->user->name ?? 'CS' }}</div>
                </div>

                <div class="sign-box">
                    <div>Cashier</div> 
                    <div class="sign-line">{{ Auth::user()->name }}</div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="receipt-footer">
                "Transaksi ini dilakukan dibawah Threshold / Equivalent USD 25.000"
            </div>

        </div>
        @endif
    </div>

    {{-- ================================================================= --}}
    {{-- POPUP SUKSES & CETAK (MURNI DARI FILE LAMA) --}}
    {{-- ================================================================= --}}
    @if(session('transaction_success'))
    <div class="fixed inset-0 z-[50] bg-black/50 backdrop-blur-sm flex items-center justify-center p-4 no-print" id="successPopup">
        <div class="bg-white rounded-lg shadow-2xl max-w-sm w-full p-6 text-center transform transition-all border-t-4 border-green-500">
            <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <h2 class="text-lg font-bold text-gray-800 mb-1">Transaksi Berhasil!</h2>
            <p class="text-xs text-gray-500 mb-6">{{ session('transaction_success') }}</p>
            
            <div class="flex flex-col gap-2">
                <button onclick="window.print()" class="w-full bg-primary text-white font-bold py-2.5 rounded hover:opacity-90 transition shadow text-xs uppercase tracking-wide flex items-center justify-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    CETAK NOTA
                </button>
                <button onclick="document.getElementById('successPopup').remove()" class="w-full bg-gray-100 text-gray-600 font-bold py-2.5 rounded hover:bg-gray-200 transition text-xs uppercase">
                    Tutup
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- MODAL TUTUP SHIFT --}}
    <div id="endShiftModal" class="fixed inset-0 z-[999] bg-black/50 backdrop-blur-sm hidden flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-lg shadow-2xl max-w-sm w-full p-6 text-center transform transition-all border-t-4 border-red-600">
            <h2 class="text-lg font-bold text-gray-800 mb-2">Konfirmasi Tutup Shift</h2>
            <p class="text-xs text-gray-500 mb-6 px-4">Yakin ingin mengakhiri sesi ini? <br>Pastikan uang laci sudah dihitung.</p>
            <div class="flex gap-3">
                <button type="button" onclick="document.getElementById('endShiftModal').classList.add('hidden')" class="flex-1 py-2 rounded border text-gray-700 font-bold hover:bg-gray-50">BATAL</button>
                <form action="{{ route('transaction.endShift') }}" method="POST" class="flex-1">@csrf<button type="submit" class="w-full py-2 rounded bg-red-600 text-white font-bold hover:bg-red-700">YA, TUTUP</button></form>
            </div>
        </div>
    </div>

    {{-- ERROR NOTIF --}}
    @if(session('error'))
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 font-bold text-sm no-print">{{ session('error') }}</div>
    @endif

    {{-- ================================================================= --}}
    {{-- LAYAR UTAMA: TABEL ANTREAN KASIR --}}
    {{-- ================================================================= --}}
    <div class="flex justify-between items-center mb-6 pb-4 border-b border-gray-200 no-print">
        <div>
            <h2 class="font-bold text-xl text-gray-800 flex items-center gap-2 border-l-4 border-primary pl-3">
                <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg> 
                Daftar Transaksi
            </h2>
            <p class="text-xs text-gray-500 mt-1 pl-3.5">Kasir: {{ Auth::user()->name }} | {{ session('branch_name') ?? 'PUSAT' }}</p>
        </div>
        <button type="button" onclick="document.getElementById('endShiftModal').classList.remove('hidden')" class="bg-gray-800 text-white px-4 py-2 rounded text-xs font-bold hover:bg-black transition shadow flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
            TUTUP SHIFT
        </button>
    </div>

    {{-- TABEL ANTREAN (PENDING) --}}
    <div class="bg-white rounded-lg shadow-lg border-t-4 border-yellow-400 mb-8 overflow-hidden no-print">
        <div class="bg-yellow-50 px-4 py-3 flex justify-between items-center border-b border-yellow-200">
            <h3 class="font-bold text-yellow-800 uppercase tracking-widest text-sm flex items-center gap-2">
                <svg class="w-5 h-5 animate-spin-slow" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg> 
                DAFTAR ANTREAN DARI CS
            </h3>
        </div>
        <div class="p-0 overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-white text-gray-500 text-xs uppercase border-b border-gray-100">
                    <tr>
                        <th class="p-4 w-32">No. Nota</th>
                        <th class="p-4 w-32">Jam & CS</th>
                        <th class="p-4">Data Nasabah</th>
                        <th class="p-4 text-center">Currency</th>
                        <th class="p-4 text-right">Amount</th>
                        <th class="p-4 text-right">Rate</th>
                        <th class="p-4 text-right">Total (IDR)</th>
                        <th class="p-4 text-center w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($pendingTransactions as $nota => $trxGroup)
                        @php 
                            $header = $trxGroup->first(); 
                            $grandTotal = $trxGroup->sum('total_idr');
                        @endphp
                        <tr class="hover:bg-blue-50 transition group">
                            {{-- 1. NOMOR NOTA --}}
                            <td class="p-4 font-mono font-bold text-primary align-top">{{ $nota }}</td>
                            
                            {{-- 2. JAM & CS --}}
                            <td class="p-4 align-top">
                                <div class="font-bold text-gray-800">{{ $header->created_at->format('H:i') }}</div>
                                <div class="text-[10px] text-gray-500">CS: {{ $header->user->name ?? 'Unknown' }}</div>
                            </td>
                            
                            {{-- 3. DATA NASABAH --}}
                            <td class="p-4 align-top">
                                <div class="font-bold text-gray-800 uppercase">{{ $header->customer_name }}</div>
                                <div class="text-[10px] text-gray-500 font-mono">{{ $header->customer_identity_no }}</div>
                            </td>
                            
                            {{-- 4. KOLOM CURRENCY (Pisah Kolom) --}}
                            <td class="p-4 text-center align-top border-l border-gray-100 bg-white group-hover:bg-blue-50">
                                @foreach($trxGroup as $item)
                                    <div class="text-xs font-bold text-primary py-1 border-b border-gray-100 last:border-0">{{ $item->currency }}</div>
                                @endforeach
                            </td>

                            {{-- 5. KOLOM AMOUNT (Pisah Kolom) --}}
                            <td class="p-4 text-right align-top border-l border-gray-100 bg-white group-hover:bg-blue-50">
                                @foreach($trxGroup as $item)
                                    {{-- Ubah 0 jadi 2 untuk desimal Amount --}}
                                    <div class="text-xs font-bold text-gray-700 py-1 border-b border-gray-100 last:border-0">{{ number_format($item->amount_foreign, 2, ',', '.') }}</div>
                                @endforeach
                            </td>

                            {{-- 6. KOLOM RATE (Pisah Kolom) --}}
                            <td class="p-4 text-right align-top border-l border-gray-100 bg-white group-hover:bg-blue-50">
                                @foreach($trxGroup as $item)
                                    {{-- Ubah 0 jadi 2 untuk desimal Rate --}}
                                    <div class="text-[11px] text-gray-500 font-mono py-1 border-b border-gray-100 last:border-0">{{ number_format($item->rate, 2, ',', '.') }}</div>
                                @endforeach
                            </td>

                            {{-- 7. KOLOM TOTAL KESELURUHAN NOTA --}}
                            <td class="p-4 text-right align-top border-l border-gray-100">
                                <div class="font-mono font-bold text-base text-gray-900 mt-1">Rp {{ number_format($grandTotal, 0, ',', '.') }}</div>
                            </td>

                            {{-- 8. KOLOM AKSI --}}
                            <td class="p-4 text-center align-top border-l border-gray-100">
                                <form action="{{ route('transaction.process', $nota) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="w-full bg-green-500 text-white font-bold py-2 px-2 rounded text-[10px] hover:bg-green-600 transition shadow flex justify-center items-center gap-1 uppercase tracking-wider">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg> Terima & ACC
                                    </button>
                                </form>
                                <form action="{{ route('transaction.destroy', $header->id) }}" method="POST" class="mt-2" onsubmit="return confirm('Yakin menolak dan menghapus Antrean ini?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-[10px] text-red-500 hover:text-red-700 font-bold underline">Batalkan Nota</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-10 text-center text-gray-400 bg-gray-50 font-bold italic">Belum ada antrean dari Customer Service.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection