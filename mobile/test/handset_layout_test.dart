/// Every screen on the handset, laid out on a real phone.
///
/// The rest of this suite opens a screen on a tall synthetic viewport and asks what it SAID.
/// This file asks whether it FITS: 390×844, real fonts, Arabic and English, light and dark, at
/// the default text size and at one and a half times it — which is the size a good many of
/// this app's readers actually use.
///
/// A Flutter overflow is a thrown exception rather than a quietly clipped pixel, so the whole
/// assertion is that nothing was thrown. That makes this the cheapest honest answer to "has it
/// been looked at": a card that cannot hold a Kuwaiti dinar at 1.5× in Arabic fails here,
/// loudly, rather than on somebody's phone. A clipped figure is not a smaller figure — it is a
/// different one — which is why this is a test and not a style note.
///
/// Every screen is answered from the captured fixtures, so what is laid out is the real shape
/// of a real answer. A path with no fixture answers empty, which lays out that screen's empty
/// state instead: also worth knowing fits.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Tile;
import 'package:premier_dashboard/ui/screens/brands_screen.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/budgets_screen.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/concentration_screen.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
import 'package:premier_dashboard/ui/screens/data_quality_screen.dart';
import 'package:premier_dashboard/ui/screens/odoo_accounts_screen.dart';
import 'package:premier_dashboard/ui/screens/decisions_screen.dart';
import 'package:premier_dashboard/ui/screens/definitions_screen.dart';
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/exports_screen.dart';
import 'package:premier_dashboard/ui/screens/insights_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/screens/notifications_screen.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/reorder_screen.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/settings_screen.dart';
import 'package:premier_dashboard/ui/screens/statistics_screen.dart';
import 'package:premier_dashboard/ui/screens/subscriptions_screen.dart';
import 'package:premier_dashboard/ui/screens/suppliers_screen.dart';
import 'package:premier_dashboard/ui/screens/targets_screen.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';
import 'layout_fit.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

bool _exists(String name) => File('../tools/screens/fixtures/$name.json').existsSync();

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// Answers every screen on this list from the captured fixtures, so the layout is tested
/// against the real shapes rather than against something invented to fit.
class _FixtureClient extends http.BaseClient {
  /// The same mapping the web screenshot harness uses, kept to the paths the handset asks.
  static const _byPath = {
    '/auth/me': 'me',
    '/auth/sessions': 'sessions',
    '/auth/devices': 'devices',
    '/companies': 'companies',
    '/dashboard': 'dashboard',
    '/sales': 'sales',
    '/finance': 'finance',
    '/inventory': 'inventory',
    '/inventory/balances': 'inventory-balances',
    '/inventory/lots': 'inventory-lots',
    '/inventory/warehouses': 'inventory-warehouses',
    '/statistics': 'statistics',
    '/statistics/explore': 'explore',
    '/analytics/metrics': 'analytics-metrics',
    '/analytics/dimensions': 'analytics-dimensions',
    '/analytics/forecast': 'analytics-forecast',
    '/analytics/daily': 'analytics-daily',
    '/analytics/ranking': 'analytics-ranking',
    '/budgets': 'budgets',
    '/analytics/cash-flow': 'cash-flow',
    '/analytics/cash-flow/assumptions': 'cash-flow-assumptions',
    '/analytics/abc': 'abc',
    '/analytics/abc/options': 'abc-options',
    '/analytics/reorder': 'reorder',
    '/analytics/what-if/levers': 'what-if-levers',
    '/insights': 'insights-decided-en',
    '/insights/decisions': 'insight-decisions',
    '/analytics/subscriptions/movement': 'subscriptions-movement-observed',
    '/analytics/subscriptions/series': 'subscriptions-series-observed',
    '/analytics/subscriptions/renewals': 'subscriptions-renewals-observed',
    '/analytics/subscriptions/cohorts': 'subscriptions-cohorts-observed',
    '/analytics/subscriptions/coverage': 'subscriptions-coverage-observed',
    '/orders': 'orders',
    '/customers': 'customers',
    '/customers/segments': 'customer-segments',
    '/customers/payment-behaviour': 'payment-behaviour',
    '/purchase-orders': 'purchase-orders',
    '/suppliers': 'suppliers',
    '/invoices': 'invoices',
    '/payments': 'payments',
    '/products': 'products',
    '/admin/brands': 'admin-brands',
    '/deliveries': 'deliveries',
    '/dashboards': 'dashboards',
    '/dashboards/catalogue': 'dashboard-catalogue',
    '/ai/status': 'ai-status-en',
    '/ai/conversations': 'ai-conversations-en',
    '/ai/capabilities': 'ai-capabilities',
    '/search': 'search',
    '/reports': 'reports',
    '/reports/saved': 'reports-saved',
    '/reports/schedules': 'reports-schedules',
    '/targets': 'targets',
    '/exports': 'exports',
    '/notifications': 'notifications',
    '/notifications/rules': 'notification-rules',
    '/kpis/definitions': 'definitions',
    '/admin/data-quality': 'data-quality',
    '/saved-analyses': 'saved-analyses',
  };

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path == '/analytics/what-if') {
      return _reply(request, _fixture('what-if'));
    }

    final name = _byPath[path];
    final body = name != null && _exists(name)
        ? _fixture(name)
        : {'data': <dynamic>[], 'meta': <String, dynamic>{}};

    return _reply(request, body);
  }

  http.StreamedResponse _reply(http.BaseRequest request, Map<String, dynamic> body) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        200,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  // Real glyphs: the runner's fallback font is fixed-width boxes, which both invents
  // overflows that nobody would see and hides the ones a reader would.
  setUpAll(loadTestFonts);

  late AuthController auth;
  late FiltersController filters;
  late SettingsController settings;

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'ar',
    });

    auth = AuthController(store: _FakeStore(), httpClient: _FixtureClient());
    filters = FiltersController();
    settings = SettingsController();
    await auth.bootstrap(biometricRequired: false);
  });

  /// Every destination the shell offers, built fresh for each case. The four tabs first,
  /// then the groups in the order a reader meets them.
  Map<String, Widget Function()> screens() => {
    'Home': () => DashboardScreen(auth: auth, filters: filters),
    'Sales': () => SalesScreen(auth: auth, filters: filters),
    'Finance': () => FinanceScreen(auth: auth, filters: filters),
    'Inventory': () => InventoryScreen(auth: auth, filters: filters),
    'Dashboards': () => DashboardsScreen(auth: auth, filters: filters),
    'Statistics': () => StatisticsScreen(auth: auth, filters: filters),
    'Explorer': () => ExplorerScreen(auth: auth, filters: filters),
    'Outlook': () => OutlookScreen(auth: auth, filters: filters),
    'Subscriptions': () => SubscriptionsScreen(auth: auth, filters: filters),
    'Insights': () => InsightsScreen(auth: auth, filters: filters),
    'My decisions': () => DecisionsScreen(auth: auth, today: DateTime(2026, 12, 18)),
    'Targets': () => TargetsScreen(auth: auth, filters: filters),
    'Cash flow': () => CashFlowScreen(auth: auth, filters: filters),
    'Budgets': () => BudgetsScreen(auth: auth, filters: filters),
    'What if': () => WhatIfScreen(auth: auth, filters: filters),
    'Reorder': () => ReorderScreen(auth: auth, filters: filters),
    'Concentration': () => ConcentrationScreen(auth: auth, filters: filters),
    'Orders': () => OrdersScreen(auth: auth, filters: filters),
    'Customers': () => CustomersScreen(auth: auth, filters: filters),
    'Purchases': () => PurchaseOrdersScreen(auth: auth, filters: filters),
    'Suppliers': () => SuppliersScreen(auth: auth, filters: filters),
    'Invoices': () => InvoicesScreen(auth: auth, filters: filters),
    'Payments': () => PaymentsScreen(auth: auth),
    'Products': () => ProductsScreen(auth: auth, filters: filters),
    'Brands': () => BrandsScreen(auth: auth),
    'Stock': () => StockScreen(auth: auth),
    'Deliveries': () => DeliveriesScreen(auth: auth),
    'Assistant': () => AssistantScreen(auth: auth, filters: filters),
    'Search': () => SearchScreen(auth: auth, filters: filters),
    'Reports': () => ReportsScreen(auth: auth, filters: filters),
    'Exports': () => ExportsScreen(auth: auth, filters: filters),
    'Alerts': () => NotificationsScreen(auth: auth),
    'Definitions': () => DefinitionsScreen(auth: auth),
    'Data quality': () => DataQualityScreen(auth: auth, filters: filters),
    'Odoo accounts': () => OdooAccountsScreen(auth: auth),
    'Settings': () => SettingsScreen(auth: auth, settings: settings),
  };

  Future<void> show(
    WidgetTester tester,
    Widget home, {
    required String locale,
    required bool dark,
    required double textScale,
  }) async {
    // A 6.1-inch handset, which is the phone this is read on between meetings.
    tester.view.physicalSize = const Size(1170, 2532);
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        theme: dark ? AppTheme.dark() : AppTheme.light(),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
          child: child!,
        ),
        home: home,
      ),
    );

    // Long enough for the fetch, the skeleton, the reveal and the settle.
    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  // Every combination of the two languages, the two themes and the two text sizes. The list was
  // five of the eight for a while, and the three it left out were the three that read as covered:
  // English dark at either size, and Arabic light at 1.5x. A gap in a layout check is invisible
  // precisely because the cases that do run all pass, so the cross product is written out in full.
  for (final (locale, dark, textScale) in const [
    ('en', false, 1.0),
    ('en', true, 1.0),
    ('ar', false, 1.0),
    ('ar', true, 1.0),
    ('en', false, 1.5),
    ('en', true, 1.5),
    ('ar', false, 1.5),
    ('ar', true, 1.5),
  ]) {
    final where = '$locale, ${dark ? 'dark' : 'light'}, ${textScale}x';

    for (final entry in screens().entries) {
      testWidgets('${entry.key} fits a phone ($where)', (tester) async {
        await show(tester, entry.value(), locale: locale, dark: dark, textScale: textScale);

        // An overflow throws rather than clips, so this is the assertion that the card, the
        // chip row and the figure all fit at this size in this language.
        expect(tester.takeException(), isNull, reason: '${entry.key} does not fit at $where');
      });
    }
  }

  // ── The names the low-stock card exists to say ───────────────────────────────────────
  //
  // Every product name in that card was clipped: one line held about 200 points on a
  // 390-point handset and the names need 380 to 490. The name is how the reader knows which
  // product is short, so losing its tail loses the row's whole point — and it was lost
  // silently, because `TextOverflow.ellipsis` throws nothing and the only test looking at
  // this screen asserted `takeException() == null`, which is true of a clipped label.
  //
  // Scoped to this card rather than asserted over every screen: a search hint and a metric
  // tile's label ellipsise on purpose, and holding the whole app to zero clipping is a
  // different and much larger task than this finding. What is measured here is the one place
  // where the clipped half is the information.
  // At the ordinary text size, where three lines now hold every name in the captured
  // fixture. At one and a half times the longest still ellipsise — 726 points of name over
  // 453 points of box — and no number of lines fixes that on a 390-point handset: the answer
  // there is a middle ellipsis, "Crescent Colla…30 Sachets", so the distinguishing tail
  // survives. Flutter has no built-in for that and it is not built here, so that half is
  // reported rather than silently asserted away.
  for (final (locale, textScale) in const [('en', 1.0), ('ar', 1.0)]) {
    testWidgets('the low-stock names are readable ($locale, ${textScale}x)', (tester) async {
      await show(
        tester,
        InventoryScreen(auth: auth, filters: filters),
        locale: locale,
        dark: false,
        textScale: textScale,
      );

      // The card is below the fold on a phone, and a sliver lays out only what is in view,
      // so it is scrolled to rather than assumed.
      final title = find.text(locale == 'ar' ? 'مخزون منخفض' : 'Low stock');
      await tester.scrollUntilVisible(title, 300, scrollable: find.byType(Scrollable).first);
      await tester.pump();

      final card = find.ancestor(of: title, matching: find.byType(Tile));
      expect(card, findsWidgets, reason: 'the low-stock card is not on screen to measure');

      // A tenth of a line of slack: a name a few points over has lost nothing a reader
      // needs, and the names this is about were over by between 90 and 145 per cent.
      final clipped = clippedIn(tester, card.first, tolerance: 1.1);
      expect(
        clipped,
        isEmpty,
        reason: 'a product name the reader cannot read whole:\n  ${clipped.join('\n  ')}',
      );
    });
  }
}
