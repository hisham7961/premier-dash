/// Photograph every screen of the app, in both languages and both themes.
///
/// Not named `*_test.dart`, so `flutter test` does not pick it up: it asserts nothing and
/// its output is a folder of pictures, not a pass or a fail. It is the mobile half of
/// `tools/screens/shoot.mjs`, and it answers the same question — what does the owner
/// actually see — against the same recorded API payloads, so the two clients are judged on
/// identical figures.
///
///   cd mobile && flutter test --update-goldens test/screen_shots.dart
///   # pictures land in mobile/test/shots/
///
/// Golden comparison is only the mechanism for writing a PNG from a widget test; these are
/// not goldens in the usual sense and are never committed or compared, because a rendering
/// that differs by a pixel between machines is not a defect and a red test that means
/// nothing is worse than no test.
library;

import 'dart:convert';
import 'dart:io';

import 'package:cupertino_ui/cupertino_ui.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/core/voice.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/analysis.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/assistant_voice.dart';
import 'package:premier_dashboard/ui/screens/brands_screen.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/screens/definitions_screen.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/exports_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/screens/legal/approvals_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/control_tower_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_position_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/thresholds_screen.dart';
import 'package:premier_dashboard/ui/screens/login_screen.dart';
import 'package:premier_dashboard/ui/screens/lock_screen.dart';
import 'package:premier_dashboard/ui/screens/notifications_screen.dart';
import 'package:premier_dashboard/ui/screens/password_screen.dart';
import 'package:premier_dashboard/ui/screens/setup_screen.dart';
import 'package:premier_dashboard/ui/screens/targets_screen.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/insights_screen.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/settings_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/screens/statistics_screen.dart';
import 'package:premier_dashboard/ui/screens/suppliers_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

/// The fixtures the web screenshot tool records, read from the repository, not copied:
/// one set of figures for both clients.
final _fixtures = Directory('../tools/screens/fixtures');

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('${_fixtures.path}/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// The same, for the client: a request with no recording is answered as a genuinely empty
/// data set rather than crashing the photograph. The Statistics Centre declares twenty-six
/// panels and only a handful are recorded; the rest photograph their empty state, which is
/// a state worth looking at.
Map<String, dynamic> _recordedOrEmpty(String? name) {
  if (name != null && File('${_fixtures.path}/$name.json').existsSync()) return _fixture(name);
  return <String, dynamic>{'data': <dynamic>[], 'meta': <String, dynamic>{}};
}

/// One door, two questions: the ranking panel asks for a breakdown and the calendar for a
/// daily grain, and both arrive at /analytics/query. The request itself is read to tell them
/// apart, and the ranking is answered for the breakdown it asked for — keys that do not match
/// the breakdown are keys a drilled row cannot drill on.
String _queryFixture(http.BaseRequest request) {
  final asked = request is http.Request
      ? jsonDecode(request.body) as Map<String, dynamic>
      : const <String, dynamic>{};

  if (asked['grain'] == 'day') return 'analytics-daily';

  final dimension = ((asked['dimensions'] as List?) ?? const []).firstOrNull;
  final named = 'analytics-ranking-$dimension';
  return File('${_fixtures.path}/$named.json').existsSync() ? named : 'analytics-ranking';
}

/// Which recorded answer each request gets. Longest path first, so `/customers/1004`
/// does not match the list.
String? _fixtureFor(String path, [String locale = 'en']) {
  final language = locale.startsWith('ar') ? 'ar' : 'en';

  final exact = {
    '/auth/me': 'me',
    '/companies': 'companies',
    '/dashboard': 'dashboard',
    '/sales': 'sales',
    '/finance': 'finance',
    '/inventory': 'inventory',
    '/orders': 'orders',
    '/customers': 'customers',
    // Before the `/customers/` prefix rule below, which would otherwise answer the
    // segmentation with one customer's profile.
    '/customers/segments': 'customer-segments',
    '/customers/payment-behaviour': 'payment-behaviour',
    '/suppliers': 'suppliers',
    '/purchase-orders': 'purchase-orders',
    '/invoices': 'invoices',
    '/products': 'products',
    '/inventory/balances': 'inventory-balances',
    '/inventory/lots': 'inventory-lots',
    '/inventory/warehouses': 'inventory-warehouses',
    '/payments': 'payments',
    '/deliveries': 'deliveries',
    '/notifications': 'notifications',
    '/notifications/rules': 'notification-rules',
    '/exports': 'exports',
    '/targets': 'targets',
    '/admin/brands': 'admin-brands',
    '/auth/sessions': 'sessions',
    '/auth/devices': 'devices',
    '/kpis/definitions': 'definitions',
    '/search': 'search',
    '/statistics': 'statistics',
    '/analytics/metrics': 'analytics-metrics',
    // The weekly answer, deliberately: it is the one whose history is long enough for
    // every method to be scored and for the detector to have something to report.
    '/analytics/forecast': 'analytics-forecast-weekly',
    '/analytics/dimensions': 'analytics-dimensions',
    '/saved-analyses': 'saved-analyses',
    '/statistics/explore': 'explore',
    '/reports': 'reports',
    '/reports/saved': 'reports-saved',
    '/reports/schedules': 'reports-schedules',
    '/insights': 'insights-$language',
    '/ai/status': 'ai-status-$language',
    '/ai/conversations': 'ai-conversations-$language',
    '/ai/conversations/5': 'ai-conversation-$language',
    // The catalogue of what can be asked about is composed per language: the action
    // labels and the word for the record are the reader's own.
    '/ai/capabilities': language == 'ar' ? 'ai-capabilities-ar' : 'ai-capabilities',
    // §4's figures. Composed per language for the same reason the AI catalogue is: the server
    // writes the reason a figure is unavailable in the reader's own language, and one frozen
    // answer would show Arabic prose under English chrome.
    '/legal/control-tower': language == 'ar' ? 'legal-control-tower' : 'legal-control-tower-en',
    '/legal/approvals': language == 'ar' ? 'legal-approvals' : 'legal-approvals-en',
    '/legal/entities': 'legal-entities',
    '/ai/conversations/ask': 'ai-ask-$language',
    '/ai/conversations/voice/transcribe': 'ai-transcript-$language',
  };

  if (exact.containsKey(path)) return exact[path];

  // The entity is in the path, so one recorded answer serves whichever the screen chose.
  // Composed per language for the reason the Control Tower is: the server writes the reason
  // a figure is unavailable in the reader's own language, and one frozen answer would show
  // Arabic prose under English chrome.
  if (path.startsWith('/legal/entities/') && path.endsWith('/tax-position')) {
    return language == 'ar' ? 'legal-tax-position' : 'legal-tax-position-en';
  }

  if (path.startsWith('/legal/entities/') && path.endsWith('/thresholds')) {
    return language == 'ar' ? 'legal-thresholds' : 'legal-thresholds-en';
  }

  // One recorded answer per declared panel. A panel with none photographs its empty state,
  // which is a state worth seeing rather than a gap in the set.
  if (path.startsWith('/statistics/panels/')) {
    return 'panel-${path.split('/').last.replaceAll('_', '-')}';
  }

  // One recorded answer per report where there is one, and the sales ranking otherwise:
  // the pictures are for the shapes a report takes, not for twenty variations of a table.
  if (path.startsWith('/reports/')) {
    final name = 'report-${path.split('/').last.replaceAll('_', '-')}';
    return File('${_fixtures.path}/$name.json').existsSync() ? name : 'report-sales-by-product';
  }

  for (final entry in const {
    '/orders/': 'order',
    '/customers/': 'customer',
    '/suppliers/': 'supplier',
    '/purchase-orders/': 'purchase-order',
    '/invoices/': 'invoice',
    '/products/': 'product',
    '/payments/': 'payment',
    '/deliveries/': 'delivery',
  }.entries) {
    if (path.startsWith(entry.key)) return entry.value;
  }

  return null;
}

/// A microphone that records nothing.
///
/// The real one is a platform plugin, and `flutter test` registers no plugins, so without
/// this the recording strip could never be photographed at all — which is how a control the
/// owner is meant to press every day would reach review unseen.
class _ShotMicrophone implements Microphone {
  String? _path;

  @override
  Future<bool> allowed() async => true;

  @override
  Future<void> start({void Function(double level)? onLevel}) async {
    // Mid-scale, so the meter in the picture is neither empty nor pinned.
    onLevel?.call(0.55);
    final file = File('${Directory.systemTemp.path}/premier-shot.m4a')
      ..writeAsBytesSync(List<int>.filled(2048, 7));
    _path = file.path;
  }

  @override
  Future<Recording?> stop() async =>
      _path == null ? null : Recording(path: _path!, extension: 'm4a', seconds: 4);

  @override
  Future<void> cancel() async {
    final held = _path;
    _path = null;
    if (held != null && File(held).existsSync()) File(held).deleteSync();
  }

  @override
  Future<void> dispose() async {}
}

/// A voice that says nothing: the speaker button belongs in the picture, the sound does not.
class _ShotSpeaker implements Speaker {
  @override
  Future<bool> speaks(String language) async => true;

  @override
  Future<void> say(String text, String language) async {}

  @override
  Future<void> hush() async {}
}

/// A token store that never touches the keychain.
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

/// Answers every request from the recorded fixtures; anything unrecorded comes back as an
/// empty page, which is what the screen would show for a genuinely empty data set.
class _FixtureClient extends http.BaseClient {
  /// Path to recorded answer, for a picture that wants a state the usual fixture does not
  /// hold — a period where nothing was found, an assistant nobody has switched on.
  final Map<String, String> instead = {};

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    // Some answers are composed by the server in the reader's own language — a finding's
    // title and sentence, an assistant's stored turns — so the recorded one has to be
    // picked by the same locale the app is asking in, or the Arabic pictures would show
    // English prose that no Arabic reader would ever be served.
    final locale = request.headers['X-Locale'] ?? 'en';
    final body = _recordedOrEmpty(
      instead[path] ??
          (path == '/analytics/query' ? _queryFixture(request) : _fixtureFor(path, locale)),
    );

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        // The number this build expects. A different one is a contract mismatch and every
        // screen would photograph the "update the app" state instead of its own.
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

void main() {
  late AuthController auth;
  late _FixtureClient client;
  late FiltersController filters;
  late SettingsController settings;

  setUpAll(loadTestFonts);

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.theme': 'light',
      'premier.locale': 'ar',
    });

    client = _FixtureClient();
    auth = AuthController(store: _FakeStore(), httpClient: client);
    filters = FiltersController();
    settings = SettingsController();

    await auth.bootstrap(biometricRequired: false);
  });

  /// One screen, one language, one theme, one picture.
  Future<void> shoot(
    WidgetTester tester,
    String name,
    Widget screen, {
    required String locale,
    required Brightness brightness,
    Size size = const Size(390, 844),
    // A screen that only has something to show once someone has typed into it. The search
    // box is empty on arrival by design, so photographing it untouched would photograph a
    // hint and nothing else.
    Future<void> Function(WidgetTester)? after,
    // Path to recorded answer, for a state the usual fixture does not hold.
    Map<String, String> answers = const {},
    // The reader's own text size. A finance app is read by people who have turned it up, and
    // a layout that only holds at 1.0 is a layout that has never been looked at.
    double textScale = 1,
  }) async {
    client.instead.addAll(answers);
    addTearDown(client.instead.clear);

    tester.view.physicalSize = size * 3;
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    // The app asks the server in the reader's language, and some answers — a finding's
    // sentence, a stored turn — come back composed in it. In the real app the two move
    // together when the language is switched; here the picture sets the interface
    // language, so the request has to be told as well, or the English pictures show the
    // Arabic answers with English chrome around them.
    auth.setApiLocale(locale);
    addTearDown(() => auth.setApiLocale('ar'));

    await tester.pumpWidget(
      MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: withTestFont(brightness == Brightness.dark ? AppTheme.dark() : AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(textScaler: TextScaler.linear(textScale)),
          child: child!,
        ),
        home: screen,
      ),
    );

    // Each screen loads once from the fixtures; a few settle rounds is enough, and a plain
    // pumpAndSettle would hang on anything that animates forever.
    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    if (after != null) {
      await after(tester);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('shots/$name-$locale-${brightness.name}.png'),
    );
  }

  // All four corners of the matrix. Arabic is the default and dark is the one the owner
  // will use at night, so ar-light and en-dark carry most of the review; the two cross
  // terms are here because a colour that only fails in Arabic dark would otherwise never
  // be looked at.
  for (final theme in [
    (locale: 'ar', brightness: Brightness.light),
    (locale: 'ar', brightness: Brightness.dark),
    (locale: 'en', brightness: Brightness.light),
    (locale: 'en', brightness: Brightness.dark),
  ]) {
    final suffix = '${theme.locale}-${theme.brightness.name}';

    testWidgets('sign in ($suffix)', (tester) async {
      await shoot(
        tester,
        'login',
        LoginScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    // The four screens that stand between the reader and the app. The parity matrix claimed
    // all four were photographed and none of them was; they are the screens most likely to be
    // met in a hurry, in the dark, in Arabic, so they are the last place to take that on
    // trust.
    testWidgets('two-factor ($suffix)', (tester) async {
      await shoot(
        tester,
        'two-factor',
        TwoFactorScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('forced password change ($suffix)', (tester) async {
      await shoot(
        tester,
        'force-password',
        ForcePasswordScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('biometric lock ($suffix)', (tester) async {
      await shoot(
        tester,
        'lock',
        LockScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('first run ($suffix)', (tester) async {
      await shoot(
        tester,
        'setup',
        SetupScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    // A statistics panel opened on its own, which is where the re-sort and re-bucket controls
    // live. The ranking panel rather than the trend: it is the one with a table under it.
    testWidgets('statistics panel ($suffix)', (tester) async {
      await shoot(
        tester,
        'panel',
        PanelScreen(
          auth: auth,
          filters: filters,
          panel: const StatisticsPanelInfo(
            id: 'product_ranking',
            section: 'product',
            label: 'Best-selling products',
            labelAr: 'أكثر المنتجات مبيعاً',
            description: 'Net revenue by product over the period.',
            descriptionAr: 'صافي الإيراد لكل منتج خلال الفترة.',
            metrics: ['revenue'],
            dimensions: ['product'],
            visualisation: 'ranking',
            autoGrain: false,
            limit: 50,
          ),
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1500),
      );
    });

    // The supplier profile, which the parity matrix also claimed and which only the list had.
    testWidgets('supplier profile ($suffix)', (tester) async {
      await shoot(
        tester,
        'supplier-detail',
        SupplierDetailScreen(
          auth: auth,
          filters: filters,
          id: '1:1123',
          title: 'AlNahda Logistics',
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1800),
      );
    });

    testWidgets('search ($suffix)', (tester) async {
      await shoot(
        tester,
        'search',
        SearchScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        after: (tester) async => tester.enterText(find.byType(TextField), 'al-man'),
      );
    });

    testWidgets('the shell, bar and all ($suffix)', (tester) async {
      // Never photographed until now: the bar the reader lives on, and the assistant beside
      // the search and the filter in every tab's app bar (§43).
      await shoot(
        tester,
        'shell',
        ShellScreen(auth: auth, filters: filters, settings: settings),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('the shell at one and a half times the text ($suffix)', (tester) async {
      // §43 asks for large text to work, which is a claim about a picture, not about a
      // widget tree. Arabic at 1.5× is the hardest case: longer words and looser leading.
      await shoot(
        tester,
        'shell-large',
        ShellScreen(auth: auth, filters: filters, settings: settings),
        locale: theme.locale,
        brightness: theme.brightness,
        textScale: 1.5,
      );
    });

    testWidgets('everything that is not a tab ($suffix)', (tester) async {
      // Twenty-one destinations under the same three headings the web uses. The sheet is
      // taller than the phone on purpose, so the picture is taken tall enough to read all
      // of it rather than cropped at the fold — which is how MOB-03 happened.
      await shoot(
        tester,
        'shell-more',
        ShellScreen(auth: auth, filters: filters, settings: settings),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1500),
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.more));
          for (var i = 0; i < 10; i++) {
            await tester.pump(const Duration(milliseconds: 100));
          }
        },
      );
    });

    testWidgets('dashboard ($suffix)', (tester) async {
      await shoot(
        tester,
        'dashboard',
        DashboardScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('sales ($suffix)', (tester) async {
      await shoot(
        tester,
        'sales',
        SalesScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Tall enough to reach the ranking panel and the calendar under the trend: the
        // screen is three questions deep now, and a picture cropped at the first viewport
        // is how a review passes a card it never saw.
        size: const Size(390, 2620),
      );
    });

    testWidgets('finance ($suffix)', (tester) async {
      await shoot(
        tester,
        'finance',
        FinanceScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Tall enough to reach the settlement ranking at the foot of the screen: a picture
        // cropped at the first viewport is how a review passes a card it never saw.
        size: const Size(390, 2400),
      );
    });

    testWidgets('inventory ($suffix)', (tester) async {
      await shoot(
        tester,
        'inventory',
        InventoryScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('orders ($suffix)', (tester) async {
      await shoot(
        tester,
        'orders',
        OrdersScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('invoices ($suffix)', (tester) async {
      await shoot(
        tester,
        'invoices',
        InvoicesScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('products ($suffix)', (tester) async {
      await shoot(
        tester,
        'products',
        ProductsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('customers ($suffix)', (tester) async {
      await shoot(
        tester,
        'customers',
        CustomersScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('suppliers ($suffix)', (tester) async {
      await shoot(
        tester,
        'suppliers',
        SuppliersScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('statistics ($suffix)', (tester) async {
      await shoot(
        tester,
        'statistics',
        StatisticsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Taller than a handset: the Centre is a scrolling workspace and the panels below
        // the fold are the ones a cropped screenshot would hide. The previous audit missed
        // defects exactly this way.
        size: const Size(390, 1600),
      );
    });

    testWidgets('reports ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports',
        ReportsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('reports answer ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports-answer',
        // A report already open, so the picture shows figures rather than a chooser.
        ReportsScreen(auth: auth, filters: filters, opening: 'sales_by_product'),
        locale: theme.locale,
        brightness: theme.brightness,
        // Taller than a handset: the controls, the figures and the methodology are the
        // whole screen, and the part below the fold is where a cropped shot hides defects.
        size: const Size(390, 1600),
      );
    });

    testWidgets('reports saved setups ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports-saved-setups',
        ReportsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // The sheet, not the screen behind it. PARITY_MATRIX row 36 claimed this was
        // photographed while nothing opened it: the widget test proved it works, and a picture
        // is what proves it is legible in both languages and both themes.
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.bookmark));
          await tester.pumpAndSettle();
        },
      );
    });

    testWidgets('reports standing deliveries ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports-schedules',
        ReportsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // PARITY_MATRIX row 37, the same way. The pause and resume controls each row carries
        // are the part worth seeing: an icon that changes meaning with state is where a
        // mirrored layout or a long Arabic label goes wrong without anyone noticing.
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.send));
          await tester.pumpAndSettle();
        },
      );
    });

    testWidgets('reports records ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports-records',
        // A record report: rows as cards rather than a table scrolled sideways.
        ReportsScreen(auth: auth, filters: filters, opening: 'receivables_ageing'),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1600),
      );
    });

    testWidgets('reports tax ($suffix)', (tester) async {
      await shoot(
        tester,
        'reports-tax',
        // A tax report, whose grouping values are codes the accounting system chose. The
        // picture is the check that the phone prints the words and not `collected`.
        ReportsScreen(auth: auth, filters: filters, opening: 'tax_summary'),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1600),
      );
    });

    testWidgets('explorer ($suffix)', (tester) async {
      await shoot(
        tester,
        'explorer',
        ExplorerScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1100),
      );
    });

    testWidgets('explorer answer ($suffix)', (tester) async {
      await shoot(
        tester,
        'explorer-answer',
        // A question already asked, so the picture shows an answer rather than an empty
        // builder. The definition is the one the Explorer would have built.
        ExplorerScreen(
          auth: auth,
          filters: filters,
          opening: SavedAnalysis.from(const {
            'id': 1,
            'name': 'Revenue by brand',
            'kind': 'analysis',
            'definition': {
              'metrics': ['revenue', 'order_count', 'margin_percent'],
              'dimensions': ['brand'],
              'range': 'last_30_days',
              'tax': 'excluding',
              'direction': 'desc',
              'limit': 20,
              'visualisation': 'bar',
            },
          }),
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1800),
        after: (tester) async {
          await tester.tap(find.byType(FilledButton).first);
        },
      );
    });

    testWidgets('outlook ($suffix)', (tester) async {
      await shoot(
        tester,
        'outlook',
        OutlookScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1700),
      );
    });

    testWidgets('insights ($suffix)', (tester) async {
      await shoot(
        tester,
        'insights',
        InsightsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Tall enough for the ledger, every finding and the list of what was not checked:
        // a picture cropped before the last of those is a picture of a different screen.
        size: const Size(390, 2000),
      );
    });

    testWidgets('assistant ($suffix)', (tester) async {
      await shoot(
        tester,
        'assistant',
        AssistantScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('insights, nothing found ($suffix)', (tester) async {
      // The state the screen exists to tell apart: nothing was found, *and* two checks
      // could not run. Both sentences have to be on the picture.
      await shoot(
        tester,
        'insights-partial',
        InsightsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        answers: {'/insights': 'insights-partial-${theme.locale}'},
      );
    });

    testWidgets('assistant, not switched on ($suffix)', (tester) async {
      await shoot(
        tester,
        'assistant-notready',
        AssistantScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        answers: {'/ai/status': theme.locale == 'ar' ? 'ai-status-fresh-ar' : 'ai-status-fresh'},
      );
    });

    // The other half of the same state, on the list: a conversation whose title came from a
    // question about a company this reader no longer has. A withheld title is not a blank
    // one, and the list says which it is rather than drawing an empty row.
    testWidgets('assistant list, a withheld title ($suffix)', (tester) async {
      await shoot(
        tester,
        'assistant-list-withheld',
        AssistantScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        answers: {'/ai/conversations': 'ai-conversations-withheld-${theme.locale}'},
      );
    });

    // The thread as a reader sees it after losing a permission, which the parity matrix
    // claimed was photographed and never was. Three states at once, and they are three
    // different sentences: the title was withheld rather than never written, two turns are
    // hidden rather than deleted, and the last answer was REFUSED rather than failed. A
    // refusal is a decision the assistant made and says out loud; a failure is something
    // that went wrong.
    testWidgets('assistant thread, withheld and refused ($suffix)', (tester) async {
      await shoot(
        tester,
        'assistant-withheld',
        ConversationScreen(auth: auth, filters: filters, conversation: 5),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1600),
        answers: {'/ai/conversations/5': 'ai-conversation-withheld-${theme.locale}'},
      );
    });

    testWidgets('assistant thread ($suffix)', (tester) async {
      await shoot(
        tester,
        'assistant-thread',
        ConversationScreen(auth: auth, filters: filters, conversation: 5),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1400),
      );
    });

    testWidgets('assistant thread with files ($suffix)', (tester) async {
      // The one picture that has to show all of it at once: a file nothing was read from, a
      // file carrying text aimed at the assistant, the files a past question was about, and
      // the chips the next question is chosen with.
      await shoot(
        tester,
        'assistant-files',
        ConversationScreen(auth: auth, filters: filters, conversation: 5),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1700),
        answers: {'/ai/conversations/5': 'ai-conversation-files-${theme.locale}'},
      );
    });

    testWidgets('assistant files sheet ($suffix)', (tester) async {
      // The sheet is where the server's account of each file lives: what was read out of it,
      // the sentence for a scan nothing was read from, and the attempt a file made to give
      // the assistant instructions. None of that is visible from the thread, so none of it
      // was ever photographed until this.
      await shoot(
        tester,
        'assistant-files-sheet',
        ConversationScreen(auth: auth, filters: filters, conversation: 5),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 900),
        answers: {'/ai/conversations/5': 'ai-conversation-files-${theme.locale}'},
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.more));
          for (var i = 0; i < 8; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        },
      );
    });

    testWidgets('assistant recording ($suffix)', (tester) async {
      // The strip the reader sees while the microphone is live: the word Recording, a clock,
      // a meter that moves with their voice, and both ways out. §49 asks for voice to be
      // looked at rather than described, and this is the only state where the microphone is
      // on — a picture of it is the only way to see that the Arabic meter fills from the
      // right and that the clock stays left-to-right in both languages.
      await shoot(
        tester,
        'assistant-recording',
        ConversationScreen(
          auth: auth,
          filters: filters,
          conversation: 5,
          microphone: _ShotMicrophone(),
          speaker: _ShotSpeaker(),
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 900),
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.mic));
          // Far enough in for the clock to be reading something, which is the point of it.
          await tester.pump(const Duration(seconds: 7));
        },
      );
    });

    testWidgets('assistant transcribed ($suffix)', (tester) async {
      // What the reader is left holding: words they did not type, sitting unsent in the box,
      // under the sentence that says to read them first. The question is never asked on
      // their behalf, and this picture is where that is visible.
      await shoot(
        tester,
        'assistant-transcribed',
        ConversationScreen(
          auth: auth,
          filters: filters,
          conversation: 5,
          microphone: _ShotMicrophone(),
          speaker: _ShotSpeaker(),
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 900),
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.mic));
          await tester.pump();
          await tester.tap(find.byIcon(Signs.stop));

          // Sending reads the recording off disk, and disk reads do not complete under the
          // fake clock a widget test runs on, so real time and fake time are alternated
          // until the answer has arrived.
          for (var i = 0; i < 40 && find.byType(TranscriptNote).evaluate().isEmpty; i++) {
            await tester.pump(const Duration(milliseconds: 16));
            await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 2)));
          }
        },
      );
    });

    testWidgets('purchase orders ($suffix)', (tester) async {
      await shoot(
        tester,
        'purchases',
        PurchaseOrdersScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('notifications ($suffix)', (tester) async {
      await shoot(
        tester,
        'notifications',
        NotificationsScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('exports ($suffix)', (tester) async {
      await shoot(
        tester,
        'exports',
        ExportsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    /// §4's Control Tower, in all four corners. The score on this fixture is unavailable, which
    /// is the state that matters most to look at: an owner on a tenant with no published pack
    /// must see the platform claiming nothing, in the largest type on the screen, and whether
    /// that reads as a statement or as a gap is not a thing any assertion can settle.
    testWidgets('legal control tower ($suffix)', (tester) async {
      await shoot(
        tester,
        'legal-control-tower',
        ControlTowerScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    /// §§10 and 12's tax position, in all four corners. The fixture is a period only partly
    /// settled, which is the state that matters most to look at: an estimate that covers half
    /// the business sitting beside a difference that is withheld for exactly that reason, and
    /// whether those two read as one honest answer or as a screen that failed is not a thing any
    /// assertion can settle.
    testWidgets('legal tax position ($suffix)', (tester) async {
      await shoot(
        tester,
        'legal-tax-position',
        TaxPositionScreen(auth: auth, filters: filters, now: DateTime.utc(2026, 11, 15)),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    /// §10's registration thresholds, in all four corners. The fixture holds all three states a
    /// row can be in — over a limit, under one, and not compared at all — because whether those
    /// three read as one honest answer or as a screen that failed is not a thing any assertion
    /// can settle.
    testWidgets('legal thresholds ($suffix)', (tester) async {
      await shoot(
        tester,
        'legal-thresholds',
        ThresholdsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    /// §4's approval queue, in all four corners. The fixture holds a request waiting, one the
    /// reader may not decide, one needing a second person they themselves raised, and two already
    /// decided — the five states a row can be in, because whether they read as one list or as
    /// five unrelated things is not a thing any assertion can settle.
    testWidgets('legal approvals ($suffix)', (tester) async {
      await shoot(
        tester,
        'legal-approvals',
        ApprovalsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('settings ($suffix)', (tester) async {
      await shoot(
        tester,
        'settings',
        SettingsScreen(auth: auth, settings: settings),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('settings about ($suffix)', (tester) async {
      // The About card sits below the fold, so the shot above never showed it and the
      // policy address it now carries would have gone unphotographed.
      await shoot(
        tester,
        'settings-about',
        SettingsScreen(auth: auth, settings: settings),
        locale: theme.locale,
        brightness: theme.brightness,
        after: (t) async {
          await t.drag(find.byType(ListView), const Offset(0, -900));
          await t.pumpAndSettle();
        },
      );
    });

    testWidgets('order detail ($suffix)', (tester) async {
      final row = OrderRow.from(
        (_fixture('orders')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      await shoot(
        tester,
        'order',
        RecordDetailScreen.order(auth: auth, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('invoice detail ($suffix)', (tester) async {
      final row = InvoiceRow.from(
        (_fixture('invoices')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      await shoot(
        tester,
        'invoice',
        RecordDetailScreen.invoice(auth: auth, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('product detail ($suffix)', (tester) async {
      // The recorded answer is one product over one window; the title and the period chip
      // have to be that product and that window, or the photograph shows a page that could
      // never appear — one product's name above another product's figures.
      final detail = (_fixture('product')['data'] as Map).cast<String, dynamic>();
      filters.preset = 'last_365_days';
      addTearDown(() => filters.preset = 'last_30_days');

      await shoot(
        tester,
        'product',
        RecordDetailScreen.product(
          auth: auth,
          id: detail['id'] as int,
          title: detail['name'] as String,
          filters: filters,
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        // Tall enough to photograph the whole page: how it sells, what it earns, the
        // trend, who buys it, where the stock is, and the catalogue at the foot.
        size: const Size(390, 1920),
      );
    });

    testWidgets('ask sheet ($suffix)', (tester) async {
      // §42 asks for the assistant to open over what the reader is looking at, and §41 asks
      // that the handset have it too. This is that sheet, over the product page it was
      // opened from, with one of the offered actions already pressed.
      //
      // The picture exists for the line above the question: the record the server resolved,
      // its reference, and the period the answer was computed over. That line is the only
      // evidence the reader has that the assistant was asked about the thing on their
      // screen and not about something else, so it is the part that has to be looked at.
      final detail = (_fixture('product')['data'] as Map).cast<String, dynamic>();

      await shoot(
        tester,
        'ask-sheet',
        RecordDetailScreen.product(
          auth: auth,
          id: detail['id'] as int,
          title: detail['name'] as String,
          filters: filters,
        ),
        locale: theme.locale,
        brightness: theme.brightness,
        // Tall enough that the whole exchange is on the sheet at once. The thread scrolls to
        // the newest turn as it arrives, so on a shorter view the question and the line
        // above it would be off the top — and this picture exists for that line.
        size: const Size(390, 1500),
        after: (tester) async {
          await tester.tap(find.byIcon(Signs.sparkle));
          await tester.pumpAndSettle();
          await tester.tap(find.text(theme.locale == 'ar' ? 'حلّل هذا' : 'Analyse this'));
          await tester.pumpAndSettle();
        },
      );
    });

    testWidgets('purchase order detail ($suffix)', (tester) async {
      final row = PurchaseOrderRow.from(
        (_fixture('purchase-orders')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      await shoot(
        tester,
        'purchase',
        PurchaseOrderDetailScreen(auth: auth, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('payments ($suffix)', (tester) async {
      await shoot(
        tester,
        'payments',
        PaymentsScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('deliveries ($suffix)', (tester) async {
      await shoot(
        tester,
        'deliveries',
        DeliveriesScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('stock ($suffix)', (tester) async {
      await shoot(
        tester,
        'stock',
        StockScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('batches ($suffix)', (tester) async {
      await shoot(
        tester,
        'stock-lots',
        StockScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
        // The batch list is the third view of the stock screen, so it has to be switched to. An untouched
        // picture would be the item breakdown again under a different name. Which view the screen is showing is
        // one pick on the register's own line, and its choices are in the sheet that pick opens.
        after: (tester) async {
          final labels = Strings(Locale(theme.locale));
          await tester.tap(find.text(labels('stock.byItem')));
          for (var i = 0; i < 6; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
          await tester.tap(find.text(labels('nav.lots')).last);
          for (var i = 0; i < 6; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        },
      );
    });

    // The three corners a phone layout breaks at, for the registers and records redesigned in this round: the
    // narrowest handset still sold, a reader who has turned the text up by half, and the tablet where two panes
    // belong. Dark only, because what fails here is the layout and not the colour, and the four-corner matrix
    // above has already answered for the colour.
    if (theme.brightness == Brightness.dark) {
      final firstOrder = OrderRow.from(
        (_fixture('orders')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      final firstInvoice = InvoiceRow.from(
        (_fixture('invoices')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );

      testWidgets('orders, narrow and large text ($suffix)', (tester) async {
        await shoot(
          tester,
          'orders-tight',
          OrdersScreen(auth: auth, filters: filters),
          locale: theme.locale,
          brightness: theme.brightness,
          size: const Size(360, 900),
          textScale: 1.5,
        );
      });

      testWidgets('an order, narrow and large text ($suffix)', (tester) async {
        await shoot(
          tester,
          'order-tight',
          RecordDetailScreen.order(auth: auth, id: firstOrder.id, title: firstOrder.name),
          locale: theme.locale,
          brightness: theme.brightness,
          size: const Size(360, 1500),
          textScale: 1.5,
        );
      });

      testWidgets('stock on a tablet ($suffix)', (tester) async {
        await shoot(
          tester,
          'stock-wide',
          StockScreen(auth: auth),
          locale: theme.locale,
          brightness: theme.brightness,
          size: const Size(1024, 1366),
        );
      });

      testWidgets('an invoice on a tablet ($suffix)', (tester) async {
        await shoot(
          tester,
          'invoice-wide',
          RecordDetailScreen.invoice(auth: auth, id: firstInvoice.id, title: firstInvoice.name),
          locale: theme.locale,
          brightness: theme.brightness,
          size: const Size(1024, 1366),
        );
      });
    }

    testWidgets('targets ($suffix)', (tester) async {
      await shoot(
        tester,
        'targets',
        TargetsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Five targets: company, brand and salesperson scopes, three figures, three period
        // lengths and two currencies, so every branch of the card is in the picture.
        size: const Size(390, 1100),
      );
    });

    testWidgets('setting a target ($suffix)', (tester) async {
      await shoot(
        tester,
        'targets-new',
        TargetsScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1100),
        // The form, which is the half of this screen a list cannot show: the company, the
        // figure, the period, the date it is snapped to, the amount and its currency.
        after: (tester) async {
          await tester.tap(find.byType(FloatingActionButton));
          for (var i = 0; i < 10; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        },
      );
    });

    testWidgets('how figures are calculated ($suffix)', (tester) async {
      await shoot(
        tester,
        'definitions',
        DefinitionsScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1400),
        // Opened on one entry, because a list of closed cards shows the index and not the
        // thing the screen exists for: the source, the formula and the caution.
        after: (tester) async {
          await tester.tap(find.byType(ExpansionTile).first);
          for (var i = 0; i < 8; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }
        },
      );
    });

    testWidgets('payment detail ($suffix)', (tester) async {
      final row = PaymentRow.from(
        (_fixture('payments')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      await shoot(
        tester,
        'payment',
        RecordDetailScreen.payment(auth: auth, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('delivery detail ($suffix)', (tester) async {
      // From the recorded detail, not the first row of the list: the client answers every
      // `/deliveries/{id}` with the one recording, so taking the title from the list would
      // caption the picture with a different shipment's number.
      final row = DeliveryRow.from(_fixture('delivery')['data'] as Map<String, dynamic>);
      await shoot(
        tester,
        'delivery',
        RecordDetailScreen.delivery(auth: auth, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('customer detail ($suffix)', (tester) async {
      final row = CustomerRow.from(
        (_fixture('customers')['data'] as List<dynamic>).first as Map<String, dynamic>,
      );
      await shoot(
        tester,
        'customer',
        CustomerDetailScreen(auth: auth, filters: filters, id: row.id, title: row.name),
        locale: theme.locale,
        brightness: theme.brightness,
        // The whole profile, down past the settlement card and the documents.
        size: const Size(390, 3000),
      );
    });

    testWidgets('brands ($suffix)', (tester) async {
      await shoot(
        tester,
        'brands',
        BrandsScreen(auth: auth),
        locale: theme.locale,
        brightness: theme.brightness,
        // Three brands, their rules, the inactive one and the unclaimed count: a long Arabic
        // name beside a Latin SKU prefix is the thing worth looking at here.
        size: const Size(390, 1180),
      );
    });

    testWidgets('customer segments ($suffix)', (tester) async {
      await shoot(
        tester,
        'customer-segments',
        CustomersScreen(auth: auth, filters: filters),
        locale: theme.locale,
        brightness: theme.brightness,
        // Past the ten bars and into the drilldown they open.
        size: const Size(390, 2460),
        // The segmentation is the second view of this screen, so it has to be switched to
        // and then a segment chosen: the drilldown is the half worth looking at, and an
        // untouched picture would only show ten bars.
        after: (tester) async {
          // By label, not by widget type: a ChoiceChip is itself an InkWell, so tapping
          // the first InkWell on the page switches the view straight back to the list.
          final labels = Strings(Locale(theme.locale));
          await tester.tap(find.text(labels('segments.viewSegments')));
          for (var i = 0; i < 6; i++) {
            await tester.pump(const Duration(milliseconds: 120));
          }

          // The segment names come from the server, so the row to open is named by the
          // same recording the screen is drawing.
          final champions =
              ((_fixture('customer-segments')['data'] as Map)['segments'] as List).first as Map;
          await tester.tap(find.text('${champions[labels.isArabic ? 'label_ar' : 'label']}').first);
        },
      );
    });
  }
}
