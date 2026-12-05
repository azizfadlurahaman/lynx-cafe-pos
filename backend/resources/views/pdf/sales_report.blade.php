<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Penjualan LYNX.id</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        .meta { color: #64748b; margin-bottom: 16px; }
        .summary-grid { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .summary-grid td { border: 1px solid #cbd5e1; padding: 8px; background: #f8fafc; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        table.data th, table.data td { border: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; }
        table.data th { background: #0f172a; color: #fff; font-size: 10px; }
        .right { text-align: right !important; }
    </style>
</head>
<body>
    <h1>Laporan Penjualan - LYNX.id Cafe POS</h1>
    <div class="meta">Periode: {{ \Carbon\Carbon::parse($date_from)->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($date_to)->format('d/m/Y') }}</div>

    <table class="summary-grid">
        <tr>
            <td><strong>Total Pendapatan (Lunas)</strong><br>Rp{{ number_format($summary['total_revenue'], 0, ',', '.') }}</td>
            <td><strong>Total Transaksi Lunas</strong><br>{{ $summary['total_transactions'] }}</td>
            <td><strong>Total Pajak</strong><br>Rp{{ number_format($summary['total_tax'], 0, ',', '.') }}</td>
            <td><strong>Total Refund</strong><br>Rp{{ number_format($summary['total_refunds'], 0, ',', '.') }}</td>
        </tr>
    </table>

    <h3>Performa Produk Terlaris</h3>
    <table class="data">
        <thead>
            <tr><th>Produk</th><th class="right">Terjual</th><th class="right">Pendapatan</th></tr>
        </thead>
        <tbody>
            @foreach($product_performance as $prod)
                <tr>
                    <td>{{ $prod->product_name }}</td>
                    <td class="right">{{ $prod->qty_sold }}</td>
                    <td class="right">Rp{{ number_format((float)$prod->revenue, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h3>Daftar Transaksi</h3>
    <table class="data">
        <thead>
            <tr><th>No. Transaksi</th><th>Waktu</th><th>Meja</th><th>Metode</th><th>Status</th><th class="right">Total</th></tr>
        </thead>
        <tbody>
            @foreach($transactions as $tx)
                <tr>
                    <td>{{ $tx->transaction_number }}</td>
                    <td>{{ $tx->transacted_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $tx->table?->table_number ?? 'Takeaway' }}</td>
                    <td>{{ strtoupper($tx->payment_method) }}</td>
                    <td>{{ strtoupper($tx->payment_status) }}</td>
                    <td class="right">Rp{{ number_format((float)$tx->grand_total, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
