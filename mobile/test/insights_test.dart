/// What needs the owner's attention, as the phone reads it and as it draws it.
///
/// Three things are worth a test here and they are all about honesty rather than layout.
/// First, that the finding survives the trip written: the title, the sentence and every
/// figure arrive as the server composed them, because a handset that formatted a dinar its
/// own way would be a second opinion about money. Second, that the ledger above the list can
/// never contradict the list — a severity filter that hid two findings must not leave "2
/// urgent" standing over an empty screen. Third, and the reason this screen exists, that
/// *nothing was found* and *we did not look* are two different answers and are never drawn
/// the same way.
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
import 'package:premier_dashboard/models/insights.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/insights_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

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

class _InsightsClient extends http.BaseClient {
  _InsightsClient({this.answer = 'insights-en'});

  /// Which recorded answer `/insights` gives, so one screen can be asked about a period
  /// where something was found, a period where nothing was, and a period half of whose
  /// checks could not run.
  final String answer;
  final List<Uri> asked = [];

  /// What `/insights` gives in place of the recorded answer.
  Map<String, dynamic>? instead;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/insights' => answer,
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : path == '/insights' && instead != null
        ? instead!
        : _fixture(name);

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
  group('InsightsAnswer', () {
    test('reads a period where something was found', () {
      final answer = InsightsAnswer.from(_fixture('insights-en'));

      expect(answer.insights, hasLength(4));
      expect(answer.ran, 6);
      expect(answer.urgent, 2);
      expect(answer.notable, 2);
      expect(answer.currency, 'KWD');
      expect(answer.state, 'ok');
      expect(answer.unavailable, isEmpty);
      expect(answer.withheld, isEmpty);

      // Every check finished, so every check is entitled to speak for the period.
      expect(answer.completed, 6);
      expect(answer.quiet, isFalse);
      expect(answer.noCompanies, isFalse);
    });

    test('the finding arrives written, figures included', () {
      final answer = InsightsAnswer.from(_fixture('insights-en'));
      final receivables = answer.insights.firstWhere((i) => i.kind == 'receivables_growth');

      expect(receivables.isUrgent, isTrue);
      expect(receivables.direction, 'up');
      expect(receivables.title, isNotEmpty);
      expect(receivables.body, isNotEmpty);
      // The arithmetic, in a sentence. A figure whose method cannot be read is a figure on
      // trust, so this is never allowed to be absent.
      expect(receivables.method, isNotEmpty);
      expect(receivables.route, '/finance');
      expect(receivables.query['view'], 'receivables');

      final keys = receivables.figures.map((f) => f.key).toList();
      expect(keys, contains('current'));
      expect(keys, contains('change_percent'));

      // Strings all the way to the screen: a double here would hand the phone a rounding
      // the backend took care to avoid.
      final current = receivables.figures.firstWhere((f) => f.key == 'current').value;
      expect(current, contains('KWD'));
      expect(current, contains(','));
    });

    test('a structured figure carries no bidi control characters', () {
      // The prose is isolated so a currency code cannot jump to the wrong end of an Arabic
      // sentence. The figures are not, because a screen aligns, compares and exports them.
      for (final insight in InsightsAnswer.from(_fixture('insights-ar')).insights) {
        for (final figure in insight.figures) {
          // Named by code point, not written out: an isolate in this file's own source
          // would be invisible to whoever reads the test next.
          for (final isolate in const [0x2066, 0x2068, 0x2069]) {
            expect(figure.value, isNot(contains(String.fromCharCode(isolate))));
          }
        }
      }
    });

    test('money inside an Arabic sentence is laid out left to right', () {
      // Measured rather than looked at. In an Arabic paragraph an un-isolated
      // `463,332.392 KWD` renders with the code at the wrong end, which reads as a bug and
      // is sometimes a different number. The server isolates the run; this proves the
      // handset honours it, by laying the sentence out and asking where the glyphs landed.
      final body = InsightsAnswer.from(_fixture('insights-ar')).insights
          .firstWhere((insight) => insight.kind == 'receivables_growth')
          .body;

      final digits = body.indexOf('463,332.392');
      final code = body.indexOf('KWD', digits);
      expect(digits, greaterThan(-1));
      expect(code, greaterThan(digits));
      // The isolate the server wrote, named by code point so it is visible in this source.
      expect(body.codeUnitAt(digits - 1), 0x2066);

      final painter = TextPainter(
        text: TextSpan(text: body, style: const TextStyle(fontSize: 14)),
        textDirection: TextDirection.rtl,
      )..layout(maxWidth: 1000);

      double leftOf(int start, int end) => painter
          .getBoxesForSelection(TextSelection(baseOffset: start, extentOffset: end))
          .map((box) => box.left)
          .reduce((a, b) => a < b ? a : b);

      expect(leftOf(digits, digits + 11), lessThan(leftOf(code, code + 3)));
    });

    test('a figure the detector could not fill, or one that is plumbing, is not evidence', () {
      final insight = Insight.from({
        'kind': 'revenue_shift',
        'severity': 'notable',
        'direction': 'down',
        'title': 'Revenue fell 12.0%',
        'body': 'Sentence.',
        'method': 'Method.',
        'figures': {
          'current': '1,000.000 KWD',
          'previous': null,
          'customer_id': {'id': 42},
          'companies': [1, 2],
          'change_percent': '-12.0%',
        },
      });

      expect(insight.figures.map((f) => f.key), ['current', 'change_percent']);
    });

    test('the ledger counts what came back, and the period keeps its own total', () {
      // Captured with `severity=informational`: two urgent findings exist in the period and
      // none of them matched. The screen must not print "2 urgent" over an empty list.
      final answer = InsightsAnswer.from(_fixture('insights-allclear-en'));

      expect(answer.insights, isEmpty);
      expect(answer.urgent, 0);
      expect(answer.notable, 0);
      expect(answer.ran, 6);
      expect(answer.completed, 6);
      expect(answer.quiet, isTrue);
      // A severity that matched nothing is still a period in which something was found.
      expect(answer.state, 'ok');
    });

    test('a check that could not finish is named, with its reason, and is not counted', () {
      final answer = InsightsAnswer.from(_fixture('insights-partial-en'));

      expect(answer.insights, isEmpty);
      expect(answer.ran, 6);
      expect(answer.unavailable.map((gap) => gap.kind), ['margin_compression', 'anomalous_period']);
      expect(answer.unavailable.first.reason, 'metric_unavailable');
      expect(answer.unavailable.first.explain('en'), contains('margin_percent'));
      expect(answer.unavailable.first.explain('ar'), contains('غير متاح'));

      // Four of six finished. They, and only they, are what "nothing was found" covers.
      expect(answer.completed, 4);
      expect(answer.quiet, isTrue);
    });

    test('a period where nothing could be checked is not a quiet period', () {
      final answer = InsightsAnswer.from({
        'data': <dynamic>[],
        'meta': {
          'ran': ['stale_data', 'revenue_shift'],
          'unavailable': {
            'stale_data': {
              'reason': 'not_synced',
              'said': {'en': 'Nothing has synchronised yet.'},
            },
            'revenue_shift': {
              'reason': 'too_little_history',
              'said': {'en': 'Two periods are needed.'},
            },
          },
          'withheld': <dynamic>[],
          'counts': {'urgent': 0, 'notable': 0, 'informational': 0},
          'state': 'ok',
        },
      });

      expect(answer.completed, 0);
      // Nothing is wrong and we did not look are different answers, and this is the second.
      expect(answer.quiet, isFalse);
      // The reason falls back to English rather than printing a key.
      expect(answer.unavailable.first.explain('ar'), 'Nothing has synchronised yet.');
    });

    test('a role that does not open a detector is told so, by name', () {
      final answer = InsightsAnswer.from(_fixture('insights-limited-en'));

      expect(answer.insights, hasLength(2));
      expect(answer.ran, 3);
      expect(answer.withheld, [
        'margin_compression',
        'receivables_growth',
        'customer_concentration',
      ]);
    });

    test('a reader with no company gets a state, not an empty success', () {
      final answer = InsightsAnswer.from({
        'data': <dynamic>[],
        'meta': {
          'companies': <dynamic>[],
          'currency': 'KWD',
          'ran': <dynamic>[],
          'withheld': <dynamic>[],
          'unavailable': <String, dynamic>{},
          'counts': {'urgent': 0, 'notable': 0, 'informational': 0},
          'found': {'urgent': 0, 'notable': 0, 'informational': 0},
          'state': 'no_companies',
        },
      });

      expect(answer.noCompanies, isTrue);
      expect(answer.quiet, isFalse);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _InsightsClient client;

    Future<void> start(String answer) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _InsightsClient(answer: answer);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 4200);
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
          home: InsightsScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('draws the finding the server wrote, with its figures', (tester) async {
      await start('insights-en');
      await open(tester);

      expect(find.text('What needs you'), findsOneWidget);
      expect(find.text('6 checks ran'), findsOneWidget);
      expect(find.text('2 urgent'), findsOneWidget);
      expect(find.text('2 worth a look'), findsOneWidget);

      expect(find.text('Receivables grew 129.9%'), findsOneWidget);
      expect(find.text('463,332.392 KWD'), findsWidgets);
      // The label is this app's word for the key, not the key itself.
      expect(find.text('Collection rate %'), findsWidgets);
      expect(find.text('collection_rate'), findsNothing);
    });

    testWidgets('two amounts are drawn, and no sentence says them a second time', (tester) async {
      await start('insights-en');
      await open(tester);

      // The first finding: what it is now and what it was, each once.
      expect(find.text('463,332.392 KWD'), findsOneWidget);
      expect(find.textContaining('463,332.392'), findsOneWidget);
      await tester.tap(find.text('How this was decided').first);
      await tester.pump();
      expect(find.textContaining('463,332.392'), findsNWidgets(2));
    });

    testWidgets('a count is not taken for said where its digits stand in a day', (tester) async {
      await start('insights-en');
      final answer = _fixture('insights-en');
      final last = (answer['data'] as List).last as Map<String, dynamic>;
      client.instead = {
        ...answer,
        'data': [
          {
            ...last,
            'title': 'One customer is late to order',
            'body': 'The last order was on 12 December 2026, which is 30% later than usual.',
            'figures': {'orders': 12, 'days_since': 30},
          },
        ],
      };
      await open(tester);

      expect(find.text('12'), findsOneWidget);
      expect(find.text('30'), findsOneWidget);
    });

    testWidgets('the method is there to be asked for, and is not shown unasked', (tester) async {
      await start('insights-en');
      await open(tester);

      expect(find.text('How this was decided'), findsWidgets);
      expect(find.textContaining('a balance, compared at two points'), findsNothing);

      await tester.tap(find.text('How this was decided').first);
      await tester.pumpAndSettle();

      expect(find.textContaining('compared at two points and never summed'), findsOneWidget);
    });

    testWidgets('nothing found says so, and says how much was looked at', (tester) async {
      await start('insights-allclear-en');
      await open(tester);

      expect(find.text('6 checks ran'), findsOneWidget);
      expect(find.text('Nothing needs you'), findsOneWidget);
      expect(find.text('6 checks finished and found nothing past its threshold.'), findsOneWidget);
      expect(find.text('Not checked'), findsNothing);
    });

    testWidgets('a half-checked period says both things', (tester) async {
      await start('insights-partial-en');
      await open(tester);

      // Not "Nothing needs you": two checks never finished, and they prove nothing.
      expect(find.text('Nothing needs you'), findsNothing);
      expect(find.text('Nothing found in what could be checked'), findsOneWidget);
      expect(find.text('4 checks finished and found nothing past its threshold.'), findsOneWidget);

      expect(find.text('Not checked'), findsOneWidget);
      // The kind names its basis: this check reads the BI engine's margin, on ordered
      // quantities, which is not the margin the dashboard card shows. See docs/v2/PROFIT.md.
      expect(find.text('Gross margin (orders)'), findsOneWidget);
      expect(find.textContaining('margin_percent) is not available'), findsOneWidget);
    });

    testWidgets('a narrowed role is told which checks it does not open', (tester) async {
      await start('insights-limited-en');
      await open(tester);

      expect(find.text('3 checks ran'), findsOneWidget);
      expect(find.text('Not checked'), findsOneWidget);
      // Every one of them is named, and the reason they share is said once.
      expect(find.text('Your role does not open the figures this check reads.'), findsOneWidget);
      expect(find.textContaining('Receivables'), findsOneWidget);
    });

    testWidgets('Arabic reads the server\'s Arabic, not an English fallback', (tester) async {
      await start('insights-ar');
      await open(tester, locale: 'ar');

      expect(find.text('ما يستحق الانتباه'), findsOneWidget);
      // Strengthened: this asserted the count bare. The call site passed `{'n': '${ran}'}`
      // over the top of what `Strings.plural` had already rendered, which threw away both
      // the grouping and — here — the bidi isolate that keeps the digits from resolving
      // against the Arabic around them. The isolate is the point of the assertion now.
      expect(find.text('أُجريت ${_isolatedCount('6')} فحوص'), findsOneWidget);
      expect(find.text('كيف تقرّر هذا'), findsWidgets);
      // The finding itself was composed in Arabic on the server.
      expect(find.textContaining('الذمم المدينة نمت'), findsOneWidget);
    });

    testWidgets('asks the reader\'s own period', (tester) async {
      await start('insights-en');
      await open(tester);

      final call = client.asked.firstWhere((u) => u.path.endsWith('/insights'));

      expect(call.queryParameters['range'], 'last_30_days');
      expect(call.queryParameters['tax'], 'excluding');
      // No currency unless the reader picked one: the server's own reporting currency is
      // the right default, and sending a guess here would override it.
      expect(call.queryParameters.containsKey('currency'), isFalse);
    });
  });
}

/// A count as `Strings.plural` renders it in Arabic: grouped, and inside a first-strong
/// isolate so the digits keep their own direction inside the sentence.
///
/// Written as escapes rather than pasted: the analyzer rejects a literal U+2068 in source,
/// because a code point that reorders the line it sits on makes the file read differently
/// from how it compiles. `widget_test.dart` names its own copy `_n` for the same reason.
String _isolatedCount(String digits) => '\u2068$digits\u2069';
