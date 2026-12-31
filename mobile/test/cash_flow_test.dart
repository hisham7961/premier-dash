/// Cash flow, as the phone reads it and as it draws it — V3 §32.
///
/// The statement is not a forecast of trade and the screen has one job beyond printing it:
/// never letting a reader take it for one. So the tests are about the things that would be
/// read wrongly if they went missing — the lowest balance rather than the closing one, the
/// date it is reached, whether the balance ever goes under at all, whether it only goes under
/// once the owner's own assumptions are applied, and the sentences saying what the statement
/// cannot see.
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
import 'package:premier_dashboard/models/planning.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Finger, Signs;
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';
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

class _CashClient extends http.BaseClient {
  _CashClient({this.basis, this.workedOutAt});

  /// When the server says the statement it kept was worked out.
  final String? workedOutAt;

  /// Overrides the captured statement's own basis, so one fixture can be asked for as both
  /// `expected` — where a scenario shifts a settlement date — and `confirmed`, where it has
  /// nothing to shift.
  final String? basis;

  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/cash-flow' => 'cash-flow',
      '/analytics/cash-flow/assumptions' => 'cash-flow-assumptions',
      _ => null,
    };

    var body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    if (name == 'cash-flow' && workedOutAt != null) {
      final data = (body['data'] as Map).cast<String, dynamic>();
      body = {
        ...body,
        'data': {...data, 'worked_out_at': workedOutAt},
      };
    }

    if (name == 'cash-flow' && basis != null) {
      final data = (body['data'] as Map).cast<String, dynamic>();
      body = {
        ...body,
        'data': {...data, 'basis': basis},
      };
    }

    // A case somebody asked for comes back with what it means.
    if (request.url.queryParameters['scenario'] case final asked? when name == 'cash-flow') {
      body = {
        ...body,
        'data': {...(body['data'] as Map).cast<String, dynamic>(), 'scenario': asked},
        'meta': {
          ...(body['meta'] as Map).cast<String, dynamic>(),
          'scenario_definition': {'en': 'What $asked means.', 'ar': 'معنى $asked.'},
        },
      };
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
  group('the statement', () {
    test('carries the lowest balance and the date it is reached', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      // Not the closing balance: a plan that ends well having passed through nothing in week
      // three is not a plan that works, and the minimum is the figure an owner acts on.
      expect(plan.minimumCash.isAvailable, isTrue);
      expect(plan.minimumOn, '2026-12-18');
      expect(plan.openingCash.isAvailable, isTrue);
      expect(plan.closingCash.isAvailable, isTrue);
      expect(plan.currency, 'KWD');
      // The figures stay strings all the way through, at the currency's own precision.
      expect(plan.minimumCash.raw, isA<String>());
      expect(plan.minimumCash.decimals, 3);
    });

    test('says when the balance first goes under, and whether it does at all', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.hasShortfall, isTrue);
      expect(plan.firstShortfall, '2026-12-18');
      expect(plan.shortfalls, isNotEmpty);
      expect(plan.shortfalls.first.bucket, isNotEmpty);
    });

    test('keeps the owner assumptions on a chain of their own', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.hasAssumptions, isTrue);
      // A second closing and a second minimum, not a correction of the first: an owner must
      // be able to read the ledger's own answer beside the one their guesses produce.
      expect(plan.closingWithAssumptions, isNotNull);
      expect(plan.minimumWithAssumptions, isNotNull);
      expect(plan.assumptionsApartText(false), isNotEmpty);
      expect(plan.assumptionsApartText(true), isNotEmpty);
    });

    test('carries every warning in both languages', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.warnings, isNotEmpty);
      expect(plan.warnings.map((w) => w.code), contains('no_sales_are_forecast'));

      for (final warning in plan.warnings) {
        expect(warning.text(false), isNotEmpty, reason: '${warning.code} has no English');
        expect(warning.text(true), isNotEmpty, reason: '${warning.code} has no Arabic');
      }
    });

    test('a bucket keeps its inferred cost out of the measured outflow', () {
      final plan = CashStatement.from(_fixture('cash-flow'));
      final bucket = plan.buckets.first;

      expect(plan.buckets, hasLength(30));
      expect(bucket.opening.isAvailable, isTrue);
      expect(bucket.inflow.isAvailable, isTrue);
      expect(bucket.outflow.isAvailable, isTrue);
      expect(bucket.closing.isAvailable, isTrue);

      // An assumed cost is an estimate the server badges as one, and it is never inside the
      // outflow figure: the two arrive apart and must stay apart.
      final assumed = plan.buckets.map((b) => b.assumedOutflow).whereType<Metric>();
      expect(assumed, isNotEmpty);
      expect(assumed.every((m) => m.isEstimate || !m.isAvailable), isTrue);
    });

    test('names what it counts and what it would count instead', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.basis, 'expected');
      expect(plan.scenario, 'base');
      expect(plan.bases, containsAll(['confirmed', 'expected']));
      expect(plan.scenarios, containsAll(['optimistic', 'base', 'conservative']));
      expect(plan.horizonPresets, [30, 60, 90]);
      // The sentence that keeps `expected` honest: the amount is real, the timing is not.
      expect(plan.basisMeaning(false), contains('timing is an estimate'));
      expect(plan.basisMeaning(true), isNotEmpty);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _CashClient client;

    Future<void> start({String? basis, String? workedOutAt}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _CashClient(basis: basis, workedOutAt: workedOutAt);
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
          home: CashFlowScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> press(WidgetTester tester, Finder what) async {
      await tester.tap(what);
      await tester.pumpAndSettle();
    }

    /// What the statement is worked out by stands in one line, and opens a sheet with all of it.
    Future<void> openWays(WidgetTester tester) => press(tester, find.byIcon(Signs.tune));

    testWidgets('leads on the lowest balance, not the closing one', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Cash flow plan'), findsOneWidget);
      expect(find.text('Lowest cash balance in the horizon'), findsOneWidget);
      expect(find.textContaining('Reached on'), findsOneWidget);
      // And the fact an owner acts on, in a word rather than only a colour.
      expect(find.textContaining('First below zero on'), findsOneWidget);
    });

    testWidgets('says what the statement cannot see before its periods, one press away', (
      tester,
    ) async {
      await start();
      await open(tester);

      final line = find.text('What these balances leave out');
      expect(
        tester.getTopLeft(line).dy,
        lessThan(tester.getTopLeft(find.text('Closing balance by bucket')).dy),
      );
      await press(tester, line);
      expect(find.textContaining('contains no forecast of sales'), findsOneWidget);
      // And that a closing balance here is not the bank's.
      expect(find.text('Closing with assumptions'), findsOneWidget);
    });

    testWidgets('the horizon the reader picks is the horizon it asks for', (tester) async {
      await start();
      await open(tester);

      await openWays(tester);
      await press(tester, find.text('60 days'));

      final asked = client.asked.where((u) => u.path.endsWith('/cash-flow')).toList();
      expect(asked, isNotEmpty);
      expect(asked.last.queryParameters['horizon'], '60');
    });

    testWidgets('the expected basis offers the scenarios and says what one means', (tester) async {
      // The sentence the server writes for the scenario in force was parsed into
      // `CashStatement.scenarioMeaning()` and read by nothing, so the handset offered three
      // scenarios and never said what any of them meant.
      await start(basis: 'expected');
      await open(tester);
      await openWays(tester);

      expect(find.text('optimistic'), findsOneWidget);
      expect(find.text('conservative'), findsOneWidget);
      expect(find.textContaining('settle at the median of their measured delay'), findsOneWidget);
    });

    testWidgets('a scenario says what it means as soon as it is chosen', (tester) async {
      await start(basis: 'expected');
      await open(tester);
      await openWays(tester);
      await press(tester, find.text('optimistic'));

      expect(find.text('What optimistic means.'), findsOneWidget);
      expect(find.textContaining('settle at the median of their measured delay'), findsNothing);
    });

    testWidgets('the confirmed basis offers no scenario, and says why', (tester) async {
      // A scenario shifts an expected settlement date, so on the confirmed basis — which
      // takes each document's own — it shifts nothing: measured against the engine, all
      // three scenarios give identical closing balances there. Three chips over three
      // identical sets of figures are a confident claim about a range nobody measured.
      await start(basis: 'confirmed');
      await open(tester);
      await openWays(tester);

      expect(find.text('optimistic'), findsNothing);
      expect(find.text('conservative'), findsNothing);
      expect(
        find.textContaining('changes nothing on the confirmed basis'),
        findsOneWidget,
        reason: 'a control that is absent has to say why, or the reader looks for it',
      );
    });

    testWidgets('says since when the statement is kept, and nothing where nobody said', (
      tester,
    ) async {
      final foot = find.textContaining('Mirrored');
      final since = find.textContaining('The statement was worked out on');
      Future<void> down() =>
          tester.scrollUntilVisible(foot, 900, scrollable: find.byType(Scrollable).first);

      await start(workedOutAt: '2026-12-22T05:05:00+00:00');
      await open(tester);
      await down();
      expect(since, findsOneWidget);

      await tester.pumpWidget(const SizedBox());
      await start();
      await open(tester);
      await down();
      expect(since, findsNothing);
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('خطة التدفق النقدي'), findsOneWidget);
      expect(find.text('أدنى رصيد نقدي خلال المدى'), findsOneWidget);
    });
  });

  // ── The chart that exists to show a shortfall ─────────────────────────────────────────

  group('the closing-balance chart', () {
    /// The drawing as the cash-flow screen builds it, one point per bucket, `null` where the closing balance was
    /// not available: the steps by their bucket, where nothing is, and how high the drawing is.
    Future<({Map<int, double> steps, Set<int> joins, double nothing, double high})> draw(
      WidgetTester tester,
      List<String?> closings,
    ) async {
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
            body: SizedBox(
              height: 300,
              child: TrendChart(
                isBalance: true,
                points: [
                  for (var i = 0; i < closings.length; i++)
                    {
                      'bucket': '2026-12-${(i + 1).toString().padLeft(2, '0')}',
                      'value': closings[i],
                    },
                ],
                currency: 'KWD',
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final drawn = tester.widget<CustomPaint>(
        find.descendant(of: find.byType(Finger), matching: find.byType(CustomPaint)).first,
      );
      final canvas = TestRecordingCanvas();
      final size = tester.getSize(find.byWidget(drawn));
      drawn.painter!.paint(canvas, size);

      final slot = size.width / closings.length;
      final steps = <int, double>{};
      final joins = <int>{};
      final rules = <double>[];
      for (final one in canvas.invocations.map((one) => one.invocation)) {
        final given = one.positionalArguments;
        if (one.memberName == #drawLine) {
          final (from, to) = (given[0] as Offset, given[1] as Offset);
          from.dy == to.dy
              ? steps[(from.dx / slot).round()] = from.dy
              : joins.add((from.dx / slot).round());
        } else if (one.memberName == #drawRect && (given[0] as Rect).width == size.width) {
          rules.add((given[0] as Rect).top);
        }
      }

      // The first rule is the most there was, the second is nothing.
      return (steps: steps, joins: joins, nothing: rules[1], high: size.height);
    }

    testWidgets('a series that crosses zero is drawn below zero', (tester) async {
      final data = await draw(tester, ['5000.000', '-2000.000', '-9000.000']);

      expect(data.steps[0], lessThan(data.nothing));
      expect(data.steps[1], greaterThan(data.nothing));
      expect(data.steps[2], greaterThan(data.steps[1]!));
      expect(data.steps[2], lessThan(data.high));
    });

    testWidgets('a wholly negative horizon is inside its own drawing', (tester) async {
      // The three figures are the shipped fixture's own: every one of the thirty closing
      // balances in tools/screens/fixtures/cash-flow.json is negative.
      final data = await draw(tester, ['-4666567.605', '-4665788.645', '-4629603.497']);

      expect(data.steps, hasLength(3));
      for (final at in data.steps.values) {
        expect(at, inInclusiveRange(data.nothing, data.high));
      }
    });

    testWidgets('zero is drawn, so which side of it the line is on can be read', (tester) async {
      final data = await draw(tester, ['-500.000', '-400.000', '-300.000']);

      expect(data.nothing, inInclusiveRange(0, data.high));
      expect(
        data.steps.values.every((at) => at > data.nothing),
        isTrue,
        reason: 'a negative balance is only readable against the nothing it is below',
      );
    });

    testWidgets('a series of magnitudes still starts at zero', (tester) async {
      // A magnitude is drawn from zero, so a 3% rise is not drawn as a doubling.
      final data = await draw(tester, ['1000.000', '1100.000', '1050.000']);
      double high(int at) => data.nothing - data.steps[at]!;

      expect(high(1) / high(0), moreOrLessEquals(1.1, epsilon: 0.001));
      expect(high(2) / high(0), moreOrLessEquals(1.05, epsilon: 0.001));
    });

    testWidgets('a bucket with no closing balance is a gap, not a join', (tester) async {
      // The call site passes `isAvailable ? raw : null`. A dropped null would both remove the
      // gap and re-index the rest, so that they were redrawn closer together.
      final data = await draw(tester, ['5000.000', null, '7000.000', '8000.000']);

      expect(data.steps.keys, unorderedEquals([0, 2, 3]));
      // The step from the third to the fourth is drawn, and nothing across the hole.
      expect(data.joins, {3});
    });
  });
}
