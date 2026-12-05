import 'catalog_models.dart';

class CartItem {
  final String lineKey;
  final ProductModel product;
  final ProductVariantModel? variant;
  final List<ProductAddonOptionModel> addons;
  final int quantity;
  final String notes;

  const CartItem({
    required this.lineKey,
    required this.product,
    this.variant,
    this.addons = const [],
    required this.quantity,
    this.notes = '',
  });

  double get unitPrice =>
      product.sellingPrice + (variant?.priceAdjustment ?? 0.0);

  double get addonsPrice =>
      addons.fold(0.0, (sum, item) => sum + item.price);

  double get lineSubtotal => (unitPrice + addonsPrice) * quantity;

  CartItem copyWith({
    int? quantity,
    String? notes,
  }) =>
      CartItem(
        lineKey: lineKey,
        product: product,
        variant: variant,
        addons: addons,
        quantity: quantity ?? this.quantity,
        notes: notes ?? this.notes,
      );

  Map<String, dynamic> toApiItem() => {
        'product_id': product.id,
        'product_variant_id': variant?.id,
        'addon_option_ids': addons.map((a) => a.id).toList(),
        'quantity': quantity,
        'notes': notes.isEmpty ? null : notes,
      };

  Map<String, dynamic> toSnapshotJson() => {
        'product_id': product.id,
        'product_name': product.name,
        'variant_id': variant?.id,
        'variant_name': variant?.name,
        'addons': addons
            .map((a) => {'id': a.id, 'name': a.name, 'price': a.price})
            .toList(),
        'unit_price': unitPrice,
        'addons_price': addonsPrice,
        'quantity': quantity,
        'subtotal': lineSubtotal,
        'notes': notes,
      };
}

class CartTotals {
  final double subtotal;
  final double discountAmount;
  final double taxAmount;
  final double grandTotal;

  const CartTotals({
    required this.subtotal,
    required this.discountAmount,
    required this.taxAmount,
    required this.grandTotal,
  });

  static CartTotals calculate({
    required List<CartItem> items,
    required String discountType, // none, fixed, percentage
    required double discountValue,
    required double taxRate,
  }) {
    final subtotal = items.fold(0.0, (sum, item) => sum + item.lineSubtotal);
    double discount = 0.0;
    if (discountType == 'fixed') {
      discount = discountValue.clamp(0.0, subtotal);
    } else if (discountType == 'percentage') {
      discount = (subtotal * discountValue.clamp(0.0, 100.0) / 100.0);
    }
    discount = double.parse(discount.toStringAsFixed(2));
    final taxable = (subtotal - discount).clamp(0.0, double.infinity);
    final tax = double.parse((taxable * taxRate / 100.0).toStringAsFixed(2));
    final grandTotal = double.parse((taxable + tax).toStringAsFixed(2));

    return CartTotals(
      subtotal: subtotal,
      discountAmount: discount,
      taxAmount: tax,
      grandTotal: grandTotal,
    );
  }
}

class LocalTransactionRecord {
  final String clientUuid;
  final String? serverTransactionNumber;
  final String deviceUuid;
  final String orderType;
  final int? tableId;
  final String? tableNumber;
  final String? customerName;
  final String? notes;
  final double subtotal;
  final String discountType;
  final double discountValue;
  final double discountAmount;
  final double taxRate;
  final double taxAmount;
  final double grandTotal;
  final String paymentMethod;
  final String paymentStatus;
  final double receivedAmount;
  final double changeAmount;
  final String syncStatus; // pending, synced, conflict, failed
  final String? syncMessage;
  final DateTime transactedAt;
  final DateTime? syncedAt;
  final List<Map<String, dynamic>> itemsSnapshot;
  final Map<String, dynamic> apiPayload;

  const LocalTransactionRecord({
    required this.clientUuid,
    this.serverTransactionNumber,
    required this.deviceUuid,
    required this.orderType,
    this.tableId,
    this.tableNumber,
    this.customerName,
    this.notes,
    required this.subtotal,
    required this.discountType,
    required this.discountValue,
    required this.discountAmount,
    required this.taxRate,
    required this.taxAmount,
    required this.grandTotal,
    required this.paymentMethod,
    required this.paymentStatus,
    required this.receivedAmount,
    required this.changeAmount,
    required this.syncStatus,
    this.syncMessage,
    required this.transactedAt,
    this.syncedAt,
    required this.itemsSnapshot,
    required this.apiPayload,
  });
}
