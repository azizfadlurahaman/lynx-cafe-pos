import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:uuid/uuid.dart';
import '../../core/constants/api_config.dart';
import '../../core/theme/app_theme.dart';
import '../../data/models/cart_and_transaction_models.dart';
import '../../data/models/catalog_models.dart';
import '../../services/printer/esc_pos_builder.dart';
import '../../services/printer/printer_service.dart';
import '../../state/app_providers.dart';

class PosScreen extends ConsumerStatefulWidget {
  const PosScreen({super.key});

  @override
  ConsumerState<PosScreen> createState() => _PosScreenState();
}

class _PosScreenState extends ConsumerState<PosScreen> {
  int? _selectedCategoryId;
  String _searchQuery = '';
  bool _processing = false;

  @override
  Widget build(BuildContext context) {
    final catalog = ref.watch(catalogProvider);
    final cart = ref.watch(cartProvider);
    final syncState = ref.watch(connectivitySyncProvider);

    final filteredProducts = catalog.products.where((p) {
      if (!p.isActive) return false;
      if (_selectedCategoryId != null && p.categoryId != _selectedCategoryId) {
        return false;
      }
      if (_searchQuery.isNotEmpty) {
        final q = _searchQuery.toLowerCase();
        return p.name.toLowerCase().contains(q) || p.sku.toLowerCase().contains(q);
      }
      return true;
    }).toList();

    final isWide = MediaQuery.of(context).size.width >= 820;

    final catalogPanel = Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  decoration: const InputDecoration(
                    hintText: 'Cari menu kopi, makanan, atau SKU...',
                    prefixIcon: Icon(Icons.search),
                  ),
                  onChanged: (val) => setState(() => _searchQuery = val),
                ),
              ),
              const SizedBox(width: 10),
              IconButton.filledTonal(
                tooltip: 'Segarkan Katalog',
                onPressed: () => ref.read(catalogProvider.notifier).loadCatalog(),
                icon: const Icon(Icons.refresh),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 52,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: const Text('Semua Menu'),
                  selected: _selectedCategoryId == null,
                  onSelected: (_) => setState(() => _selectedCategoryId = null),
                ),
              ),
              ...catalog.categories.map((cat) => Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(cat.name),
                      selected: _selectedCategoryId == cat.id,
                      onSelected: (_) => setState(() => _selectedCategoryId = cat.id),
                    ),
                  )),
            ],
          ),
        ),
        if (!syncState.isOnline)
          Container(
            margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: AppTheme.accentAmber.withOpacity(0.15),
              borderRadius: BorderRadius.circular(10),
            ),
            child: const Row(
              children: [
                Icon(Icons.offline_bolt, color: AppTheme.accentAmber),
                SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Mode Offline Aktif: Transaksi Tunai disimpan aman di tablet dan otomatis sinkron saat internet pulih. Pembayaran QRIS dinonaktifkan sementara.',
                    style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                  ),
                ),
              ],
            ),
          ),
        Expanded(
          child: catalog.isLoading && catalog.products.isEmpty
              ? const Center(child: CircularProgressIndicator())
              : GridView.builder(
                  padding: const EdgeInsets.all(16),
                  gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: isWide ? 3 : 2,
                    crossAxisSpacing: 12,
                    mainAxisSpacing: 12,
                    childAspectRatio: 1.08,
                  ),
                  itemCount: filteredProducts.length,
                  itemBuilder: (ctx, idx) {
                    final product = filteredProducts[idx];
                    return _ProductCard(
                      product: product,
                      onTap: product.isAvailable
                          ? () => _onProductTapped(product)
                          : null,
                    );
                  },
                ),
        ),
      ],
    );

    final cartPanel = _CartPanel(
      tables: catalog.tables,
      processing: _processing,
      onCheckoutCash: () => _openCashPaymentDialog(cart),
      onCheckoutQris: () => _processQrisPayment(cart),
    );

    if (isWide) {
      return Row(
        children: [
          Expanded(flex: 3, child: catalogPanel),
          SizedBox(width: 390, child: cartPanel),
        ],
      );
    }

    return Column(
      children: [
        Expanded(flex: 3, child: catalogPanel),
        Expanded(flex: 2, child: cartPanel),
      ],
    );
  }

  void _onProductTapped(ProductModel product) {
    if (product.variants.isEmpty && product.addons.isEmpty) {
      ref.read(cartProvider.notifier).addItem(product: product);
      return;
    }

    ProductVariantModel? selectedVariant = product.variants.isNotEmpty
        ? product.variants.firstWhere((v) => v.isDefault, orElse: () => product.variants.first)
        : null;
    final selectedAddons = <ProductAddonOptionModel>{};
    final notesCtrl = TextEditingController();
    int qty = 1;

    showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: Text(product.name),
          content: SizedBox(
            width: 440,
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (product.variants.isNotEmpty) ...[
                    const Text('Pilih Varian', style: TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: product.variants.map((v) {
                        final selected = selectedVariant?.id == v.id;
                        return ChoiceChip(
                          label: Text(
                            v.priceAdjustment == 0
                                ? v.name
                                : '${v.name} (+${Formatters.rupiah(v.priceAdjustment)})',
                          ),
                          selected: selected,
                          onSelected: (_) => setModalState(() => selectedVariant = v),
                        );
                      }).toList(),
                    ),
                    const SizedBox(height: 14),
                  ],
                  ...product.addons.map((addonGroup) => Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(addonGroup.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                          const SizedBox(height: 6),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: addonGroup.options.map((opt) {
                              final checked = selectedAddons.contains(opt);
                              return FilterChip(
                                label: Text(opt.price > 0
                                    ? '${opt.name} (+${Formatters.rupiah(opt.price)})'
                                    : opt.name),
                                selected: checked,
                                onSelected: (val) => setModalState(() {
                                  if (val) {
                                    selectedAddons.add(opt);
                                  } else {
                                    selectedAddons.remove(opt);
                                  }
                                }),
                              );
                            }).toList(),
                          ),
                          const SizedBox(height: 12),
                        ],
                      )),
                  TextField(
                    controller: notesCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Catatan Item (opsional)',
                      hintText: 'Contoh: Es sedikit, tanpa gula',
                    ),
                  ),
                  const SizedBox(height: 14),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      IconButton.outlined(
                        onPressed: qty > 1 ? () => setModalState(() => qty--) : null,
                        icon: const Icon(Icons.remove),
                      ),
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 20),
                        child: Text('$qty', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                      ),
                      IconButton.outlined(
                        onPressed: () => setModalState(() => qty++),
                        icon: const Icon(Icons.add),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
            FilledButton(
              onPressed: () {
                ref.read(cartProvider.notifier).addItem(
                      product: product,
                      variant: selectedVariant,
                      addons: selectedAddons.toList(),
                      quantity: qty,
                      notes: notesCtrl.text,
                    );
                Navigator.pop(ctx);
              },
              child: const Text('Tambah ke Keranjang'),
            ),
          ],
        ),
      ),
    );
  }

  void _openCashPaymentDialog(CartState cart) {
    if (cart.orderType == 'dine_in' && cart.selectedTable == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pilih meja terlebih dahulu untuk pesanan Dine-in.')),
      );
      return;
    }

    final total = cart.totals.grandTotal;
    final receivedCtrl = TextEditingController(text: total.toStringAsFixed(0));

    showDialog(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          final received = double.tryParse(receivedCtrl.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
          final change = (received - total).clamp(0, double.infinity);

          return AlertDialog(
            title: const Text('Pembayaran Tunai'),
            content: SizedBox(
              width: 420,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Total Tagihan: ${Formatters.rupiah(total)}',
                      style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                  const SizedBox(height: 14),
                  TextField(
                    controller: receivedCtrl,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(
                      labelText: 'Uang Tunai Diterima (Rp)',
                      prefixText: 'Rp ',
                    ),
                    onChanged: (_) => setModalState(() {}),
                  ),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 8,
                    children: [total, 50000.0, 100000.0, 200000.0].map((preset) {
                      return ActionChip(
                        label: Text(preset == total ? 'Uang Pas' : Formatters.rupiah(preset)),
                        onPressed: () {
                          receivedCtrl.text = preset.toStringAsFixed(0);
                          setModalState(() {});
                        },
                      );
                    }).toList(),
                  ),
                  const SizedBox(height: 14),
                  Container(
                    padding: const EdgeInsets.all(14),
                    decoration: BoxDecoration(
                      color: AppTheme.emeraldSuccess.withOpacity(0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text('Kembalian', style: TextStyle(fontWeight: FontWeight.w700)),
                        Text(
                          Formatters.rupiah(change),
                          style: const TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                            color: AppTheme.emeraldSuccess,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
              FilledButton(
                onPressed: received >= total
                    ? () {
                        Navigator.pop(ctx);
                        _submitCashTransaction(cart, received);
                      }
                    : null,
                child: const Text('Selesaikan Transaksi'),
              ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _submitCashTransaction(CartState cart, double receivedAmount) async {
    setState(() => _processing = true);
    final clientUuid = const Uuid().v4();
    final settings = ref.read(appSettingsProvider);
    final auth = ref.read(authProvider);
    final totals = cart.totals;
    final now = DateTime.now();
    final changeAmount = (receivedAmount - totals.grandTotal).clamp(0.0, double.infinity);

    final apiPayload = {
      'client_uuid': clientUuid,
      'table_id': cart.selectedTable?.id,
      'order_type': cart.orderType,
      'customer_name': cart.customerName.isEmpty ? null : cart.customerName,
      'notes': cart.orderNotes.isEmpty ? null : cart.orderNotes,
      'discount_type': cart.discountType,
      'discount_value': cart.discountValue,
      'tax_rate': cart.taxRate,
      'payment_method': 'cash',
      'received_amount': receivedAmount,
      'transacted_at': now.toIso8601String(),
      'items': cart.items.map((i) => i.toApiItem()).toList(),
    };

    final localRecord = LocalTransactionRecord(
      clientUuid: clientUuid,
      deviceUuid: settings.deviceUuid,
      orderType: cart.orderType,
      tableId: cart.selectedTable?.id,
      tableNumber: cart.selectedTable?.tableNumber,
      customerName: cart.customerName,
      notes: cart.orderNotes,
      subtotal: totals.subtotal,
      discountType: cart.discountType,
      discountValue: cart.discountValue,
      discountAmount: totals.discountAmount,
      taxRate: cart.taxRate,
      taxAmount: totals.taxAmount,
      grandTotal: totals.grandTotal,
      paymentMethod: 'cash',
      paymentStatus: 'paid',
      receivedAmount: receivedAmount,
      changeAmount: changeAmount,
      syncStatus: 'pending',
      transactedAt: now,
      itemsSnapshot: cart.items.map((i) => i.toSnapshotJson()).toList(),
      apiPayload: apiPayload,
    );

    // Offline-First Rule: Always persist locally in SQLite BEFORE declaring success!
    final localDb = ref.read(localDbProvider);
    await localDb.saveOfflineTransaction(localRecord);

    String txNumber = 'OFF-${clientUuid.substring(0, 8).toUpperCase()}';
    bool syncedImmediately = false;

    if (ref.read(connectivitySyncProvider).isOnline) {
      try {
        final res = await ref.read(apiClientProvider).dio.post('/transactions', data: apiPayload);
        final tx = res.data['data']['transaction'] as Map<String, dynamic>;
        txNumber = tx['transaction_number'].toString();
        syncedImmediately = true;
        await localDb.markTransactionSynced(
          clientUuid: clientUuid,
          status: 'synced',
          serverTransactionNumber: txNumber,
          message: 'Tersimpan langsung ke server.',
        );
      } catch (_) {
        // Keep as pending in SQLite so SyncRepository uploads automatically later
      }
    }

    await ref.read(connectivitySyncProvider.notifier).refreshPendingCount();
    ref.read(cartProvider.notifier).clear();
    setState(() => _processing = false);

    if (!mounted) return;
    _showReceiptSuccessDialog(
      transactionNumber: txNumber,
      transactedAt: now,
      cashierName: auth.user?.name ?? 'Kasir',
      record: localRecord,
      isOfflinePending: !syncedImmediately,
    );
  }

  Future<void> _processQrisPayment(CartState cart) async {
    if (!ref.read(connectivitySyncProvider).isOnline) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Pembayaran QRIS membutuhkan koneksi internet aktif.'),
          backgroundColor: AppTheme.roseDanger,
        ),
      );
      return;
    }

    if (cart.orderType == 'dine_in' && cart.selectedTable == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pilih meja terlebih dahulu untuk pesanan Dine-in.')),
      );
      return;
    }

    setState(() => _processing = true);
    try {
      final res = await ref.read(apiClientProvider).dio.post('/transactions', data: {
        'client_uuid': const Uuid().v4(),
        'table_id': cart.selectedTable?.id,
        'order_type': cart.orderType,
        'customer_name': cart.customerName.isEmpty ? null : cart.customerName,
        'notes': cart.orderNotes.isEmpty ? null : cart.orderNotes,
        'discount_type': cart.discountType,
        'discount_value': cart.discountValue,
        'tax_rate': cart.taxRate,
        'payment_method': 'qris',
        'items': cart.items.map((i) => i.toApiItem()).toList(),
      });

      final data = res.data['data'] as Map<String, dynamic>;
      final tx = data['transaction'] as Map<String, dynamic>;
      final qris = data['qris'] as Map<String, dynamic>?;
      final payments = tx['payments'] as List<dynamic>;
      final paymentUuid = payments.first['payment_uuid'].toString();

      ref.read(cartProvider.notifier).clear();
      setState(() => _processing = false);

      if (!mounted) return;
      _showQrisMonitorDialog(
        transactionNumber: tx['transaction_number'].toString(),
        grandTotal: double.tryParse(tx['grand_total'].toString()) ?? 0,
        qrisString: qris?['qris_string']?.toString() ?? paymentUuid,
        paymentUuid: paymentUuid,
        mode: qris?['mode']?.toString() ?? 'sandbox',
      );
    } catch (e) {
      setState(() => _processing = false);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal membuat tagihan QRIS: $e')),
        );
      }
    }
  }

  void _showQrisMonitorDialog({
    required String transactionNumber,
    required double grandTotal,
    required String qrisString,
    required String paymentUuid,
    required String mode,
  }) {
    String status = 'pending';
    Timer? pollTimer;

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          pollTimer ??= Timer.periodic(const Duration(seconds: 3), (_) async {
            try {
              final res = await ref.read(apiClientProvider).dio.get('/public/payments/$paymentUuid/status');
              final newStatus = res.data['data']['status'].toString();
              if (ctx.mounted && newStatus != status) {
                setModalState(() => status = newStatus);
              }
              if (newStatus == 'paid' || newStatus == 'expired' || newStatus == 'failed') {
                pollTimer?.cancel();
              }
            } catch (_) {}
          });

          return AlertDialog(
            title: Text('QRIS Midtrans • $transactionNumber'),
            content: SizedBox(
              width: 380,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    Formatters.rupiah(grandTotal),
                    style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 12),
                  if (status == 'pending')
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: QrImageView(
                        data: qrisString,
                        version: QrVersions.auto,
                        size: 220,
                      ),
                    ),
                  const SizedBox(height: 12),
                  Chip(
                    label: Text('Status: ${status.toUpperCase()}'),
                    backgroundColor: status == 'paid'
                        ? AppTheme.emeraldSuccess.withOpacity(0.18)
                        : AppTheme.accentAmber.withOpacity(0.18),
                  ),
                  if (mode == 'sandbox_unconfigured' && status == 'pending') ...[
                    const SizedBox(height: 8),
                    const Text(
                      'Mode Sandbox (MIDTRANS_SERVER_KEY belum diisi): gunakan tombol uji webhook sandbox di bawah untuk menguji verifikasi server.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 11.5, color: Colors.grey),
                    ),
                    const SizedBox(height: 8),
                    OutlinedButton(
                      onPressed: () async {
                        await ref.read(apiClientProvider).dio.post(
                          '/public/payments/$paymentUuid/sandbox-simulate',
                          data: {'transaction_status': 'settlement'},
                        );
                      },
                      child: const Text('Uji Webhook Sandbox: Settlement'),
                    ),
                  ],
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () {
                  pollTimer?.cancel();
                  Navigator.pop(ctx);
                },
                child: Text(status == 'paid' ? 'Selesai' : 'Tutup'),
              ),
            ],
          );
        },
      ),
    ).then((_) => pollTimer?.cancel());
  }

  void _showReceiptSuccessDialog({
    required String transactionNumber,
    required DateTime transactedAt,
    required String cashierName,
    required LocalTransactionRecord record,
    required bool isOfflinePending,
  }) {
    final business = ref.read(authProvider).business;
    final printerCfg = ref.read(appSettingsProvider).printerConfig;
    final printerService = ref.read(printerServiceProvider);

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Row(
          children: [
            const Icon(Icons.check_circle, color: AppTheme.emeraldSuccess),
            const SizedBox(width: 8),
            Text('Transaksi Berhasil ($transactionNumber)'),
          ],
        ),
        content: SizedBox(
          width: 380,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Total: ${Formatters.rupiah(record.grandTotal)}',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              Text('Tunai: ${Formatters.rupiah(record.receivedAmount)}'),
              Text('Kembalian: ${Formatters.rupiah(record.changeAmount)}',
                  style: const TextStyle(color: AppTheme.emeraldSuccess, fontWeight: FontWeight.w700)),
              if (isOfflinePending) ...[
                const SizedBox(height: 10),
                const Text(
                  'Tersimpan lokal (Offline). Akan disinkronkan otomatis ke server.',
                  style: TextStyle(color: AppTheme.accentAmber, fontWeight: FontWeight.w600),
                ),
              ],
            ],
          ),
        ),
        actions: [
          OutlinedButton.icon(
            onPressed: () async {
              if (printerCfg.mode == PrinterConnectionMode.networkLan) {
                try {
                  final bytes = EscPosBuilder(paperWidth: printerCfg.paperWidth).buildReceipt(
                    cafeName: business?.cafeName ?? 'LYNX.id Cafe',
                    address: business?.address ?? '',
                    phone: business?.phone ?? '',
                    transactionNumber: transactionNumber,
                    transactedAt: transactedAt,
                    cashierName: cashierName,
                    orderType: record.orderType,
                    tableNumber: record.tableNumber,
                    items: record.itemsSnapshot,
                    subtotal: record.subtotal,
                    discountAmount: record.discountAmount,
                    taxAmount: record.taxAmount,
                    grandTotal: record.grandTotal,
                    paymentMethod: record.paymentMethod,
                    paymentStatus: record.paymentStatus,
                    receivedAmount: record.receivedAmount,
                    changeAmount: record.changeAmount,
                    isOfflinePending: isOfflinePending,
                  );
                  await printerService.printRawEscPosOverLan(
                    ip: printerCfg.lanIp,
                    port: printerCfg.lanPort,
                    bytes: bytes,
                  );
                  return;
                } catch (_) {
                  // Fallback to PDF/AirPrint if LAN printer unreachable
                }
              }

              await printerService.printReceiptPdf(
                width: printerCfg.paperWidth,
                cafeName: business?.cafeName ?? 'LYNX.id Cafe',
                address: business?.address ?? '',
                phone: business?.phone ?? '',
                transactionNumber: transactionNumber,
                transactedAt: transactedAt,
                cashierName: cashierName,
                orderType: record.orderType,
                tableNumber: record.tableNumber,
                items: record.itemsSnapshot,
                subtotal: record.subtotal,
                discountAmount: record.discountAmount,
                taxAmount: record.taxAmount,
                grandTotal: record.grandTotal,
                paymentMethod: record.paymentMethod,
                paymentStatus: record.paymentStatus,
                receivedAmount: record.receivedAmount,
                changeAmount: record.changeAmount,
              );
            },
            icon: const Icon(Icons.print),
            label: const Text('Cetak Struk'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Tutup'),
          ),
        ],
      ),
    );
  }
}

class _ProductCard extends StatelessWidget {
  final ProductModel product;
  final VoidCallback? onTap;

  const _ProductCard({required this.product, this.onTap});

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(
                      color: AppTheme.accentAmber.withOpacity(0.12),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(Icons.local_cafe_rounded, color: AppTheme.accentAmber),
                  ),
                  if (!product.isAvailable)
                    const Chip(
                      label: Text('Habis', style: TextStyle(fontSize: 11)),
                      backgroundColor: Color(0xFFFEE2E2),
                    ),
                ],
              ),
              const Spacer(),
              Text(
                product.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
              ),
              const SizedBox(height: 4),
              Text(
                Formatters.rupiah(product.sellingPrice),
                style: const TextStyle(
                  fontWeight: FontWeight.w800,
                  fontSize: 15,
                  color: AppTheme.accentAmber,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _CartPanel extends ConsumerWidget {
  final List<CafeTableModel> tables;
  final bool processing;
  final VoidCallback onCheckoutCash;
  final VoidCallback onCheckoutQris;

  const _CartPanel({
    required this.tables,
    required this.processing,
    required this.onCheckoutCash,
    required this.onCheckoutQris,
  });

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cart = ref.watch(cartProvider);
    final totals = cart.totals;

    return Container(
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.surface,
        border: Border(left: BorderSide(color: Theme.of(context).dividerColor)),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Keranjang Pesanan', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                    if (cart.items.isNotEmpty)
                      TextButton(
                        onPressed: () => ref.read(cartProvider.notifier).clear(),
                        child: const Text('Kosongkan'),
                      ),
                  ],
                ),
                const SizedBox(height: 8),
                SegmentedButton<String>(
                  segments: const [
                    ButtonSegment(value: 'dine_in', label: Text('Dine-in'), icon: Icon(Icons.restaurant)),
                    ButtonSegment(value: 'takeaway', label: Text('Takeaway'), icon: Icon(Icons.shopping_bag)),
                  ],
                  selected: {cart.orderType},
                  onSelectionChanged: (s) => ref.read(cartProvider.notifier).setOrderType(s.first),
                ),
                if (cart.orderType == 'dine_in') ...[
                  const SizedBox(height: 10),
                  DropdownButtonFormField<int>(
                    value: cart.selectedTable?.id,
                    decoration: const InputDecoration(
                      labelText: 'Pilih Meja',
                      isDense: true,
                    ),
                    items: tables
                        .map((t) => DropdownMenuItem(
                              value: t.id,
                              child: Text('${t.name} (${t.tableNumber}) - ${t.status}'),
                            ))
                        .toList(),
                    onChanged: (id) {
                      final table = tables
                          .cast<CafeTableModel?>()
                          .firstWhere((t) => t?.id == id, orElse: () => null);
                      ref.read(cartProvider.notifier).selectTable(table);
                    },
                  ),
                ],
              ],
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: cart.items.isEmpty
                ? const Center(child: Text('Pilih menu untuk mulai transaksi'))
                : ListView.separated(
                    padding: const EdgeInsets.all(12),
                    itemCount: cart.items.length,
                    separatorBuilder: (_, __) => const Divider(height: 14),
                    itemBuilder: (ctx, i) {
                      final item = cart.items[i];
                      return Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  item.variant != null
                                      ? '${item.product.name} (${item.variant!.name})'
                                      : item.product.name,
                                  style: const TextStyle(fontWeight: FontWeight.w700),
                                ),
                                if (item.addons.isNotEmpty)
                                  Text(
                                    '+ ${item.addons.map((a) => a.name).join(', ')}',
                                    style: const TextStyle(fontSize: 12, color: Colors.grey),
                                  ),
                                if (item.notes.isNotEmpty)
                                  Text(
                                    'Catatan: ${item.notes}',
                                    style: const TextStyle(fontSize: 12, color: AppTheme.accentAmber),
                                  ),
                                Text(Formatters.rupiah(item.lineSubtotal),
                                    style: const TextStyle(fontWeight: FontWeight.w700)),
                              ],
                            ),
                          ),
                          IconButton(
                            onPressed: () => ref
                                .read(cartProvider.notifier)
                                .updateQuantity(item.lineKey, item.quantity - 1),
                            icon: const Icon(Icons.remove_circle_outline),
                          ),
                          Text('${item.quantity}', style: const TextStyle(fontWeight: FontWeight.w800)),
                          IconButton(
                            onPressed: () => ref
                                .read(cartProvider.notifier)
                                .updateQuantity(item.lineKey, item.quantity + 1),
                            icon: const Icon(Icons.add_circle_outline),
                          ),
                        ],
                      );
                    },
                  ),
          ),
          const Divider(height: 1),
          Padding(
            padding: const EdgeInsets.all(14),
            child: Column(
              children: [
                _totalRow('Subtotal', Formatters.rupiah(totals.subtotal)),
                if (totals.discountAmount > 0)
                  _totalRow('Diskon', '-${Formatters.rupiah(totals.discountAmount)}'),
                _totalRow('Pajak (${cart.taxRate.toStringAsFixed(0)}%)', Formatters.rupiah(totals.taxAmount)),
                const SizedBox(height: 6),
                _totalRow('Grand Total', Formatters.rupiah(totals.grandTotal), bold: true),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: cart.items.isEmpty || processing ? null : onCheckoutQris,
                        icon: const Icon(Icons.qr_code_2),
                        label: const Text('QRIS'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      flex: 2,
                      child: FilledButton.icon(
                        onPressed: cart.items.isEmpty || processing ? null : onCheckoutCash,
                        icon: const Icon(Icons.payments),
                        label: const Text('Bayar Tunai'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _totalRow(String label, String value, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: TextStyle(fontWeight: bold ? FontWeight.w800 : FontWeight.w500, fontSize: bold ? 16 : 13.5)),
          Text(value, style: TextStyle(fontWeight: bold ? FontWeight.w800 : FontWeight.w600, fontSize: bold ? 17 : 13.5)),
        ],
      ),
    );
  }
}
