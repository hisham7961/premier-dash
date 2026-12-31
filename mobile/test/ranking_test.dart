/// The ranking panel and the trading calendar, on the phone.
///
/// What is worth a test here is that the phone decides nothing. Which rows come back, in
/// what order, and how many there are of how many, are all the server's answers to a
/// question built from identifiers — so the sales ranking on a phone is the sales ranking in
/// a browser. The tests below read the recorded answers the web screenshots use, and check
/// the question that went out as well as the screen that came back.
///
/// Also: that a row with nothing to compare against is marked "New" rather than left blank;
/// that a ranking by movement asks for the movement and not for the amount; that drilling
/// narrows the question and the chips widen it again; and that a weekday share is withheld
/// on a period too short to hold one.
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
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow;
import 'package:premier_dashboard/ui/widgets/calendar.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';
import 'package:premier_dashboard/ui/widgets/ranking.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _fixtures = '../tools/screens/fixtures';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('$_fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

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

/// Answers the recorded ranking for whichever breakdown was asked for, and records every
/// question so a test can read what the phone actually sent.
class _EngineClient extends http.BaseClient {
  final List<Map<String, dynamic>> questions = [];
  final List<String> paths = [];

  /// Every export the panel asked the server to write.
  final List<Map<String, dynamic>> exports = [];

  /// Serves this instead of the ranking, for the days-too-many case.
  Map<String, dynamic>? daily;

  /// Serves this instead of the recorded ranking, for a payload the recordings predate.
  Map<String, dynamic>? ranking;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    paths.add(path);

    Map<String, dynamic> body;

    if (path == '/analytics/query/export') {
      exports.add(jsonDecode((request as http.Request).body) as Map<String, dynamic>);

      return http.StreamedResponse(
        Stream.value(
          utf8.encode(
            jsonEncode({
              'data': {
                'id': 1,
                'format': exports.last['format'],
                'status': 'completed',
                'row_count': 10,
                'download_url': 'https://fixtures.test/api/v1/exports/download/tok-123',
              },
              'meta': {'scope': exports.last['scope']},
            }),
          ),
        ),
        201,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
    }

    // The bytes themselves are the exports screen's business, and fetching them would need
    // a documents directory and a share sheet this test has neither of. A refused download
    // is a real case of its own: the panel has to say so rather than throw.
    if (path.startsWith('/exports/download/')) {
      return http.StreamedResponse(
        Stream.value(
          utf8.encode(jsonEncode({'error': 'expired', 'message': 'This download has expired.'})),
        ),
        410,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
    }

    if (path == '/analytics/query') {
      final asked = jsonDecode((request as http.Request).body) as Map<String, dynamic>;
      questions.add(asked);

      if (asked['grain'] == 'day') {
        body = daily ?? _fixture('analytics-daily');
      } else {
        final dimension = ((asked['dimensions'] as List?) ?? const []).firstOrNull;
        final named = '$_fixtures/analytics-ranking-$dimension.json';
        body =
            ranking ??
            (File(named).existsSync()
                ? jsonDecode(File(named).readAsStringSync()) as Map<String, dynamic>
                : _fixture('analytics-ranking'));
      }
    } else {
      final name = switch (path) {
        '/auth/me' => 'me',
        '/companies' => 'companies',
        '/analytics/metrics' => 'analytics-metrics',
        '/analytics/dimensions' => 'analytics-dimensions',
        _ => null,
      };
      body = name == null ? {'data': <dynamic>[], 'meta': <String, dynamic>{}} : _fixture(name);
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

void main() {
  group('A paired figure', () {
    test('is read under the comparison engine\'s own names, not only the headline ones', () {
      // The headline blocks send `previous` and `change`; the comparison engine — which is
      // what answers every ranked question — sends the same two under `comparison` and
      // `absolute`. Reading only the first pair made every ranked comparison arrive as a
      // figure that was not there.
      final series = MetricSeries.from(const {
        'current': {'state': 'ok', 'value': '31994.974', 'currency': 'KWD', 'decimals': 3},
        'comparison': {'state': 'ok', 'value': '45813.639', 'currency': 'KWD', 'decimals': 3},
        'absolute': {'state': 'ok', 'value': '-13818.665', 'currency': 'KWD', 'decimals': 3},
        'percent': {'state': 'ok', 'value': '-30.16'},
        'direction': 'down',
      });

      expect(series.current.raw, '31994.974');
      expect(series.previous.raw, '45813.639');
      expect(series.change.raw, '-13818.665');
      expect(series.percent.raw, '-30.16');
      expect(series.direction, 'down');
    });

    test('says why there is no percentage rather than reporting one of zero', () {
      final series = MetricSeries.from(const {
        'current': {'state': 'ok', 'value': '34704.693', 'currency': 'KWD', 'decimals': 3},
        'comparison': {'state': 'ok', 'value': '0.000', 'currency': 'KWD', 'decimals': 3},
        'percent': {'state': 'unavailable', 'value': null, 'reason': 'new_activity'},
      });

      expect(series.current.isAvailable, isTrue);
      expect(series.percent.isAvailable, isFalse);
      expect(series.percent.reason, 'new_activity');
    });
  });

  group('The ranking panel', () {
    late _EngineClient client;
    late AuthController auth;
    late FiltersController filters;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _EngineClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(
      WidgetTester tester, {
      String locale = 'en',
      List<String> dimensions = const ['customer', 'brand', 'product'],
    }) async {
      tester.view.physicalSize = const Size(900, 3000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: Scaffold(
            body: SingleChildScrollView(
              child: RankingPanel(
                auth: auth,
                filters: filters,
                dimensions: dimensions,
                metrics: const ['revenue', 'order_count'],
                storageKey: 'premier.test.ranking',
              ),
            ),
          ),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    /// The verdict comes off the row, not off a list the handset keeps.
    ///
    /// This read `info?.id == 'return_rate' || info?.id == 'returned_value'` while the metric
    /// registry declares seven metrics lower-is-better — so a ranking by discounts given, cost of
    /// sales, discount rate, returned quantity or outstanding balance coloured a rise as a gain,
    /// on the phone and not in a browser. The panel's job is to pass the server's verdict on; what
    /// the badge does with it is `change_semantics_test.dart`'s business.
    testWidgets('passes the server\'s verdict and its points channel to the badge', (tester) async {
      await start();

      client.ranking = {
        'data': {
          'rows': [
            {
              'keys': {'customer': 7},
              'labels': {'customer': 'شركة الخليج'},
              'bucket': null,
              'present_in': 'both',
              'metrics': {
                'revenue': {
                  'current': {'state': 'ok', 'value': '500.000', 'currency': 'KWD', 'decimals': 3},
                  'comparison': {
                    'state': 'ok',
                    'value': '100.000',
                    'currency': 'KWD',
                    'decimals': 3,
                  },
                  'absolute': {'state': 'ok', 'value': '400.000', 'currency': 'KWD', 'decimals': 3},
                  'percent': {
                    'state': 'unavailable',
                    'value': null,
                    'reason': 'measured_in_points',
                  },
                  'points': {'state': 'ok', 'value': '10'},
                  'direction': 'up',
                  'favourable': false,
                },
              },
            },
          ],
        },
        'meta': {'total_groups': 1, 'currency': 'KWD'},
      };

      await open(tester);

      final badge = tester.widget<ChangeBadge>(find.byType(ChangeBadge).first);

      expect(badge.favourable, isFalse, reason: 'the panel decided for itself');
      expect(badge.points?.raw, '10', reason: 'the points channel never reached the badge');
    });

    testWidgets('asks for the comparison with every ranking, whatever the order', (tester) async {
      await start();
      await open(tester);

      final asked = client.questions.last;
      expect(asked['compare'], 'previous_period');
      expect(asked['dimensions'], ['customer']);
      expect(asked['metrics'], ['revenue']);
      expect(asked['sort'], 'revenue');
      expect(asked['direction'], 'desc');
      expect(asked['limit'], 10);
    });

    testWidgets('offers the file in the formats the platform writes', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Export'));
      await tester.pumpAndSettle();

      expect(find.text('CSV'), findsOneWidget);
      expect(find.text('XLSX'), findsOneWidget);
      expect(find.text('PDF'), findsOneWidget);

      // Ten rows of sixty-three: the whole ranking is worth offering as well as the page.
      expect(find.text('All 63 rows'), findsOneWidget);
    });

    testWidgets('asks for the file with the question that is on the screen', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Export'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('XLSX'));
      await tester.pumpAndSettle();

      expect(client.exports, hasLength(1));

      final asked = client.exports.single;
      final shown = client.questions.firstWhere((q) => q['dimensions'] != null);

      expect(asked['format'], 'xlsx');
      // The page in front of the reader unless they said otherwise.
      expect(asked['scope'], 'page');
      expect(asked['metrics'], shown['metrics']);
      expect(asked['dimensions'], shown['dimensions']);
      expect(asked['sort'], shown['sort']);
      expect(asked['direction'], shown['direction']);
      expect(asked['limit'], shown['limit']);
      expect(asked['compare'], 'previous_period');
    });

    testWidgets('carries the drill into the file, so it is the list being looked at', (
      tester,
    ) async {
      await start();
      await open(tester, dimensions: const ['brand', 'product']);

      await tester.tap(find.text('MDR'));
      await tester.pumpAndSettle();

      await tester.tap(find.text('Export'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('CSV'));
      await tester.pumpAndSettle();

      final asked = client.exports.single;

      expect(asked['dimensions'], ['product']);
      expect(asked['filters'], {
        'brand': [1],
      });
    });

    testWidgets('the whole ranking is taken only when it is asked for', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Export'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('All 63 rows'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('CSV'));
      await tester.pumpAndSettle();

      expect(client.exports.single['scope'], 'all');
    });

    testWidgets('a refused download says so rather than throwing', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Export'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('CSV'));
      await tester.pumpAndSettle();

      expect(find.textContaining('expired'), findsOneWidget);
    });

    testWidgets('sends identifiers and a window, never a query', (tester) async {
      await start();
      await open(tester);

      final asked = client.questions.last;
      expect(asked['range'], 'last_30_days');
      expect(asked.keys, isNot(contains('sql')));
      expect(asked.keys, isNot(contains('expression')));
      for (final value in asked.values) {
        expect('$value', isNot(contains('SELECT')));
      }
    });

    testWidgets('prints the server\'s figures, digit for digit', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('34,704.693'), findsOneWidget);
      expect(find.text('Medora Trading Co.'), findsOneWidget);
      expect(find.text('Delta Care Pharmacy'), findsOneWidget);
    });

    testWidgets('a row with nothing to compare against is marked New, not left blank', (
      tester,
    ) async {
      await start();
      await open(tester);

      // The recorded answer has eight rows whose comparison period held nothing. A
      // percentage cannot be worked out from zero, and the engine says so by name.
      expect(find.text('New'), findsWidgets);
      // The two rows that do have a comparison carry it instead.
      expect(find.textContaining('30.16%'), findsOneWidget);
      expect(find.textContaining('349.90%'), findsOneWidget);
    });

    testWidgets('says the page is of the whole ranking, not of what fitted', (tester) async {
      await start();
      await open(tester);

      // 'Revenue (orders)', not 'Revenue': the figure names the basis it is measured on,
      // and this sentence is the only place on the panel that repeats which figure was ranked.
      expect(
        find.textContaining('Showing 10 of 63 by revenue (orders), highest first'),
        findsOneWidget,
      );
      expect(find.textContaining('The whole period is ranked'), findsOneWidget);
    });

    testWidgets('names the currency and what the comparison is against', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('Figures in KWD'), findsOneWidget);
      expect(find.textContaining('30 days before this period'), findsOneWidget);
    });

    testWidgets('a ranking by movement asks for the movement, not for the amount', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Highest first'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Fastest growth').last);
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.questions.last['sort'], 'change_percent:revenue');
      expect(client.questions.last['direction'], 'desc');
    });

    testWidgets('the steepest fall is the same ranking read from the other end', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Highest first'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Steepest fall').last);
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.questions.last['sort'], 'change:revenue');
      expect(client.questions.last['direction'], 'asc');
    });

    testWidgets('drilling narrows the question and keeps the row as a chip', (tester) async {
      await start();
      await open(tester);

      // Group by brand: a brand has no page of its own, so its rows open here.
      await tester.tap(find.text('Customer'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Brand').last);
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('one level deeper, into Product'), findsOneWidget);

      await tester.tap(find.text('MDR'));
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final asked = client.questions.last;
      expect(asked['dimensions'], ['product']);
      expect(asked['filters'], {
        'brand': [1],
      });
      // The chips are the way back, and the row drilled into is one of them.
      expect(find.text('Everything'), findsOneWidget);
      expect(find.text('MDR'), findsOneWidget);
      expect(find.text('Medora Probiotic 50ct'), findsOneWidget);

      await tester.tap(find.text('Everything'));
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(client.questions.last.containsKey('filters'), isFalse);
    });

    testWidgets('a breakdown with a page of its own says so instead of promising a drilldown', (
      tester,
    ) async {
      await start();
      await open(tester);

      // Customers have a page; the hint must not offer to open the products inside one when
      // tapping a row goes to the customer instead.
      expect(find.textContaining('one level deeper'), findsNothing);
      expect(find.text('Tap a row to open its own page.'), findsOneWidget);
    });

    testWidgets('the reader\'s choice survives the next visit', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Revenue (orders)'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Orders').last);
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final prefs = await SharedPreferences.getInstance();
      expect(prefs.getStringList('premier.test.ranking'), [
        'customer',
        'order_count',
        'highest',
        '10',
      ]);
    });

    testWidgets('Arabic names the same choices in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('ما الذي يحرّكها'), findsOneWidget);
      expect(find.text('الأعلى أولاً'), findsOneWidget);
      expect(find.text('جديد'), findsWidgets);
    });
  });

  group('The trading calendar', () {
    late _EngineClient client;
    late AuthController auth;
    late FiltersController filters;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _EngineClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(
      WidgetTester tester, {
      String locale = 'en',
      List<String> dimensions = const ['customer', 'brand', 'product'],
    }) async {
      tester.view.physicalSize = const Size(900, 3000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: Scaffold(
            body: SingleChildScrollView(
              child: TradingCalendar(auth: auth, filters: filters),
            ),
          ),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('asks one daily question and ranks nothing', (tester) async {
      await start();
      await open(tester);

      final asked = client.questions.single;
      expect(asked['grain'], 'day');
      expect(asked['dimensions'], isEmpty);
      expect(asked['sort'], 'time');
      expect(asked['direction'], 'asc');
      expect(asked['totals'], isFalse);
    });

    testWidgets('names the busiest and the quietest trading day from the server\'s figures', (
      tester,
    ) async {
      await start();
      await open(tester);

      expect(find.text('Busiest day'), findsOneWidget);
      expect(find.text('8 Dec 2026'), findsOneWidget);
      expect(find.textContaining('69,497.556'), findsOneWidget);

      expect(find.text('Quietest trading day'), findsOneWidget);
      expect(find.text('19 Nov 2026'), findsOneWidget);
    });

    testWidgets('counts the days that held no trade rather than hiding them', (tester) async {
      await start();
      await open(tester);

      // Beside its name: a day of the calendar bears a number as well.
      expect(
        find.descendant(
          of: find.widgetWithText(EntryRow, 'Days with no trade'),
          matching: find.text('6'),
        ),
        findsOneWidget,
      );
    });

    testWidgets('says what one square is and what it is denominated in', (tester) async {
      await start();
      await open(tester);

      expect(find.text('One square to a day, in KWD.'), findsOneWidget);
    });

    testWidgets('a weekday share needs four turns of the week before it is drawn', (tester) async {
      await start();

      // Thirty days: four whole weeks and two days, which is enough.
      await open(tester);
      expect(find.text('Share by weekday'), findsOneWidget);

      // Ten days is not: each column would rest on one or two days, and the drawing would
      // dress noise up as a pattern.
      final whole = _fixture('analytics-daily');
      final rows = ((whole['data'] as Map)['rows'] as List).take(10).toList();
      client.daily = {
        ...whole,
        'data': {...(whole['data'] as Map).cast<String, dynamic>(), 'rows': rows},
      };
      filters.setPreset('last_7_days');
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('Share by weekday'), findsNothing);
    });

    testWidgets('refuses a period longer than a calendar can be read, and says why', (
      tester,
    ) async {
      await start();
      client.daily = _fixture('analytics-daily-year');

      await open(tester);

      // 365 days is within the limit and is drawn.
      expect(find.text('Busiest day'), findsOneWidget);

      // Past it, the panel says so rather than squeezing years into a strip.
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: Scaffold(
            body: SingleChildScrollView(
              child: TradingCalendar(auth: auth, filters: filters, maximumDays: 90),
            ),
          ),
        ),
      );
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.textContaining('longer than one can be read as a calendar'), findsOneWidget);
    });
  });
}
