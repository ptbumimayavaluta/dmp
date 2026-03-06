<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Struk #{{ $transaction->no_nota }}</title>
    <style>
        /* ================================================================= */
        /* 1. RESET ALA TAILWIND (Menghapus semua ketebalan & garis bawaan browser) */
        /* ================================================================= */
        *, ::before, ::after {
            box-sizing: border-box;
            border-width: 0;
            border-style: solid;
            border-color: transparent;
        }
        
        body, html {
            margin: 0;
            padding: 0;
            background: #fff;
            width: 100%;
        }

        h1 {
            font-size: inherit;
            font-weight: inherit;
            margin: 0;
        }

        table {
            border-collapse: collapse;
            border-spacing: 0;
        }

        th {
            text-align: inherit;
            font-weight: inherit; /* Memaksa header tabel agar tidak bold bawaan browser */
        }

        /* ================================================================= */
        /* 2. SETTING KERTAS PRINTER */
        /* ================================================================= */
        @page { 
            size: auto;   
            margin: 0; 
        }

        /* ================================================================= */
        /* 3. PENGATURAN AREA STRUK */
        /* ================================================================= */
        #receipt-area, #receipt-area * { 
            color: black !important;
            font-weight: normal !important; /* Paksa SEMUA teks menjadi normal / tipis */
        }

        #receipt-area {
            display: block;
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
            margin-bottom: 5px; 
        }
        
        .receipt-table th { 
            text-align: right; 
            border-bottom: 1px dashed #000 !important; 
            border-top: 1px dashed #000 !important;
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
    </style>
</head>
<body onload="window.print();"> 

    <div id="receipt-area">
        <div style="padding: 0 2px;">
            
            {{-- HEADER CABANG --}}
            <div class="receipt-header">
                <h1 class="receipt-title">PT. DINAR MITRA PRATAMA</h1>
                <div class="receipt-title">{{ $transaction->branch->name ?? 'MONEY CHANGER' }}</div>
                <div style="font-size: 8pt;">{{ $transaction->branch->address ?? 'Alamat Cabang' }}</div>
            </div>

            {{-- INFO NOTA --}}
            <div class="receipt-info" style="display: flex; justify-content: space-between; border-bottom: 1px dashed #000; padding-bottom: 3px;">
                <div>No: {{ $transaction->no_nota }}</div>
                <div>{{ $transaction->created_at->format('d/m/Y H:i') }}</div>
            </div>

            {{-- INFO NASABAH --}}
            <div class="receipt-info" style="margin-top: 5px;">
                <table style="width: 100%;">
                    <tr>
                        <td width="15%">Name</td>
                        <td width="2%">:</td>
                        <td>{{ \Illuminate\Support\Str::limit($transaction->customer_name, 25) }}</td>
                    </tr>
                    <tr>
                        <td>ID No</td>
                        <td>:</td>
                        <td>{{ $transaction->customer_identity_no }}</td>
                    </tr>
                    @if($transaction->customer_type == 'CORPORATE' && $transaction->representative_name)
                    <tr>
                        <td>PIC</td>
                        <td>:</td>
                        <td>{{ $transaction->representative_name }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td>Addr</td>
                        <td>:</td>
                        <td>{{ \Illuminate\Support\Str::limit($transaction->customer_address, 30) }}</td>
                    </tr>
                    <tr>
                        <td>Ctry</td>
                        <td>:</td>
                        <td>{{ $transaction->customer_country }}</td>
                    </tr>
                    <tr>
                        <td style="padding-top: 5px;">TYPE</td>
                        <td style="padding-top: 5px;">:</td>
                        <td style="padding-top: 5px;">
                            <span style="text-transform: uppercase;">
                                {{ $transaction->type == 'buy' ? 'PEMBELIAN (BUY)' : 'PENJUALAN (SELL)' }}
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
                    @foreach($transactions as $item)
                    <tr>
                        <td>{{ $item->currency }}</td>
                        {{-- Buka 2 angka desimal untuk Amount Asing dan Rate, serta beri format pemisah ribuan ala Indonesia --}}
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
                    {{-- Beri format pemisah ribuan ala Indonesia agar rapi --}}
                    <span>Rp {{ number_format($transactions->sum('total_idr'), 0, ',', '.') }}</span>
                </div>
                <div style="font-size: 8pt; margin-top: 2px;">
                    Metode: {{ $transaction->payment_method }}
                </div>
            </div>

            {{-- TANDA TANGAN --}}
            <div class="sign-area">
                <div class="sign-box">
                    <div>Customer</div> 
                    <div class="sign-line">{{ \Illuminate\Support\Str::limit($transaction->customer_name, 15) }}</div>
                </div>

                <div class="sign-box">
                    <div>CS / Checker</div> 
                    <div class="sign-line">{{ $transaction->user->name ?? 'CS' }}</div>
                </div>

                <div class="sign-box">
                    <div>Cashier</div> 
                    <div class="sign-line">{{ Auth::user()->name ?? 'Admin' }}</div>
                </div>
            </div>

            {{-- FOOTER --}}
            <div class="receipt-footer">
                "Transaksi ini dilakukan dibawah Threshold / Equivalent USD 25.000"
            </div>

        </div>
    </div>

    <script>
        window.onafterprint = function() {
            setTimeout(function() { window.close(); }, 500);
        };
    </script>
</body>
</html>