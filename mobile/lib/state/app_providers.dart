import 'dart:async';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';
import '../core/constants/api_config.dart';
import '../core/network/api_client.dart';
import '../core/network/reverb_service.dart';
import '../data/local/local_database.dart';
import '../data/models/cart_and_transaction_models.dart';
import '../data/models/catalog_models.dart';
import '../data/models/user_model.dart';
import '../data/repositories/sync_repository.dart';
import '../services/printer/esc_pos_builder.dart';
import '../services/printer/printer_service.dart';

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient());
final localDbProvider = Provider<LocalDatabase>((ref) => LocalDatabase());
final printerServiceProvider = Provider<PrinterService>((ref) => PrinterService());

final syncRepositoryProvider = Provider<SyncRepository>((ref) {
  return SyncRepository(
    apiClient: ref.watch(apiClientProvider),
    localDb: ref.watch(localDbProvider),
  );
});

class AppSettingsState {
  final String baseUrl;
  final String reverbWsUrl;
  final String deviceUuid;
  final ThemeMode themeMode;
  final PrinterConfig printerConfig;

  const AppSettingsState({
    required this.baseUrl,
    required this.reverbWsUrl,
    required this.deviceUuid,
    required this.themeMode,
    required this.printerConfig,
  });

  AppSettingsState copyWith({
    String? baseUrl,
    String? reverbWsUrl,
    String? deviceUuid,
    ThemeMode? themeMode,
    PrinterConfig? printerConfig,
  }) =>
      AppSettingsState(
        baseUrl: baseUrl ?? this.baseUrl,
        reverbWsUrl: reverbWsUrl ?? this.reverbWsUrl,
        deviceUuid: deviceUuid ?? this.deviceUuid,
        themeMode: themeMode ?? this.themeMode,
        printerConfig: printerConfig ?? this.printerConfig,
      );
}

class AppSettingsNotifier extends StateNotifier<AppSettingsState> {
  final ApiClient apiClient;

  AppSettingsNotifier(this.apiClient)
      : super(const AppSettingsState(
          baseUrl: ApiConfig.defaultBaseUrl,
          reverbWsUrl: ApiConfig.defaultReverbWsUrl,
          deviceUuid: '',
          themeMode: ThemeMode.light,
          printerConfig: PrinterConfig(),
        )) {
    _load();
  }

  Future<void> _load() async {
    final prefs = await SharedPreferences.getInstance();
    var deviceUuid = prefs.getString('device_uuid');
    if (deviceUuid == null || deviceUuid.isEmpty) {
      deviceUuid = const Uuid().v4();
      await prefs.setString('device_uuid', deviceUuid);
    }

    final baseUrl = prefs.getString('base_url') ?? ApiConfig.defaultBaseUrl;
    final wsUrl = prefs.getString('reverb_ws_url') ?? ApiConfig.defaultReverbWsUrl;
    final isDark = prefs.getBool('dark_mode') ?? false;
    final paperStr = prefs.getString('printer_paper') ?? '80';
    final lanIp = prefs.getString('printer_lan_ip') ?? '192.168.1.200';
    final lanPort = prefs.getInt('printer_lan_port') ?? 9100;
    final modeIdx = prefs.getInt('printer_mode') ?? 0;

    apiClient.setBaseUrl(baseUrl);

    state = AppSettingsState(
      baseUrl: baseUrl,
      reverbWsUrl: wsUrl,
      deviceUuid: deviceUuid,
      themeMode: isDark ? ThemeMode.dark : ThemeMode.light,
      printerConfig: PrinterConfig(
        mode: PrinterConnectionMode.values[modeIdx.clamp(0, PrinterConnectionMode.values.length - 1)],
        paperWidth: paperStr == '58' ? ThermalPaperWidth.mm58 : ThermalPaperWidth.mm80,
        lanIp: lanIp,
        lanPort: lanPort,
      ),
    );
  }

  Future<void> updateServerUrls(String baseUrl, String wsUrl) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('base_url', baseUrl);
    await prefs.setString('reverb_ws_url', wsUrl);
    apiClient.setBaseUrl(baseUrl);
    state = state.copyWith(baseUrl: baseUrl, reverbWsUrl: wsUrl);
  }

  Future<void> toggleTheme() async {
    final next = state.themeMode == ThemeMode.light ? ThemeMode.dark : ThemeMode.light;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('dark_mode', next == ThemeMode.dark);
    state = state.copyWith(themeMode: next);
  }

  Future<void> updatePrinterConfig(PrinterConfig config) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('printer_paper', config.paperWidth == ThermalPaperWidth.mm58 ? '58' : '80');
    await prefs.setString('printer_lan_ip', config.lanIp);
    await prefs.setInt('printer_lan_port', config.lanPort);
    await prefs.setInt('printer_mode', config.mode.index);
    state = state.copyWith(printerConfig: config);
  }
}

final appSettingsProvider =
    StateNotifierProvider<AppSettingsNotifier, AppSettingsState>((ref) {
  return AppSettingsNotifier(ref.watch(apiClientProvider));
});

class AuthState {
  final bool isLoading;
  final String? token;
  final UserModel? user;
  final BusinessSettingsModel? business;
  final String? error;

  const AuthState({
    this.isLoading = false,
    this.token,
    this.user,
    this.business,
    this.error,
  });

  bool get isAuthenticated => token != null && user != null;
}

class AuthNotifier extends StateNotifier<AuthState> {
  final ApiClient apiClient;
  final Ref ref;

  AuthNotifier(this.apiClient, this.ref) : super(const AuthState(isLoading: true)) {
    restoreSession();
  }

  Future<void> restoreSession() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('auth_token');
    if (token == null || token.isEmpty) {
      state = const AuthState(isLoading: false);
      return;
    }

    apiClient.setToken(token);
    try {
      final res = await apiClient.dio.get('/auth/me');
      final data = res.data['data'] as Map<String, dynamic>;
      final user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
      final business = BusinessSettingsModel.fromJson(data['business_settings'] as Map<String, dynamic>);
      state = AuthState(token: token, user: user, business: business);
    } catch (_) {
      apiClient.setToken(null);
      await prefs.remove('auth_token');
      state = const AuthState(isLoading: false);
    }
  }

  Future<bool> login(String email, String password) async {
    state = const AuthState(isLoading: true);
    try {
      final settings = ref.read(appSettingsProvider);
      final res = await apiClient.dio.post('/auth/login', data: {
        'email': email.trim(),
        'password': password,
        'device_uuid': settings.deviceUuid.isNotEmpty ? settings.deviceUuid : const Uuid().v4(),
        'device_name': 'LYNX Tablet POS',
        'platform': 'android_tablet',
      });

      final data = res.data['data'] as Map<String, dynamic>;
      final token = data['token'].toString();
      final user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
      final business = BusinessSettingsModel.fromJson(data['business_settings'] as Map<String, dynamic>);

      apiClient.setToken(token);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('auth_token', token);

      state = AuthState(token: token, user: user, business: business);
      return true;
    } catch (e) {
      state = AuthState(error: 'Login gagal. Periksa email, kata sandi, atau koneksi server.');
      return false;
    }
  }

  Future<void> logout() async {
    try {
      await apiClient.dio.post('/auth/logout');
    } catch (_) {}
    apiClient.setToken(null);
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    state = const AuthState(isLoading: false);
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  return AuthNotifier(ref.watch(apiClientProvider), ref);
});

class ConnectivitySyncState {
  final bool isOnline;
  final bool isSyncing;
  final int pendingCount;
  final bool reverbConnected;
  final String? lastSyncMessage;

  const ConnectivitySyncState({
    this.isOnline = true,
    this.isSyncing = false,
    this.pendingCount = 0,
    this.reverbConnected = false,
    this.lastSyncMessage,
  });

  ConnectivitySyncState copyWith({
    bool? isOnline,
    bool? isSyncing,
    int? pendingCount,
    bool? reverbConnected,
    String? lastSyncMessage,
  }) =>
      ConnectivitySyncState(
        isOnline: isOnline ?? this.isOnline,
        isSyncing: isSyncing ?? this.isSyncing,
        pendingCount: pendingCount ?? this.pendingCount,
        reverbConnected: reverbConnected ?? this.reverbConnected,
        lastSyncMessage: lastSyncMessage ?? this.lastSyncMessage,
      );
}

class ConnectivitySyncNotifier extends StateNotifier<ConnectivitySyncState> {
  final Ref ref;
  StreamSubscription? _sub;
  Timer? _healthTimer;

  ConnectivitySyncNotifier(this.ref) : super(const ConnectivitySyncState()) {
    _init();
  }

  void _init() {
    _sub = Connectivity().onConnectivityChanged.listen((_) => checkNow());
    _healthTimer = Timer.periodic(const Duration(seconds: 20), (_) => checkNow());
    refreshPendingCount();
    checkNow();
  }

  Future<void> refreshPendingCount() async {
    final count = await ref.read(localDbProvider).countPendingSync();
    state = state.copyWith(pendingCount: count);
  }

  void setReverbConnected(bool connected) {
    state = state.copyWith(reverbConnected: connected);
  }

  Future<void> checkNow() async {
    final wasOnline = state.isOnline;
    final online = await ref.read(apiClientProvider).checkHealth();
    final pending = await ref.read(localDbProvider).countPendingSync();
    state = state.copyWith(isOnline: online, pendingCount: pending);

    if (online && (!wasOnline || pending > 0) && ref.read(authProvider).isAuthenticated) {
      await syncNow(manual: false);
    }
  }

  Future<SyncSummary?> syncNow({bool manual = true}) async {
    if (state.isSyncing) return null;
    state = state.copyWith(isSyncing: true);
    try {
      final deviceUuid = ref.read(appSettingsProvider).deviceUuid;
      final summary = await ref
          .read(syncRepositoryProvider)
          .syncPendingTransactions(deviceUuid: deviceUuid, manual: manual);
      final pending = await ref.read(localDbProvider).countPendingSync();
      state = state.copyWith(
        isSyncing: false,
        pendingCount: pending,
        lastSyncMessage: summary.message,
      );
      return summary;
    } catch (e) {
      state = state.copyWith(
        isSyncing: false,
        lastSyncMessage: 'Sinkronisasi tertunda (koneksi terganggu).',
      );
      return null;
    }
  }

  @override
  void dispose() {
    _sub?.cancel();
    _healthTimer?.cancel();
    super.dispose();
  }
}

final connectivitySyncProvider =
    StateNotifierProvider<ConnectivitySyncNotifier, ConnectivitySyncState>((ref) {
  return ConnectivitySyncNotifier(ref);
});

class CatalogState {
  final bool isLoading;
  final List<CategoryModel> categories;
  final List<ProductModel> products;
  final List<CafeTableModel> tables;
  final bool fromOfflineCache;

  const CatalogState({
    this.isLoading = false,
    this.categories = const [],
    this.products = const [],
    this.tables = const [],
    this.fromOfflineCache = false,
  });
}

class CatalogNotifier extends StateNotifier<CatalogState> {
  final Ref ref;

  CatalogNotifier(this.ref) : super(const CatalogState());

  Future<void> loadCatalog() async {
    state = CatalogState(
      isLoading: true,
      categories: state.categories,
      products: state.products,
      tables: state.tables,
    );
    final localDb = ref.read(localDbProvider);
    final api = ref.read(apiClientProvider);

    try {
      final deviceUuid = ref.read(appSettingsProvider).deviceUuid;
      final res = await api.dio.get('/sync/catalog', queryParameters: {'device_uuid': deviceUuid});
      final data = res.data['data'] as Map<String, dynamic>;

      final categories = (data['categories'] as List<dynamic>)
          .map((e) => CategoryModel.fromJson(e as Map<String, dynamic>))
          .toList();
      final products = (data['products'] as List<dynamic>)
          .map((e) => ProductModel.fromJson(e as Map<String, dynamic>))
          .toList();
      final tables = (data['tables'] as List<dynamic>)
          .map((e) => CafeTableModel.fromJson(e as Map<String, dynamic>))
          .toList();

      await localDb.cacheCatalog(
        categories: categories,
        products: products,
        tables: tables,
      );

      state = CatalogState(
        categories: categories,
        products: products,
        tables: tables,
        fromOfflineCache: false,
      );
    } catch (_) {
      final categories = await localDb.getCachedCategories();
      final products = await localDb.getCachedProducts();
      final tables = await localDb.getCachedTables();

      state = CatalogState(
        categories: categories,
        products: products,
        tables: tables,
        fromOfflineCache: true,
      );
    }
  }
}

final catalogProvider = StateNotifierProvider<CatalogNotifier, CatalogState>((ref) {
  return CatalogNotifier(ref);
});

class CartState {
  final List<CartItem> items;
  final String orderType; // dine_in | takeaway
  final CafeTableModel? selectedTable;
  final String discountType; // none | fixed | percentage
  final double discountValue;
  final double taxRate;
  final String customerName;
  final String orderNotes;

  const CartState({
    this.items = const [],
    this.orderType = 'dine_in',
    this.selectedTable,
    this.discountType = 'none',
    this.discountValue = 0,
    this.taxRate = 10,
    this.customerName = '',
    this.orderNotes = '',
  });

  CartTotals get totals => CartTotals.calculate(
        items: items,
        discountType: discountType,
        discountValue: discountValue,
        taxRate: taxRate,
      );

  CartState copyWith({
    List<CartItem>? items,
    String? orderType,
    CafeTableModel? selectedTable,
    bool clearTable = false,
    String? discountType,
    double? discountValue,
    double? taxRate,
    String? customerName,
    String? orderNotes,
  }) =>
      CartState(
        items: items ?? this.items,
        orderType: orderType ?? this.orderType,
        selectedTable: clearTable ? null : (selectedTable ?? this.selectedTable),
        discountType: discountType ?? this.discountType,
        discountValue: discountValue ?? this.discountValue,
        taxRate: taxRate ?? this.taxRate,
        customerName: customerName ?? this.customerName,
        orderNotes: orderNotes ?? this.orderNotes,
      );
}

class CartNotifier extends StateNotifier<CartState> {
  CartNotifier() : super(const CartState());

  void setTaxRate(double rate) => state = state.copyWith(taxRate: rate);

  void addItem({
    required ProductModel product,
    ProductVariantModel? variant,
    List<ProductAddonOptionModel> addons = const [],
    int quantity = 1,
    String notes = '',
  }) {
    final addonIds = addons.map((a) => a.id).toList()..sort();
    final key = '${product.id}_${variant?.id ?? 0}_${addonIds.join(',')}_${notes.trim()}';
    final idx = state.items.indexWhere((i) => i.lineKey == key);
    final updated = [...state.items];

    if (idx >= 0) {
      updated[idx] = updated[idx].copyWith(quantity: updated[idx].quantity + quantity);
    } else {
      updated.add(CartItem(
        lineKey: key,
        product: product,
        variant: variant,
        addons: addons,
        quantity: quantity,
        notes: notes.trim(),
      ));
    }
    state = state.copyWith(items: updated);
  }

  void updateQuantity(String lineKey, int newQty) {
    if (newQty <= 0) {
      removeItem(lineKey);
      return;
    }
    state = state.copyWith(
      items: state.items
          .map((i) => i.lineKey == lineKey ? i.copyWith(quantity: newQty) : i)
          .toList(),
    );
  }

  void removeItem(String lineKey) {
    state = state.copyWith(
      items: state.items.where((i) => i.lineKey != lineKey).toList(),
    );
  }

  void setOrderType(String type) {
    state = state.copyWith(
      orderType: type,
      clearTable: type == 'takeaway',
    );
  }

  void selectTable(CafeTableModel? table) => state = state.copyWith(selectedTable: table);

  void setDiscount(String type, double value) =>
      state = state.copyWith(discountType: type, discountValue: value);

  void setCustomerAndNotes(String customer, String notes) =>
      state = state.copyWith(customerName: customer, orderNotes: notes);

  void clear() => state = CartState(taxRate: state.taxRate);
}

final cartProvider = StateNotifierProvider<CartNotifier, CartState>((ref) {
  final notifier = CartNotifier();
  final tax = ref.watch(authProvider).business?.taxRate;
  if (tax != null) {
    notifier.setTaxRate(tax);
  }
  return notifier;
});

/// Broadcast bus for Reverb realtime events inside the Flutter app.
final realtimeEventStreamProvider = StreamProvider<Map<String, dynamic>>((ref) {
  final controller = StreamController<Map<String, dynamic>>.broadcast();
  final settings = ref.watch(appSettingsProvider);
  final reverb = ReverbService(
    wsUrl: settings.reverbWsUrl,
    onConnectionChanged: (connected) {
      ref.read(connectivitySyncProvider.notifier).setReverbConnected(connected);
    },
    onEvent: (event, data) {
      controller.add({'event': event, 'data': data});
    },
    onPollingFallbackTick: () {
      controller.add({'event': 'polling.tick', 'data': {}});
    },
  );

  reverb.connect();
  ref.onDispose(() {
    reverb.dispose();
    controller.close();
  });

  return controller.stream;
});
