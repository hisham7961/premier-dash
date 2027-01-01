import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/compliance_pieces.dart' show LinkLine;
import 'package:premier_dashboard/ui/screens/strategy/office/tower_in_short.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/7/office';
const _pages = {
  'strategy.tower': 'open',
  'strategy.briefing': 'open',
  'strategy.office': 'open',
  'strategy.briefings': 'open',
  'strategy.brief': 'open',
  'strategy.incidents': 'open',
  'strategy.incident': 'open',
  'assistant': 'open',
  'exports': 'open',
  'notifications': 'open',
};
const _all = [
  'strategy.view',
  'strategy.prepare',
  'strategy.use_ai',
  'strategy.export',
  'reports.export',
  'strategy.view_portfolio',
  'reports.view_combined',
  'ai.use',
];

/// An answer of the server with parts of it put in another state.
Json _answer(String name, [void Function(Json data)? change]) {
  final answer = jsonDecode(jsonEncode(centerAnswer(name))) as Json;
  change?.call(answer['data'] as Json);

  return answer;
}

Json _whole() => _answer('office-briefs-one');

Map<String, Object> _answers() => {
  '$_at/tower': centerAnswer('office-tower'),
  '/strategy/group/office/tower': centerAnswer('group-office-tower'),
  '$_at/today': centerAnswer('office-today'),
  '$_at/briefs': centerAnswer('office-briefs'),
  '$_at/briefs/9': _whole(),
  '$_at/people': centerAnswer('office-people'),
  '$_at/settings': centerAnswer('office-settings'),
  '$_at/sent': centerAnswer('office-sent'),
  '$_at/meetings': centerAnswer('office-meetings'),
  '$_at/meetings/3': centerAnswer('office-meetings-one'),
  '/ai/status': {
    'data': {'ready': true, 'blockers': <String>[]},
  },
  '/ai/capabilities': {
    'data': {
      'voice': {'input': true, 'output': false, 'max_bytes': 100, 'max_seconds': 60},
      'ask_about': {
        'kinds': ['strategy_company'],
        'intents': {
          'strategy_company': ['risks'],
        },
        'labels': {'risks': 'What are the risks?'},
        'nouns': <String, dynamic>{},
      },
    },
  },
};

Future<LegalScreen> _open(
  WidgetTester tester,
  String page, {
  Map<String, String> at = const {},
  Map<String, Object> answers = const {},
  List<String> permissions = _all,
  List<int> group = const [7],
  String locale = 'en',
  Size size = const Size(390, 12000),
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) => openStrategy(
  tester,
  page: (auth, filters) {
    filters.strategy.remember(mapOf(centerAnswer('center-companies')['data']));
    if (group.length > 1) filters.strategy.chooseGroup(group);
    if (group.length == 1) filters.strategy.chooseCompany(group.single);

    return strategyModule(page)!.opens(auth, filters, at);
  },
  companies: centerAnswer('center-companies'),
  pages: _pages,
  permissions: permissions,
  answers: {..._answers(), ...answers},
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
);

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

/// An answer of the assistant, in this conversation of the reader's.
Json _spoken(int conversation, String words) => {
  'data': {
    'conversation': {'id': conversation, 'title': 'Prices', 'message_count': 2},
    'question': {'id': 1, 'role': 'user', 'state': 'answered', 'content': 'Why?'},
    'message': {
      'id': 2,
      'role': 'assistant',
      'state': 'answered',
      'content': words,
      'blocks': [
        {'type': 'paragraph', 'text': words},
      ],
    },
  },
};

const _refused = (
  422,
  {
    'message': 'Refused',
    'problems': ['already_taken'],
    'details': [
      {'code': 'already_taken', 'en': 'Somebody was quicker.', 'ar': 'سبقك أحد.'},
    ],
  },
);

/// Opens a field that offers a list, and takes one of it.
Future<void> _choose(LegalScreen screen, String field, String one) async {
  await screen.tap(field);
  await screen.tap(one);
}

void main() {
  testWidgets('every page reads from right to left, narrow, with large text and in the dark', (
    tester,
  ) async {
    for (final (page, at, group) in const [
      ('strategy.tower', <String, String>{}, [7]),
      ('strategy.tower', <String, String>{}, [7, 9]),
      ('strategy.briefing', <String, String>{}, [7]),
      ('strategy.briefing', {'show': 'settings'}, [7]),
      ('strategy.briefings', <String, String>{}, [7]),
      ('strategy.brief', {'brief': '9'}, [7]),
      ('strategy.office', <String, String>{}, [7]),
    ]) {
      final screen = await _open(
        tester,
        page,
        at: at,
        group: group,
        locale: 'ar',
        size: const Size(320, 30000),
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

  // ─── The control tower ───

  testWidgets('the tower tells what presses first and names what is not known without a nought', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.tower');

    expect(screen.asked.last.query, {'days': '30'});
    expect(screen.says('One part could not be asked'), isTrue);
    expect(screen.lines, contains('to act on, of 14'));
    // On a pile of its own, by its name, with its reason and the question it would answer.
    expect(screen.says('Strategic health'), isFalse);
    await screen.tap('Not known');
    expect(screen.lines, contains('Strategic health'));
    expect(screen.says('What happens inside the company?'), isTrue);
    final all = await _open(
      tester,
      'strategy.tower',
      answers: {
        '$_at/tower': _answer('office-tower', (tower) {
          for (final question in rowsOf(tower['questions'])) {
            question['cards'] = [
              for (final card in rowsOf(question['cards']))
                if (card['state'] == 'unknown') {...card, 'count': 0},
            ];
          }
          tower['lines'] = <Json>[];
        }),
      },
    );
    expect(all.lines, contains('Strategic health'));
    expect(all.lines, isNot(contains('0')));
    expect(all.says('There is no line to show yet'), isTrue);
  });

  testWidgets('a list that does not hold all that waits says so, in both languages', (
    tester,
  ) async {
    Json waits(int count, {required bool hasMore}) => _answer('office-tower', (tower) {
      tower['waiting'] = {
        ...mapOf(tower['waiting']),
        'count': count,
        'has_more': hasMore,
        'parts_that_could_not_say': 0,
      };
    });

    final many = await _open(
      tester,
      'strategy.tower',
      answers: {'$_at/tower': waits(240, hasMore: true)},
    );
    expect(many.says('More than 240 matters wait'), isTrue);

    final whole = await _open(
      tester,
      'strategy.tower',
      answers: {'$_at/tower': waits(240, hasMore: false)},
    );
    expect(whole.says('240 matters wait'), isTrue);
    expect(whole.says('More than'), isFalse);

    // Also where no more than the card holds were counted.
    final arabic = await _open(
      tester,
      'strategy.tower',
      locale: 'ar',
      answers: {'$_at/tower': waits(3, hasMore: true)},
    );
    expect(arabic.says('أمور، والمعروض هو الأكثر إلحاحاً'), isTrue);
    expect(arabic.says('ينتظر أكثر من'), isTrue);

    // With nothing to show it is no list of nothing, and no number is told.
    final empty = waits(0, hasMore: true);
    mapOf(mapOf(empty['data'])['waiting'])['first'] = <Json>[];
    final none = await _open(tester, 'strategy.tower', answers: {'$_at/tower': empty});
    expect(none.says('More waits than could be gathered here.'), isTrue);
    expect(none.says('Nothing waits for you.'), isFalse);
    expect(none.says('More than'), isFalse);
  });

  testWidgets('the tower is worked out again by hand only, and over the days chosen', (
    tester,
  ) async {
    final screen = await _open(tester, 'strategy.tower');

    await screen.tap('90 days');
    expect(screen.asked.last.query, {'days': '90'});
    await screen.tap('Work it out again');
    expect(screen.asked.last.query, {'days': '90', 'again': '1'});
    final before = screen.asked.length;
    await screen.tap('7 days');
    expect(screen.asked.length, before + 1);
    expect(screen.asked.last.query, {'days': '7'});
  });

  testWidgets('a card opens its page only where its reader may open that page', (tester) async {
    Finder card() => find.ancestor(of: find.text('Incidents'), matching: find.byType(InkWell));
    await _open(tester, 'strategy.tower');
    expect(card(), findsOneWidget);
    // Nothing of competitors is open to them.
    expect(
      find.ancestor(of: find.text('Competitors'), matching: find.byType(InkWell)),
      findsNothing,
    );
  });

  testWidgets(
    'several companies stand beside one another and one that failed is not told as calm',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.tower',
        group: [7, 9],
        size: const Size(1400, 6000),
        answers: {
          '/strategy/group/office/tower': _answer('group-office-tower', (data) {
            final second = (data['companies'] as List)[1] as Json;
            second
              ..['state'] = 'failed'
              ..['cards'] = <Json>[];
          }),
        },
      );

      expect(screen.asked.last.query['entities'], '7,9');
      expect(screen.says('This company could not be asked.'), isTrue);
      expect(screen.says('Nothing to report under this question.'), isFalse);
      expect(screen.says('Left out'), isTrue);
      expect(screen.says('Desert Rose Cafes'), isTrue);

      await screen.tap('What could happen?');
      expect(screen.lines, contains('Incidents'));
    },
  );

  testWidgets(
    'a card of one of several companies leads to its page, where the reader may open it',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.tower',
        group: [7, 9],
        size: const Size(1400, 6000),
        answers: {
          '/strategy/companies/7/guard/incidents': 403,
          '/strategy/companies/9/guard/incidents': 403,
        },
      );
      Finder pressed(String words) => find.ancestor(
        of: find.text(words, findRichText: true),
        matching: find.byWidgetPredicate((one) => one is LinkLine),
      );
      await screen.tap('What happens outside it?');
      expect(pressed('Our shop answers slowly on phones.'), findsNothing);
      await screen.tap('What could happen?');
      expect(pressed('The gravest: critical.'), findsNWidgets(2));
      await screen.tap('The gravest: critical.');
      expect(screen.asked.last.path, startsWith('/strategy/companies/9/'));
    },
  );

  testWidgets('more companies are read by the page', (tester) async {
    Object answer(Asked asked) {
      final page = asked.query['page'] ?? '1';
      final whole = _answer('group-office-tower');
      final data = mapOf(whole['data']);
      data['companies'] = [rowsOf(data['companies'])[int.parse(page) - 1]];
      whole['meta'] = {'total': 2, 'current_page': int.parse(page), 'per_page': 1, 'last_page': 2};

      return whole;
    }

    final screen = await _open(
      tester,
      'strategy.tower',
      group: [7, 9],
      size: const Size(1400, 6000),
      answers: {'/strategy/group/office/tower': answer},
    );
    final before = screen.times('Quiet Studio');
    await screen.tap('Load more');
    expect(screen.asked.last.query['page'], '2');
    // On its lane, among the names one steps to, and over its answers.
    expect(screen.times('Quiet Studio'), before + 3);
    expect(screen.lines, isNot(contains('Load more')));
  });

  // ─── The briefing of today, and one brief ───

  testWidgets(
    'a brief says what was told, what did not change, what is closed and what is not known',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.brief',
        at: {'brief': '9'},
        answers: {
          '$_at/briefs/9': _answer('office-briefs-one', (brief) {
            // Something was told of it, and none of it is open to this reader.
            rowsOf(brief['sections']).firstWhere((one) => one['section'] == 'rivals')
              ..['facts'] = <Json>[]
              ..['some_are_withheld'] = true;
          }),
        },
      );

      for (final words in [
        'What is not known',
        'Looked at, and nothing changed',
        'Not open to you',
        'Part of this is not open to you.',
        'A newer edition is there',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
      final closed = screen.lines.indexOf('Not open to you');
      expect(screen.lines.sublist(closed).join('\n'), contains('Competitors'));
      expect(
        screen.says('4 points are not known: 2 Dec 2026, 3 Dec 2026, 4 Dec 2026 and 1 more.'),
        isTrue,
      );

      // What could not be said is a line that counts it, and opens on its names.
      await screen.tap('What is not known');
      expect(screen.says('Could not say anything of these days'), isTrue);
      await screen.tap('What it was written from');
      expect(screen.says('Last read'), isTrue);
    },
  );

  testWidgets('a brief is taken on once and by nobody who sees it is taken', (tester) async {
    final screen = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      answers: {'POST $_at/briefs/9/acknowledge': _refused},
    );

    await screen.tap('Take it on');
    expect(_sent(screen), hasLength(1));
    // Somebody was quicker: the reason is told, and the page is read again.
    expect(screen.says('Somebody was quicker.'), isTrue);

    final taken = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      answers: {
        '$_at/briefs/9': _answer('office-briefs-one', (brief) {
          brief['marks'] = {
            'acknowledged_at': '2026-12-22T05:10:00+00:00',
            'acknowledged_by': 'Hamad Al-Mutairi',
            'is_mine': false,
          };
        }),
      },
    );
    expect(taken.lines, isNot(contains('Take it on')));
    expect(taken.says('Hamad Al-Mutairi took it on'), isTrue);
  });

  testWidgets('somebody who may only read is offered neither work, words nor a file', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      permissions: ['strategy.view'],
    );

    expect(screen.lines, contains('Take it on'));
    for (final words in ['Actions', 'Follow up', 'Put it into words', 'As PDF']) {
      expect(screen.lines, isNot(contains(words)));
    }
  });

  testWidgets('a point of a brief becomes a question for a decision, or work for somebody', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      answers: {
        'POST $_at/briefs/9/decisions': {'data': <String, dynamic>{}},
        'POST $_at/briefs/9/tasks': {'data': <String, dynamic>{}},
      },
    );
    final section = rowsOf(mapOf(_whole()['data'])['sections'])
        .lastWhere((one) => rowsOf(one['facts']).isNotEmpty);
    final fact = rowsOf(section['facts']).last;

    // A part of the brief opens on its points, and a point on what can be made of it.
    await screen.tap('${mapOf(section['title'])['text']}');
    await screen.tap('${mapOf(fact['said'])['text']}');
    await screen.tap('Follow up');
    await _choose(screen, 'What should come of it?', 'A question for a decision');
    await _choose(screen, 'What kind of decision', 'Investment');
    expect(screen.lines, isNot(contains('What has to be decided')));
    await screen.tap('Send it on');
    expect(_sent(screen).single.path, '$_at/briefs/9/decisions');
    expect(_sent(screen).single.body, {'kind': 'investment', 'fact': fact['key']});

    await screen.tap('Follow up');
    await _choose(screen, 'What should come of it?', 'A task');
    await screen.enter('What has to be done', 'Call them');
    await _choose(screen, 'For whom', 'Hamad Al-Mutairi');
    await screen.tap('Send it on');
    expect(_sent(screen).last.path, '$_at/briefs/9/tasks');
    expect(_sent(screen).last.body, {
      'title': 'Call them',
      'detail': mapOf(fact['said'])['text'],
      'for': 4,
    });
  });

  testWidgets('of a brief with one point a question is asked in words of one\u2019s own as well', (
    tester,
  ) async {
    final brief = _whole();
    final data = mapOf(brief['data']);
    final section = rowsOf(data['sections']).firstWhere((one) => rowsOf(one['facts']).isNotEmpty);
    data['sections'] = [
      {
        ...section,
        'facts': [
          {...rowsOf(section['facts']).first, 'figure': null},
        ],
      },
    ];
    final screen = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      answers: {
        '$_at/briefs/9': brief,
        'POST $_at/briefs/9/decisions': {'data': <String, dynamic>{}},
      },
    );

    await tester.tap(find.byTooltip('Actions'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Follow up').last);
    await tester.pumpAndSettle();
    await _choose(screen, 'What should come of it?', 'A question for a decision');
    await screen.enter('What has to be decided', 'Do we call them first?');
    await _choose(screen, 'What kind of decision', 'Investment');
    await screen.tap('Send it on');
    expect(_sent(screen).single.path, '$_at/briefs/9/decisions');
    expect(_sent(screen).single.body, {'kind': 'investment', 'question': 'Do we call them first?'});
  });

  testWidgets('words of a model say who wrote them, and why there are none', (tester) async {
    final screen = await _open(
      tester,
      'strategy.brief',
      at: {'brief': '9'},
      answers: {
        'POST $_at/briefs/9/words': {
          'data': {
            'text': 'Sales fell.',
            'language': 'en',
            'written_at': '2026-12-22T05:12:00+00:00',
          },
        },
      },
    );
    await screen.tap('Actions');
    await screen.tap('Put it into words');
    expect(_sent(screen).single.body, {'language': 'en'});
    expect(screen.lines, contains('Sales fell.'));
    expect(screen.says('Written by a model from this brief'), isTrue);
  });

  testWidgets('the day without a brief says so, and one is written while the page waits', (
    tester,
  ) async {
    var looks = 0;
    var isThere = false;
    final screen = await _open(
      tester,
      'strategy.briefing',
      answers: {
        '$_at/today': (Asked _) => _answer('office-today', (today) {
          if (!isThere) today['brief'] = null;
        }),
        'POST $_at/briefs': {
          'data': {'kind': 'daily', 'slot': '2026-12-20_2026-12-20'},
        },
        '$_at/briefs': (Asked asked) {
          expect(asked.query['slot'], '2026-12-20_2026-12-20');
          looks += 1;
          isThere = looks > 2;

          return {
            'data': [
              if (isThere) {'id': 15, 'link': '/strategy/briefings/15?entity=7'},
            ],
            'meta': {'total': 0, 'asked': isThere ? null : 'waiting'},
          };
        },
      },
    );
    expect(screen.says('No daily brief has been written yet'), isTrue);

    await screen.tap('Have one written');
    await screen.tap('Daily');
    expect(_sent(screen).single.body, {'kind': 'daily'});
    // One that is on its way is not asked for again.
    expect(screen.lines, isNot(contains('Have one written')));
    for (var i = 0; i < 3; i++) {
      await tester.pump(const Duration(seconds: 3));
      await screen.settle();
    }
    expect(looks, 3);
    expect(screen.says('Daily brief, 20 December 2026'), isTrue);
  });

  testWidgets('nothing is asked about a brief that is being written while the app is away', (
    tester,
  ) async {
    var looks = 0;
    final screen = await _open(
      tester,
      'strategy.briefings',
      answers: {
        'POST $_at/briefs': {
          'data': {'kind': 'weekly', 'slot': 'w'},
        },
        '$_at/briefs': (Asked asked) {
          if (asked.query['slot'] == null) return centerAnswer('office-briefs');
          looks += 1;

          return {
            'data': <Json>[],
            'meta': {'asked': looks > 1 ? 'failed' : 'waiting'},
          };
        },
      },
    );
    await screen.tap('Have one written');
    await screen.tap('Weekly');
    expect(looks, 1);

    const away = [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused];
    away.forEach(tester.binding.handleAppLifecycleStateChanged);
    await tester.pump(const Duration(seconds: 30));
    expect(looks, 1);

    [
      ...away.reversed.skip(1),
      AppLifecycleState.resumed,
    ].forEach(tester.binding.handleAppLifecycleStateChanged);
    await tester.pump(const Duration(seconds: 3));
    await screen.settle();
    expect(looks, 2);
  });

  testWidgets('a brief that could not be written is told as that', (tester) async {
    final screen = await _open(
      tester,
      'strategy.briefings',
      answers: {
        'POST $_at/briefs': {
          'data': {'kind': 'weekly', 'slot': 'w'},
        },
        '$_at/briefs': (Asked asked) => asked.query['slot'] == null
            ? centerAnswer('office-briefs')
            : {
                'data': <Json>[],
                'meta': {'asked': 'failed'},
              },
      },
    );
    await screen.tap('Have one written');
    await screen.tap('Weekly');
    expect(screen.says('The brief could not be written.'), isTrue);
    expect(screen.lines, contains('Have one written'));
  });

  testWidgets('that nothing is critical is told beside how the last look ended', (tester) async {
    final screen = await _open(
      tester,
      'strategy.briefing',
      answers: {
        '$_at/today': _answer('office-today', (today) {
          today
            ..['grave'] = <Json>[]
            ..['looked'] = {
              'state': 'partly',
              'at': '2026-12-22T05:10:00+00:00',
              'said': {'key': 'k', 'text': 'Two parts could not be asked.', 'text_ar': 'جزءان'},
            };
        }),
      },
    );
    expect(screen.lines, contains('Critical in the last two days: Two parts could not be asked.'));
    await screen.tap('Critical in the last two days: Two parts could not be asked.');
    expect(screen.lines, contains('Last looked 22 Dec 2026, 08:10'));
  });

  testWidgets(
    'points that are left out are counted, and a meeting names lines and books with gaps',
    (tester) async {
      final brief = await _open(
        tester,
        'strategy.brief',
        at: {'brief': '9'},
        answers: {
          '$_at/briefs/9': _answer('office-briefs-one', (brief) {
            rowsOf(brief['sections']).firstWhere((one) => one['section'] == 'rivals')
              ..['facts'] = <Json>[]
              ..['some_are_withheld'] = true
              ..['more'] = 4;
          }),
        },
      );
      expect(brief.says('4 more points of this part are left out'), isTrue);
      final closed = brief.lines.indexOf('Not open to you');
      expect(brief.lines.sublist(closed), isNot(contains('Competitors')));

      Json said(String words) => {'key': words, 'text': words, 'text_ar': words};
      final meeting = await _open(
        tester,
        'strategy.office',
        answers: {
          '$_at/meetings/3': _answer('office-meetings-one', (one) {
            rowsOf(one['answers']).last['not_known'] = {
              'silent': <Json>[],
              'failed': <Json>[],
              'lines_with_gaps': [said('Net sales')],
              'sources': [
                {'source': 'books', 'name': said('Books'), 'state_said': said('out of date')},
              ],
            };
          }),
        },
      );
      // One question is open at a time, and the last of them says what is missing.
      expect(meeting.says('Books: out of date.'), isFalse);
      await tester.tap(find.byKey(const ValueKey('missing')));
      await meeting.settle();
      expect(meeting.lines, contains('Books: out of date.'));
      expect(meeting.says('not known in the line of: Net sales.'), isTrue);
      expect(meeting.says('does not mean that nothing happened'), isFalse);
    },
  );

  // ─── How somebody is told ───

  testWidgets('a rhythm is turned on and off by itself, and its days are the reader’s', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.briefing',
      at: {'show': 'settings'},
      answers: {'PUT $_at/settings': centerAnswer('office-settings')},
    );

    await screen.tap('Weekly brief');
    expect(_sent(screen).last.body, {
      'rhythms': {
        'weekly': {'is_on': true},
      },
    });

    await tester.tap(find.bySemanticsLabel('Edit: Daily brief'));
    await screen.settle();
    await screen.tap('Sunday');
    await screen.tap('Save');
    expect(_sent(screen).last.body, {
      'rhythms': {
        'daily': {
          'hour': 7,
          'weekdays': [1, 2, 3, 4],
        },
      },
    });

    await tester.tap(find.bySemanticsLabel('Edit: Daily brief'));
    await screen.settle();
    for (final day in ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday']) {
      await screen.tap(day);
    }
    await screen.tap('Save');
    expect(_sent(screen).last.body, {
      'rhythms': {
        'daily': {'is_on': false},
      },
    });
  });

  testWidgets(
    'a stand-in who may no longer see it is told, and what is taken back goes as nothing',
    (tester) async {
      final screen = await _open(
        tester,
        'strategy.briefing',
        at: {'show': 'settings'},
        answers: {
          '$_at/settings': _answer('office-settings', (settings) {
            (settings['stand_in'] as Json)['may_still_see_it'] = false;
          }),
          'PUT $_at/settings': (
            422,
            {
              'message': 'Refused',
              'errors': {
                'answer_within_hours': ['Say after how many hours.'],
              },
            },
          ),
        },
      );
      expect(screen.says('may no longer see'), isTrue);
      expect(screen.says('No push service is connected'), isTrue);

      await screen.tap('Edit');
      await screen.tap('Save');
      final body = mapOf(_sent(screen).single.body);
      expect(body['stand_in_id'], isNull);
      expect(body.containsKey('stand_in_id'), isTrue);
      expect(body['puts_first'], ['guard', 'rivals']);
      expect(body['tells_from'], 'critical');
      expect(body['answer_within_hours'], 4);
      expect(screen.says('Say after how many hours.'), isTrue);
    },
  );

  // ─── The archive ───

  testWidgets(
    'written briefs are narrowed by what nobody took on, and what was sent says its way',
    (tester) async {
      final screen = await _open(tester, 'strategy.briefings', at: {'answered': 'no'});
      // The piece that leads counts them as well, and asks for the first page of each list.
      expect(
        screen.asked.where((one) => one.path == '$_at/briefs' && one.query['answered'] == 'no'),
        hasLength(2),
      );
      // Two grave ones are told apart by what they are about.
      expect(screen.lines, contains('The site with our price list stopped answering.'));

      await screen.tap('What was sent to me');
      expect(screen.asked.last.path, '$_at/sent');
      // Which day a brief is about stands in its row, before it is opened.
      expect(screen.says('It is about 20 December 2026.'), isTrue);
      final way = rowsOf(
        rowsOf(centerAnswer('office-sent')['data'])
            .firstWhere((one) => rowsOf(one['deliveries']).isNotEmpty)['deliveries'],
      ).first;
      expect(way['channel'], isNotNull);
      expect(screen.lines, contains('Choose how I am told'));
    },
  );

  testWidgets('a critical message says in its row whether nobody has answered yet', (tester) async {
    final sent = jsonDecode(jsonEncode(centerAnswer('office-sent'))) as Json;
    final one = rowsOf(sent['data']).first;
    Json told(int id, String title, String titleAr) => {
      ...one,
      'id': id,
      'type': 'strategy_brief_critical',
      'title': title,
      'title_ar': titleAr,
      'body': 'The site stopped answering.',
      'body_ar': 'توقف الموقع عن الاستجابة.',
    };
    sent['data'] = [
      told(2, 'Nobody answered yet: Example', 'لم يستجب أحد بعد: مثال'),
      told(1, 'Something at Example needs you now', 'أمر في مثال يحتاج إليك الآن'),
    ];
    final screen = await _open(tester, 'strategy.briefings', answers: {'$_at/sent': sent});

    await screen.tap('What was sent to me');
    expect(screen.lines.where((one) => one == 'The site stopped answering.'), hasLength(2));
    expect(screen.says('Nobody answered yet: Example'), isTrue);
    expect(screen.says('Something at Example needs you now'), isTrue);
  });

  testWidgets('what is off, not open and not there are told apart', (tester) async {
    for (final (answer, words) in [
      (404, 'This is not here'),
      (403, 'Not permitted'),
      (500, 'Something went wrong'),
    ]) {
      final screen = await _open(
        tester,
        'strategy.brief',
        at: {'brief': '9'},
        answers: {'$_at/briefs/9': answer},
      );
      expect(screen.lines, contains(words));
      expect(screen.lines, isNot(contains('Take it on')));
    }
  });

  // ─── The meeting ───

  testWidgets('a point of the meeting opens what it rests on, and tells what is not open as that', (
    tester,
  ) async {
    const notOpen = 'Part of what it rests on is not open to you.';
    final screen = await _open(tester, 'strategy.office');
    expect(screen.says('Gift boxes now 14.900 KWD'), isFalse);
    await screen.tap('Sales of the shop fell three weeks in a row, 22% below the weeks before.');
    await tester.tap(find.text('What it rests on').first);
    await screen.settle();
    expect(screen.says('Gift boxes now 14.900 KWD'), isTrue);
    expect(screen.says(notOpen), isFalse);

    final part = await _open(
      tester,
      'strategy.office',
      answers: {
        '$_at/meetings/3': _answer('office-meetings-one', (one) {
          final evidence = mapOf(mapOf(one['brief'])['evidence']);
          evidence['rows'] = rowsOf(evidence['rows']).where((row) => row['id'] == 1).toList();
        }),
      },
    );
    await part.tap('Sales of the shop fell three weeks in a row, 22% below the weeks before.');
    await tester.tap(find.text('What it rests on').first);
    await part.settle();
    expect(part.says(notOpen), isTrue);

    final without = await _open(
      tester,
      'strategy.office',
      answers: {
        '$_at/meetings/3': _answer(
          'office-meetings-one',
          (one) => mapOf(one['brief']).remove('evidence'),
        ),
      },
    );
    await without.tap('Sales of the shop fell three weeks in a row, 22% below the weeks before.');
    expect(without.lines, contains('Follow up'));
    expect(without.lines, isNot(contains('What it rests on')));
  });

  testWidgets(
    'the six answers are read one after another, by a press or a stroke, and what waits stays',
    (tester) async {
      final screen = await _open(tester, 'strategy.office');
      expect(screen.lines, contains('Why did performance change?'));
      expect(screen.says('What waits for you'), isTrue);

      await screen.tap('The next question');
      expect(screen.lines, contains('What are the priorities today?'));
      expect(screen.lines, isNot(contains('Why did performance change?')));

      await tester.fling(find.text('What are the priorities today?'), const Offset(-300, 0), 1200);
      await screen.settle();
      expect(screen.lines, contains('What are competitors doing?'));
      await tester.fling(find.text('What are competitors doing?'), const Offset(300, 0), 1200);
      await screen.settle();
      expect(screen.lines, contains('What are the priorities today?'));

      await tester.tap(find.byKey(const ValueKey('plans')));
      await screen.settle();
      expect(screen.lines, contains('Where do the plans stand?'));
      expect(screen.says('What waits for you'), isTrue);
    },
  );

  testWidgets('a meeting that is not the reader’s says so and leads to their own', (tester) async {
    final screen = await _open(
      tester,
      'strategy.office',
      at: {'meeting': '44'},
      answers: {'$_at/meetings/44': 404},
    );
    expect(screen.lines, contains('This meeting is not here'));
    await screen.tap(screen.lines.firstWhere((line) => line.contains('my meetings')));
    expect(screen.lines, contains('Why did performance change?'));
  });

  testWidgets('a meeting is opened in a language, ended once, and needs a brief first', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        '$_at/meetings': {'data': <Json>[]},
        'POST $_at/meetings': (
          422,
          {
            'message': 'Refused',
            'problems': ['no_brief_yet'],
            'details': [
              {'code': 'no_brief_yet', 'en': 'There is no daily brief yet.', 'ar': 'لا موجز بعد.'},
            ],
          },
        ),
      },
    );
    expect(screen.lines, isNot(contains('Have one written')));
    await screen.tap('Open the meeting');
    expect(_sent(screen).single.body, {'language': 'en'});
    expect(screen.says('There is no daily brief yet.'), isTrue);
    expect(screen.lines, contains('Have one written'));

    final open = await _open(
      tester,
      'strategy.office',
      answers: {
        'POST $_at/meetings/3/end': {'data': <String, dynamic>{}},
      },
    );
    await open.tap('End the meeting');
    expect(_sent(open), isEmpty);
    await open.tap('End the meeting');
    expect(_sent(open).single.path, '$_at/meetings/3/end');
  });

  testWidgets('asking on is in the reader’s own conversation about the days of the brief', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        'POST /ai/conversations/ask': _spoken(31, 'Because of the shop.'),
        'PUT $_at/meetings/3/conversation': {'data': <String, dynamic>{}},
      },
    );
    await screen.tap('Ask about this brief');
    await screen.tap('What are the risks?');

    final [asked, kept] = _sent(screen).toList();
    expect(asked.path, '/ai/conversations/ask');
    expect(mapOf(asked.body)['intent'], 'risks');
    expect(mapOf(asked.body)['context'], {
      'kind': 'strategy_company',
      'id': '7',
      'range': {'preset': 'custom', 'start': '2026-12-20', 'end': '2026-12-20'},
    });
    expect(kept.path, '$_at/meetings/3/conversation');
    expect(kept.body, {'conversation_id': 31});
    expect(screen.says('Because of the shop.'), isTrue);

    // The next one goes on in it, and the meeting is not told again.
    await screen.tap('What are the risks?');
    expect(mapOf(_sent(screen).last.body)['conversation_id'], 31);
    expect(_sent(screen).where((one) => one.method == 'PUT'), hasLength(1));
  });

  testWidgets('a conversation that was deleted is told, and the next question begins another', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        '$_at/meetings/3': _answer('office-meetings-one', (one) => one['conversation_id'] = 30),
        '/ai/conversations/30': 404,
        'POST /ai/conversations/ask': _spoken(31, 'Because of the shop.'),
        'PUT $_at/meetings/3/conversation': 500,
      },
    );
    await screen.tap('Ask about this brief');
    expect(screen.says('The conversation of this meeting was deleted.'), isTrue);
    await screen.tap('What are the risks?');
    expect(mapOf(_sent(screen).first.body)['conversation_id'], isNull);
    expect(screen.says('Because of the shop.'), isTrue);
    expect(screen.says('the meeting could not keep the conversation'), isTrue);
  });

  testWidgets('asking says why it is closed, and the answers of the brief stand all the same', (
    tester,
  ) async {
    for (final (may, ready, words) in const [
      (false, true, 'Asking the assistant needs a permission'),
      (true, false, 'assistant'),
    ]) {
      final screen = await _open(
        tester,
        'strategy.office',
        answers: {
          '$_at/meetings/3': _answer('office-meetings-one', (one) {
            (one['asks'] as Json)['may_ask'] = may;
            one['voice'] = {'may_speak': false, 'hears': true, 'speaks': false};
          }),
          '/ai/status': {
            'data': {
              'ready': ready,
              'blockers': ['no_model'],
            },
          },
        },
      );
      expect(screen.lines, isNot(contains('Ask about this brief')));
      expect(screen.says(words), isTrue);
      expect(screen.lines, contains('Why did performance change?'));
    }
  });

  testWidgets('the microphone is there only for somebody who may ask by voice', (tester) async {
    for (final may in [true, false]) {
      final screen = await _open(
        tester,
        'strategy.office',
        answers: {
          '$_at/meetings/3': _answer('office-meetings-one', (one) {
            one['voice'] = {'may_speak': may, 'hears': true, 'speaks': false};
          }),
        },
      );
      expect(screen.says('Asking by voice needs a permission'), !may);
      await screen.tap('Ask about this brief');
      expect(find.byIcon(Signs.mic), may ? findsOneWidget : findsNothing);
    }
  });

  testWidgets('a finished report of the reader’s is laid beside the meeting', (tester) async {
    Json report(int id, String status) => {
      'id': id,
      'report': 'sales',
      'name': 'Report $id',
      'format': 'xlsx',
      'status': status,
    };
    final there = rowsOf(mapOf(centerAnswer('office-meetings-one')['data'])['reports']).first['id'];
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        '/exports': {
          'data': {
            'available': <Json>[],
            'recent': [
              report(there as int, 'completed'),
              report(71, 'completed'),
              report(72, 'queued'),
            ],
          },
        },
        'POST $_at/meetings/3/reports': {'data': <String, dynamic>{}},
      },
    );
    await screen.tap('Lay a report beside it');
    expect(screen.says('72'), isFalse);
    expect(screen.says('One of my finished reports'), isTrue);
    await screen.tap('Report 71');
    expect(_sent(screen).single.body, {'export_id': 71});
  });

  testWidgets('what was asked before is read while the assistant is not ready', (tester) async {
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        '$_at/meetings/3': _answer('office-meetings-one', (one) => one['conversation_id'] = 30),
        '/ai/status': {
          'data': {
            'ready': false,
            'blockers': ['no_model'],
          },
        },
        '/ai/conversations/30': {
          'data': {
            'id': 30,
            'title': 'Prices',
            'messages': [mapOf(_spoken(30, 'Because of the shop.')['data'])['message']],
          },
        },
      },
    );
    expect(screen.says('The assistant is not set up yet'), isTrue);
    expect(screen.lines, isNot(contains('Ask about this brief')));
    await screen.tap('Open the full conversation');
    expect(screen.says('Because of the shop.'), isTrue);
  });

  testWidgets('an answer keeps its conversation after the reader has gone back to the meeting', (
    tester,
  ) async {
    final late = Completer<Object>();
    var asked = 0;
    final screen = await _open(
      tester,
      'strategy.office',
      answers: {
        '/ai/conversations/31': {
          'data': {
            'id': 31,
            'title': 'Prices',
            'messages': [mapOf(_spoken(31, 'Because of the shop.')['data'])['message']],
          },
        },
        'POST /ai/conversations/ask': (Asked _) =>
            ++asked == 1 ? late.future : _spoken(31, 'Because of the rent.'),
        'PUT $_at/meetings/3/conversation': {'data': <String, dynamic>{}},
      },
    );
    await screen.tap('Ask about this brief');
    await screen.tap('What are the risks?');
    await tester.tap(find.byType(BackButton));
    await screen.settle();
    late.complete(_spoken(31, 'Because of the shop.'));
    await screen.settle();

    expect(_sent(screen).last.path, '$_at/meetings/3/conversation');
    expect(screen.lines, contains('Why did performance change?'));

    // The next question goes on in it.
    await screen.tap('Ask about this brief');
    expect(screen.says('Because of the shop.'), isTrue);
    await screen.tap('What are the risks?');
    expect(mapOf(_sent(screen).last.body)['conversation_id'], 31);
    expect(_sent(screen).where((one) => one.method == 'PUT'), hasLength(1));
  });

  // ─── On a dashboard ───

  Future<LegalScreen> panel(WidgetTester tester, Json answer, {String locale = 'en'}) =>
      openStrategy(
        tester,
        page: (auth, filters) => Scaffold(
          body: SingleChildScrollView(
            child: TowerInShort(companies: const [7, 9], auth: auth, filters: filters),
          ),
        ),
        pages: _pages,
        permissions: _all,
        answers: {'/strategy/center/pressing': answer},
        locale: locale,
        size: const Size(320, 4000),
        textScale: 1.6,
      );

  testWidgets('the panel of a dashboard says what presses at each of its companies', (
    tester,
  ) async {
    final screen = await panel(tester, centerAnswer('center-pressing'));

    expect(screen.asked.last.url.queryParametersAll.values.expand((one) => one), ['7', '9']);
    for (final words in [
      'Rosalie Trading',
      'Incidents',
      'The gravest: critical.',
      '2 more matters',
    ]) {
      expect(screen.lines, contains(words));
    }
    // What stands in a page they may not open is told and leads nowhere.
    expect(
      find.ancestor(of: find.text('Competitors'), matching: find.byType(InkWell)),
      findsNothing,
    );

    final arabic = await panel(tester, centerAnswer('center-pressing'), locale: 'ar');
    expect(tester.takeException(), isNull);
    expect(arabic.driftingFigures(), isEmpty);
  });

  testWidgets('the panel tells calm, calm but not known, failed and nothing open apart', (
    tester,
  ) async {
    Json told(Json change) => {
      'data': {
        'companies': [
          {
            'company': {'id': 7, 'name': 'Rosalie Trading', 'name_ar': 'روزالي'},
            'link': '/strategy?entity=7',
            'state': 'told',
            'cards': <Json>[],
            'count': 0,
            'not_known': 0,
            ...change,
          },
        ],
        'more': 1,
        'left_out': 0,
      },
    };

    final calm = await panel(tester, told({}));
    expect(calm.lines, contains('Nothing presses.'));
    expect(calm.lines, contains('One more company is not shown here.'));
    final unsure = await panel(tester, told({'not_known': 3}));
    expect(unsure.lines, isNot(contains('Nothing presses.')));
    expect(unsure.says('3'), isTrue);
    final failed = await panel(tester, told({'state': 'failed'}));
    expect(failed.lines, contains('This company could not be asked.'));
    expect(failed.lines, isNot(contains('Nothing presses.')));
    final none = await panel(tester, {
      'data': {'companies': <Json>[], 'more': 0, 'left_out': 2},
    });
    expect(none.lines, isNot(contains('Nothing presses.')));
    expect(none.lines, hasLength(2));
  });

  testWidgets(
    'a dashboard draws that panel, asks it again with the rest, and leads into the center',
    (tester) async {
      Json recorded(String name) =>
          jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync()) as Json;
      final render = recorded('dashboard-render');
      mapOf(render['data'])['widgets'] = [
        {
          'id': 'w1',
          'kind': 'strategy_tower',
          'title': 'What presses',
          'title_ar': null,
          'width': 2,
          'height': 1,
          'state': 'panel',
          'source': 'strategy.control-tower',
          'companies': [7, 9],
          'range': {'start': '2026-09-20', 'end': '2026-12-18'},
        },
        {
          'id': 'w2',
          'kind': 'legal_standing',
          'title': 'The law',
          'title_ar': null,
          'width': 2,
          'height': 1,
          'state': 'panel',
          'source': 'legal.control-tower',
          'companies': [7, 9],
          'range': {'start': '2026-09-20', 'end': '2026-12-18'},
        },
      ];
      final screen = await openStrategy(
        tester,
        page: (auth, filters) => DashboardsScreen(auth: auth, filters: filters),
        companies: centerAnswer('center-companies'),
        pages: _pages,
        permissions: _all,
        answers: {
          ..._answers(),
          '/dashboards': recorded('dashboards'),
          '/dashboards/catalogue': recorded('dashboard-catalogue'),
          '/dashboards/1/render': render,
          '/strategy/center/pressing': centerAnswer('center-pressing'),
        },
        otherwise: {'data': <Json>[], 'meta': <String, dynamic>{}},
        size: const Size(390, 6000),
      );

      expect(screen.lines, contains('The gravest: critical.'));
      int askedFor(String part) => screen.asked.where((one) => one.path.endsWith(part)).length;
      const panels = ['/pressing', '/control-tower/brief'];
      expect(panels.map(askedFor), [1, 1]);
      unawaited(tester.state<RefreshIndicatorState>(find.byType(RefreshIndicator).first).show());
      await screen.settle();
      expect(panels.map(askedFor), [2, 2]);

      await screen.tap('Open What presses');
      expect(screen.lines, contains('Control tower'));
      expect(screen.lines, contains('What presses, and what is settled'));
    },
  );

  testWidgets('another company closes the meeting that was in view', (tester) async {
    late FiltersController held;
    final screen = await openStrategy(
      tester,
      page: (auth, filters) {
        held = filters;
        filters.strategy
          ..remember(mapOf(centerAnswer('center-companies')['data']))
          ..chooseCompany(7);

        return strategyModule('strategy.office')!.opens(auth, filters, const {'meeting': '3'});
      },
      companies: centerAnswer('center-companies'),
      pages: _pages,
      permissions: _all,
      answers: {
        ..._answers(),
        '/strategy/companies/9/office/meetings': {'data': <Json>[]},
      },
      size: const Size(390, 9000),
    );
    expect(screen.lines, contains('End the meeting'));

    held.strategy.chooseCompany(9);
    await screen.settle();
    expect(screen.lines, isNot(contains('End the meeting')));
    expect(screen.lines, contains('Open the meeting'));
  });
}
