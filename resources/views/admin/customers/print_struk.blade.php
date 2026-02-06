<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk #{{ $transaction->no_nota }}</title>
    <style>
        /* SETTINGAN KERTAS THERMAL (58mm / 80mm Compatible) */
        @page {
            margin: 0;
            size: auto; 
        }
        body {
            font-family: 'Courier New', Courier, monospace; /* Font Struk */
            font-size: 12px;
            margin: 0;
            padding: 5px; /* Margin aman printer */
            color: #000;
            background: #fff;
        }
        .container {
            width: 100%;
            max-width: 80mm; /* Batas lebar agar mirip struk */
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .bold { font-weight: bold; }
        .uppercase { text-transform: uppercase; }
        
        .border-dashed {
            border-bottom: 1px dashed #000;
            margin: 5px 0;
            display: block;
        }
        .header { margin-bottom: 10px; }
        .logo { 
            font-size: 16px; 
            font-weight: bold; 
            display: block; 
            margin-bottom: 2px;
        }
        
        /* Table Layout untuk Rincian */
        .info-table { width: 100%; font-size: 11px; }
        .info-table td { padding: 1px 0; vertical-align: top; }
        
        .items-table { width: 100%; margin-top: 5px; border-collapse: collapse; }
        .items-table th { text-align: left; border-bottom: 1px dashed #000; padding-bottom: 3px; }
        .items-table td { padding: 3px 0; }

        .total-area { margin-top: 5px; }
        
        /* Hapus elemen browser default saat print */
        @media print {
            body { margin: 0; padding: 0; }
        }
    </style>
</head>
<body onload="window.print(); setTimeout(window.close, 1000);">

    <div class="container">
        
        {{-- HEADER --}}
        <div class="text-center header">
            <span class="logo">PT. DINAR MITRA PRATAMA</span>
            <span>Authorized Money Changer</span><br>
            <span style="font-size: 10px;">{{ $transaction->branch->address ?? 'Alamat Cabang' }}</span>
        </div>

        <div class="border-dashed"></div>

        {{-- INFO TRANSAKSI --}}
        <table class="info-table">
            <tr>
                <td width="35%">No. Nota</td>
                <td>: <span class="bold">{{ $transaction->no_nota }}</span></td>
            </tr>
            <tr>
                <td>Tanggal</td>
                <td>: {{ $transaction->created_at->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td>Kasir</td>
                <td>: {{ $transaction->user->name ?? 'Admin' }}</td>
            </tr>
            <tr>
                <td>Nasabah</td>
                <td>: {{ strtoupper(Str::limit($transaction->customer_name, 18)) }}</td>
            </tr>
        </table>

        <div class="border-dashed"></div>

        {{-- ITEM TRANSAKSI --}}
        <table class="items-table">
            <thead>
                <tr>
                    <th width="15%">Mata Uang</th>
                    <th width="25%" class="text-right">Jml</th>
                    <th width="25%" class="text-right">Kurs</th>
                    <th width="35%" class="text-right">Total (IDR)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="bold">
                        {{ $transaction->currency }}
                        <br>
                        <span style="font-size:9px; font-weight:normal;">
                            ({{ $transaction->type == 'buy' ? 'Beli' : 'Jual' }})
                        </span>
                    </td>
                    <td class="text-right">{{ number_format($transaction->amount_foreign, 2) }}</td>
                    <td class="text-right">{{ number_format($transaction->rate) }}</td>
                    <td class="text-right bold">{{ number_format($transaction->total_idr) }}</td>
                </tr>
            </tbody>
        </table>

        <div class="border-dashed"></div>

        {{-- GRAND TOTAL --}}
        <table class="info-table total-area">
            <tr style="font-size: 14px;">
                <td class="bold">GRAND TOTAL</td>
                <td class="text-right bold">Rp {{ number_format($transaction->total_idr) }}</td>
            </tr>
            <tr>
                <td>Metode</td>
                <td class="text-right uppercase">{{ $transaction->payment_method }}</td>
            </tr>
        </table>

        <div class="border-dashed"></div>

        {{-- FOOTER --}}
        <div class="text-center" style="margin-top: 10px; font-size: 10px;">
            <p>Terima Kasih atas kepercayaan Anda.<br>
            Periksa uang anda sebelum meninggalkan kasir.</p>
            <p>** {{ $transaction->transaction_code }} **</p>
        </div>

    </div>

</body>
</html>