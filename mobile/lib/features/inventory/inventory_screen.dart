import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models/kitchen_and_inventory_models.dart';
import '../../state/app_providers.dart';

class InventoryScreen extends ConsumerStatefulWidget {
  const InventoryScreen({super.key});

  @override
  ConsumerState<InventoryScreen> createState() => _InventoryScreenState();
}

class _InventoryScreenState extends ConsumerState<InventoryScreen> {
  List<IngredientModel> _ingredients = [];
  List<dynamic> _conflicts = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final api = ref.read(apiClientProvider).dio;
      final ingRes = await api.get('/inventory/ingredients');
      final syncRes = await api.get('/sync/logs');
      setState(() {
        _ingredients = (ingRes.data['data'] as List<dynamic>)
            .map((e) => IngredientModel.fromJson(e as Map<String, dynamic>))
            .toList();
        _conflicts = (syncRes.data['data']['inventory_conflicts'] as List<dynamic>? ?? []);
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  void _openAdjustDialog(IngredientModel item) {
    final stockCtrl = TextEditingController(text: item.currentStock.toString());
    String reason = 'opname';

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Penyesuaian Stok • ${item.name}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: stockCtrl,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(labelText: 'Stok Baru (${item.unit})'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              value: reason,
              decoration: const InputDecoration(labelText: 'Alasan'),
              items: const [
                DropdownMenuItem(value: 'opname', child: Text('Stok Opname')),
                DropdownMenuItem(value: 'rusak', child: Text('Bahan Rusak')),
                DropdownMenuItem(value: 'koreksi', child: Text('Koreksi Data')),
              ],
              onChanged: (v) {
                if (v != null) reason = v;
              },
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () async {
              await ref.read(apiClientProvider).dio.post(
                '/inventory/ingredients/${item.id}/adjust',
                data: {
                  'new_stock': double.tryParse(stockCtrl.text) ?? item.currentStock,
                  'reason': reason,
                },
              );
              if (ctx.mounted) Navigator.pop(ctx);
              _load();
            },
            child: const Text('Simpan'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (_conflicts.isNotEmpty) ...[
            Card(
              color: AppTheme.roseDanger.withOpacity(0.08),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Konflik Stok Sinkronisasi (${_conflicts.length})',
                      style: const TextStyle(color: AppTheme.roseDanger, fontWeight: FontWeight.w800),
                    ),
                    const SizedBox(height: 8),
                    ..._conflicts.map((c) => ListTile(
                          dense: true,
                          title: Text(c['ingredient']?['name']?.toString() ?? 'Bahan Baku'),
                          subtitle: Text(c['notes']?.toString() ?? ''),
                          trailing: TextButton(
                            onPressed: () async {
                              await ref.read(apiClientProvider).dio.post('/sync/conflicts/${c['id']}/resolve');
                              _load();
                            },
                            child: const Text('Tandai Ditinjau'),
                          ),
                        )),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 16),
          ],
          Text('Stok Bahan Baku & Resep',
              style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 12),
          ..._ingredients.map((item) => Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  leading: Icon(
                    item.isLowStock ? Icons.warning_rounded : Icons.inventory_2_outlined,
                    color: item.isLowStock ? AppTheme.roseDanger : AppTheme.emeraldSuccess,
                  ),
                  title: Text(item.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('SKU: ${item.sku} • Minimum: ${item.minStock} ${item.unit}'),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        '${item.currentStock} ${item.unit}',
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          color: item.isLowStock ? AppTheme.roseDanger : null,
                        ),
                      ),
                      const SizedBox(width: 12),
                      OutlinedButton(
                        onPressed: () => _openAdjustDialog(item),
                        child: const Text('Sesuaikan'),
                      ),
                    ],
                  ),
                ),
              )),
        ],
      ),
    );
  }
}
