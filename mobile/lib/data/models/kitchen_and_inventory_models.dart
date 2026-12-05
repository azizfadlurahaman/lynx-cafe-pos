class KitchenOrderItemModel {
  final int id;
  final String productName;
  final String? variantName;
  final List<Map<String, dynamic>> addons;
  final int quantity;
  final String? notes;

  const KitchenOrderItemModel({
    required this.id,
    required this.productName,
    this.variantName,
    this.addons = const [],
    required this.quantity,
    this.notes,
  });

  factory KitchenOrderItemModel.fromJson(Map<String, dynamic> json) =>
      KitchenOrderItemModel(
        id: (json['id'] as num?)?.toInt() ?? 0,
        productName: json['product_name']?.toString() ?? '',
        variantName: json['variant_name']?.toString(),
        addons: (json['addons_json'] as List<dynamic>? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList(),
        quantity: (json['quantity'] as num?)?.toInt() ?? 1,
        notes: json['notes']?.toString(),
      );
}

class KitchenOrderModel {
  final int id;
  final String orderNumber;
  final String orderType;
  final String status;
  final String? tableNumber;
  final String? tableName;
  final String? transactionNumber;
  final String paymentMethod;
  final String paymentStatus;
  final String? customerName;
  final String? notes;
  final DateTime createdAt;
  final List<KitchenOrderItemModel> items;

  const KitchenOrderModel({
    required this.id,
    required this.orderNumber,
    required this.orderType,
    required this.status,
    this.tableNumber,
    this.tableName,
    this.transactionNumber,
    required this.paymentMethod,
    required this.paymentStatus,
    this.customerName,
    this.notes,
    required this.createdAt,
    required this.items,
  });

  factory KitchenOrderModel.fromJson(Map<String, dynamic> json) {
    final table = json['table'] as Map<String, dynamic>?;
    final tx = json['transaction'] as Map<String, dynamic>?;
    return KitchenOrderModel(
      id: (json['id'] as num).toInt(),
      orderNumber: json['order_number']?.toString() ?? '',
      orderType: json['order_type']?.toString() ?? 'dine_in',
      status: json['status']?.toString() ?? 'new',
      tableNumber: table?['table_number']?.toString(),
      tableName: table?['name']?.toString(),
      transactionNumber: tx?['transaction_number']?.toString(),
      paymentMethod: tx?['payment_method']?.toString() ?? 'cash',
      paymentStatus: tx?['payment_status']?.toString() ?? 'paid',
      customerName: tx?['customer_name']?.toString(),
      notes: json['notes']?.toString(),
      createdAt: DateTime.tryParse(json['created_at']?.toString() ?? '') ??
          DateTime.now(),
      items: (json['items'] as List<dynamic>? ?? [])
          .map((e) => KitchenOrderItemModel.fromJson(e as Map<String, dynamic>))
          .toList(),
    );
  }
}

class IngredientModel {
  final int id;
  final String sku;
  final String name;
  final String unit;
  final double currentStock;
  final double minStock;
  final double costPerUnit;
  final bool isLowStock;

  const IngredientModel({
    required this.id,
    required this.sku,
    required this.name,
    required this.unit,
    required this.currentStock,
    required this.minStock,
    required this.costPerUnit,
    required this.isLowStock,
  });

  factory IngredientModel.fromJson(Map<String, dynamic> json) {
    final current =
        double.tryParse(json['current_stock']?.toString() ?? '0') ?? 0;
    final min = double.tryParse(json['min_stock']?.toString() ?? '0') ?? 0;
    return IngredientModel(
      id: (json['id'] as num).toInt(),
      sku: json['sku']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      unit: json['unit']?.toString() ?? '',
      currentStock: current,
      minStock: min,
      costPerUnit:
          double.tryParse(json['cost_per_unit']?.toString() ?? '0') ?? 0,
      isLowStock: json['is_low_stock'] == true || current <= min,
    );
  }
}
