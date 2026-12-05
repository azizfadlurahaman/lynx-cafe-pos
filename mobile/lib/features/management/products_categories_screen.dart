import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/constants/api_config.dart';
import '../../state/app_providers.dart';

class ProductsCategoriesScreen extends ConsumerWidget {
  const ProductsCategoriesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final catalog = ref.watch(catalogProvider);

    return DefaultTabController(
      length: 2,
      child: Column(
        children: [
          const TabBar(
            tabs: [
              Tab(text: 'Daftar Produk'),
              Tab(text: 'Kategori Menu'),
            ],
          ),
          Expanded(
            child: TabBarView(
              children: [
                Scaffold(
                  floatingActionButton: FloatingActionButton.extended(
                    onPressed: () => _openAddProduct(context, ref),
                    icon: const Icon(Icons.add),
                    label: const Text('Tambah Produk'),
                  ),
                  body: ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: catalog.products.length,
                    separatorBuilder: (_, __) => const Divider(),
                    itemBuilder: (_, idx) {
                      final p = catalog.products[idx];
                      return ListTile(
                        title: Text(p.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                        subtitle: Text('SKU: ${p.sku} • Modal: ${Formatters.rupiah(p.costPrice)}'),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(Formatters.rupiah(p.sellingPrice),
                                style: const TextStyle(fontWeight: FontWeight.w800)),
                            const SizedBox(width: 12),
                            Switch(
                              value: p.isAvailable,
                              onChanged: (_) async {
                                await ref.read(apiClientProvider).dio.post('/products/${p.id}/toggle-availability');
                                await ref.read(catalogProvider.notifier).loadCatalog();
                              },
                            ),
                          ],
                        ),
                      );
                    },
                  ),
                ),
                ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: catalog.categories.length,
                  separatorBuilder: (_, __) => const Divider(),
                  itemBuilder: (_, idx) {
                    final c = catalog.categories[idx];
                    return ListTile(
                      leading: const Icon(Icons.category_outlined),
                      title: Text(c.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: Text(c.description ?? '-'),
                    );
                  },
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  void _openAddProduct(BuildContext context, WidgetRef ref) {
    final categories = ref.read(catalogProvider).categories;
    if (categories.isEmpty) return;
    int catId = categories.first.id;
    final skuCtrl = TextEditingController();
    final nameCtrl = TextEditingController();
    final priceCtrl = TextEditingController();

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Tambah Produk Baru'),
        content: SizedBox(
          width: 420,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                value: catId,
                decoration: const InputDecoration(labelText: 'Kategori'),
                items: categories.map((c) => DropdownMenuItem(value: c.id, child: Text(c.name))).toList(),
                onChanged: (v) {
                  if (v != null) catId = v;
                },
              ),
              const SizedBox(height: 10),
              TextField(controller: skuCtrl, decoration: const InputDecoration(labelText: 'SKU Produk')),
              const SizedBox(height: 10),
              TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Nama Produk')),
              const SizedBox(height: 10),
              TextField(
                controller: priceCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(labelText: 'Harga Jual (Rp)'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
          FilledButton(
            onPressed: () async {
              await ref.read(apiClientProvider).dio.post('/products', data: {
                'category_id': catId,
                'sku': skuCtrl.text.trim(),
                'name': nameCtrl.text.trim(),
                'selling_price': double.tryParse(priceCtrl.text) ?? 0,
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
