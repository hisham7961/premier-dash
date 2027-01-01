import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/screens/enterprise/plan/budget_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/plan/budgets_of_company_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/plan/plan_parts.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _budgets = '/enterprise/companies/1/budgets';
const _reading = ['enterprise.view', 'enterprise.view_treasury', 'targets.view'];
const _planning = [..._reading, 'enterprise.plan_budgets'];

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String value, String title) => {'value': value, 'title': _said(title)};
_Json _name(String en) => {'en': en, 'ar': 'ع $en'};
const _about = {
  'measure': 'ad_spend',
  'scope': 'company',
  'books': 1,
  'member': null,
  'period_type': 'quarter',
  'starts_on': '2026-04-01',
  'currency': 'KWD',
};

_Json _budget(int id, [_Json over = const {}]) => {
  'id': id,
  'number': 1,
  'measure': 'ad_spend',
  'figure': _name('Ad spend'),
  'scope': _word('company', 'The whole company'),
  'label': _name('Invented Trading'),
  'period_type': _word('quarter', 'Quarters'),
  'starts_on': '2026-04-01',
  'ends_on': '2027-03-31',
  'spread': _word('even', 'Spread evenly'),
  'currency': 'KWD',
  'decimals': 3,
  'basis': _word('recognised', 'Recognised'),
  'tax': _said('Without tax'),
  'total': '4000.000000',
  'alert_at_percent': 80,
  'minds_the_pace': true,
  'why': 'The plan of the year',
  'state': _word('approved', 'Approved'),
  'was_there': false,
  'written_by': 'First Person',
  'asked_by': 'First Person',
  'asked_at': '2026-04-02T08:00:00Z',
  'decided_by': 'Second Person',
  'decided_at': '2026-04-03T08:00:00Z',
  'holds_from': '2026-04-01',
  'lock_version': 2,
  'holds': null,
  ...over,
};

final _draft = {
  'state': _word('draft', 'Draft'),
  'asked_by': null,
  'decided_by': null,
  'holds_from': null,
};

const _quarters = [
  ('2026-04-01', '2026-06-30'),
  ('2026-07-01', '2026-09-30'),
  ('2026-10-01', '2026-12-31'),
  ('2027-01-01', '2027-03-31'),
];

List<_Json> _periods(List<String> amounts, {bool held = true}) => [
  for (final (at, one) in _quarters.indexed)
    {
      'start': one.$1,
      'end': one.$2,
      'amount': amounts[at],
      'pieces': null,
      'holds': held ? {'amount': amounts[at], 'version': 1} : null,
    },
];

_Json _full(_Json one, List<_Json> periods, List<_Json> versions) => {
  ...one,
  'covers': null,
  'about': _about,
  'rates': {'USD': '0.307'},
  'counts': null,
  'periods': periods,
  'versions': versions,
};

final _choicesOfAFigure = {
  'value': 'ad_spend',
  'title': _name('Ad spend'),
  'pieces': null,
  'scopes': ['company'],
  'dimensions': <String>[],
};

final _choices = {
  'measures': [_choicesOfAFigure],
  'scopes': [
    {..._word('company', 'The whole company'), 'is_made_of_members': false},
    {..._word('department', 'Department'), 'is_made_of_members': true},
  ],
  'dimensions': <_Json>[],
  'members': <_Json>[],
  'books': [
    {'value': 1, 'title': 'Invented Trading'},
  ],
  'period_types': [_word('quarter', 'Quarters')],
  'spreads': [_word('even', 'Spread evenly'), _word('by_hand', 'Written by hand')],
  'starts_on': '2026-04-01',
  'currency': 'KWD',
};

void main() {
  test('a year is cut into its periods, over the turn of a year too', () {
    expect(periodsFrom('2026-04-01', 'quarter').last, ('2027-01', '2027-03'));
    expect(periodsFrom('2026-11-01', 'month')[3].$1, '2027-02');
    expect(
      toWrite({
        'spread': 'by_hand',
        'total': '9',
        'amount_0': '1',
        'amount_1': ' 2 ',
        'why': 'w',
        'currency': 'KWD',
        'alert_at_percent': '90',
        'minds_the_pace': false,
      }, 2),
      {
        'spread': 'by_hand',
        'currency': 'KWD',
        'why': 'w',
        'amounts': ['1', '2'],
        'alert_at_percent': 90,
        'minds_the_pace': false,
      },
    );
  });

  testWidgets('what waits, what holds and what has no version stand apart', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BudgetsOfCompanyScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _budgets: {
          'data': [
            _budget(1, {
              'number': 2,
              'state': _word('asked', 'Waits for approval'),
              'holds': {'id': 9, 'number': 1, 'total': '3000.000000'},
            }),
            _budget(2),
          ],
          'meta': {
            'may_plan': false,
            'not_yours': 2,
            'by_hand': [
              {
                'key': 'h',
                'figure': _name('Rent'),
                'scope': _word('company', 'The whole company'),
                'label': _name('Invented Trading'),
                'period_type': _word('month', 'Months'),
                'starts_on': '2026-01-01',
                'currency': 'KWD',
                'decimals': 3,
                'total': '1200.000',
                'about': _about,
              },
            ],
          },
        },
      },
    );

    for (final words in [
      'Waits for approval',
      'Version 1 holds: 3,000.000 KWD',
      'Approved by Second Person',
      'Without versions',
      'Rent',
      'no right to see: 2',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Write a budget'), isFalse);
    expect(screen.says('Write a revision'), isFalse);
  });

  testWidgets(
    'budgets on figures a reader may not see are told as such, never as if none was written',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => BudgetsOfCompanyScreen(auth: auth, filters: filters),
        permissions: _planning,
        answers: {
          _budgets: {
            'data': <_Json>[],
            'meta': {'may_plan': false, 'not_yours': 2, 'by_hand': <_Json>[]},
          },
        },
      );

      expect(screen.says('Budgets on figures you have no right to see: 2.'), isTrue);
      expect(screen.says('No budget yet.'), isFalse);
      expect(screen.says('With an approved budget'), isFalse);
    },
  );

  testWidgets('one is written in two steps, and nothing is saved by the first', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BudgetsOfCompanyScreen(auth: auth, filters: filters),
      permissions: _planning,
      answers: {
        _budgets: {
          'data': <_Json>[],
          'meta': {'may_plan': true, 'not_yours': 0, 'by_hand': <_Json>[]},
        },
        '$_budgets/choices': {'data': _choices},
        'POST $_budgets': {'data': _budget(4, _draft)},
      },
    );

    expect(screen.says('No budget yet.'), isTrue);
    await screen.tap('Write a budget');
    await screen.tap('Figure');
    await screen.tap('Ad spend');
    await screen.tap('For');
    await screen.tap('The whole company');
    await screen.send('Next');
    expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
    expect(screen.says('It is a draft until you ask'), isTrue);
  });

  test('several books are asked for only where the figure is read from them', () {
    final from = {
      ..._choices,
      'books': [
        {'value': 1, 'title': 'Invented Gulf'},
        {'value': 2, 'title': 'Invented Riyadh'},
      ],
      'measures': [
        {..._choicesOfAFigure, 'asks_which_books': false},
        {..._choicesOfAFigure, 'value': 'operating_expenses', 'asks_which_books': true},
      ],
    };
    bool asks(String measure) => firstAsks(const Strings(Locale('en')), from, {
      'measure': measure,
    }).any((one) => one.name == 'books');

    expect([asks('ad_spend'), asks('operating_expenses')], [false, true]);
  });

  testWidgets('a revision stands beside what it replaced, and a draft offers its three ways', (
    tester,
  ) async {
    final first = _budget(1, {'state': _word('replaced', 'Replaced by a later version')});
    final second = _budget(2, {'number': 2, 'total': '6000.000000', 'holds_from': '2026-07-01'});
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BudgetScreen(2, auth: auth, filters: filters),
      permissions: _planning,
      answers: {
        '$_budgets/2': {
          'data': _full(second, _periods(['1500', '1500', '1500', '1500']), [
            {
              ...first,
              'periods': _periods(['1000', '1000', '1000', '1000']),
            },
            {...second, 'periods': <_Json>[]},
          ]),
          'meta': {'may_plan': true},
        },
        '$_budgets/2/outlooks': {
          'data': {
            'blocks': [
              {
                'key': 'at_a_glance',
                'kind': 'figures',
                'title': _said('At a glance'),
                'says': null,
                'tiles': [
                  {
                    'key': 'seen',
                    'title': _said('Seen to come to'),
                    'value': {
                      'state': 'estimated',
                      'value': '6250.000',
                      'currency': 'KWD',
                      'decimals': 3,
                      'basis': 'Worked out ahead.',
                      'basis_ar': 'محسوب مقدماً.',
                    },
                  },
                ],
              },
            ],
            'open': [
              for (final (from, to) in const [
                ('2026-07-01', '2026-07-31'),
                ('2026-08-01', '2026-08-31'),
                ('2026-09-01', '2026-09-30'),
                ('2026-10-01', '2026-10-31'),
                ('2026-11-01', '2026-11-30'),
                ('2026-12-01', '2026-12-31'),
              ])
                {'start': from, 'end': to},
            ],
          },
          'meta': {'may_keep': true},
        },
        'POST $_budgets/2/outlooks': {
          'data': {'id': 1},
        },
      },
    );

    // What each version says of a period lies behind the line that names it.
    await screen.tap('What each version says of each period');
    for (final words in [
      'Seen to come to',
      'Version 1: 1,000.000 KWD',
      'Measured against: 1,500.000 KWD',
      '1 USD = 0.307 KWD',
      'Replaced by a later version',
      'Write a revision',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }

    await screen.tap('Keep this outlook');
    // The later months stand behind one line, which says once what becomes of them.
    expect(find.textContaining('Worked out where you leave them empty'), findsOneWidget);
    expect(find.textContaining('seen for November'), findsNothing);
    await screen.send('Keep this outlook');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
  });

  testWidgets('the one version there is says that what was approved stays', (tester) async {
    final only = _budget(2, {'holds_from': '2026-07-01'});
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BudgetScreen(2, auth: auth, filters: filters),
      permissions: _planning,
      answers: {
        '$_budgets/2': {
          'data': _full(only, _periods(['1500', '1500', '1500', '1500']), [
            {...only, 'periods': <_Json>[]},
          ]),
          'meta': {'may_plan': true},
        },
        '$_budgets/2/outlooks': {
          'data': {'blocks': <_Json>[], 'open': <_Json>[]},
          'meta': {'may_keep': false},
        },
      },
    );

    expect(screen.says('What was approved stays as it was.'), isTrue);
    expect(screen.says('Write a revision'), isTrue);
  });

  testWidgets('a draft is asked for, and then it waits for a second person', (tester) async {
    final draft = _budget(3, _draft);
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => BudgetScreen(3, auth: auth, filters: filters),
      permissions: _planning,
      answers: {
        '$_budgets/3': {
          'data': _full(draft, _periods(['1000', '1000', '1000', '1000'], held: false), [
            {...draft, 'periods': <_Json>[]},
          ]),
          'meta': {'may_plan': true},
        },
        'POST $_budgets/3/ask': {'data': _budget(3)},
      },
    );

    expect(screen.says('No version of it holds yet'), isTrue);
    await screen.tap('Ask for approval');
    await screen.send('Ask for approval');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
  });

  test('a share at which to warn goes as it was typed, and is left out only where nothing was', () {
    Object? at(String typed) => toWrite({
      'total': '1000',
      'why': 'Agreed',
      'alert_at_percent': typed,
    }, 1)['alert_at_percent'];

    expect([at('72'), at('72.5'), at('')], [72, '72.5', null]);
  });
}
