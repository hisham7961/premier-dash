/// The quality of an office and the performance of its AI employees on the phone: nobody is ranked, what is not
/// measured is not nought, and a verdict is given to the result that was read.
library;

import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Columns;
import 'package:premier_dashboard/ui/screens/workforce/quality/advice_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/models_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/performance_of_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/performance_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/quality_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/review_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/reviews_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/quality/rules_screen.dart';

import 'legal_screen.dart';
import 'workforce_answers.dart' show wholeEmployee;
import 'workforce_kept.dart';
import 'workforce_screen.dart';

Opens _review(int id) =>
    (auth, filters) => ReviewScreen(id, auth: auth, filters: filters);

final _pages = <String, Opens>{
  'quality': (auth, filters) => QualityScreen(auth: auth, filters: filters),
  'reviews': (auth, filters) => ReviewsScreen(auth: auth, filters: filters),
  'a review': _review(41),
  'a contradiction': _review(42),
  'rules': (auth, filters) => QualityRulesScreen(auth: auth, filters: filters),
  'performance': (auth, filters) => PerformanceScreen(auth: auth, filters: filters),
  'one employee': (auth, filters) => PerformanceOfScreen(12, auth: auth, filters: filters),
  'advice': (auth, filters) => AdviceScreen(auth: auth, filters: filters),
  'models': (auth, filters) => ModelsScreen(auth: auth, filters: filters),
};

final _latin = RegExp(
  r'Example [A-Za-z ]+|example-[a-z]+|House Model|Own Server|KWD|EUR|Test reader|\b[A-Z]{2}\b|Bridge[^\n]*|req_[a-z0-9]+',
);

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
    String locale = 'en',
    List<String> permissions = const ['workforce.view', 'workforce.view_costs'],
  }) => openWorkforce(
    tester,
    page: page,
    pages: everyPage,
    answers: {...kept('quality'), ...answers},
    permissions: permissions,
    locale: locale,
    size: const Size(390, 9000),
  );

  standsEverywhere(_pages, () => kept('quality'), latin: _latin);

  testWidgets('a count of the overview opens the reviews it counts', (tester) async {
    final screen = await open(tester, _pages['quality']!);
    await screen.tap('Contradictions 1');

    expect(find.byType(ReviewsScreen), findsOneWidget);
    expect(
      screen.asked.last.query,
      allOf(containsPair('state', 'waiting'), containsPair('kind', 'third_look')),
    );
  });

  testWidgets('a wide window names three that wait for the reader, the oldest first', (
    tester,
  ) async {
    final answer = kept('quality')['$office/quality/reviews']! as Map;
    final own = {
      ...rowsOf(answer['data']).first,
      'state': {'code': 'waiting', 'en': 'Waiting', 'ar': 'بانتظار المراجعة'},
      'reviewer': {'id': 'u1', 'name': 'Test reader'},
    };
    final four = [
      for (final (at, name) in const ['Fourth', 'Second', 'First', 'Third'].indexed)
        {
          ...own,
          'id': 90 + at,
          'order': {'id': 300 + at, 'title': name},
          'asked_at': '2026-12-${const [20, 12, 10, 14][at]}T09:00:00+03:00',
        },
    ];
    for (final (width, most) in const [(1100.0, 3), (390.0, 1)]) {
      final screen = await openWorkforce(
        tester,
        page: _pages['reviews']!,
        pages: everyPage,
        answers: {
          ...kept('quality'),
          '$office/quality/reviews': {...answer, 'data': four},
        },
        permissions: const ['workforce.view'],
        size: Size(width, 3000),
      );
      final more = screen.lines.where((line) => line.contains('${4 - most} more wait'));
      expect(more, isNotEmpty, reason: '$width');
      // Each stands in the list; on lime stand those that wait longest, in their order.
      final told = [
        for (final line in screen.lines)
          ?const ['First', 'Second', 'Third', 'Fourth'].where(line.contains).firstOrNull,
      ];
      expect(
        told.take(most + 1),
        most == 3 ? ['First', 'Second', 'Third', 'Fourth'] : ['First', 'Fourth'],
        reason: '$width $told',
      );
    }
  });

  testWidgets('a result an AI looked at is said to be that', (tester) async {
    final screen = await open(tester, _pages['reviews']!);
    final byAnAi = rowsOf((kept('quality')['$office/quality/reviews']! as Map)['data'])
        .firstWhere((one) => rowsOf(one['remarks']).isNotEmpty);

    expect(screen.says('${rowsOf(byAnAi['remarks']).first['en']}'), isTrue);
  });

  testWidgets('a verdict goes with the result that was read and names what was found', (
    tester,
  ) async {
    final screen = await open(
      tester,
      _review(41),
      answers: {
        'POST $office/quality/reviews/41/give': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Give the verdict');
    // Nothing goes out without a verdict.
    await screen.tap('Give the verdict');
    expect(sentTo(screen, 'POST', '$office/quality/reviews/41/give'), isEmpty);

    await screen.tap('Verdict');
    await screen.tap('Sent back');
    await screen.enter('Note', 'Read the books again.');
    await screen.tap('Give the verdict');

    expect(sentTo(screen, 'POST', '$office/quality/reviews/41/give'), [
      {'verdict': 'returned', 'note': 'Read the books again.', 'seen': 3, 'digest': 'a' * 64},
    ]);
  });

  testWidgets('a verdict on a result that changed is not taken, and what was written stays', (
    tester,
  ) async {
    final screen = await open(
      tester,
      _review(41),
      answers: {
        'POST $office/quality/reviews/41/give': (Asked _) async =>
            (409, {'message': 'Nothing was saved.', 'problems': <String>[]}),
      },
    );
    await screen.tap('Give the verdict');
    await screen.tap('Verdict');
    await screen.tap('Accepted');
    await screen.enter('Note', 'It is right.');
    await screen.tap('Give the verdict');

    expect(screen.says('It changed since you read it'), isTrue);
    expect(screen.asked.where((one) => one.path == '$office/quality/reviews/41').length, 2);
    await screen.tap('Give the verdict');
    expect(find.text('It is right.'), findsOneWidget);
  });

  testWidgets('whoever may not give it reads why, and finds no button', (tester) async {
    final review = kept('quality')['$office/quality/reviews/41'];
    final screen = await open(
      tester,
      _review(41),
      answers: {
        '$office/quality/reviews/41': withData(review, {
          'may': <String>[],
          'why_not': [
            {'code': 'did_the_work', 'en': 'You asked for this work.', 'ar': 'طلبت هذا العمل.'},
          ],
        }),
      },
    );

    expect(screen.lines, isNot(contains('Give the verdict')));
    expect(screen.says('You asked for this work.'), isTrue);
  });

  testWidgets('a figure without a value is not known, and never nought', (tester) async {
    final screen = await open(tester, _review(41));

    // It stands under what is not known, by its name and with the reason nobody knows it.
    expect(screen.says('What is not known'), isTrue);
    expect(screen.says('Delivery cost'), isTrue);
    expect(screen.says('No cost is recorded.'), isTrue);
    expect(screen.lines.where((line) => RegExp(r'^0(\.0+)? KWD$').hasMatch(line)), isEmpty);
    expect(screen.lines, contains('1,250.500 KWD'));
  });

  testWidgets(
    'employees stand by department and are not ranked, and what is not measured is said',
    (tester) async {
      final screen = await open(tester, _pages['performance']!);
      final staff = rowsOf(
        mapOf((kept('quality')['$office/performance']! as Map)['data'])['staff'],
      );
      final names = [for (final one in staff) '${mapOf(one['who'])['name']}'];

      // First those whose work fell short, then everybody: both as the server gave them.
      final from = screen.lines.indexOf('What was counted');
      final short = [...screen.lines.take(from).where(names.contains)];
      expect(short, [...names.where(short.contains)]);
      expect(screen.lines.skip(from).where(names.contains), names);
      for (final name in names) {
        await screen.tap(name);
      }
      expect(
        screen.lines.any(
          (line) =>
              line.startsWith('Cannot be said yet:') ||
              line.startsWith('Nothing can be said about'),
        ),
        isTrue,
      );
      expect(screen.says('2 pieces of work are left out, because you may not open them'), isTrue);
      for (final word in const ['best', 'worst', 'rank', 'score']) {
        expect(screen.lines.where((line) => line.toLowerCase().contains(word)), isEmpty);
      }
    },
  );

  testWidgets('months counted in another way do not stand on the line', (tester) async {
    final screen = await open(tester, _pages['one employee']!);
    final months = rowsOf(
      mapOf((kept('quality')['$office/performance/12']! as Map)['data'])['months'],
    );
    final last = months.last['method_version'];
    final chart = tester.widget<Columns>(find.byType(Columns));

    expect(chart.plots.length, months.where((one) => one['method_version'] == last).length);
    expect(chart.plots.length, lessThan(months.length));
    expect(screen.says('Earlier months were counted in another way'), isTrue);
    expect(screen.says('1 month is not shown, because it counts work you may not open'), isTrue);
  });

  testWidgets('what cannot be compared says why instead of figures', (tester) async {
    final screen = await open(
      tester,
      _pages['one employee']!,
      answers: {
        '$office/performance/12': (Asked one) async => withData(
          kept('quality')['$office/performance/12'],
          one.query['with'] == null
              ? {}
              : {
                  'beside': {
                    'who': {'id': 'd13', 'being': 'ai', 'name': 'Salem', 'name_ar': 'سالم'},
                    'comparable': false,
                    'why': {
                      'code': 'no_like_work',
                      'en': 'They did no work of the same kind.',
                      'ar': 'لم يؤديا عملاً من النوع نفسه.',
                    },
                    'works': <Object>[],
                    'this': <Object>[],
                    'other': <Object>[],
                  },
                },
        ),
      },
    );
    await screen.tap('Beside');
    await screen.tap('Salem');

    expect(screen.asked.last.query, containsPair('with', 'd13'));
    expect(screen.says('They cannot be compared'), isTrue);
    expect(screen.says('They did no work of the same kind.'), isTrue);
  });

  testWidgets('what only a part of the runs cost is said to be at least that', (tester) async {
    final screen = await open(tester, _pages['one employee']!);

    expect(screen.says('At least 6.72 USD'), isTrue);
    expect(screen.says('What 2 runs cost is not known.'), isTrue);
  });

  testWidgets('a model that was not asked enough is not called bad', (tester) async {
    final models = kept('quality')['$office/quality/models']! as Map;
    final screen = await open(tester, _pages['models']!);

    expect(screen.says('proves nothing'), isTrue);
    expect((models['meta'] as Map)['never_cheaper'], isNotEmpty);
    expect(screen.says('Never handed to a cheaper model to save money'), isTrue);
  });

  testWidgets('a kind of work that is pressed is told under the rails', (tester) async {
    final screen = await open(tester, _pages['models']!);
    // The first kind a model is good enough for is told until another is pressed.
    expect(screen.says('96.6%'), isTrue);

    await tester.tap(find.byKey(const ValueKey('kind:law')));
    await screen.settle();
    expect(screen.says('96.6%'), isFalse);
    expect(screen.says('81.6%'), isTrue);
    expect(screen.says('0 of 30 cases asked'), isTrue);
  });

  testWidgets('before a model is approved the rails say what each kind of work asks for', (
    tester,
  ) async {
    final models = kept('quality')['$office/quality/models']! as Map;
    final screen = await open(
      tester,
      _pages['models']!,
      answers: {
        '$office/quality/models': {
          ...models,
          'data': [
            for (final one in models['data'] as List) {...one as Map, 'models': <Object>[]},
          ],
        },
      },
    );

    expect(screen.says('No model is approved yet'), isTrue);
    expect(screen.says('The work that needs none goes on.'), isTrue);
    expect(screen.says('Never handed to a cheaper model to save money'), isTrue);
    expect(screen.says('95%'), isTrue);
    expect(screen.says('proves nothing'), isFalse);
  });

  testWidgets('what offices could share is only asked for whoever may change the staff', (
    tester,
  ) async {
    final screen = await open(
      tester,
      _pages['advice']!,
      answers: {
        '$office/quality/advice': {
          'data': <Object>[],
          'meta': {'days': 90, 'may': <String>[]},
        },
      },
    );

    expect(
      screen.asked.map((one) => one.path),
      isNot(contains('/workforce/center/advice/sharing')),
    );
    expect(screen.says('No role is held twice with little work.'), isFalse);
  });

  testWidgets('that the offices hold no role twice is said to whoever it was asked for', (
    tester,
  ) async {
    final screen = await open(
      tester,
      _pages['advice']!,
      answers: {
        '$office/quality/advice': {
          'data': <Object>[],
          'meta': {
            'days': 90,
            'may': ['change_staff'],
          },
        },
        '/workforce/center/advice/sharing': {'data': <Object>[]},
      },
    );

    expect(screen.says('Nothing speaks for a change now.'), isTrue);
    expect(screen.says('No role is held twice with little work.'), isTrue);
  });

  testWidgets('the advice a history led to stands first, however old it is', (tester) async {
    Map<String, Object?> done(int id, String said) => {
      'id': id,
      'kind': {'code': 'hold', 'en': 'Pause', 'ar': 'إيقاف'},
      'because': const <Object>[],
      'did': {'code': 'paused', 'en': said, 'ar': said},
      'at': '2026-12-20T09:00:00+00:00',
    };
    final screen = await open(
      tester,
      (auth, filters) => AdviceScreen(auth: auth, filters: filters, done: 4),
      permissions: const ['workforce.view'],
      answers: {
        '$office/quality/advice': const {
          'data': <Object>[],
          'meta': {'days': 90, 'may': <String>[]},
        },
        '$office/quality/advice/carried-out': {
          'data': [for (var id = 14; id > 4; id--) done(id, 'Later'), done(4, 'The one meant')],
        },
      },
    );
    expect(
      screen.asked.lastWhere((one) => one.path.endsWith('advice/carried-out')).query['done'],
      '4',
    );
    expect(screen.says('The one meant'), isTrue);
  });

  testWidgets(
    'an advice opens its form filled in, and what was done about it is told with its way',
    (tester) async {
      const key = 'aaaaaaaaaaaaaaaaaaaa';
      final (layla, nour) = (
        {
          'id': 'd12',
          'being': 'ai',
          'name': 'Layla',
          'name_ar': 'ليلى',
          'to': '/workforce/employees/12',
        },
        {
          'id': 'd13',
          'being': 'ai',
          'name': 'Nour',
          'name_ar': 'نور',
          'to': '/workforce/employees/13',
        },
      );
      final kind = {'code': 'hold', 'en': 'Pause', 'ar': 'إيقاف'};
      final why = {'en': 'Five reviews asked for changes.', 'ar': 'خمس مراجعات طلبت تعديلات.'};
      final people = {
        '$office/deployments/12': {'data': wholeEmployee},
        '$office/orders': const {'data': <Object>[], 'meta': <String, Object>{}},
        '$office/results': const {'data': <Object>[], 'meta': <String, Object>{}},
      };
      final screen = await open(
        tester,
        _pages['advice']!,
        permissions: const ['workforce.view', 'workforce.staff', 'workforce.appoint'],
        answers: {
          ...people,
          '$office/quality/advice': {
            'data': [
              {
                'key': key,
                'kind': kind,
                'who': layla,
                'with': null,
                'because': [why],
                'form': '/workforce/employees/12?act=suspended&advice=$key',
              },
            ],
            'meta': {
              'days': 90,
              'may': <String>['change_staff'],
            },
          },
          '$office/quality/advice/carried-out': {
            'data': [
              {
                'id': 4,
                'kind': {'code': 'move_work', 'en': 'Move work', 'ar': 'نقل عمل'},
                'who': nour,
                'with': layla,
                'because': [why],
                'did': {'code': 'work_moved', 'en': 'Two pieces of work moved', 'ar': 'نُقل عملان'},
                'to': '/workforce/employees/13?part=history',
                'by': {'id': 'u7', 'being': 'human', 'name': 'Sami', 'name_ar': 'سامي'},
                'at': '2026-12-20T09:00:00+00:00',
              },
            ],
          },
          '/workforce/center/advice/sharing': {'data': <Object>[]},
          '$office/quality/advice/$key': {
            'data': {
              'key': key,
              'kind': kind,
              'because': [why],
              'filled': <String, Object>{},
              'note': 'sealed',
            },
          },
          '$office/deployments/12/moves': {
            'data': {
              'problems': <Object>[],
              'details': <Object>[],
              'open_orders': 0,
              'changes': <Object>[],
              'needs': {'reason': true, 'held': true, 'approval': false},
            },
          },
          'POST $office/deployments/12/moves': {'data': <String, Object>{}},
          'POST $office/quality/advice/carried-out': {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Two pieces of work moved'), isTrue);
      expect(screen.says('What was done about an advice, with what spoke for it then.'), isTrue);

      await screen.tap('Open the pause');
      await screen.settle();
      expect(screen.says('What speaks for it'), isTrue);
      expect(screen.says('Five reviews asked for changes.'), isTrue);
      // Opening it changed nothing.
      expect(
        screen.asked.where((one) => one.method == 'POST' && !one.path.endsWith('moves')),
        isEmpty,
      );

      await screen.enter('Reason', 'Until it was looked at');
      await screen.tap('Suspend it');
      await screen.settle();
      expect(
        screen.asked
            .lastWhere((one) => one.path.endsWith('advice/carried-out') && one.method == 'POST')
            .body,
        {'note': 'sealed'},
      );
    },
  );

  testWidgets('the figures of an office that was left do not come under the next one', (
    tester,
  ) async {
    final late = Completer<Object>();
    final screen = await open(
      tester,
      _pages['performance']!,
      answers: {
        '$office/performance': (Asked _) => late.future,
        '/workforce/offices/22/performance': {
          'data': {'from': '2026-09-24', 'until': '2026-12-22', 'staff': <Object>[]},
        },
      },
    );
    await screen.tap('First Trading');
    await screen.tap('Second Retail');
    late.complete(kept('quality')['$office/performance']!);
    await screen.settle();

    expect(screen.says('Nour'), isFalse);
  });

  testWidgets('a right taken away while a page is open closes what stood on it', (tester) async {
    var isTaken = false;
    final screen = await open(
      tester,
      _pages['performance']!,
      answers: {
        '$office/performance': (Asked _) async => isTaken
            ? (403, {'code': 'forbidden', 'message': 'No', 'message_ar': 'لا'})
            : kept('quality')['$office/performance']!,
      },
    );
    expect(screen.says('Nour'), isTrue);

    isTaken = true;
    await screen.tap('Days');
    await screen.tap('The last 30 days');
    expect(screen.says('Nour'), isFalse);
  });

  testWidgets('a range of days is read from its first day in both directions', (tester) async {
    final screen = await open(tester, _pages['performance']!, locale: 'ar');
    final range = screen.lines.firstWhere((line) => line.contains('–'));

    expect(range.indexOf('سبتمبر'), lessThan(range.indexOf('ديسمبر')));
  });

  test('the rules go out as they came in when nothing was changed', () {
    final rules = mapOf(mapOf((kept('quality')['$office/quality/rules']! as Map)['data'])['rules']);

    expect(rulesSaid(rulesHeld(rules)), rules);
  });
}
