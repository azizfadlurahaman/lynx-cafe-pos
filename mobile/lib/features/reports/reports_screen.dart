import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/constants/api_config.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models/cart_and_transaction_models.dart';
import '../../state/app_providers.dart';

class ReportsScreen extends ConsumerStatefulWidget {
  const ReportsScreen({super.key});

  @override
  ConsumerState<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends ConsumerState<ReportsScreen> {
  String _period = 'daily';
  Map<String, dynamic>? _report;
  List<LocalTransactionRecord> _localTx = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final local = await ref.read(localDbProvider).getLocalTransactions();
    Map<String, dynamic>? remote;
    try {
      final res = await ref.read(apiClientProvider).dio.get(
        '/reports/sales',
        queryParameters: {'period': _period},
      );
      remote = res.data['data'] as Map<String, dynamic>;
    } catch (_) {}
    if (mounted) {
      setState(() {
        _localTx = local;
        _report = remote;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final summary = (_report?['summary'] as Map<String, dynamic>?) ?? {};
    final remoteTx = (_report?['transactions'] as List<dynamic>? ?? []);

    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          const TabBar(
            tabs: [
              Tab(text: 'Laporan Penjualan Server'),
              Tab(text: 'Riwayat Lokal & Sync Offline'),
            ],
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : TabBarView(
                    children: [
                      RefreshIndicator(
                        onRefresh: _load,
                        child: ListView(
                          padding: const EdgeInsets.all(20),
                          children: [
                            Wrap(
                              spacing: 8,
                              children: [
                                for (final p in ['daily', 'weekly', 'monthly', 'annual'])
                                  ChoiceChip(
                                    label: Text(p.toUpperCase()),
                                    selected: _period == p,
                                    onSelected: (_) {
                                      setState(() => _period = p);
                                      _load();
                                    },
                                  ),
                              ],
                            ),
                            const SizedBox(height: 14),
                            Card(
                              child: Padding(
                                padding: const EdgeInsets.all(16),
                                child: Wrap(
                                  spacing: 28,
                                  runSpacing: 12,
                                  children: [
                                    _stat('Total Pendapatan', Formatters.rupiah((summary['total_revenue'] as num?) ?? 0)),
                                    _stat('Transaksi Lunas', '${summary['total_transactions'] ?? 0}'),
                                    _stat('Total Pajak', Formatters.rupiah((summary['total_tax'] as num?) ?? 0)),
                                    _stat('Total Refund', Formatters.rupiah((summary['total_refunds'] as num?) ?? 0)),
                                  ],
                                ),
                              ),
                            ),
                            const SizedBox(height: 16),
                            const Text('Riwayat Transaksi Server', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                            const SizedBox(height: 8),
                            ...remoteTx.map((tx) => Card(
                                  child: ListTile(
                                    title: Text('${tx['transaction_number']} (${tx['source'] == 'qr_self_order' ? 'QR Self-Order' : 'Kasir POS'})'),
                                    subtitle: Text('${tx['payment_method'].toString().toUpperCase()} • ${tx['payment_status'].toString().toUpperCase()}'),
                                    trailing: Text(
                                      Formatters.rupiah(double.tryParse(tx['grand_total'].toString()) ?? 0),
                                      style: const TextStyle(fontWeight: FontWeight.w800),
                                    ),
                                  ),
                                )),
                          ],
                        ),
                      ),
                      ListView(
                        padding: const EdgeInsets.all(20),
                        children: [
                          if (_localTx.isEmpty) const Text('Belum ada transaksi yang disimpan di SQLite lokal.'),
                          ..._localTx.map((tx) => Card(
                                child: ListTile(
                                  leading: Icon(
                                    tx.syncStatus == 'synced'
                                        ? Icons.cloud_done
                                        : (tx.syncStatus == 'conflict' ? Icons.warning : Icons.cloud_upload),
                                    color: tx.syncStatus == 'synced'
                                        ? AppTheme.emeraldSuccess
                                        : AppTheme.accentAmber,
                                  ),
                                  title: Text(tx.serverTransactionNumber ?? 'OFF-${tx.clientUuid.substring(0, 8).toUpperCase()}'),
                                  subtitle: Text('${Formatters.dateTime(tx.transactedAt)} • Status Sync: ${tx.syncStatus.toUpperCase()}'),
                                  trailing: Text(
                                    Formatters.rupiah(tx.grandTotal),
                                    style: const TextStyle(fontWeight: FontWeight.w800),
                                  ),
                                ),
                              )),
                        ],
                      ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }

  Widget _stat(String label, String val) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(fontSize: 12, color: Colors.grey)),
          Text(val, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        ],
      );
}
