# Arsitektur Database MySQL — LYNX.id Cafe POS

Database: `lynx_cafe_pos` (MySQL 8.4, `utf8mb4_unicode_ci`, nilai moneter menggunakan `DECIMAL(15,2)`, kuantitas bahan baku `DECIMAL(15,3)`).

## Kelompok Tabel

1. **Autentikasi & RBAC**: `users` (`uuid`, `softDeletes`), `roles` (`super_admin`, `admin`, `cashier`, `barista`), `permissions`, `role_user`, `permission_role`.
2. **Bisnis, Perangkat & Meja**: `business_settings`, `settings`, `devices` (`device_uuid` unik), `tables` (`status`: `available|occupied|ordering`), `table_qr_tokens` (token SHA-256 acak, bukan ID mentah).
3. **Katalog Menu**: `categories`, `products`, `product_variants`, `product_addons`, `product_addon_options`.
4. **Inventori & Resep**: `ingredients`, `product_recipes` (resep per produk/varian), `suppliers`, `purchases`, `purchase_items`, `stock_adjustments`, `inventory_movements` (audit mutasi stok + flag `has_conflict`).
5. **Transaksi, Order & Pembayaran**:
   - `transactions`: kolom unik `client_uuid` (anti-duplikat sinkronisasi offline) dan `transaction_number`. Setiap checkout selalu menghasilkan baris `transactions` baru (tidak pernah digabung antar-checkout meski meja sama).
   - `transaction_items`: snapshot harga, varian, add-on JSON, catatan item.
   - `orders`, `order_items`, `order_status_histories`.
   - `payments`: `payment_uuid`, `midtrans_order_id` unik, `qris_string`, `qris_url`, `expires_at`.
   - `payment_notifications`: `idempotency_hash` unik untuk mencegah pemrosesan webhook ganda.
   - `refunds`.
6. **Sistem & Audit**: `sync_logs`, `activity_logs`, `jobs`, `failed_jobs`, `personal_access_tokens`.
