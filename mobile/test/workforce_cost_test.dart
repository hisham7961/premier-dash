/// The costs of an office on the phone: what was charged, estimated and held stay three things, a call without
/// a price is not known, and a yes to a budget is given to the budget that was read.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart' show rowsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/budget_form.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/budgets_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/cost_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/cost_words.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/lines_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/cost/load_screen.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

final _pages = <String, Opens>{
  'costs': (auth, filters) => CostScreen(auth: auth, filters: filters),
  'budgets': (auth, filters) => BudgetsScreen(auth: auth, filters: filters),
  'lines': (auth, filters) => CostLinesScreen(auth: auth, filters: filters),
  'load': (auth, filters) => LoadScreen(auth: auth, filters: filters),
};

/// What people and calls are called in the answers themselves, in whichever language they were written.
final _latin = RegExp(
  'Mariam Alharbi|Yousef Alali|Look at the margin|Compare the prices of three suppliers|Close the month|'
  'req_7f2c91|Bill 7|Market reports|Two new markets|KWD',
);

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    String page, {
    Map<String, Object> answers = const {},
    String locale = 'en',
    Opens? screen,
  }) => openWorkforce(
    tester,
    page: screen ?? _pages[page]!,
    pages: everyPage,
    answers: {...kept('cost'), ...answers},
    permissions: const ['workforce.view', 'workforce.view_costs'],
    locale: locale,
    size: const Size(390, 6000),
  );

  standsEverywhere(_pages, () => kept('cost'), latin: _latin);

  testWidgets('what was charged, estimated and held stand apart, each under its word', (
    tester,
  ) async {
    final screen = await open(tester, 'costs');

    for (final (word, amount) in const [
      ('Charged', '20.43 USD'),
      ('Estimated', '0.25 USD'),
      ('Held for calls under way', '0.50 USD'),
    ]) {
      expect(screen.lines, contains(word));
      expect(screen.lines, contains(amount));
    }
    // The currency of the company comes from the answer, with its own three decimals and the day of the rate.
    expect(screen.says('About 6.503 KWD, at the rate of'), isTrue);
    expect(screen.says('1 call has no bill yet'), isTrue);
  });

  testWidgets('an amount below a cent is no nought', (tester) async {
    final screen = await open(tester, 'lines');

    expect(screen.lines, contains('0.000001 USD'));
    expect(screen.lines.where((line) => line == '0.00 USD'), isEmpty);
  });

  testWidgets('a call without a price is not known and never nought', (tester) async {
    final entries = kept('cost')['$office/costs/entries']! as Map;
    final line = {...(entries['data'] as List).first as Map, 'amount': null, 'expected': null};
    final screen = await open(
      tester,
      'lines',
      answers: {
        '$office/costs/entries': {
          ...entries.cast<String, Object>(),
          'data': [line],
        },
      },
    );

    expect(screen.lines, contains('Not known'));
    expect(screen.lines.where((line) => RegExp(r'^0[.0]* ?(USD)?$').hasMatch(line)), isEmpty);
  });

  testWidgets('too little use gives no figure for the month', (tester) async {
    final screen = await open(
      tester,
      'costs',
      answers: {
        '$office/costs': withData(kept('cost')['$office/costs'], {
          'outlook': {
            'state': 'unavailable',
            'why': 'not_enough_use',
            'needs': {'days': 7, 'calls': 10},
            'basis': null,
            'said': {'text': 'There is too little real use so far.', 'text_ar': 'الاستخدام أقل.'},
          },
        }),
      },
    );

    expect(screen.says('There is too little real use so far.'), isTrue);
    expect(screen.says('It takes at least 7 whole days with 10 calls.'), isTrue);
    expect(screen.says('38.50'), isFalse);
  });

  testWidgets('where nothing may be paid it says so first and leads to the budgets', (
    tester,
  ) async {
    final screen = await open(
      tester,
      'costs',
      answers: {
        '$office/costs': withData(kept('cost')['$office/costs'], {
          'pays_for_something': false,
          'may': <String>[],
        }),
      },
    );

    expect(screen.lines, contains('Nothing is paid for in this office'));
    await screen.tap('See the budgets');
    expect(find.byType(BudgetsScreen), findsOneWidget);
  });

  testWidgets('a month before shows neither the limits nor the outlook of today', (tester) async {
    final now = kept('cost')['$office/costs']! as Map;
    final screen = await open(
      tester,
      'costs',
      answers: {
        '$office/costs': withData(now, {
          'period': {...(now['data'] as Map)['period'] as Map, 'month': '2027-02'},
        }),
      },
    );

    expect(screen.lines, contains('Spent in February 2027'));
    expect(screen.lines, isNot(contains('Limits in force')));
    expect(screen.lines, isNot(contains('What this month may come to')));
  });

  testWidgets('a month with nothing spent says so once, and keeps the pick and the file at hand', (
    tester,
  ) async {
    final month = (kept('cost')['$office/costs']! as Map)['data'] as Map;
    final screen = await open(
      tester,
      'costs',
      answers: {
        '$office/costs': withData(kept('cost')['$office/costs'], {
          'may': ['file'],
          'spent': {
            ...month['spent'] as Map,
            for (final part in ['total', 'charged', 'estimated', 'held']) part: '0',
          },
        }),
        '$office/costs/by/department': {
          'data': {'by': 'department', 'rows': <Object>[]},
        },
      },
    );

    expect(
      [
        for (final line in screen.lines)
          if (line.startsWith('Nothing was spent')) line,
      ],
      ['Nothing was spent'],
    );
    expect(screen.lines, containsAll(['Where it went', 'Department', 'Take it as a file']));
  });

  testWidgets('a row of where it went leads to its own calls', (tester) async {
    final screen = await open(tester, 'costs');
    await screen.tap('Finance');

    expect(find.byType(CostLinesScreen), findsOneWidget);
    expect(
      screen.asked.last.query,
      allOf(containsPair('department', '4'), isNot(contains('of_department'))),
    );
  });

  testWidgets('who has room is told apart from who has none, and what waits says why', (
    tester,
  ) async {
    final screen = await open(tester, 'load');

    expect(screen.lines, containsAll(['No room', 'Room for: 1']));
    // Who has it stands in the line under the name of the task.
    expect(screen.says('Not given to anybody'), isTrue);
    expect(screen.says('The budget of the employee has no room left for it.'), isTrue);
    expect(
      screen.lines.any((line) => RegExp(r'since 18 Mar(ch)?( 2027)?, \d\d:\d\d').hasMatch(line)),
      isTrue,
      reason: 'what has waited longest says its hour',
    );
  });

  testWidgets('late tasks are said to have begun only where all that wait are known', (
    tester,
  ) async {
    final load = (kept('cost')['$office/costs/load']! as Map)['data'] as Map;
    final next = rowsOf(load['next']);
    for (final (waiting, isSaid) in [(next.length, true), (next.length + 3, false)]) {
      final screen = await open(
        tester,
        'load',
        answers: {
          '$office/costs/load': withData(kept('cost')['$office/costs/load'], {
            'waiting': waiting,
            'overdue': 4,
            'next': [
              {...next.first, 'is_overdue': true},
              ...next.skip(1),
            ],
          }),
        },
      );

      expect(screen.says('And 3 that have begun'), isSaid);
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('a budget of before keeps what it allowed for a day and for one run', (tester) async {
    final budgets = (kept('cost')['$office/costs/budgets']! as Map)['data'] as Map;
    final screen = await open(
      tester,
      'budgets',
      answers: {
        '$office/costs/budgets': withData(kept('cost')['$office/costs/budgets'], {
          'before': [
            {
              ...rowsOf(budgets['in_force']).first,
              'id': 3,
              'name': 'The first one',
              'state': 'ended',
              'currency': 'USD',
              'money': {'month': '90.000000', 'day': '6.000000', 'run': '0.700000'},
              'ended_at': '2027-02-20T07:00:00Z',
              'may': <String>[],
            },
          ],
        }),
      },
    );
    await screen.tap('Earlier budgets');
    await screen.tap('The first one');

    for (final amount in ['90.00 USD a month', '6.00 USD a day', '0.70 USD']) {
      expect(screen.says(amount), isTrue, reason: amount);
    }
  });

  testWidgets(
    'the month goes out as a file in the way it is told apart, where the server offers it',
    (tester) async {
      final month = (kept('cost')['$office/costs']! as Map)['data'] as Map;
      final offered = {
        '$office/costs': {
          'data': {
            ...month,
            'may': ['file'],
          },
        },
        // Not finished yet: it stands among the reader's files, and nothing is handed over.
        'POST $office/costs/files': {
          'data': <String, Object?>{'id': 3, 'status': 'queued', 'download_url': null},
        },
      };
      final screen = await open(tester, 'costs', answers: offered);
      await screen.tap('Take it as a file');
      await screen.tap('Make the file');

      expect(sentTo(screen, 'POST', '$office/costs/files'), [
        {'format': 'pdf', 'by': 'department', 'month': mapOf(month['period'])['month']},
      ]);
      final reader = await open(tester, 'costs');
      expect(reader.lines, isNot(contains('Take it as a file')));
    },
  );

  testWidgets('a budget is approved as it was read, whole above the button, with its fingerprint', (
    tester,
  ) async {
    final screen = await open(
      tester,
      'budgets',
      answers: {
        'POST $office/costs/budgets/9/approve': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Approve');

    expect(screen.lines, contains('Approve this budget?'));
    // It stands on the page and once more on the sheet over the button.
    expect(screen.times('Department: Research'), 2);
    expect(screen.times('40.00 USD a month'), 2);
    await screen.tap('Approve');
    expect(sentTo(screen, 'POST', '$office/costs/budgets/9/approve'), [
      {'digest': 'a' * 64},
    ]);
  });

  testWidgets('a budget that moved is not approved, and the page is read again', (tester) async {
    final screen = await open(
      tester,
      'budgets',
      answers: {
        'POST $office/costs/budgets/9/approve': (Asked _) async => (
          409,
          {
            'message': 'It was not saved.',
            'message_ar': 'لم تُحفظ.',
            'problems': ['state_moved'],
            'details': [
              {'en': 'It has changed since it was read.', 'ar': 'تغيّرت منذ قُرئت.'},
            ],
          },
        ),
      },
    );
    await screen.tap('Approve');
    final before = screen.asked.where((one) => one.path == '$office/costs/budgets').length;
    await screen.tap('Approve');

    expect(screen.says('It has changed since it was read.'), isTrue);
    expect(screen.asked.where((one) => one.path == '$office/costs/budgets').length, before + 1);
  });

  testWidgets('no button stands that the server does not offer', (tester) async {
    final budgets = kept('cost')['$office/costs/budgets']! as Map;
    final data = budgets['data'] as Map;
    Object none(Object? rows) => [
      for (final row in rows! as List) {...row as Map, 'may': <String>[]},
    ];
    final screen = await open(
      tester,
      'budgets',
      answers: {
        '$office/costs/budgets': {
          'data': {
            ...data,
            'may': <String>[],
            'waiting': none(data['waiting']),
            'in_force': none(data['in_force']),
          },
        },
      },
    );

    for (final act in const ['Approve', 'Turn down', 'End', 'Change', 'Set a budget']) {
      expect(screen.lines, isNot(contains(act)));
    }
  });

  testWidgets('only a call that takes a bill offers one, and it is sent as it was typed', (
    tester,
  ) async {
    final screen = await open(
      tester,
      'lines',
      answers: {
        'PUT $office/costs/entries/902/bill': {'data': <String, Object>{}},
      },
    );
    expect(screen.times('Enter the bill'), 1);
    await screen.tap('Enter the bill');
    await screen.enter('Amount in US dollars', '1.75');
    await screen.enter('Where the bill can be found', 'Bill 8');
    await screen.tap('Record the bill');

    expect(sentTo(screen, 'PUT', '$office/costs/entries/902/bill'), [
      {'amount': '1.75', 'receipt': 'Bill 8'},
    ]);
  });

  test('a budget goes out with its limits by what they count, minutes as seconds', () {
    expect(
      budgetSaid({
        'scope': 'deployment',
        'target': '12',
        'month_money': {'amount': '12.5', 'currency': 'KWD'},
        'day_money': '',
        'paid_sources': ['clear'],
        'limits': ['tokens.month', 'seconds.run', 'at_once'],
        'most.tokens.month': '100000',
        'most.seconds.run': '15',
        'most.at_once': '3',
        // Taken out of the choice again, so what was typed for it is not sent.
        'most.calls.day': '9',
        'when_near': 'go_on',
        'because': ' Reports ',
      }),
      {
        'scope': 'deployment',
        'target': 12,
        'month_money': '12.5',
        'currency': 'KWD',
        'day_money': null,
        'run_money': null,
        'provider': null,
        'paid_sources': ['clear'],
        'limits': {
          'tokens': {'month': 100000},
          'seconds': {'run': 900},
          'at_once': 3,
        },
        'when_near': 'go_on',
        'until': null,
        'because': 'Reports',
      },
    );
  });

  test('a budget that stands fills the form of the next, but for its reason', () {
    final [standing, ..._] =
        (mapOf((kept('cost')['$office/costs/budgets']! as Map)['data'])['in_force'] as List);
    final said = budgetSaid(budgetHeld(mapOf(standing)));

    expect(said['month_money'], '7.675');
    expect(said['currency'], 'KWD');
    expect(said['limits'], {
      'tokens': {'month': 5000000},
      'seconds': {'run': 900},
      'at_once': 3,
    });
    // Whoever may be paid goes on being paid: nothing is taken from them by changing the amount.
    expect(said['paid_sources'], [
      for (final one in mapOf(standing)['paid_sources'] as List) mapOf(one)['key'],
    ]);
    expect(said['paid_sources'], isNotEmpty);
    expect(said['because'], isNull);
  });

  test('digits are as many as the smallest amount needs', () {
    expect(digitsFor(const ['20.433341', '0.250000', null, '0.000000']), 2);
    expect(digitsFor(const ['0.004200']), 4);
    expect(digitsFor(const ['0.000001']), 6);
    // Told in cents these three would not come to the sum beside them.
    expect(digitsFor(const ['0.045', '0.0246', '0.0153']), 4);
    expect(digitsFor(const []), 2);
  });

  test('the months run from the first with any use to the one it is now, the latest first', () {
    expect(monthsOf({'first': '2026-11', 'now': '2027-02', 'month': '2027-01'}), [
      '2027-02',
      '2027-01',
      '2026-12',
      '2026-11',
    ]);
    // One that a link named is told as well.
    expect(monthsOf({'first': '2027-02', 'now': '2027-02', 'month': '2025-01'}).first, '2025-01');
  });

  testWidgets('another office takes the month along and no department of the one that was left', (
    tester,
  ) async {
    late FiltersController filters;
    final screen = await open(
      tester,
      'lines',
      screen: (auth, its) {
        filters = its;

        return CostLinesScreen(
          auth: auth,
          filters: its,
          start: const {'of_department': '3', 'month': '2026-11'},
        );
      },
      answers: {'/workforce/offices/22/costs/entries': kept('cost')['$office/costs/entries']!},
    );
    filters.workforce.choose('22');
    await screen.settle();

    expect(
      [
        for (final one in screen.asked)
          if (one.path.endsWith('/costs/entries'))
            (one.path.split('/')[3], {...one.url.queryParameters}..remove('page')),
      ].map((one) => '$one'),
      ['(21, {month: 2026-11, department: 3})', '(22, {month: 2026-11})'],
    );
  });
}
