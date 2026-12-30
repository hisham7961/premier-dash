import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/7/officer';
const _pages = {
  'strategy.officer': 'open',
  'strategy.workspace': 'open',
  'strategy.tower': 'open',
  'strategy.briefings': 'open',
  'strategy.plans': 'open',
  'strategy.decisions': 'open',
  'strategy.decision': 'open',
};

/// An answer of the server with something about it put in another state. The fixture stays as it is.
Json _answer(String name, [void Function(Json data)? change]) {
  final answer = jsonDecode(jsonEncode(centerAnswer(name))) as Json;
  change?.call(answer['data'] as Json);

  return answer;
}

Map<String, Object> _answers() => {
  _at: _answer('officer'),
  '$_at/runs': _answer2('officer-runs'),
  '$_at/runs/30': _answer('officer-runs-one'),
  '$_at/mandates': _answer2('officer-mandates'),
  '$_at/mandates/5': _oneMandate(5),
  '$_at/mandates/3': _oneMandate(3),
  '$_at/workspace': _answer('officer-workspace'),
  '/ai/conversations': _answer2('conversations'),
  '/ai/conversations/7001': _answer('conversation'),
  '/ai/capabilities': {
    'data': {
      'ask_about': {'kinds': <String>[], 'intents': <String, dynamic>{}},
    },
  },
};

/// One whose `data` is a list.
Json _answer2(String name) => jsonDecode(jsonEncode(centerAnswer(name))) as Json;

Json _oneMandate(int id) => {
  'data': rowsOf(centerAnswer('officer-mandates')['data']).firstWhere((one) => one['id'] == id),
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  Map<String, String> pages = _pages,
  String locale = 'en',
  Size size = const Size(390, 12000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) {
    filters.strategy
      ..remember(mapOf(centerAnswer('center-companies')['data']))
      ..chooseCompany(7);

    return strategyModule(page)!.opens(auth, filters, at);
  },
  companies: centerAnswer('center-companies'),
  pages: pages,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

Json _spoken(int conversation) => {
  'data': {
    'conversation': {'id': conversation, 'title': 'Standing', 'message_count': 2},
    'question': {'id': 1, 'role': 'user', 'state': 'answered', 'content': 'How?'},
    'message': {
      'id': 2,
      'role': 'assistant',
      'state': 'answered',
      'blocks': [
        {'type': 'paragraph', 'text': 'It stands well.'},
      ],
    },
  },
};

const _moved = (
  409,
  {
    'message': 'Refused',
    'problems': ['state_moved'],
    'details': [
      {'code': 'state_moved', 'en': 'It moved meanwhile.', 'ar': 'تغيّر في الأثناء.'},
    ],
  },
);

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at) in const [
      ('strategy.officer', <String, String>{}),
      ('strategy.officer', {'run': '30'}),
      ('strategy.officer', {'mandate': '5'}),
      ('strategy.officer', {'mandate': '3'}),
      ('strategy.workspace', <String, String>{}),
      ('strategy.workspace', {'conversation': '7001'}),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        locale: 'ar',
        // A page that opens another is drawn as a picture on the way, which has an end at 16,384.
        size: Size(320, page == 'strategy.officer' ? 30000 : 12000),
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

  // ─── The adviser ───

  testWidgets('the day says first what asks for a yes, then what did not succeed and why', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.officer');
    final lines = screen.lines;

    expect(lines, contains('It is working'));
    expect(screen.says('Pieces of work begun: 7. Minutes of work: 34.'), isTrue);
    final order = [
      'Asks before it goes on',
      'Not done, or only in part',
      'Being done',
      'Done',
    ].map(lines.indexOf).toList();
    expect(order, everyElement(isNonNegative));
    expect(order, [...order]..sort());
    expect(screen.says('It is tried again, three times at most.'), isTrue);
    expect(screen.says('Tried 3 times'), isTrue);
    // Each way to end opens under its name; the first of them, and what did not succeed, stand open.
    await screen.tap('Done');
    expect(screen.says('What came of it rests on records that are not open to you.'), isTrue);

    // The rest is opened by whoever looks for it.
    expect(lines, isNot(contains('Going on with research runs')));
    await screen.tap('Left out');
    expect(screen.says('Somebody was asked and said no.'), isTrue);
    expect(screen.says('Answered by Khaled Al Mutairi'), isTrue);
  });

  testWidgets('a piece of work goes ahead or is left out by whoever may answer it', (tester) async {
    for (final (label, yes) in const [('Go ahead', true), ('Leave it out', false)]) {
      final screen = await _open(
        tester,
        'strategy.officer',
        answers: {
          'POST $_at/steps/18/answer': {'data': <String, dynamic>{}},
        },
      );
      await screen.tap(label);
      expect(_sent(screen).single.body, {'yes': yes});
      expect(screen.asked.where((one) => one.path == _at), hasLength(2));
    }

    final reader = await _open(
      tester,
      'strategy.officer',
      answers: {
        _at: _answer('officer', (officer) => mapOf(officer['may'])['answer_steps'] = false),
      },
    );
    expect(reader.lines, contains('Asks before it goes on'));
    expect(reader.lines, isNot(contains('Go ahead')));
  });

  testWidgets('it is paused until a day, and what does not go stands where it was asked', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.officer', answers: {'POST $_at/pause': _moved});
    await screen.tap('Pause');
    expect(_sent(screen), isEmpty);
    await screen.enter('Reason', 'Stocktaking');
    await screen.tap('Pause');
    expect(_sent(screen).single.body, {'because': 'Stocktaking'});
    expect(screen.says('It moved meanwhile.'), isTrue);
  });

  testWidgets('paused, it says since when, by whom and why, and can go on', (tester) async {
    final screen = await _open(
      tester,
      'strategy.officer',
      answers: {
        _at: _answer('officer', (officer) {
          officer['state'] = 'paused';
          officer['pause'] = {
            'since': '2026-12-20T09:00:00+03:00',
            'until': null,
            'by': 'Noura Al Sabah',
            'because': 'We count the stock.',
          };
          mapOf(officer['may']).addAll({'pause': false, 'resume': true});
        }),
        'POST $_at/resume': {'data': <String, dynamic>{}},
      },
    );
    expect(screen.lines, containsAll(['Paused', 'Until somebody lets it go on']));
    expect(screen.lines, containsAll(['Noura Al Sabah', 'We count the stock.']));
    expect(screen.lines, isNot(contains('Pause')));
    await screen.tap('Let it go on');
    await screen.tap('Let it go on');
    expect(_sent(screen).single.path, '$_at/resume');
  });

  testWidgets('stopped, it has no mandate, and the usual one is not said to hold', (tester) async {
    final screen = await _open(
      tester,
      'strategy.officer',
      answers: {
        _at: _answer('officer', (officer) {
          officer.addAll({
            'state': 'stopped',
            'is_usual': true,
            'mandate': null,
            'proposed': null,
            'today': null,
            'pause': {
              'since': '2026-12-20T09:00:00+03:00',
              'until': null,
              'by': null,
              'because': null,
            },
          });
          mapOf(officer['lists'])['alone'] = <dynamic>[];
          officer['may'] = {'administer': false, 'propose': false, 'answer_steps': false};
        }),
        '$_at/mandates': {'data': <dynamic>[]},
      },
    );
    expect(screen.lines, contains('Stopped'));
    expect(screen.says('It has no mandate since it was stopped.'), isTrue);
    expect(screen.says('the usual one holds'), isFalse);
    expect(screen.lines, contains('Nothing. It does no work by itself now.'));
    expect(screen.says('Nothing yet. Each piece of work is listed here'), isTrue);
    expect(screen.lines, isNot(contains('Until somebody lets it go on')));
    expect(screen.lines, isNot(contains('Earlier mandates')));
    expect(find.byType(FilledButton), findsNothing);
  });

  testWidgets('a mandate stands word for word and is approved by the fingerprint of it', (
    tester,
  ) async {
    final proposed = mapOf(mapOf(centerAnswer('officer')['data'])['proposed']);
    for (final (page, at) in const [
      ('strategy.officer', <String, String>{}),
      ('strategy.officer', {'mandate': '5'}),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        answers: {
          'POST $_at/mandates/5/approve': {'data': <String, dynamic>{}},
        },
      );
      // What would change against the mandate in force stands open, and all of it is one press away.
      expect(screen.says('It may open tasks when somebody says yes'), isTrue);
      if (screen.lines.contains('What would change')) await screen.tap('What it says');
      for (final line in listOf(mapOf(proposed['in_words'])['text'])) {
        expect(screen.lines, contains('$line'));
      }
      expect(screen.says('It may open tasks when somebody says yes'), isTrue);
      await screen.tap('Approve');
      expect(_sent(screen), isEmpty);
      await screen.tap('Approve');
      expect(_sent(screen).single.body, {'digest': mapOf(proposed['approval'])['digest']});
    }
  });

  testWidgets('refusing a mandate says why, and one’s own is only taken back', (tester) async {
    final screen = await _open(
      tester,
      'strategy.officer',
      answers: {'POST $_at/mandates/5/refuse': _moved},
    );
    await screen.tap('Refuse');
    await screen.tap('Refuse');
    expect(_sent(screen), isEmpty);
    await screen.enter('Reason', 'Too much at once');
    await screen.tap('Refuse');
    expect(mapOf(_sent(screen).single.body)['note'], 'Too much at once');
    expect(screen.says('It moved meanwhile.'), isTrue);

    final own = await _open(
      tester,
      'strategy.officer',
      answers: {
        _at: _answer(
          'officer',
          (officer) =>
              mapOf(mapOf(officer['proposed'])['approval'])
                  .addAll({'may_answer': false, 'may_take_back': true}),
        ),
        'POST $_at/mandates/5/withdraw': {'data': <String, dynamic>{}},
      },
    );
    expect(own.lines, isNot(contains('Approve')));
    expect(own.lines, contains('Somebody else who administers the center decides about it.'));
    await own.tap('Take back');
    await own.tap('Take back');
    expect(_sent(own).single.path, '$_at/mandates/5/withdraw');
  });

  testWidgets('a mandate that was refused says by whom and why, and is not told as approved', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.officer',
      at: {'mandate': '4'},
      answers: {
        '$_at/mandates/4': {
          'data': {
            ...mapOf(_oneMandate(4)['data']),
            'state': {'key': 'refused', 'en': 'Refused', 'ar': 'مرفوض'},
            'decided_by': 'Noura Invented',
            'refused_because': 'Too much at once',
          },
        },
      },
    );

    expect(screen.says('Refused by'), isTrue);
    expect(screen.says('Noura Invented'), isTrue);
    expect(screen.says('Why it was refused'), isTrue);
    expect(screen.says('Too much at once'), isTrue);
    expect(screen.says('Approved by'), isFalse);
  });

  testWidgets(
    'a mandate in force says at its own address that its day has passed, or that the adviser rests',
    (tester) async {
      const over = 'The day of its mandate has passed';
      const rests = 'Paused';
      Json its({bool? passed}) => {
        ...mapOf(_oneMandate(4)['data']),
        'until': '2026-11-30',
        'day_passed': ?passed,
      };
      Future<LegalScreen> at(String state, Json one, Map<String, String> at) => _open(
        tester,
        'strategy.officer',
        at: at,
        answers: {
          _at: _answer('officer', (officer) => officer.addAll({'state': state, 'mandate': one})),
          '$_at/mandates/4': {'data': one},
        },
      );

      for (final passed in [null, true]) {
        final ended = await at('mandate_ended', its(passed: passed), const {'mandate': '4'});
        expect(ended.lines, contains(over));
        expect(ended.lines, contains('It does nothing by itself until a new mandate is approved.'));
        expect(ended.lines, isNot(contains('In force')));
      }

      // Paused as well: both are said, on its own page and on the adviser's.
      for (final where in const [
        {'mandate': '4'},
        <String, String>{},
      ]) {
        final paused = await at('paused', its(passed: true), where);
        expect(paused.lines, containsAll([over, rests]));
        expect(paused.lines, isNot(contains('In force')));
      }

      final works = await at('at_work', its(passed: false), const {'mandate': '4'});
      expect(works.lines, contains('In force'));
      expect(works.lines, isNot(contains(over)));
    },
  );

  testWidgets('names are told only where they were sent, and the others are counted', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.officer',
      answers: {
        _at: _answer('officer', (officer) {
          final mandate = mapOf(officer['mandate']);
          mandate['responsible'] = {'id': 3, 'name': null, 'may_answer_for_it': false};
          mandate['hears'] = [
            {'id': 3, 'name': null},
            {'id': 5, 'name': 'Noura Al Sabah'},
          ];
        }),
      },
    );
    expect(screen.lines, contains('The name is not shown to you'));
    expect(screen.lines, contains('Noura Al Sabah, Others whose names are not shown to you: 1'));
    expect(screen.says('May no longer administer the center.'), isTrue);
  });

  testWidgets('what is only not in the mandate is told apart from what none can allow', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.officer');
    await screen.tap(screen.lines.firstWhere((line) => line.startsWith('Never does (')));
    final lines = screen.lines;

    expect(screen.times('Not in the mandate of this company'), 1);
    expect(
      lines[lines.indexOf('Not in the mandate of this company') + 2],
      'Tasks in this platform',
    );
    // Things under one reason stand under it once.
    expect(lines.where((line) => line == 'No mandate can allow this.'), hasLength(1));
    expect(
      lines.where((line) => line == 'People decide and do this outside this platform.'),
      hasLength(1),
    );
  });

  testWidgets('a day out of the list opens on a page of its own, and one that is gone says so', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.officer');
    await screen.tap('Earlier days');
    expect(screen.says('Begun: 25, Minutes: 71'), isTrue);
    await screen.tap('21 Dec 2026');
    expect(screen.asked.where((one) => one.path == '$_at/runs/30'), hasLength(1));
    expect(screen.lines, contains('What it did on 21 Dec 2026'));

    final gone = await _open(
      tester,
      'strategy.officer',
      at: const {'run': '30'},
      answers: {'$_at/runs/30': 404},
    );
    expect(gone.lines, contains('That day is not on record for this company.'));
  });

  testWidgets('without the right to the center’s records nothing of the adviser is drawn', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.officer', answers: {_at: 403});
    expect(screen.lines, isNot(contains('Now')));
    expect(screen.lines, isNot(contains('Its mandate')));
  });

  // ─── The workspace ───

  testWidgets('a question to begin with is asked with the company in view', (tester) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      answers: {'POST /ai/conversations/ask': _spoken(80)},
    );
    expect(screen.asked.last.query, {'about': 'strategy_company:7'});
    await screen.tap('What changed in the last 30 days?');

    final asked = mapOf(_sent(screen).single.body);
    expect(asked, {
      'question': 'What changed in the last 30 days?',
      'context': {'kind': 'strategy_company', 'id': '7'},
      'entities': [7],
      'companies': [1],
    });
    expect(screen.lines, contains('It stands well.'));
    // It stands among the earlier ones once it was answered.
    expect(screen.asked.where((one) => one.path == '/ai/conversations').length, greaterThan(1));
  });

  testWidgets('words of the reader’s own are asked, and an empty box asks nothing', (tester) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      answers: {'POST /ai/conversations/ask': _spoken(80)},
    );
    await screen.tap('Ask');
    expect(_sent(screen), isEmpty);
    expect(find.byType(ConversationScreen), findsNothing);

    await screen.enter('Ask about the strategy of this company', 'Where do we lose time?');
    await screen.tap('Ask');
    expect(mapOf(_sent(screen).single.body)['question'], 'Where do we lose time?');
    expect(mapOf(_sent(screen).single.body)['entities'], [7]);
  });

  testWidgets('where nothing was asked yet the first question stands in that place, once', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      answers: {
        '/ai/conversations': {'data': <Object>[]},
        'POST /ai/conversations/ask': _spoken(80),
      },
    );
    expect(screen.lines, containsAll(['Begin here', 'You have not asked about this company yet.']));
    final first = rowsOf(mapOf(_answer('officer-workspace')['data'])['questions']).first['en'];
    expect(find.text('$first'), findsOneWidget);
  });

  testWidgets('without a model the reason and the pages that need none stand there', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      answers: {
        '$_at/workspace': _answer('officer-workspace', (place) {
          place['may_ask'] = false;
          place['why_not'] = {
            'key': 'not_set_up',
            'en': 'No approved model is set up.',
            'ar': 'لا نموذج معتمداً بعد.',
          };
        }),
      },
      pages: const {
        'strategy.officer': 'open',
        'strategy.workspace': 'open',
        'strategy.plans': 'open',
      },
    );
    expect(screen.lines, containsAll(['Nothing can be asked now', 'No approved model is set up.']));
    expect(screen.lines, containsAll(['Plans', 'Strategy adviser']));
    expect(screen.lines, isNot(contains('Decision board')));
    // The questions can be read, and none of them is asked.
    await screen.tap('What can be asked here');
    await screen.tap('What changed in the last 30 days?');
    expect(_sent(screen), isEmpty);
    expect(find.byType(ConversationScreen), findsNothing);

    // What was asked before is read all the same, and nothing can be written there.
    await screen.tap('Open');
    expect(find.byType(TextField), findsNothing);
    expect(screen.says('Two matters wait.'), isTrue);
    expect(screen.lines, contains('No approved model is set up.'));
  });

  testWidgets(
    'a conversation that is gone is told, and a title that is withheld is no lack of one',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.workspace',
        at: const {'conversation': '7001'},
        answers: {'/ai/conversations/7001': 404, 'POST /ai/conversations/ask': _spoken(80)},
      );
      expect(screen.lines, contains('This conversation is not there any more'));
      await screen.enter('Ask about the strategy of this company', 'How do we stand?');
      await screen.tap('Ask');
      expect(mapOf(_sent(screen).single.body)['conversation_id'], isNull);
    },
  );

  testWidgets('the way to all conversations stands for whoever may open the assistant', (
    tester,
  ) async {
    for (final (state, stands) in const [('open', true), ('off', false), (null, false)]) {
      final screen = await _open(
        tester,
        'strategy.workspace',
        pages: {..._pages, 'assistant': ?state},
      );
      expect(screen.lines.contains('All conversations'), stands, reason: '$state');
    }
  });

  // ─── Answers of the adviser ───

  testWidgets('a draft is made once, however the talk is scrolled, left and opened again', (
    tester,
  ) async {
    for (final (path, press) in const [
      ('/strategy/companies/7/decisions', 'Create the draft'),
      ('/legal/entities/7/contract-texts', 'Begin the draft'),
    ]) {
      final isMade = Completer<Object>();
      final talk = _answer('conversation', (talk) {
        final messages = talk['messages'] as List;
        for (final block in rowsOf(rowsOf(messages)[1]['blocks'])) {
          if (block['type'] == 'offer') block['path'] = path;
        }
        for (var id = 900; id < 908; id++) {
          messages.add({
            ...messages.last as Map,
            'id': id,
            'blocks': [
              {'type': 'paragraph', 'text': 'word ' * 200},
            ],
          });
        }
      });
      late AuthController auth;
      late FiltersController filters;
      Widget again() => ConversationScreen(auth: auth, filters: filters, conversation: 7001);
      final screen = await openStrategy(
        tester,
        page: (its, chosen) {
          (auth, filters) = (its, chosen);

          return again();
        },
        companies: centerAnswer('center-companies'),
        pages: const {'strategy.workspace': 'open'},
        size: const Size(390, 800),
        answers: {
          ..._answers(),
          '/ai/conversations/7001': talk,
          'POST $path': (Asked _) => isMade.future,
        },
      );
      Future<void> seek(String words) => tester.scrollUntilVisible(
        find.text(words).first,
        200,
        scrollable: find.byType(Scrollable).first,
      );
      final list = find.byType(ListView).first;
      Future<void> scrollAwayAndBack() async {
        for (final by in const [-6000.0, 6000.0]) {
          await tester.drag(list, Offset(0, by));
          await screen.settle();
        }
      }

      await seek(press);
      await screen.tap(press);
      // While it is on its way, it is not asked for again.
      await scrollAwayAndBack();
      await seek('Question for the decision board');
      expect(find.text(press, skipOffstage: false), findsNothing);
      isMade.complete({
        'data': {'id': 12},
      });
      await screen.settle();
      await scrollAwayAndBack();
      await seek('The draft is made.');
      expect(find.text(press), findsNothing);

      // Opened a second time it is the same answer, with the same draft.
      Navigator.of(tester.element(list))
          .push(MaterialPageRoute<void>(builder: (_) => again()))
          .ignore();
      await screen.settle();
      await seek('The draft is made.');
      expect(find.text(press), findsNothing);
      expect(_sent(screen).where((one) => one.path == path), hasLength(1));
    }
  });

  testWidgets('a table that says more in words gives each line its name in full', (tester) async {
    const columns = ['what', 'says', 'state', 'on'];
    for (final (width, scale) in const [(390.0, 1.0), (320.0, 1.0), (320.0, 1.6)]) {
      for (final sent in [columns, columns.take(2)]) {
        final screen = await _open(
          tester,
          'strategy.workspace',
          at: const {'conversation': '7001'},
          size: Size(width, 6000),
          textScale: scale,
          answers: {
            '/ai/conversations/7001': _answer('conversation', (talk) {
              final table = rowsOf(rowsOf(talk['messages'])[1]['blocks'])[1];
              (table['columns'] as List).removeWhere((one) => !sent.contains(mapOf(one)['key']));
              mapOf((table['rows'] as List).first).addAll({
                'what': 'Strategy adviser',
                'says': '2 pieces of work wait for a yes',
                'state': 'Act now',
                'on': '30 Nov 2026',
              });
            }),
          },
        );
        expect(tester.takeException(), isNull);
        final name = tester.getSize(find.text('Strategy adviser').last);
        expect(name.width, greaterThan(100), reason: '$width x$scale');
        expect(name.height, lessThan(30 * scale), reason: '$width x$scale');
        // What is said about it stands behind the name of its column.
        expect(screen.says('Details: 2 pieces of work wait for a yes'), isTrue);
        expect(screen.says('Status: Act now'), sent.length == 4);
        expect(screen.says('Date: 30 Nov 2026'), sent.length == 4);
      }
    }
  });

  testWidgets('a line of an answer is marked as what it is, and the draft offered is made once', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      at: const {'conversation': '7001'},
      pages: const {'strategy.workspace': 'open'},
      answers: {
        'POST /strategy/companies/7/decisions': {
          'data': {'id': 12},
        },
      },
    );
    for (final mark in const ['Draft', 'Suggestion', 'Approved decision']) {
      expect(screen.lines, contains(mark));
    }
    expect(screen.lines, contains('Plan for Oman 2027'));

    await screen.tap('Create the draft');
    final sent = _sent(screen).single;
    expect(sent.path, '/strategy/companies/7/decisions');
    expect(mapOf(sent.body)['question'], 'Move the spring campaign?');
    // The server makes one draft of one offer, by the answer it stands in.
    expect(mapOf(sent.body)['offered_in'], 2);
    expect(screen.lines, isNot(contains('Create the draft')));
    expect(screen.says('The draft is made.'), isTrue);
  });

  testWidgets('an offer that was taken on another device leads to its draft', (tester) async {
    final talk = _answer('conversation', (talk) {
      for (final block in rowsOf(rowsOf(talk['messages'])[1]['blocks'])) {
        if (block['type'] == 'offer') block['made'] = '/strategy/decisions/12?entity=7';
      }
    });
    final screen = await _open(
      tester,
      'strategy.workspace',
      at: const {'conversation': '7001'},
      pages: const {'strategy.workspace': 'open', 'strategy.decision': 'open'},
      answers: {'/ai/conversations/7001': talk},
    );

    expect(screen.lines, isNot(contains('Create the draft')));
    expect(screen.lines, contains('Open the draft'));
    expect(_sent(screen), isEmpty);
  });

  testWidgets('the assistant leads into the workspace, and a talk about strategy goes on there', (
    tester,
  ) async {
    Future<LegalScreen> assistant(
      Widget Function(AuthController auth, FiltersController filters) page,
      String state,
    ) => openStrategy(
      tester,
      page: (auth, filters) => page(auth, filters),
      pages: {'strategy.workspace': state},
      companies: centerAnswer('center-companies'),
      answers: {
        ..._answers(),
        '/ai/status': {
          'data': {'ready': true, 'blockers': <String>[]},
        },
      },
    );

    final list = await assistant(
      (auth, filters) => AssistantScreen(auth: auth, filters: filters),
      'open',
    );
    await list.tap('Questions about strategy: the strategic workspace');
    expect(list.asked.map((one) => one.path), contains('$_at/workspace'));

    final closed = await assistant(
      (auth, filters) => AssistantScreen(auth: auth, filters: filters),
      'off',
    );
    expect(closed.says('the strategic workspace'), isFalse);

    final talk = await assistant(
      (auth, filters) => ConversationScreen(auth: auth, filters: filters, conversation: 7001),
      'open',
    );
    await talk.tap('Go on in the strategic workspace');
    expect(talk.asked.map((one) => one.path), contains('$_at/workspace'));
    // The same conversation, with its company in view.
    expect(talk.asked.where((one) => one.path == '/ai/conversations/7001'), hasLength(2));
    expect(talk.lines, contains('About Rosalie Trading'));
  });

  testWidgets('a short table marks its lines as well', (tester) async {
    final screen = await _open(
      tester,
      'strategy.workspace',
      at: const {'conversation': '7001'},
      answers: {
        '/ai/conversations/7001': _answer('conversation', (talk) {
          final table = rowsOf(rowsOf(talk['messages'])[1]['blocks'])[1];
          (table['columns'] as List).removeWhere(
            (column) => const {'says', 'state', 'on'}.contains(mapOf(column)['key']),
          );
        }),
      },
    );
    expect(find.byType(Table), findsOneWidget);
    expect(
      find.descendant(of: find.byType(Table), matching: find.widgetWithText(StatusChip, 'Draft')),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
    expect(screen.lines, contains('Plan for Oman 2027'));
  });
}
