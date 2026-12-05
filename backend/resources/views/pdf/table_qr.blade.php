<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>QR Meja {{ $table->table_number }} - {{ $business->cafe_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; text-align: center; margin: 0; padding: 18px; color: #1e293b; }
        .card { border: 2px solid #0f172a; border-radius: 14px; padding: 18px 14px; }
        .brand { font-size: 16px; font-weight: bold; letter-spacing: 0.5px; color: #0f172a; }
        .tagline { font-size: 10px; color: #64748b; margin-top: 2px; margin-bottom: 12px; }
        .table-badge { display: inline-block; background: #0f172a; color: #ffffff; padding: 6px 18px; border-radius: 20px; font-size: 15px; font-weight: bold; margin-bottom: 12px; }
        .qr-wrap { margin: 8px auto; }
        .qr-wrap img { width: 190px; height: 190px; }
        .instruction { font-size: 11px; font-weight: bold; margin-top: 10px; color: #0f172a; }
        .sub { font-size: 9px; color: #64748b; margin-top: 4px; }
        .footer { font-size: 8px; color: #94a3b8; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">{{ $business->cafe_name }}</div>
        <div class="tagline">{{ $business->tagline ?? 'Self-Order QR Menu' }}</div>
        <div class="table-badge">{{ $table->name }} ({{ $table->table_number }})</div>
        <div class="qr-wrap">
            <img src="data:image/svg+xml;base64,{{ $qrSvgBase64 }}" alt="QR Code Meja {{ $table->table_number }}">
        </div>
        <div class="instruction">Scan QR untuk Memesan &amp; Bayar QRIS</div>
        <div class="sub">Tidak perlu instal aplikasi. Pesanan langsung diproses!</div>
        <div class="footer">Powered by LYNX.id Cafe POS</div>
    </div>
</body>
</html>
