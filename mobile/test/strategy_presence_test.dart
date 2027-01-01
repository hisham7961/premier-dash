import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart' show Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, ActKind, Bullet, Columns;
import 'package:premier_dashboard/ui/screens/strategy/parts/charts.dart' show Rose;
import 'package:premier_dashboard/ui/screens/strategy/presence/mentions_drawn.dart'
    show FoundMonths, LookFirst;
import 'package:premier_dashboard/ui/screens/strategy/presence/site_drawn.dart' show VisitDays;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart' show TrendChart;

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1/presence';

const _pages = {
  'legal.overview': 'open',
  'legal.inbox': 'open',
  'strategy.knowledge': 'open',
  'strategy.assets': 'open',
  'strategy.presence': 'open',
  'strategy.presenceSite': 'open',
  'strategy.channels': 'open',
  'strategy.reputation': 'open',
  'strategy.brandScore': 'open',
  'strategy.presenceAdvice': 'open',
};

/// Everything somebody who works with the public presence may do.
const _mayAll = [
  'strategy.view',
  'strategy.manage_watchlists',
  'strategy.evaluate_sources',
  'strategy.prepare',
  'strategy.use_ai',
];

/// The answers of the server to every page of the piece.
Map<String, Object> _answers() => {
  _at: centerAnswer('presence'),
  '$_at/sites/1': centerAnswer('presence-sites-one'),
  '$_at/sites/1/pages': centerAnswer('presence-sites-one-pages'),
  '$_at/findings': centerAnswer('presence-findings'),
  '$_at/findings/2': centerAnswer('presence-findings-one'),
  '$_at/channels': centerAnswer('presence-channels'),
  '$_at/channels/2': centerAnswer('presence-channels-one'),
  '$_at/channels/2/posts': centerAnswer('presence-channels-one-posts'),
  '$_at/channels/2/exports': centerAnswer('presence-channels-one-exports'),
  '$_at/channels/3': centerAnswer('presence-channels-3'),
  '$_at/channels/3/posts': centerAnswer('presence-channels-one-posts'),
  '$_at/channels/3/exports': centerAnswer('presence-channels-one-exports'),
  '$_at/mentions': centerAnswer('presence-mentions'),
  '$_at/mentions/1': centerAnswer('presence-mentions-one'),
  '$_at/score': centerAnswer('presence-score'),
  '$_at/advice': centerAnswer('presence-advice'),
  '$_at/advice/1': centerAnswer('presence-advice-one'),
  '$_at/advice/1/people': centerAnswer('presence-advice-one-people'),
  '$_at/evidence': centerAnswer('presence-evidence'),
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

/// A sentence of the pages of the public presence.
String _words(String key) =>
    Strings(const Locale('en'))('strategy.presence.$key').replaceAll('\u00A0', ' ');

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

const _everyPage = <(String, Map<String, String>)>[
  ('strategy.presence', {}),
  ('strategy.presenceSite', {'site': '1'}),
  ('strategy.presenceSite', {'site': '1', 'tab': 'answers'}),
  ('strategy.presenceSite', {'site': '1', 'tab': 'pages'}),
  ('strategy.presenceSite', {'site': '1', 'tab': 'beside'}),
  ('strategy.presenceSite', {'site': '1', 'finding': '2'}),
  ('strategy.channels', {}),
  ('strategy.channels', {'channel': '2'}),
  ('strategy.channels', {'channel': '2', 'tab': 'beside'}),
  ('strategy.channels', {'channel': '2', 'tab': 'own'}),
  ('strategy.channels', {'channel': '2', 'tab': 'postsOf'}),
  ('strategy.channels', {'channel': '3'}),
  ('strategy.channels', {'channel': '3', 'tab': 'own'}),
  ('strategy.channels', {'channel': '3', 'tab': 'voices'}),
  ('strategy.reputation', {}),
  ('strategy.reputation', {'mention': '1'}),
  ('strategy.brandScore', {}),
  ('strategy.presenceAdvice', {}),
  ('strategy.presenceAdvice', {'advice': '1'}),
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
        final screen = await _open(tester, page, at: at, permissions: const ['strategy.view']);
        for (final act in const [
          'Look now',
          'Set aside',
          'Name a page',
          'Dealt with',
          'Note where it was taken up',
          'Take it up',
          'Drop it',
          'Edit the draft',
          'Write a draft',
          'Have it worded',
          'Open a task',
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

    testWidgets('sends nothing out and offers nothing that would', (tester) async {
      for (final (page, at) in _everyPage) {
        final screen = await _open(tester, page, at: at);
        for (final act in const ['Publish', 'Post', 'Send', 'Schedule', 'Reply']) {
          expect(screen.lines, isNot(contains(act)), reason: '$page $at');
        }
        expect(_sent(screen), isEmpty, reason: '$page $at');
      }
    });
  });

  group('the presence', () {
    testWidgets('begins with where the company stands, and says what day its score is of', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.presence',
        answers: {
          _at: _changed('presence', (data) {
            data['score'] = {'value': '62.2', 'on': '2026-12-04'};
            data['open_findings'] = {'low': 3, 'critical': 1, 'medium': 0};
          }),
        },
      );
      expect(screen.lines, containsAllInOrder(['Where we stand', '62.2 of 100']));
      expect(screen.lines, contains('On 4 Dec 2026'));
      expect(screen.says('1 Critical'), isTrue);
      expect(screen.says('0 Medium'), isFalse);
      expect(
        screen.lines.indexOf('Where we stand'),
        lessThan(screen.lines.indexWhere((line) => line == 'Our sites')),
      );
    });

    testWidgets('of a company whose profile names nothing leads to the profile', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presence',
        answers: {
          _at: _changed('presence', (data) {
            data['sites'] = <dynamic>[];
            data['channels'] = <dynamic>[];
          }),
        },
      );
      expect(screen.says('names no site and no channel yet'), isTrue);
      expect(screen.lines, isNot(contains('Our sites')));
      expect(screen.asked.where((one) => one.path.endsWith('/findings')), isEmpty);
    });

    testWidgets('says how a site answers out of how many visits, or how the last look went', (
      tester,
    ) async {
      final known = await _open(tester, 'strategy.presence');
      expect(known.says('83%'), isTrue);
      expect(known.says('of 6 visits'), isTrue);

      final unknown = await _open(
        tester,
        'strategy.presence',
        answers: {
          _at: _changed('presence', (data) {
            final site = (data['sites'] as List).single as Map<String, dynamic>;
            site['state'] = 'blocked';
            (site['answered'] as Map)['percent'] = null;
            data['score'] = null;
          }),
        },
      );
      expect(unknown.says('%'), isFalse);
      expect(unknown.lines, contains('Could not be read'));
      expect(unknown.lines, contains('Too little is known for one'));
    });

    testWidgets('lists what is open first, says so, and shows all of it on demand', (tester) async {
      final screen = await _open(tester, 'strategy.presence');
      Asked asked() => screen.asked.lastWhere((one) => one.path.endsWith('/findings'));
      expect(asked().query, containsPair('state', 'open'));
      expect(screen.narrowedTo('State'), 'Open');

      await screen.widen('State');
      expect(asked().query, containsPair('state', 'all'));
    });

    testWidgets('a list with a second page has a way to it', (tester) async {
      final answer = centerAnswer('presence-findings');
      answer['meta'] = {'total': 60, 'page': 1, 'pages': 2};
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1'},
        answers: {'$_at/findings': answer},
        // The register reads its next page while the reader comes down to it, so the page is as tall as
        // the handset and the reader moves.
        size: const Size(390, 844),
      );
      await screen.readOn();
      expect(screen.asked.last.query, containsPair('page', '2'));
      expect(screen.asked.last.query, containsPair('place', '1'));
    });
  });

  group('one site', () {
    testWidgets('leads with its answered visits, each on its day, and a finger reads another day', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'tab': 'answers'},
      );
      expect(screen.says('83%'), isTrue);
      expect(screen.says('of 6 visits'), isTrue);
      expect(screen.says('The site answered with an error of its own.'), isTrue);
      expect(screen.says('1 of 1 answered'), isTrue);
      expect(screen.says('0 of 1 answered'), isFalse);
      final drawn = tester.getRect(find.byType(VisitDays));
      // The fourth of the eight days from the first to the last is the one that was not answered.
      await tester.tapAt(Offset(drawn.left + drawn.width * 3 / 7, drawn.top + 20));
      await screen.settle();
      expect(screen.says('0 of 1 answered'), isTrue);
    });

    testWidgets('says of a measure nobody is known for that it is not known, and only once', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'tab': 'beside'},
      );
      expect(screen.says('Not known of us or of them: pictures that have words'), isTrue);
      expect(screen.times('Not known'), 1);
      expect(screen.says('Quay Goods: 100%'), isTrue);
    });

    testWidgets('a page that was not read says so of what it lacks', (tester) async {
      final answer = centerAnswer('presence-sites-one-pages');
      final page = (answer['data'] as List).first as Map<String, dynamic>;
      page
        ..['build'] = null
        ..['milliseconds'] = null
        ..['state'] = 'failed';
      answer['data'] = [page];
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'tab': 'pages'},
        answers: {'$_at/sites/1/pages': answer},
      );
      expect(screen.times('Not known'), 2);
      expect(screen.lines, isNot(contains('Nothing')));
    });

    testWidgets('is asked to be looked at once, and nothing is said to have been found', (
      tester,
    ) async {
      final answer = Completer<Object>();
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1'},
        answers: {'POST $_at/places/1/look': (Asked _) => answer.future},
      );
      await tester.tap(find.text('Look now'));
      await tester.pump();
      await tester.tap(find.text('Look now'), warnIfMissed: false);
      await screen.settle();
      expect(_sent(screen), hasLength(1));
      answer.complete((
        202,
        {
          'data': {'is_queued': true},
        },
      ));
      await screen.settle();
      expect(screen.says('It is being looked at'), isTrue);
    });

    testWidgets('the ways on from a finding stand also where what it rests on did not come', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'finding': '2'},
        answers: {'$_at/evidence': 500},
      );
      expect(screen.lines, contains('Try again'));
      expect(screen.lines, contains(_words('site.advice')));
    });

    testWidgets('a finding is set aside with a reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'finding': '2'},
        answers: {
          'POST $_at/findings/2/decision': {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, contains('Fact'));
      await screen.tap('Set aside');
      await screen.tap('Set aside');
      expect(_sent(screen), isEmpty);
      await screen.enter('Reason', 'Agreed with the shop');
      await screen.tap('Set aside');
      expect(_sent(screen).single.body, {
        'decision': 'set_aside',
        'because': 'Agreed with the shop',
      });
    });

    testWidgets('a question of law keeps the path of the page it was taken up on', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presenceSite',
        at: const {'site': '1', 'finding': '2'},
        answers: {
          '$_at/findings/2': _changed(
            'presence-findings-one',
            (data) => data['asks_the_law'] = true,
          ),
          'PUT $_at/findings/2/law-link': {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, contains('Open the compliance center'));
      await screen.tap('Note where it was taken up');
      await screen.enter(
        'Address of the page in the compliance center',
        'https://dash.example.test/legal/rules/4?tab=notes',
      );
      await screen.tap('Note where it was taken up');
      expect(_sent(screen).single.body, {'link': '/legal/rules/4?tab=notes'});
    });
  });

  group('a channel', () {
    testWidgets('a reaction that is hidden is unknown and not nought', (tester) async {
      final screen = await _open(tester, 'strategy.channels', at: const {'channel': '2'});
      expect(screen.lines, contains('210'));
      expect(screen.times('Not known'), 2);
      expect(screen.lines, isNot(contains('0')));
    });

    testWidgets('stands beside a competitor only where the two compare', (tester) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2', 'tab': 'beside'},
      );
      expect(screen.says('Views'), isTrue);
      expect(screen.says('Likes'), isFalse);

      final apart = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2', 'tab': 'beside'},
        answers: {
          '$_at/channels/2': _changed('presence-channels-one', (data) {
            final peer = (data['beside_peers'] as List).single as Map<String, dynamic>;
            for (final one in peer['reactions'] as List) {
              (one as Map)['compares'] = false;
            }
          }),
        },
      );
      expect(apart.says('Views'), isFalse);
      expect(apart.lines, isNot(contains('410')));
    });

    testWidgets('each competitor has a lane by name, and one never read is named once', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2', 'tab': 'beside'},
        answers: {
          '$_at/channels/2': _changed('presence-channels-one', (data) {
            final peers = data['beside_peers'] as List;
            peers.add({
              ...peers.first as Map<String, dynamic>,
              'place_id': 7,
              'name': 'Olive and Salt',
              'read_at': null,
              'rhythm': null,
              'reactions': <Object>[],
              'why_not_read': {'text': 'It turns visitors away.', 'text_ar': 'لا تفتح للزوار.'},
            });
          }),
        },
      );
      // Posts a week, weeks with a post, the longest pause and the views: ours and theirs on each.
      expect(find.byType(Bullet), findsNWidgets(8));
      expect(screen.says('0.8'), isTrue);
      expect(screen.says('410'), isTrue);
      expect(screen.says('Not known: Olive and Salt'), isTrue);
      expect(screen.says('It turns visitors away.'), isTrue);
    });

    testWidgets('posts of a competitor are asked for at their own channel', (tester) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2', 'tab': 'postsOf'},
        answers: {'$_at/channels/5/posts': centerAnswer('presence-channels-one-posts')},
      );
      expect(screen.says('None shown'), isTrue);
      await screen.tap('Whose posts');
      // One question, one press: a choice of the line is made in its own sheet and is made by choosing.
      await screen.tap('Quay Films');
      expect(screen.asked.last.path, '$_at/channels/5/posts');
      expect(screen.asked.last.query, isNot(contains('of')));
    });
  });

  for (final (page, press) in const [
    ('strategy.presence', 'See this finding'),
    ('strategy.brandScore', 'Digital presence'),
  ]) {
    testWidgets('$page has the signal only for who may judge', (tester) async {
      Act act() =>
          find.byWidgetPredicate((one) => one is Act && one.words == press).evaluate().first.widget
              as Act;
      final answers = {
        '$_at/score': _changed('presence-score', (data) {
          (data['score'] as Map)['blockers'] = [
            {'text': 'A site turns everybody away.', 'text_ar': 'موقع يمنع كل زائر.'},
          ];
        }),
      };
      await _open(tester, page, answers: answers);
      expect(act().kind, ActKind.main);
      await _open(tester, page, answers: answers, permissions: const ['strategy.view']);
      expect(act().kind, ActKind.usual);
    });
  }

  group('our channels', () {
    testWidgets('one that is not there says why, and leads to where its address is kept', (
      tester,
    ) async {
      final gone = centerAnswer('presence-channels');
      final one = (gone['data'] as List).first as Map<String, dynamic>;
      one
        ..['state'] = 'gone'
        ..['rhythm'] = null
        ..['why_not_read'] = {'text': 'There is no page here.', 'text_ar': 'لا صفحة هنا.'};
      final screen = await _open(tester, 'strategy.channels', answers: {'$_at/channels': gone});
      expect(screen.says('A channel nobody can open'), isTrue);
      expect(screen.times('There is no page here.'), 1);
      expect(screen.says('See this channel'), isTrue);

      final usual = await _open(tester, 'strategy.channels');
      expect(usual.says('A channel nobody can open'), isFalse);
    });

    testWidgets(
      'one that cannot be opened but has posts out of a table does not say that none is known',
      (tester) async {
        Future<LegalScreen> gone({required int posts}) => _open(
          tester,
          'strategy.channels',
          at: const {'channel': '2'},
          answers: {
            '$_at/channels/2': _changed('presence-channels-one', (data) {
              data
                ..['state'] = 'gone'
                ..['rhythm'] = null;
              for (final one in data['reactions'] as List) {
                (one as Map)['of'] = posts;
              }
            }),
          },
        );
        final some = await gone(posts: 6);
        expect(some.says('Posts a week: not known'), isTrue);
        expect(some.says('No post of it is known.'), isFalse);
        expect((await gone(posts: 0)).says('No post of it is known.'), isTrue);
      },
    );

    testWidgets('a link to what people write opens beside the figures that were brought', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '3', 'tab': 'voices'},
      );
      expect(screen.says('What people write'), isTrue);
      expect(screen.says('Our own statistics'), isTrue);
    });
  });

  group('the reputation', () {
    testWidgets('takes up what a link asks for and says how strong the signs are', (tester) async {
      final screen = await _open(
        tester,
        'strategy.reputation',
        at: const {'issue': 'any', 'state': 'open'},
      );
      expect(screen.asked.last.query, containsPair('issue', 'any'));
      expect(screen.says('Weak signs'), isTrue);
      expect(screen.says('About delivery: 2 pages on 2 sites'), isTrue);
      expect(screen.narrowedTo('State'), 'To look at');
    });

    testWidgets('the first that waits leads to its page, and nothing else does where none waits', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.reputation');
      expect(screen.lines, contains('See this page'));
      expect(screen.says('Nothing waits to be looked into.'), isFalse);

      final answer = centerAnswer('presence-mentions');
      final calm = await _open(
        tester,
        'strategy.reputation',
        answers: {
          '$_at/mentions': {
            'data': [
              for (final one in answer['data'] as List)
                {
                  ...one as Map<String, dynamic>,
                  'state': {
                    'value': 'looked_at',
                    'label': {'text': 'Dealt with', 'text_ar': 'عولجت'},
                  },
                },
            ],
            'meta': {...answer['meta'] as Map<String, dynamic>, 'recurring': <Object>[]},
          },
        },
      );
      expect(calm.says('Nothing waits to be looked into.'), isTrue);
      expect(calm.says('No concern stands on more than one site.'), isTrue);
      expect(calm.lines, isNot(contains('See this page')));
      expect(calm.says('With something to ask: 2'), isTrue);
    });

    testWidgets('the page that waits stands once, with all that is known of it', (tester) async {
      final screen = await _open(tester, 'strategy.reputation');
      expect(tester.widget<LookFirst>(find.byType(LookFirst)).one['id'], 4);
      final first = find.byType(LookFirst);
      for (final said in ['by 10 people', 'seen on', 'About: ']) {
        expect(find.descendant(of: first, matching: find.textContaining(said)), findsOneWidget);
      }
      final host = (centerAnswer('presence-mentions')['data'] as List).first['host'] as String;
      expect(screen.lines.where((line) => line.contains(host)), hasLength(1));
      // The next one with something to ask, under a name that says there was one before it.
      expect(screen.lines, contains('More with something to ask'));
      expect(screen.says('Rose shampoo 250 ml'), isTrue);
      expect(screen.says('0.900'), isTrue);
    });

    testWidgets('the finger reads a month, and more than eight pages of one stand as a post', (
      tester,
    ) async {
      final answer = centerAnswer('presence-mentions');
      final screen = await _open(
        tester,
        'strategy.reputation',
        permissions: const ['strategy.view'],
        answers: {
          '$_at/mentions': {
            ...answer,
            'meta': {
              ...answer['meta'] as Map<String, dynamic>,
              'months': const [
                {'month': '2027-04', 'pages': 3, 'to_ask': 1},
                {'month': '2027-05', 'pages': 0, 'to_ask': 0},
                {'month': '2027-06', 'pages': 11, 'to_ask': 4},
              ],
            },
          },
        },
      );
      expect(screen.lines, isNot(contains('Name a page')));
      expect(screen.says('Pages: 11'), isTrue);
      final drawn = find.byType(FoundMonths);
      final field = tester.getRect(drawn);
      await tester.tapAt(Offset(field.left + field.width / 6, field.top + 20));
      await tester.pump();
      expect(screen.says('April 2027'), isTrue);
      expect(screen.says('Pages: 3'), isTrue);
      final finger = await tester.startGesture(Offset(field.left + 8, field.top + 20));
      await finger.moveBy(Offset(field.width / 4, 0));
      await finger.moveBy(Offset(field.width / 4 - 8, 0));
      await tester.pump();
      expect(screen.says('May 2027'), isTrue);
      expect(screen.says('Pages: 0'), isTrue);
      await finger.up();
    });

    testWidgets('the list is searched by words', (tester) async {
      final screen = await _open(tester, 'strategy.reputation');
      await screen.tap('Search');
      await screen.enter('Search', 'rose');
      await screen.tap('Search');
      expect(screen.asked.last.query, containsPair('words', 'rose'));
    });

    testWidgets(
      'a list narrowed to nothing keeps the months, and does not say that nothing waits',
      (tester) async {
        final answer = centerAnswer('presence-mentions');
        final screen = await _open(
          tester,
          'strategy.reputation',
          at: const {'state': 'set_aside'},
          answers: {
            '$_at/mentions': {
              'data': <Object>[],
              'meta': {...answer['meta'] as Map<String, dynamic>, 'total': 0},
            },
          },
        );
        expect(screen.says('Pages by the month they were found'), isTrue);
        expect(screen.says('About delivery: 2 pages on 2 sites'), isTrue);
        expect(screen.lines, contains('Name a page'));
        expect(screen.says('Nothing waits to be looked into.'), isFalse);
      },
    );

    testWidgets('no word of the page accuses anybody', (tester) async {
      for (final at in const [
        <String, String>{},
        {'mention': '1'},
      ]) {
        final screen = await _open(tester, 'strategy.reputation', at: at);
        for (final line in screen.lines) {
          expect(line.toLowerCase(), isNot(matches(RegExp('imitat|counterfeit|fake|fraud|steal'))));
        }
      }
    });

    testWidgets('a page is named, and one of our own is refused with the reason', (tester) async {
      final screen = await _open(
        tester,
        'strategy.reputation',
        answers: {
          'POST $_at/mentions': (
            422,
            {
              'message': 'Refused',
              'problems': ['is_our_own_page'],
              'details': [
                {'en': 'This is one of our own pages.', 'ar': 'هذه من صفحاتنا.'},
              ],
            },
          ),
        },
      );
      await screen.tap('Name a page');
      await screen.enter('Address', 'https://rosalie.example.test');
      await screen.tap('Read the page');
      expect(_sent(screen).single.body, {'address': 'https://rosalie.example.test'});
      expect(screen.lines, contains('This is one of our own pages.'));
    });

    testWidgets('why a mention was answered has the whole width over what grips in', (
      tester,
    ) async {
      const why =
          'They buy from our dealer in the north and have sold it with our consent since spring.';
      final screen = await _open(
        tester,
        'strategy.reputation',
        at: const {'mention': '1'},
        answers: {
          '$_at/mentions/1': _changed('presence-mentions-one', (one) {
            one['state'] = {
              'value': 'set_aside',
              'label': {'key': 'state', 'text': 'Set aside', 'text_ar': 'Set aside'},
            };
            one['decided_by'] = 'Mariam';
            one['decided_at'] = '2026-12-14T09:00:00Z';
            one['because'] = why;
          }),
        },
      );

      expect(screen.says('Mariam'), isTrue);
      expect(tester.getSize(find.textContaining(why)).width, greaterThan(250));
    });

    testWidgets('a mention is dealt with', (tester) async {
      final screen = await _open(
        tester,
        'strategy.reputation',
        at: const {'mention': '1'},
        answers: {
          'POST $_at/mentions/1/decision': {'data': <String, dynamic>{}},
        },
      );
      await screen.tap('Dealt with');
      await screen.tap('Dealt with');
      expect(_sent(screen).single.body, {'state': 'looked_at'});
    });
  });

  group('who decided', () {
    const pages = [
      (
        'strategy.presenceSite',
        {'site': '1', 'finding': '2'},
        'findings/2',
        'presence-findings-one',
      ),
      ('strategy.reputation', {'mention': '1'}, 'mentions/1', 'presence-mentions-one'),
      ('strategy.presenceAdvice', {'advice': '1'}, 'advice/1', 'presence-advice-one'),
    ];
    const states = [
      ('set_aside', 0, true),
      ('cleared', 0, false),
      ('open', 0, false),
      ('looked_at', 1, true),
      ('set_aside', 1, true),
      ('open', 1, false),
      ('taken', 2, true),
      ('done', 2, true),
      ('dropped', 2, true),
      ('proposed', 2, false),
      ('past', 2, false),
    ];

    testWidgets('a record names a person only for the state that person gave', (tester) async {
      for (final (state, index, isNamed) in states) {
        final (page, at, path, file) = pages[index];
        final screen = await _open(
          tester,
          page,
          at: at,
          answers: {
            '$_at/$path': _changed(file, (one) {
              one['state'] = {
                'value': state,
                'label': {'key': 'state', 'text': 'State $state', 'text_ar': 'State $state'},
              };
              one['decided_by'] = 'Sara Ahmad';
              one['decided_at'] = '2026-05-01T08:00:00+03:00';
              if (state == 'cleared') one['cleared_on'] = '2026-08-14';
            }),
          },
        );
        expect(screen.says('State $state'), state != 'open', reason: '$path $state');
        expect(screen.says('Sara Ahmad'), isNamed, reason: '$path $state');
        expect(screen.says('1 May 2026'), isNamed, reason: '$path $state');
        if (state == 'cleared') expect(screen.says('14 Aug 2026'), isTrue);
      }
    });
  });

  group('the brand score', () {
    testWidgets('says all six parts with their weight, and that it is no opinion', (tester) async {
      final screen = await _open(tester, 'strategy.brandScore');
      expect(screen.asked.where((one) => one.path.endsWith('/score')).single.query, {'days': '90'});
      expect(screen.says('neither sales nor what people think'), isTrue);
      expect(screen.times('Weight'), 6);
      expect(screen.lines, contains('Our shop'));
      await screen.tap('30 days');
      expect(screen.asked.last.query, {'days': '30'});
    });

    testWidgets('under its least coverage it has a reason and no value', (tester) async {
      final screen = await _open(
        tester,
        'strategy.brandScore',
        answers: {
          '$_at/score': _changed('presence-score', (data) {
            final score = data['score'] as Map<String, dynamic>;
            score
              ..['value'] = null
              ..['coverage'] = '40.00'
              ..['why_none'] = {
                'key': 'x',
                'text': 'Less than 60% of it is known.',
                'text_ar': 'المعروف أقل من 60%.',
              };
            final part = (score['parts'] as List).first as Map<String, dynamic>;
            part
              ..['value'] = null
              ..['missing'] = {
                'key': 'y',
                'text': 'No address was looked at.',
                'text_ar': 'لم يُنظر في عنوان.',
              };
            data['trend'] = null;
            data['kept_id'] = null;
          }),
        },
      );
      expect(screen.lines, contains('Less than 60% of it is known.'));
      expect(screen.lines, contains('No address was looked at.'));
      expect(screen.lines, contains('Not known'));
      expect(screen.says('84.6'), isFalse);
      expect(screen.lines, isNot(contains('Open the evidence')));
    });

    testWidgets('names the part that stands lowest, with the way to where it was read', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.brandScore');
      expect(screen.lines, contains('The part that stands lowest'));
      expect(screen.lines, contains('What it is made of'));
      // Its name and what it was worked out from stand there and in its row.
      expect(screen.times('The middle of 45 ratings that were seen'), 2);
      expect(screen.says('What stands in the way'), isFalse);
    });

    testWidgets('the finger reads one petal of a brand alone, and lets it go again', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.brandScore',
        answers: {'$_at/score': _changed('presence-score', (data) => data['brand'] = 'brand:1')},
      );
      expect(screen.lines, contains('Rosalie'));
      expect(screen.says('Worked out now for one brand.'), isTrue);
      final drawn = find.byType(Rose);
      // The second part begins after a fifth of the way round and weighs a quarter of it.
      final petal = tester.getCenter(drawn) + Offset(tester.getSize(drawn).width * 0.35, 8);
      final rows = screen.times('Sound pages');
      await tester.tapAt(petal);
      await tester.pump();
      expect(screen.times('Sound pages'), rows + 1);
      await tester.tapAt(petal);
      await tester.pump();
      expect(screen.times('Sound pages'), rows);
    });

    testWidgets(
      'where nothing is known now the last score leads over its days, and a day is read',
      (tester) async {
        final screen = await _open(
          tester,
          'strategy.brandScore',
          answers: {
            '$_at/score': _changed('presence-score', (data) {
              final score = data['score'] as Map<String, dynamic>;
              score
                ..['value'] = null
                ..['coverage'] = '0.00'
                ..['blockers'] = [
                  {'key': 'b', 'text': 'One site is down.', 'text_ar': 'أحد المواقع متوقف.'},
                ]
                ..['why_none'] = {
                  'key': 'x',
                  'text': 'Too little is known.',
                  'text_ar': 'المعروف قليل.',
                };
              for (final part in (score['parts'] as List).cast<Map<String, dynamic>>()) {
                part
                  ..['value'] = null
                  ..['missing'] = {
                    'key': 'y',
                    'text': 'Nothing was looked at.',
                    'text_ar': 'لم يُنظر في شيء.',
                  };
              }
              (data['trend'] as Map<String, dynamic>)['points'] = [
                for (final (at, value) in ['61.00', '72.00', '64.00'].indexed)
                  {
                    'on': '2027-06-0${at + 1}',
                    'value': value,
                    'coverage': '100.00',
                    'model_version': 1,
                  },
              ];
            }),
          },
        );
        expect(screen.lines, contains('Too little is known.'));
        expect(screen.lines, contains('The last score worked out, of 100, on 3 Jun 2027'));
        expect(screen.lines, contains('One site is down.'));
        // What six parts lack for one reason is said once.
        expect(screen.times('Nothing was looked at.'), 1);
        expect(screen.times('Weight'), 6);
        expect(screen.lines.where((line) => line == '72'), hasLength(1));
        await tester.tap(find.byType(Columns));
        await tester.pumpAndSettle();
        expect(screen.lines.where((line) => line == '72'), hasLength(2));
        expect(screen.lines.where((line) => line == '2 Jun 2027'), hasLength(2));
      },
    );

    testWidgets('draws only days that were worked out the same way', (tester) async {
      Map<String, dynamic> days(List<int> versions) => _changed('presence-score', (data) {
        (data['trend'] as Map<String, dynamic>)['points'] = [
          for (final (at, version) in versions.indexed)
            {
              'on': '2027-06-0${at + 1}',
              'value': '8$at.00',
              'coverage': '100.00',
              'model_version': version,
            },
        ];
      });
      final one = await _open(
        tester,
        'strategy.brandScore',
        answers: {
          '$_at/score': days([1, 1, 1, 1]),
        },
      );
      expect(find.byType(TrendChart), findsOneWidget);
      expect(one.says('From 80 on 1 Jun 2027 to 83 on 4 Jun 2027'), isTrue);

      final other = await _open(
        tester,
        'strategy.brandScore',
        answers: {
          '$_at/score': days([1, 1, 2, 2]),
        },
      );
      expect(find.byType(TrendChart), findsNothing);
      expect(other.lines, contains('Another method from here on'));
    });
  });

  group('the advice', () {
    testWidgets('of one site is that of the company it was opened on', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presenceAdvice',
        at: const {'place': '1'},
        answers: {'/strategy/companies/2/presence/advice': _only('presence-advice', (_) => false)},
      );
      expect(screen.asked.last.query, containsPair('place', '1'));
      expect(screen.asked.last.query, containsPair('state', 'live'));
      expect(screen.lines, contains('Only for one site.'));

      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      expect(screen.asked.last.path, '/strategy/companies/2/presence/advice');
      expect(screen.asked.last.query, isNot(contains('place')));
      expect(screen.lines, isNot(contains('Only for one site.')));
    });

    testWidgets('names its effect as supposed, and its draft is copied and not sent', (
      tester,
    ) async {
      String? copied;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (
        call,
      ) async {
        if (call.method == 'Clipboard.setData') copied = (call.arguments as Map)['text'] as String;

        return null;
      });
      final screen = await _open(tester, 'strategy.presenceAdvice', at: const {'advice': '1'});
      expect(screen.lines, contains('Supposed and not measured.'));
      await screen.tap('Copy the draft');
      expect(copied, startsWith('Do you know Rose shampoo 250 ml?'));
      expect(_sent(screen), isEmpty);
    });

    testWidgets('is taken up, and somebody quicker is told', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presenceAdvice',
        at: const {'advice': '1'},
        answers: {
          'POST $_at/advice/1/state': (
            409,
            {
              'message': 'Refused',
              'problems': ['not_from_here'],
              'details': [
                {'en': 'Somebody was quicker.', 'ar': 'سبقك أحد.'},
              ],
            },
          ),
        },
      );
      await screen.tap('Take it up');
      expect(_sent(screen).single.body, {'state': 'taken'});
      expect(screen.lines, contains('Somebody was quicker.'));
    });

    testWidgets('becomes a task of somebody by a number', (tester) async {
      final screen = await _open(
        tester,
        'strategy.presenceAdvice',
        at: const {'advice': '1'},
        answers: {
          'POST $_at/advice/1/task': (
            201,
            {
              'data': {'task_id': 40},
            },
          ),
        },
      );
      await screen.tap('Open a task');
      await screen.tap('Who does it');
      await screen.tap('Noura Invented');
      await screen.tap('Open a task');
      expect(_sent(screen).single.body, {'assigned_to': 3});
    });
  });

  group('what stays in sight', () {
    const shut = {
      'text': 'Not read: the page turns visitors away.',
      'text_ar': 'لم تُقرأ: لا تفتح الصفحة للزوار.',
    };

    testWidgets('a channel read once and shut since says why, in the list and on its page', (
      tester,
    ) async {
      final channels = centerAnswer('presence-channels');
      for (final one in channels['data'] as List) {
        final rhythm = (centerAnswer('presence-channels-one')['data'] as Map)['rhythm'];
        (one as Map<String, dynamic>).addAll({'rhythm': rhythm, 'why_not_read': shut});
      }
      final list = await _open(tester, 'strategy.channels', answers: {'$_at/channels': channels});
      expect(list.says('the page turns visitors away'), isTrue);

      final one = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2'},
        answers: {
          '$_at/channels/2': _changed(
            'presence-channels-one',
            (data) => data['why_not_read'] = shut,
          ),
        },
      );
      expect(one.times('the page turns visitors away'), 1);
    });

    testWidgets('a competitor read once and shut since says the day and why', (tester) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2', 'tab': 'beside'},
        answers: {
          '$_at/channels/2': _changed('presence-channels-one', (data) {
            final peer = (data['beside_peers'] as List).single as Map<String, dynamic>;
            peer.addAll({'rhythm': null, 'why_not_read': shut});
          }),
        },
      );
      expect(screen.says('As of 14 Jun 2027\nNot read: the page turns visitors away.'), isTrue);
    });

    testWidgets('reactions hidden for different reasons say each its own, with its day', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.channels',
        at: const {'channel': '2'},
        answers: {
          '$_at/channels/2': _changed('presence-channels-one', (data) {
            final hidden = (data['reactions'] as List).last as Map<String, dynamic>;
            hidden.addAll({
              'said': {'text': 'Shown on 2 of 6 posts. Too few to say.', 'text_ar': 'قليلة.'},
              'read_on': '2027-06-11',
            });
          }),
        },
      );
      expect(screen.says('Shown on 2 of 6 posts. Too few to say.\n'), isTrue);
      expect(screen.says('11 Jun 2027'), isTrue);
      expect(screen.says('Shown on none of 6 posts.'), isTrue);
    });

    testWidgets('what the presence rests on is said also where nothing is named as missing', (
      tester,
    ) async {
      final screen = await openStrategy(
        tester,
        page: (auth, filters) => strategyModule('strategy.presence')!.opens(auth, filters, {}),
        pages: {..._pages, 'strategy.onboarding': 'open'},
        answers: {
          ..._answers(),
          _at: _changed('presence', (data) => (data['readiness'] as Map)['gaps'] = <Object>[]),
        },
        permissions: _mayAll,
        size: const Size(390, 9000),
      );
      expect(screen.times(_words('home.exploratory')), 1);
      expect(screen.times(_words('home.toProfile')), 1);
    });

    testWidgets('each part of the score says what it adds, and how parts are counted', (
      tester,
    ) async {
      final screen = await _open(tester, 'strategy.brandScore');
      expect(screen.says('Weight 20%, adds 20'), isTrue);
      expect(screen.says('Weight 15%, adds 10'), isTrue);
      expect(screen.times('A part that is not known is left out with its weight'), 1);
    });

    testWidgets('a page of others is named also while the list could not be read', (tester) async {
      final screen = await _open(tester, 'strategy.reputation', answers: {'$_at/mentions': 500});
      expect(screen.lines, contains('Try again'));
      expect(screen.times(_words('mentions.add')), 1);
      final reads = await _open(
        tester,
        'strategy.reputation',
        answers: {'$_at/mentions': 500},
        permissions: const ['strategy.view'],
      );
      expect(reads.says(_words('mentions.add')), isFalse);
    });
  });
}
