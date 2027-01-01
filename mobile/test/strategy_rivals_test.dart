import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show FoldRow;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart' show TrendChart;

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';

const _pages = {
  'strategy.knowledge': 'open',
  'strategy.rivals': 'open',
  'strategy.rival': 'open',
  'strategy.rivalsCompare': 'open',
  'strategy.rivalsChanges': 'open',
};

/// Everything somebody who works with competitors may do.
const _mayAll = [
  'strategy.view',
  'strategy.manage_watchlists',
  'strategy.evaluate_sources',
  'strategy.prepare',
];

/// The answers of the server to every page of the piece.
Map<String, Object> _answers() => {
  '$_at/rivals': centerAnswer('rivals'),
  '$_at/rivals/1': centerAnswer('rivals-one'),
  '$_at/rivals/1/items': centerAnswer('rivals-one-items'),
  '$_at/rivals/1/items/1': centerAnswer('rivals-one-items-one'),
  '$_at/rivals/1/sightings': centerAnswer('rivals-one-sightings'),
  '$_at/rivals/1/evidence': centerAnswer('rivals-one-evidence'),
  '$_at/rival-comparisons': centerAnswer('rival-comparisons'),
  '$_at/rival-comparisons/series': centerAnswer('rival-comparisons-series'),
  '$_at/rival-matches': centerAnswer('rival-matches'),
  '$_at/rival-changes': centerAnswer('rival-changes'),
  '$_at/rival-changes/16/effect': centerAnswer('rival-changes-one-effect'),
  '$_at/rival-outlooks': centerAnswer('rival-outlooks'),
  '$_at/rival-outlooks/3/effect': centerAnswer('rival-outlooks-one-effect'),
  '$_at/rival-responses': centerAnswer('rival-responses'),
  '$_at/rival-responses/1': centerAnswer('rival-responses-one'),
};

Map<String, dynamic> _changed(String name, void Function(Map<String, dynamic> data) change) {
  final answer = centerAnswer(name);
  change(answer['data'] as Map<String, dynamic>);

  return answer;
}

/// A list of the server with only those rows of it that [holds] is true of.
Map<String, dynamic> _only(String name, bool Function(Map<String, dynamic> row) holds) {
  final answer = centerAnswer(name);
  final rows = [
    for (final row in answer['data'] as List)
      if (holds(row as Map<String, dynamic>)) row,
  ];

  return {
    ...answer,
    'data': rows,
    'meta': {...answer['meta'] as Map, 'total': rows.length},
  };
}

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _mayAll,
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
  ('strategy.rivals', {}),
  ('strategy.rival', {'party': '1'}),
  ('strategy.rival', {'party': '1', 'tab': 'items'}),
  ('strategy.rival', {'party': '1', 'tab': 'prices'}),
  ('strategy.rival', {'party': '1', 'tab': 'offers'}),
  ('strategy.rival', {'party': '1', 'tab': 'changes'}),
  ('strategy.rival', {'party': '1', 'tab': 'evidence'}),
  ('strategy.rival', {'party': '1', 'tab': 'items', 'item': '1'}),
  ('strategy.rivalsCompare', {}),
  ('strategy.rivalsCompare', {'offer': 'offer.shampoo'}),
  ('strategy.rivalsCompare', {'view': 'matches'}),
  ('strategy.rivalsChanges', {}),
  ('strategy.rivalsChanges', {'view': 'ahead'}),
  ('strategy.rivalsChanges', {'view': 'answers'}),
  ('strategy.rivalsChanges', {'change': '16'}),
  ('strategy.rivalsChanges', {'outlook': '3'}),
  ('strategy.rivalsChanges', {'response': '1'}),
];

/// Opens every row that holds something under itself, as a hand would, from the last to the first.
Future<void> _unfold(WidgetTester tester, LegalScreen screen) async {
  for (var at = find.byType(FoldRow).evaluate().length - 1; at >= 0; at--) {
    final head = find
        .descendant(of: find.byType(FoldRow).at(at), matching: find.byType(InkWell))
        .first;
    await tester.ensureVisible(head);
    await tester.tap(head);
    await screen.settle();
  }
}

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
          answers: {
            if (at.containsKey('offer'))
              '$_at/rival-comparisons': centerAnswer('rival-comparisons-one'),
          },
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
        final screen = await _open(tester, page, at: at, permissions: const ['strategy.view']);
        for (final act in const [
          'Name a competitor',
          'Read their pages now',
          'Stop following',
          'Follow a page',
          'Confirm',
          'Does not match',
          'Make it a task',
          'Choose this',
          'It was carried out',
          'Actions',
        ]) {
          expect(screen.lines, isNot(contains(act)), reason: '$page $at');
        }
        expect(find.byTooltip('Actions'), findsNothing, reason: '$page $at');
      }
    });

    testWidgets('says what went wrong, and shows no figure in its place', (tester) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(
          tester,
          page,
          at: at,
          answers: {for (final path in _answers().keys) path: 500},
        );
        expect(tester.takeException(), isNull, reason: '$page $at');
        expect(screen.lines, isNot(contains('0')), reason: '$page $at');
        expect(screen.lines, contains('Try again'), reason: '$page $at');
      }
    });
  });

  group('the directory', () {
    testWidgets('says how close each is and out of how much that is known', (tester) async {
      final screen = await _open(tester, 'strategy.rivals');

      expect(screen.lines, contains('Quay Goods'));
      expect(screen.says('58.3'), isTrue);
      expect(screen.says('60%'), isTrue);
      // The profile does not name everything it needs, and that is said before anybody relies on it.
      expect(screen.says('Nothing is written yet under'), isTrue);
    });

    testWidgets('a row says how much of its closeness is known, and that no page is followed', (
      tester,
    ) async {
      final answer = centerAnswer('rivals');
      final row = (answer['data'] as List).first as Map<String, dynamic>
        ..['last_read_at'] = null
        ..['pages'] = 0;
      (row['fit'] as Map<String, dynamic>)
        ..['value'] = '71.5'
        ..['coverage'] = '45.00';
      answer['data'] = [row];
      final screen = await _open(tester, 'strategy.rivals', answers: {'$_at/rivals': answer});

      expect(screen.says('45% of what counts is known'), isTrue);
      expect(screen.says('Last read: No page is followed'), isTrue);
      expect(screen.says('Last read: Not read yet'), isFalse);
    });

    testWidgets('a closeness that is not worked out gives its reason and no nought', (
      tester,
    ) async {
      final answer = centerAnswer('rivals');
      final row = (answer['data'] as List).first as Map<String, dynamic>;
      (row['fit'] as Map<String, dynamic>)['value'] = null;
      answer['data'] = [row];
      final screen = await _open(tester, 'strategy.rivals', answers: {'$_at/rivals': answer});

      expect(screen.says('0 of 100'), isFalse);
      expect(screen.says('58.3'), isFalse);
    });

    testWidgets('an empty one is told from one that a filter emptied', (tester) async {
      final none = _only('rivals', (_) => false);
      final first = await _open(tester, 'strategy.rivals', answers: {'$_at/rivals': none});
      final empty = first.lines.toSet();
      // Before the first one the register is its sentence and the act, once, and nothing to narrow no rows by.
      expect(first.lines.where((line) => line == 'Name a competitor'), hasLength(1));
      expect(empty, isNot(contains('Which competitors')));
      final narrowed = await _open(
        tester,
        'strategy.rivals',
        at: const {'q': 'quay'},
        answers: {'$_at/rivals': none},
      );
      expect(narrowed.asked.last.query, containsPair('words', 'quay'));
      expect(narrowed.lines, contains('Nothing fits what is chosen above.'));
      expect(empty, isNot(contains('Nothing fits what is chosen above.')));
    });

    testWidgets('of another company does not keep what a link asked of the first', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivals',
        at: const {'q': 'quay'},
        answers: {
          '/strategy/companies/2/rivals': _only('rivals', (row) => row['id'] == 2),
          '/strategy/companies/2/rival-changes': _only('rival-changes', (_) => false),
        },
      );
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      final asked = screen.asked.lastWhere((one) => one.path == '/strategy/companies/2/rivals');
      expect(asked.query, isNot(contains('words')));
      expect(screen.lines, isNot(contains('Quay Goods')));
      expect(screen.lines, contains('Dune Care'));
      expect(screen.lines, contains('Nothing that weighs much was seen at them.'));
    });

    testWidgets('begins with the changes at them that weighed most', (tester) async {
      final screen = await _open(tester, 'strategy.rivals');
      final asked = screen.asked.firstWhere((one) => one.path == '$_at/rival-changes');
      expect(asked.query, allOf(containsPair('weight', 'material'), containsPair('per_page', '3')));
      expect(
        screen.lines.indexOf('What changed at them'),
        inExclusiveRange(0, screen.lines.indexOf('Whom the company follows')),
      );
    });

    testWidgets('names a competitor, and says why it was refused', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivals',
        answers: {
          'POST $_at/rivals': (
            422,
            {
              'message': 'Refused',
              'problems': ['strategy_rival_known'],
              'details': [
                {'en': 'This one is on file already.', 'ar': 'هذا مسجل مسبقاً.'},
              ],
            },
          ),
        },
      );
      await screen.tap('Name a competitor');
      await screen.enter('Name', '  New Quay ');
      await screen.tap('Name a competitor');

      expect((_sent(screen).single.body! as Map)['name'], 'New Quay');
      expect(screen.lines, contains('This one is on file already.'));
    });
  });

  group('one competitor', () {
    testWidgets('is left out of the count with a reason, once', (tester) async {
      final answer = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.rival',
        at: const {'party': '1'},
        answers: {'POST $_at/rivals/1/decision': (Asked _) => answer.future},
      );
      await tester.tap(find.text('Actions').first);
      await screen.settle();
      await screen.tap('Stop following');
      await screen.enter('Reason', 'They closed');
      await tester.tap(find.text('Stop following').last);
      await tester.pump();
      await tester.tap(find.text('Stop following').last, warnIfMissed: false);
      await screen.settle();

      expect(_sent(screen).single.body, {'decision': 'exclude', 'because': 'They closed'});
      answer.complete({
        'data': {'id': 1},
      });
      await screen.settle();
      expect(_sent(screen), hasLength(1));
    });

    testWidgets('not there for this company says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rival',
        at: const {'party': '1'},
        answers: {'$_at/rivals/1': 404},
      );
      expect(screen.lines, isNot(contains('Quay Goods')));
      expect(tester.takeException(), isNull);
    });

    testWidgets('an item asked about is not said to stand beside none of ours', (tester) async {
      final answer = _changed('rivals-one-items-one', (data) {
        final match = (data['matches'] as List).first as Map<String, dynamic>;
        (match['state'] as Map<String, dynamic>)['value'] = 'suggested';
        data['matches'] = [match];
      });
      const at = {'party': '1', 'tab': 'items', 'item': '1'};
      final asked = await _open(
        tester,
        'strategy.rival',
        at: at,
        answers: {'$_at/rivals/1/items/1': answer},
      );
      expect(asked.lines, contains('The same as ours?'));
      expect(asked.lines, contains('Lay beside an offer of ours'));
      expect(asked.says('It stands beside none of our offers'), isFalse);

      final none = _changed('rivals-one-items-one', (data) => data['matches'] = <dynamic>[]);
      final alone = await _open(
        tester,
        'strategy.rival',
        at: at,
        answers: {'$_at/rivals/1/items/1': none},
      );
      expect(alone.says('It stands beside none of our offers'), isTrue);
    });

    testWidgets('their list price and an offer of theirs stay two prices', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rival',
        at: const {'party': '1', 'tab': 'items', 'item': '1'},
      );
      expect(screen.lines, contains('List price'));
      expect(screen.lines, contains('Price of an offer'));
      expect(find.byType(TrendChart), findsOneWidget);
    });

    testWidgets('evidence is asked for by what it is of', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rival',
        at: const {'party': '1', 'tab': 'evidence'},
      );
      await screen.tap('What it rests on');
      final asked = screen.asked.last;
      expect(asked.path, '$_at/rivals/1/evidence');
      expect(asked.query, containsPair('of', 'sighting'));
      expect(asked.query, containsPair('id', isNotEmpty));
    });

    testWidgets('says once how what was seen is told', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rival',
        at: const {'party': '1', 'tab': 'evidence'},
      );
      const note = 'With the day it was seen and what it rests on.';
      expect(screen.lines.where((line) => line.contains(note)), hasLength(1));
    });
  });

  group('the comparisons', () {
    testWidgets('give a distance only where the two compare, and else the reason', (tester) async {
      final answer = centerAnswer('rival-comparisons');
      final row = ((answer['data'] as Map)['rows'] as List).first as Map<String, dynamic>;
      (answer['data'] as Map)['rows'] = [row];
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        answers: {'$_at/rival-comparisons': answer},
      );

      // Over the offers each distance once, and under its offer again with what limits it.
      final led = screen.times('% below ours') + screen.times('% above ours');
      expect(led, 2);
      await _unfold(tester, screen);
      expect(screen.lines, contains('10% below ours'));
      expect(screen.lines, contains('The two prices hold in different countries.'));
      expect(screen.lines, contains('One price includes tax and the other does not.'));
      // Two of four compare: two distances, whatever the prices say.
      expect(screen.times('% below ours') + screen.times('% above ours'), led + 2);
      expect(screen.says('Shown: 1 of 4 offers of ours and 4 of 4 competitors.'), isTrue);
    });

    testWidgets('name together whom nothing is known of that matches', (tester) async {
      final answer = centerAnswer('rival-comparisons');
      final data = answer['data'] as Map;
      final row = (data['rows'] as List).first as Map<String, dynamic>;
      for (final cell in (row['cells'] as List).skip(2)) {
        (cell as Map)
          ..['state'] = 'nothing_like_it'
          ..['pair'] = null
          ..['item'] = null;
      }
      data['rows'] = [row];
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        answers: {'$_at/rival-comparisons': answer},
      );
      await _unfold(tester, screen);
      expect(screen.times('Nothing that matches it is known at: '), 1);
      expect(besideOneAnother(tester), 2);
    });

    testWidgets('a price nobody stated gives its reason and no nought', (tester) async {
      final answer = centerAnswer('rival-comparisons');
      final row = ((answer['data'] as Map)['rows'] as List).first as Map<String, dynamic>;
      (row['offer'] as Map<String, dynamic>)['price'] = null;
      row['why_no_price'] = [
        {'key': 'x', 'text': 'The profile states no price.', 'text_ar': 'لا سعر في الملف.'},
      ];
      (answer['data'] as Map)['rows'] = [row];
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        answers: {'$_at/rival-comparisons': answer},
      );
      await _unfold(tester, screen);
      expect(screen.lines, contains('The profile states no price.'));
      expect(screen.says('Stated on'), isFalse);
    });

    testWidgets('a link keeps whom it names, and the kind of price is asked for anew', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.rivalsCompare', at: const {'rivals': '1,2'});
      expect(screen.asked.last.query, {'rivals[0]': '1', 'rivals[1]': '2', 'price': 'list'});
      await screen.tap('List price');
      await screen.tap('Price of an offer');
      expect(screen.asked.last.query, containsPair('price', 'offer'));
    });

    testWidgets('one offer in full does not take silence for a lack', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        at: const {'offer': 'offer.shampoo'},
        answers: {'$_at/rival-comparisons': centerAnswer('rival-comparisons-one')},
      );
      expect(screen.lines, contains('Not named'));
      final asked = screen.asked.lastWhere((one) => one.path.endsWith('/series'));
      expect(asked.query, containsPair('offers[0]', 'offer.shampoo'));
      expect(find.byType(TrendChart), findsWidgets);
    });

    testWidgets('with nobody to compare with leads to the directory', (tester) async {
      final answer = centerAnswer('rival-comparisons');
      (answer['data'] as Map)
        ..['rows'] = <dynamic>[]
        ..['rivals'] = <dynamic>[];
      (answer['meta'] as Map)['rivals_to_choose'] = <dynamic>[];
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        answers: {'$_at/rival-comparisons': answer},
      );
      expect(screen.lines, contains('Go to the competitors'));
    });

    testWidgets('what belongs to what is judged by name, and refused with a reason', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        at: const {'view': 'matches'},
        answers: {
          '$_at/rival-matches': _only('rival-matches', (row) => row['id'] == 5),
          'PUT $_at/rival-matches': {'data': <String, dynamic>{}},
        },
      );
      await tester.tap(find.widgetWithText(FilledButton, 'The same'));
      await screen.settle();
      expect(_sent(screen).single.body, {'offer': 'offer.shampoo', 'item': 6, 'verdict': 'exact'});
    });
  });

  group('what changed and what may follow', () {
    testWidgets('a list narrowed to days says which', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'from': '2027-06-01', 'weight': 'material'},
      );
      final asked = screen.asked.lastWhere((one) => one.path.endsWith('/rival-changes'));
      expect(asked.query, containsPair('from', '2027-06-01'));
      expect(asked.query, containsPair('weight', 'material'));
      expect(screen.says('1 Jun 2027'), isTrue);
    });

    testWidgets('what may follow says in which voice, and says what is listed apart', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.rivalsChanges', at: const {'view': 'ahead'});
      expect(screen.says('What has come or was replaced is listed apart'), isTrue);
      await _unfold(tester, screen);
      // The kind begins the line under its name, with the days it is expected on after it.
      for (final kind in const ['Forecast', 'Assumption', 'To watch']) {
        expect(
          screen.lines.where((line) => line == kind || line.startsWith('$kind, ')),
          isNotEmpty,
        );
      }
      // What is not known enough yet carries no confidence of its own.
      expect(screen.times('Confidence:'), 3);
    });

    testWidgets('a figure somebody may not read is not there, and says so once', (tester) async {
      final answer = _changed('rival-changes-one-effect', (data) {
        final account = (data['accounts'] as List).first as Map;
        for (final part in [account['now'] as Map, ...(account['cases'] as List)]) {
          (part as Map)
            ..remove('gross_profit')
            ..remove('margin_percent');
        }
      });
      (answer['meta'] as Map)['withheld'] = true;
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'change': '16'},
        answers: {'$_at/rival-changes/16/effect': answer},
      );
      expect(screen.lines, isNot(contains('Gross profit')));
      expect(screen.says('not open to you'), isTrue);
    });

    testWidgets('a case of one\'s own is worked out by the server', (tester) async {
      final screen = await _open(tester, 'strategy.rivalsChanges', at: const {'change': '16'});
      await screen.tap('Work out another case');
      await screen.enter('Our sales move by', '-300');
      await screen.tap('Work out this case');
      expect(screen.asked.last.query, isEmpty);
      await screen.enter('Our sales move by', '-٢٠');
      await screen.tap('Work out this case');
      expect(screen.asked.last.query, {
        'suppose[0][volume]': '0',
        'suppose[1][volume]': '-20',
        'suppose[1][price]': '0',
      });
    });

    testWidgets('an answer is chosen with a reason and the day it is looked at', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'change': '16'},
        answers: {
          '$_at/rival-changes/16/effect': _changed(
            'rival-changes-one-effect',
            (data) => data['responses'] = [(data['responses'] as List).first],
          ),
        },
      );
      await _unfold(tester, screen);
      await screen.tap('Choose this');
      await screen.tap('Choose this');
      // Without a reason and a day nothing is sent.
      expect(_sent(screen), isEmpty);
    });
  });

  group('an answer', () {
    testWidgets('that was chosen is carried out or dropped, and one looked at is over', (
      tester,
    ) async {
      final over = await _open(tester, 'strategy.rivalsChanges', at: const {'response': '1'});
      // The day it was to be looked at on stays beside the day it was.
      expect(over.says('Look at it again on'), isTrue);
      expect(over.lines, isNot(contains('It was carried out')));
      expect(over.lines, contains('+9.4%'));

      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'response': '1'},
        answers: {
          '$_at/rival-responses/1': _changed('rival-responses-one', (data) {
            (data['state'] as Map)['value'] = 'chosen';
            data['outcome'] = null;
          }),
          'PATCH $_at/rival-responses/1': {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, isNot(contains('+9.4%')));
      await screen.tap('It was carried out');
      await screen.tap('It was carried out');
      expect(_sent(screen).single.body, containsPair('state', 'carried_out'));
      expect(_sent(screen).single.body, containsPair('on', isNotEmpty));
    });

    testWidgets('whose figures are withheld says that they are', (tester) async {
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'response': '1'},
        answers: {
          '$_at/rival-responses/1': _changed('rival-responses-one', (data) {
            data['effect'] = null;
            data['effect_is_withheld'] = true;
          }),
        },
      );
      expect(screen.says('is not shown to you, so it is left out'), isTrue);
    });
  });

  group('one piece of a page alone', () {
    testWidgets('the changes at them stand where the list of them could not be read', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.rivals', answers: {'$_at/rivals': 500});

      expect(screen.lines, contains('What changed at them'));
      expect(screen.lines, contains('Try again'));
    });

    testWidgets(
      'whoever stands nearest stands where the changes could not be read, which is said',
      (tester) async {
        final screen = await _open(tester, 'strategy.rivals', answers: {'$_at/rival-changes': 500});

        expect(screen.lines, contains('Nearest to us'));
        expect(screen.times('Try again'), 1);
        expect(screen.says('Nothing that weighs much was seen at them.'), isFalse);
      },
    );

    testWidgets('of competitors without a closeness both are said, and of nobody neither', (
      tester,
    ) async {
      final answer = centerAnswer('rivals');
      final row = (answer['data'] as List).first as Map<String, dynamic>..['items'] = 3;
      (row['fit'] as Map<String, dynamic>)['value'] = null;
      answer['data'] = [row];
      final none = {...centerAnswer('rival-changes'), 'data': <dynamic>[]};
      var screen = await _open(
        tester,
        'strategy.rivals',
        answers: {'$_at/rivals': answer, '$_at/rival-changes': none},
      );
      expect(screen.says('Nothing that weighs much was seen at them.'), isTrue);
      expect(screen.says('How close: Not worked out'), isTrue);

      screen = await _open(
        tester,
        'strategy.rivals',
        answers: {
          '$_at/rivals': {...answer, 'data': <dynamic>[]},
          '$_at/rival-changes': none,
        },
      );
      expect(screen.says('Nothing that weighs much was seen at them.'), isFalse);
    });

    testWidgets('prices that could not be read leave the other price and every offer to ask for', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        at: const {'offer': 'offer.shampoo'},
        answers: {
          '$_at/rival-comparisons': (Asked asked) => asked.query['price'] == 'offer'
              ? (500, const <String, dynamic>{})
              : centerAnswer('rival-comparisons-one'),
        },
      );
      await screen.tap('List price', first: true);
      await screen.tap('Price of an offer');
      expect(screen.lines, contains('Try again'));
      expect(screen.says('All offers'), isTrue);
      await screen.tap('Price of an offer', first: true);
      await screen.tap('List price');
      expect(screen.lines, isNot(contains('Try again')));
    });

    testWidgets('the only one to watch says what that means, when, and that it is out of date', (
      tester,
    ) async {
      final answer = centerAnswer('rival-outlooks');
      final rows = [
        for (final row in (answer['data'] as List).cast<Map<String, dynamic>>())
          if (const [3, 4].contains(row['id'])) row,
      ];
      rows.last
        ..['expected_from'] = '2027-08-01'
        ..['expected_to'] = '2027-08-31'
        ..['instead'] = [
          {'text': 'The pack may have changed.', 'text_ar': 'ربما تغيّرت العبوة.'},
        ]
        ..['out_of_date'] = {'text': 'Something changed since.', 'text_ar': 'تغيّر شيء بعده.'};
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        at: const {'view': 'ahead'},
        answers: {
          '$_at/rival-outlooks': {...answer, 'data': rows},
        },
      );
      expect(screen.says('Too little is known'), isTrue);
      expect(screen.says('The pack may have changed.'), isTrue);
      expect(screen.says('Something changed since.'), isTrue);
      expect(screen.times('Expected'), greaterThan(1));
    });
  });
}
