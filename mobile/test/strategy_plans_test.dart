import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Columns, EntryRow, FoldRow;
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/nothing_yet.dart';
import 'package:premier_dashboard/ui/screens/strategy/plans/goals_part.dart';
import 'package:premier_dashboard/ui/screens/strategy/plans/plans_screen.dart' show PlansCompared;
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/compare.dart';
import 'package:premier_dashboard/ui/screens/strategy/plans/plans_words.dart';
import 'package:premier_dashboard/ui/screens/strategy/plans/work_part.dart' show WorkRows;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';
const _pages = {
  'strategy.health': 'open',
  'strategy.plans': 'open',
  'strategy.plan': 'open',
  'strategy.objectives': 'open',
  'strategy.initiatives': 'open',
  'strategy.analyses': 'open',
  'strategy.analysis': 'open',
};
const _writes = ['strategy.view', 'strategy.view_finance', 'strategy.prepare'];
const _all = [..._writes, 'strategy.approve', 'strategy.use_ai'];

Map<String, dynamic> _of(Object? node) => (node! as Map).cast<String, dynamic>();

Map<String, dynamic> _data(String name, [Map<String, dynamic> over = const {}]) => {
  'data': {..._of(centerAnswer(name)['data']), ...over},
};

/// A plan of the fixtures with something else in the version that is shown.
Map<String, dynamic> _plan(String name, Map<String, dynamic> version, [Map<String, dynamic>? of]) =>
    _data(name, {
      ...?of,
      'version': {..._of(_of(centerAnswer(name)['data'])['version']), ...version},
    });

Map<String, Object> _answers() => {
  '$_at/plans': centerAnswer('plans'),
  '$_at/plans/1': (Asked asked) =>
      asked.query['version'] == '2' ? centerAnswer('plans-one-waiting') : centerAnswer('plans-1'),
  for (final id in const [2, 3]) '$_at/plans/$id': centerAnswer('plans-$id'),
  '$_at/plans/1/difference': centerAnswer('plans-one-difference'),
  '$_at/plans/1/scorecard': centerAnswer('plans-one-scorecard'),
  '$_at/plans/1/roadmap': centerAnswer('plans-one-roadmap'),
  '$_at/plans/1/reviews': centerAnswer('plans-one-reviews'),
  '$_at/plans/1/links': centerAnswer('plans-one-links'),
  '$_at/plans/1/tasks': centerAnswer('plans-one-tasks'),
  for (final id in const [2, 3])
    for (final part in const ['difference', 'scorecard', 'roadmap'])
      '$_at/plans/$id/$part': centerAnswer('plans-one-$part'),
  '$_at/plan-comparison': centerAnswer('plan-comparison'),
  '$_at/plan-material': centerAnswer('plan-material'),
  '$_at/objectives': centerAnswer('objectives'),
  '$_at/initiatives': centerAnswer('initiatives'),
  '$_at/analyses': centerAnswer('analyses'),
  for (var id = 1; id < 8; id++) '$_at/analyses/$id': centerAnswer('analyses-$id'),
  '$_at/analyses/1/history': centerAnswer('analyses-one-history'),
  for (final other in const [4, 6, 7])
    '$_at/analyses/$other/history': centerAnswer('analyses-one-history'),
  '$_at/strategic-health': centerAnswer('strategic-health'),
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _all,
  String locale = 'en',
  Size size = const Size(390, 12000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  permissions: permissions,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at) in [
      ('strategy.health', <String, String>{}),
      ('strategy.plans', {'compare': '1,2'}),
      for (final tab in const ['about', 'goals', 'work', 'doubts', 'reviews', 'links', 'versions'])
        ('strategy.plan', {'plan': '1', 'version': '2', 'tab': tab}),
      ('strategy.plan', {'plan': '1', 'tab': 'work'}),
      ('strategy.plan', {'plan': '2'}),
      ('strategy.plan', {'plan': '3', 'tab': 'work'}),
      ('strategy.objectives', <String, String>{}),
      ('strategy.initiatives', <String, String>{}),
      ('strategy.analyses', <String, String>{}),
      for (var id = 1; id < 8; id++) ('strategy.analysis', {'analysis': '$id'}),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        locale: 'ar',
        size: const Size(320, 40000),
        textScale: 1.6,
        brightness: Brightness.dark,
        answers: {
          for (final id in const [2, 3])
            for (final part in const ['difference', 'scorecard', 'roadmap'])
              '$_at/plans/$id/$part': centerAnswer('plans-one-$part'),
        },
      );
      expect(tester.takeException(), isNull, reason: '$page $at');
      expect(screen.driftingFigures(), isEmpty, reason: '$page $at');
      for (final line in screen.lines) {
        expect(
          line,
          isNot(matches(RegExp(r'strategy\.\w+\.|\bnull\b|\{\w+\}'))),
          reason: '$page $at',
        );
      }
    }
  });

  testWidgets('a goal says first where it stands now, and its beginning last', (tester) async {
    final screen = await _open(tester, 'strategy.objectives');
    // The one that is farthest behind says it on its own as well, so the row is read by itself.
    await _unfoldGoals(tester);
    final lines = screen.lines;
    final now = lines.indexOf('Now');
    expect(now, greaterThan(-1));
    expect(now, lessThan(lines.indexOf('Target')));
    expect(lines.indexOf('Target'), lessThan(lines.indexOf('Where it began')));
  });

  test('an amount is written in what it is counted in, and what is not known is no nought', () {
    const euro = {'currency': 'EUR'};
    String? plain(String? words) => words?.replaceAll(RegExp('[\u2066-\u2069]'), '');

    expect(plain(amountOf('12000', {'currency': 'KWD', 'unit': 'money'})), '12,000 KWD');
    expect(plain(amountOf('7600.500', euro)), '7,600.5 EUR');
    expect(plain(amountOf('45', {'unit': 'percent'})), '45%');
    expect(plain(amountOf('3', {'unit': 'shops', 'measure': 'counted'})), '3 shops');
    expect(amountOf(null, euro), isNull);
    expect(
      plain(figureOf({'state': 'ok', 'value': '1.505'}, {'unit': 'shops', 'measure': 'counted'})),
      '1.5 shops',
    );
    expect(figureOf({'state': 'unavailable', 'value': null, 'reason': 'x'}, euro), isNull);
    expect(
      plain(
        sumsOf([
          {'amount': '12000.000', 'currency': 'BHD', 'decimals': 3},
        ]).single,
      ),
      '12,000.000 BHD',
    );
  });

  group('the plans', () {
    testWidgets('say what each wants, how it stands, and what waits for somebody', (tester) async {
      final screen = await _open(tester, 'strategy.plans');

      expect(screen.lines, contains('Two countries in a year'));
      expect(screen.lines, contains('Version 2 waits for approval'));
      expect(screen.lines, contains('A review waits for a decision'));
      expect(screen.lines, contains('1 piece of work is late'));
      expect(screen.says('12,000.000 BHD'), isTrue);
      // What leads and the list begin with the same page, and it is asked for once.
      expect(screen.asked.where((one) => one.path == '$_at/plans'), hasLength(1));
    });

    testWidgets('say that a budget is withheld, and never that there is none', (tester) async {
      final rows = centerAnswer('plans')['data'] as List;
      final one = _of(rows.first);
      final screen = await _open(
        tester,
        'strategy.plans',
        answers: {
          '$_at/plans': {
            'data': [
              {
                ...one,
                'shown': {..._of(one['shown']), 'budget': null},
              },
            ],
            'meta': {'total': 1, 'page': 1, 'per_page': 25, 'last_page': 1},
          },
        },
      );
      expect(screen.says('The budget is not shown to you'), isTrue);
    });

    testWidgets('are laid beside one another, two to four', (tester) async {
      final screen = await _open(tester, 'strategy.plans');
      await screen.tap('Compare plans');
      await screen.tap('Compare plans');
      expect(screen.lines, contains('Choose two to four plans.'));

      for (final toggle in [0, 1]) {
        await tester.tap(find.byType(Switch).at(toggle));
        await tester.pump();
      }
      await tester.tap(find.widgetWithText(FilledButton, 'Compare plans'));
      await screen.settle();

      final asked = screen.asked.lastWhere((one) => one.path == '$_at/plan-comparison');
      expect(asked.query.keys, contains('plans[]'));
      expect(find.byType(PlansCompared), findsOneWidget);
      expect(screen.says('Nothing here is ranked.'), isTrue);
      expect(screen.lines, contains('Each currency by itself'));
    });

    testWidgets('laid beside one another are not looked for in another company', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plans',
        at: const {'compare': '1,2'},
        answers: {
          '/strategy/companies/2/plans': {
            'data': <dynamic>[],
            'meta': {'total': 0, 'page': 1, 'per_page': 25, 'last_page': 1},
          },
        },
      );
      expect(find.byType(PlansCompared), findsOneWidget);

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(find.byType(CompareCards), findsNothing);
      expect(
        screen.asked.map((one) => one.path),
        isNot(contains('/strategy/companies/2/plan-comparison')),
      );
      expect(screen.says('There is no plan yet.'), isTrue);
      // Nothing was ever written, so there is nothing to search or to narrow.
      expect(find.byType(NothingYet), findsOneWidget);
      expect(find.byType(CenterList), findsNothing);
    });

    testWidgets('a draft is made from a question', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plans',
        answers: {'POST $_at/plans/from-question': (201, centerAnswer('plans-3'))},
      );
      await screen.tap('Draft from a question');
      await screen.enter('Your question', 'How do we double our sales?');
      await screen.tap('Figure');
      await screen.tap('Revenue (orders)');
      await screen.tap('Over');
      await screen.tap('in a month');
      await screen.tap('It should');
      await screen.tap('Grow to so many times');
      await screen.enter('How much', '2');
      await tester.tap(find.byType(Switch).first);
      await screen.tap('Make the draft');
      // The day is still missing, so nothing was sent.
      expect(_sent(screen), isEmpty);
      await screen.tap('By');
      await tester.tap(find.text('Take this day').last);
      await screen.settle();
      await screen.tap('Make the draft');

      final body = _sent(screen).single.body as Map;
      expect(body, containsPair('question', 'How do we double our sales?'));
      expect(body, containsPair('metric', 'revenue'));
      expect(body, containsPair('over', 'month'));
      expect(body, containsPair('by', '2'));
      expect(body['until'], matches(RegExp(r'^\d{4}-\d\d-\d\d$')));
      expect(body['countries'], ['KW']);
      // It opens on the plan that was made.
      expect(screen.asked.last.path, startsWith('$_at/plans/3'));
    });

    testWidgets('are searched by the words the server reads, typed or named by a link', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.plans', at: const {'words': 'shop'});
      Asked last() => screen.asked.lastWhere((one) => one.path == '$_at/plans');
      expect(last().query, {'words': 'shop', 'page': '1'});

      await screen.look('market');
      expect(last().query, {'words': 'market', 'page': '1'});
    });

    testWidgets('a question sends the span its figure has, and the number as the server reads it', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.plans',
        answers: {'POST $_at/plans/from-question': (201, centerAnswer('plans-3'))},
      );
      await screen.tap('Draft from a question');
      await screen.enter('Your question', 'How do we grow?');
      await screen.tap('Figure');
      await screen.tap('Revenue (orders)');
      await screen.tap('Over');
      await screen.tap('in a month');
      await screen.tap('Revenue (orders)');
      await screen.tap('Cash and bank');
      await screen.tap('It should');
      await screen.tap('Grow to so many times');
      await screen.enter('How much', '٢٫٥');
      await screen.tap('By');
      await tester.tap(find.text('Take this day').last);
      await screen.settle();
      await screen.tap('Make the draft');
      // Cash is known by the day only: the span has to be chosen again.
      expect(_sent(screen), isEmpty);

      await screen.tap('Over');
      await screen.tap('on a day');
      await screen.tap('Make the draft');
      final body = _sent(screen).single.body as Map;
      expect(body, containsPair('metric', 'cash'));
      expect(body, containsPair('over', 'day'));
      expect(body, containsPair('by', '2.5'));
    });

    testWidgets('are only read by whoever may not write', (tester) async {
      final screen = await _open(tester, 'strategy.plans', permissions: const ['strategy.view']);
      expect(screen.lines, isNot(contains('Draft from a question')));
    });
  });

  group('a version that waits', () {
    const at = {'plan': '1', 'version': '2'};

    testWidgets(
      'is approved by what is on the screen, once, with what it makes easier told first',
      (tester) async {
        final gate = Completer<Object>();
        final screen = await _open(
          tester,
          'strategy.plan',
          at: at,
          answers: {'POST $_at/plans/1/versions/2/approve': (Asked _) => gate.future},
        );
        // On the page the two stand beside each other, each under its version.
        expect(screen.says('This version makes a target easier to reach'), isTrue);
        for (final goal in const ['12,000 KWD by 30 Jun 2027', '10,000 KWD by 30 Jun 2027']) {
          expect(screen.lines, contains(goal));
        }

        await screen.tap('Approve');
        expect(screen.times('This version makes a target easier to reach'), 2);
        expect(
          screen.lines,
          contains(
            'Sales in a month: it was 12,000 KWD by 30 Jun 2027 and becomes 10,000 KWD by 30 Jun 2027.',
          ),
          reason: '${screen.lines.where((one) => one.contains('Sales in a month'))}',
        );
        final yes = find.widgetWithText(FilledButton, 'Approve').last;
        await tester.tap(yes);
        await tester.pump();
        await tester.tap(yes, warnIfMissed: false);
        gate.complete(centerAnswer('plans-one-waiting'));
        await screen.settle();

        final digest = _of(_of(centerAnswer('plans-one-waiting')['data'])['version'])['digest'];
        expect(_sent(screen).single.body, {'digest': digest});
        expect(screen.lines, contains('Approved. The plan is in force.'));
      },
    );

    testWidgets('says of each amount it changes in which currency it is', (tester) async {
      final screen = await _open(tester, 'strategy.plan', at: {...at, 'tab': 'versions'});
      for (final said in const ['12,000 KWD', '10,000 KWD', '9,000 KWD', '7,600 KWD']) {
        expect(screen.says(said), isTrue, reason: said);
      }
      final bare = RegExp(r'\d,\d{3}(?![\d,.]*\u2069? (KWD|BHD))');
      expect(screen.lines.where((line) => line.contains(bare)), isEmpty);
    });

    testWidgets('that changed meanwhile is refused and read again', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {
          'POST $_at/plans/1/versions/2/approve': (
            409,
            {
              'message': 'Somebody wrote on it meanwhile.',
              'problems': ['somebody_wrote_meanwhile'],
              'details': [
                {
                  'code': 'somebody_wrote_meanwhile',
                  'en': 'Somebody wrote on it meanwhile.',
                  'ar': 'كتب فيها أحد أثناء ذلك.',
                },
              ],
            },
          ),
        },
      );
      int reads() =>
          screen.asked.where((one) => one.path == '$_at/plans/1' && one.method == 'GET').length;
      final before = reads();
      await screen.tap('Approve');
      await tester.tap(find.widgetWithText(FilledButton, 'Approve').last);
      await screen.settle();
      expect(screen.lines, contains('Somebody wrote on it meanwhile.'));
      expect(reads(), before + 1);
    });

    testWidgets('is refused with the reason and the same digest', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'POST $_at/plans/1/versions/2/refuse': centerAnswer('plans-one-waiting')},
      );
      await _more(tester, screen, 'Refuse');
      await screen.enter('Reason', 'The target is too low');
      await tester.tap(find.widgetWithText(FilledButton, 'Refuse').last);
      await screen.settle();
      expect(_sent(screen).single.body, containsPair('note', 'The target is too low'));
      expect(_sent(screen).single.body, contains('digest'));
    });

    testWidgets('is not offered to whoever wrote on it, or does not see all of it', (tester) async {
      final may = _of(_of(_of(centerAnswer('plans-one-waiting')['data'])['version'])['may']);
      for (final (version, words) in [
        (
          {
            'may': {...may, 'is_among_its_writers': true},
          },
          'You wrote on this version, so somebody else approves it.',
        ),
        (
          {
            'digest': null,
            'may': {...may, 'answer': false},
          },
          'You cannot decide on it here, because part of what it says is not open to you.',
        ),
      ]) {
        final screen = await _open(
          tester,
          'strategy.plan',
          at: at,
          answers: {'$_at/plans/1': _plan('plans-one-waiting', version)},
        );
        expect(screen.lines, contains(words));
        expect(find.widgetWithText(FilledButton, 'Approve'), findsNothing);
      }
    });

    testWidgets('tells what was expected of another figure in what that one was counted in', (
      tester,
    ) async {
      final told = _of(centerAnswer('plans-one-difference')['data']);
      final screen = await _open(
        tester,
        'strategy.plan',
        at: {...at, 'tab': 'versions'},
        answers: {
          '$_at/plans/1/difference': {
            'data': {
              ...told,
              'changes': [
                {
                  'part': 'assumptions',
                  'key': 'steady',
                  'name': 'It stays as it is',
                  'how': 'changed',
                  'is_material': true,
                  'fields': [
                    {
                      'field': 'metric',
                      'was': {'key': 'x', 'text': 'Sales', 'text_ar': 'x'},
                      'now': {'key': 'x', 'text': 'Margin', 'text_ar': 'x'},
                    },
                    {'field': 'expected', 'was': '9000', 'now': '40'},
                  ],
                  'counted_in': {
                    'was': {'unit': 'money', 'currency': 'KWD'},
                    'now': {'unit': 'percent', 'currency': null},
                  },
                },
              ],
            },
          },
        },
      );
      expect(screen.says('9,000 KWD'), isTrue);
      expect(screen.says('40%'), isTrue);
    });

    testWidgets('says where what it changes could not be read', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'$_at/plans/1/difference': 500},
      );
      expect(screen.says('could not be read. Load the page again before you decide.'), isTrue);
    });
  });

  group('the version in force', () {
    testWidgets('says what it is about, what is open, and that sums are not added', (tester) async {
      final screen = await _open(tester, 'strategy.plan', at: const {'plan': '1'});

      expect(screen.lines, contains('The plan: In force'));
      expect(screen.lines, contains('Different currencies are not added together.'));
      await screen.tap('Still open');
      expect(screen.lines, contains('Bahrain: part of the law is still open.'));
      expect(screen.lines, isNot(contains('Approve')));

      await screen.tap('See the version that waits');
      expect(
        screen.lines,
        contains('This version: Waits for approval'),
        reason: '${screen.lines.take(8)}',
      );
    });

    testWidgets('a new version begins where it stands and is shown at once', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: const {'plan': '1'},
        answers: {'POST $_at/plans/1/versions': (201, centerAnswer('plans-one-waiting'))},
      );
      await _more(tester, screen, 'Write a new version');
      await tester.tap(find.widgetWithText(FilledButton, 'Write a new version').last);
      await screen.settle();
      expect(_sent(screen).single.body, {'on_version': 1});
      final compared = screen.asked.where((one) => one.path == '$_at/plans/1/difference');
      expect(compared.last.query['to'], '2');
    });

    testWidgets('puts itself into words, or says that none could be written', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: const {'plan': '1'},
        answers: {
          'POST $_at/plans/1/words': {
            'data': {'words': null},
          },
        },
      );
      await screen.tap('Put it into words');
      expect(_sent(screen).single.body, {'language': 'en', 'version': 1});
      expect(screen.says('No words could be written now.'), isTrue);
    });

    testWidgets('that is not there says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: const {'plan': '1'},
        answers: {'$_at/plans/1': 404},
      );
      expect(screen.lines, contains('This is not here'));
    });
  });

  group('the goals', () {
    const at = {'plan': '1', 'tab': 'goals'};

    testWidgets('tell the beginning, now, what was expected, the target and the forecast apart', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.plan', at: at);
      await _unfoldGoals(tester);

      for (final words in const [
        '9,000 KWD',
        '7,600 KWD',
        '9,756.164 KWD',
        '12,000 KWD',
        '−4,400 KWD beside the target',
        'Farther off than where it began',
        '+600 KWD since the time before, for the better',
      ]) {
        expect(screen.lines, contains(words));
      }
    });

    testWidgets('say why a figure is not known, and never nought', (tester) async {
      final card = _of(centerAnswer('plans-one-scorecard')['data']);
      final line = _of((card['lines'] as List).first);
      final gone = unavailable('no_records', 'Nothing was sold then.', 'لم يُبع شيء حينها.');
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {
          '$_at/plans/1/scorecard': {
            'data': {
              ...card,
              'withheld': 1,
              'lines': [
                {
                  ...line,
                  for (final key in const ['actual', 'forecast', 'expected_now']) key: gone,
                  for (final key in const [
                    'variance',
                    'trend',
                    'reached_percent',
                    'forecast_against_target',
                  ])
                    key: gone,
                },
              ],
            },
          },
        },
      );
      await _unfoldGoals(tester);
      expect(screen.times('Not known'), greaterThanOrEqualTo(3));
      expect(screen.says('Nothing was sold then.'), isTrue);
      expect(screen.lines, contains('Part of this is not open to you.'));
    });

    testWidgets('take a count for what no book tells', (tester) async {
      final screen = await _open(tester, 'strategy.plan', at: at);
      final counted = (_of(centerAnswer('plans-one-scorecard')['data'])['lines'] as List)
          .indexWhere((line) => _of(line)['measure'] == 'counted');
      expect(counted, isNonNegative);
      await _unfoldGoals(tester);
      await screen.tap('Note a count');
      expect(screen.says('Note a count: '), isTrue);

      final reader = await _open(
        tester,
        'strategy.plan',
        at: at,
        permissions: const ['strategy.view'],
      );
      await _unfoldGoals(tester);
      expect(reader.says('Note a count'), isFalse);
      expect(reader.lines, contains('9,000 KWD'));
    });

    testWidgets('have a count kept for the day it was made', (tester) async {
      final counted = (_of(centerAnswer('plans-one-scorecard')['data'])['lines'] as List)
          .map(_of)
          .firstWhere((line) => line['measure'] == 'counted');
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'POST $_at/plans/1/readings': centerAnswer('plans-one-scorecard')},
      );
      await _unfoldGoals(tester);
      await screen.tap('Note a count');
      await tester.enterText(find.byType(EditableText).first, '\u0665');
      await screen.tap('Day');
      await tester.tap(find.byTooltip('Switch to input'));
      await screen.settle();
      await tester.enterText(
        find.descendant(of: find.byType(DatePickerDialog), matching: find.byType(TextField)),
        '7/1/2026',
      );
      await screen.tap('Take this day');
      await screen.tap('Note it');
      expect(_sent(screen).single.body, {
        'key_result': counted['key'],
        'value': '5',
        'on': '2026-07-01',
      });
    });
  });

  group('the work', () {
    const at = {'plan': '1', 'tab': 'work'};

    testWidgets('says what is late, what it waits for and how far it is', (tester) async {
      final screen = await _open(tester, 'strategy.plan', at: at);
      await _unfoldWork(tester);

      expect(screen.lines, contains('Costs 4,500 KWD (Quoted: Offer of 3 July)'));
      expect(screen.lines, contains('It ran for six weeks'));
      expect(screen.says('Late. It was due on'), isTrue);
    });

    testWidgets('is given as a task', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'POST $_at/plans/1/tasks': (201, centerAnswer('plans-one-tasks'))},
      );
      await _unfoldWork(tester);
      await _behind(tester, screen, 'Give a task');
      await screen.enter('What is to be done', 'Ask for offers');
      await screen.tap('For');
      await screen.tap('Dana Salem');
      await screen.tap('Give the task');
      expect(_sent(screen).single.body, {
        'initiative': 'campaign',
        'detail': 'Ask for offers',
        'for': 3,
      });
    });

    testWidgets('is noted with what happened where it is held up', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'POST $_at/plans/1/steps': (201, centerAnswer('plans-one-roadmap'))},
      );
      await _unfoldWork(tester);
      await tester.tap(find.text('Say how far it is').first);
      await screen.settle();
      await screen.tap('State');
      await screen.tap('Held up');
      await screen.tap('Day');
      await tester.tap(find.text('Take this day').last);
      await screen.settle();
      await screen.tap('Note it');
      expect(_sent(screen), isEmpty);

      await screen.enter('What happened', 'The printer is late');
      await screen.tap('Note it');
      final body = _sent(screen).single.body as Map;
      expect(body, containsPair('initiative', 'campaign'));
      expect(body, containsPair('state', 'held_up'));
      expect(body, containsPair('note', 'The printer is late'));
      expect(body, isNot(contains('milestone')));
    });

    testWidgets('that is withheld is not said to be without a cost', (tester) async {
      final roadmap = _of(centerAnswer('plans-one-roadmap')['data']);
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {
          '$_at/plans/1/roadmap': {
            'data': {
              ...roadmap,
              'lines': [
                for (final line in roadmap['lines'] as List)
                  {..._of(line), 'budget': null, 'money_is_withheld': true},
              ],
            },
          },
        },
      );
      await _unfoldWork(tester);
      expect(screen.lines, contains('What it costs is not shown to you.'));
      expect(screen.lines, isNot(contains('What it costs is not written.')));
    });

    testWidgets('of all plans is narrowed to what is late', (tester) async {
      final screen = await _open(tester, 'strategy.initiatives');
      expect(screen.lines, contains('Autumn campaign'));
      // The numbers on the leading piece stand before the rows.
      final late = find.text('Late').first;
      await tester.ensureVisible(late);
      await tester.pump();
      await tester.tap(late);
      await screen.settle();
      expect(screen.lines, isNot(contains('Autumn campaign')));
      await _unfoldWork(tester);
      // What it waits for is named although it is not among those that are late.
      expect(screen.says('Late. It was due on'), isTrue);
    });
  });

  testWidgets('what is taken for granted says how it is known and what watches it', (tester) async {
    final screen = await _open(tester, 'strategy.plan', at: const {'plan': '1', 'tab': 'doubts'});
    expect(screen.lines, contains('When it was written: 9,000 KWD'));
    expect(
      screen.lines,
      contains(
        'Watched by: Invoiced sales after credit notes (in a month), expected 9,000 KWD, give or take 10%',
      ),
    );
    expect(find.byType(StepMatrix), findsOneWidget);
  });

  group('the reviews', () {
    const at = {'plan': '1', 'tab': 'reviews'};

    testWidgets('say what was assumed and what is so now, and lead to the draft', (tester) async {
      final screen = await _open(tester, 'strategy.plan', at: at);
      expect(screen.lines, contains('In the plan: 9,000 KWD. Now: 7,600 KWD.'));

      await screen.tap('Open the suggested version 2');
      expect(screen.lines, contains('What changed from version 1 to version 2'));
      expect(screen.lines, contains('Target: it was 12,000 KWD and is now 10,000 KWD'));
    });

    testWidgets('are set aside with a reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: at,
        answers: {'POST $_at/plans/1/reviews/1/set-aside': centerAnswer('plans-one-reviews')},
      );
      await screen.tap('Set aside');
      await screen.enter('Reason', 'One bad month');
      await tester.tap(find.widgetWithText(FilledButton, 'Set aside').last);
      await screen.settle();
      expect(_sent(screen).single.body, {'because': 'One bad month'});
    });
  });

  group('what a plan is asked for is sent once', () {
    // Named by the version it is about, or by the plan where the act is of all its versions.
    for (final (label, address, may, body) in [
      ('Take it back', 'versions/2/withdraw', const {'withdraw': true}, null),
      ('End the plan', 'end', const <String, bool>{}, const {'because': 'Another way'}),
    ]) {
      testWidgets(label, (tester) async {
        final name = address == 'end' ? 'plans-1' : 'plans-one-waiting';
        final version = _of(_of(centerAnswer(name)['data'])['version']);
        final asked = _plan(name, {
          'may': {..._of(version['may']), ...may},
        });
        final screen = await _open(
          tester,
          'strategy.plan',
          at: {'plan': '1', if (address != 'end') 'version': '2'},
          answers: {'$_at/plans/1': asked, 'POST $_at/plans/1/$address': asked},
        );
        if (find.text(label).evaluate().isEmpty) await screen.tap('Actions');
        await screen.tap(label);
        if (address == 'end') await screen.enter('Reason', 'Another way');
        await tester.tap(find.widgetWithText(FilledButton, label).last);
        await screen.settle();
        expect(_sent(screen).single.path, endsWith('plans/1/$address'));
        if (body != null) expect(_sent(screen).single.body, body);
      });
    }

    testWidgets('Hand in for approval', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: const {'plan': '2'},
        answers: {'POST $_at/plans/2/versions/1/submit': centerAnswer('plans-2')},
      );
      await screen.tap('Hand in for approval');
      await tester.tap(find.widgetWithText(FilledButton, 'Hand in for approval').last);
      await screen.settle();
      final revision = _of(_of(centerAnswer('plans-2')['data'])['version'])['revision'];
      expect(_sent(screen).single.body, {'revision': revision});
    });

    testWidgets('Look now', (tester) async {
      final screen = await _open(
        tester,
        'strategy.plan',
        at: const {'plan': '1', 'tab': 'reviews'},
        answers: {'POST $_at/plans/1/reviews': centerAnswer('plans-one-reviews')},
      );
      await screen.tap('Look now');
      expect(_sent(screen).single.path, endsWith('plans/1/reviews'));
    });
  });

  testWidgets('what hangs on a plan is taken off, and what is withheld says so', (tester) async {
    final links = _of(centerAnswer('plans-one-links')['data']);
    final screen = await _open(
      tester,
      'strategy.plan',
      at: const {'plan': '1', 'tab': 'links'},
      answers: {
        '$_at/plans/1/links': {
          'data': {
            ...links,
            'links': [
              {..._of((links['links'] as List).first), 'record': null, 'withheld': true},
            ],
          },
        },
        'DELETE $_at/plans/1/links/1': {'data': links},
      },
    );
    expect(screen.lines, contains('Something you may not see'));
    await screen.tap('Take off');
    await tester.tap(find.widgetWithText(FilledButton, 'Take off').last);
    await screen.settle();
    expect(_sent(screen).single.method, 'DELETE');
  });

  group('an analysis', () {
    testWidgets('keeps suggestions apart until somebody keeps one', (tester) async {
      final screen = await _open(
        tester,
        'strategy.analysis',
        at: const {'analysis': '1'},
        answers: {
          'POST $_at/analyses/1/items/3/decision': centerAnswer('analyses-1'),
          'POST $_at/analyses/1/look': centerAnswer('analyses-one-look'),
        },
      );
      expect(screen.says('Nothing here is part of the analysis until somebody keeps it.'), isTrue);
      await screen.tap('Look at the figures');
      expect(screen.says('Gross margin (orders) is not known'), isTrue);

      await screen.tap('Keep');
      await tester.tap(find.widgetWithText(FilledButton, 'Keep').last);
      await screen.settle();
      expect(_sent(screen).last.body, {'decision': 'keep'});
    });

    testWidgets('takes a point under the place it belongs to', (tester) async {
      final screen = await _open(
        tester,
        'strategy.analysis',
        at: const {'analysis': '1'},
        answers: {'POST $_at/analyses/1/items': (201, centerAnswer('analyses-1'))},
      );
      // The place that is held in the lead is the one it is added to.
      await tester.tap(find.byKey(const ValueKey('place-strength')));
      await screen.settle();
      await screen.tap('Add a point');
      await screen.enter('What it is', 'The shop is on the main street');
      await tester.tap(find.widgetWithText(FilledButton, 'Add').last);
      await screen.settle();
      expect(_sent(screen).single.body, {
        'place': 'strength',
        'language': 'en',
        'text': 'The shop is on the main street',
      });
    });

    testWidgets('that has ended is only read, and is opened again', (tester) async {
      final screen = await _open(
        tester,
        'strategy.analysis',
        at: const {'analysis': '1'},
        answers: {
          '$_at/analyses/1': _data('analyses-1', {
            'state': {
              'value': 'ended',
              'label': {'text': 'Ended', 'text_ar': 'منتهٍ'},
            },
          }),
        },
      );
      expect(screen.lines, contains('Open it again'));
      for (final words in const ['Keep', 'Leave out', 'Add a point', 'Look at the figures']) {
        expect(screen.lines, isNot(contains(words)));
      }
    });

    testWidgets('of shares is drawn, or says why it is not', (tester) async {
      final drawn = await _open(tester, 'strategy.analysis', at: const {'analysis': '4'});
      await _unfoldAll(tester);
      expect(find.byType(MarkField), findsOneWidget);
      expect(drawn.says('This is no market share. It stands in for one'), isTrue);

      final refused = await _open(
        tester,
        'strategy.analysis',
        at: const {'analysis': '4'},
        answers: {'$_at/analyses/4': centerAnswer('analyses-one-refused')},
      );
      expect(find.byType(MarkField), findsNothing);
      await _unfoldAll(tester);
      expect(refused.says('The matrix cannot be drawn'), isTrue);
      expect(refused.lines, contains('No sales were found in these twelve months.'));
    });

    testWidgets('of places names who has none', (tester) async {
      final screen = await _open(tester, 'strategy.analysis', at: const {'analysis': '5'});
      expect(find.byType(MarkField), findsOneWidget);
      expect(screen.lines, contains('Not on the map, because a place is missing: Pier Cosmetics'));
    });

    testWidgets('of scenarios stands beside what was, and names what is not known', (tester) async {
      final screen = await _open(tester, 'strategy.analysis', at: const {'analysis': '6'});
      await _unfoldAll(tester);
      expect(screen.lines, contains('As it was'));
      expect(screen.says('+4,617 KWD beside what it was'), isTrue);
      expect(screen.says('Not known for any case: Cost of sales'), isTrue);
    });

    testWidgets('of capital does not say that cash covers what nobody can compare', (tester) async {
      final screen = await _open(tester, 'strategy.analysis', at: const {'analysis': '7'});
      await _unfoldAll(tester);
      expect(screen.says('Whether the cash covers it cannot be said'), isTrue);
      expect(screen.lines, isNot(contains('The cash there is covers it.')));
      expect(screen.lines, contains('Not calculated'));
    });

    testWidgets('list says that ended ones are not among them', (tester) async {
      final screen = await _open(tester, 'strategy.analyses');
      // What leads and the list begin with the same page, and it is asked for once.
      expect(screen.asked.where((one) => one.path == '$_at/analyses'), hasLength(1));
      expect(screen.says('These are the ones in use.'), isTrue);
      expect(screen.lines, contains('Our products side by side'));
    });

    testWidgets('each says who began it and when', (tester) async {
      final screen = await _open(tester, 'strategy.analyses');

      expect(
        screen.lines.where(
          (line) => line.contains('Begun by Dana Salem, ') && line.contains('15 Oct'),
        ),
        isNotEmpty,
      );
    });

    testWidgets('what a kind answers is said before a finger is on it', (tester) async {
      final screen = await _open(tester, 'strategy.analyses');
      expect(screen.says('What we are good at and what we lack'), isTrue);
    });

    testWidgets('where none is in use, what begins the first one is in sight', (tester) async {
      final screen = await _open(
        tester,
        'strategy.analyses',
        answers: {
          '$_at/analyses': const {
            'data': <Object>[],
            'meta': {'total': 0},
          },
        },
      );
      expect(screen.says('No analysis is in use. A new analysis is begun on the web.'), isTrue);
    });
  });

  group('the health', () {
    testWidgets('says why there is no score, and draws none', (tester) async {
      final screen = await _open(tester, 'strategy.health');
      expect(screen.says('Only 35% of what counts is known'), isTrue);
      expect(find.byType(Columns), findsNothing);
    });

    testWidgets('leaves a day without a score out of the line', (tester) async {
      final told = _of(centerAnswer('strategic-health')['data']);
      Map<String, dynamic> on(String day, String? value) => {
        'on': day,
        'value': value,
        'coverage': '70.00',
        'model_version': 1,
      };
      final screen = await _open(
        tester,
        'strategy.health',
        answers: {
          '$_at/strategic-health': _data('strategic-health', {
            'trend': {
              ..._of(told['trend']),
              'points': [on('2026-08-15', '60'), on('2026-09-15', null), on('2026-10-15', '55')],
              'change': '-5',
              'why_not_compared': null,
            },
          }),
        },
      );
      expect(tester.widget<Columns>(find.byType(Columns)).plots, hasLength(2));
      expect(screen.lines, contains('It fell by 5 points since 15 Aug 2026.'));
    });

    testWidgets('that rests on what is withheld shows no number', (tester) async {
      final screen = await _open(
        tester,
        'strategy.health',
        answers: {
          '$_at/strategic-health': _data('strategic-health', {
            'is_shown': false,
            'needs': [
              {'text': 'View finance', 'text_ar': 'عرض المالية'},
            ],
          }),
        },
      );
      expect(screen.says('It takes: View finance.'), isTrue);
      expect(screen.says('Only 35%'), isFalse);
    });
  });
}

/// An act that stands behind the button for the others, or alone.
Future<void> _more(WidgetTester tester, LegalScreen screen, String words) async {
  if (find.text(words).evaluate().isEmpty) {
    await tester.tap(find.text('Actions').first);
    await screen.settle();
  }
  await screen.tap(words);
}

/// An act of the first row that has any.
/// Opens every row that opens, and what opens within it, so that what it holds is read as well.
Future<void> _unfoldAll(WidgetTester tester) async {
  for (var at = 0; at < find.byType(FoldRow).evaluate().length; at++) {
    if (tester.widget<FoldRow>(find.byType(FoldRow).at(at)).isOpen) continue;
    final row = find.descendant(of: find.byType(FoldRow).at(at), matching: find.byType(EntryRow));
    await tester.ensureVisible(row.first);
    await tester.tap(row.first);
    await tester.pumpAndSettle();
  }
}

/// What is known of a key result stands under its row.
Future<void> _unfoldGoals(WidgetTester tester) async {
  for (final row in find.byType(GoalRow).evaluate().toList().reversed) {
    final one = find.byElementPredicate((element) => element == row);
    await tester.ensureVisible(one);
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: one, matching: find.byType(InkWell)).first);
    await tester.pumpAndSettle();
  }
}

/// The first piece of work has its second act beside the first.
Future<void> _behind(WidgetTester tester, LegalScreen screen, String words) async {
  await tester.tap(find.text(words).first);
  await screen.settle();
}

/// What is known of a piece of work stands under its row.
Future<void> _unfoldWork(WidgetTester tester) async {
  final rows = find.descendant(of: find.byType(WorkRows), matching: find.byType(FoldRow));
  for (var at = rows.evaluate().length - 1; at >= 0; at--) {
    await tester.ensureVisible(rows.at(at));
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: rows.at(at), matching: find.byType(InkWell)).first);
    await tester.pumpAndSettle();
  }
}
