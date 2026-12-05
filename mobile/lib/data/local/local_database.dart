import 'dart:convert';
import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';
import '../../core/constants/api_config.dart';
import '../models/cart_and_transaction_models.dart';
import '../models/catalog_models.dart';

class LocalDatabase {
  static Database? _db;

  Future<Database> get database async {
    if (_db != null) return _db!;
    final dbPath = await getDatabasesPath();
    final path = p.join(dbPath, 'lynx_cafe_pos.db');
    _db = await openDatabase(
      path,
      version: 1,
      onCreate: (db, version) async {
        await db.execute('''
          CREATE TABLE cached_categories (
            id INTEGER PRIMARY KEY,
            json_data TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        ''');
        await db.execute('''
          CREATE TABLE cached_products (
            id INTEGER PRIMARY KEY,
            category_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            sku TEXT NOT NULL,
            json_data TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        ''');
        await db.execute('''
          CREATE TABLE cached_tables (
            id INTEGER PRIMARY KEY,
            table_number TEXT NOT NULL,
            json_data TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        ''');
        await db.execute('''
          CREATE TABLE offline_transactions (
            client_uuid TEXT PRIMARY KEY,
            server_transaction_number TEXT,
            device_uuid TEXT NOT NULL,
            order_type TEXT NOT NULL,
            table_id INTEGER,
            table_number TEXT,
            customer_name TEXT,
            notes TEXT,
            subtotal REAL NOT NULL,
            discount_type TEXT NOT NULL,
            discount_value REAL NOT NULL,
            discount_amount REAL NOT NULL,
            tax_rate REAL NOT NULL,
            tax_amount REAL NOT NULL,
            grand_total REAL NOT NULL,
            payment_method TEXT NOT NULL,
            payment_status TEXT NOT NULL,
            received_amount REAL NOT NULL,
            change_amount REAL NOT NULL,
            sync_status TEXT NOT NULL,
            sync_message TEXT,
            transacted_at TEXT NOT NULL,
            synced_at TEXT,
            items_snapshot_json TEXT NOT NULL,
            api_payload_json TEXT NOT NULL
          )
        ''');
        await db.execute('''
          CREATE TABLE sync_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_uuid TEXT,
            status TEXT NOT NULL,
            message TEXT NOT NULL,
            created_at TEXT NOT NULL
          )
        ''');
      },
    );
    return _db!;
  }

  Future<void> cacheCatalog({
    required List<CategoryModel> categories,
    required List<ProductModel> products,
    required List<CafeTableModel> tables,
  }) async {
    final db = await database;
    final now = DateTime.now().toIso8601String();
    await db.transaction((txn) async {
      await txn.delete('cached_categories');
      for (final c in categories) {
        await txn.insert('cached_categories', {
          'id': c.id,
          'json_data': jsonEncode(c.toJson()),
          'updated_at': now,
        });
      }

      await txn.delete('cached_products');
      for (final prod in products) {
        await txn.insert('cached_products', {
          'id': prod.id,
          'category_id': prod.categoryId,
          'name': prod.name,
          'sku': prod.sku,
          'json_data': jsonEncode(prod.toJson()),
          'updated_at': now,
        });
      }

      await txn.delete('cached_tables');
      for (final t in tables) {
        await txn.insert('cached_tables', {
          'id': t.id,
          'table_number': t.tableNumber,
          'json_data': jsonEncode(t.toJson()),
          'updated_at': now,
        });
      }
    });
  }

  Future<List<CategoryModel>> getCachedCategories() async {
    final db = await database;
    final rows = await db.query('cached_categories', orderBy: 'id ASC');
    return rows
        .map((r) => CategoryModel.fromJson(jsonDecode(r['json_data'] as String)))
        .toList();
  }

  Future<List<ProductModel>> getCachedProducts() async {
    final db = await database;
    final rows = await db.query('cached_products', orderBy: 'name ASC');
    return rows
        .map((r) => ProductModel.fromJson(jsonDecode(r['json_data'] as String)))
        .toList();
  }

  Future<List<CafeTableModel>> getCachedTables() async {
    final db = await database;
    final rows = await db.query('cached_tables', orderBy: 'table_number ASC');
    return rows
        .map((r) => CafeTableModel.fromJson(jsonDecode(r['json_data'] as String)))
        .toList();
  }

  Future<void> saveOfflineTransaction(LocalTransactionRecord record) async {
    final db = await database;
    await db.insert(
      'offline_transactions',
      {
        'client_uuid': record.clientUuid,
        'server_transaction_number': record.serverTransactionNumber,
        'device_uuid': record.deviceUuid,
        'order_type': record.orderType,
        'table_id': record.tableId,
        'table_number': record.tableNumber,
        'customer_name': record.customerName,
        'notes': record.notes,
        'subtotal': record.subtotal,
        'discount_type': record.discountType,
        'discount_value': record.discountValue,
        'discount_amount': record.discountAmount,
        'tax_rate': record.taxRate,
        'tax_amount': record.taxAmount,
        'grand_total': record.grandTotal,
        'payment_method': record.paymentMethod,
        'payment_status': record.paymentStatus,
        'received_amount': record.receivedAmount,
        'change_amount': record.changeAmount,
        'sync_status': record.syncStatus,
        'sync_message': record.syncMessage,
        'transacted_at': record.transactedAt.toIso8601String(),
        'synced_at': record.syncedAt?.toIso8601String(),
        'items_snapshot_json': jsonEncode(record.itemsSnapshot),
        'api_payload_json': jsonEncode(record.apiPayload),
      },
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }

  Future<List<LocalTransactionRecord>> getLocalTransactions({String? syncStatus}) async {
    final db = await database;
    final rows = await db.query(
      'offline_transactions',
      where: syncStatus != null ? 'sync_status = ?' : null,
      whereArgs: syncStatus != null ? [syncStatus] : null,
      orderBy: 'transacted_at DESC',
    );
    return rows.map(_mapTransactionRow).toList();
  }

  Future<int> countPendingSync() async {
    final db = await database;
    final result = await db.rawQuery(
      "SELECT COUNT(*) as total FROM offline_transactions WHERE sync_status IN ('pending', 'failed')",
    );
    return Sqflite.firstIntValue(result) ?? 0;
  }

  Future<void> markTransactionSynced({
    required String clientUuid,
    required String status,
    String? serverTransactionNumber,
    String? message,
  }) async {
    final db = await database;
    await db.update(
      'offline_transactions',
      {
        'sync_status': status,
        'server_transaction_number': serverTransactionNumber,
        'sync_message': message,
        'synced_at': DateTime.now().toIso8601String(),
      },
      where: 'client_uuid = ?',
      whereArgs: [clientUuid],
    );
  }

  Future<void> addSyncLog({
    String? clientUuid,
    required String status,
    required String message,
  }) async {
    final db = await database;
    await db.insert('sync_logs', {
      'client_uuid': clientUuid,
      'status': status,
      'message': message,
      'created_at': DateTime.now().toIso8601String(),
    });
  }

  Future<List<Map<String, dynamic>>> getSyncLogs() async {
    final db = await database;
    return db.query('sync_logs', orderBy: 'id DESC', limit: 50);
  }

  /// Safe retention policy: only purge synced transactions older than 30 days.
  /// Pending, failed, or conflict records are NEVER purged automatically.
  Future<int> pruneExpiredSyncedRecords() async {
    final db = await database;
    final cutoff = DateTime.now()
        .subtract(const Duration(days: ApiConfig.offlineRetentionDays))
        .toIso8601String();
    return db.delete(
      'offline_transactions',
      where: "sync_status = 'synced' AND synced_at IS NOT NULL AND synced_at < ?",
      whereArgs: [cutoff],
    );
  }

  LocalTransactionRecord _mapTransactionRow(Map<String, dynamic> r) {
    final itemsList = (jsonDecode(r['items_snapshot_json'] as String) as List<dynamic>)
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final apiPayload = Map<String, dynamic>.from(
      jsonDecode(r['api_payload_json'] as String) as Map,
    );

    return LocalTransactionRecord(
      clientUuid: r['client_uuid'] as String,
      serverTransactionNumber: r['server_transaction_number'] as String?,
      deviceUuid: r['device_uuid'] as String,
      orderType: r['order_type'] as String,
      tableId: r['table_id'] as int?,
      tableNumber: r['table_number'] as String?,
      customerName: r['customer_name'] as String?,
      notes: r['notes'] as String?,
      subtotal: (r['subtotal'] as num).toDouble(),
      discountType: r['discount_type'] as String,
      discountValue: (r['discount_value'] as num).toDouble(),
      discountAmount: (r['discount_amount'] as num).toDouble(),
      taxRate: (r['tax_rate'] as num).toDouble(),
      taxAmount: (r['tax_amount'] as num).toDouble(),
      grandTotal: (r['grand_total'] as num).toDouble(),
      paymentMethod: r['payment_method'] as String,
      paymentStatus: r['payment_status'] as String,
      receivedAmount: (r['received_amount'] as num).toDouble(),
      changeAmount: (r['change_amount'] as num).toDouble(),
      syncStatus: r['sync_status'] as String,
      syncMessage: r['sync_message'] as String?,
      transactedAt: DateTime.parse(r['transacted_at'] as String),
      syncedAt: r['synced_at'] != null
          ? DateTime.tryParse(r['synced_at'] as String)
          : null,
      itemsSnapshot: itemsList,
      apiPayload: apiPayload,
    );
  }
}
