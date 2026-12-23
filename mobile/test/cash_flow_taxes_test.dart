/// The tax a cash-flow statement knows of, on a handset.
///
/// A return handed in is a commitment and what the rules work out is an assumption, so the two are
/// never one figure. A tax that is listed and not counted says why: the day it fell due is not
/// evidence that it was paid.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _path = '/analytics/cash-flow';

Json _tax(String from, String to, Json over) => {
  'key': 'vat $from',
  'label': 'Value added tax',
  'label_ar': 'ضريبة القيمة المضافة',
  'place': 'Kuwait',
  'place_ar': 'الكويت',
  'period': {'from': from, 'to': to},
  'amount': estimate('700.500'),
  'counted': estimate('700.500'),
  'on': '2027-01-31',
  'placement': 'in_window',
  'standing': 'owed',
  ...over,
};

Json _statement({List<Json>? items}) => {
  'data': {
    'horizon': {'as_of': '2026-12-22', 'to': '2027-03-21', 'days': 90, 'grain': 'week'},
    'basis': 'confirmed',
    'opening_cash': money('900.000'),
    'closing_cash': money('650.000'),
    'minimum_cash': money('650.000'),
    'minimum_on': '2027-01-30',
    'has_assumptions': true,
    'closing_cash_with_assumptions': money('-50.500'),
    'minimum_cash_with_assumptions': money('-50.500'),
    'buckets': <Json>[],
    'inputs': {
      'legal_scenario': null,
      'taxes': {
        'filed': {'in_window': money('250.000'), 'count': 1, 'stratum': 'confirmed'},
        'worked_out': {'in_window': estimate('700.500'), 'count': 1, 'stratum': 'assumed'},
        'items':
            items ??
            [
              _tax('2026-07-01', '2026-09-30', {
                'amount': money('250.000'),
                'counted': money('250.000'),
                'on': '2026-12-31',
              }),
              _tax('2026-10-01', '2026-12-31', const {}),
              _tax('2026-01-01', '2026-03-31', {
                'amount': unavailable('nobody_recorded_it', 'Nobody recorded whether it was paid.'),
                'counted': null,
                'on': '2026-04-30',
                'placement': 'before_the_statement_begins',
                'standing': 'payment_not_recorded',
              }),
            ],
        'converted_on': '2026-12-22',
      },
    },
    'warnings': [
      {
        'code': 'tax_worked_out_from_rules',
        'en': 'It is in the balance with assumptions only.',
        'ar': 'تدخل في الرصيد مع الافتراضات وحده.',
      },
      {'code': 'no_sales_are_forecast', 'en': 'No sales are forecast.', 'ar': 'لا توقّع للمبيعات.'},
    ],
  },
  'meta': {
    'currency': 'KWD',
    'currency_decimals': 3,
    'horizon_presets': [30, 60, 90],
    'bases': ['confirmed'],
    'scenarios': <String>[],
  },
};

Future<LegalScreen> _open(
  WidgetTester tester, {
  List<Json>? items,
  List<String> permissions = const [
    'finance.view',
    'legal.view',
    'legal.view_financial_exposure',
    'tax.view_exposure',
  ],
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    _path: _statement(items: items),
    '$_path/assumptions': {'data': <Object>[], 'meta': <String, dynamic>{}},
  },
  permissions: permissions,
  locale: locale,
  page: (auth, filters) => CashFlowScreen(auth: auth, filters: filters),
);

void main() {
  testWidgets('what a return says and what the rules work out are two figures', (tester) async {
    final page = await _open(tester);

    expect(page.reads(['Counted from returns and assessments on record', '250.000 KWD']), isTrue);
    expect(page.reads(['Counted from what the approved rules work out', '700.500 KWD']), isTrue);
    expect(page.says('950.500'), isFalse, reason: 'a record and an estimate have no total');
    // Said of the taxes and beside them, not among what the statement cannot see.
    expect(page.times('It is in the balance with assumptions only.'), 1);
  });

  testWidgets('a day gone by is not read as paid: it is listed, not counted, and says why', (
    tester,
  ) async {
    final page = await _open(tester);

    expect(page.says('30 Apr 2026, before this statement begins'), isTrue);
    expect(page.lines, contains('Not counted'));
    expect(page.times('Nobody recorded whether it was paid.'), 1);
  });

  testWidgets('a tax owed back is not money coming in', (tester) async {
    final page = await _open(
      tester,
      items: [
        _tax('2026-07-01', '2026-09-30', {
          'amount': money('-300.000'),
          'counted': null,
          'on': null,
          'placement': 'undated',
          'standing': 'owed_back',
        }),
      ],
    );

    expect(page.lines, containsAll(['No date', 'Not counted']));
    expect(page.says('nothing says when it will arrive'), isTrue);
  });

  testWidgets('the ledger is offered only to whoever may open it', (tester) async {
    expect((await _open(tester)).says('Open what is owed and paid'), isTrue);

    for (final permissions in const [
      ['finance.view'],
      ['finance.view', 'legal.view', 'legal.view_financial_exposure'],
    ]) {
      final page = await _open(tester, permissions: permissions);
      expect(page.says('Tax still to pay'), isTrue);
      expect(page.says('Open what is owed and paid'), isFalse, reason: '$permissions');
    }
  });

  testWidgets('every sentence is Arabic, with its figures in place', (tester) async {
    final page = await _open(tester, locale: 'ar');

    expect(page.says('ضريبة لم تُسدَّد بعد'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    for (final english in ['Counted', 'Falls due', 'Tax']) {
      expect(page.says(english), isFalse, reason: english);
    }
  });
}
