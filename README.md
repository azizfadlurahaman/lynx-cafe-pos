# LYNX.id – Cafe Management & Point of Sale Ecosystem

Ekosistem manajemen kafe dan Point of Sale (POS) lintas platform milik **LYNX.id**, terdiri dari:

- `backend/` — **Laravel 10 (PHP 8.3 + MySQL 8.4 + Sanctum + Laravel Reverb)** REST API, Webhook Midtrans QRIS, Offline Sync Engine, Inventori Berbasis Resep, dan Laporan PDF/Excel.
- `mobile/` — **Flutter Tablet App (Android Tablet & Apple iPad / iPadOS)** dengan database lokal SQLite offline-first, antarmuka kasir layar sentuh, Kitchen Display System (KDS) realtime, manajemen meja/menu/inventori, dan cetak printer termal 58mm/80mm.
- `customer-ordering/` — **Web App QR Self-Ordering Mobile-First** (tanpa perlu instalasi/login) yang terhubung otomatis dengan token QR unik setiap meja.
- `documentation/` — Panduan instalasi, arsitektur database, API, integrasi Midtrans, sinkronisasi offline, printer termal, serta build Android APK & iPadOS.

## Struktur Monorepo

```text
lynx-cafe-pos/
├── backend/              # Laravel 10 API, Reverb, Midtrans, Queue, Migrations, Seeders, Tests
├── mobile/               # Flutter Cross-Platform Tablet POS & KDS (Android + iPadOS)
├── customer-ordering/    # Mobile-First QR Self-Ordering Web SPA (/order/{token})
└── documentation/        # Dokumentasi lengkap ekosistem
```

## Akun Bawaan (Seeder)

| Peran | Email | Kata Sandi |
|---|---|---|
| Super Admin | `superadmin@lynx.id` | `LynxAdmin#2026` |
| Admin | `admin@lynx.id` | `LynxAdmin#2026` |
| Kasir | `kasir@lynx.id` | `LynxKasir#2026` |
| Barista / Dapur | `barista@lynx.id` | `LynxBarista#2026` |

Lihat [documentation/INSTALLATION_GUIDE.md](documentation/INSTALLATION_GUIDE.md) untuk langkah menjalankan server dan pengujian.
