/// An area read over every company, and what its costs were meant to come to in a year. Every record is invented.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart' show rowsOf;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'compliance_answers.dart';
import 'compliance_pages.dart';
import 'legal_screen.dart';

Json _company(int id, String name, {int live = 0, int expired = 0, Json asked = const {}}) => {
  'legal_entity_id': id,
  'legal_entity': name,
  'legal_entity_ar': name,
  'counts': {
    'live': live,
    'expired': expired,
    'ended': 0,
    'total': live,
    'names_no_place': 0,
    'names_no_activity': 0,
    'on_file': {'permit': live},
    'by_status': asked,
  },
};

Json _budget({String left = '380.000', String gone = '93.7'}) => {
  'data': {
    'year': 2026,
    'subject': {
      'measure': 'operating_expenses',
      'scope': 'expense_category',
      'member_key': 'legal_and_compliance',
    },
    'books': [
      {
        'company': {'id': 1, 'name': 'Example Trading'},
        'currency': 'KWD',
        'has_accounts': true,
        'spent': money('5620.000'),
        'budgets': [
          {
            'year': {
              'budget': money('6000.000'),
              'actual_to_date': money('5620.000'),
              'remaining': money(left),
              'consumption_percent': {'state': 'ok', 'value': gone},
            },
            'periods': [
              for (final (at, spent, status) in const [
                (1, '420.000', 'on_track'),
                (2, '700.000', 'over'),
              ])
                {
                  'id': at,
                  'period': {'start': '2026-0$at-01'},
                  'budget': money('500.000'),
                  'actual': money(spent),
                  'status': status,
                  'version': null,
                  'set_in': {'amount': '500.000', 'currency': 'KWD'},
                },
            ],
            'set': {
              'via': 'plan',
              'id': 7,
              'cadence': 'monthly',
              'amount': '500.000',
              'currency': 'KWD',
              'alert_at_percent': 80,
              'note': 'Agreed with the finance office',
            },
          },
        ],
      },
    ],
    'expected': null,
    'note': null,
  },
  'meta': {
    'years': [2025, 2026, 2027],
  },
};

void main() {
  testWidgets('over every company a day that has passed leads, under the company it belongs to', (
    tester,
  ) async {
    final late = permit(
      values: const {'ends_on': '2020-01-31'},
      over: const {
        'legal_entity_id': 2,
        'legal_entity': 'Second Trading',
        'legal_entity_ar': 'Second Trading',
        'days_left': -300,
        'standing': 'expired',
        'standing_label': 'Expired',
      },
    );
    final page = await openLegalScreen(
      tester,
      LegalModule.controls,
      permissions: const ['legal.view', 'reports.view_combined'],
      entities: legalEntities(const [
        {},
        {'name': 'Second Trading'},
      ]),
      page: (auth, filters) {
        filters.legal.chooseEvery();

        return areaOf('licences_permits')(auth, filters);
      },
      answers: {
        ...choices,
        '/legal/compliance-records': {
          'data': [late],
          'meta': {
            'total': 1,
            'module': area(),
            'registers': [permits()],
            'companies': [
              _company(1, 'First Trading'),
              _company(2, 'Second Trading', live: 1, expired: 1),
            ],
          },
        },
        '/legal/compliance-requirements': {
          'data': <Json>[],
          'meta': {
            'total': 0,
            'words': askingWords,
            'companies': [
              _company(1, 'First Trading'),
              _company(2, 'Second Trading', asked: const {'met': 1, 'unknown': 3}),
            ],
          },
        },
      },
    );

    inOrder(page, const [
      'Company by company',
      'Second Trading',
      'On file and in use: 1, Expired: 1',
      '1 of 4 met, Not assessed: 3',
      'Nothing on record',
      'Dates already passed',
      'Trade licence 2026',
    ]);
    expect(
      page.lines[page.lines.indexOf('Trade licence 2026') + 1],
      startsWith('Second Trading'),
      reason: 'a passed day names whose it is',
    );
    expect(page.times('Trade licence 2026'), 1, reason: 'it is not said again in its register');
  });

  testWidgets('what is left of a budget leads, and each month stands against its own', (
    tester,
  ) async {
    Future<LegalScreen> open(Json budget) => openLegalScreen(
      tester,
      LegalModule.controls,
      page: areaOf('legal_cost_forecast'),
      permissions: const [
        'legal.view',
        'legal.view_financial_exposure',
        'targets.view',
        'finance.view_expenses',
      ],
      answers: panelOf(tool('legal_cost_forecast', 'Legal costs', 'التكاليف القانونية', ['cost']), {
        '$of/legal-costs': {
          'data': {'currency': null},
          'meta': {'reason': 'No books.', 'reason_ar': 'لا دفاتر.'},
        },
        '$of/legal-cost-entries': {
          'data': <Json>[],
          'meta': {'total': 0},
        },
        '$of/cost-budget': budget,
      }),
    );

    var page = await open(_budget());
    inOrder(page, const ['Left of it', '380.000', '93.7% of the budget is spent.']);
    expect(page.says('Change the budget'), isFalse, reason: 'this reader sets none');
    await page.tap('Month by month');
    inOrder(page, const ['January 2026', '420.000', 'February 2026', '700.000']);
    expect(page.lines, contains('Budget: 500.000 KWD, Over budget'));

    page = await open({
      ..._budget(),
      'data': {
        ...mapOf(_budget()['data']),
        'books': [
          {
            'company': {'id': 1, 'name': 'Example Trading'},
            'currency': 'KWD',
            'has_accounts': false,
            'budgets': <Json>[],
            'spent': unavailable('accounts_not_classified', 'No account was given to it.', 'لا.'),
          },
        ],
      },
    });
    inOrder(page, const ['No budget is set for 2026.', 'No account was given to it.']);
    expect(page.says('0.000'), isFalse);
  });

  testWidgets('a figure of a budget nobody knows is named with its reason', (tester) async {
    const why = 'No account was given to it.';
    final data = mapOf(_budget()['data']);
    final book = rowsOf(data['books']).first;
    final budget = rowsOf(book['budgets']).first;
    final page = await openLegalScreen(
      tester,
      LegalModule.controls,
      page: areaOf('legal_cost_forecast'),
      permissions: const [
        'legal.view',
        'legal.view_financial_exposure',
        'targets.view',
        'finance.view_expenses',
      ],
      answers: panelOf(tool('legal_cost_forecast', 'Legal costs', 'التكاليف القانونية', ['cost']), {
        '$of/legal-costs': {
          'data': {
            'currency': 'KWD',
            'window': {'from': '2026-01-01', 'to': '2026-12-22'},
            'incurred': estimate('90.000', basis: 'Two bills are not final.'),
            'committed': estimate('40.000', basis: 'One offer is not signed.'),
            'forecast': unavailable('insufficient_history', 'Two months are too few.'),
          },
          'meta': {'horizon_months': 6},
        },
        '$of/legal-cost-entries': {
          'data': <Json>[],
          'meta': {'total': 0},
        },
        '$of/cost-budget': {
          ..._budget(),
          'data': {
            ...data,
            'books': [
              {
                ...book,
                'budgets': [
                  {
                    ...budget,
                    'year': {
                      ...mapOf(budget['year']),
                      'actual_to_date': unavailable('accounts_not_classified', why),
                      'remaining': unavailable('accounts_not_classified', why),
                    },
                  },
                ],
              },
            ],
          },
        },
      }),
    );

    expect(page.says('Spent, from the books and Left of it: $why'), isTrue);
    // What an estimate rests on is said beside it, for what was spent and for what is owed.
    expect(page.says('Two bills are not final.'), isTrue);
    expect(page.says('One offer is not signed.'), isTrue);
  });
}
