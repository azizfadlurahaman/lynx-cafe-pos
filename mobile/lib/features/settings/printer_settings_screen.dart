import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../services/printer/esc_pos_builder.dart';
import '../../services/printer/printer_service.dart';
import '../../state/app_providers.dart';

class PrinterSettingsScreen extends ConsumerStatefulWidget {
  const PrinterSettingsScreen({super.key});

  @override
  ConsumerState<PrinterSettingsScreen> createState() => _PrinterSettingsScreenState();
}

class _PrinterSettingsScreenState extends ConsumerState<PrinterSettingsScreen> {
  late TextEditingController _lanIpCtrl;
  late TextEditingController _lanPortCtrl;
  late TextEditingController _apiUrlCtrl;
  late TextEditingController _wsUrlCtrl;
  late ThermalPaperWidth _paperWidth;
  late PrinterConnectionMode _mode;

  @override
  void initState() {
    super.initState();
    final s = ref.read(appSettingsProvider);
    _lanIpCtrl = TextEditingController(text: s.printerConfig.lanIp);
    _lanPortCtrl = TextEditingController(text: s.printerConfig.lanPort.toString());
    _apiUrlCtrl = TextEditingController(text: s.baseUrl);
    _wsUrlCtrl = TextEditingController(text: s.reverbWsUrl);
    _paperWidth = s.printerConfig.paperWidth;
    _mode = s.printerConfig.mode;
  }

  @override
  void dispose() {
    _lanIpCtrl.dispose();
    _lanPortCtrl.dispose();
    _apiUrlCtrl.dispose();
    _wsUrlCtrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    await ref.read(appSettingsProvider.notifier).updatePrinterConfig(
          PrinterConfig(
            mode: _mode,
            paperWidth: _paperWidth,
            lanIp: _lanIpCtrl.text.trim(),
            lanPort: int.tryParse(_lanPortCtrl.text.trim()) ?? 9100,
          ),
        );
    await ref
        .read(appSettingsProvider.notifier)
        .updateServerUrls(_apiUrlCtrl.text.trim(), _wsUrlCtrl.text.trim());

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pengaturan printer dan server berhasil disimpan.')),
      );
    }
  }

  Future<void> _testPrint() async {
    final printerService = ref.read(printerServiceProvider);
    final business = ref.read(authProvider).business;

    if (_mode == PrinterConnectionMode.networkLan) {
      try {
        final bytes = EscPosBuilder(paperWidth: _paperWidth).buildReceipt(
          cafeName: business?.cafeName ?? 'LYNX.id Cafe POS',
          address: business?.address ?? 'Test Print Koneksi Printer',
          phone: business?.phone ?? '-',
          transactionNumber: 'TEST-PRINT-001',
          transactedAt: DateTime.now(),
          cashierName: 'Sistem Uji Cetak',
          orderType: 'takeaway',
          items: [
            {'product_name': 'Es Kopi Susu Gula Aren', 'quantity': 1, 'unit_price': 20000, 'addons_price': 0, 'subtotal': 20000}
          ],
          subtotal: 20000,
          discountAmount: 0,
          taxAmount: 2000,
          grandTotal: 22000,
          paymentMethod: 'cash',
          paymentStatus: 'paid',
          receivedAmount: 25000,
          changeAmount: 3000,
        );
        await printerService.printRawEscPosOverLan(
          ip: _lanIpCtrl.text.trim(),
          port: int.tryParse(_lanPortCtrl.text.trim()) ?? 9100,
          bytes: bytes,
        );
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Uji cetak ESC/POS LAN berhasil dikirim!')),
          );
        }
        return;
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Printer LAN tidak terjangkau (${_lanIpCtrl.text}): membuka pratinjau PDF/AirPrint...')),
          );
        }
      }
    }

    await printerService.printReceiptPdf(
      width: _paperWidth,
      cafeName: business?.cafeName ?? 'LYNX.id Cafe POS',
      address: business?.address ?? 'Test Print Koneksi Printer',
      phone: business?.phone ?? '-',
      transactionNumber: 'TEST-PRINT-001',
      transactedAt: DateTime.now(),
      cashierName: 'Sistem Uji Cetak',
      orderType: 'takeaway',
      items: [
        {'product_name': 'Es Kopi Susu Gula Aren', 'quantity': 1, 'unit_price': 20000, 'addons_price': 0, 'subtotal': 20000}
      ],
      subtotal: 20000,
      discountAmount: 0,
      taxAmount: 2000,
      grandTotal: 22000,
      paymentMethod: 'cash',
      paymentStatus: 'paid',
      receivedAmount: 25000,
      changeAmount: 3000,
    );
  }

  @override
  Widget build(BuildContext context) {
    final deviceUuid = ref.watch(appSettingsProvider).deviceUuid;

    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Konfigurasi Printer Termal', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 8),
                Text(PrinterService.platformCapabilityNote(), style: const TextStyle(fontSize: 13, color: Colors.grey)),
                const SizedBox(height: 16),
                DropdownButtonFormField<PrinterConnectionMode>(
                  value: _mode,
                  decoration: const InputDecoration(labelText: 'Mode Koneksi Printer'),
                  items: const [
                    DropdownMenuItem(value: PrinterConnectionMode.networkLan, child: Text('Printer Jaringan / LAN (TCP 9100 - Android & iPad)')),
                    DropdownMenuItem(value: PrinterConnectionMode.airPrintOrPdf, child: Text('AirPrint iPadOS / Android Print PDF')),
                    DropdownMenuItem(value: PrinterConnectionMode.androidBluetooth, child: Text('Bluetooth SPP (Khusus Android Tablet)')),
                  ],
                  onChanged: (v) {
                    if (v != null) setState(() => _mode = v);
                  },
                ),
                const SizedBox(height: 12),
                SegmentedButton<ThermalPaperWidth>(
                  segments: const [
                    ButtonSegment(value: ThermalPaperWidth.mm58, label: Text('Kertas 58mm')),
                    ButtonSegment(value: ThermalPaperWidth.mm80, label: Text('Kertas 80mm')),
                  ],
                  selected: {_paperWidth},
                  onSelectionChanged: (s) => setState(() => _paperWidth = s.first),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      flex: 3,
                      child: TextField(controller: _lanIpCtrl, decoration: const InputDecoration(labelText: 'Alamat IP Printer LAN')),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: TextField(controller: _lanPortCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Port')),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                Wrap(
                  spacing: 10,
                  children: [
                    OutlinedButton.icon(
                      onPressed: _testPrint,
                      icon: const Icon(Icons.print),
                      label: const Text('Test Print Struk'),
                    ),
                    FilledButton.icon(
                      onPressed: _save,
                      icon: const Icon(Icons.save),
                      label: const Text('Simpan Konfigurasi'),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 16),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Koneksi Backend & Identitas Perangkat', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 12),
                Text('Device UUID: $deviceUuid', style: const TextStyle(fontFamily: 'monospace')),
                const SizedBox(height: 12),
                TextField(controller: _apiUrlCtrl, decoration: const InputDecoration(labelText: 'URL API REST Laravel')),
                const SizedBox(height: 12),
                TextField(controller: _wsUrlCtrl, decoration: const InputDecoration(labelText: 'URL WebSocket Reverb')),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
