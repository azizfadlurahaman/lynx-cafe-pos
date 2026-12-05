import 'dart:async';
import 'dart:math';
import '../../core/network/api_client.dart';
import '../local/local_database.dart';
import '../models/catalog_models.dart';

class SyncSummary {
  final int syncedCount;
  final int duplicateCount;
  final int conflictCount;
  final int failedCount;
  final String message;

  const SyncSummary({
    required this.syncedCount,
    required this.duplicateCount,
    required this.conflictCount,
    required this.failedCount,
    required this.message,
  });
}

class SyncRepository {
  final ApiClient apiClient;
  final LocalDatabase localDb;

  bool _isSyncing = false;
  int _consecutiveFailures = 0;
  DateTime? _nextAllowedRetry;

  SyncRepository({required this.apiClient, required this.localDb});

  Future<void> pullCatalog(String deviceUuid) async {
    final res = await apiClient.dio.get(
      '/sync/catalog',
      queryParameters: {'device_uuid': deviceUuid},
    );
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
  }

  Future<SyncSummary> syncPendingTransactions({
    required String deviceUuid,
    bool manual = false,
  }) async {
    if (_isSyncing) {
      return const SyncSummary(
        syncedCount: 0,
        duplicateCount: 0,
        conflictCount: 0,
        failedCount: 0,
        message: 'Sinkronisasi sedang berjalan.',
      );
    }

    if (!manual &&
        _nextAllowedRetry != null &&
        DateTime.now().isBefore(_nextAllowedRetry!)) {
      return const SyncSummary(
        syncedCount: 0,
        duplicateCount: 0,
        conflictCount: 0,
        failedCount: 0,
        message: 'Menunggu jeda retry exponential backoff.',
      );
    }

    _isSyncing = true;
    try {
      final pending = await localDb.getLocalTransactions(syncStatus: 'pending');
      final failed = await localDb.getLocalTransactions(syncStatus: 'failed');
      final queue = [...pending, ...failed];

      if (queue.isEmpty) {
        await pullCatalog(deviceUuid);
        await localDb.pruneExpiredSyncedRecords();
        _consecutiveFailures = 0;
        _nextAllowedRetry = null;
        return const SyncSummary(
          syncedCount: 0,
          duplicateCount: 0,
          conflictCount: 0,
          failedCount: 0,
          message: 'Semua transaksi sudah tersinkronisasi.',
        );
      }

      final payload = {
        'device_uuid': deviceUuid,
        'transactions': queue.map((r) => r.apiPayload).toList(),
      };

      final response = await apiClient.dio.post('/sync/upload', data: payload);
      final result = response.data['data'] as Map<String, dynamic>;

      final syncedList = (result['synced'] as List<dynamic>? ?? []);
      final duplicatesList = (result['duplicates'] as List<dynamic>? ?? []);
      final conflictsList = (result['conflicts'] as List<dynamic>? ?? []);
      final failedList = (result['failed'] as List<dynamic>? ?? []);

      for (final item in syncedList) {
        final hasConflict = item['has_inventory_conflict'] == true;
        await localDb.markTransactionSynced(
          clientUuid: item['client_uuid'].toString(),
          status: hasConflict ? 'conflict' : 'synced',
          serverTransactionNumber: item['transaction_number']?.toString(),
          message: hasConflict
              ? 'Tersinkron dengan konflik stok bahan baku (tinjau di Admin).'
              : 'Berhasil disinkronkan ke server.',
        );
        await localDb.addSyncLog(
          clientUuid: item['client_uuid'].toString(),
          status: hasConflict ? 'conflict' : 'synced',
          message:
              'Transaksi ${item['transaction_number']} tersinkron (${hasConflict ? 'konflik stok' : 'sukses'}).',
        );
      }

      for (final dup in duplicatesList) {
        await localDb.markTransactionSynced(
          clientUuid: dup['client_uuid'].toString(),
          status: 'synced',
          serverTransactionNumber: dup['transaction_number']?.toString(),
          message: 'Duplikat diabaikan server (sudah tersimpan).',
        );
      }

      for (final fail in failedList) {
        await localDb.markTransactionSynced(
          clientUuid: fail['client_uuid'].toString(),
          status: 'failed',
          message: fail['error']?.toString() ?? 'Gagal sinkronisasi',
        );
        await localDb.addSyncLog(
          clientUuid: fail['client_uuid'].toString(),
          status: 'failed',
          message: fail['error']?.toString() ?? 'Gagal sinkronisasi',
        );
      }

      await pullCatalog(deviceUuid);
      await localDb.pruneExpiredSyncedRecords();

      _consecutiveFailures = 0;
      _nextAllowedRetry = null;

      return SyncSummary(
        syncedCount: syncedList.length,
        duplicateCount: duplicatesList.length,
        conflictCount: conflictsList.length,
        failedCount: failedList.length,
        message: response.data['message']?.toString() ?? 'Sinkronisasi selesai.',
      );
    } catch (e) {
      _consecutiveFailures++;
      final backoffSeconds = min(300, pow(2, min(_consecutiveFailures, 8)).toInt() * 2);
      _nextAllowedRetry = DateTime.now().add(Duration(seconds: backoffSeconds));

      await localDb.addSyncLog(
        status: 'failed',
        message: 'Sinkronisasi gagal (retry dalam ${backoffSeconds}d): $e',
      );

      rethrow;
    } finally {
      _isSyncing = false;
    }
  }
}
