import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/strategy/look/look_words.dart';
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';
const _watch = 'strategy.manage_watchlists';
const _judge = 'strategy.evaluate_sources';
const _sources = 'strategy.view_sources';
const _all = ['strategy.view', _watch, _judge, _sources];

final _pages = {
  for (final page in const [
    'research',
    'run',
    'finds',
    'find',
    'exclusions',
    'watchlists',
    'watchlist',
    'watched',
    'coverage',
    'knowledge',
    'sources',
  ])
    'strategy.$page': 'open',
};

/// What each address answers, as the server did.
Map<String, Object> _answers() => {
  '$_at/research': centerAnswer('research'),
  '$_at/research/runs': centerAnswer('research-runs'),
  '$_at/research/runs/1': centerAnswer('research-runs-one'),
  '$_at/research/searches': centerAnswer('research-searches'),
  '$_at/finds': centerAnswer('finds'),
  '$_at/finds/1': centerAnswer('finds-one'),
  '$_at/exclusions': centerAnswer('exclusions'),
  '$_at/watchlists': centerAnswer('watchlists'),
  '$_at/watchlists/2': centerAnswer('watchlists-one'),
  '$_at/watched/4': centerAnswer('watched-one'),
  '$_at/watch-changes': centerAnswer('watch-changes'),
  '$_at/watch-changes/1': centerAnswer('watch-changes-one'),
  '$_at/coverage': centerAnswer('coverage'),
  '/strategy/companies/1/choices': centerAnswer('choices'),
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
  pages: _pages,
  answers: {..._answers(), ...answers},
  permissions: permissions,
  locale: locale,
  size: size,
  textScale: textScale,
  brightness: brightness,
  page: (auth, filters) => strategyModule('strategy.$page')!.opens(auth, filters, at),
);

/// Every page of the piece and what its address takes.
const _records = {
  'research': <String, String>{},
  'run': {'run': '1'},
  'finds': <String, String>{},
  'find': {'find': '1'},
  'exclusions': <String, String>{},
  'watchlists': <String, String>{},
  'watchlist': {'watchlist': '2'},
  'watched': {'item': '4'},
  'coverage': <String, String>{},
};

/// The kept answer with some of its `data` said otherwise.
Map<String, dynamic> _but(String name, Map<String, dynamic> over) {
  final answer = centerAnswer(name);

  return {
    ...answer,
    'data': {...answer['data'] as Map<String, dynamic>, ...over},
  };
}

/// The rows of a kept list, each said otherwise where [change] says so.
Map<String, dynamic> _rows(
  String name,
  Map<String, dynamic> Function(int index, Map<String, dynamic> row) change,
) {
  final answer = centerAnswer(name);

  return {
    ...answer,
    'data': [
      for (final (index, row) in (answer['data'] as List).indexed)
        change(index, row as Map<String, dynamic>),
    ],
  };
}

Map<String, String> _word(String code, String en, [String ar = 'كلمة']) => {
  'code': code,
  'en': en,
  'ar': ar,
};

(int, Map<String, dynamic>) _refused(int status, String code, String en) => (
  status,
  {
    'message': en,
    'message_ar': 'كلمة',
    'problems': [code],
    'details': [_word(code, en)],
  },
);

extension on LegalScreen {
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
}

void main() {
  group('every page of the piece', () {
    for (final MapEntry(key: page, value: at) in _records.entries) {
      testWidgets('$page stands in Arabic, narrow, dark and in large text', (tester) async {
        final screen = await _open(
          tester,
          page,
          at: at,
          locale: 'ar',
          size: const Size(320, 30000),
          textScale: 2,
          brightness: Brightness.dark,
        );

        expect(tester.takeException(), isNull);
        expect(screen.driftingFigures(), isEmpty);
        expect(screen.lines.where((line) => line.contains('strategy.')), isEmpty);
        expect(screen.lines.where((line) => line.contains('null')), isEmpty);
      });

      testWidgets('$page says that it could not be read, and that it is not permitted', (
        tester,
      ) async {
        final path = switch (page) {
          'research' => '$_at/research',
          'run' => '$_at/research/runs/1',
          'find' => '$_at/finds/1',
          'watchlist' => '$_at/watchlists/2',
          'watched' => '$_at/watched/4',
          _ => '$_at/$page',
        };
        var screen = await _open(tester, page, at: at, answers: {path: 500});
        expect(screen.lines, contains('Try again'));

        screen = await _open(tester, page, at: at, answers: {path: 403});
        expect(screen.lines, contains('Not permitted'));
      });
    }

    for (final page in const ['run', 'find', 'watchlist', 'watched']) {
      testWidgets('$page says that a record which is not here is not here', (tester) async {
        final screen = await _open(
          tester,
          page,
          at: {for (final name in _records[page]!.keys) name: '99'},
          answers: {
            for (final path in const ['research/runs', 'finds', 'watchlists', 'watched'])
              '$_at/$path/99': 404,
          },
        );

        expect(screen.lines, contains('This is not here'));
      });
    }
  });

  group('research', () {
    Future<void> asks(LegalScreen screen) async {
      await screen.tap('Look for something');
      await screen.tap('What to look for');
      await screen.tap('Competitor');
      await screen.tap('Words of the profile');
      await screen.tap('Rosalie');
      await screen.tap('Apply');
      await screen.tap('Show the words');
    }

    testWidgets('shows the exact words and what was held back before anything leaves', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'research',
        answers: {'POST $_at/research/plan': centerAnswer('research-plan')},
      );
      await asks(screen);

      expect(screen.sent, ['POST $_at/research/plan']);
      expect(screen.lastBody, {
        'kind': 'competitor',
        'about': ['brand:1'],
      });
      expect(screen.lines, contains('These words would be sent'));
      // The word, and where it is from under it.
      expect(screen.lines, containsAllInOrder(['cosmetics', 'Typed by a person']));
      expect(screen.lines, contains('lipstick for 45,000 KWD'));
      expect(screen.says('At most: searches (8)'), isTrue);
    });

    testWidgets('sends what was planned, once, and opens what has begun', (tester) async {
      final begun = Completer<Object>();
      final screen = await _open(
        tester,
        'research',
        answers: {
          'POST $_at/research/plan': centerAnswer('research-plan'),
          'POST $_at/research/runs': (Asked _) => begun.future,
        },
      );
      await asks(screen);
      await screen.tap('Start research');
      await tester.tap(find.text('Start research'), warnIfMissed: false);
      begun.complete({
        'data': {'id': 1},
        'meta': {'is_new': false},
      });
      await screen.settle();

      expect(screen.sent, ['POST $_at/research/plan', 'POST $_at/research/runs']);
      expect(screen.lastBody, {
        'kind': 'competitor',
        'about': ['brand:1'],
      });
      expect(screen.says('This was already asked today.'), isTrue);
      expect(screen.timesRead('$_at/research/runs/1'), 1);
    });

    testWidgets('sends limits of somebody\'s own only where they are asked for', (tester) async {
      final screen = await _open(
        tester,
        'research',
        answers: {'POST $_at/research/plan': centerAnswer('research-plan')},
      );
      await screen.tap('Look for something');
      await screen.tap('What to look for');
      await screen.tap('Competitor');
      await screen.tap('What can be added later');
      await screen.tap('Set other limits');
      await screen.enter('Searches', '3');
      await screen.tap('Show the words');

      expect((screen.lastBody as Map)['limits'], {
        'searches': '3',
        'pages': '40',
        'sites': '12',
        'renders': '3',
      });
      expect((screen.lastBody as Map).containsKey('own_limits'), isFalse);
    });

    testWidgets('that cannot begin says what stands in the way, and offers no beginning', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'research',
        answers: {
          'POST $_at/research/plan': _but('research-plan', {
            'may_begin': false,
            'searches': <dynamic>[],
            'problems': [_word('nothing_is_public', 'Nothing in the profile is public.')],
            'beyond': ['https://far.example.test/'],
          }),
        },
      );
      await asks(screen);

      expect(screen.lines, contains('This cannot begin yet'));
      expect(screen.lines, contains('Nothing in the profile is public.'));
      expect(screen.lines, contains('Not read, because this research may read fewer sites'));
      expect(screen.lines, isNot(contains('Start research')));
    });

    testWidgets('is not offered to who may not begin it', (tester) async {
      final screen = await _open(
        tester,
        'research',
        permissions: const ['strategy.view', _sources],
      );

      expect(
        screen.lines,
        contains('New research is started by somebody who may manage watchlists.'),
      );
      expect(screen.lines, isNot(contains('Look for something')));
    });

    testWidgets('is read again while it is under way, and rests once it is over', (tester) async {
      var state = _word('running', 'Under way');
      final screen = await _open(
        tester,
        'run',
        at: const {'run': '1'},
        answers: {
          '$_at/research/runs/1': (Asked _) =>
              _but('research-runs-one', {'state': state, 'ended_at': null, 'found': <dynamic>[]}),
        },
      );
      expect(screen.timesRead('$_at/research/runs/1'), 1);
      expect(screen.says('Nothing yet.'), isTrue);

      state = _word('finished', 'Finished');
      await tester.pump(const Duration(seconds: 5));
      await screen.settle();
      expect(screen.timesRead('$_at/research/runs/1'), 2);
      expect(screen.says('That does not mean there is nothing.'), isTrue);

      await tester.pump(const Duration(seconds: 20));
      expect(screen.timesRead('$_at/research/runs/1'), 2);
    });

    for (final (order, answersFirst) in const [('before', 'the renewal'), ('after', 'the page')]) {
      testWidgets('rows somebody went on to stay, with $answersFirst answered first', (
        tester,
      ) async {
        Map<String, dynamic> page(int number) {
          final kept = centerAnswer('research-runs');
          final row = (kept['data'] as List).first as Map<String, dynamic>;

          return {
            'data': [
              for (final at in const [1, 2])
                {...row, 'id': number * 10 + at, 'state': _word('running', 'Under way')},
            ],
            'meta': {
              ...kept['meta'] as Map<String, dynamic>,
              'current_page': number,
              'last_page': 2,
              'per_page': 2,
              'total': 4,
            },
          };
        }

        final (renewed, next) = (Completer<Object>(), Completer<Object>());
        var firsts = 0;
        final screen = await _open(
          tester,
          'research',
          // As tall as the handset it is read on, so that reading on in the register is reading on: the
          // next page comes while the reader is looking at the rows above it, and not from a button.
          size: const Size(390, 844),
          answers: {
            '$_at/research/runs': (Asked one) =>
                one.query['page'] == '2' ? next.future : (firsts++ == 0 ? page(1) : renewed.future),
          },
        );
        expect(screen.times('Under way'), 2);

        await tester.pump(const Duration(seconds: 5));
        expect(firsts, 2);
        await screen.readOn();

        final inOrder = order == 'before' ? [(renewed, 1), (next, 2)] : [(next, 2), (renewed, 1)];
        for (final (answer, number) in inOrder) {
          answer.complete(page(number));
          await screen.settle();
        }
        expect(screen.times('Under way'), 4);

        await tester.pump(const Duration(seconds: 20));
        await screen.settle();
        expect(firsts, 2, reason: 'a list somebody reads on in is not begun again');
        expect(screen.times('Under way'), 4);
      });
    }

    testWidgets('an answer that takes longer than the wait is waited for', (tester) async {
      final slow = Completer<Object>();
      var reads = 0;
      final under = {'state': _word('running', 'Under way'), 'ended_at': null};
      final screen = await _open(
        tester,
        'run',
        at: const {'run': '1'},
        answers: {
          '$_at/research/runs/1': (Asked _) =>
              reads++ == 0 ? _but('research-runs-one', under) : slow.future,
        },
      );

      for (var waited = 0; waited < 4; waited++) {
        await tester.pump(const Duration(seconds: 5));
      }
      expect(reads, 2);

      slow.complete(_but('research-runs-one', {'state': _word('finished', 'Finished')}));
      await screen.settle();
      expect(screen.lines, contains('Finished'));
    });

    testWidgets('that waits says why and until when, and goes on or stops', (tester) async {
      final screen = await _open(
        tester,
        'run',
        at: const {'run': '1'},
        answers: {
          '$_at/research/runs/1': _but('research-runs-one', {
            'state': _word('paused', 'Paused'),
            'reason': _word('budget_used_up', 'The budget is used up.'),
            'again_at': '2027-01-01T06:00:00+00:00',
          }),
          'POST $_at/research/runs/1/again': _refused(
            409,
            'research_is_under_way',
            'It is under way already.',
          ),
          'POST $_at/research/runs/1/stop': centerAnswer('research-runs-one'),
        },
      );
      expect(screen.lines, contains('The budget is used up.'));
      expect(screen.lines, contains('Goes on by itself: 1 Jan 2027, 09:00'));

      await screen.tap('Go on now');
      expect(screen.lines, contains('It is under way already.'));
      expect(screen.timesRead('$_at/research/runs/1'), 2, reason: 'somebody was quicker');

      await screen.tap('Stop');
      expect(screen.sent, hasLength(1), reason: 'it asks first');
      await screen.tap('Stop');
      expect(screen.sent.last, 'POST $_at/research/runs/1/stop');
    });

    testWidgets('shows a search that found nothing apart from one that was not answered', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'research',
        answers: {
          '$_at/research/searches': _rows(
            'research-searches',
            (index, row) => switch (index) {
              0 => {...row, 'hits': <dynamic>[], 'cost': '0.005', 'currency': 'USD'},
              1 => {
                ...row,
                'state': _word('failed', 'Not answered'),
                'reason': _word('not_in_time', 'It did not answer in time.'),
                'hits': <dynamic>[],
              },
              _ => row,
            },
          ),
        },
      );

      await screen.tap('Words that were sent');
      final kept = (centerAnswer('research-searches')['data'] as List).cast<Map<String, dynamic>>();
      expect(
        screen.lines,
        contains('Not answered'),
        reason: 'it is said before anything is opened',
      );
      for (final at in const [0, 1]) {
        await screen.tap('${kept[at]['words']}');
      }

      expect(screen.lines, contains('Answered. 0 hits'));
      expect(screen.says('Paid: 0.005 USD'), isTrue);
      expect(screen.lines, contains('Not answered. It did not answer in time.'));
    });
  });

  group('finds', () {
    testWidgets('a fit that is not known is said in words and never as nought', (tester) async {
      final screen = await _open(tester, 'finds');

      expect(screen.lines, contains('Not enough is known to say how well it fits.'));
      expect(screen.lines.where((line) => line.contains(': 0 of 100')), isEmpty);
      expect(screen.lines, contains('All (4)'));
    });

    testWidgets('the best that waits says that it is weak and only a trial before it is answered', (
      tester,
    ) async {
      final kept = centerAnswer('finds');
      final screen = await _open(
        tester,
        'finds',
        answers: {
          '$_at/finds': {
            ...kept,
            'data': [
              for (final one in kept['data'] as List)
                if ((one as Map)['id'] == 1)
                  {...one, 'strength': _word('weak', 'Weak'), 'is_exploratory': true},
            ],
          },
        },
      );
      final words = const Strings(Locale('en'));
      final act = screen.lines.indexOf('Look at it and answer');
      for (final key in const ['finds.weak', 'exploratory']) {
        final said = screen.lines.indexOf(words('strategy.look.$key'));
        expect(said, inInclusiveRange(0, act));
      }
    });

    testWidgets('the finds are asked for once on a tablet, where the list stands beside the lead', (
      tester,
    ) async {
      final screen = await _open(tester, 'finds', size: const Size(1024, 3000));
      expect(screen.timesRead('$_at/finds'), 1);
    });

    testWidgets('the best that waits is answered on its own page, and never on the list', (
      tester,
    ) async {
      final screen = await _open(tester, 'finds');
      expect(screen.lines, contains('Waits for your answer'));
      expect(screen.lines, isNot(contains('Confirm')));
      expect(screen.lines, isNot(contains('Refuse')));

      await screen.tap('Look at it and answer');
      expect(screen.sent, isEmpty);
      expect(screen.timesRead('$_at/finds/1'), 1);
      expect(screen.lines, contains('Confirm'));
    });

    testWidgets('who may not answer the best that waits is led to what speaks for it', (
      tester,
    ) async {
      final screen = await _open(tester, 'finds', permissions: const ['strategy.view']);
      expect(screen.lines, contains('What speaks for it and against it'));
      expect(screen.lines, isNot(contains('Look at it and answer')));
      expect(screen.lines, isNot(contains('Confirm')));
      expect(screen.lines, isNot(contains('Refuse')));
    });

    testWidgets('a strength is asked for with the rest as it was chosen', (tester) async {
      final screen = await _open(tester, 'finds', at: const {'decision': 'suggested'});
      expect(screen.lastQuery('$_at/finds'), {'decision': 'suggested', 'page': '1'});

      await screen.tap('Weak lead (1)');
      expect(screen.lastQuery('$_at/finds'), {
        'decision': 'suggested',
        'strength': 'weak',
        'page': '1',
      });
    });

    testWidgets('those of one research say so, and lead back to all', (tester) async {
      final screen = await _open(tester, 'finds', at: const {'run_id': '7'});
      expect(screen.lastQuery('$_at/finds')['run_id'], '7');
      expect(screen.lines, contains('Only what one research found.'));

      await screen.tap('Show all');
      expect(screen.lastQuery('$_at/finds').containsKey('run_id'), isFalse);
    });

    testWidgets('none at all is not the same as none that fit', (tester) async {
      final none = {...centerAnswer('finds'), 'data': <dynamic>[]};
      var screen = await _open(tester, 'finds', answers: {'$_at/finds': none});
      expect(screen.lines, contains('Nothing has been found yet.'));

      screen = await _open(
        tester,
        'finds',
        at: const {'strength': 'weak'},
        answers: {'$_at/finds': none},
      );
      expect(screen.lines, contains('Nothing fits what is chosen above.'));
    });

    testWidgets('an answer about the company before is dropped, its counts as well', (
      tester,
    ) async {
      final late = Completer<Object>();
      final others = _rows('finds', (_, row) => {...row, 'name': 'Another house', 'name_ar': null});
      (others['meta'] as Map)['strengths'] = [
        {..._word('strong', 'Strong match'), 'count': 9},
      ];
      final screen = await _open(
        tester,
        'finds',
        at: const {'run_id': '7'},
        answers: {'$_at/finds': (Asked _) => late.future, '/strategy/companies/2/finds': others},
      );
      await screen.tap('First Trading');
      await screen.tap('Second Retail');
      late.complete(centerAnswer('finds'));
      await screen.settle();

      expect(screen.lines, contains('All (9)'));
      expect(screen.lines, contains('Another house'));
      expect(screen.lines, isNot(contains('Lamia Beauty')));
      expect(
        screen.lastQuery('/strategy/companies/2/finds').containsKey('run_id'),
        isFalse,
        reason: 'the research was the other company\'s',
      );
    });

    testWidgets('a disagreement stands with both values and their sources', (tester) async {
      final screen = await _open(tester, 'find', at: const {'find': '1'});

      expect(screen.lines, contains('Sources disagree'));
      expect(screen.lines, containsAll(['5.000 KWD', '7.000 KWD']));
      expect(screen.says('market.example.test. Marketplace. Published on 1 Dec 2026'), isTrue);
    });

    testWidgets('one without a score says that it has none', (tester) async {
      final screen = await _open(
        tester,
        'find',
        at: const {'find': '1'},
        answers: {
          '$_at/finds/1': _but('finds-one', {
            'score': null,
            'relevance': null,
            'coverage': null,
            'claims': <dynamic>[],
            'places': <dynamic>[],
          }),
        },
      );

      expect(screen.lines.where((line) => line.endsWith(' of 100')), isEmpty);
      expect(screen.lines, contains('Its pages gave nothing that can be compared.'));
      expect(screen.lines, contains('It does not say where it works.'));
    });

    testWidgets('is confirmed at once, and a refusal reads the page again', (tester) async {
      final screen = await _open(
        tester,
        'find',
        at: const {'find': '1'},
        answers: {
          'POST $_at/finds/1/confirm': _refused(
            409,
            'decided_already',
            'Somebody has decided this already.',
          ),
        },
      );
      await screen.tap('Confirm');

      expect(screen.sent, ['POST $_at/finds/1/confirm']);
      expect(screen.lines, contains('Somebody has decided this already.'));
      expect(screen.timesRead('$_at/finds/1'), 2);
    });

    testWidgets('is left out only with a reason', (tester) async {
      final screen = await _open(
        tester,
        'find',
        at: const {'find': '1'},
        answers: {'POST $_at/finds/1/exclude': centerAnswer('finds-one')},
      );
      await screen.tap('Actions');
      await screen.tap('Leave out');
      await screen.tap('Leave out');
      expect(screen.sent, isEmpty);

      await screen.enter('Reason', 'A sister of ours');
      await screen.tap('Leave out');
      expect(screen.sent, ['POST $_at/finds/1/exclude']);
      expect(screen.lastBody, {'because': 'A sister of ours'});
      expect(screen.lines, contains('It is left out.'));
    });

    testWidgets('becomes one with another it may be the same as', (tester) async {
      final screen = await _open(
        tester,
        'find',
        at: const {'find': '1'},
        answers: {'POST $_at/finds/1/same-as': centerAnswer('finds-one')},
      );
      await screen.tap('It is the same');
      await screen.enter('Reason', 'One register number');
      await screen.tap('Make them one');

      expect(screen.lastBody, {'because': 'One register number', 'party_id': 6});
    });

    testWidgets('offers no answer to who may only read', (tester) async {
      final screen = await _open(
        tester,
        'find',
        at: const {'find': '1'},
        permissions: const ['strategy.view'],
      );

      for (final act in const ['Confirm', 'Actions', 'Follow', 'It is the same']) {
        expect(screen.lines, isNot(contains(act)));
      }
      expect(find.byIcon(Signs.moreDown), findsNothing);
    });
  });

  group('what is left out', () {
    testWidgets('is let in again here, and what the profile leaves out is changed there', (
      tester,
    ) async {
      final kept = centerAnswer('exclusions')['data'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'exclusions',
        answers: {
          '$_at/exclusions': _but('exclusions', {
            'in_force': [
              ...kept['in_force'] as List,
              {
                'id': null,
                'key': 'exclusion:4',
                'kind': _word('market', 'A market'),
                'name': 'Iraq',
                'from': 'profile',
              },
            ],
          }),
          'POST $_at/exclusions/1/lift': {'data': <String, dynamic>{}},
        },
      );
      expect(screen.lines, contains('Left out by the profile'));
      expect(screen.lines, contains('Open the profile'));
      expect(screen.times('Let in again'), 1);

      await screen.tap('Let in again');
      expect(screen.sent, ['POST $_at/exclusions/1/lift']);
      expect(screen.lines, contains('sister.example.test is let in again.'));
    });

    testWidgets('is read on where there is more of it than one page', (tester) async {
      Map<String, dynamic> page(int number, String name, {bool lifted = false}) {
        final data = centerAnswer('exclusions')['data'] as Map<String, dynamic>;
        final one = ((data[lifted ? 'lifted' : 'in_force'] as List).single as Map)
            .cast<String, dynamic>();

        return {
          'data': {
            ...data,
            'in_force': [
              if (!lifted) {...one, 'id': number * 10, 'name': name},
            ],
            'lifted': [
              if (lifted) {...one, 'id': number * 10, 'name': name},
            ],
          },
          'meta': {'total': 2, 'in_force': 1, 'lifted': 1, 'current_page': number, 'last_page': 2},
        };
      }

      final screen = await _open(
        tester,
        'exclusions',
        answers: {
          '$_at/exclusions': (Asked asked) => asked.query['page'] == '2'
              ? page(2, 'old.example.test', lifted: true)
              : page(1, 'first.example.test'),
        },
      );
      expect(screen.lines, contains('first.example.test'));
      expect(screen.lines, contains('1 of 2 are listed here.'));

      await screen.tap('Show the next ones');
      expect(screen.says('are listed here.'), isFalse);
      expect(screen.lines, contains('first.example.test'));
      await screen.tap('No longer left out (1)');
      expect(screen.lines, contains('old.example.test'));
    });

    testWidgets('is added with its reason, and the refusal stays on the form', (tester) async {
      final screen = await _open(
        tester,
        'exclusions',
        answers: {'POST $_at/exclusions': _refused(422, 'not_a_site', 'This is no site.')},
      );
      await screen.tap('Leave something out');
      await screen.tap('Kind');
      await screen.tap('A site');
      await screen.enter('Name', 'sister');
      await screen.enter('Reason', 'Ours');
      await screen.tap('Leave out');

      expect(screen.lastBody, {'kind': 'domain', 'name': 'sister', 'because': 'Ours'});
      expect(screen.lines, contains('This is no site.'));
    });
  });

  group('watchlists', () {
    testWidgets('a new list goes with everything the server asks for', (tester) async {
      final screen = await _open(
        tester,
        'watchlists',
        answers: {'POST $_at/watchlists': (201, centerAnswer('watchlists-one'))},
      );
      await screen.tap('New list');
      await screen.enter('Name of the list', 'Rivals');
      await screen.tap('About');
      await screen.tap('A brand');
      await screen.tap('A brand');
      await screen.tap('Rosalie');
      await screen.tap('Make the list');

      expect(screen.lastBody, {
        'name': 'Rivals',
        'about': 'brand',
        'about_key': 'brand:1',
        'priority': 'normal',
        'tells_from': 'major',
        'threshold': '5',
        'languages': ['ar', 'en'],
        'countries': <dynamic>[],
        'left_out': <dynamic>[],
        'follows_suggestions': false,
      });
    });

    testWidgets('without any list no change can have been seen, and it says so', (tester) async {
      final screen = await _open(
        tester,
        'watchlists',
        answers: {
          '$_at/watchlists': {...centerAnswer('watchlists'), 'data': <dynamic>[]},
          '$_at/watch-changes': {...centerAnswer('watch-changes'), 'data': <dynamic>[]},
        },
      );

      expect(
        screen.lines,
        contains('There is no list yet. Make one for a brand, a market or a rival.'),
      );
      expect(screen.lines, contains('Nothing is followed yet, so nothing can have changed.'));
    });

    testWidgets('the things on a list are counted in the form Arabic asks for', (tester) async {
      const said = {
        0: 'بلا عناصر',
        1: 'عنصر واحد',
        2: 'عنصران',
        10: '10 عناصر',
        11: '11 عنصراً',
        99: '99 عنصراً',
        100: '100 عنصر',
        111: '111 عنصراً',
      };
      final row = (centerAnswer('watchlists')['data'] as List).first as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'watchlists',
        locale: 'ar',
        size: const Size(400, 30000),
        answers: {
          '$_at/watchlists': {
            ...centerAnswer('watchlists'),
            'data': [
              for (final count in said.keys) {...row, 'id': count + 1, 'items': count},
            ],
          },
        },
      );

      final lines = [
        for (final line in screen.lines) line.replaceAll(RegExp('[\u2066-\u2069]'), ''),
      ];
      for (final words in said.values) {
        expect(
          lines.where((line) => line.split('. ').contains(words)),
          hasLength(1),
          reason: words,
        );
      }
    });

    testWidgets('a changed list is sent whole with the version that was read', (tester) async {
      final screen = await _open(
        tester,
        'watchlist',
        at: const {'watchlist': '2'},
        answers: {
          'PUT $_at/watchlists/2': _refused(409, 'changed_since', 'It was changed meanwhile.'),
        },
      );
      await screen.tap('Actions');
      await screen.tap('Change the list');
      await screen.tap('Save');

      expect(screen.lastBody, {
        'name': 'Rivals in Kuwait',
        'about': 'brand',
        'about_key': 'brand:1',
        'owner_id': '2',
        'priority': 'normal',
        'tells_from': 'major',
        'threshold': '5',
        'pages_a_month': '300',
        'languages': ['ar', 'en'],
        'countries': ['KW'],
        'left_out': ['ads.example.test'],
        'follows_suggestions': true,
        'version': 1,
      });
      expect(screen.lines, contains('It was changed meanwhile.'));
    });

    testWidgets('a suggestion is taken up where it stands', (tester) async {
      final screen = await _open(
        tester,
        'watchlist',
        at: const {'watchlist': '2'},
        answers: {
          for (final id in const [1, 2, 3, 4, 5, 6])
            'POST $_at/watched/$id/state': centerAnswer('watched-one'),
        },
      );
      expect(screen.lines, contains('It offers Lipstick.'));
      await screen.tap('Follow');

      expect(screen.sent, hasLength(1));
      expect(screen.sent.single, endsWith('/state'));
      expect(screen.lastBody, {'state': 'watched'});
    });

    testWidgets('something new is followed by its page or by its words', (tester) async {
      final screen = await _open(
        tester,
        'watchlist',
        at: const {'watchlist': '2'},
        answers: {'POST $_at/watchlists/2/items': (201, centerAnswer('watched-one'))},
      );
      await screen.tap('Follow something');
      await screen.tap('What is followed');
      await screen.tap('Competitor');
      await screen.enter('Name', 'Lamia');
      expect(screen.lines, contains('Words to search for'));
      await screen.enter('Address of the page', 'https://lamia.example.test');
      expect(screen.lines, isNot(contains('Words to search for')));
      await screen.tap('Follow');

      expect(screen.lastBody, {
        'kind': 'competitor',
        'name': 'Lamia',
        'address': 'https://lamia.example.test',
      });
    });

    testWidgets('a list is paused only with a reason', (tester) async {
      final screen = await _open(
        tester,
        'watchlist',
        at: const {'watchlist': '2'},
        answers: {'POST $_at/watchlists/2/state': centerAnswer('watchlists-one')},
      );
      await screen.tap('Actions');
      await screen.tap('Pause');
      await screen.tap('Pause');
      expect(screen.sent, isEmpty);

      await screen.enter('Reason', 'Until the fair');
      await screen.tap('Pause');
      expect(screen.lastBody, {'state': 'paused', 'because': 'Until the fair'});
    });

    testWidgets('nothing is offered to who may only read', (tester) async {
      final screen = await _open(
        tester,
        'watchlist',
        at: const {'watchlist': '2'},
        permissions: const ['strategy.view'],
      );

      for (final act in const ['Follow something', 'Actions', 'Follow', 'Not needed']) {
        expect(screen.lines, isNot(contains(act)));
      }
    });

    testWidgets('a change shows what it rests on', (tester) async {
      final screen = await _open(tester, 'watchlists');
      await screen.tap(
        screen.lines.firstWhere((line) => line.contains('went from') || line.contains('4.000')),
      );
      await screen.tap('What it rests on');

      expect(screen.timesRead('$_at/watch-changes/1'), 1);
      expect(screen.lines, contains('“Velvet Lipstick: 4.000 KWD”'));
    });
  });

  group('one thing that is followed', () {
    testWidgets('a moment read of a page is told by the day of the business', (tester) async {
      await _open(tester, 'watched', at: const {'item': '4'});
      final words = LookWords(tester.element(find.byType(Scaffold).last));
      expect(words.value({'value': '2026-12-30T22:30:00Z'}), contains('31 Dec 2026'));
      expect(words.value({'value': '2026-12-30'}), contains('30 Dec 2026'));
    });

    final kept = centerAnswer('watched-one')['data'] as Map<String, dynamic>;

    testWidgets('what is not on the page any more says so, and is no nought', (tester) async {
      final now = kept['now'] as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'now': {...now, 'facts': <dynamic>[], 'unclear': 2},
          }),
        },
      );

      expect(screen.lines, contains('Not on the page now'));
      expect(screen.lines, contains('5.000 KWD'));
      expect(screen.lines, contains('Left aside because the page was not clear about them: 2'));
    });

    testWidgets('leads with what it is now, and tells every step it took to there', (tester) async {
      final handle = tester.ensureSemantics();
      final change = (kept['history'] as List).single as Map<String, dynamic>;
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'changes_in_all': 2,
            'history': [
              change,
              {
                ...change,
                'id': 900,
                'before': '6',
                'now': '5',
                'percent': '-16.67',
                'seen_before_at': '2026-11-01T09:00:00+00:00',
                'observed_at': '2026-11-20T09:00:00+00:00',
              },
            ],
          }),
        },
      );

      expect(screen.lines, contains('Before: 5.000 KWD'));
      expect(
        find.bySemanticsLabel(
          RegExp(
            r'Every step it took.*1 Nov 2026.*6\.000.*20 Nov 2026.*5\.000.*25 Dec 2026.*4\.000',
            dotAll: true,
          ),
        ),
        findsOneWidget,
      );
      // Another product on the same page has one line of its own.
      expect(screen.lines, contains('Matte Lipstick'));
      expect(screen.times('Matte Lipstick'), 1);
      handle.dispose();
    });

    testWidgets('on a list that rests leads to the list, for who may only read as well', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        permissions: const ['strategy.view'],
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'list': {...kept['list'] as Map<String, dynamic>, 'state': _word('paused', 'Paused')},
          }),
        },
      );

      expect(screen.lines, contains('Its list is not followed now, so this is not looked at.'));
      expect(screen.times('List: '), 1);
      expect(screen.lines, isNot(contains('Actions')));
    });

    testWidgets('that nobody could look at says when it was tried and when it was seen', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'stands': _word('cannot', 'Cannot be followed'),
            'seen_at': '2026-12-02T08:00:00+00:00',
            'last': {
              'came_to': _word('blocked', 'Blocked'),
              'reason': _word('asks_for_a_guard', 'It asks for a check.'),
              'asked_at': '2026-12-24T08:00:00+00:00',
              'failures': 3,
            },
            'list': {...kept['list'] as Map<String, dynamic>, 'state': _word('paused', 'Paused')},
          }),
        },
      );

      expect(screen.lines, contains('Seen: 2 Dec 2026, 11:00'));
      expect(screen.lines, contains('Last tried 24 Dec 2026, 11:00: It asks for a check.'));
      expect(screen.lines, contains('Its list is not followed now, so this is not looked at.'));
      expect(screen.lines, isNot(contains('Look now')));
    });

    testWidgets('its words are withheld from who may not read the sources', (tester) async {
      const why = 'Its words are read by who may see the sources.';
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        permissions: const ['strategy.view'],
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'way': _word('search', 'By searching'),
            'words': null,
            'withheld': _word('words_need_the_sources', why),
            'searches': null,
            'now': {
              'found': 45,
              'new': 0,
              'read': 3,
              'waiting': 2,
              'known': 1,
              'pages': ['https://a.example.test/'],
            },
          }),
        },
      );

      expect(screen.times(why), 1, reason: 'in place of its searches');
      await screen.tap('How it is followed');
      expect(screen.times(why), 2, reason: 'as its words, and in place of its searches');
      expect(screen.lines, contains('Named and not read yet'));
      expect(screen.lines.where((line) => line.endsWith('are shown here.')), isEmpty);
    });

    for (final (known, found, said) in const [
      (3, 8, null),
      (200, 2, '3 of 200 are shown here.'),
      (null, 8, null),
    ]) {
      testWidgets('of ${known ?? 'an unknown number of'} kept pages, $found found last, it says '
          '${said ?? 'nothing of others'}', (tester) async {
        final pages = [
          for (final at in const [1, 2, 3]) 'https://news.example.test/$at',
        ];
        final screen = await _open(
          tester,
          'watched',
          at: const {'item': '4'},
          answers: {
            '$_at/watched/4': _but('watched-one', {
              'way': _word('search', 'By searching'),
              'before': null,
              'now': {
                'found': found,
                'new': 0,
                'read': 0,
                'waiting': 0,
                'known': ?known,
                'pages': pages,
              },
            }),
          },
        );

        for (final page in pages) {
          expect(find.text(page), findsOneWidget);
        }
        expect(screen.lines.where((line) => line.endsWith('are shown here.')), [?said]);
      });
    }

    testWidgets('a law says its state and leads to the compliance center', (tester) async {
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          '$_at/watched/4': _but('watched-one', {
            'way': _word('law', 'By the compliance center'),
            'now': {
              'law': {
                'code': 'unknown',
                'said': {'text': 'Nobody has looked into it.', 'text_ar': 'لم يُنظر فيه.'},
              },
              'references': 0,
              'as_of': null,
            },
            'before': null,
          }),
        },
      );

      expect(screen.lines, contains('Nobody has looked into it.'));
      expect(screen.lines, contains('No change yet'));
    });

    testWidgets('has the rest of its history one press away, and each change once', (tester) async {
      final first = ((centerAnswer('watched-one')['data'] as Map)['history'] as List).single as Map;
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          '$_at/watched/4': _but('watched-one', {'changes_in_all': 3}),
          '$_at/watch-changes': {
            'data': [
              first,
              for (final id in [901, 902])
                {
                  ...first,
                  'id': id,
                  'said': {'text': 'Change $id', 'text_ar': 'تغيّر $id'},
                },
            ],
            'meta': {'current_page': 2, 'last_page': 2, 'total': 3},
          },
        },
      );
      expect(screen.lines, contains('1 of 3 are listed here.'));

      await screen.tap('Show the next ones');
      final asked = screen.asked.lastWhere((one) => one.path == '$_at/watch-changes');
      expect(asked.query, containsPair('page', '2'));
      expect(asked.query, containsPair('item_id', '4'));
      expect(screen.lines, contains('Change 901'));
      expect(screen.lines, contains('Change 902'));
      expect(screen.says('are listed here.'), isFalse);
    });

    testWidgets('is looked at when somebody asks, and changed without what it is', (tester) async {
      final screen = await _open(
        tester,
        'watched',
        at: const {'item': '4'},
        answers: {
          'POST $_at/watched/4/look': (202, centerAnswer('watched-one')),
          'PUT $_at/watched/4': centerAnswer('watched-one'),
        },
      );
      await screen.tap('Look now');
      expect(screen.sent, ['POST $_at/watched/4/look']);
      expect(screen.lines, contains('It is looked at in a moment.'));

      await screen.tap('Actions');
      await screen.tap('Change');
      await screen.tap('What can be added later');
      await screen.enter('Hours between two visits', '24');
      await screen.tap('Save');
      expect(screen.lastBody, {
        'name': 'Velvet Lipstick at Lamia',
        'asked_hours': '24',
        'owner_id': '2',
      });
    });
  });

  group('coverage', () {
    testWidgets('counts what is followed and not what is suggested', (tester) async {
      final screen = await _open(tester, 'coverage');

      expect(screen.lines, containsAllInOrder(['1', 'seen on time of 3 followed']));
      expect(screen.says('Not tried yet'), isTrue);
    });

    testWidgets('the first nobody can open is looked at again from here, as from its own page', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'coverage',
        answers: {'POST $_at/watched/6/look': (202, centerAnswer('watched-one'))},
      );
      await screen.tap('Look now');
      expect(screen.sent, ['POST $_at/watched/6/look']);
      expect(screen.lines, contains('It is looked at in a moment.'));

      final reader = await _open(tester, 'coverage', permissions: const ['strategy.view']);
      expect(reader.lines, contains('A shop that is gone'));
      expect(reader.lines, isNot(contains('Look now')));

      // Nor where its list rests: nothing on it is looked at, here as on its own page.
      final items = (centerAnswer('coverage')['data'] as Map)['items'] as List;
      final resting = await _open(
        tester,
        'coverage',
        answers: {
          '$_at/coverage': _but('coverage', {
            'items': [
              for (final item in items.cast<Map<String, dynamic>>())
                {
                  ...item,
                  'list': {
                    ...item['list'] as Map<String, dynamic>,
                    'state': _word('paused', 'Paused'),
                  },
                },
            ],
          }),
        },
      );
      expect(resting.lines, contains('A shop that is gone'));
      expect(resting.lines, isNot(contains('Look now')));
    });

    testWidgets('what the last try came to is said, also where it was seen as it was', (
      tester,
    ) async {
      final items = (centerAnswer('coverage')['data'] as Map)['items'] as List;
      final seen = items.cast<Map<String, dynamic>>().firstWhere((one) => one['seen_at'] != null);
      Future<LegalScreen> tried(Object? askedAt, String stands) => _open(
        tester,
        'coverage',
        answers: {
          '$_at/coverage': _but('coverage', {
            'items': [
              {
                ...seen,
                'stands': _word(stands, stands),
                'last': {
                  'asked_at': askedAt,
                  'came_to': _word('unchanged', 'Read, and not changed'),
                  'reason': null,
                },
              },
            ],
          }),
        },
      );

      expect((await tried(seen['seen_at'], 'fresh')).says('Read, and not changed'), isTrue);
      expect((await tried('2026-01-02T09:00:00Z', 'late')).says('Read, and not changed'), isTrue);
      expect((await tried(seen['seen_at'], 'paused')).says('Read, and not changed'), isTrue);
      expect((await tried(seen['seen_at'], 'suggested')).says('Read, and not changed'), isFalse);
    });

    testWidgets('of suggestions alone does not say that none was seen', (tester) async {
      final items = (centerAnswer('coverage')['data'] as Map)['items'] as List;
      final screen = await _open(
        tester,
        'coverage',
        answers: {
          '$_at/coverage': _but('coverage', {
            'stands': [
              {..._word('suggested', 'Suggested'), 'count': 1},
            ],
            'items': [items.last],
          }),
        },
      );

      expect(screen.says('0 of 0'), isFalse);
      expect(screen.says('Nothing is followed yet'), isTrue);
    });

    testWidgets('opens on the state a link names, and shows all where none stands so', (
      tester,
    ) async {
      var screen = await _open(tester, 'coverage', at: const {'stands': 'cannot'});
      expect(screen.lines, contains('A shop that is gone'));
      expect(screen.lines, isNot(contains('Velvet Lipstick at Lamia')));

      screen = await _open(tester, 'coverage', at: const {'stands': 'held'});
      expect(screen.lines, contains('Velvet Lipstick at Lamia'));
    });
  });

  group('a state the kept answers do not hold', () {
    testWidgets('what is left out is explained to who may add nothing', (tester) async {
      const said = 'Sites, companies and words that research neither opens nor suggests.';
      for (final permissions in const [
        _all,
        ['strategy.view'],
      ]) {
        final screen = await _open(tester, 'exclusions', permissions: permissions);
        expect(screen.times(said), 1);
      }
    });

    testWidgets('a run that took no step yet says so under its steps', (tester) async {
      final screen = await _open(
        tester,
        'run',
        at: const {'run': '1'},
        answers: {
          '$_at/research/runs/1': _but('research-runs-one', {'steps_in_order': <dynamic>[]}),
        },
      );
      expect(screen.lines, contains('Steps'));
    });

    testWidgets('what was looked for stands where what may be asked could not be read', (
      tester,
    ) async {
      final screen = await _open(tester, 'research', answers: {'$_at/research': 500});
      expect(screen.lines, contains('Try again'));
      expect(screen.lines, contains('What each search found'));
    });
  });
}
