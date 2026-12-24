/// What the phone offered before the Legal & Compliance Center was built, it still offers, to
/// whoever was offered it then.
///
/// The list is the shell's as it stood at 6818316, the last commit before the center. It is written
/// out here because what is lost from today's menu is lost from whatever is read out of it.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'reader_pages.dart';

/// Each row of the menu: its name, the permission that offers it, and what it opens.
const _rows = <String, (String?, String)>{
  'nav.dashboards': ('dashboard.view', 'DashboardsScreen'),
  'nav.statistics': ('dashboard.view', 'StatisticsScreen'),
  'nav.explorer': ('dashboard.view', 'ExplorerScreen'),
  'nav.outlook': ('dashboard.view', 'OutlookScreen'),
  'nav.subscriptions': ('sales.view', 'SubscriptionsScreen'),
  'nav.insights': ('dashboard.view', 'InsightsScreen'),
  'nav.decisions': ('dashboard.view', 'DecisionsScreen'),
  'nav.targets': ('targets.view', 'TargetsScreen'),
  'nav.cashFlow': ('finance.view', 'CashFlowScreen'),
  'nav.budgets': ('targets.view', 'BudgetsScreen'),
  'nav.whatIf': ('finance.view', 'WhatIfScreen'),
  'nav.reorder': ('inventory.view', 'ReorderScreen'),
  'nav.abc': ('dashboard.view', 'ConcentrationScreen'),
  'nav.orders': ('sales.view', 'OrdersScreen'),
  'nav.customers': ('sales.view_customers', 'CustomersScreen'),
  'nav.purchases': ('purchases.view', 'PurchaseOrdersScreen'),
  'nav.suppliers': ('purchases.view', 'SuppliersScreen'),
  'nav.invoices': ('finance.view', 'InvoicesScreen'),
  'nav.payments': ('finance.view', 'PaymentsScreen'),
  'nav.products': ('products.view', 'ProductsScreen'),
  'nav.brands': ('products.manage_brands', 'BrandsScreen'),
  'nav.stock': ('inventory.view', 'StockScreen'),
  'nav.deliveries': ('inventory.view', 'DeliveriesScreen'),
  'nav.assistant': ('ai.use', 'AssistantScreen'),
  'nav.search': (null, 'SearchScreen'),
  'nav.reports': ('reports.view', 'ReportsScreen'),
  'nav.exports': ('reports.export', 'ExportsScreen'),
  'nav.notifications': (null, 'NotificationsScreen'),
  'nav.definitions': (null, 'DefinitionsScreen'),
  'nav.dataQuality': ('admin.view_sync_health', 'DataQualityScreen'),
  'nav.odooAccounts': ('admin.manage_odoo', 'OdooAccountsScreen'),
  'app.settings': (null, 'SettingsScreen'),
};

/// The tabs: the name of each, the permission that offers it, and what it opens. The first is the
/// dashboard for whoever may read one, and for somebody else the page that is theirs.
const _tabs = <(String?, String, String)>[
  (null, 'nav.home', 'home'),
  ('sales.view', 'nav.sales', 'SalesScreen'),
  ('finance.view', 'nav.finance', 'FinanceScreen'),
  ('inventory.view', 'nav.inventory', 'InventoryScreen'),
];

/// What a page asks for since, beside what it asked for then: what the server asked all along for the
/// address the page reads, and what the owner decided since. Somebody with the role of then has both.
const _askedSince = <String, List<String>>{
  'nav.outlook': ['dashboard.view_forecasts'],
  'nav.subscriptions': ['dashboard.view', 'sales.view_subscriptions'],
  'nav.cashFlow': ['dashboard.view'],
  'nav.whatIf': ['dashboard.view', 'finance.view_simulations'],
  'nav.reorder': ['dashboard.view'],
  'nav.brands': ['admin.view'],
  'nav.dataQuality': ['admin.view'],
  'nav.odooAccounts': ['admin.view'],
};

/// The payments of customers and those to suppliers are asked for apart, and the page takes one of them.
const _oneOfSince = <String, List<String>>{
  'nav.payments': ['finance.view_receivables', 'finance.view_payables'],
};

void main() {
  // Without the remarks, which stand between the parts of some rows.
  final shell = File('lib/ui/screens/shell_screen.dart')
      .readAsStringSync()
      .replaceAll(RegExp(r'/\*[\s\S]*?\*/|^\s*//.*$', multiLine: true), '');
  final row = RegExp(r"Icons\.\w+,\s*'([\w.]+)',\s*(?:'([\w.-]+)'|null),\s*\(\)\s*=>\s*(\w+)\(");
  final now = {
    for (final found in row.allMatches(shell)) found.group(1)!: (found.group(2), found.group(3)!),
  };

  test('every row of the menu is there, for the same readers, and opens the same screen', () {
    expect(_rows, hasLength(32));
    expect(now.keys, containsAll(_rows.keys));
    for (final MapEntry(key: name, value: (asked, screen)) in _rows.entries) {
      final (page, opens) = now[name]!;
      expect(opens, screen, reason: name);
      // The search is no page of the table: everybody has it.
      expect(page == null, name == 'nav.search', reason: name);
      if (page == null) continue;
      expect(serverPages, contains(page), reason: name);
      expect({...asksOf(page)}, {?asked, ...?_askedSince[name]}, reason: name);
      expect(serverPages[page]!['any'], _oneOfSince[name], reason: name);
    }
  });

  /// What stands between two pieces of the shell, both of which have to be there.
  String between(String from, String to) {
    final start = shell.indexOf(from);
    expect(start, isNot(-1), reason: 'the shell has no "$from" any more');
    final end = shell.indexOf(to, start);
    expect(end, isNot(-1), reason: 'nothing ends "$from"');

    return shell.substring(start, end);
  }

  test('the four tabs are the same, for the same readers, in the same order', () {
    final offered = RegExp(
      r"if \((?:_isOpen\('([\w.]+)'\)|_home\(\) case final Widget home)\)\s*\(\s*'([\w.]+)',\s*(\w+)",
    ).allMatches(between('final tabs = <', '\n    ];'));

    expect([
      for (final tab in offered)
        (tab.group(1) == null ? null : asksOf(tab.group(1)!).single, tab.group(2)!, tab.group(3)!),
    ], _tabs);
  });

  test('the first tab is the dashboard, unless this reader may not read one', () {
    final home = between('Widget? _home() {', '\n  }');

    expect(home, contains("if (!_isOpen('dashboard')) {"));
    expect(home, endsWith('return DashboardScreen(auth: widget.auth, filters: widget.filters);'));
  });
}
