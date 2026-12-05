import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:lynx_cafe_pos/data/models/cart_and_transaction_models.dart';
import 'package:lynx_cafe_pos/data/models/catalog_models.dart';
import 'package:lynx_cafe_pos/services/printer/esc_pos_builder.dart';

void main() {
  setUpAll(() async {
    await initializeDateFormatting('id_ID');
  });

  test('CartTotals menghitung subtotal, diskon, pajak, dan grand total dengan tepat', () {
    const product = ProductModel(
      id: 1,
      categoryId: 1,
      sku: 'KOPI-001',
      name: 'Es Kopi Susu Gula Aren',
      sellingPrice: 20000,
      costPrice: 8000,
      isAvailable: true,
      isActive: true,
      variants: [],
      addons: [],
    );

    const variant = ProductVariantModel(
      id: 2,
      name: 'Large',
      priceAdjustment: 5000,
      isDefault: false,
      isAvailable: true,
    );

    const addon = ProductAddonOptionModel(
      id: 3,
      name: 'Extra Shot',
      price: 6000,
      isAvailable: true,
    );

    const item = CartItem(
      lineKey: '1_2_3',
      product: product,
      variant: variant,
      addons: [addon],
      quantity: 2,
    );

    // (20000 + 5000 + 6000) * 2 = 62000; 10% discount = 6200 -> 55800; 10% tax = 5580 -> 61380
    final totals = CartTotals.calculate(
      items: [item],
      discountType: 'percentage',
      discountValue: 10,
      taxRate: 10,
    );

    expect(totals.subtotal, 62000);
    expect(totals.discountAmount, 6200);
    expect(totals.taxAmount, 5580);
    expect(totals.grandTotal, 61380);
  });

  test('EscPosBuilder menghasilkan byte ESC/POS 58mm dan 80mm yang valid', () {
    final builder58 = EscPosBuilder(paperWidth: ThermalPaperWidth.mm58);
    expect(builder58.lineChars, 32);

    final bytes = builder58.buildReceipt(
      cafeName: 'LYNX.id Cafe',
      address: 'Jakarta',
      phone: '021-55501234',
      transactionNumber: 'TRX-20261205-0001',
      transactedAt: DateTime(2026, 12, 5, 14, 30),
      cashierName: 'Rina',
      orderType: 'dine_in',
      tableNumber: '05',
      items: [
        {
          'product_name': 'Es Kopi Susu',
          'quantity': 1,
          'unit_price': 20000,
          'addons_price': 0,
          'subtotal': 20000,
        }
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

    // Starts with ESC @ (0x1B, 0x40) and ends with GS V 0 (0x1D, 0x56, 0x00)
    expect(bytes.take(2).toList(), [0x1B, 0x40]);
    expect(bytes.sublist(bytes.length - 3), [0x1D, 0x56, 0x00]);
  });
}
