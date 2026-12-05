import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/constants/api_config.dart';
import '../../core/theme/app_theme.dart';
import '../../state/app_providers.dart';

class DashboardScreen extends ConsumerStatefulWidget {
  final void Function(String key) onNavigateKey;

  const DashboardScreen({super.key, required this.onNavigateKey});

  @override
  ConsumerState<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends ConsumerState<DashboardScreen> {
  bool _loading = true;
  Map<String, dynamic>? _data;
  DateTime _selectedDate = DateTime.now();
  String _search = '';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final dateStr = _selectedDate.toIso8601String().substring(0, 10);
      final res = await ref
          .read(apiClientProvider)
          .dio
          .get('/dashboard', queryParameters: {'date': dateStr});
      setState(() {
        _data = res.data['data'] as Map<String, dynamic>;
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    final summary = (_data?['summary'] as Map<String, dynamic>?) ?? {};
    final dailyChart = (_data?['daily_sales_chart'] as List<dynamic>? ?? []);
    final bestProducts = (_data?['best_selling_products'] as List<dynamic>? ?? []);
    final lowStock = (_data?['low_stock_ingredients'] as List<dynamic>? ?? []);
    final recentTx = (_data?['recent_transactions'] as List<dynamic>? ?? [])
        .where((tx) => _search.isEmpty ||
            tx['transaction_number'].toString().toLowerCase().contains(_search.toLowerCase()))
        .toList();

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Wrap(
            spacing: 12,
            runSpacing: 12,
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Ringkasan Operasional Kafe',
                    style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  Text('Tanggal: ${Formatters.date(_selectedDate)}'),
                ],
              ),
              Wrap(
                spacing: 10,
                children: [
                  SizedBox(
                    width: 240,
                    child: TextField(
                      decoration: const InputDecoration(
                        hintText: 'Cari nomor transaksi...',
                        prefixIcon: Icon(Icons.search),
                        isDense: true,
                      ),
                      onChanged: (v) => setState(() => _search = v),
                    ),
                  ),
                  OutlinedButton.icon(
                    onPressed: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _selectedDate,
                        firstDate: DateTime(2024),
                        lastDate: DateTime(2030),
                      );
                      if (picked != null) {
                        setState(() => _selectedDate = picked);
                        _load();
                      }
                    },
                    icon: const Icon(Icons.calendar_today),
                    label: Text(Formatters.date(_selectedDate)),
                  ),
                  FilledButton.icon(
                    onPressed: () => widget.onNavigateKey('pos'),
                    icon: const Icon(Icons.add_shopping_cart),
                    label: const Text('Buka Kasir POS'),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 18),
          LayoutBuilder(
            builder: (ctx, c) {
              final cols = c.maxWidth >= 1000 ? 4 : 2;
              return GridView.count(
                crossAxisCount: cols,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                crossAxisSpacing: 12,
                mainAxisSpacing: 12,
                childAspectRatio: 2.1,
                children: [
                  _kpiCard('Pendapatan Hari Ini', Formatters.rupiah((summary['today_revenue'] as num?) ?? 0), Icons.payments, AppTheme.emeraldSuccess),
                  _kpiCard('Total Transaksi', '${summary['total_transactions'] ?? 0}', Icons.receipt_long, AppTheme.skyInfo),
                  _kpiCard('Pembayaran Tunai', Formatters.rupiah((summary['cash_payments'] as num?) ?? 0), Icons.money, AppTheme.primaryEspresso),
                  _kpiCard('Pembayaran QRIS', Formatters.rupiah((summary['qris_payments'] as num?) ?? 0), Icons.qr_code_2, AppTheme.accentAmber),
                  _kpiCard('Menunggu Bayar', '${summary['pending_payments'] ?? 0}', Icons.hourglass_top, AppTheme.accentAmber),
                  _kpiCard('Pesanan Selesai', '${summary['completed_orders'] ?? 0}', Icons.check_circle, AppTheme.emeraldSuccess),
                  _kpiCard('Meja Aktif', '${summary['active_tables'] ?? 0} / ${summary['total_tables'] ?? 0}', Icons.table_restaurant, AppTheme.skyInfo),
                  _kpiCard('Stok Bahan Menipis', '${summary['low_stock_count'] ?? 0} (Produk: ${summary['total_products'] ?? 0})', Icons.warning_amber, AppTheme.roseDanger),
                ],
              );
            },
          ),
          const SizedBox(height: 20),
          LayoutBuilder(
            builder: (ctx, c) {
              final wide = c.maxWidth >= 900;
              final chartCard = Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Grafik Penjualan Harian (14 Hari Terakhir)',
                          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                      const SizedBox(height: 16),
                      SizedBox(
                        height: 220,
                        child: dailyChart.isEmpty
                            ? const Center(child: Text('Belum ada data penjualan.'))
                            : BarChart(
                                BarChartData(
                                  borderData: FlBorderData(show: false),
                                  titlesData: const FlTitlesData(
                                    topTitles: AxisTitles(sideTitles: SideTitles(showTitles: false)),
                                    rightTitles: AxisTitles(sideTitles: SideTitles(showTitles: false)),
                                  ),
                                  barGroups: [
                                    for (var i = 0; i < dailyChart.length; i++)
                                      BarChartGroupData(
                                        x: i,
                                        barRods: [
                                          BarChartRodData(
                                            toY: double.tryParse(dailyChart[i]['total'].toString()) ?? 0,
                                            color: AppTheme.accentAmber,
                                            width: 16,
                                            borderRadius: BorderRadius.circular(6),
                                          ),
                                        ],
                                      ),
                                  ],
                                ),
                              ),
                      ),
                    ],
                  ),
                ),
              );

              final bestCard = Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Produk Terlaris & Stok Kritis',
                          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                      const SizedBox(height: 12),
                      if (bestProducts.isEmpty) const Text('Belum ada penjualan produk.'),
                      ...bestProducts.take(5).map((p) => ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            title: Text(p['product_name'].toString()),
                            subtitle: Text('${p['total_qty']} terjual'),
                            trailing: Text(
                              Formatters.rupiah(double.tryParse(p['total_sales'].toString()) ?? 0),
                              style: const TextStyle(fontWeight: FontWeight.w700),
                            ),
                          )),
                      if (lowStock.isNotEmpty) ...[
                        const Divider(),
                        Text(
                          'Peringatan Stok Menipis (${lowStock.length})',
                          style: const TextStyle(color: AppTheme.roseDanger, fontWeight: FontWeight.w700),
                        ),
                        ...lowStock.take(3).map((ing) => Text(
                              '• ${ing['name']}: sisa ${ing['current_stock']} ${ing['unit']}',
                              style: const TextStyle(fontSize: 13),
                            )),
                      ],
                    ],
                  ),
                ),
              );

              if (wide) {
                return Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(flex: 3, child: chartCard),
                    const SizedBox(width: 14),
                    Expanded(flex: 2, child: bestCard),
                  ],
                );
              }
              return Column(children: [chartCard, const SizedBox(height: 14), bestCard]);
            },
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Transaksi Terbaru', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                  const SizedBox(height: 10),
                  if (recentTx.isEmpty) const Text('Belum ada transaksi pada tanggal ini.'),
                  ...recentTx.map((tx) => ListTile(
                        leading: CircleAvatar(
                          backgroundColor: tx['payment_status'] == 'paid'
                              ? AppTheme.emeraldSuccess.withOpacity(0.15)
                              : AppTheme.accentAmber.withOpacity(0.15),
                          child: Icon(
                            tx['payment_method'] == 'qris' ? Icons.qr_code : Icons.payments,
                            color: tx['payment_status'] == 'paid'
                                ? AppTheme.emeraldSuccess
                                : AppTheme.accentAmber,
                          ),
                        ),
                        title: Text('${tx['transaction_number']} • ${tx['order_type'] == 'dine_in' ? 'Meja ${tx['table']?['table_number'] ?? '-'}' : 'Takeaway'}'),
                        subtitle: Text('${tx['payment_method'].toString().toUpperCase()} • ${tx['payment_status'].toString().toUpperCase()}'),
                        trailing: Text(
                          Formatters.rupiah(double.tryParse(tx['grand_total'].toString()) ?? 0),
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                      )),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _kpiCard(String title, String value, IconData icon, Color color) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: color.withOpacity(0.12),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(icon, color: color, size: 26),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(title, style: const TextStyle(fontSize: 12, color: Colors.grey)),
                  const SizedBox(height: 4),
                  Text(
                    value,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
