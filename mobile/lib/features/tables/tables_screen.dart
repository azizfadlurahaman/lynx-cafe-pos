import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:qr_flutter/qr_flutter.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models/catalog_models.dart';
import '../../state/app_providers.dart';

class TablesScreen extends ConsumerWidget {
  const TablesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final catalog = ref.watch(catalogProvider);

    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openTableForm(context, ref),
        icon: const Icon(Icons.add),
        label: const Text('Tambah Meja'),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(catalogProvider.notifier).loadCatalog(),
        child: GridView.builder(
          padding: const EdgeInsets.all(20),
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: MediaQuery.of(context).size.width >= 900 ? 4 : 2,
            crossAxisSpacing: 14,
            mainAxisSpacing: 14,
            childAspectRatio: 1.05,
          ),
          itemCount: catalog.tables.length,
          itemBuilder: (ctx, idx) {
            final table = catalog.tables[idx];
            final color = switch (table.status) {
              'available' => AppTheme.emeraldSuccess,
              'ordering' => AppTheme.accentAmber,
              _ => AppTheme.roseDanger,
            };

            return Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(table.name, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: color.withOpacity(0.14),
                            borderRadius: BorderRadius.circular(16),
                          ),
                          child: Text(
                            _statusLabel(table.status),
                            style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: 11.5),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text('Nomor: ${table.tableNumber} • Kapasitas ${table.capacity} org'),
                    Text('Area: ${table.zone ?? 'Indoor'}', style: const TextStyle(color: Colors.grey, fontSize: 12.5)),
                    if (table.activeOrdersCount > 0)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                          '${table.activeOrdersCount} pesanan aktif',
                          style: const TextStyle(color: AppTheme.accentAmber, fontWeight: FontWeight.w700),
                        ),
                      ),
                    const Spacer(),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: () => _showQrDialog(context, ref, table),
                            icon: const Icon(Icons.qr_code_2, size: 18),
                            label: const Text('QR Meja'),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }

  String _statusLabel(String s) => switch (s) {
        'available' => 'Tersedia',
        'ordering' => 'Memesan',
        'occupied' => 'Terisi',
        _ => s,
      };

  void _showQrDialog(BuildContext context, WidgetRef ref, CafeTableModel table) {
    final url = table.orderUrl ?? table.qrToken ?? 'Belum ada token';

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('QR Self-Order • ${table.name}'),
        content: SizedBox(
          width: 340,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
                child: QrImageView(data: url, size: 220),
              ),
              const SizedBox(height: 10),
              SelectableText(url, style: const TextStyle(fontSize: 11.5, color: Colors.grey)),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () async {
              await ref.read(apiClientProvider).dio.post('/tables/${table.id}/regenerate-qr');
              await ref.read(catalogProvider.notifier).loadCatalog();
              if (ctx.mounted) Navigator.pop(ctx);
            },
            child: const Text('Buat Ulang Token QR'),
          ),
          FilledButton(onPressed: () => Navigator.pop(ctx), child: const Text('Tutup')),
        ],
      ),
    );
  }

  void _openTableForm(BuildContext context, WidgetRef ref) {
    final numCtrl = TextEditingController();
    final nameCtrl = TextEditingController();
    final capCtrl = TextEditingController(text: '4');

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Tambah Meja Baru'),
        content: SizedBox(
          width: 380,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: numCtrl, decoration: const InputDecoration(labelText: 'Nomor Meja (misal: 11)')),
              const SizedBox(height: 10),
              TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Nama Meja (misal: Meja 11)')),
              const SizedBox(height: 10),
              TextField(controller: capCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Kapasitas Kursi')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () async {
              await ref.read(apiClientProvider).dio.post('/tables', data: {
                'table_number': numCtrl.text.trim(),
                'name': nameCtrl.text.trim(),
                'capacity': int.tryParse(capCtrl.text) ?? 4,
              });
              await ref.read(catalogProvider.notifier).loadCatalog();
              if (ctx.mounted) Navigator.pop(ctx);
            },
            child: const Text('Simpan'),
          ),
        ],
      ),
    );
  }
}
