import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/strategy/chances/papers_screens.dart' show added;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1/opportunities';

const _pages = {
  'strategy.opportunities': 'open',
  'strategy.opportunity': 'open',
  'strategy.papers': 'open',
  'strategy.paper': 'open',
};

const _all = [
  'strategy.view',
  'strategy.prepare',
  'strategy.view_finance',
  'strategy.approve',
  'strategy.export',
  'reports.export',
];

/// The answers of the server to every page of the piece.
Map<String, Object> _answers() => {
  _at: centerAnswer('opportunities'),
  '$_at/board': centerAnswer('opportunities-board'),
  '$_at/choices': centerAnswer('opportunities-choices'),
  '$_at/lessons': centerAnswer('opportunities-lessons'),
  '$_at/1': centerAnswer('opportunities-one'),
  '$_at/2': centerAnswer('opportunities-2'),
  '$_at/3': centerAnswer('opportunities-3'),
  '$_at/7': centerAnswer('opportunities-7'),
  '$_at/1/follow-up': centerAnswer('opportunities-one-follow-up'),
  '$_at/papers': centerAnswer('opportunities-papers'),
  '$_at/papers/1': centerAnswer('opportunities-papers-one'),
  '$_at/papers/3': centerAnswer('opportunities-papers-3'),
};

Map<String, dynamic> _changed(String name, Map<String, Object?> over) {
  final answer = centerAnswer(name);
  (answer['data'] as Map).addAll(over);

  return answer;
}

/// The same for somebody whose rights are these.
Map<String, dynamic> _seenBy(String name, {bool prepare = false, bool money = false}) =>
    _changed(name, {
      'may': {'prepare': prepare, 'see_money': money, 'approve': false},
    });

Map _data(String name) => centerAnswer(name)['data'] as Map;

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _all,
  String locale = 'en',
  Size size = const Size(390, 9000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  answers: {..._answers(), ...answers},
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

const _everyPage = <(String, Map<String, String>)>[
  ('strategy.opportunities', {}),
  ('strategy.opportunities', {'view': 'list'}),
  ('strategy.opportunities', {'view': 'lessons'}),
  ('strategy.opportunity', {'opportunity': '1'}),
  ('strategy.opportunity', {'opportunity': '3', 'tab': 'basis'}),
  ('strategy.opportunity', {'opportunity': '1', 'tab': 'money'}),
  ('strategy.opportunity', {'opportunity': '1', 'tab': 'work'}),
  ('strategy.opportunity', {'opportunity': '1', 'tab': 'history'}),
  ('strategy.opportunity', {'opportunity': '2'}),
  ('strategy.opportunity', {'opportunity': '7'}),
  ('strategy.papers', {}),
  ('strategy.paper', {'paper': '1'}),
  ('strategy.paper', {'paper': '3'}),
];

void main() {
  group('every page', () {
    testWidgets('reads from right to left, narrow, with large text and in the dark', (
      tester,
    ) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(
          tester,
          page,
          at: at,
          locale: 'ar',
          size: const Size(320, 24000),
          textScale: 1.6,
          brightness: Brightness.dark,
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

    testWidgets('offers nothing to somebody who may only read', (tester) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(
          tester,
          page,
          at: at,
          permissions: const ['strategy.view', 'strategy.view_finance'],
          answers: {
            for (final (path, name) in const [
              ('1', 'opportunities-one'),
              ('3', 'opportunities-3'),
              ('7', 'opportunities-7'),
            ])
              '$_at/$path': _seenBy(name, money: true),
            '$_at/2': _changed('opportunities-2', {
              'may': {'prepare': false, 'see_money': true, 'approve': false},
              'waits_for': {
                ..._data('opportunities-2')['waits_for'] as Map,
                'may_answer': false,
                'may_take_back': false,
              },
            }),
          },
        );
        expect(screen.asked.where((one) => one.path.endsWith('/choices')), isEmpty);
        expect(
          screen.lines.toSet().intersection(const {
            'Actions',
            'Look now',
            'Approve',
            'Refuse',
            'Go on: Completed',
            'Add evidence',
            'Give a task',
            'Look back on the way',
            'Write a figure down',
            'Take as PDF',
          }),
          isEmpty,
          reason: '$page $at',
        );
      }
    });
  });

  group('the opportunities', () {
    testWidgets('never have a place in the order without how much is known', (tester) async {
      final screen = await _open(tester, 'strategy.opportunities');

      expect(screen.lines, contains('Priority 83.8 of 100, 85% known'));
      expect(
        screen.lines,
        contains('Only 35% of what counts is known, and at least 50% is needed for a score.'),
      );
      expect(screen.says('Priority 0'), isFalse);
      // A stage with nothing in it is named, and is no empty place.
      expect(screen.says('Nothing is at: First look, Research'), isTrue);
      expect(screen.lines, contains('13 questions could not be answered.'));
    });

    testWidgets('say what the center could not answer, and what came of the others', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.opportunities');
      await screen.tap('What was asked');
      expect(screen.lines, contains('Waits for the books'));
      expect(screen.lines, contains('Found: 1'));
      expect(screen.says('Found: 0'), isFalse);
    });

    testWidgets('as a list leave out the settled ones and say so', (tester) async {
      final screen = await _open(tester, 'strategy.opportunities', at: const {'view': 'list'});
      expect(screen.asked.last.query, containsPair('stage', 'open'));
      expect(screen.says('Stage: Open'), isTrue);

      await screen.tap('Show all');
      expect(screen.asked.last.query, containsPair('stage', 'all'));
    });

    testWidgets('are narrowed by what the link says', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunities',
        at: const {'view': 'list', 'stage': 'plan', 'type': 'market', 'words': 'shop'},
        answers: {
          _at: (Asked asked) => asked.query['type'] == null
              ? centerAnswer('opportunities')
              : <String, dynamic>{
                  'data': <dynamic>[],
                  'meta': centerAnswer('opportunities')['meta'],
                },
        },
      );
      expect(
        screen.asked.last.query,
        allOf(
          containsPair('stage', 'plan'),
          containsPair('type', 'market'),
          containsPair('words', 'shop'),
        ),
      );
      expect(screen.lines, isNot(contains('No opportunity is on record.')));
      expect(screen.says('There may be more without the filters'), isFalse);
      expect(screen.says('No opportunity is on record'), isFalse);
    });

    testWidgets('of which none is open do not say that there is none', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunities',
        at: const {'view': 'list'},
        answers: {
          _at: {
            'data': <dynamic>[],
            'meta': {...centerAnswer('opportunities')['meta'] as Map, 'total': 0, 'withheld': true},
          },
        },
      );
      expect(screen.says('None is open now.'), isTrue);
      expect(screen.says('No opportunity is on record'), isFalse);
      expect(screen.lines, contains('Part of this is not open to you.'));
    });

    testWidgets('begin with what somebody saw', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunities',
        answers: {
          'POST $_at': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Actions');
      await screen.tap('Write one down');
      await screen.enter('What it is', 'شاي للمكاتب');
      await screen.enter('Why you think of it', 'Three offices asked.');
      await tester.tap(find.text('Write one down').last);
      await screen.settle();
      expect(_sent(screen), isEmpty, reason: 'its type and what it is about are missing');
    });

    testWidgets('closed to this reader, they are not said to be none', (tester) async {
      final screen = await _open(tester, 'strategy.opportunities', answers: {_at: 403});
      expect(screen.says('No opportunity'), isFalse);
    });
  });

  group('an opportunity', () {
    testWidgets('that waits is said yes to as it stands here, once', (tester) async {
      final answer = Completer<Object>();
      final waits = _data('opportunities-2')['waits_for'] as Map;
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '2'},
        answers: {'POST $_at/2/moves/${waits['id']}/approve': (Asked _) => answer.future},
      );
      expect(screen.lines, contains('1 amount is an assumption: sales'));
      // No step is offered that the server would refuse while it waits.
      expect(screen.says('Go on:'), isFalse);

      await screen.tap('Approve');
      await screen.enter('Note', 'Within the budget');
      await tester.tap(find.text('Approve').last);
      await tester.pump();
      await tester.tap(find.text('Approve').last, warnIfMissed: false);
      await screen.settle();
      expect(_sent(screen).single.body, {'digest': waits['digest'], 'note': 'Within the budget'});

      final before = screen.asked.length;
      answer.complete((
        422,
        {
          'message': 'Refused',
          'problems': ['law_blocks_it'],
          'details': [
            {'en': 'The law stands in the way.', 'ar': 'القانون يمنع ذلك.'},
          ],
        },
      ));
      await screen.settle();
      expect(screen.lines, contains('The law stands in the way.'));
      expect(screen.asked.skip(before).map((one) => one.path), contains('$_at/2'));
    });

    testWidgets('is refused with a reason alone', (tester) async {
      final waits = _data('opportunities-2')['waits_for'] as Map;
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '2'},
        answers: {
          'POST $_at/2/moves/${waits['id']}/refuse': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Refuse');
      await tester.tap(find.text('Refuse').last);
      await screen.settle();
      expect(_sent(screen), isEmpty);
      await screen.enter('Reason', 'Too dear');
      await tester.tap(find.text('Refuse').last);
      await screen.settle();
      expect(_sent(screen).single.body, {'digest': waits['digest'], 'note': 'Too dear'});
    });

    testWidgets('says what the paper lacks before it asks for a yes', (tester) async {
      final papers = [
        for (final paper in _data('opportunities-2')['papers'] as List)
          {
            ...paper as Map,
            'gaps': {
              'withheld': false,
              'rows': [
                {
                  'key': 'no_until',
                  'said': {'text': 'No last day is named.', 'text_ar': 'لم يُحدد آخر يوم.'},
                },
              ],
            },
          },
      ];
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '2'},
        answers: {
          '$_at/2': _changed('opportunities-2', {'papers': papers}),
        },
      );
      final lines = screen.lines.toList();
      expect(lines.indexOf('No last day is named.'), greaterThan(0));
      expect(lines.indexOf('No last day is named.'), lessThan(lines.indexOf('Approve')));
    });

    testWidgets('goes on only when all is there, with the revision that was read', (tester) async {
      final first = await _open(tester, 'strategy.opportunity', at: const {'opportunity': '3'});
      expect(first.lines, contains('What has to be there before: First look'));
      expect(first.says('Go on:'), isFalse);

      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1'},
        answers: {
          'POST $_at/1/moves': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Go on: Completed');
      await tester.tap(find.text('Go on: Completed').last);
      await screen.settle();
      expect(_sent(screen), isEmpty, reason: 'what was done outside is marked with what shows it');
      await screen.enter('What shows that it was done', 'The lease');
      await tester.tap(find.text('Go on: Completed').last);
      await screen.settle();
      expect(_sent(screen).single.body, {
        'to': 'completed',
        'evidence': 'The lease',
        'revision': _data('opportunities-one')['revision'],
      });
    });

    testWidgets('tells a side nobody judged from one that is withheld', (tester) async {
      final says = [
        {
          ...(_data('opportunities-one')['says'] as List).first as Map,
          'state': 'withheld',
          'why': null,
        },
        ...(_data('opportunities-one')['says'] as List).skip(1),
      ];
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1'},
        answers: {
          '$_at/1': _changed('opportunities-one', {'says': says}),
        },
      );
      expect(screen.lines, contains('Not open to you'));
      expect(screen.lines, contains('Not judged yet'));
      expect(screen.lines, contains('20,000.000 KWD to 30,000.000 KWD'));
      expect(screen.lines, contains('Rent goes up (Medium), A lease of three years'));
    });

    testWidgets('sets what was measured beside what was agreed', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1', 'tab': 'work'},
      );
      expect(screen.lines, contains('−200 apart (−40.0%)'));
      // Books that were not read to the end give no figure.
      expect(screen.lines, contains('Not known'));
      expect(
        screen.lines,
        contains('The books of these days were not read to the end yet. It is asked again.'),
      );
    });

    testWidgets('keeps the money from somebody who may not see it', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1', 'tab': 'money'},
        permissions: const ['strategy.view'],
        answers: {'$_at/1': _seenBy('opportunities-one')},
      );
      expect(screen.lines, isNot(contains('Each version stays as it was written.')));
      expect(screen.lines, contains('Why us'));
    });

    testWidgets('that is not there says so and nothing else', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1'},
        answers: {'$_at/1': 404},
      );
      expect(screen.says('A shop in Kuwait'), isFalse);
    });

    testWidgets('read for the company before is left out', (tester) async {
      final late = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1'},
        answers: {'$_at/1': (Asked _) => late.future, '/strategy/companies/2/opportunities/1': 404},
      );
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      late.complete(centerAnswer('opportunities-one'));
      await screen.settle();
      expect(screen.says('A shop in Kuwait'), isFalse);
    });
  });

  group('a paper', () {
    testWidgets('says first what it lacks, and gives no figure it has not', (tester) async {
      final screen = await _open(tester, 'strategy.paper', at: const {'paper': '3'});
      final lines = screen.lines.toList();
      expect(
        lines.indexOf('What is lacking before anything can be recommended'),
        lessThan(lines.indexOf('Nothing is recommended: something is lacking')),
      );
      expect(lines, contains('Not worked out'));
      expect(lines, contains('No way has figures yet, so nothing can be worked out.'));
      expect(lines.where((line) => line.startsWith('0')), isEmpty);
    });

    testWidgets('sets its ways beside doing nothing, with why a figure is missing', (tester) async {
      final screen = await _open(tester, 'strategy.paper', at: const {'paper': '1'});
      expect(screen.lines, contains('Do nothing'));
      expect(screen.lines, contains('12 months from 1 Sep 2026, in KWD'));
      expect(
        screen.lines,
        contains('Nobody said over how many months this outlay wears out: fitting (month 1).'),
      );
      expect(screen.lines, contains('6,000.000 KWD, at the start'));
      expect(screen.lines, contains('3,000.000 KWD a month, months 1 to 12'));
      // Whoever answers for it is not among the people of the paper: not known, and not nobody.
      expect(screen.lines, contains('Not known'));

      await screen.tap('Every month in figures');
      expect(screen.lines, contains('At the start'));
      expect(screen.lines, contains('Cash so far'));
    });

    testWidgets('of which the law is withheld says so in place of an outcome', (tester) async {
      final paper = centerAnswer('opportunities-papers-one');
      ((paper['data'] as Map)['shown'] as Map)
        ..['law'] = {'withheld': true}
        ..['gaps'] = {'rows': <dynamic>[], 'withheld': true};
      final screen = await _open(
        tester,
        'strategy.paper',
        at: const {'paper': '1'},
        answers: {'$_at/papers/1': paper},
      );
      expect(screen.lines, contains('What the law says of it is not open to you.'));
      expect(screen.lines, contains('Part of this is not open to you.'));
      expect(screen.lines, isNot(contains('Nothing in the way')));
    });

    testWidgets('of an earlier version says that a newer one was written', (tester) async {
      final paper = centerAnswer('opportunities-papers-one');
      ((paper['data'] as Map)['shown'] as Map)['version'] = 1;
      final screen = await _open(
        tester,
        'strategy.paper',
        at: const {'paper': '1', 'version': '1'},
        answers: {'$_at/papers/1/versions/1': paper},
      );
      expect(screen.lines, contains('Open the newest'));
      expect(screen.says('You are reading version 1.'), isTrue);
    });
  });

  test('the months of a line are told as they were written', () {
    // Exactly as the server writes them, whatever the places.
    expect(added('12000.000', '0.500'), '12000.500');
    expect(added('-3.5', '1'), '-2.5');
    expect(added(null, '1.000'), isNull);
  });
}
