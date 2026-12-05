# Panduan Setup Printer Termal (58mm & 80mm) — LYNX.id Cafe POS

## 1. Dukungan Platform (Android Tablet vs Apple iPadOS)

| Metode Koneksi | Android Tablet | Apple iPad (iPadOS) | Catatan Teknis |
|---|---|---|---|
| **Network / LAN ESC/POS (TCP Port 9100)** | Didukung Penuh | Didukung Penuh | Direkomendasikan untuk kasir & dapur (Epson TM-T82, Star, Xprinter LAN). |
| **AirPrint / System PDF Print** | Didukung (Android Print) | Didukung Native (AirPrint) | Menggunakan paket `printing` format gulungan 58mm / 80mm. |
| **Bluetooth Classic SPP** | Didukung (memerlukan izin BT) | Tidak Didukung Langsung | iPadOS membatasi Bluetooth SPP hanya untuk perangkat bersertifikat MFi/SDK vendor; gunakan LAN/AirPrint di iPad. |
| **USB OTG** | Didukung pada sebagian besar tablet Android | Terbatas (tidak ada akses USB serial bebas) | Untuk iPad gunakan printer jaringan/LAN atau AirPrint. |

## 2. Pengaturan di Aplikasi Flutter

1. Buka menu **Pengaturan**.
2. Pilih **Mode Koneksi Printer** (`Printer Jaringan / LAN (TCP 9100)` atau `AirPrint / PDF`).
3. Pilih lebar kertas: **58mm** (32 karakter/baris) atau **80mm** (48 karakter/baris).
4. Isi IP printer (misal `192.168.1.200`) dan port `9100`.
5. Tekan **Simpan Konfigurasi** lalu tekan **Test Print Struk**.
