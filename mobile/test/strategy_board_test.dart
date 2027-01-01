import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show FoldRow, Pairs;
import 'package:premier_dashboard/data/strategy/board_repository.dart';
import 'package:premier_dashboard/data/strategy/strategy_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/searched_list.dart' show HiddenByOpening;
import 'package:premier_dashboard/ui/screens/strategy/board/board_words.dart';
import 'package:premier_dashboard/ui/screens/strategy/board/decision_content.dart';
import 'package:premier_dashboard/ui/screens/strategy/board/outcomes.dart' show OutcomeLane;
import 'package:premier_dashboard/ui/screens/strategy/board/session_parts.dart';
import 'package:premier_dashboard/ui/screens/strategy/office/brief_points.dart' show PointLight;
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/nothing_yet.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/said.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_page.dart';
import 'package:premier_dashboard/ui/widgets/states.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';
const _view = 'strategy.view';
const _prepare = 'strategy.prepare';
const _approve = 'strategy.approve';
const _all = [
  _view,
  _prepare,
  _approve,
  'strategy.administer',
  'strategy.use_ai',
  'strategy.export',
  'reports.export',
];

final _pages = {
  for (final page in const [
    'warRoom',
    'boardSession',
    'decisions',
    'request',
    'decision',
    'accountability',
    'research',
    'run',
    'finds',
  ])
    'strategy.$page': 'open',
};

/// What each address answers, as the server did.
Map<String, Object> _answers() => {
  '$_at/inbox': centerAnswer('inbox'),
  '$_at/requests': centerAnswer('requests'),
  '$_at/requests/1': centerAnswer('requests-one'),
  '$_at/requests/2': centerAnswer('requests-2'),
  '$_at/decisions': centerAnswer('decisions'),
  '$_at/decisions/people': centerAnswer('decisions-people'),
  '$_at/board-material': centerAnswer('board-material'),
  '$_at/decisions/1': centerAnswer('decisions-one'),
  for (final id in const [2, 3, 4, 5, 6]) '$_at/decisions/$id': centerAnswer('decisions-$id'),
  '$_at/decisions/1/changes': centerAnswer('decisions-one-changes'),
  '$_at/decisions/1/differences': centerAnswer('decisions-one-differences'),
  '$_at/decisions/4/differences': centerAnswer('decisions-one-differences'),
  '$_at/decisions/1/evidence': centerAnswer('decisions-one-evidence'),
  '$_at/board-sessions': centerAnswer('board-sessions'),
  for (final (id, name) in const [(1, 'one'), (2, '2'), (5, '5'), (6, '6')])
    '$_at/board-sessions/$id': centerAnswer('board-sessions-$name'),
  // The meetings the other questions name are of the same shape.
  for (final id in const [3, 4, 7, 8]) '$_at/board-sessions/$id': centerAnswer('board-sessions-2'),
  '$_at/accountability': centerAnswer('accountability'),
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
  pages: _pages,
  answers: {..._answers(), ...answers},
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
  page: (auth, filters) => strategyModule('strategy.$page')!.opens(auth, filters, at),
);

/// Every page of the piece, what its address takes, and where it reads.
const _records = <(String, Map<String, String>, String)>[
  ('warRoom', {}, '$_at/board-sessions'),
  ('boardSession', {'session': '1'}, '$_at/board-sessions/1'),
  ('boardSession', {'session': '1', 'tab': 'voices'}, '$_at/board-sessions/1'),
  ('boardSession', {'session': '1', 'tab': 'facts'}, '$_at/board-sessions/1'),
  ('boardSession', {'session': '1', 'tab': 'open'}, '$_at/board-sessions/1'),
  ('boardSession', {'session': '1', 'tab': 'question'}, '$_at/board-sessions/1'),
  ('decisions', {}, '$_at/inbox'),
  ('decisions', {'view': 'decisions'}, '$_at/decisions'),
  ('decisions', {'view': 'requests'}, '$_at/requests'),
  ('request', {'request': '1'}, '$_at/requests/1'),
  ('decision', {'decision': '1'}, '$_at/decisions/1'),
  ('decision', {'decision': '1', 'tab': 'board'}, '$_at/decisions/1'),
  ('decision', {'decision': '4', 'tab': 'work'}, '$_at/decisions/4'),
  ('decision', {'decision': '4', 'tab': 'versions'}, '$_at/decisions/4'),
  ('decision', {'decision': '1', 'tab': 'history'}, '$_at/decisions/1'),
  ('accountability', {}, '$_at/accountability'),
];

/// The kept answer with some of its `data` said otherwise.
Map<String, dynamic> _but(String name, Map<String, dynamic> over) {
  final answer = centerAnswer(name);

  return {
    ...answer,
    'data': {...answer['data'] as Map<String, dynamic>, ...over},
  };
}

Map<String, dynamic> _data(String name) => centerAnswer(name)['data'] as Map<String, dynamic>;

/// One row of the kept list of what waits, and nothing else.
/// What can be done with a matter stands under its row.
Future<void> _unfoldFirst(WidgetTester tester) async {
  final row = find.byType(FoldRow).first;
  await tester.ensureVisible(row);
  await tester.pumpAndSettle();
  await tester.tap(find.descendant(of: row, matching: find.byType(InkWell)).first);
  await tester.pumpAndSettle();
}

/// What was written of an option stands under its row.
Future<void> _unfoldOptions(WidgetTester tester) async {
  final rows = find.descendant(of: find.byType(OptionsPanel), matching: find.byType(FoldRow));
  for (final row in rows.evaluate().toList().reversed) {
    final one = find.byElementPredicate((element) => element == row);
    if (find.descendant(of: one, matching: find.byType(Pairs)).evaluate().isNotEmpty) continue;
    await tester.ensureVisible(one);
    await tester.pumpAndSettle();
    await tester.tap(find.descendant(of: one, matching: find.byType(InkWell)).first);
    await tester.pumpAndSettle();
  }
}

Map<String, dynamic> _waiting(int index, [Map<String, dynamic> over = const {}]) {
  final answer = centerAnswer('inbox');

  return {
    ...answer,
    'data': [
      {...(answer['data'] as List)[index] as Map<String, dynamic>, ...over},
    ],
  };
}

Map<String, dynamic> _nothing(String name, [Map<String, dynamic> meta = const {}]) {
  final answer = centerAnswer(name);

  return {
    ...answer,
    'data': <Object>[],
    'meta': {...answer['meta'] as Map<String, dynamic>, ...meta},
  };
}

Map<String, String> _said(String en, [String ar = 'كلمة']) => {
  'key': 'x',
  'text': en,
  'text_ar': ar,
};

(int, Map<String, dynamic>) _refused(int status, String code, String en) => (
  status,
  {
    'message': en,
    'message_ar': 'كلمة',
    'problems': [code],
    'details': [
      {'code': code, 'en': en, 'ar': 'كلمة'},
    ],
  },
);

extension on LegalScreen {
  /// The page is pulled down.
  Future<void> readAgain() async {
    await tester.state<SectionedPageState>(find.byType(SectionedPage).first).refresh();
    await settle();
  }

  /// What was sent and changes something, as `METHOD path`.
  List<String> get sent => [
    for (final one in asked)
      if (one.method != 'GET') '${one.method} ${one.path}',
  ];

  Object? get lastBody => asked.lastWhere((one) => one.method != 'GET').body;

  int timesRead(String path) =>
      asked.where((one) => one.method == 'GET' && one.path == path).length;

  Map<String, String> lastQuery(String path) =>
      asked.lastWhere((one) => one.method == 'GET' && one.path == path).query;

  /// A word of the board, as this page says it.
  String wordOf(String key) => BoardWords(tester.element(find.byType(ActBar).first))(key);

  /// Whether something can be pressed for it, on the page or in the list behind a bar of acts.
  bool offers(String label) =>
      lines.contains(label) ||
      tester
          .widgetList<ActBar>(find.byType(ActBar))
          .any((bar) => [?bar.first, ...bar.others].any((act) => act.label == label));
}

void main() {
  group('every page of the piece', () {
    for (final (page, at, path) in _records) {
      final name = '$page ${at['tab'] ?? at['view'] ?? ''}'.trim();

      testWidgets('$name stands in Arabic, narrow, dark and in large text', (tester) async {
        final screen = await _open(
          tester,
          page,
          at: at,
          locale: 'ar',
          size: const Size(320, 40000),
          textScale: 2,
          brightness: Brightness.dark,
        );

        expect(tester.takeException(), isNull);
        expect(screen.driftingFigures(), isEmpty);
        expect(screen.lines.where((line) => line.contains('strategy.')), isEmpty);
        expect(screen.lines.where((line) => line.contains('null')), isEmpty);
      });

      if (at.containsKey('tab')) continue;

      testWidgets('$name says that it could not be read, and that it is not permitted', (
        tester,
      ) async {
        var screen = await _open(tester, page, at: at, answers: {path: 500});
        expect(screen.lines, contains('Try again'));

        screen = await _open(tester, page, at: at, answers: {path: 403});
        expect(screen.lines, contains('Not permitted'));
      });
    }

    for (final (page, at, path) in const [
      ('boardSession', {'session': '1'}, '$_at/board-sessions/1'),
      ('request', {'request': '1'}, '$_at/requests/1'),
      ('decision', {'decision': '1'}, '$_at/decisions/1'),
    ]) {
      testWidgets('$page says that a record which is not here is not here', (tester) async {
        final screen = await _open(tester, page, at: at, answers: {path: 404});

        expect(screen.lines, contains('This is not here'));
      });
    }

    testWidgets('nobody without the right is offered an act', (tester) async {
      for (final (page, at, _) in _records) {
        final screen = await _open(tester, page, at: at, permissions: const [_view]);
        for (final act in const [
          'Ask a question',
          'Call the board',
          'Send for approval',
          'Take the request back',
          'Give out work',
          'Make it a question',
          'Change who has it and by when',
          'Tell them as less sure',
          'Retire',
          'Findings as a file',
          'Write it in English as well',
        ]) {
          expect(screen.offers(act), isFalse, reason: '"$act" on $page $at');
        }
      }
    });
  });

  group('what waits', () {
    testWidgets('asks for everything open to the reader, and says so of a filtered one', (
      tester,
    ) async {
      final screen = await _open(tester, 'decisions');

      expect(screen.lastQuery('$_at/inbox')['whose'], 'all');
      expect(screen.says('One is past its day.'), isTrue);
      expect(screen.says('A research budget of 40.00 USD waits for your answer'), isTrue);
      expect(screen.says('Shown: What is due now'), isTrue);
    });

    testWidgets('acknowledges, puts off with a day and a note, and reads the list again', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': _waiting(0),
          'PUT $_at/inbox/marks': const {'data': <String, Object>{}},
        },
      );
      await _unfoldFirst(tester);
      await screen.tap('Acknowledge');

      expect(screen.sent, ['PUT $_at/inbox/marks']);
      expect(screen.lastBody, {
        'kind': 'board.decision',
        'record_id': 2,
        'put_off_until': null,
        'note': null,
      });
      expect(screen.timesRead('$_at/inbox'), 2);

      await screen.tap('Put off');
      await screen.tap('Put it off');
      // Without a day nothing goes out.
      expect(screen.sent, hasLength(1));
    });

    testWidgets('takes what can be taken in the list, once and at its own address', (tester) async {
      final answered = Completer<Object>();
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': _waiting(1),
          'POST $_at/guard/incidents/3/take': (Asked _) => answered.future,
        },
      );
      await _unfoldFirst(tester);
      await screen.tap('Take it');
      expect(screen.sent, isEmpty);
      await screen.tap('Take it');
      await tester.pump();
      await tester.tap(find.text('Take it').last, warnIfMissed: false);
      await tester.pump();

      expect(screen.sent, ['POST $_at/guard/incidents/3/take']);
      answered.complete(const {'data': <String, Object>{}});
      await screen.settle();
      expect(screen.timesRead('$_at/inbox'), 2);
    });

    for (final (locale, name) in const [
      ('en', 'Incidents nobody took'),
      ('ar', 'حوادث لم يتولّها أحد'),
    ]) {
      testWidgets(
        'a list narrowed to a kind keeps its name when the last of it is taken, $locale',
        (tester) async {
          const kind = 'guard.incident_nobody_took';
          final counts = mapOf(mapOf(centerAnswer('inbox')['meta'])['counts']);
          var isTaken = false;
          final screen = await _open(
            tester,
            'decisions',
            locale: locale,
            at: const {'kind': kind},
            answers: {
              '$_at/inbox': (Asked _) async => isTaken
                  ? _nothing('inbox', {
                      'counts': {
                        ...counts,
                        'by_kind': [
                          for (final one in rowsOf(counts['by_kind']))
                            if (one['kind'] != kind) one,
                        ],
                      },
                    })
                  : _waiting(1),
              'POST $_at/guard/incidents/3/take': (Asked _) async {
                isTaken = true;

                return const {'data': <String, Object>{}};
              },
            },
          );
          await _unfoldFirst(tester);
          final word = screen.wordOf('inbox.acts.take');
          expect(screen.says('$name (1)'), isTrue);
          await screen.tap(word);
          await screen.tap(word);

          // Nothing is left of the kind, so it is asked as well what of it was put off.
          expect(screen.lastQuery('$_at/inbox'), containsPair('kind', kind));
          expect(screen.lastQuery('$_at/inbox'), containsPair('shown', 'all'));
          expect(screen.timesRead('$_at/inbox'), 3);
          expect(screen.says('$name (0)'), isTrue);
          expect(screen.says(kind), isFalse);
        },
      );
    }

    testWidgets('a kind that was never named is not told by its key', (tester) async {
      final screen = await _open(
        tester,
        'decisions',
        at: const {'kind': 'board.of_another_day'},
        answers: {'$_at/inbox': _waiting(0)},
      );

      expect(screen.lastQuery('$_at/inbox')['kind'], 'board.of_another_day');
      expect(screen.says('of_another_day'), isFalse);
      expect(screen.says('…'), isTrue);
    });

    testWidgets('leaves what has to be read first to its own page', (tester) async {
      final screen = await _open(tester, 'decisions', answers: {'$_at/inbox': _waiting(2)});

      expect(screen.offers('approve'), isFalse);
      expect(screen.offers('Approve'), isFalse);
      // A thing of the board itself is not made a question of the board.
      expect(screen.offers('Make it a question'), isFalse);
    });

    testWidgets('a part that could not be asked changes what an empty list means', (tester) async {
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': _nothing('inbox', {
            'is_whole': false,
            'could_not_say': [_said('Alerts could not be asked.')],
          }),
        },
      );

      expect(screen.says('Alerts could not be asked.'), isTrue);
      expect(screen.says('Nothing is known to wait'), isTrue);
      expect(screen.says('Nothing waits now.'), isFalse);

      // Where every part answered and more waits than was gathered, that is what it says.
      final cut = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': _nothing('inbox', {
            'is_whole': false,
            'could_not_say': null,
            'more': _said('More waits than is listed here.'),
          }),
        },
      );
      expect(cut.says('None is among what was gathered.'), isTrue);
      expect(cut.says('not every part could be asked'), isFalse);
      expect(cut.says('Nothing waits now.'), isFalse);
    });

    testWidgets('that more waits than a list can hold is said, and is no fault', (tester) async {
      final whole = _waiting(2);
      final meta = whole['meta'] as Map<String, dynamic>;
      final counts = meta['counts'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': {
            ...whole,
            'meta': {
              ...meta,
              'is_whole': false,
              'could_not_say': null,
              'more': _said('More waits than is listed here.'),
              'counts': {
                ...counts,
                'by_kind': [
                  for (final one in counts['by_kind'] as List)
                    {...one as Map<String, dynamic>, 'has_more': true},
                ],
              },
            },
          },
        },
      );

      expect(screen.says('More waits than is listed here.'), isTrue);
      // Nothing failed, so nothing is drawn as if it had.
      final tones = tester.widgetList<NoteBox>(find.byType(NoteBox)).map((one) => one.tone);
      expect(tones, isNot(contains(Urgency.danger)));
      await screen.tap('What it is');
      expect(screen.says('more than'), isTrue);
    });

    testWidgets('makes a thing a question and opens it', (tester) async {
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          '$_at/inbox': _waiting(1),
          'POST $_at/inbox/decisions': const {
            'data': {'id': 2},
          },
        },
      );
      await _unfoldFirst(tester);
      await screen.tap('Actions');
      await screen.tap('Make it a question');
      await screen.tap('Kind of question');
      await screen.tap('Other question');
      await screen.tap('Open the question');

      expect(screen.lastBody, {
        'kind': 'guard.incident_nobody_took',
        'record_id': 3,
        'as': 'other',
      });
      expect(screen.timesRead('$_at/decisions/2'), 1);
    });
  });

  group('questions', () {
    testWidgets('say who has each and by when, and that those that are over are left out', (
      tester,
    ) async {
      final screen = await _open(tester, 'decisions', at: const {'view': 'decisions'});

      expect(screen.says('Do we open a shop in the north?'), isTrue);
      expect(screen.says('Who has it: Nobody'), isTrue);
      expect(screen.says('State: Not over yet'), isTrue);
    });

    testWidgets('a question is asked in the language it is written in, and opened', (tester) async {
      final screen = await _open(
        tester,
        'decisions',
        answers: {
          'POST $_at/decisions': const {
            'data': {'id': 2},
          },
        },
      );
      await screen.tap('Ask a question');
      await screen.enter('What has to be decided', 'Do we deliver on Fridays?');
      await screen.tap('Kind of question');
      await screen.tap('Prices');
      await screen.tap('Open the question');

      expect(screen.lastBody, {
        'question': 'Do we deliver on Fridays?',
        'kind': 'pricing',
        'severity': 'medium',
        'language': 'en',
      });
      expect(screen.timesRead('$_at/decisions/2'), 1);
    });
  });

  group('before the first question', () {
    const nothing = {
      'data': <Object>[],
      'meta': {'total': 0, 'current_page': 1, 'last_page': 1},
    };
    final bare = {'$_at/inbox': nothing, '$_at/decisions': nothing, '$_at/requests': nothing};

    testWidgets('one piece says so and begins it, whichever list the address names', (
      tester,
    ) async {
      for (final view in const ['waits', 'decisions', 'requests']) {
        final screen = await _open(tester, 'decisions', at: {'view': view}, answers: bare);

        expect(find.byType(NothingYet), findsOneWidget, reason: view);
        expect(find.byType(CenterList), findsNothing, reason: view);
        expect(find.byType(CenterTabs), findsNothing, reason: view);
        expect(screen.says('No question has been asked yet.'), isTrue, reason: view);
        expect(screen.times('Ask a question'), 1, reason: view);
        expect(screen.says('War room'), isTrue, reason: view);
        expect(screen.says('What waits for an answer or a yes'), isTrue, reason: view);
      }
      final screen = await _open(tester, 'decisions', answers: bare, permissions: const [_view]);
      expect(screen.says('No question has been asked yet.'), isTrue);
      expect(screen.offers('Ask a question'), isFalse);
      expect(screen.says('Write down what has to be decided'), isFalse);
    });

    testWidgets('the lists come as soon as one of them holds something', (tester) async {
      var isAsked = false;
      final screen = await _open(
        tester,
        'decisions',
        at: const {'view': 'decisions'},
        answers: {
          ...bare,
          '$_at/decisions': (Asked _) async => isAsked ? centerAnswer('decisions') : nothing,
        },
      );
      expect(find.byType(NothingYet), findsOneWidget);

      isAsked = true;
      await screen.readAgain();
      expect(find.byType(NothingYet), findsNothing);
      expect(find.byType(CenterTabs), findsOneWidget);
      expect(screen.says('Do we open a shop in the north?'), isTrue);
    });

    testWidgets('a list that is only empty now keeps its line', (tester) async {
      // Every question is over: none is open, and all of them can be looked for.
      await _open(
        tester,
        'decisions',
        at: const {'view': 'decisions'},
        answers: {
          ...bare,
          '$_at/decisions': (Asked one) async =>
              one.query['state'] == 'all' ? centerAnswer('decisions') : nothing,
        },
      );
      expect(find.byType(NothingYet), findsNothing);
      expect(find.byType(CenterList), findsOneWidget);
      expect(find.byType(HiddenByOpening), findsOneWidget);

      // Something was put off, is closed to this reader, or could not be asked.
      for (final (what, answers) in [
        (
          'put off',
          {
            '$_at/inbox': {
              ...nothing,
              'meta': const {
                'counts': {'put_off': 1},
              },
            },
          },
        ),
        (
          'closed',
          {
            '$_at/decisions': {
              ...nothing,
              'meta': const {'some_are_withheld': true},
            },
          },
        ),
        ('not asked', <String, Object>{'$_at/decisions': 500}),
      ]) {
        final screen = await _open(tester, 'decisions', answers: {...bare, ...answers});
        expect(find.byType(NothingYet), findsNothing, reason: what);
        expect(find.byType(CenterList), findsOneWidget, reason: what);
        expect(screen.says('Nothing waits now.'), isTrue, reason: what);
      }

      // A link that narrows a list says so itself.
      await _open(tester, 'decisions', at: const {'severity': 'high'}, answers: bare);
      expect(find.byType(NothingYet), findsNothing);
      expect(find.byType(CenterList), findsOneWidget);
    });

    testWidgets('what waits elsewhere leads, and the list of questions says that none was asked', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'decisions',
        answers: {...bare, '$_at/inbox': centerAnswer('inbox')},
      );
      expect(find.byType(CenterList), findsOneWidget);
      expect(screen.timesRead('$_at/decisions'), 0, reason: 'nothing more is asked than before');

      await screen.tap('Questions');
      expect(find.byType(CenterTabs), findsOneWidget);
      expect(screen.says('No question has been asked yet.'), isTrue);
      await screen.tap('Requests for approval');
      expect(find.byType(NothingYet), findsOneWidget);
      expect(screen.says('No request is on record.'), isTrue);
    });
  });

  group('a request', () {
    testWidgets('is read in full and approved with the version that was read, once', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'request',
        at: const {'request': '1'},
        answers: {
          'POST $_at/requests/1/approve': const {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Do we open a shop in the north?'), isTrue);
      expect(screen.says('Everything it rests on'), isTrue);

      await screen.tap('Approve');
      expect(screen.sent, isEmpty);
      await screen.tap('Approve');
      expect(screen.sent, ['POST $_at/requests/1/approve']);
      expect(screen.lastBody, containsPair('seen_digest', _data('requests-one')['digest']));
      expect(screen.timesRead('$_at/requests/1'), 2);
    });

    testWidgets('is refused only with a reason', (tester) async {
      final screen = await _open(
        tester,
        'request',
        at: const {'request': '1'},
        answers: {
          'POST $_at/requests/1/refuse': const {'data': <String, Object>{}},
        },
      );
      final title = '${_data('requests-one')['title']}';
      final before = screen.times(title);
      await screen.tap('Refuse');
      // What is refused is named in the sheet, for the page lies under it.
      expect(screen.times(title), before + 1);
      await screen.tap('Refuse');
      expect(screen.sent, isEmpty);
    });

    testWidgets('that changed since is not offered for approval, and says what changed', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'request',
        at: const {'request': '1'},
        answers: {
          '$_at/requests/1': _but('requests-one', {
            'changed_since': {
              'is_the_same': false,
              'changed': [_said('The law of Kuwait changed.')],
              'cannot_be_checked': <Object>[],
              'withheld': false,
            },
          }),
        },
      );

      expect(screen.says('The law of Kuwait changed.'), isTrue);
      expect(screen.offers('Approve'), isFalse);
      expect(screen.offers('Refuse'), isTrue);
    });

    testWidgets('tells who may not answer why, and that what is withheld is', (tester) async {
      final screen = await _open(
        tester,
        'request',
        at: const {'request': '1'},
        answers: {
          '$_at/requests/1': _but('requests-one', {
            'may_answer': false,
            'why_not_yours': _said('You asked for it yourself.'),
            'withheld': true,
            'title': null,
            'asked': null,
            'changed_since': {
              'is_the_same': null,
              'changed': <Object>[],
              'cannot_be_checked': <Object>[],
              'withheld': true,
            },
          }),
        },
      );

      expect(screen.says('You asked for it yourself.'), isTrue);
      expect(screen.offers('Approve'), isFalse);
      expect(screen.offers('Refuse'), isFalse);
      expect(screen.says('Everything it rests on'), isFalse);
      expect(tester.takeException(), isNull);
    });

    testWidgets('that somebody else answered meanwhile is read again', (tester) async {
      final screen = await _open(
        tester,
        'request',
        at: const {'request': '1'},
        answers: {
          'POST $_at/requests/1/approve': _refused(409, 'not_pending', 'It was answered already.'),
        },
      );
      await screen.tap('Approve');
      await screen.tap('Approve');

      expect(screen.says('It was answered already.'), isTrue);
      expect(screen.timesRead('$_at/requests/1'), 2);
      expect(screen.sent, hasLength(1));
    });
  });

  group('a question', () {
    testWidgets('offers what it can become now, and nothing else', (tester) async {
      var screen = await _open(tester, 'decision', at: const {'decision': '1'});
      expect(screen.offers('Take the request back'), isTrue);
      expect(screen.offers('Read the request and answer it'), isTrue);
      for (final act in const ['Send for approval', 'Call the board', 'Open it again', 'Choose']) {
        expect(screen.offers(act), isFalse, reason: act);
      }

      screen = await _open(tester, 'decision', at: const {'decision': '3'});
      expect(screen.offers('Take it up again'), isTrue);
      expect(screen.offers('Close without doing it'), isTrue);
      expect(screen.offers('Open it again'), isFalse);

      // While the board is asked, nothing is written and nothing is put off.
      screen = await _open(tester, 'decision', at: const {'decision': '5'});
      expect(screen.says('The board is hearing this question.'), isTrue);
      for (final act in const ['Call the board', 'Call the board again', 'Put off', 'Choose']) {
        expect(screen.offers(act), isFalse, reason: act);
      }
      await tester.pumpWidget(const SizedBox.shrink());
    });

    testWidgets('that nobody wrote options for says that they are written on the web', (
      tester,
    ) async {
      final screen = await _open(tester, 'decision', at: const {'decision': '2'});

      expect(screen.says('No options are written yet.'), isTrue);
      expect(screen.says('are written on the web'), isTrue);
      expect(screen.offers('Call the board'), isFalse);
      expect(screen.offers('Put off'), isTrue);
    });

    testWidgets('is sent with the version that was read, and once', (tester) async {
      final version = _data('decisions-6')['version'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'decision',
        at: const {'decision': '6'},
        answers: {
          '$_at/decisions/6': _but('decisions-6', {
            'version': {...version, 'lacks_for_approval': <Object>[]},
          }),
          'POST $_at/decisions/6/submit': const {'data': <String, Object>{}},
        },
      );
      expect(screen.offers('Call the board again'), isFalse);
      await screen.tap('Send for approval');
      await screen.enter('Note', 'The quote is attached');
      await screen.tap('Send for approval');

      expect(screen.sent, ['POST $_at/decisions/6/submit']);
      expect(screen.lastBody, {'note': 'The quote is attached', 'revision': version['revision']});
    });

    testWidgets('calls the board and opens the meeting', (tester) async {
      final screen = await _open(
        tester,
        'decision',
        at: const {'decision': '6'},
        answers: {
          'POST $_at/decisions/6/sessions': const {
            'data': {'id': 2},
          },
        },
      );
      // The board was heard and nothing is chosen, so choosing comes first and this is one of the other acts.
      await screen.tap('Actions');
      await screen.tap('Call the board again');
      await screen.tap('Call the board again');

      expect(screen.sent, ['POST $_at/decisions/6/sessions']);
      expect(screen.timesRead('$_at/board-sessions/2'), 1);
    });

    testWidgets('is chosen with what it will be judged by, on the version that was read', (
      tester,
    ) async {
      final before = _data('decisions-4')['version'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'decision',
        at: const {'decision': '4'},
        answers: {
          '$_at/decisions/4': _but('decisions-4', {
            'state': 'draft',
            'sessions': <Object>[],
            'version': {...before, 'state': 'draft', 'holds_until': '2099-05-01'},
          }),
          'PUT $_at/decisions/4/version': const {'data': <String, Object>{}},
        },
      );
      await screen.tap('Change');
      await screen.enter('Expected', '120.5');
      await screen.tap('Save');

      expect(screen.sent, ['PUT $_at/decisions/4/version']);
      final sent = screen.lastBody! as Map;
      expect(sent['revision'], before['revision']);
      expect(sent['chosen'], before['chosen']);
      expect(sent['responsible_id'], (before['responsible'] as Map)['id']);
      expect(
        sent['measure'],
        allOf(
          containsPair('metric', 'own'),
          containsPair('expected', '120.5'),
          containsPair('higher_is_better', isA<bool>()),
          containsPair('from', '2027-03-01'),
        ),
      );
    });

    testWidgets('its money is said to be withheld, and nobody chooses over it', (tester) async {
      final version = _data('decisions-6')['version'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'decision',
        at: const {'decision': '6'},
        answers: {
          '$_at/decisions/6': _but('decisions-6', {
            'version': {
              ...version,
              'measure': null,
              'measure_withheld': true,
              'options': [
                for (final one in (version['options'] as List).cast<Map<String, dynamic>>())
                  {...one, 'cost': null, 'project': null, 'money_withheld': true},
              ],
            },
          }),
        },
      );

      expect(screen.says('Not open to you'), isTrue);
      expect(screen.says('so you cannot write over them'), isTrue);
      expect(screen.offers('Choose'), isFalse);
    });

    testWidgets('its outcome says that it proves nothing, and what is withheld is said', (
      tester,
    ) async {
      var screen = await _open(tester, 'decision', at: const {'decision': '4', 'tab': 'work'});
      expect(screen.says('What came of it'), isTrue);
      expect(screen.says('Came to'), isTrue);

      screen = await _open(
        tester,
        'decision',
        at: const {'decision': '4', 'tab': 'work'},
        answers: {
          '$_at/decisions/4': _but('decisions-4', {'outcomes': <Object>[], 'outcomes_withheld': 1}),
        },
      );
      expect(screen.says('Its outcome was not measured yet.'), isFalse);
    });

    testWidgets('asks only when wanted whether it still holds', (tester) async {
      final screen = await _open(
        tester,
        'decision',
        at: const {'decision': '1', 'tab': 'versions'},
      );
      expect(screen.timesRead('$_at/decisions/1/changes'), 0);
      await screen.tap('Check now');

      expect(screen.timesRead('$_at/decisions/1/changes'), 1);
      expect(screen.says('Everything it rests on says the same today.'), isTrue);
    });
  });

  group('the versions of a question', () {
    Map<String, dynamic> version(int number) => {
      ...rowsOf(_data('decisions-4')['versions']).first,
      'version': number,
    };
    Map<String, dynamic> of(List<int> numbers) => _but('decisions-4', {
      'versions': [for (final one in numbers) version(one)],
    });
    Future<LegalScreen> open(WidgetTester tester, List<List<int>> answers) {
      var read = 0;

      return _open(
        tester,
        'decision',
        at: const {'decision': '4', 'tab': 'versions'},
        answers: {'$_at/decisions/4': (Asked _) async => of(answers[read++])},
      );
    }

    testWidgets('are compared as the page was last read, the two newest first', (tester) async {
      final screen = await open(tester, const [
        [1],
        [2, 1],
        [3, 2, 1],
      ]);
      const differences = '$_at/decisions/4/differences';
      expect(screen.says('Two versions beside one another'), isFalse);

      await screen.readAgain();
      expect(screen.says('Two versions beside one another'), isTrue);
      expect(screen.lastQuery(differences), {'from': '1', 'to': '2'});

      await screen.readAgain();
      expect(screen.lastQuery(differences), {'from': '2', 'to': '3'});
    });

    testWidgets('keep what somebody chose to compare when the page is read again', (tester) async {
      final screen = await open(tester, const [
        [3, 2, 1],
        [4, 3, 2, 1],
      ]);
      const differences = '$_at/decisions/4/differences';
      await tester.tap(find.byKey(const ValueKey('from')));
      await screen.settle();
      await tester.tap(find.textContaining(RegExp('^Version .*1')).last);
      await screen.settle();
      expect(screen.lastQuery(differences), {'from': '1', 'to': '3'});

      await screen.readAgain();
      expect(screen.lastQuery(differences), {'from': '1', 'to': '4'});
    });
  });

  testWidgets('a goal that an option serves since the page was read again has its name', (
    tester,
  ) async {
    final written = mapOf(_data('decisions-4')['version']);
    var read = 0;
    final screen = await _open(
      tester,
      'decision',
      at: const {'decision': '4'},
      answers: {
        '$_at/decisions/4': (Asked _) async => read++ > 0
            ? centerAnswer('decisions-4')
            : _but('decisions-4', {
                'version': {
                  ...written,
                  'options': [
                    for (final one in rowsOf(written['options'])) {...one, 'serves': null},
                  ],
                },
              }),
      },
    );
    await _unfoldOptions(tester);
    expect(screen.says('More shops'), isFalse);

    await screen.readAgain();
    await _unfoldOptions(tester);
    expect(screen.says('More shops'), isTrue);
    expect(screen.says('A goal of the company'), isFalse);
  });

  group('the meetings', () {
    testWidgets('are narrowed by where they stand, from a link and from the list', (tester) async {
      final screen = await _open(tester, 'warRoom', at: const {'state': 'failed'});

      expect(screen.lastQuery('$_at/board-sessions'), {'state': 'failed', 'page': '1'});
      expect(screen.narrowedTo('Meeting'), 'Could not be held');

      final list = tester.widget<CenterList>(find.byType(CenterList));
      expect(
        [for (final one in list.filters.single.choices) one.$1],
        ['asked', 'sitting', 'heard', 'failed'],
      );
    });

    testWidgets('say who called each', (tester) async {
      final screen = await _open(tester, 'warRoom');

      expect(
        screen.lines.any((line) => line.contains('Called: ') && line.contains('Noura Al Salem')),
        isTrue,
      );
    });

    testWidgets('say why each was called', (tester) async {
      final screen = await _open(tester, 'warRoom');

      expect(screen.says('Why it was called: Somebody called it'), isTrue);
    });
  });

  group('a meeting', () {
    testWidgets('says what it came to, how far that is known and what is in the way', (
      tester,
    ) async {
      final screen = await _open(tester, 'boardSession', at: const {'session': '1'});

      expect(screen.says('It recommends: A shop in the north'), isTrue);
      expect(screen.says('68.5'), isTrue);
      await screen.tap('In words');
      await screen.tap('Was it useful?');
      expect(screen.says('Written by'), isTrue);
      // It is written in this language already.
      expect(screen.offers('Write it in English as well'), isFalse);
      expect(screen.offers('Change your mark'), isTrue);
    });

    testWidgets('does not say that nobody disagrees while some voices are withheld', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1', 'tab': 'voices'},
        answers: {
          '$_at/board-sessions/1': _but('board-sessions-one-blind', {
            'voices_withheld': true,
            'do_they_disagree': null,
          }),
        },
      );

      expect(screen.says('None speaks against the option of another'), isFalse);
      expect(screen.says('whether they agree cannot be told'), isTrue);
      expect(screen.says('It rests on something you may not see.'), isTrue);
    });

    testWidgets('that is withheld is not told as one that came to nothing', (tester) async {
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1'},
        answers: {'$_at/board-sessions/1': centerAnswer('board-sessions-one-blind')},
      );

      expect(screen.says('The answer rests on something you may not see.'), isTrue);
      expect(screen.says('There is no answer.'), isFalse);
      expect(screen.offers('Say what you think of it'), isFalse);
    });

    testWidgets('says that some of what the audit found is withheld', (tester) async {
      final result = _data('board-sessions-one')['result'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1', 'tab': 'open'},
        answers: {
          '$_at/board-sessions/1': _but('board-sessions-one', {
            'result': {
              ...result,
              'gaps': <Object>[],
              'checks': <Object>[],
              'checks_withheld': true,
            },
          }),
        },
      );

      expect(find.byType(RegionNotes), findsOneWidget);
      expect(screen.says('Nothing of the options is unknown.'), isTrue);
    });

    for (final (id, state) in const [('5', 'waits'), ('6', 'failed')]) {
      for (final tab in const ['answer', 'voices', 'facts', 'open']) {
        testWidgets('that $state shows its question and no part of an answer, $tab', (
          tester,
        ) async {
          final screen = await _open(tester, 'boardSession', at: {'session': id, 'tab': tab});

          expect(find.byType(VoicesPanel), findsNothing);
          expect(find.byType(OpenPoints), findsNothing);
          expect(find.byType(DecisionContent), findsOneWidget);
          expect(screen.says('Nothing lay before it.'), isFalse);
          expect(screen.says('There is no answer.'), isFalse);
        });
      }
    }

    testWidgets('opens at the part a link named once it was heard', (tester) async {
      var read = 0;
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1', 'tab': 'facts'},
        answers: {
          '$_at/board-sessions/1': (Asked _) async =>
              centerAnswer(read++ == 0 ? 'board-sessions-5' : 'board-sessions-one'),
        },
      );
      expect(screen.says('What lay before the board'), isFalse);

      await screen.readAgain();
      expect(screen.says('What lay before the board'), isTrue);
      expect(find.byType(StandingChip), findsWidgets);
      expect(find.byType(DecisionContent), findsNothing);
    });

    testWidgets('that failed says that nothing was concluded', (tester) async {
      final screen = await _open(tester, 'boardSession', at: const {'session': '6'});

      expect(screen.says('Nothing was concluded.'), isTrue);
    });

    testWidgets('keeps one mark a person, with its reason', (tester) async {
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1'},
        answers: {
          'PUT $_at/board-sessions/1/mark': const {'data': <String, Object>{}},
        },
      );
      await screen.tap('Was it useful?');
      await screen.tap('Change your mark');
      await screen.tap('It was');
      await screen.tap('Wrong');
      await screen.tap('Change your mark');

      expect(screen.sent, ['PUT $_at/board-sessions/1/mark']);
      expect(screen.lastBody, containsPair('mark', 'wrong'));
    });

    testWidgets('gives a gap to somebody with its own words as the title', (tester) async {
      final screen = await _open(
        tester,
        'boardSession',
        at: const {'session': '1', 'tab': 'open'},
        answers: {
          'POST $_at/board-sessions/1/tasks': const {'data': <String, Object>{}},
        },
      );
      await screen.tap('Give it to somebody');
      await screen.tap('Give it out');

      expect(screen.sent, ['POST $_at/board-sessions/1/tasks']);
      expect(
        (screen.lastBody! as Map)['title'],
        anyOf('What it earns cannot be told from what is there.', isNotEmpty),
      );
    });
  });

  group('accountability', () {
    testWidgets('says that one figure after a decision is no proof', (tester) async {
      final screen = await _open(tester, 'accountability');

      expect(screen.says('Do we take the second supplier for packaging?'), isTrue);
      expect(screen.says('In one of these no other decision fell into the same days.'), isTrue);
      expect(
        screen.says((_data('accountability')['is_no_proof'] as Map)['text'] as String),
        isTrue,
      );
    });

    for (final locale in const ['en', 'ar']) {
      testWidgets('what came of a decision rises with the reading, $locale', (tester) async {
        await _open(tester, 'accountability', locale: locale);
        final scales = find.byType(OutcomeLane);
        expect(scales, findsWidgets);
        // The ring of what was expected comes first, the ball of what it came to after it, as the sum is read.
        var compared = 0;
        for (final element in scales.evaluate()) {
          final lane = element.widget as OutcomeLane;
          final expected = num.tryParse('${lane.one['expected']}');
          final came = num.tryParse('${mapOf(mapOf(lane.one)['after'])['value']}');
          if (expected == null || came == null || expected == came) continue;
          final ball = find.descendant(of: find.byWidget(lane), matching: find.byType(PointLight));
          final isAtTheRight = tester.getCenter(ball).dx > tester.getCenter(find.byWidget(lane)).dx;
          expect(isAtTheRight, (came > expected) == (locale == 'en'));
          compared++;
        }
        expect(compared, isPositive);
      });
    }

    testWidgets('an outcome of a question that is not theirs leads nowhere', (tester) async {
      final decisions = _data('accountability')['decisions'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'accountability',
        answers: {
          '$_at/accountability': _but('accountability', {
            'lessons': <Object>[],
            'decisions': {
              ...decisions,
              'not_measured_yet': <Object>[],
              'outcomes': [
                for (final one in (decisions['outcomes'] as List).cast<Map<String, dynamic>>())
                  {...one, 'decision': null},
              ],
            },
          }),
        },
      );
      await screen.tap('Not open to you');

      expect(screen.timesRead('$_at/decisions/4'), 0);
      expect(screen.says('No lesson is written down.'), isTrue);
    });

    testWidgets('a kind is told as less sure only with a reason, and a lesson is approved once', (
      tester,
    ) async {
      var isDecided = false;
      final screen = await _open(
        tester,
        'accountability',
        answers: {
          // What was decided no longer waits, and the next steps up.
          '$_at/accountability': (Asked _) async => isDecided
              ? _but('accountability', {'calibrations': <Object>[]})
              : centerAnswer('accountability'),
          'PUT $_at/calibrations/1': (Asked _) async {
            isDecided = true;

            return const {'data': <String, Object>{}};
          },
          'PUT $_at/lessons/1': const {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Waits for a word of yours'), isTrue);
      await screen.tap('Tell them as less sure');
      await screen.tap('Tell them as less sure');
      expect(screen.sent, isEmpty);
      await screen.enter('Note', 'Three were wrong');
      await screen.tap('Tell them as less sure');
      expect(screen.sent, ['PUT $_at/calibrations/1']);
      expect(screen.lastBody, {'note': 'Three were wrong', 'is_taken': true});

      await screen.tap('Approve');
      await screen.tap('Approve');
      expect(screen.sent.last, 'PUT $_at/lessons/1');
      expect(screen.lastBody, containsPair('state', 'approved'));
      expect(screen.sent, hasLength(2));
    });

    testWidgets('a lesson that is told is taken out of use with a word about it', (tester) async {
      final told = centerAnswer('accountability');
      final data = (told['data'] as Map).cast<String, dynamic>();
      final lessons = (data['lessons'] as List).cast<Map<String, dynamic>>();
      final screen = await _open(
        tester,
        'accountability',
        answers: {
          '$_at/accountability': _but('accountability', {
            'lessons': [
              {...lessons.first, 'state': 'approved', 'text': 'Ask for the numbers first'},
            ],
          }),
          'PUT $_at/lessons/${lessons.first['id']}': const {'data': <String, Object>{}},
        },
      );
      if (!screen.offers('Retire')) await screen.tap('Ask for the numbers first');
      await screen.tap('Retire');
      expect(screen.sent, isEmpty);
      await screen.enter('Note', 'It held for one season');
      await screen.tap('Retire');
      expect(screen.sent, ['PUT $_at/lessons/${lessons.first['id']}']);
      expect(screen.lastBody, {'state': 'retired', 'note': 'It held for one season'});
    });
  });

  testWidgets('what the research found is a file only for who may take data out', (tester) async {
    final screen = await _open(
      tester,
      'research',
      answers: {
        '$_at/research': centerAnswer('research'),
        '$_at/research/runs': centerAnswer('research-runs'),
        '$_at/research/searches': centerAnswer('research-searches'),
      },
    );
    expect(screen.offers('Findings as a file'), isTrue);
    await screen.tap('Findings as a file');
    await screen.tap('Make the file');
    // It is about some days, and nobody named them.
    expect(screen.sent, isEmpty);
  });

  testWidgets('an answer that comes after another company was chosen is dropped', (tester) async {
    final late = Completer<Object>();
    final screen = await _open(
      tester,
      'accountability',
      answers: {
        '$_at/accountability': (Asked _) => late.future,
        '/strategy/companies/2/accountability': _but('accountability', {
          'lessons': <Object>[],
          'decisions': {
            ..._data('accountability')['decisions'] as Map<String, dynamic>,
            'outcomes': <Object>[],
          },
        }),
      },
    );
    await screen.tap('First Trading');
    await screen.tap('Second Retail');
    expect(screen.says('No outcome is measured yet.'), isTrue);

    late.complete(centerAnswer('accountability'));
    await screen.settle();
    expect(screen.says('No outcome is measured yet.'), isTrue);
    expect(screen.says('Do we take the second supplier for packaging?'), isFalse);
  });

  testWidgets('the repository asks and answers as the server does', (tester) async {
    late StrategyDesk desk;
    final done = <String, Object>{'data': <String, Object>{}};
    final screen = await openStrategy(
      tester,
      pages: _pages,
      permissions: _all,
      page: (auth, filters) => StrategyPage(
        page: 'strategy.decisions',
        auth: auth,
        filters: filters,
        regions: (context, subject) {
          desk = subject.desk;

          return const [Text('Here')];
        },
      ),
      answers: {
        ..._answers(),
        for (final act in const [
          'POST $_at/requests/1/refuse',
          'POST $_at/requests/1/withdraw',
          'PATCH $_at/decisions/1',
          'PUT $_at/decisions/1/version',
          'POST $_at/decisions/1/defer',
          'POST $_at/decisions/1/outcome',
          'POST $_at/decisions/1/lessons',
          'POST $_at/decisions/1/tasks',
          'DELETE $_at/board-sessions/1/mark',
          'POST $_at/board-sessions/1/words',
          'POST $_at/look/finds/9/take',
        ])
          act: done,
        'POST $_at/research-report': const {
          'data': {
            'id': 4,
            'download_url': '/api/v1/exports/download/ab',
            'some_are_withheld': true,
          },
        },
      },
    );
    final board = BoardRepository(desk);
    Object? last() => screen.lastBody;

    await tester.runAsync(() async {
      expect((await board.inbox({'severity': 'high'}, 2))['meta'], isMap);
      expect(screen.lastQuery('$_at/inbox'), {'whose': 'all', 'severity': 'high', 'page': '2'});
      expect((await board.inbox({'whose': 'mine'}, 1))['data'], isList);
      expect(screen.lastQuery('$_at/inbox')['whose'], 'mine');
      expect((await board.request(1))['digest'], hasLength(64));
      expect((await board.decision(1))['version'], isMap);
      expect((await board.session(1))['voices'], hasLength(8));
      expect((await board.accountability())['decisions'], isMap);
      expect((await board.people()).first.keys, containsAll(['id', 'name']));
      expect((await board.material())['measures'], isNotEmpty);
      expect((await board.changes(1))['is_the_same'], isTrue);
      expect((await board.evidence(1)).keys, containsAll(['rows', 'withheld']));
      expect((await board.differences(1, from: '1', to: '2'))['differences'], isList);

      await board.answerRequest(1, 'refuse', digest: 'd', said: {'note': 'Too dear'});
      expect(last(), {'note': 'Too dear', 'seen_digest': 'd'});
      await board.withdrawRequest(1, const {});
      await board.answer({'address': 'api/v1/strategy/companies/7/look/finds/9/take'});
      // The company is the one that is read, whatever an address says.
      expect(screen.sent.last, 'POST $_at/look/finds/9/take');
      await board.change(1, const {'severity': 'high'});
      await board.write(1, 7, const {'chosen': 'b'});
      expect(last(), {'chosen': 'b', 'revision': 7});
      await board.turn(1, 'defer', const {'until': '2027-05-01', 'note': 'Later'});
      await board.tellOutcome(1);
      await board.writeLesson(1, const {'text': 'Ask twice', 'language': 'en'});
      await board.giveWork(1, const {'title': 'Ask'});
      await board.takeJudgingBack(1);
      await board.putIntoWords(1, voice: null, language: 'ar');
      expect(last(), {'voice': null, 'language': 'ar'});
      expect((await board.report(const {}))['some_are_withheld'], isTrue);
    });
    expect(screen.sent.first, 'POST $_at/requests/1/refuse');
    expect(screen.sent, hasLength(12));
  });

  group('what the pages work out themselves', () {
    test('weights are shares of a hundred, and none where none counts', () {
      expect(sharesOf({'money': '3', 'law': '1'}), {'money': 75, 'law': 25});
      expect(sharesOf({'money': 0}), {'money': null});
    });

    test('a question stands where its state says, and nowhere where it was closed undone', () {
      expect(placeInLife({'state': 'closed', 'began_on': null}), isNull);
      expect(placeInLife({'state': 'rejected'}), (at: 2, isStopped: true));
      expect(placeInLife({'state': 'deferred'}), isNull);
      expect(placeInLife({'state': 'approved'}), (at: 3, isStopped: false));
    });

    test('nothing is written while the board sits', () {
      expect(mayBeWritten({'state': 'draft', 'sessions': <Object>[]}), isTrue);
      expect(
        mayBeWritten({
          'state': 'under_review',
          'sessions': [
            {'state': 'asked'},
          ],
        }),
        isFalse,
      );
    });
  });
}
