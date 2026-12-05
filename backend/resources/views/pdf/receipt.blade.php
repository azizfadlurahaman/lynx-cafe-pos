<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk {{ $transaction->transaction_number }}</title>
    <style>
        body { font-family: DejaVu Sans Mono, monospace; font-size: {{ $width === '58' ? '8px' : '10px' }}; margin: 0; padding: 8px; color: #000; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .right { text-align: right; }
        .small { font-size: {{ $width === '58' ? '7px' : '8.5px' }}; }
    </style>
</head>
<body>
    <div class="center">
        <div class="bold" style="font-size: 12px;">{{ $business->cafe_name }}</div>
        <div class="small">{{ $business->address }}</div>
        <div class="small">Telp: {{ $business->phone }}</div>
    </div>
    <div class="line"></div>
    <table>
        <tr><td>No. TRX</td><td class="right bold">{{ $transaction->transaction_number }}</td></tr>
        <tr><td>No. Order</td><td class="right">{{ $transaction->order?->order_number ?? '-' }}</td></tr>
        <tr><td>Tanggal</td><td class="right">{{ $transaction->transacted_at?->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Kasir</td><td class="right">{{ $transaction->user?->name ?? 'QR Self-Order' }}</td></tr>
        <tr><td>Tipe / Meja</td><td class="right">{{ $transaction->order_type === 'dine_in' ? 'Dine-in (Meja '.($transaction->table?->table_number ?? '-').')' : 'Takeaway' }}</td></tr>
    </table>
    <div class="line"></div>
    <table>
        @foreach($transaction->items as $item)
            <tr>
                <td colspan="2" class="bold">
                    {{ $item->product_name }}
                    @if($item->variant_name) ({{ $item->variant_name }}) @endif
                </td>
            </tr>
            @if(!empty($item->addons_json))
                <tr>
                    <td colspan="2" class="small">
                        + {{ collect($item->addons_json)->pluck('name')->implode(', ') }}
                    </td>
                </tr>
            @endif
            @if($item->notes)
                <tr><td colspan="2" class="small">Catatan: {{ $item->notes }}</td></tr>
            @endif
            <tr>
                <td>{{ $item->quantity }} x Rp{{ number_format((float)$item->unit_price + (float)$item->addons_price, 0, ',', '.') }}</td>
                <td class="right">Rp{{ number_format((float)$item->subtotal, 0, ',', '.') }}</td>
            </tr>
        @endforeach
    </table>
    <div class="line"></div>
    <table>
        <tr><td>Subtotal</td><td class="right">Rp{{ number_format((float)$transaction->subtotal, 0, ',', '.') }}</td></tr>
        @if((float)$transaction->discount_amount > 0)
            <tr><td>Diskon</td><td class="right">-Rp{{ number_format((float)$transaction->discount_amount, 0, ',', '.') }}</td></tr>
        @endif
        @if((float)$transaction->tax_amount > 0)
            <tr><td>Pajak ({{ number_format((float)$transaction->tax_rate, 0) }}%)</td><td class="right">Rp{{ number_format((float)$transaction->tax_amount, 0, ',', '.') }}</td></tr>
        @endif
        <tr class="bold"><td>TOTAL</td><td class="right">Rp{{ number_format((float)$transaction->grand_total, 0, ',', '.') }}</td></tr>
        <tr><td>Metode</td><td class="right">{{ strtoupper($transaction->payment_method) }} ({{ strtoupper($transaction->payment_status) }})</td></tr>
        @if($transaction->payment_method === 'cash' && $transaction->latestPayment)
            <tr><td>Tunai Diterima</td><td class="right">Rp{{ number_format((float)$transaction->latestPayment->received_amount, 0, ',', '.') }}</td></tr>
            <tr><td>Kembalian</td><td class="right">Rp{{ number_format((float)$transaction->latestPayment->change_amount, 0, ',', '.') }}</td></tr>
        @endif
    </table>
    <div class="line"></div>
    <div class="center small">
        {!! nl2br(e($business->receipt_footer ?? 'Terima kasih atas kunjungan Anda!')) !!}
        <div style="margin-top:4px;">Powered by LYNX.id Cafe POS</div>
    </div>
</body>
</html>
