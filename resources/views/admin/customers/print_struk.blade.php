<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk #{{ $transaction->no_nota }}</title>
    <style>
        /* ================================================================= */
        /* GAYA TEXT NORMAL (ANTI BOLD) */
        /* ================================================================= */
        
        /* PAKSA SEMUA JADI TIPIS */
        * {
            font-weight: normal !important;
        }

        body {
            width: 100%;
            height: auto;
            margin: 0;
            padding: 0;
            background: #fff;
            color: #000;
        }

        @page { 
            size: auto;   
            margin: 5mm;
        }

        .container {
            display: block;
            width: 100%;      
            max-width: none;
            margin: 0;        
            padding: 0;
            
            font-family: 'Courier New', Courier, monospace; 
            font-size: 12px;
            line-height: 1.2;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .uppercase { text-transform: uppercase; }
        
        .receipt-header { 
            text-align: center; 
            margin-bottom: 15px; 
            border-bottom: 1px dashed #000; 
            padding-bottom: 10px; 
        }
        
        .receipt-title { 
            font-size: 18px; 
            margin: 0; 
            text-transform: uppercase;
        }
        
        .receipt-info { margin-bottom: 10px; }
        
        .receipt-customer { 
            border-bottom: 1px dashed #000; 
            margin-bottom: 10px; 
            padding-bottom: 10px; 
        }
        
        .receipt-table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-bottom: 10px; 
        }
        
        .receipt-table th { 
            text-align: left; 
            border-bottom: 1px dashed #000; 
            padding: 5px 0;
        }
        
        .receipt-table td { 
            padding: 5px 0; 
            vertical-align: top; 
        }

        .dashed-top { 
            border-top: 1px dashed #000; 
            padding-top: 10px; 
            margin-top: 5px;
        }
        
        .receipt-footer { 
            text-align: center; 
            margin-top: 20px; 
            font-size: 10px; 
            font-style: italic;
        }

        /* Hapus margin default browser saat print */
        @media print {
            body { margin: 0; }
        }
    </style>
</head>
<body onload="window.print();"> 
    <div class="container">
        
        {{-- HEADER CABANG --}}
        <div class="receipt-header">
            <h1 class="receipt-title">PT. DINAR MITRA PRATAMA</h1>
            <h3 class="receipt-title">{{ $transaction->branch->name ?? 'MONEY CHANGER' }}</h3>
            <p style="margin: 2px 0;">{{ $transaction->branch->address ?? 'Alamat Cabang' }}</p>
        </div>

        {{-- INFO DASAR --}}
        <div class="receipt-info">
            <div>No. Nota : {{ $transaction->no_nota }}</div>
            <div>Date     : {{ $transaction->created_at->format('d/m/Y H:i') }}</div>
            <div>Cashier  : {{ $transaction->user->name ?? 'Admin' }}</div> 
        </div>

        {{-- INFO NASABAH --}}
        <div class="receipt-customer receipt-info">
            <div>Name    : {{ $transaction->customer_name }}</div>
            <div>Address : {{ $transaction->customer_address }}</div>
            <div>ID No.  : {{ $transaction->customer_id_type }} - {{ $transaction->customer_identity_no }}</div>
            @if($transaction->customer_type == 'CORPORATE' && $transaction->representative_name)
                <div>PIC     : {{ $transaction->representative_name }}</div>
            @endif
            <div>Country : {{ $transaction->customer_country }}</div>
        </div>

        {{-- TABEL TRANSAKSI --}}
        <table class="receipt-table">
            <thead>
                <tr>
                    <th style="width: 40%;">Currency</th>
                    <th style="width: 25%; text-align:right;">Rate</th>
                    <th style="width: 35%; text-align:right;">Total</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <span>{{ $transaction->type == 'buy' ? 'BUY' : 'SELL' }}</span> 
                        {{ $transaction->currency }}
                        <br>
                        {{ number_format($transaction->amount_foreign, 2) }}
                    </td>
                    <td class="text-right">{{ number_format($transaction->rate) }}</td>
                    <td class="text-right">{{ number_format($transaction->total_idr) }}</td>
                </tr>
            </tbody>
        </table>

        {{-- TOTAL (SUDAH TIDAK BOLD) --}}
        <div class="dashed-top">
            <div style="display: flex; justify-content: space-between; font-size: 14px;">
                <span>TOTAL IDR</span>
                <span>Rp {{ number_format($transaction->total_idr) }}</span>
            </div>
            <div style="font-size: 11px; margin-top: 5px;">
                Metode: {{ $transaction->payment_method }}
            </div>
        </div>

        {{-- AREA TANDA TANGAN --}}
        <div style="margin-top: 30px; display: flex; justify-content: space-between; font-size: 10px;">
            <div style="text-align: center; width: 45%;">
                <div style="margin-bottom: 40px;">Customer</div> 
                <div style="border-top: 1px solid #000; width: 90%; margin: 0 auto; padding-top: 2px;">
                    {{ \Illuminate\Support\Str::limit($transaction->customer_name, 15) }}
                </div>
            </div>

            <div style="text-align: center; width: 45%;">
                <div style="margin-bottom: 40px;">CS / Cashier</div> 
                <div style="border-top: 1px solid #000; width: 90%; margin: 0 auto; padding-top: 2px;">
                    {{ $transaction->user->name ?? 'Admin' }}
                </div>
            </div>
        </div>

        {{-- FOOTER --}}
        <div class="receipt-footer">
            <p>"Transaksi ini dilakukan dibawah Threshold / Equivalent USD 25.000"</p>
        </div>

    </div>

    <script>
        window.onafterprint = function() {
            setTimeout(function() { window.close(); }, 500);
        };
    </script>
</body>
</html>