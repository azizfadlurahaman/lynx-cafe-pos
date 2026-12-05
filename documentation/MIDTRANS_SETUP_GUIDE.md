# Panduan Integrasi Midtrans QRIS — LYNX.id Cafe POS

## 1. Konfigurasi Sandbox & Production

Atur variabel berikut di `backend/.env` (JANGAN pernah menyimpan `MIDTRANS_SERVER_KEY` di aplikasi Flutter atau frontend):

```env
MIDTRANS_MERCHANT_ID=Gxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxx
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_QRIS_EXPIRY_MINUTES=15
```

Untuk beralih ke mode Production setelah pengujian Sandbox selesai:
1. Ganti `MIDTRANS_MERCHANT_ID`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_SERVER_KEY` dengan kredensial Production dari Midtrans Dashboard.
2. Ubah `MIDTRANS_IS_PRODUCTION=true` dan `APP_ENV=production`.
3. Daftarkan URL Notification Webhook di Midtrans Dashboard:
   `https://api.domainanda.com/api/v1/webhooks/midtrans`

## 2. Alur Keamanan & Idempotensi Webhook

1. Frontend tidak pernah menentukan status lunas (`paid`).
2. `MidtransService::handleNotification()` menghitung SHA-512 signature:
   `hash('sha512', order_id . status_code . gross_amount . server_key)`
   dan memverifikasi kesamaan dengan `signature_key` menggunakan `hash_equals()`.
3. Setiap webhook menghasilkan `idempotency_hash` unik di tabel `payment_notifications` sehingga pengiriman ulang webhook dari Midtrans tidak pernah memotong stok atau mengirim order dapur dua kali.
4. Saat status menjadi `settlement`/`capture`, pembayaran ditandai `paid`, stok bahan baku dipotong otomatis (jika aktif), dan event `PaymentStatusUpdated` + `OrderCreated` dikirim via Laravel Reverb.
5. Saat offline, kasir tidak diizinkan menyelesaikan transaksi QRIS dan hanya transaksi tunai yang dapat dicatat secara lokal.
