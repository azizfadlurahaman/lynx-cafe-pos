# Panduan Instalasi & Konfigurasi LYNX.id Cafe POS

## 1. Status Lingkungan Terdeteksi Saat Setup

Pada mesin Windows lokal (Laragon):
- **PHP**: `8.3.37` (`C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe`) — Tersedia.
- **Composer**: `2.10.3` (`C:\laragon\bin\composer\composer.phar`) — Tersedia.
- **MySQL**: `8.4.3` (`C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\`) — Tersedia (database `lynx_cafe_pos` & `lynx_cafe_pos_test` sudah dibuat).
- **Node.js**: `v22.23.5`, **Git**: `2.47.1`, **Redis**: `5.0.14.1` — Tersedia.
- **Flutter SDK / Dart SDK**: **Belum terinstal** di sistem lokal.
- **Android SDK / Java JDK**: **Belum terinstal** di sistem lokal.
- **Xcode**: **Tidak tersedia** di Windows (memerlukan macOS untuk kompilasi iPadOS `.ipa`).

## 2. Menjalankan Backend Laravel 10

```powershell
cd C:\Users\62813\.gemini\antigravity\scratch\lynx-cafe-pos\backend
# Pastikan MySQL 8.4 aktif dan ekstensi PHP zip aktif
php -d extension=zip artisan migrate --seed
php -d extension=zip artisan serve --host=0.0.0.0 --port=8000
```

Di terminal kedua, jalankan **Laravel Reverb** (WebSocket realtime) dan **Queue Worker**:

```powershell
php artisan reverb:start --host=0.0.0.0 --port=8080
php artisan queue:work
```

## 3. Akses Customer QR Self-Ordering

Setelah backend berjalan di `http://localhost:8000`, ambil token QR meja dari API `GET /api/v1/tables` atau kunjungi:
`http://localhost:8000/order/<TABLE_QR_TOKEN>`

## 4. Instalasi Flutter SDK & Android SDK (Untuk Build Tablet)

1. Unduh Flutter SDK stable untuk Windows dari https://docs.flutter.dev/get-started/install/windows dan ekstrak ke `C:\src\flutter`.
2. Tambahkan `C:\src\flutter\bin` ke System `PATH`.
3. Instal **Android Studio** (termasuk Android SDK, Platform Tools, dan JDK).
4. Jalankan verifikasi:
   ```powershell
   flutter doctor
   cd C:\Users\62813\.gemini\antigravity\scratch\lynx-cafe-pos\mobile
   flutter pub get
   flutter test
   ```
