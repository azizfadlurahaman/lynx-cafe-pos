import 'dart:io';
import 'package:flutter/foundation.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';
import '../../core/constants/api_config.dart';
import 'esc_pos_builder.dart';

enum PrinterConnectionMode {
  networkLan, // Supported on both Android & iPadOS via raw TCP port 9100
  airPrintOrPdf, // Supported natively on iPadOS (AirPrint) & Android Print Framework
  androidBluetooth, // Android Bluetooth SPP only (iPadOS requires MFi SDK)
}

class PrinterConfig {
  final PrinterConnectionMode mode;
  final ThermalPaperWidth paperWidth;
  final String lanIp;
  final int lanPort;

  const PrinterConfig({
    this.mode = PrinterConnectionMode.networkLan,
    this.paperWidth = ThermalPaperWidth.mm80,
    this.lanIp = '192.168.1.200',
    this.lanPort = 9100,
  });
}

class PrinterService {
  static String platformCapabilityNote() {
    if (kIsWeb) {
      return 'Browser printing menggunakan dialog cetak sistem.';
    }
    if (Platform.isIOS) {
      return 'iPadOS mendukung printer jaringan/LAN ESC/POS (TCP Port 9100) dan AirPrint/PDF secara native. Printer Bluetooth Classic SPP non-MFi tidak didukung oleh batasan iOS/iPadOS.';
    }
    if (Platform.isAndroid) {
      return 'Android Tablet mendukung printer LAN ESC/POS (TCP Port 9100), Print Framework/PDF, serta Bluetooth SPP & USB OTG (memerlukan izin Bluetooth/USB perangkat).';
    }
    return 'Mendukung printer jaringan LAN ESC/POS (TCP 9100) dan PDF cetak sistem.';
  }

  Future<void> printRawEscPosOverLan({
    required String ip,
    required int port,
    required List<int> bytes,
  }) async {
    final socket = await Socket.connect(
      ip,
      port,
      timeout: const Duration(seconds: 5),
    );
    try {
      socket.add(bytes);
      await socket.flush();
    } finally {
      await socket.close();
    }
  }

  Future<void> printReceiptPdf({
    required ThermalPaperWidth width,
    required String cafeName,
    required String address,
    required String phone,
    required String transactionNumber,
    required DateTime transactedAt,
    required String cashierName,
    required String orderType,
    String? tableNumber,
    required List<Map<String, dynamic>> items,
    required double subtotal,
    required double discountAmount,
    required double taxAmount,
    required double grandTotal,
    required String paymentMethod,
    required String paymentStatus,
    double? receivedAmount,
    double? changeAmount,
    String footer = 'Terima kasih atas kunjungan Anda!',
  }) async {
    final doc = pw.Document();
    final pageWidth = width == ThermalPaperWidth.mm58
        ? 58 * PdfPageFormat.mm
        : 80 * PdfPageFormat.mm;
    final format = PdfPageFormat(pageWidth, double.infinity, marginAll: 6);

    doc.addPage(
      pw.Page(
        pageFormat: format,
        build: (context) => pw.Column(
          crossAxisAlignment: pw.CrossAxisAlignment.stretch,
          children: [
            pw.Center(
              child: pw.Text(
                cafeName,
                style: pw.TextStyle(fontSize: 11, fontWeight: pw.FontWeight.bold),
              ),
            ),
            if (address.isNotEmpty)
              pw.Center(child: pw.Text(address, style: const pw.TextStyle(fontSize: 7))),
            if (phone.isNotEmpty)
              pw.Center(child: pw.Text('Telp: $phone', style: const pw.TextStyle(fontSize: 7))),
            pw.Divider(borderStyle: pw.BorderStyle.dashed),
            _pdfRow('No. TRX', transactionNumber),
            _pdfRow('Tanggal', Formatters.dateTime(transactedAt)),
            _pdfRow('Kasir', cashierName),
            _pdfRow(
              'Tipe',
              orderType == 'dine_in' ? 'Dine-in (Meja ${tableNumber ?? '-'})' : 'Takeaway',
            ),
            pw.Divider(borderStyle: pw.BorderStyle.dashed),
            ...items.map((item) {
              final qty = (item['quantity'] as num).toInt();
              final name = item['product_name']?.toString() ?? '';
              final variant = item['variant_name']?.toString();
              final unitTotal = ((item['unit_price'] as num?)?.toDouble() ?? 0) +
                  ((item['addons_price'] as num?)?.toDouble() ?? 0);
              final lineTotal = (item['subtotal'] as num?)?.toDouble() ?? (unitTotal * qty);
              return pw.Column(
                crossAxisAlignment: pw.CrossAxisAlignment.start,
                children: [
                  pw.Text(
                    variant != null && variant.isNotEmpty ? '$name ($variant)' : name,
                    style: pw.TextStyle(fontSize: 8, fontWeight: pw.FontWeight.bold),
                  ),
                  _pdfRow('$qty x ${Formatters.rupiah(unitTotal)}', Formatters.rupiah(lineTotal)),
                ],
              );
            }),
            pw.Divider(borderStyle: pw.BorderStyle.dashed),
            _pdfRow('Subtotal', Formatters.rupiah(subtotal)),
            if (discountAmount > 0) _pdfRow('Diskon', '-${Formatters.rupiah(discountAmount)}'),
            if (taxAmount > 0) _pdfRow('Pajak', Formatters.rupiah(taxAmount)),
            _pdfRow('TOTAL', Formatters.rupiah(grandTotal), bold: true),
            _pdfRow('Bayar', '${paymentMethod.toUpperCase()} (${paymentStatus.toUpperCase()})'),
            if (paymentMethod == 'cash' && receivedAmount != null) ...[
              _pdfRow('Tunai', Formatters.rupiah(receivedAmount)),
              _pdfRow('Kembali', Formatters.rupiah(changeAmount ?? 0)),
            ],
            pw.Divider(borderStyle: pw.BorderStyle.dashed),
            pw.Center(child: pw.Text(footer, style: const pw.TextStyle(fontSize: 7))),
            pw.Center(
              child: pw.Text('Powered by LYNX.id Cafe POS', style: const pw.TextStyle(fontSize: 6.5)),
            ),
          ],
        ),
      ),
    );

    await Printing.layoutPdf(onLayout: (_) async => doc.save());
  }

  pw.Widget _pdfRow(String left, String right, {bool bold = false}) {
    final style = pw.TextStyle(
      fontSize: 8,
      fontWeight: bold ? pw.FontWeight.bold : pw.FontWeight.normal,
    );
    return pw.Row(
      mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
      children: [
        pw.Expanded(child: pw.Text(left, style: style)),
        pw.Text(right, style: style),
      ],
    );
  }
}
