import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow, FoldRow;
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
  // Nothing was agreed for these yet.
  for (final id in const [2, 3, 7])
    '$_at/$id/follow-up': const {
      'data': {
        'measures': <dynamic>[],
        'reviews': <dynamic>[],
        'paper_version': null,
        'is_followed': false,
        'withheld': false,
      },
    },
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
        await _unfoldAll(tester);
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
        await _unfoldAll(tester);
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

      // In the row the place stands at the end, and how much is known directly under it.
      expect(screen.lines, contains('83.8'));
      expect(screen.lines, contains('85% known'));
      expect(
        screen.says('Only 35% of what counts is known, and at least 50% is needed for a score.'),
        isTrue,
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
      await screen.tap('The center looks for opportunities');
      expect(screen.says('Waits for the books'), isTrue);
      expect(screen.says('Found: 1'), isTrue);
      expect(screen.says('Found: 0'), isFalse);
    });

    testWidgets('as a list leave out the settled ones and say so', (tester) async {
      final screen = await _open(tester, 'strategy.opportunities', at: const {'view': 'list'});
      expect(screen.asked.last.query, containsPair('stage', 'open'));
      expect(screen.narrowedTo('Stage'), 'Open');

      await screen.widen('Stage');
      expect(screen.asked.last.query, containsPair('stage', 'all'));
    });

    testWidgets('stand by their priority until another order is asked for', (tester) async {
      final screen = await _open(tester, 'strategy.opportunities', at: const {'view': 'list'});
      expect(screen.asked.last.query['sort'], isNull);

      await screen.tap('Order');
      expect(screen.says('Highest priority'), isTrue);
      expect(screen.lines, isNot(contains('Show all')));
      await screen.tap('Newest');
      expect(screen.asked.last.query, containsPair('sort', 'found'));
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
      await _unfoldAll(tester);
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

    testWidgets('is taken back by whoever asked, and by nobody else', (tester) async {
      final waits = _data('opportunities-2')['waits_for'] as Map;
      Map<String, dynamic> asked(bool mine) => _changed('opportunities-2', {
        'waits_for': {...waits, 'may_answer': false, 'may_take_back': mine},
      });
      final other = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '2'},
        answers: {'$_at/2': asked(false)},
      );
      expect(other.lines, isNot(contains('Take the request back')));

      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '2'},
        answers: {
          '$_at/2': asked(true),
          'POST $_at/2/moves/${waits['id']}/withdraw': const {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, isNot(contains('Approve')));
      await screen.tap('Take the request back');
      await tester.tap(find.text('Take the request back').last);
      await screen.settle();
      expect(_sent(screen), hasLength(1));
      expect(screen.lines, contains('The request was taken back.'));
    });

    testWidgets('is asked money for in the digits the server reads', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1'},
        answers: {
          'POST $_at/1/moves': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Actions');
      await screen.tap('Ask for a budget or a step outside');
      expect(find.text('Currency'), findsNothing);
      await screen.enter('How much', '٢٥٠٫٥');
      await screen.enter('Currency', 'kwd');
      await tester.tap(find.text('Who').last);
      await screen.settle();
      await tester.tap(find.text('Mariam Al-Sabah').last);
      await screen.settle();
      await screen.enter('Reason', 'A better sign');
      await tester.tap(find.text('Ask for a budget or a step outside').last);
      await screen.settle();
      final body = _sent(screen).single.body! as Map;
      expect(body['budget'], {'amount': '250.5', 'currency': 'KWD'});
      expect(body, containsPair('to', _data('opportunities-one')['stage']['value']));
      expect(body, containsPair('is_outside', false));
      expect(body, containsPair('revision', _data('opportunities-one')['revision']));
    });

    testWidgets('has a figure written down for a day that has none', (tester) async {
      final follow = centerAnswer('opportunities-one-follow-up');
      final point = ((follow['data']['measures'] as List).first['checkpoints'] as List).first;
      (point as Map)['reading'] = null;
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1', 'tab': 'work'},
        answers: {
          '$_at/1/follow-up': follow,
          'POST $_at/1/readings': const {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, isNot(contains('300')));
      await screen.tap('Write a figure down');
      await tester.tap(find.text('For which day').last);
      await screen.settle();
      await tester.tap(find.textContaining('31 Aug 2026').last);
      await screen.settle();
      await screen.enter('Figure', '٣١٠');
      await screen.enter('How it was counted', 'At the door');
      await screen.tap('Save');
      expect(_sent(screen).single.body, {
        'measure': 'visitors',
        'on': '2026-08-31',
        'value': '310',
        'how': 'At the door',
      });
    });

    testWidgets('that came to its end keeps its reasons one by one', (tester) async {
      final stage = {
        'value': 'outcome_review',
        'label': {'text': 'Looking back', 'text_ar': 'مراجعة النتيجة'},
      };
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1', 'tab': 'work'},
        answers: {
          '$_at/1': _changed('opportunities-one', {'stage': stage}),
          'POST $_at/1/reviews': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Write what came of it');
      await screen.enter('Why it went this way', 'Too few came\n\n The sign was late ');
      for (final (box, answer) in const [
        ('What is done now', 'Put one thing right'),
        ('How it came out', 'Reached in part'),
      ]) {
        await tester.tap(find.text(box).last);
        await screen.settle();
        await tester.tap(find.text(answer).last);
        await screen.settle();
      }
      await screen.enter('What was learned', 'Count first');
      await screen.tap('Save');
      final body = _sent(screen).single.body! as Map;
      expect(body['reasons'], ['Too few came', 'The sign was late']);
      expect(body, containsPair('kind', 'outcome'));
      expect(body, containsPair('chosen', 'repair'));
      expect(body, containsPair('lesson', 'Count first'));
    });

    testWidgets('is looked back on with what shows the reasons', (tester) async {
      final found = centerAnswer('opportunities-evidence');
      final other = {...(found['data'] as List).first as Map, 'id': 77, 'quote': 'The door count'};
      final screen = await _open(
        tester,
        'strategy.opportunity',
        at: const {'opportunity': '1', 'tab': 'work'},
        answers: {
          '$_at/evidence': {
            'data': [other],
          },
          'POST $_at/1/reviews': const {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Look back on the way');
      await screen.enter('Why it went this way', 'Too few came');
      await screen.tap('What is done now');
      await screen.tap('Put one thing right');
      // Its own evidence is offered at once, and the rest of the company's by its words.
      await screen.tap('What it rests on');
      await screen.tap('Counted at the door.');
      expect(screen.lines, contains('4 Sep 2026'));
      await screen.enter('Search', 'door');
      await tester.pump(const Duration(seconds: 1));
      await screen.settle();
      expect(screen.asked.last.query, containsPair('words', 'door'));
      await screen.tap('The door count');
      await screen.tap('Apply');
      await screen.tap('Look at it again on');
      await screen.tap('Take this day');
      await screen.tap('Save');
      final body = _sent(screen).single.body! as Map;
      expect(body, containsPair('kind', 'progress'));
      expect(body['evidence_ids'], unorderedEquals([9, 77]));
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
      await _unfoldAll(tester);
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
      await _unfoldAll(tester);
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

/// Every row that opens in its place, also those within others.
Future<void> _unfoldAll(WidgetTester tester) async {
  for (var at = 0; at < find.byType(FoldRow).evaluate().length; at++) {
    final fold = find.byType(FoldRow).at(at);
    if (tester.widget<FoldRow>(fold).isOpen) continue;
    final row = find.descendant(of: fold, matching: find.byType(EntryRow));
    await tester.ensureVisible(row.first);
    await tester.tap(row.first);
    await tester.pumpAndSettle();
  }
}
