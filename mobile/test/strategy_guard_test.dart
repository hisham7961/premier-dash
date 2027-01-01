import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart'
    show Columns, Course, EntryRow, FoldRow, Gripping;
import 'package:premier_dashboard/ui/screens/strategy/guard/forecasts_drawn.dart' show SaidMonths;
import 'package:premier_dashboard/ui/screens/strategy/guard/guardian_parts.dart'
    show GuardianQuestions;
import 'package:premier_dashboard/ui/screens/strategy/guard/guardians_screens.dart'
    show SeverityCount;
import 'package:premier_dashboard/ui/screens/strategy/guard/incident_screen.dart' show stepOf;
import 'package:premier_dashboard/ui/screens/strategy/guard/remedies_part.dart' show WaysCompared;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart' show MetricText;

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1/guard';
const _pages = {
  'strategy.guard': 'open',
  'strategy.guardian': 'open',
  'strategy.incidents': 'open',
  'strategy.incident': 'open',
  'strategy.remedies': 'open',
  'strategy.forecasts': 'open',
  'strategy.request': 'open',
  'legal.inbox': 'open',
};
const _all = ['strategy.view', 'strategy.prepare', 'strategy.administer'];

Map<String, dynamic> _of(Object? node) => (node! as Map).cast<String, dynamic>();

Map<String, dynamic> _data(String name, [Map<String, dynamic> over = const {}]) => {
  'data': {..._of(centerAnswer(name)['data']), ...over},
};

Map<String, dynamic> _incident([Map<String, dynamic> over = const {}]) =>
    _data('guard-incidents-one', over);

List<Map<String, dynamic>> _remedies() => [
  for (final one in _of(_incident()['data'])['remedies'] as List) _of(one),
];

Map<String, Object> _answers() => {
  _at: centerAnswer('guard'),
  '$_at/guardians/revenue': centerAnswer('guard-guardians-revenue'),
  '$_at/guardians/revenue/people': centerAnswer('guard-guardians-revenue-people'),
  '$_at/incidents': centerAnswer('guard-incidents'),
  '$_at/incidents/1': centerAnswer('guard-incidents-one'),
  '$_at/incidents/1/course': centerAnswer('guard-incidents-one-course'),
  '$_at/incidents/1/people': centerAnswer('guard-incidents-one-people'),
  '$_at/remedies': centerAnswer('guard-remedies'),
  '$_at/forecasts': centerAnswer('guard-forecasts'),
};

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
  permissions: permissions,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

Map<String, dynamic> _said(String en) => {'text': en, 'text_ar': 'جملة'};

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at) in const [
      ('strategy.guard', <String, String>{}),
      ('strategy.guardian', {'guardian': 'revenue'}),
      ('strategy.incidents', <String, String>{}),
      ('strategy.incident', {'incident': '1'}),
      ('strategy.remedies', <String, String>{}),
      ('strategy.forecasts', <String, String>{}),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        locale: 'ar',
        size: const Size(320, 30000),
        textScale: 1.6,
        brightness: Brightness.dark,
      );
      expect(tester.takeException(), isNull, reason: page);
      expect(screen.driftingFigures(), isEmpty, reason: page);
      for (final line in screen.lines) {
        expect(line, isNot(matches(RegExp(r'strategy\.\w+\.|\bnull\b|\{\w+\}'))), reason: page);
      }
    }
  });

  group('the guardians', () {
    testWidgets('say what is open, what is put off, what is withheld and when they look', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.guard');

      expect(screen.lines, contains('7'));
      expect(screen.lines, contains('Critical 1'));
      expect(screen.lines, contains('One is put off or muted. How grave: Medium.'));
      expect(screen.lines, contains('One open incident rests on figures you may not see.'));
      expect(screen.says('Next look: Something changed, and it will look again soon'), isTrue);
    });

    testWidgets('say once when most of them look again, and in a row only where it differs', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.guard');
      final said = screen.lines.expand((line) => line.split('\n')).toList();

      expect(said.where((line) => line.startsWith('Next look: 6 Jul 2026')).length, 1);
      expect(said.where((line) => line.startsWith('Next look: 12 Jul 2026')).length, 1);
    });

    testWidgets('say on the first day once that nobody looked', (tester) async {
      final guardians = _of(centerAnswer('guard')['data'])['guardians'] as List;
      final screen = await _open(
        tester,
        'strategy.guard',
        answers: {
          _at: _data('guard', {
            'open': <String, int>{},
            'put_off': <String, int>{},
            'withheld': 0,
            'last_look_at': null,
            'data_as_of': null,
            'begin_with': <Object>[],
            'guardians': [
              for (final one in guardians)
                {
                  ..._of(one),
                  'open': <String, int>{},
                  'put_off': <String, int>{},
                  'looked_at': null,
                  'last_run': null,
                },
            ],
          }),
        },
      );

      expect(screen.says('No guardian has looked yet'), isTrue);
      expect(screen.says('Last look: Not yet'), isFalse);
      expect(screen.says('Not known yet'), isFalse);
      expect(screen.lines.any((line) => line.contains('Sales do not fall')), isTrue);
    });

    testWidgets('lead from a count to the incidents of that weight', (tester) async {
      final screen = await _open(tester, 'strategy.guard');
      await tester.tap(find.byType(SeverityCount).first);
      await screen.settle();

      expect(screen.asked.last.path, '$_at/incidents');
      expect(screen.asked.last.query, containsPair('severity', 'critical'));
      expect(screen.asked.last.query, containsPair('state', 'live'));
    });

    testWidgets('do not say that nothing is open where some of it is withheld', (tester) async {
      final now = _of(centerAnswer('guard')['data']);
      for (final (withheld, looked, words) in [
        (0, now['last_look_at'], 'Nothing is open'),
        (2, now['last_look_at'], '2 open incidents rest on figures you may not see.'),
        (0, null, 'No guardian has looked yet, so it is not known whether anything is wrong.'),
      ]) {
        final screen = await _open(
          tester,
          'strategy.guard',
          answers: {
            _at: {
              'data': {
                ...now,
                'open': <String, dynamic>{},
                'put_off': <String, dynamic>{},
                'withheld': withheld,
                'last_look_at': looked,
              },
            },
          },
        );
        expect(screen.lines, contains(words));
        expect(screen.lines.contains('Nothing is open'), words == 'Nothing is open');
      }
    });

    testWidgets('say where to begin, what is seen in part, and which look at what is connected', (
      tester,
    ) async {
      final now = _of(centerAnswer('guard')['data']);
      Map<String, dynamic> part(String title) => {
        'id': 9,
        'title': _said(title),
        'said': _said('Money that was due did not come.'),
        'severity': 'high',
        'guardian': 'treasury',
        'guardian_name': _said('Treasury guardian'),
      };
      final screen = await _open(
        tester,
        'strategy.guard',
        answers: {
          _at: {
            'data': {
              ...now,
              'begin_with': [
                {
                  'id': 5,
                  'title': _said('A source stands still'),
                  'severity': 'high',
                  'because': 'others_may_follow',
                  'because_said': _said('The others may follow from it.'),
                  'guardians': 2,
                  'with': [part('Sales fell')],
                },
              ],
              'in_part': [part('A payout did not come')],
              'guardians': [
                for (final one in now['guardians'] as List<dynamic>) one,
                {
                  ..._of((now['guardians'] as List<dynamic>).first),
                  'key': 'treasury',
                  'name': _said('Treasury guardian'),
                  'is_connected': true,
                  'is_on': false,
                },
              ],
            },
          },
        },
      );

      expect(screen.lines, contains('Where to begin'));
      expect(screen.lines, contains('The others may follow from it.'));
      expect(screen.says('May belong to it: '), isTrue);
      expect(screen.lines, contains('Seen by you in part'));
      expect(screen.lines, contains('High. Treasury guardian\nMoney that was due did not come.'));
      expect(screen.lines, contains('Guardians of what is connected'));
    });

    testWidgets('say that the center does not work for the company now', (tester) async {
      final screen = await _open(
        tester,
        'strategy.guard',
        answers: {
          _at: _data('guard', {'is_working': false}),
        },
      );
      expect(screen.says('The center is not working for this company now.'), isTrue);
    });
  });

  group('one guardian', () {
    testWidgets('shows each question with what came of it, its reason and its limit', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.guardian', at: const {'guardian': 'revenue'});

      expect(screen.lines, contains('Sales against the days before'));
      expect(screen.lines, contains('Good news'));
      expect(screen.lines, contains('by percent: 15 (usual: 10)'));
      expect(screen.lines, contains('Not asked in this company'));
      expect(screen.lines, contains('55.5%'));
      expect(
        screen.lines,
        contains('On average 8.4% off, over 5 forecasts. 4 of them came in within their range.'),
      );
    });

    testWidgets('names the questions that share their limits together', (tester) async {
      final settings = _of(_of(centerAnswer('guard-guardians-revenue')['data'])['settings']);
      final questions = settings['questions'] as List;
      final asked = _of(questions.first);
      Map<String, dynamic> called(String key, String name) => {
        ...asked,
        'key': key,
        'name': {'key': key, 'text': name, 'text_ar': name},
      };
      final screen = await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        answers: {
          '$_at/guardians/revenue': _data('guard-guardians-revenue', {
            'latest': null,
            'runs': <Object>[],
            'settings': {
              ...settings,
              'questions': [called('one', 'Products'), called('two', 'Markets')],
            },
          }),
        },
      );
      await screen.tap('Not looked yet');

      expect(find.text('Products\nMarkets'), findsOneWidget);
      expect(screen.lines.where((line) => line.contains('by percent: 15')), hasLength(1));
      expect(screen.says('Days it looked at'), isFalse);
    });

    testWidgets('on a tablet has what it asks beside what its last look found', (tester) async {
      await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        size: const Size(1024, 3000),
      );
      final (lead, asks) = (
        tester.getRect(find.byType(Gripping).first),
        tester.getRect(find.byType(GuardianQuestions)),
      );

      expect(asks.top, lead.top);
      expect(asks.left, greaterThan(lead.right));
    });

    testWidgets('draws no course of looks whose finds are withheld', (tester) async {
      final runs = _of(centerAnswer('guard-guardians-revenue')['data'])['runs'] as List;
      Future<int> drawn(int withheld) async {
        await _open(
          tester,
          'strategy.guardian',
          at: const {'guardian': 'revenue'},
          answers: {
            '$_at/guardians/revenue': _data('guard-guardians-revenue', {
              'runs': [
                for (final run in runs)
                  {
                    ..._of(run),
                    'counts': {'found': 2, 'withheld': withheld},
                  },
              ],
            }),
          },
        );

        return find.byType(Course).evaluate().length;
      }

      expect(await drawn(0), 1);
      expect(await drawn(3), 0);
    });

    testWidgets('asks for the change the center suggests, with a reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        answers: {
          'POST $_at/guardians/revenue/proposals': (201, {'data': <String, dynamic>{}}),
        },
      );
      expect(
        screen.lines,
        contains(
          'Of 5 incidents that were judged, 4 were false alarms. Nothing changes until it is approved.',
        ),
      );

      await screen.tap('Ask for this change');
      await screen.enter('Why', 'Too many false alarms');
      await screen.tap('Ask for this change');
      expect(_sent(screen).single.body, {'suggestion_id': 9, 'because': 'Too many false alarms'});
      expect(screen.lines, contains('The change waits for approval'));
    });

    testWidgets('sends of how it watches only what was changed', (tester) async {
      final screen = await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        answers: {
          'PUT $_at/guardians/revenue': {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Change how it watches');
      await screen.enter('Days it stays quiet after an incident was closed', '14');
      await screen.enter('Why', 'Quieter');
      await screen.tap('Change how it watches');

      expect(_sent(screen).single.body, {'quiet_days': 14, 'because': 'Quieter'});
    });

    testWidgets('sends its numbers as the server reads them, and only those that are asked for', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        answers: {
          'PUT $_at/guardians/revenue': {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Change how it watches');
      await screen.enter('Days it stays quiet after an incident was closed', '١٤');
      await screen.enter('Hours between two looks at least', '99');
      await screen.tap('Look again after a change');
      await screen.enter('Why', 'Quieter');
      await screen.tap('Change how it watches');

      expect(_sent(screen).single.body, {
        'hears_changes': false,
        'quiet_days': 14,
        'because': 'Quieter',
      });
    });

    testWidgets('offers nothing to a reader who may only read', (tester) async {
      final screen = await _open(
        tester,
        'strategy.guardian',
        at: const {'guardian': 'revenue'},
        permissions: const ['strategy.view'],
      );
      for (final words in const ['Look now', 'Ask for this change', 'Change how it watches']) {
        expect(screen.lines, isNot(contains(words)));
      }
    });

    testWidgets('does not say of a look that was held back that it found nothing', (tester) async {
      final one = _of(centerAnswer('guard-guardians-revenue')['data']);
      final run = _of((one['runs'] as List).first);
      Map<String, dynamic> look(Map<String, dynamic> over) => {
        'data': {
          ...one,
          'latest': {..._of(one['latest']), ...over},
          'runs': [
            {...run, ...over},
          ],
        },
      };
      for (final (over, words) in [
        (<String, dynamic>{}, '0 findings'),
        (
          {
            'counts': {'withheld': 2},
          },
          'Not open to you',
        ),
        (
          {
            'state': 'held',
            'state_said': _said('Held back'),
            'counts': {'held': 1},
          },
          'Held back',
        ),
      ]) {
        final screen = await _open(
          tester,
          'strategy.guardian',
          at: const {'guardian': 'revenue'},
          answers: {'$_at/guardians/revenue': look(over)},
        );
        expect(screen.lines, contains(words));
        expect(screen.lines.contains('0 findings'), words == '0 findings');
        // How it ended leads, and is not said again beside the next look.
        if (words == 'Held back') expect(screen.times(words), 1);
      }
    });
  });

  group('the incidents', () {
    testWidgets('open on what is open, say so, and are all there without it', (tester) async {
      final screen = await _open(tester, 'strategy.incidents');
      expect(screen.asked.last.query['state'], 'live');
      expect(screen.narrowedTo('State'), 'Open');
      expect(screen.lines, contains('100.0% of revenue comes from one customer'));
      expect(screen.lines, contains('One open incident rests on figures you may not see.'));

      await screen.widen('State');
      expect(screen.asked.last.query['state'], 'all');
    });

    testWidgets('lead with the gravest nobody has, which is taken after one question', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.incidents',
        answers: {
          'POST $_at/incidents/1/take': _incident({'state': 'taken'}),
        },
      );
      // The critical one has somebody: the next grave one leads, and is not said again among the rows.
      expect(screen.lines.where((one) => one == 'Revenue is down 12.5%'), hasLength(1));
      expect(screen.lines, contains('Revenue guardian'));
      expect(screen.says('When to act: Now'), isTrue);
      await screen.tap('I take it');
      expect(_sent(screen), isEmpty);
      expect(screen.says('It stands under your name from then on.'), isTrue);

      await tester.tap(find.text('I take it').last);
      await screen.settle();
      expect(_sent(screen).single.path, '$_at/incidents/1/take');
      expect(_sent(screen).single.body ?? const {}, isEmpty);
      expect(screen.lines, contains('It is yours'));
    });

    testWidgets('are not offered to be taken where the reader may not', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incidents',
        permissions: const ['strategy.view'],
      );
      expect(screen.lines, isNot(contains('I take it')));
      expect(screen.lines, contains('Read it in full'));
    });

    testWidgets('are narrowed to one guardian by its lane', (tester) async {
      final screen = await _open(tester, 'strategy.incidents');
      await tester.tap(find.bySemanticsLabel(RegExp('^Revenue guardian: One incident')));
      await screen.settle();
      expect(screen.asked.last.query['guardian'], 'revenue');
    });

    testWidgets('say what none means', (tester) async {
      final none = {
        'data': <dynamic>[],
        'meta': {'total': 0, 'current_page': 1, 'last_page': 1, 'withheld': 0},
      };
      final screen = await _open(tester, 'strategy.incidents', answers: {'$_at/incidents': none});
      expect(
        screen.lines,
        contains('Nothing is open. That holds for what the guardians could look at.'),
      );
    });
  });

  group('an incident', () {
    testWidgets('tells how grave, how urgent and how sure as three things, and its days', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.incident', at: const {'incident': '1'});

      expect(screen.lines, contains('Revenue is down 12.5%'));
      expect(screen.lines, contains('High'));
      expect(screen.lines, contains('Found: 3 times, last on 5 Jul 2026'));
      expect(screen.says('It was raised on 5 Aug 2026 because nobody took it'), isTrue);
      expect(screen.lines, contains('Approval, step 3 of 6'));
      expect(screen.lines, contains('One more figure is not shown, because you may not see it.'));
      expect(screen.lines, contains('+3.3 points'));
      expect(screen.times('Not known'), greaterThanOrEqualTo(2));
    });

    testWidgets('draws its figure with a month that is not over, and says what is not known', (
      tester,
    ) async {
      final course = _of(centerAnswer('guard-incidents-one-course')['data']);
      final points = [for (final point in course['points'] as List) _of(point)];
      points[3] = {
        ...points[3],
        'metric': unavailable('before_coverage', 'It was not read then.', 'لم يُقرأ حينها.'),
      };
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1/course': {
            'data': {...course, 'points': points},
          },
        },
      );
      final chart = tester.widget<Columns>(find.byType(Columns));
      expect(chart.plots[3].value, isNull);
      expect(
        [
          for (final (index, plot) in chart.plots.indexed)
            if (plot.isPartial) index,
        ],
        [12],
      );
      expect(chart.measure.currency, 'KWD');
      expect(screen.lines, contains('October 2025: It was not read then.'));
      await tester.tap(find.byTooltip('As a table'));
      await screen.settle();
      expect(screen.says('48,200.000'), isTrue);
      expect(screen.says('The last month is not over'), isTrue);
    });

    testWidgets('where a figure is followed for none says that, and the rest stands', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1/course': {'data': null},
        },
      );
      expect(screen.lines, contains('No figure is followed for this kind of incident.'));
      expect(screen.lines, contains('What can be done'));
    });

    testWidgets('is given to somebody who may see it, once', (tester) async {
      final gate = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {'POST $_at/incidents/1/take': (Asked _) => gate.future},
      );
      await screen.tap('Give it to somebody');
      await screen.tap('To whom');
      await screen.tap('سعد العتيبي');
      await screen.tap('Give it to somebody');
      await tester.tap(find.text('Give it to somebody').last, warnIfMissed: false);
      gate.complete(_incident());
      await screen.settle();

      expect(_sent(screen).single.body, {'holder_id': 3});
      expect(screen.lines, contains('It was given'));
    });

    testWidgets('that is not found any more is judged or opened, and not closed again', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({'state': 'settled'}),
        },
      );
      expect(screen.lines, contains('Open it again'));
      expect(screen.lines, contains('Say whether it was right'));
      expect(screen.lines, isNot(contains('Close it')));
      expect(screen.lines, isNot(contains('Put it off')));
    });

    testWidgets('says why it cannot be closed, and reads again what stands', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          'POST $_at/incidents/1/wake': (
            422,
            {
              'message': 'Refused',
              'problems': ['not_in_this_state'],
              'details': [
                {'en': 'It is open already.', 'ar': 'هي مفتوحة.'},
              ],
            },
          ),
          '$_at/incidents/1': _incident({'state': 'muted'}),
        },
      );
      final before = screen.asked.where((one) => one.path == '$_at/incidents/1').length;
      await screen.tap('Open it again');
      expect(screen.lines, contains('It is open already.'));
      expect(screen.asked.where((one) => one.path == '$_at/incidents/1').length, before + 1);
    });

    testWidgets('tells what other guardians see, a clue that is a sentence, and what closes it', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({
            'closes': _said('It is over by itself.'),
            'parts_withheld': 1,
            'also_seen_by': [
              {
                'guardian': 'treasury',
                'guardian_name': _said('Treasury guardian'),
                'title': _said('What fees take rose'),
                'said': _said('A part of it lies here.'),
                'severity': 'medium',
              },
            ],
            'diagnosis': {
              'note': _said('Together is not because.'),
              'withheld': 0,
              'clues': [
                {
                  'key': 'season',
                  'is_sentence': true,
                  'name': _said('A season'),
                  'role': 'alternative',
                  'role_said': _said('Could explain it'),
                  'said': _said('These days lie in a feast.'),
                },
                {
                  'key': 'fees',
                  'is_sentence': false,
                  'name': _said('The fees'),
                  'role': 'supports',
                  'role_said': _said('Speaks for it'),
                  'kind': 'percent',
                  'before': {'value': '2', 'state': 'ok'},
                  'now': {'value': '3', 'state': 'ok'},
                },
              ],
            },
          }),
        },
      );

      // How it is watched and who sees it as well lie behind a line each.
      await screen.tap('How it is watched');
      await screen.tap('Also seen by');
      expect(screen.lines, contains('It is over by itself.'));
      expect(screen.lines, contains('What fees take rose'));
      expect(screen.lines, contains('One more guardian sees it on figures you may not see.'));
      expect(screen.lines, contains('Could explain it\nThese days lie in a feast.'));
      Finder figuresOf(String clue) => find.descendant(
        of: find.ancestor(of: find.text(clue), matching: find.byType(EntryRow)),
        matching: find.byType(MetricText),
      );
      expect(figuresOf('The fees'), findsNWidgets(2), reason: 'from what to what');
      expect(figuresOf('A season'), findsNothing);
    });

    testWidgets('is only read by whoever may not take part', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        permissions: const ['strategy.view'],
      );
      expect(screen.says('Taking part in the work needs the permission'), isTrue);
      for (final words in const ['Choose this way', 'Drop it', 'Mute it', 'Leave it as it is']) {
        expect(find.widgetWithText(OutlinedButton, words), findsNothing);
      }
    });

    testWidgets('that is not there says so', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {'$_at/incidents/1': 404},
      );
      expect(screen.lines, contains('This is not here'));
    });
  });

  group('the ways of an incident', () {
    testWidgets('stand beside one another, and one is chosen with its reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          'POST $_at/remedies/3/choose': {'data': <String, dynamic>{}},
        },
      );
      final ways = find.descendant(of: find.byType(WaysCompared), matching: find.byType(FoldRow));
      expect(ways, findsNWidgets(4));
      for (final way in tester.widgetList<FoldRow>(ways).toList()) {
        await screen.tap(way.name);
      }
      expect(screen.says('50,610.000'), isTrue);
      expect(screen.lines, contains('Quantity sold +5%'));
      // A cost is the word of whoever wrote it down, an old one is told as old, and the others are not known.
      expect(screen.says('Written down by Invented Person'), isTrue);
      expect(screen.says('is an old one now'), isTrue);
      expect(screen.says('do not change the order'), isTrue);
      expect(screen.says('Nobody here knows what a way costs.'), isTrue);

      await screen.tap('Choose this way');
      expect(screen.says('It is sent for approval. Nothing begins before the yes.'), isTrue);
      await screen.enter('Why this way', 'Prices are low');
      await screen.tap('Choose this way');
      expect(_sent(screen).single.body, {'because': 'Prices are low'});
      expect(screen.lines, contains('It was sent for approval'));
    });

    testWidgets('are given a cost as the word of whoever writes it down, on its own day', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          'PUT $_at/remedies/3/cost': {'data': <String, dynamic>{}},
        },
      );
      for (final way
          in tester
              .widgetList<FoldRow>(
                find.descendant(of: find.byType(WaysCompared), matching: find.byType(FoldRow)),
              )
              .toList()) {
        await screen.tap(way.name);
      }
      // Only where the server lets it be said: a way that went for its yes keeps the cost it was asked with.
      expect(screen.lines.where((line) => line == 'Write down the cost'), hasLength(1));
      expect(screen.lines, isNot(contains('Take the cost back')));

      await screen.tap('Write down the cost');
      expect(screen.lines, contains('What it costs: Raise selling prices'));
      // A currency said before its amount stays said, and alone it is no answer.
      await screen.enter('Currency', 'omr');
      await screen.tap('Save the cost');
      expect(_sent(screen), isEmpty);
      await screen.enter('Amount', '300');
      await screen.enter('Amount', '');
      await screen.enter('Amount', '٤٥٠٫٥');
      await screen.tap('How often');
      await screen.tap('Every month');
      await screen.tap('What it rests on');
      await screen.tap('An offer somebody made');
      await screen.enter('Where it comes from', 'A print shop');
      await screen.tap('Day of the offer or the assumption');
      await screen.tap('Take this day');
      await screen.tap('Save the cost');

      final body = _of(_sent(screen).single.body);
      expect(DateTime.tryParse('${body.remove('on')}'), isNotNull);
      expect(body, {
        'amount': '450.5',
        'currency': 'OMR',
        'every': 'month',
        'basis': 'quoted',
        'from': 'A print shop',
        'holds_until': null,
      });
      expect(screen.lines, contains('The cost is written down.'));
    });

    testWidgets('have a cost that can be changed or taken back while it is open', (tester) async {
      final cost = {
        ..._of(_remedies()[1]['cost']),
        'is_old': false,
        'left': {'state': 'ok', 'value': '120.000', 'currency': 'KWD', 'decimals': 3},
      };
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({
            'remedies': [
              {..._remedies()[2], 'cost': cost, 'may_say_cost': true},
            ],
          }),
          'PUT $_at/remedies/3/cost': {'data': <String, dynamic>{}},
          'DELETE $_at/remedies/3/cost': {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Raise selling prices');
      expect(screen.says('450.000'), isTrue);
      expect(screen.lines, contains('Would be left of the gain:'));
      expect(screen.says('+120.000'), isTrue);
      expect(screen.lines, isNot(contains('Old price')));

      await screen.tap('Actions');
      await screen.tap('Change the cost');
      await screen.enter('Where it comes from', 'A second offer');
      await screen.tap('Save the cost');
      expect(_sent(screen).single.body, {
        'amount': '450',
        'currency': 'KWD',
        'every': 'month',
        'basis': 'quoted',
        'from': 'A second offer',
        'on': '2027-03-02',
        'holds_until': '2027-04-01',
      });

      await screen.tap('Actions');
      await screen.tap('Take the cost back');
      await screen.tap('Take the cost back');
      expect(_sent(screen).last.method, 'DELETE');
      expect(screen.lines, contains('The cost was taken back.'));
    });

    testWidgets('say that a figure is withheld, and never that there is none', (tester) async {
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({
            'remedies': [
              {..._remedies()[2], 'simulated': null, 'simulated_withheld': true},
              {..._remedies()[3], 'simulated': null, 'simulated_withheld': false},
            ],
          }),
        },
      );
      expect(screen.lines, contains('Raise selling prices: You may not see this figure'));
    });

    testWidgets('that were chosen show their step, their result and what else happened', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.incident', at: const {'incident': '1'});

      expect(screen.lines, contains('Measured, step 3 of 3'));
      expect(screen.lines, contains('It worked'));
      expect(screen.lines, contains('+114.3%'));
      expect(screen.lines, contains('So the result need not come from this work alone.'));
      expect(screen.lines, contains('Waits for approval, step 1 of 5'));
      expect(screen.lines, contains('Open the decision center'));
    });

    testWidgets('whose result is known lead with it once nothing else waits', (tester) async {
      final measured = [
        for (final one in _remedies())
          if (one['state'] == 'measured') one,
      ];
      expect(measured, isNotEmpty);
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({'state': 'taken', 'remedies': measured}),
        },
      );

      expect(screen.lines, isNot(contains('Nothing waits for you now')));
      // Once where it leads and once with the work, whose heading it shares.
      expect(find.text('What came of it'), findsNWidgets(2));
      expect(find.text('It worked'), findsNWidgets(2));
      expect(screen.lines.where((line) => line.endsWith('+114.3%')), hasLength(2));
    });

    testWidgets('under way can be told as done while nobody has taken the incident', (
      tester,
    ) async {
      final way = {
        for (final one in _remedies())
          if (one['state'] == 'measured') ...one,
        'state': 'underway',
        'state_said': _said('Under way'),
        'started_on': '2026-12-01',
        'done_on': null,
        'result': null,
      };
      final screen = await _open(
        tester,
        'strategy.incident',
        at: const {'incident': '1'},
        answers: {
          '$_at/incidents/1': _incident({
            'state': 'open',
            'holder': null,
            'remedies': [way],
          }),
        },
      );

      expect(screen.lines, contains('I take it'));
      expect(find.text('It is done'), findsOneWidget);
    });

    test('tell how far the incident came by the work that goes on', () {
      Map<String, dynamic> with_(List<String> states) => {
        'remedies': [
          for (final state in states) {'state': state},
        ],
      };
      expect(stepOf(with_(['offered'])), 'diagnose');
      expect(stepOf(with_(['measured', 'waiting'])), 'approve');
      expect(stepOf(with_(['done', 'underway'])), 'measure');
      expect(stepOf(with_(['measured', 'dropped'])), 'learn');
    });
  });

  group('the remedies', () {
    testWidgets('say what is late, what is measured when, and which are left out', (tester) async {
      final screen = await _open(tester, 'strategy.remedies');

      expect(screen.lines, contains('Late since 1 Jul 2026'));
      expect(screen.lines, contains('Is measured on 5 Aug 2026'));
      expect(screen.says('These are the ones that go on.'), isTrue);
    });

    testWidgets('lead with what waits for a yes, answered by whoever may approve it', (
      tester,
    ) async {
      final reading = await _open(tester, 'strategy.remedies');
      expect(reading.lines, contains('Its day, 19 Jul 2026, has gone by'));
      expect(reading.lines, isNot(contains('Read and answer')));

      final approving = await _open(
        tester,
        'strategy.remedies',
        permissions: const [..._all, 'strategy.approve'],
      );
      expect(approving.lines, contains('Read and answer'));
      expect(approving.lines, contains('Open the incident'));
      expect(approving.lines, contains('2 more remedies'), reason: 'the first stands over them');
    });

    testWidgets('say of the state nobody chose which ones it shows, and not that it is all', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.remedies');
      await screen.tap('State');

      expect(screen.lines, contains('Going on'));
      expect(screen.lines, contains('All'));
      expect(screen.lines, isNot(contains('Show all')));
    });

    testWidgets('of every state are counted once, for those not read yet are not known apart', (
      tester,
    ) async {
      final some = [
        for (final one in centerAnswer('guard-remedies')['data'] as List)
          _of(one)['state'] == 'done' ? {..._of(one), 'state': 'dropped', 'done_on': null} : one,
      ];
      final screen = await _open(
        tester,
        'strategy.remedies',
        at: const {'state': 'all'},
        answers: {
          '$_at/remedies': {
            'data': some,
            'meta': {'total': 40, 'current_page': 1, 'last_page': 2, 'per_page': 25},
          },
        },
      );
      expect(screen.lines, contains('The others'));
      expect(screen.says('40 '), isTrue);
      expect(screen.says('38 remedies'), isFalse);
    });

    testWidgets('read from the side of their language where a name of the other one begins them', (
      tester,
    ) async {
      await _open(
        tester,
        'strategy.remedies',
        answers: {
          '$_at/remedies': {
            'data': [
              for (final one in centerAnswer('guard-remedies')['data'] as List)
                {
                  ..._of(one),
                  'incident': {
                    'title': {
                      'text': 'قنديلة has a new channel',
                      'text_ar': 'قنديلة لديها قناة جديدة',
                    },
                  },
                },
            ],
            'meta': {'total': 3, 'current_page': 1, 'last_page': 1, 'per_page': 25},
          },
        },
      );
      expect(find.textContaining('\u2066قنديلة has a new channel\u2069'), findsWidgets);
    });

    testWidgets(
      'that were measured say what came of them, and where none waits what is late leads',
      (tester) async {
        final rows = [
          for (final one in centerAnswer('guard-remedies')['data'] as List)
            if (_of(one)['state'] != 'waiting')
              _of(one)['state'] == 'done'
                  ? {
                      ..._of(one),
                      'state': 'measured',
                      'result': {
                        'outcome': 'missed',
                        'outcome_said': _said('It missed its aim'),
                        'measured_at': '2026-08-05T09:00:00+00:00',
                      },
                    }
                  : one,
        ];
        final screen = await _open(
          tester,
          'strategy.remedies',
          at: const {'state': 'all'},
          answers: {
            '$_at/remedies': {
              'data': rows,
              'meta': {'total': 2, 'current_page': 1, 'last_page': 1, 'per_page': 25},
            },
          },
        );
        expect(screen.lines, contains('Late since 1 Jul 2026'));
        expect(screen.lines, contains('It missed its aim'));
        expect(screen.lines, contains('Measured on 5 Aug 2026'));
      },
    );
  });

  group('the forecasts', () {
    testWidgets('say what is expected, what came in and how far off', (tester) async {
      final screen = await _open(tester, 'strategy.forecasts');

      // The one in the lead: the month that is next, and why no bounds are drawn.
      expect(screen.lines, contains('No range: too few months to tell one'));
      expect(screen.says('Moving average, version 1'), isTrue);
      expect(screen.says('No forecast of it is over yet'), isTrue);
      expect(screen.says('4 of 5 within the range'), isTrue);
      expect(screen.says('Off on average: 8.4%'), isTrue);

      // Another is chosen where it says how well it was foretold, and takes the lead with its months.
      await screen.tap('Revenue (orders)');
      expect(screen.says('45,200.000 to 54,100.000 KWD'), isTrue);
      expect(screen.says('Expected 51,600.000 KWD, off by −1.9%'), isTrue);
      expect(screen.lines, isNot(contains('No range: too few months to tell one')));
    });

    testWidgets('read under the finger how a month that is over came in', (tester) async {
      final screen = await _open(tester, 'strategy.forecasts');
      await screen.tap('Revenue (orders)');
      final drawn = find.byType(SaidMonths);
      await tester.tapAt(tester.getTopLeft(drawn) + const Offset(20, 60));
      await tester.pumpAndSettle();

      expect(screen.says('Within the range, off by −1.9%'), isTrue);
    });

    testWidgets('say that there is none yet', (tester) async {
      final screen = await _open(
        tester,
        'strategy.forecasts',
        answers: {
          '$_at/forecasts': {
            'data': {'figures': <dynamic>[], 'forecasts': <dynamic>[]},
          },
        },
      );
      expect(screen.says('No forecast has been made yet.'), isTrue);
    });
  });
}
