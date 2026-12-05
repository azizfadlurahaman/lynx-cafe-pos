class CategoryModel {
  final int id;
  final String name;
  final String slug;
  final String? description;
  final String? imageUrl;
  final int sortOrder;
  final bool isActive;

  const CategoryModel({
    required this.id,
    required this.name,
    required this.slug,
    this.description,
    this.imageUrl,
    required this.sortOrder,
    required this.isActive,
  });

  factory CategoryModel.fromJson(Map<String, dynamic> json) => CategoryModel(
        id: (json['id'] as num).toInt(),
        name: json['name']?.toString() ?? '',
        slug: json['slug']?.toString() ?? '',
        description: json['description']?.toString(),
        imageUrl: json['image_url']?.toString(),
        sortOrder: (json['sort_order'] as num?)?.toInt() ?? 0,
        isActive: json['is_active'] == true || json['is_active'] == 1,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'slug': slug,
        'description': description,
        'image_url': imageUrl,
        'sort_order': sortOrder,
        'is_active': isActive,
      };
}

class ProductVariantModel {
  final int id;
  final String name;
  final double priceAdjustment;
  final bool isDefault;
  final bool isAvailable;

  const ProductVariantModel({
    required this.id,
    required this.name,
    required this.priceAdjustment,
    required this.isDefault,
    required this.isAvailable,
  });

  factory ProductVariantModel.fromJson(Map<String, dynamic> json) =>
      ProductVariantModel(
        id: (json['id'] as num).toInt(),
        name: json['name']?.toString() ?? '',
        priceAdjustment:
            double.tryParse(json['price_adjustment']?.toString() ?? '0') ?? 0,
        isDefault: json['is_default'] == true || json['is_default'] == 1,
        isAvailable:
            json['is_available'] == null || json['is_available'] == true || json['is_available'] == 1,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'price_adjustment': priceAdjustment,
        'is_default': isDefault,
        'is_available': isAvailable,
      };
}

class ProductAddonOptionModel {
  final int id;
  final String name;
  final double price;
  final bool isAvailable;

  const ProductAddonOptionModel({
    required this.id,
    required this.name,
    required this.price,
    required this.isAvailable,
  });

  factory ProductAddonOptionModel.fromJson(Map<String, dynamic> json) =>
      ProductAddonOptionModel(
        id: (json['id'] as num).toInt(),
        name: json['name']?.toString() ?? '',
        price: double.tryParse(json['price']?.toString() ?? '0') ?? 0,
        isAvailable:
            json['is_available'] == null || json['is_available'] == true || json['is_available'] == 1,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'price': price,
        'is_available': isAvailable,
      };
}

class ProductAddonModel {
  final int id;
  final String name;
  final bool isRequired;
  final int maxSelections;
  final List<ProductAddonOptionModel> options;

  const ProductAddonModel({
    required this.id,
    required this.name,
    required this.isRequired,
    required this.maxSelections,
    required this.options,
  });

  factory ProductAddonModel.fromJson(Map<String, dynamic> json) =>
      ProductAddonModel(
        id: (json['id'] as num).toInt(),
        name: json['name']?.toString() ?? '',
        isRequired: json['is_required'] == true || json['is_required'] == 1,
        maxSelections: (json['max_selections'] as num?)?.toInt() ?? 5,
        options: (json['options'] as List<dynamic>? ?? [])
            .map((e) => ProductAddonOptionModel.fromJson(e as Map<String, dynamic>))
            .toList(),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'is_required': isRequired,
        'max_selections': maxSelections,
        'options': options.map((o) => o.toJson()).toList(),
      };
}

class ProductModel {
  final int id;
  final int categoryId;
  final String sku;
  final String name;
  final String? description;
  final String? imageUrl;
  final double sellingPrice;
  final double costPrice;
  final bool isAvailable;
  final bool isActive;
  final List<ProductVariantModel> variants;
  final List<ProductAddonModel> addons;

  const ProductModel({
    required this.id,
    required this.categoryId,
    required this.sku,
    required this.name,
    this.description,
    this.imageUrl,
    required this.sellingPrice,
    required this.costPrice,
    required this.isAvailable,
    required this.isActive,
    required this.variants,
    required this.addons,
  });

  factory ProductModel.fromJson(Map<String, dynamic> json) => ProductModel(
        id: (json['id'] as num).toInt(),
        categoryId: (json['category_id'] as num).toInt(),
        sku: json['sku']?.toString() ?? '',
        name: json['name']?.toString() ?? '',
        description: json['description']?.toString(),
        imageUrl: json['image_url']?.toString(),
        sellingPrice:
            double.tryParse(json['selling_price']?.toString() ?? '0') ?? 0,
        costPrice: double.tryParse(json['cost_price']?.toString() ?? '0') ?? 0,
        isAvailable:
            json['is_available'] == null || json['is_available'] == true || json['is_available'] == 1,
        isActive:
            json['is_active'] == null || json['is_active'] == true || json['is_active'] == 1,
        variants: (json['variants'] as List<dynamic>? ?? [])
            .map((e) => ProductVariantModel.fromJson(e as Map<String, dynamic>))
            .toList(),
        addons: (json['addons'] as List<dynamic>? ?? [])
            .map((e) => ProductAddonModel.fromJson(e as Map<String, dynamic>))
            .toList(),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'category_id': categoryId,
        'sku': sku,
        'name': name,
        'description': description,
        'image_url': imageUrl,
        'selling_price': sellingPrice,
        'cost_price': costPrice,
        'is_available': isAvailable,
        'is_active': isActive,
        'variants': variants.map((v) => v.toJson()).toList(),
        'addons': addons.map((a) => a.toJson()).toList(),
      };
}

class CafeTableModel {
  final int id;
  final String tableNumber;
  final String name;
  final int capacity;
  final String? zone;
  final String status;
  final String? qrToken;
  final String? orderUrl;
  final int activeOrdersCount;

  const CafeTableModel({
    required this.id,
    required this.tableNumber,
    required this.name,
    required this.capacity,
    this.zone,
    required this.status,
    this.qrToken,
    this.orderUrl,
    this.activeOrdersCount = 0,
  });

  factory CafeTableModel.fromJson(Map<String, dynamic> json) => CafeTableModel(
        id: (json['id'] as num).toInt(),
        tableNumber: json['table_number']?.toString() ?? '',
        name: json['name']?.toString() ?? '',
        capacity: (json['capacity'] as num?)?.toInt() ?? 4,
        zone: json['zone']?.toString(),
        status: json['status']?.toString() ?? 'available',
        qrToken: json['qr_token']?.toString() ??
            (json['active_qr_token'] is Map
                ? json['active_qr_token']['token']?.toString()
                : null),
        orderUrl: json['order_url']?.toString(),
        activeOrdersCount: (json['active_orders_count'] as num?)?.toInt() ?? 0,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'table_number': tableNumber,
        'name': name,
        'capacity': capacity,
        'zone': zone,
        'status': status,
        'qr_token': qrToken,
        'order_url': orderUrl,
        'active_orders_count': activeOrdersCount,
      };
}
