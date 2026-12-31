/// Budgets, as the phone reads them — V3 §37.
///
/// A budget is the owner's plan; an actual is a measurement. Everything tested here is about
/// keeping those two apart: the standing sentence that a plan is never an accounting figure,
/// the straight-line "expected by today" that is not a forecast, the measurement's own caveat
/// about the lines it could be computed over, and the year that says how much of itself is
/// budgeted before it reports 644% of plan.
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
import 'package:premier_dashboard/models/budgets.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Digits;
import 'package:premier_dashboard/ui/screens/budgets_screen.dart';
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

class _BudgetClient extends http.BaseClient {
  _BudgetClient({this.budgets});

  final Map<String, dynamic>? budgets;
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final body = switch (path) {
      '/budgets' => budgets ?? _fixture('budgets'),
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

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
  group('the book', () {
    test('carries the standing caveat that a plan is not a record', () {
      final book = BudgetBook.from(_fixture('budgets'));

      expect(book.rows, hasLength(4));
      expect(book.currency, 'KWD');
      expect(book.warnings.map((w) => w.code), contains('a_budget_is_a_plan_and_not_a_record'));

      final warning = book.warnings.first;
      expect(warning.text(false), contains('never written to Odoo'));
      expect(warning.text(true), isNotEmpty);
    });

    test('a period keeps the plan, the measurement and the distance apart', () {
      final book = BudgetBook.from(_fixture('budgets'));
      final period = book.rows.first.periods.first;

      expect(period.budget.isAvailable, isTrue);
      expect(period.budget.raw, '980000.000');
      expect(period.actual.raw, '212449.360');
      expect(period.variance.raw, '-767550.640');
      expect(period.status, 'at_risk');
      expect(period.favourable, isFalse);

      // The measurement says what it could be computed over. That sentence travels with the
      // figure rather than living in a definitions page.
      expect(period.actual.isEstimate, isTrue);
      expect(period.actual.basisIn(false), contains('that carry a cost recorded at the time'));
      expect(period.actual.basisIn(true), isNotEmpty);
    });

    test('expected-by-today is straight-line and says so', () {
      final book = BudgetBook.from(_fixture('budgets'));
      final expected = book.rows.first.periods.first.expectedToDate!;

      expect(expected.isEstimate, isTrue);
      expect(expected.basisIn(false), 'Straight-line: 18 of 31 days of this period have passed.');
      expect(expected.basisIn(true), isNotEmpty);
      // Elapsed days are the whole of its reasoning, and the window carries them too.
      expect(book.rows.first.periods.first.window.daysElapsed, 18);
      expect(book.rows.first.periods.first.window.daysTotal, 31);
      expect(book.rows.first.periods.first.window.isComplete, isFalse);
    });

    test('a year says how much of itself is budgeted before it reports achievement', () {
      final book = BudgetBook.from(_fixture('budgets'));
      final year = book.rows.first.year!;

      expect(year.fiscalYear, 2026);
      // One month of plan against a year of trading. Without this figure the 644% below is a
      // triumph; with it, it is a comparison of unlike things.
      expect(year.periodsBudgeted, 1);
      expect(year.achievementPercent?.raw, '644.24');
      expect(year.daysElapsed, 352);

      // The run rate is an estimate, and its basis disowns being a forecast of trade.
      expect(year.forecast?.isEstimate, isTrue);
      expect(year.forecast?.basisIn(false), contains('Not a forecast of future trading'));
      expect(year.forecastVariance?.isEstimate, isTrue);
    });

    test('a subject names the figure, the scope and which way is good', () {
      final book = BudgetBook.from(_fixture('budgets'));
      final subject = book.rows.first.subject;

      expect(subject.measure, 'gross_profit');
      expect(subject.measureText(false), 'Gross profit (orders)');
      expect(subject.measureText(true), 'إجمالي الربح (حسب أوامر البيع)');
      expect(subject.scope, 'company');
      expect(subject.subjectText(false), 'Cedarline Medical Supplies');
      expect(subject.direction, 'earn');
      expect(subject.periodType, 'month');
    });

    test(
      'a budget for costs says how much of it is gone, and an unknown one is neither good nor bad',
      () {
        final known = BudgetPeriod.from({
          'consumption_percent': {'state': 'ok', 'value': '37.50', 'unit': 'percent'},
          'favourable': true,
          'status': 'on_track',
        });
        final unknown = BudgetPeriod.from({
          'consumption_percent': {
            'state': 'unavailable',
            'value': null,
            'reason': 'accounts_not_classified',
          },
          'favourable': null,
          'status': 'unknown',
        });

        expect(known.share?.raw, '37.50');
        expect(known.favourable, isTrue);
        expect(unknown.share, isNull);
        expect(unknown.favourable, isNull);
      },
    );
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _BudgetClient client;

    Future<void> start({Map<String, dynamic>? budgets}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _BudgetClient(budgets: budgets);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en', double wide = 900}) async {
      tester.view.physicalSize = Size(wide, 6000);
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
          home: BudgetsScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    /// Opens what lies folded under these words, the first of them that stands there.
    Future<void> unfold(WidgetTester tester, Finder said) async {
      await tester.ensureVisible(said.first);
      await tester.tap(said.first);
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('says under the lead that a plan is no record, before any other plan', (
      tester,
    ) async {
      await start();
      await open(tester, wide: 390);

      expect(find.text('Budgets'), findsOneWidget);
      final line = find.text('What you planned, against what the ledger recorded.');
      expect(line, findsOneWidget);
      final others = BudgetBook.from(_fixture('budgets')).rows.skip(1).first.subject;
      expect(
        tester.getTopLeft(line).dy,
        lessThan(tester.getTopLeft(find.text(others.measureText(false)).last).dy),
      );

      await unfold(tester, line);
      expect(find.textContaining('never written to Odoo'), findsOneWidget);
    });

    testWidgets('shows plan, actual and the straight-line expectation together', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Planned'), findsWidgets);
      expect(find.text('Actual'), findsWidgets);
      expect(find.text('Expected by today'), findsWidgets);
      for (final fold in ['Actual', 'Expected by today']) {
        if (find.textContaining('Straight-line: 18 of 31 days').evaluate().isEmpty) {
          await unfold(tester, find.textContaining(fold).last);
        }
      }
      expect(find.textContaining('Straight-line: 18 of 31 days'), findsWidgets);
      // The word beside the colour, so a printed export carries the judgement too.
      expect(find.text('Unfavourable'), findsWidgets);
      expect(find.text('At risk'), findsWidgets);
    });

    testWidgets('cost under its plan is good news and sales under theirs are not', (tester) async {
      Map<String, dynamic> money(String value) => {
        'state': 'ok',
        'value': value,
        'currency': 'KWD',
        'decimals': 3,
      };
      // Both are 100 under a plan of 1,000: one was to be spent, the other to be earned.
      Map<String, dynamic> plan(String direction, bool welcome) => {
        'subject': {
          'company_id': 1,
          'company': 'Example Trading',
          'measure': direction == 'spend' ? 'operating_expenses' : 'invoiced_total',
          'direction': direction,
          'measure_label': direction,
          'currency': 'KWD',
        },
        'periods': [
          {
            'id': welcome ? 1 : 2,
            'period': {'start': '2026-11-01', 'end': '2026-11-30', 'is_complete': true},
            'budget': money('1000.000'),
            'actual': money('900.000'),
            'variance': money('-100.000'),
            'favourable': welcome,
            'status': 'met',
          },
        ],
      };
      // The lead stands on black in both themes.
      final colors = {true: Shades.dark.inflow, false: Shades.dark.outflow};

      for (final (direction, welcome, word) in const [
        ('spend', true, 'Favourable'),
        ('earn', false, 'Unfavourable'),
      ]) {
        await start(
          budgets: {
            'data': [plan(direction, welcome)],
            'meta': <String, dynamic>{},
          },
        );
        await open(tester);

        final said = tester.widget<Text>(find.text(word));
        expect(said.style?.color, colors[welcome], reason: direction);
        final figure = tester
            .widgetList<Digits>(find.byType(Digits))
            .singleWhere((one) => '${one.value}'.startsWith('-'));
        expect(figure.style?.color, colors[welcome], reason: direction);
        await tester.pumpWidget(const SizedBox());
      }
    });

    testWidgets('a year states how much of itself carries a plan', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Fiscal year 2026'), findsWidgets);
      await unfold(tester, find.text('What you planned, against what the ledger recorded.'));
      await unfold(tester, find.text('Year end at this rate').last);
      expect(
        find.textContaining('a year with one month set is compared against one month'),
        findsWidgets,
      );
      expect(find.textContaining('Not a forecast of future trading'), findsWidgets);
    });

    testWidgets('no budget at all is an empty state, not an empty table', (tester) async {
      await start(budgets: {'data': <dynamic>[], 'meta': <String, dynamic>{}});
      await open(tester);

      expect(find.text('No budget set'), findsOneWidget);
      expect(
        find.text('Add a budget to compare a plan against the recorded figures.'),
        findsOneWidget,
      );
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('الموازنات'), findsOneWidget);
      expect(find.text('ما خطّطت له، مقابل ما سجّله الدفتر.'), findsOneWidget);
      expect(find.text('المتوقَّع حتى اليوم'), findsWidgets);
      // A heading holds the digits in their own direction.
      expect(find.text('السنة المالية \u20662026\u2069'), findsWidgets);
    });
  });
}
