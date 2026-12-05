# Arsitektur Offline-First & Sinkronisasi — LYNX.id Cafe POS

## 1. Persistensi Lokal SQLite (`mobile/lib/data/local/local_database.dart`)

- Katalog (`cached_categories`, `cached_products`, `cached_tables`) disimpan lokal setiap kali sinkronisasi berhasil.
- Setiap transaksi kasir tunai disimpan ke tabel `offline_transactions` di SQLite **sebelum** layar sukses/struk ditampilkan.
- Setiap transaksi diberi `client_uuid` (UUID v4 unik global) + `device_uuid` + timestamp lokal.

## 2. Aturan Pembayaran Offline

- **Tunai (Cash)**: Dapat dicatat lunas secara lokal (`sync_status = pending`).
- **QRIS Midtrans**: Memerlukan internet aktif; diblokir saat offline agar tidak pernah ada konfirmasi palsu.

## 3. Alur Sinkronisasi (`SyncRepository` + `POST /api/v1/sync/upload`)

1. Deteksi konektivitas (`connectivity_plus` + health ping `/api/v1/health`).
2. Saat online, `SyncRepository` mengunggah transaksi `pending`/`failed` dalam batch.
3. Jika gagal karena jaringan, retry menggunakan **exponential backoff** (maksimal jeda 300 detik).
4. Server memeriksa `client_uuid` unik: jika sudah ada, transaksi dikembalikan sebagai `duplicate_ignored` tanpa membuat duplikat.
5. Jika pemotongan resep menyebabkan stok bahan baku menjadi negatif (`after < 0`), transaksi kasir tetap disimpan (tidak hilang), namun `InventoryMovement` ditandai `has_conflict = true` dan muncul di tab **Inventori -> Konflik Stok** untuk ditinjau Admin.
6. **Kebijakan Retensi**: Catatan lokal yang sudah `synced` dipertahankan minimal **30 hari** (`ApiConfig.offlineRetentionDays`) dan catatan `pending`/`conflict`/`failed` tidak pernah dihapus otomatis.
