/// The signed-in shell: four tabs along the bottom, a sheet for everything else.
///
/// Four, because a bottom bar with six is a bar nobody can hit. Orders, invoices, products,
/// alerts and settings live behind "More", which is where a reader goes deliberately rather
/// than by accident.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../widgets/primitives.dart';
import 'analytics_screens.dart';
import 'assistant_screen.dart';
import 'cash_flow_screen.dart';
import 'customers_screen.dart';
import 'dashboard_screen.dart';
import 'dashboards_screen.dart';
import 'definitions_screen.dart';
import 'explorer_screen.dart';
import 'insights_screen.dart';
import 'outlook_screen.dart';
import 'exports_screen.dart';
import 'list_screens.dart';
import 'logistics_screens.dart';
import 'notifications_screen.dart';
import 'brands_screen.dart';
import 'budgets_screen.dart';
import 'decisions_screen.dart';
import 'what_if_screen.dart';
import 'concentration_screen.dart';
import 'reorder_screen.dart';
import 'reports_screen.dart';
import 'purchase_orders_screen.dart';
import 'search_screen.dart';
import 'settings_screen.dart';
import 'statistics_screen.dart';
import 'targets_screen.dart';
import 'subscriptions_screen.dart';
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

  /// Everything that is not one of the four tabs, grouped the way the web groups it.
  ///
  /// Twenty-one destinations in one unbroken list is a list nobody reads to the end of. They
  /// are the same three groups the web side navigation uses — Overview, Records, Tools — so a
  /// reader who has learned one client has learned the other, and the order inside each group
  /// matches too.
  void _openMore() {
    final strings = Strings.of(context);

    final groups = <(String, List<(IconData, String, String?, Widget Function())>)>[
      (
        'nav.groupAnalytics',
        [
          (
            Icons.space_dashboard_outlined,
            'nav.dashboards',
            'dashboard.view',
            () => DashboardsScreen(auth: widget.auth, filters: widget.filters),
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
          // Recurring revenue sits with the overview screens, as it does on the web, and
          // directly after sales: it answers the same question about a different book.
          (
            Icons.autorenew_rounded,
            'nav.subscriptions',
            'sales.view',
            () => SubscriptionsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.flag_outlined,
            'nav.insights',
            'dashboard.view',
            () => InsightsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.bookmark_border_rounded,
            'nav.decisions',
            'dashboard.view',
            () => DecisionsScreen(auth: widget.auth),
          ),
          (
            Icons.adjust_rounded,
            'nav.targets',
            'targets.view',
            () => TargetsScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      (
        // The screens that answer "what should I do" rather than "what happened". Kept apart
        // from the overview, as the web keeps them, because an owner reaches for them at a
        // different moment.
        'nav.groupPlanning',
        [
          (
            Icons.account_balance_wallet_rounded,
            'nav.cashFlow',
            'finance.view',
            () => CashFlowScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.account_balance_wallet_rounded,
            'nav.budgets',
            'targets.view',
            () => BudgetsScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.alt_route_rounded,
            'nav.whatIf',
            'finance.view',
            () => WhatIfScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.inventory_rounded,
            'nav.reorder',
            'inventory.view',
            () => ReorderScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.donut_large_rounded,
            'nav.abc',
            'dashboard.view',
            () => ConcentrationScreen(auth: widget.auth, filters: widget.filters),
          ),
        ],
      ),
      (
        'nav.groupRecords',
        [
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
            () => InvoicesScreen(auth: widget.auth, filters: widget.filters),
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
          // Beside products, because that is what a brand is a grouping of. The web keeps it
          // under administration for permission reasons; §46's exception is for sensitive
          // administration, and a brand is a fact about what the owner sells.
          (
            Icons.label_outline_rounded,
            'nav.brands',
            'products.manage_brands',
            () => BrandsScreen(auth: widget.auth),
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
        ],
      ),
      (
        'nav.groupTools',
        [
          // The assistant stays here as well as in every app bar: a reader looking for it in
          // a menu should find it where the web keeps it, not only where it follows them.
          (
            Icons.auto_awesome_outlined,
            'nav.assistant',
            'ai.use',
            () => AssistantScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.search_rounded,
            'nav.search',
            null,
            () => SearchScreen(auth: widget.auth, filters: widget.filters),
          ),
          (
            Icons.summarize_outlined,
            'nav.reports',
            // What the server gates the reports catalogue on. Offered on `dashboard.view`
            // the entry appeared for readers who met a 403 the moment they opened it.
            'reports.view',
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
        ],
      ),
    ];

    // A screen the role cannot open is absent rather than present and refused, and a group
    // left with nothing in it takes its heading with it — the web navigation does the same.
    bool allowed(String? permission) =>
        permission == null || (widget.auth.user?.can(permission) ?? false);

    final visible = [
      for (final (heading, entries) in groups)
        if (entries.any((entry) => allowed(entry.$3)))
          (
            heading,
            [
              for (final entry in entries)
                if (allowed(entry.$3)) entry,
            ],
          ),
    ];

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      // Twenty-one rows do not fit on a phone, so the sheet is draggable and scrolls inside
      // itself rather than clipping the last group off the bottom.
      isScrollControlled: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.75,
        minChildSize: 0.4,
        maxChildSize: 0.92,
        builder: (context, controller) => SafeArea(
          child: ListView(
            controller: controller,
            padding: const EdgeInsets.only(bottom: 8),
            children: [
              for (final (heading, entries) in visible) ...[
                Padding(
                  padding: const EdgeInsetsDirectional.fromSTEB(16, 14, 16, 4),
                  child: Text(
                    strings(heading),
                    style: Theme.of(context).textTheme.labelLarge
                        ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant),
                  ),
                ),
                for (final (icon, labelKey, _, builder) in entries)
                  ListTile(
                    // Tighter than a default list row. Twenty-one destinations at 71 points
                    // apiece is eight on a phone screen and a scroll for the rest; at 56 it
                    // is twelve, which is most of a group at a time. Still a 48-point tap.
                    dense: true,
                    visualDensity: VisualDensity.compact,
                    minLeadingWidth: 24,
                    leading: UprightIcon(icon, size: 22),
                    title: Text(strings(labelKey)),
                    onTap: () {
                      Navigator.of(sheetContext).pop();
                      Navigator.of(this.context)
                          .push(MaterialPageRoute<void>(builder: (_) => builder()));
                    },
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  /// How much larger than normal the reader has asked their text to be.
  static double _textScale(BuildContext context) => MediaQuery.textScalerOf(context).scale(12) / 12;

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
        // The bar is a fixed 80 high by default, and at the text sizes this product's
        // readers actually use that clipped the labels: "Dashboard" wrapped to a second line
        // and the second line was drawn below the bar, so the bottom of the app read as
        // broken. The height follows the reader's text instead, to a ceiling, because a bar
        // that keeps growing eventually eats the screen it is meant to navigate.
        height: 80 * _textScale(context).clamp(1.0, 1.8),
        selectedIndex: _index,
        onDestinationSelected: (index) => index == 4 ? _openMore() : setState(() => _index = index),
        destinations: [
          NavigationDestination(
            icon: const Icon(Icons.space_dashboard_outlined),
            selectedIcon: const Icon(Icons.space_dashboard_rounded),
            label: strings('nav.home'),
          ),
          NavigationDestination(
            // Upright: mirrored, a line that rises becomes a line that falls, over a tab
            // that opens charts still plotting time from left to right.
            icon: const UprightIcon(Icons.trending_up_outlined),
            selectedIcon: const UprightIcon(Icons.trending_up_rounded),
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
