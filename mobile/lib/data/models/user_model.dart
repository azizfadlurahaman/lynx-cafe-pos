class UserModel {
  final int id;
  final String uuid;
  final String name;
  final String email;
  final String? phone;
  final List<String> roles;
  final List<String> permissions;

  const UserModel({
    required this.id,
    required this.uuid,
    required this.name,
    required this.email,
    this.phone,
    required this.roles,
    required this.permissions,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) {
    final roleList = (json['roles'] as List<dynamic>? ?? [])
        .map((r) => r is Map ? r['name'].toString() : r.toString())
        .toList();
    final permList = (json['permissions'] as List<dynamic>? ?? [])
        .map((p) => p.toString())
        .toList();

    return UserModel(
      id: (json['id'] as num).toInt(),
      uuid: json['uuid']?.toString() ?? '',
      name: json['name']?.toString() ?? '',
      email: json['email']?.toString() ?? '',
      phone: json['phone']?.toString(),
      roles: roleList,
      permissions: permList,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'uuid': uuid,
        'name': name,
        'email': email,
        'phone': phone,
        'roles': roles,
        'permissions': permissions,
      };

  bool hasRole(String role) => roles.contains(role);
  bool get isSuperAdmin => hasRole('super_admin');
  bool hasPermission(String permission) =>
      isSuperAdmin || permissions.contains(permission);
}

class BusinessSettingsModel {
  final String cafeName;
  final String tagline;
  final String address;
  final String phone;
  final double taxRate;
  final double serviceChargeRate;
  final String receiptHeader;
  final String receiptFooter;

  const BusinessSettingsModel({
    required this.cafeName,
    required this.tagline,
    required this.address,
    required this.phone,
    required this.taxRate,
    required this.serviceChargeRate,
    required this.receiptHeader,
    required this.receiptFooter,
  });

  factory BusinessSettingsModel.fromJson(Map<String, dynamic> json) {
    return BusinessSettingsModel(
      cafeName: json['cafe_name']?.toString() ?? 'LYNX.id Cafe',
      tagline: json['tagline']?.toString() ?? '',
      address: json['address']?.toString() ?? '',
      phone: json['phone']?.toString() ?? '',
      taxRate: double.tryParse(json['tax_rate']?.toString() ?? '10') ?? 10.0,
      serviceChargeRate:
          double.tryParse(json['service_charge_rate']?.toString() ?? '0') ?? 0.0,
      receiptHeader: json['receipt_header']?.toString() ?? '',
      receiptFooter: json['receipt_footer']?.toString() ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
        'cafe_name': cafeName,
        'tagline': tagline,
        'address': address,
        'phone': phone,
        'tax_rate': taxRate,
        'service_charge_rate': serviceChargeRate,
        'receipt_header': receiptHeader,
        'receipt_footer': receiptFooter,
      };
}
