/// A scenario of the compliance simulator laid beside the bills on a handset.
///
/// What has to hold: what is counted of it is the server's to say; what is not counted is listed
/// with the reason; the ledger's own balances stand apart from it; and a statement without the
/// scenario somebody asked for is never shown as its answer.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _path = '/analytics/cash-flow';

Json _dirhams(String value) => {...estimate(value), 'currency': 'AED', 'decimals': 2};

Json _payment([Json over = const {}]) => {
  'key': 'duty',
  'label': 'Customs duty',
  'label_ar': 'الرسوم الجمركية',
  'amount': _dirhams('9250.00'),
  'counted': estimate('757.026'),
  'counted_at_the_top_of_its_range': false,
  'on': '2027-02-05',
  'placement': 'in_window',
  'why_undated': null,
  'why_undated_ar': null,
  ...over,
};

final _onImporting = _payment({
  'key': 'import_tax',
  'label': 'Tax on importing',
  'label_ar': 'ضريبة الاستيراد',
  'amount': _dirhams('9712.50'),
  'counted': estimate('794.876'),
});

final _undated = _payment({
  'key': 'employer',
  'label': 'Employer contributions',
  'label_ar': 'اشتراكات صاحب العمل',
  'amount': _dirhams('85560.00'),
  'counted': estimate('7002.281'),
  'on': null,
  'placement': 'undated',
  'why_undated': 'They are paid through the year, and no rule here says on which days.',
  'why_undated_ar': 'تُدفع خلال السنة، ولا قاعدة هنا تحدّد الأيام.',
});

Json _plan([Json over = const {}]) => {
  'id': 3,
  'name': 'A container through Jebel Ali',
  'scenario_type': 'import',
  // Not what the two counted payments add up to: the phone adds nothing up.
  'expected_out': estimate('1551.111'),
  'undated': 1,
  'outside': 0,
  'converted_on': '2026-12-22',
  'stratum': 'assumed',
  'items': [_payment(), _onImporting, _undated],
  ...over,
};

Json _bucket(String day, String closing, String supposed, {String assumed = '0.000'}) => {
  'bucket': day,
  'opening': money('900.000'),
  'inflow': money('0.000'),
  'outflow': money('100.000'),
  'closing': money(closing),
  'assumed_outflow': estimate(assumed),
  'supposed_outflow': estimate('0.000'),
  'closing_with_assumptions': money(supposed),
};

Json _statement([Json? scenario]) => {
  'data': {
    'horizon': {'as_of': '2026-12-22', 'to': '2027-03-21', 'days': 90, 'grain': 'week'},
    'basis': 'expected',
    'scenario': 'base',
    'opening_cash': money('900.000'),
    'closing_cash': money('800.000'),
    'minimum_cash': money('800.000'),
    'minimum_on': '2027-01-30',
    'first_shortfall': null,
    'has_assumptions': scenario != null,
    'closing_cash_with_assumptions': money('-751.902'),
    'minimum_cash_with_assumptions': money('-751.902'),
    'shortfall_only_with_assumptions': scenario != null,
    'buckets': [
      _bucket('2027-01-23', '850.000', '850.000'),
      _bucket('2027-01-30', '800.000', '-751.902', assumed: '12500.500'),
    ],
    'inputs': {'legal_scenario': scenario},
    'warnings': [
      {'code': 'no_sales_are_forecast', 'en': 'No sales are forecast.', 'ar': 'لا توقّع للمبيعات.'},
      if (scenario != null)
        {
          'code': 'a_scenario_is_supposed',
          'en': 'The scenario you added is a supposition.',
          'ar': 'السيناريو الذي أضفته افتراض.',
        },
    ],
  },
  'meta': {
    'currency': 'KWD',
    'currency_decimals': 3,
    'horizon_presets': [30, 60, 90],
    'bases': ['confirmed', 'expected'],
    'scenarios': ['base'],
  },
};

/// The statement with the scenario [beside] it, which the server answers with [scenario].
Future<LegalScreen> _open(
  WidgetTester tester, {
  int? beside = 3,
  Json? scenario,
  Object? instead,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openLegalScreen(
  tester,
  LegalModule.simulator,
  answers: {
    _path: (Asked asked) => asked.query['legal_scenario'] == null
        ? _statement()
        : instead ?? _statement(scenario ?? _plan()),
    '$_path/assumptions': {'data': <Object>[], 'meta': <String, dynamic>{}},
  },
  permissions: const ['finance.view', 'legal.view'],
  locale: locale,
  textScale: textScale,
  brightness: brightness,
  page: (auth, filters) => CashFlowScreen(auth: auth, filters: filters, legalScenario: beside),
);

List<(String?, String?)> _askedOf(LegalScreen page) => [
  for (final one in page.asked)
    if (one.path == _path) (one.query['legal_scenario'], one.query['horizon']),
];

void main() {
  testWidgets('a scenario is laid beside the bills with what is counted of it, and taken off', (
    tester,
  ) async {
    final page = await _open(tester);
    expect(page.says('A container through Jebel Ali'), isTrue);
    expect(page.reads(['Counted in this statement', '1,551.111 KWD']), isTrue);
    expect(page.says('Counted here: 2 of 3'), isTrue);
    // Said of the scenario and beside it, not among what the statement cannot see.
    expect(page.times('The scenario you added is a supposition.'), 1);
    expect(page.says('No sales are forecast.'), isTrue);

    await page.tap('What it would cost, and when');
    expect(
      page.reads(['Customs duty', '9,250.00 AED', '5 Feb 2027', 'Counted as', '757.026 KWD']),
      isTrue,
    );
    expect(
      page.reads([
        'Employer contributions',
        '85,560.00 AED',
        'No date',
        'Counted as',
        'Not counted',
      ]),
      isTrue,
    );
    expect(page.says('Employer contributions: They are paid through the year'), isTrue);
    expect(page.says('Converted at the exchange rates of 22 Dec 2026.'), isTrue);

    await page.tap('Take it off');
    expect(page.says('Jebel Ali'), isFalse);
    expect(page.says('supposition'), isFalse);
    expect(_askedOf(page), [('3', '90'), (null, '90')]);
  });

  testWidgets('a period says what it closes on with the scenario, once the two part', (
    tester,
  ) async {
    final page = await _open(tester);
    // The statement's own line, and the one week the two chains differ in.
    expect(page.times('Closing with assumptions'), 2);
    expect(page.reads(['Closing with assumptions', '−751.902 KWD']), isTrue);
    // An assumed cost is an amount like any other, and a week without one has no line for it.
    expect(page.reads(['Assumed cost', '12,500.500 KWD']), isTrue);
    expect(page.times('Assumed cost'), 1);
  });

  testWidgets('a payment in the statement’s own currency is not given twice', (tester) async {
    final page = await _open(
      tester,
      scenario: _plan({
        'items': [
          _payment({'amount': estimate('757.026')}),
        ],
      }),
    );
    await page.tap('What it would cost, and when');
    expect(page.reads(['Customs duty', '757.026 KWD', '5 Feb 2027']), isTrue);
    expect(page.says('Counted as'), isFalse);
    expect(page.says('Counted here'), isFalse);
    expect(page.says('exchange rates'), isFalse);
  });

  testWidgets('what falls outside the statement says so, and nothing counted is no nought', (
    tester,
  ) async {
    final page = await _open(
      tester,
      scenario: _plan({
        'expected_out': estimate('0.000'),
        'undated': 0,
        'outside': 2,
        'items': [
          _payment({'placement': 'beyond_the_horizon', 'on': '2027-05-01'}),
          _payment({'placement': 'before_the_statement_begins', 'on': '2026-11-01'}),
        ],
      }),
    );
    expect(page.says('Counted in this statement'), isFalse);
    expect(page.says('Counted here: 0 of 2'), isTrue);

    await page.tap('What it would cost, and when');
    expect(page.says('1 May 2027, after this statement ends'), isTrue);
    expect(page.says('1 Nov 2026, before this statement begins'), isTrue);
  });

  testWidgets('a range is counted at its highest, and says that it is', (tester) async {
    final page = await _open(
      tester,
      scenario: _plan({
        'items': [
          _payment({
            'amount': money('700.000', {
              'state': 'range',
              'value': null,
              'low': '700.000',
              'high': '900.000',
            }),
            'counted': estimate('900.000'),
            'counted_at_the_top_of_its_range': true,
          }),
        ],
      }),
    );
    await page.tap('What it would cost, and when');
    expect(page.reads(['Counted as', '900.000 KWD']), isTrue);
    expect(page.says('Where an amount is a range, its highest figure is counted.'), isTrue);
  });

  testWidgets('one that cannot be laid in is said to be missing, and the statement waits', (
    tester,
  ) async {
    const why = 'A rule has been replaced since this was worked out: Customs duty.';

    for (final (status, body, reason) in [
      (
        422,
        {
          'error': 'unprocessable',
          'message': why,
          'message_ar': 'استُبدلت قاعدة.',
          'problems': ['a_pinned_rule_version_is_no_longer_in_force'],
          'details': [
            {
              'code': 'a_pinned_rule_version_is_no_longer_in_force',
              'en': why,
              'ar': 'استُبدلت قاعدة.',
            },
          ],
        },
        why,
      ),
      (
        404,
        {'error': 'not_found', 'message': 'That does not exist.'},
        'it is about a company you are not viewing now.',
      ),
    ]) {
      final page = await _open(tester, instead: (status, body));
      expect(page.says('This scenario cannot be laid beside your bills'), isTrue);
      expect(page.says(reason), isTrue, reason: '$status');
      expect(page.says('Lowest cash balance'), isFalse);

      await page.tap('Show the statement without it');
      expect(page.says('Lowest cash balance'), isTrue);
    }
  });

  testWidgets('a statement nobody added a scenario to asks for none', (tester) async {
    final page = await _open(tester, beside: null);
    expect(_askedOf(page), [(null, '90')]);
    expect(page.says('Closing with assumptions'), isFalse);
  });

  testWidgets('in Arabic its figures stand still and its reasons are in Arabic', (tester) async {
    final page = await _open(
      tester,
      locale: 'ar',
      scenario: _plan({
        'items': [
          _payment({'placement': 'beyond_the_horizon', 'on': '2027-05-01'}),
          _payment({
            'key': 'rent',
            'amount': unavailable('not_permitted'),
            'counted': unavailable('not_permitted'),
          }),
        ],
      }),
    );
    expect(page.says('السيناريو الذي أضفته افتراض.'), isTrue);
    expect(page.says('المحتسب هنا: 1 من 2'), isTrue);

    await page.tap('كم يكلّف ومتى');
    expect(page.says('بعد نهاية هذا البيان'), isTrue);
    expect(page.driftingFigures(), isEmpty);
  });

  testWidgets('nothing is cut short in either language and either theme, in large type', (
    tester,
  ) async {
    for (final (locale, brightness, open) in [
      ('ar', Brightness.dark, 'كم يكلّف ومتى'),
      ('en', Brightness.light, 'What it would cost, and when'),
    ]) {
      final page = await _open(tester, locale: locale, brightness: brightness, textScale: 1.5);
      await page.tap(open);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty, reason: locale);
      expect(tester.takeException(), isNull);
    }
  });
}
