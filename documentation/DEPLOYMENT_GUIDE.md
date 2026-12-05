# Panduan Deployment Produksi — LYNX.id Cafe POS

## 1. Server Backend (Ubuntu 22.04/24.04 + Nginx + PHP 8.3 + MySQL 8 + Redis)

1. Clone proyek ke `/var/www/lynx-cafe-pos`.
2. Di `backend/`, salin `.env.example` menjadi `.env`, atur `APP_ENV=production`, `APP_DEBUG=false`, kredensial MySQL, Reverb, dan Midtrans Production.
3. Jalankan:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan config:cache
   php artisan route:cache
   ```
4. Gunakan **Supervisor** untuk menjalankan dua proses background secara permanen:
   - `php /var/www/lynx-cafe-pos/backend/artisan reverb:start --host=127.0.0.1 --port=8080`
   - `php /var/www/lynx-cafe-pos/backend/artisan queue:work --sleep=3 --tries=3`
5. Konfigurasikan **Nginx** dengan SSL (Let's Encrypt) untuk:
   - Meneruskan HTTP ke PHP-FPM (`backend/public`).
   - Reverse proxy WebSocket `/app` ke `http://127.0.0.1:8080` untuk Laravel Reverb (`wss://`).

## 2. Keamanan Produksi
- Pastikan `APP_DEBUG=false`.
- Pastikan `MIDTRANS_IS_PRODUCTION=true` dan `MIDTRANS_SERVER_KEY` terisi agar endpoint `sandbox-simulate` otomatis nonaktif (HTTP 403) dan seluruh webhook wajib melewati verifikasi signature SHA-512.
- Lakukan backup MySQL harian (`mysqldump`) dan monitor tabel `sync_logs` serta `inventory_movements` untuk konflik stok.
