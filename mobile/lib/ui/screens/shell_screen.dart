/// The signed-in shell: four tabs along the bottom, a sheet for everything else.
///
/// Four, because a bottom bar with six is a bar nobody can hit. Orders, invoices, products,
/// alerts and settings live behind "More", which is where a reader goes deliberately rather
/// than by accident.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import 'analytics_screens.dart';
import 'assistant_screen.dart';
import 'customers_screen.dart';
import 'dashboard_screen.dart';
import 'definitions_screen.dart';
import 'explorer_screen.dart';
import 'insights_screen.dart';
import 'outlook_screen.dart';
import 'exports_screen.dart';
import 'list_screens.dart';
import 'logistics_screens.dart';
import 'notifications_screen.dart';
import 'reports_screen.dart';
import 'purchase_orders_screen.dart';
import 'search_screen.dart';
import 'settings_screen.dart';
import 'statistics_screen.dart';
import 'targets_screen.dart';
import 'suppliers_screen.dart';

class ShellScreen extends StatefulWidget {
  const ShellScreen({super.key, required this.auth, required this.filters, required this.settings});

  final AuthController auth;
  final FiltersController filters;
  final SettingsController settings;

  @override
  State<ShellScreen> createState() => _ShellScreenState();
}

class _ShellScreenState extends State<ShellScreen> {
  int _index = 0;

  @override
  void initState() {
    super.initState();
    _loadCompanies();
  }

  /// The company list drives the filter sheet. It is fetched once and failure is not fatal —
  /// a missing list means "all companies", which is what an empty filter already sends.
  Future<void> _loadCompanies() async {
    try {
      final companies = await widget.auth.analytics.companies();
      if (!mounted) return;
      widget.filters.setAvailable(companies);
    } catch (_) {
      // Left empty on purpose.
    }
  }

  void _openMore() {
    final strings = Strings.of(context);

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final (icon, labelKey, permission, builder)
                in <(IconData, String, String?, Widget Function())>[
                  (
                    Icons.search_rounded,
                    'nav.search',
                    null,
                    () => SearchScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.query_stats_rounded,
                    'nav.statistics',
                    'dashboard.view',
                    () => StatisticsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.insights_outlined,
                    'nav.explorer',
                    'dashboard.view',
                    () => ExplorerScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.trending_up_rounded,
                    'nav.outlook',
                    'dashboard.view',
                    () => OutlookScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.adjust_rounded,
                    'nav.targets',
                    'targets.view',
                    () => TargetsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.flag_outlined,
                    'nav.insights',
                    'dashboard.view',
                    () => InsightsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.chat_bubble_outline_rounded,
                    'nav.assistant',
                    'ai.use',
                    () => AssistantScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.receipt_long_outlined,
                    'nav.orders',
                    'sales.view',
                    () => OrdersScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.people_alt_outlined,
                    'nav.customers',
                    'sales.view_customers',
                    () => CustomersScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.shopping_cart_outlined,
                    'nav.purchases',
                    'purchases.view',
                    () => PurchaseOrdersScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.local_shipping_outlined,
                    'nav.suppliers',
                    'purchases.view',
                    () => SuppliersScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.request_quote_outlined,
                    'nav.invoices',
                    'finance.view',
                    () => InvoicesScreen(auth: widget.auth),
                  ),
                  (
                    Icons.account_balance_wallet_outlined,
                    'nav.payments',
                    'finance.view',
                    () => PaymentsScreen(auth: widget.auth),
                  ),
                  (
                    Icons.inventory_2_outlined,
                    'nav.products',
                    'products.view',
                    () => ProductsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.warehouse_outlined,
                    'nav.stock',
                    'inventory.view',
                    () => StockScreen(auth: widget.auth),
                  ),
                  (
                    Icons.local_shipping_rounded,
                    'nav.deliveries',
                    'inventory.view',
                    () => DeliveriesScreen(auth: widget.auth),
                  ),
                  (
                    Icons.summarize_outlined,
                    'nav.reports',
                    'dashboard.view',
                    () => ReportsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.folder_zip_outlined,
                    'nav.exports',
                    'reports.export',
                    () => ExportsScreen(auth: widget.auth, filters: widget.filters),
                  ),
                  (
                    Icons.notifications_none_rounded,
                    'nav.notifications',
                    null,
                    () => NotificationsScreen(auth: widget.auth),
                  ),
                  (
                    Icons.functions_rounded,
                    'nav.definitions',
                    null,
                    () => DefinitionsScreen(auth: widget.auth),
                  ),
                  (
                    Icons.settings_outlined,
                    'app.settings',
                    null,
                    () => SettingsScreen(auth: widget.auth, settings: widget.settings),
                  ),
                ])
              // A screen the role cannot open is absent rather than present and refused:
              // the web navigation already works this way.
              if (permission == null || (widget.auth.user?.can(permission) ?? false))
                ListTile(
                  leading: Icon(icon),
                  title: Text(strings(labelKey)),
                  onTap: () {
                    Navigator.of(sheetContext).pop();
                    Navigator.of(context).push(MaterialPageRoute(builder: (_) => builder()));
                  },
                ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final pages = [
      DashboardScreen(auth: widget.auth, filters: widget.filters),
      SalesScreen(auth: widget.auth, filters: widget.filters),
      FinanceScreen(auth: widget.auth, filters: widget.filters),
      InventoryScreen(auth: widget.auth, filters: widget.filters),
    ];

    return Scaffold(
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (index) => index == 4 ? _openMore() : setState(() => _index = index),
        destinations: [
          NavigationDestination(
            icon: const Icon(Icons.space_dashboard_outlined),
            selectedIcon: const Icon(Icons.space_dashboard_rounded),
            label: strings('nav.dashboard'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.trending_up_outlined),
            selectedIcon: const Icon(Icons.trending_up_rounded),
            label: strings('nav.sales'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.account_balance_outlined),
            selectedIcon: const Icon(Icons.account_balance_rounded),
            label: strings('nav.finance'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.inventory_outlined),
            selectedIcon: const Icon(Icons.inventory_rounded),
            label: strings('nav.inventory'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.more_horiz_rounded),
            label: strings('nav.more'),
          ),
        ],
      ),
    );
  }
}
