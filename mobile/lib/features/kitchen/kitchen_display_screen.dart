import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/constants/api_config.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models/kitchen_and_inventory_models.dart';
import '../../services/printer/esc_pos_builder.dart';
import '../../state/app_providers.dart';

class KitchenDisplayScreen extends ConsumerStatefulWidget {
  const KitchenDisplayScreen({super.key});

  @override
  ConsumerState<KitchenDisplayScreen> createState() => _KitchenDisplayScreenState();
}

class _KitchenDisplayScreenState extends ConsumerState<KitchenDisplayScreen> {
  List<KitchenOrderModel> _orders = [];
  bool _loading = true;
  bool _includeCompleted = false;
  StreamSubscription? _rtSub;

  @override
  void initState() {
    super.initState();
    _fetchOrders();
    Future.microtask(() {
      _rtSub = ref.read(realtimeEventStreamProvider.stream).listen((evt) {
        final name = evt['event']?.toString() ?? '';
        if (name == 'order.created' ||
            name == 'order.status.updated' ||
            name == 'payment.status.updated' ||
            name == 'polling.tick') {
          _fetchOrders(silent: true);
        }
      });
    });
  }

  @override
  void dispose() {
    _rtSub?.cancel();
    super.dispose();
  }

  Future<void> _fetchOrders({bool silent = false}) async {
    if (!silent && mounted) setState(() => _loading = true);
    try {
      final res = await ref.read(apiClientProvider).dio.get(
        '/kitchen/orders',
        queryParameters: {'include_completed': _includeCompleted ? 1 : 0},
      );
      final list = (res.data['data'] as List<dynamic>)
          .map((e) => KitchenOrderModel.fromJson(e as Map<String, dynamic>))
          .toList();
      if (mounted) {
        setState(() {
          _orders = list;
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _updateStatus(KitchenOrderModel order, String nextStatus) async {
    try {
      await ref.read(apiClientProvider).dio.patch(
        '/kitchen/orders/${order.id}/status',
        data: {'status': nextStatus},
      );
      await _fetchOrders(silent: true);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal memperbarui status pesanan: $e')),
        );
      }
    }
  }

  Future<void> _printTicket(KitchenOrderModel order) async {
    final printerCfg = ref.read(appSettingsProvider).printerConfig;
    final bytes = EscPosBuilder(paperWidth: printerCfg.paperWidth).buildKitchenTicket(order);
    try {
      await ref.read(printerServiceProvider).printRawEscPosOverLan(
            ip: printerCfg.lanIp,
            port: printerCfg.lanPort,
            bytes: bytes,
          );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Tiket dapur ${order.orderNumber} dikirim ke printer.')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Printer LAN tidak terjangkau (${printerCfg.lanIp}): $e')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final reverbConnected = ref.watch(connectivitySyncProvider).reverbConnected;

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Kitchen Display System (KDS)',
                      style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
                    ),
                    Text(
                      reverbConnected
                          ? 'Terhubung Realtime (Laravel Reverb WebSocket)'
                          : 'Mode Polling Otomatis (WebSocket sedang menyambung ulang)',
                      style: TextStyle(
                        color: reverbConnected ? AppTheme.emeraldSuccess : AppTheme.accentAmber,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
              FilterChip(
                label: const Text('Tampilkan Selesai Hari Ini'),
                selected: _includeCompleted,
                onSelected: (v) {
                  setState(() => _includeCompleted = v);
                  _fetchOrders();
                },
              ),
              const SizedBox(width: 8),
              FilledButton.icon(
                onPressed: _fetchOrders,
                icon: const Icon(Icons.refresh),
                label: const Text('Segarkan'),
              ),
            ],
          ),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _orders.isEmpty
                  ? const Center(child: Text('Belum ada pesanan aktif di dapur.'))
                  : LayoutBuilder(
                      builder: (ctx, c) {
                        final cols = c.maxWidth >= 1000 ? 3 : (c.maxWidth >= 650 ? 2 : 1);
                        return GridView.builder(
                          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                            crossAxisCount: cols,
                            crossAxisSpacing: 14,
                            mainAxisSpacing: 14,
                            childAspectRatio: 0.92,
                          ),
                          itemCount: _orders.length,
                          itemBuilder: (ctx, idx) => _buildOrderCard(_orders[idx]),
                        );
                      },
                    ),
        ),
      ],
    );
  }

  Widget _buildOrderCard(KitchenOrderModel order) {
    final statusInfo = _statusVisual(order.status);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(order.orderNumber, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
                Chip(
                  label: Text(statusInfo.label, style: TextStyle(color: statusInfo.color, fontWeight: FontWeight.w700)),
                  backgroundColor: statusInfo.color.withOpacity(0.14),
                ),
              ],
            ),
            Text(
              '${order.orderType == 'dine_in' ? 'Meja ${order.tableNumber ?? '-'}' : 'Takeaway'} • ${Formatters.time(order.createdAt)} • ${order.paymentMethod.toUpperCase()} (${order.paymentStatus.toUpperCase()})',
              style: const TextStyle(fontSize: 12.5, color: Colors.grey),
            ),
            const Divider(height: 16),
            Expanded(
              child: ListView.builder(
                itemCount: order.items.length,
                itemBuilder: (_, i) {
                  final item = order.items[i];
                  return Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${item.quantity}x ${item.productName}${item.variantName != null ? ' (${item.variantName})' : ''}',
                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5),
                        ),
                        if (item.addons.isNotEmpty)
                          Text('+ ${item.addons.map((a) => a['name']).join(', ')}',
                              style: const TextStyle(fontSize: 12)),
                        if (item.notes != null && item.notes!.isNotEmpty)
                          Text('Catatan: ${item.notes}',
                              style: const TextStyle(fontSize: 12, color: AppTheme.accentAmber, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  );
                },
              ),
            ),
            if (order.notes != null && order.notes!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Text('Catatan Order: ${order.notes}',
                    style: const TextStyle(color: AppTheme.accentAmber, fontWeight: FontWeight.w700, fontSize: 12.5)),
              ),
            Row(
              children: [
                IconButton.outlined(
                  tooltip: 'Cetak Tiket Dapur',
                  onPressed: () => _printTicket(order),
                  icon: const Icon(Icons.print),
                ),
                const SizedBox(width: 8),
                Expanded(child: _nextActionButton(order)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _nextActionButton(KitchenOrderModel order) {
    return switch (order.status) {
      'new' => FilledButton(
          onPressed: () => _updateStatus(order, 'accepted'),
          child: const Text('Terima Pesanan'),
        ),
      'accepted' => FilledButton(
          onPressed: () => _updateStatus(order, 'processing'),
          style: FilledButton.styleFrom(backgroundColor: AppTheme.accentAmber),
          child: const Text('Mulai Proses'),
        ),
      'processing' => FilledButton(
          onPressed: () => _updateStatus(order, 'ready'),
          style: FilledButton.styleFrom(backgroundColor: AppTheme.skyInfo),
          child: const Text('Tandai Siap'),
        ),
      'ready' => FilledButton(
          onPressed: () => _updateStatus(order, 'completed'),
          style: FilledButton.styleFrom(backgroundColor: AppTheme.emeraldSuccess),
          child: const Text('Selesaikan'),
        ),
      _ => const OutlinedButton(onPressed: null, child: Text('Selesai')),
    };
  }

  ({String label, Color color}) _statusVisual(String status) {
    return switch (status) {
      'new' => (label: 'BARU', color: AppTheme.roseDanger),
      'accepted' => (label: 'DITERIMA', color: AppTheme.skyInfo),
      'processing' => (label: 'DIPROSES', color: AppTheme.accentAmber),
      'ready' => (label: 'SIAP SAJI', color: AppTheme.emeraldSuccess),
      'completed' => (label: 'SELESAI', color: Colors.grey),
      _ => (label: status.toUpperCase(), color: Colors.grey),
    };
  }
}
