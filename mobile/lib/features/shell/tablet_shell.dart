import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/theme/app_theme.dart';
import '../../state/app_providers.dart';
import '../dashboard/dashboard_screen.dart';
import '../inventory/inventory_screen.dart';
import '../kitchen/kitchen_display_screen.dart';
import '../management/products_categories_screen.dart';
import '../pos/pos_screen.dart';
import '../reports/reports_screen.dart';
import '../settings/printer_settings_screen.dart';
import '../tables/tables_screen.dart';

class _NavItem {
  final String key;
  final String label;
  final IconData icon;
  final Widget screen;
  final bool Function(dynamic user) isVisible;

  const _NavItem({
    required this.key,
    required this.label,
    required this.icon,
    required this.screen,
    required this.isVisible,
  });
}

class TabletShell extends ConsumerStatefulWidget {
  const TabletShell({super.key});

  @override
  ConsumerState<TabletShell> createState() => _TabletShellState();
}

class _TabletShellState extends ConsumerState<TabletShell> {
  int _selectedIndex = 0;

  @override
  void initState() {
    super.initState();
    Future.microtask(() => ref.read(catalogProvider.notifier).loadCatalog());
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final syncState = ref.watch(connectivitySyncProvider);
    final settings = ref.watch(appSettingsProvider);
    final user = auth.user!;

    // Keep Reverb listener active across authenticated session
    ref.watch(realtimeEventStreamProvider);

    final navItems = <_NavItem>[
      _NavItem(
        key: 'dashboard',
        label: 'Dashboard',
        icon: Icons.dashboard_rounded,
        screen: DashboardScreen(onNavigateKey: (key) => _navigateByKey(key, user)),
        isVisible: (u) => u.hasPermission('dashboard.view'),
      ),
      _NavItem(
        key: 'pos',
        label: 'Kasir POS',
        icon: Icons.point_of_sale_rounded,
        screen: const PosScreen(),
        isVisible: (u) => u.hasPermission('pos.operate'),
      ),
      _NavItem(
        key: 'kds',
        label: 'Dapur (KDS)',
        icon: Icons.soup_kitchen_rounded,
        screen: const KitchenDisplayScreen(),
        isVisible: (u) => u.hasPermission('kitchen.operate'),
      ),
      _NavItem(
        key: 'tables',
        label: 'Meja & QR',
        icon: Icons.table_restaurant_rounded,
        screen: const TablesScreen(),
        isVisible: (u) => u.hasPermission('tables.manage'),
      ),
      _NavItem(
        key: 'catalog',
        label: 'Menu',
        icon: Icons.coffee_rounded,
        screen: const ProductsCategoriesScreen(),
        isVisible: (u) => u.hasPermission('products.manage'),
      ),
      _NavItem(
        key: 'inventory',
        label: 'Inventori',
        icon: Icons.inventory_2_rounded,
        screen: const InventoryScreen(),
        isVisible: (u) => u.hasPermission('inventory.manage'),
      ),
      _NavItem(
        key: 'reports',
        label: 'Laporan',
        icon: Icons.analytics_rounded,
        screen: const ReportsScreen(),
        isVisible: (u) => u.hasPermission('reports.view') || u.hasPermission('orders.manage'),
      ),
      _NavItem(
        key: 'settings',
        label: 'Pengaturan',
        icon: Icons.print_rounded,
        screen: const PrinterSettingsScreen(),
        isVisible: (_) => true,
      ),
    ].where((item) => item.isVisible(user)).toList();

    final safeIndex = _selectedIndex.clamp(0, navItems.length - 1);
    final isLandscape = MediaQuery.of(context).size.width >= 840;

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            const Icon(Icons.local_cafe_rounded, color: AppTheme.accentAmber),
            const SizedBox(width: 10),
            Text(
              auth.business?.cafeName ?? 'LYNX.id Cafe POS',
              style: const TextStyle(fontWeight: FontWeight.w800),
            ),
          ],
        ),
        actions: [
          _StatusChip(
            icon: syncState.isOnline ? Icons.wifi_rounded : Icons.wifi_off_rounded,
            label: syncState.isOnline ? 'Online' : 'Offline',
            color: syncState.isOnline ? AppTheme.emeraldSuccess : AppTheme.roseDanger,
            onTap: () => ref.read(connectivitySyncProvider.notifier).checkNow(),
          ),
          const SizedBox(width: 8),
          _StatusChip(
            icon: syncState.isSyncing ? Icons.sync_rounded : Icons.cloud_upload_outlined,
            label: syncState.isSyncing
                ? 'Sinkronisasi...'
                : 'Tertunda: ${syncState.pendingCount}',
            color: syncState.pendingCount > 0 ? AppTheme.accentAmber : AppTheme.skyInfo,
            onTap: () async {
              final summary = await ref.read(connectivitySyncProvider.notifier).syncNow(manual: true);
              if (context.mounted && summary != null) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(summary.message)),
                );
              }
            },
          ),
          const SizedBox(width: 8),
          IconButton(
            tooltip: 'Ganti Tema Terang/Gelap',
            onPressed: () => ref.read(appSettingsProvider.notifier).toggleTheme(),
            icon: Icon(
              settings.themeMode == ThemeMode.dark ? Icons.light_mode : Icons.dark_mode,
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Chip(
              avatar: const Icon(Icons.person, size: 18),
              label: Text('${user.name} (${user.roles.join(', ')})'),
            ),
          ),
          IconButton(
            tooltip: 'Keluar',
            onPressed: () => ref.read(authProvider.notifier).logout(),
            icon: const Icon(Icons.logout_rounded),
          ),
          const SizedBox(width: 8),
        ],
      ),
      body: Row(
        children: [
          if (isLandscape)
            NavigationRail(
              selectedIndex: safeIndex,
              onDestinationSelected: (idx) => setState(() => _selectedIndex = idx),
              labelType: NavigationRailLabelType.all,
              destinations: navItems
                  .map((n) => NavigationRailDestination(
                        icon: Icon(n.icon),
                        label: Text(n.label),
                      ))
                  .toList(),
            ),
          Expanded(child: navItems[safeIndex].screen),
        ],
      ),
      bottomNavigationBar: isLandscape
          ? null
          : NavigationBar(
              selectedIndex: safeIndex.clamp(0, navItems.length > 5 ? 4 : navItems.length - 1),
              onDestinationSelected: (idx) => setState(() => _selectedIndex = idx),
              destinations: navItems
                  .take(5)
                  .map((n) => NavigationDestination(
                        icon: Icon(n.icon),
                        label: n.label,
                      ))
                  .toList(),
            ),
    );
  }

  void _navigateByKey(String key, dynamic user) {
    final visibleKeys = ['dashboard', 'pos', 'kds', 'tables', 'catalog', 'inventory', 'reports', 'settings'];
    final idx = visibleKeys.indexOf(key);
    if (idx >= 0) {
      setState(() => _selectedIndex = idx);
    }
  }
}

class _StatusChip extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;

  const _StatusChip({
    required this.icon,
    required this.label,
    required this.color,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(20),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        decoration: BoxDecoration(
          color: color.withOpacity(0.14),
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: color.withOpacity(0.45)),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 16, color: color),
            const SizedBox(width: 6),
            Text(
              label,
              style: TextStyle(color: color, fontWeight: FontWeight.w700, fontSize: 13),
            ),
          ],
        ),
      ),
    );
  }
}
