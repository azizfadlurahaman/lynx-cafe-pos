import 'dart:convert';
import '../../core/constants/api_config.dart';
import '../../data/models/kitchen_and_inventory_models.dart';

enum ThermalPaperWidth { mm58, mm80 }

class EscPosBuilder {
  final ThermalPaperWidth paperWidth;
  final List<int> _bytes = [];

  EscPosBuilder({this.paperWidth = ThermalPaperWidth.mm80});

  int get lineChars => paperWidth == ThermalPaperWidth.mm58 ? 32 : 48;

  void reset() => _bytes.addAll([0x1B, 0x40]); // ESC @

  void alignLeft() => _bytes.addAll([0x1B, 0x61, 0x00]);

  void alignCenter() => _bytes.addAll([0x1B, 0x61, 0x01]);

  void alignRight() => _bytes.addAll([0x1B, 0x61, 0x02]);

  void bold(bool on) => _bytes.addAll([0x1B, 0x45, on ? 0x01 : 0x00]);

  void textSize({bool doubleWidth = false, bool doubleHeight = false}) {
    final mode = (doubleWidth ? 0x10 : 0x00) | (doubleHeight ? 0x01 : 0x00);
    _bytes.addAll([0x1D, 0x21, mode]);
  }

  void textLine(String text) {
    _bytes.addAll(utf8.encode('$text\n'));
  }

  void divider([String char = '-']) {
    textLine(List.filled(lineChars, char).join());
  }

  void row(String left, String right) {
    final maxLeft = (lineChars - right.length - 1).clamp(4, lineChars);
    final safeLeft =
        left.length > maxLeft ? left.substring(0, maxLeft) : left;
    final spaces = (lineChars - safeLeft.length - right.length).clamp(1, lineChars);
    textLine('$safeLeft${List.filled(spaces, ' ').join()}$right');
  }

  void feed([int lines = 3]) {
    _bytes.addAll([0x1B, 0x64, lines]);
  }

  void cut() {
    feed(3);
    _bytes.addAll([0x1D, 0x56, 0x00]); // GS V 0
  }

  List<int> buildReceipt({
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
    String footer = 'Terima kasih telah berkunjung!',
    bool isOfflinePending = false,
  }) {
    _bytes.clear();
    reset();
    alignCenter();
    bold(true);
    textSize(doubleWidth: true, doubleHeight: true);
    textLine(cafeName);
    textSize();
    bold(false);
    if (address.isNotEmpty) textLine(address);
    if (phone.isNotEmpty) textLine('Telp: $phone');
    divider('=');

    alignLeft();
    row('No. TRX', transactionNumber);
    row('Tanggal', Formatters.dateTime(transactedAt));
    row('Kasir', cashierName);
    row(
      'Tipe',
      orderType == 'dine_in'
          ? 'Dine-in (Meja ${tableNumber ?? '-'})'
          : 'Takeaway',
    );
    if (isOfflinePending) {
      row('Status Sync', 'OFFLINE (Menunggu Sync)');
    }
    divider();

    for (final item in items) {
      final qty = (item['quantity'] as num).toInt();
      final name = item['product_name']?.toString() ?? '';
      final variant = item['variant_name']?.toString();
      final title = variant != null && variant.isNotEmpty ? '$name ($variant)' : name;
      bold(true);
      textLine(title);
      bold(false);

      final addons = item['addons'] as List<dynamic>? ?? [];
      if (addons.isNotEmpty) {
        textLine('  + ${addons.map((a) => a['name']).join(', ')}');
      }
      final notes = item['notes']?.toString() ?? '';
      if (notes.isNotEmpty) {
        textLine('  Catatan: $notes');
      }

      final unitTotal = ((item['unit_price'] as num?)?.toDouble() ?? 0) +
          ((item['addons_price'] as num?)?.toDouble() ?? 0);
      final lineTotal = (item['subtotal'] as num?)?.toDouble() ?? (unitTotal * qty);
      row('  $qty x ${Formatters.rupiah(unitTotal)}', Formatters.rupiah(lineTotal));
    }

    divider();
    row('Subtotal', Formatters.rupiah(subtotal));
    if (discountAmount > 0) {
      row('Diskon', '-${Formatters.rupiah(discountAmount)}');
    }
    if (taxAmount > 0) {
      row('Pajak', Formatters.rupiah(taxAmount));
    }
    bold(true);
    row('TOTAL', Formatters.rupiah(grandTotal));
    bold(false);
    row('Bayar', '${paymentMethod.toUpperCase()} (${paymentStatus.toUpperCase()})');
    if (paymentMethod == 'cash' && receivedAmount != null) {
      row('Tunai', Formatters.rupiah(receivedAmount));
      row('Kembali', Formatters.rupiah(changeAmount ?? 0));
    }

    divider('=');
    alignCenter();
    textLine(footer);
    textLine('Powered by LYNX.id Cafe POS');
    cut();
    return List<int>.unmodifiable(_bytes);
  }

  List<int> buildKitchenTicket(KitchenOrderModel order) {
    _bytes.clear();
    reset();
    alignCenter();
    bold(true);
    textSize(doubleWidth: true, doubleHeight: true);
    textLine('TIKET DAPUR');
    textSize();
    textLine(order.orderNumber);
    divider('=');
    alignLeft();
    row(
      'Meja',
      order.orderType == 'dine_in'
          ? 'Meja ${order.tableNumber ?? '-'}'
          : 'TAKEAWAY',
    );
    row('Waktu', Formatters.time(order.createdAt));
    row('Bayar', '${order.paymentMethod.toUpperCase()} / ${order.paymentStatus.toUpperCase()}');
    divider();

    for (final item in order.items) {
      bold(true);
      textSize(doubleHeight: true);
      textLine('${item.quantity}x ${item.productName}');
      textSize();
      bold(false);
      if (item.variantName != null && item.variantName!.isNotEmpty) {
        textLine('   Varian: ${item.variantName}');
      }
      if (item.addons.isNotEmpty) {
        textLine('   + ${item.addons.map((a) => a['name']).join(', ')}');
      }
      if (item.notes != null && item.notes!.isNotEmpty) {
        bold(true);
        textLine('   CATATAN: ${item.notes}');
        bold(false);
      }
    }

    if (order.notes != null && order.notes!.isNotEmpty) {
      divider();
      bold(true);
      textLine('Catatan Pesanan: ${order.notes}');
      bold(false);
    }

    cut();
    return List<int>.unmodifiable(_bytes);
  }
}
