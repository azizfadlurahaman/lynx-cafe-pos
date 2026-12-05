# Panduan Build Android Tablet APK / App Bundle

## Prasyarat
- Flutter SDK `>= 3.3.0`
- Android Studio + Android SDK (API 34+) & Java 17

## Langkah Build

```powershell
cd C:\Users\62813\.gemini\antigravity\scratch\lynx-cafe-pos\mobile
flutter pub get
flutter test
# Build APK Debug / Testing:
flutter build apk --debug
# Build APK Release (split per ABI agar ukuran ringan):
flutter build apk --release --split-per-abi
# Build Android App Bundle untuk Play Store:
flutter build appbundle --release
```

Output APK berada di:
`mobile/build/app/outputs/flutter-apk/app-arm64-v8a-release.apk`

## Konfigurasi Produksi
Pastikan di layar Pengaturan atau `lib/core/constants/api_config.dart`, URL server diarahkan ke HTTPS domain API produksi Anda (misal `https://api.kafeanda.id/api/v1` dan `wss://ws.kafeanda.id/app/...`).
