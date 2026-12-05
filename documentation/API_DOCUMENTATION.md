# Dokumentasi REST API — LYNX.id Cafe POS (`/api/v1`)

Base URL lokal: `http://localhost:8000/api/v1`  
Autentikasi: `Authorization: Bearer <SANCTUM_TOKEN>`

## 1. Kesehatan & Autentikasi
- `GET /health` — Cek status server & waktu server.
- `POST /auth/login` — Login staf (`email`, `password`, opsional `device_uuid`, `device_name`, `platform`).
- `GET /auth/me` — Profil pengguna aktif, daftar peran, izin, dan pengaturan bisnis.
- `POST /auth/logout` — Cabut token Sanctum aktif.

## 2. Public Customer QR Self-Ordering (Tanpa Login)
- `GET /public/tables/{token}` — Validasi token QR meja, kembalikan data meja + menu aktif + varian + add-on.
- `POST /public/tables/{token}/checkout` — Buat **transaksi & order baru independen** (tidak pernah menggabungkan transaksi di meja yang sama) dan tagihan Midtrans QRIS.
- `GET /public/orders/{orderNumber}` — Lacak status pembayaran dan progres dapur pesanan.
- `GET /public/payments/{paymentUuid}/qris-image` — Render QRIS SVG untuk ditampilkan ke pelanggan.
- `GET /public/payments/{paymentUuid}/status` — Cek status pembayaran dari server.
- `POST /public/payments/{paymentUuid}/sandbox-simulate` — Simulasi webhook sandbox (hanya aktif saat `APP_ENV != production` dan `MIDTRANS_SERVER_KEY` belum diisi).

## 3. Webhook Payment Gateway
- `POST /webhooks/midtrans` — Webhook server-to-server Midtrans (verifikasi signature SHA-512 & idempotensi `payment_notifications`).

## 4. Katalog, Meja & QR
- `GET/POST/PUT/DELETE /categories` (`permission:categories.manage` untuk mutasi)
- `GET/POST/PUT/DELETE /products` & `POST /products/{id}/toggle-availability` (`permission:products.manage`)
- `GET/POST/PUT/DELETE /tables`, `POST /tables/{id}/regenerate-qr`, `GET /tables/{id}/qr-image` (SVG), `GET /tables/{id}/qr-pdf` (PDF A6)

## 5. POS Kasir & Transaksi
- `GET /transactions` — Riwayat transaksi (filter tanggal, status, metode, meja, sumber, pencarian).
- `POST /transactions` — Checkout kasir (Tunai atau QRIS), mendukung diskon, pajak, varian, add-on, catatan item, dan `client_uuid` idempotensi.
- `GET /transactions/{id}` — Detail transaksi & struk.
- `GET /transactions/{id}/receipt-pdf?width=58|80` — Struk PDF format 58mm atau 80mm.
- `POST /transactions/{id}/refund` — Proses refund & pengembalian stok bahan baku.

## 6. Kitchen Display System (KDS)
- `GET /kitchen/orders` — Daftar order aktif dapur (otomatis memfilter QRIS belum lunas jika `kitchen_require_paid_qris = true`).
- `PATCH /kitchen/orders/{order}/status` — Transisi status: `accepted` -> `processing` -> `ready` -> `completed` / `cancelled`.

## 7. Offline-First Sync & Inventori
- `GET /sync/catalog` — Tarik snapshot kategori, produk, varian, add-on, meja untuk cache SQLite tablet.
- `POST /sync/upload` — Unggah batch transaksi offline (berbasis `client_uuid` anti-duplikat + deteksi konflik stok).
- `GET /sync/logs` & `POST /sync/conflicts/{movement}/resolve` — Log sinkronisasi & resolusi konflik stok.
- `GET/POST/PUT/DELETE /inventory/ingredients`, `POST /inventory/ingredients/{id}/adjust`, `GET /inventory/movements`, `GET/POST /inventory/purchases`, `GET/POST /inventory/suppliers`.

## 8. Dashboard, Laporan & Super Admin
- `GET /dashboard?date=YYYY-MM-DD` — Ringkasan KPI, grafik penjualan harian/bulanan, produk terlaris, stok kritis.
- `GET /reports/sales?period=daily|weekly|monthly|annual&date_from=...&date_to=...`
- `GET /reports/sales/pdf` & `GET /reports/sales/excel`
- `GET/POST/PUT/DELETE /users`, `GET /roles`, `GET /permissions`, `GET/PUT /settings`.
