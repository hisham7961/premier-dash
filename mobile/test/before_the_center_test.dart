/// What the phone offered before the Legal & Compliance Center was built, it still offers, to
/// whoever was offered it then.
///
/// The list is the shell's as it stood at 6818316, the last commit before the center. It is written
/// out here because what is lost from today's menu is lost from whatever is read out of it.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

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

/// The tabs, which ask for no permission of their own: each says what its reader may not see.
const _tabs = ['DashboardScreen', 'SalesScreen', 'FinanceScreen', 'InventoryScreen'];

void main() {
  // Without the remarks, which stand between the parts of some rows.
  final shell = File('lib/ui/screens/shell_screen.dart')
      .readAsStringSync()
      .replaceAll(RegExp(r'/\*[\s\S]*?\*/|^\s*//.*$', multiLine: true), '');
  final row = RegExp(r"Icons\.\w+,\s*'([\w.]+)',\s*(?:'([\w.]+)'|null),\s*\(\)\s*=>\s*(\w+)\(");
  final now = {
    for (final found in row.allMatches(shell)) found.group(1)!: (found.group(2), found.group(3)!),
  };

  test('every row of the menu is there, for the same readers, and opens the same screen', () {
    expect(_rows, hasLength(32));
    expect({
      for (final name in _rows.keys)
        if (now.containsKey(name)) name: now[name],
    }, _rows);
  });

  test('the four tabs are the same, in the same order', () {
    final pages = shell.substring(shell.indexOf('final pages = ['));
    final tabs = RegExp(r'(\w+Screen)\(').allMatches(pages.substring(0, pages.indexOf('];')));

    expect([for (final tab in tabs) tab.group(1)], _tabs);
  });
}
