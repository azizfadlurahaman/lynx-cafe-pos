# Panduan Build Apple iPad (iPadOS)

> **Catatan Penting**: Kompilasi aplikasi iOS/iPadOS (`.ipa`) **wajib** dilakukan di komputer **macOS** dengan **Xcode** terinstal (tidak dapat dikompilasi langsung di Windows).

## Prasyarat di macOS
- macOS dengan Xcode terbaru + Command Line Tools (`xcode-select --install`)
- CocoaPods (`sudo gem install cocoapods`)
- Flutter SDK `>= 3.3.0`
- Akun Apple Developer untuk signing & distribusi (Ad-Hoc / Enterprise / App Store / TestFlight)

## Langkah Build di macOS

```bash
cd lynx-cafe-pos/mobile
flutter pub get
flutter test
cd ios && pod install && cd ..
# Jalankan di Simulator iPad:
flutter run -d "iPad Pro"
# Build IPA Release:
flutter build ipa --release
```

File `mobile/ios/Runner/Info.plist` sudah dikonfigurasi dengan:
- `NSLocalNetworkUsageDescription` (untuk akses printer LAN & server lokal)
- `NSAppTransportSecurity` (`NSAllowsLocalNetworking`)
- `UISupportedInterfaceOrientations~ipad` (mendukung orientasi Portrait & Landscape serta iPad multitasking).
