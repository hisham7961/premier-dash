/// What the pages of the center tell since its pieces know of each other: the word that was said of a party
/// that became another one, the answer somebody gave before a question was asked again, the plan an incident
/// led to, and the days and the companies a figure of a brief is about.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show FoldRow;
import 'package:premier_dashboard/ui/screens/analytics_screens.dart' show FinanceScreen;
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart' show FormSheet;
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/former.dart';
import 'package:premier_dashboard/ui/screens/strategy/parts/hangs.dart';
import 'package:premier_dashboard/ui/screens/strategy/plans/work_part.dart' show WorkRows;
import 'package:premier_dashboard/ui/screens/strategy/strategy_modules.dart';

import 'legal_screen.dart';
import 'strategy_screen.dart';

const _at = '/strategy/companies/1';
const _pages = {
  'strategy.rivals': 'open',
  'strategy.rival': 'open',
  'strategy.rivalsCompare': 'open',
  'strategy.rivalsChanges': 'open',
  'strategy.pipeline': 'open',
  'strategy.opportunity': 'open',
  'strategy.papers': 'open',
  'strategy.paper': 'open',
  'strategy.markets': 'open',
  'strategy.market': 'open',
  'strategy.gaps': 'open',
  'strategy.expansion': 'open',
  'strategy.entry': 'open',
  'strategy.partners': 'open',
  'strategy.partner': 'open',
  'strategy.guardians': 'open',
  'strategy.incidents': 'open',
  'strategy.incident': 'open',
  'strategy.plans': 'open',
  'strategy.plan': 'open',
  'strategy.presence': 'open',
  'strategy.presenceSite': 'open',
  'strategy.presenceAdvice': 'open',
  'strategy.reputation': 'open',
  'finance': 'open',
};
const _all = [
  'strategy.view',
  'strategy.view_finance',
  'strategy.prepare',
  'strategy.approve',
  'strategy.evaluate_sources',
  'finance.view',
];

Map<String, dynamic> _said(String en, [String ar = 'جملة']) => {'text': en, 'text_ar': ar};
Map<String, dynamic> _coded(String value, String en, [String ar = 'كلمة']) => {
  'value': value,
  'label': _said(en, ar),
};

/// The answer of the server under [name], with these of its fields as a test wants them.
Map<String, dynamic> _with(String name, Map<String, Object?> over) {
  final answer = centerAnswer(name);
  (answer['data'] as Map).addAll(over);

  return answer;
}

Map<String, dynamic> _data(String name) =>
    (centerAnswer(name)['data'] as Map).cast<String, dynamic>();

Future<LegalScreen> _open(
  WidgetTester tester,
  String page,
  Map<String, String> at,
  Map<String, Object> answers, {
  List<String> permissions = _all,
  String locale = 'en',
  bool isHard = false,
}) => openStrategy(
  tester,
  page: (auth, filters) => strategyModule(page)!.opens(auth, filters, at),
  pages: _pages,
  answers: {'$_at/markets/choices': centerAnswer('markets-choices'), ...answers},
  permissions: permissions,
  locale: locale,
  size: isHard ? const Size(320, 14000) : const Size(390, 9000),
  textScale: isHard ? 2 : 1,
  brightness: isHard ? Brightness.dark : Brightness.light,
);

/// Who they are lies under its name on the record of a competitor, and is opened as a hand would.
Future<LegalScreen> _who(Future<LegalScreen> opened) async {
  final screen = await opened;
  await screen.tap('Who they are to us');

  return screen;
}

Iterable<Asked> _sent(LegalScreen screen) => screen.asked.where((one) => one.method != 'GET');

Map<String, Object> _rival({bool isDisputed = true}) => {
  '$_at/rival-changes': centerAnswer('rival-changes'),
  '$_at/rival-comparisons': centerAnswer('rival-comparisons'),
  '$_at/rivals/1': _with('rivals-one', {
    'tax': 'included',
    'shipping': 'unknown',
    'terms': {
      'said_by': 'Huda Salem',
      'said_at': '2026-09-02T09:00:00+00:00',
      'disputed': isDisputed ? ['tax'] : <String>[],
      'also_said': [
        {
          'tax': 'excluded',
          'shipping': 'unknown',
          'scope': 'Skin care',
          'by': null,
          'at': '2026-08-20T09:00:00+00:00',
        },
      ],
    },
    'kind': {
      ..._data('rivals-one')['kind'] as Map,
      'also_said': [
        {
          'value': 'direct',
          'label': _said('Direct competitor'),
          'because': 'They sell the same shampoo.',
          'by': 'Omar Zayed',
          'at': '2026-08-11T09:00:00+00:00',
        },
      ],
    },
    'fit': {
      ..._data('rivals-one')['fit'] as Map,
      'out_of_date': _said('Worked out before two competitors were joined into this one.'),
    },
  }),
};

/// One match two people settled differently.
Map<String, dynamic> _matches() {
  final answer = centerAnswer('rival-matches');
  final row = ((answer['data'] as List).first as Map).cast<String, dynamic>();

  return {
    ...answer,
    'data': [
      {
        ...row,
        'state': _coded('suggested', 'Nobody checked it'),
        'is_disputed': true,
        'confidence': {
          'level': 'low',
          'because': [_said('Two people decided otherwise about it.')],
        },
        'also_said': [
          {
            'value': 'refused',
            'label': _said('Not the same'),
            'because': 'Another size',
            'by': 'Omar Zayed',
            'at': '2026-08-11T09:00:00+00:00',
          },
        ],
      },
    ],
    'meta': {...answer['meta'] as Map, 'total': 1},
  };
}

final _before = [
  {
    'state': _coded('set_aside', 'Set aside', 'موضوع جانباً'),
    'by': 'Huda Salem',
    'at': '2026-07-01T09:00:00+00:00',
    'because': 'It was under repair.',
  },
  {
    'state': _coded('confirmed', 'Confirmed', 'مؤكد'),
    'by': null,
    'at': '2026-06-01T09:00:00+00:00',
    'because': null,
  },
];

final _twins = [
  {
    'id': 7,
    'title': 'Hotels in Kuwait',
    'title_ar': 'فنادق في الكويت',
    'stage': _coded('exploring', 'Being looked into', 'قيد البحث'),
    'link': '/strategy/pipeline/7?entity=1',
  },
];

Map<String, Object> _chance({bool isWaiting = false}) => {
  '$_at/opportunities/1': _with('opportunities-one', {
    'stage': _coded('exploring', 'Being looked into'),
    'twins': _twins,
    if (isWaiting) 'joined_to': 7,
  }),
  '$_at/opportunities/choices': centerAnswer('opportunities-choices'),
};

final _plans = [
  {
    'link_id': 1,
    'plan_id': 3,
    'plan': 'Growth 2027',
    'plan_state': _coded('draft', 'A draft'),
    'item': 'initiative',
    'item_key': 'campaign',
    'name': 'Autumn campaign',
    'stands': {..._coded('held_up', 'Held up'), 'on': '2026-10-01', 'due_on': '2026-11-15'},
    'role': 'led_to',
    'link': '/strategy/plans/3?entity=1',
  },
  {
    'link_id': 2,
    'plan_id': 4,
    'plan': 'Savings',
    'plan_state': _coded('in_force', 'In force'),
    'item': 'objective',
    'item_key': 'gone',
    'name': null,
    'stands': null,
    'role': 'led_to',
    'link': '/strategy/plans/4?entity=1',
  },
];

Map<String, Object> _incident(Map<String, Object?> over) => {
  '$_at/guard/incidents/1': _with('guard-incidents-one', over),
  '$_at/guard/incidents/1/course': centerAnswer('guard-incidents-one-course'),
};

Map<String, Object> _partner() {
  final checks = [
    for (final one in _data('partners-one')['checks'] as List) (one as Map).cast<String, dynamic>(),
  ];

  return {
    '$_at/partners/2': _with('partners-one', {
      'checks': [
        {
          ...checks.first,
          'also_said': [
            {
              'answer': _coded('no', 'No', 'لا'),
              'note': 'The licence had lapsed',
              'by': 'Omar Zayed',
              'at': '2026-08-11T09:00:00+00:00',
            },
          ],
        },
        ...checks.skip(1),
      ],
      'also_said': [
        {
          'capacity': null,
          'note': 'Has a cold store',
          'contact': null,
          'by': null,
          'at': '2026-08-12T09:00:00+00:00',
        },
      ],
    }),
    '$_at/papers': centerAnswer('papers'),
  };
}

/// The pages of this file as a hard day leaves them.
Map<String, (String, Map<String, String>, Map<String, Object>)> _everyPage() => {
  'a competitor': ('strategy.rival', const {'party': '1'}, _rival()),
  'the matches': (
    'strategy.rivalsCompare',
    const {'view': 'matches'},
    {'$_at/rival-matches': _matches(), '$_at/rivals': centerAnswer('rivals')},
  ),
  'an opportunity': ('strategy.opportunity', const {'opportunity': '1'}, _chance()),
  'an incident': (
    'strategy.incident',
    const {'incident': '1'},
    _incident({'plans': _plans, 'plans_withheld': 1}),
  ),
  'a partner': ('strategy.partner', const {'party': '2'}, _partner()),
  'a gap': (
    'strategy.gaps',
    const {'gap': '1'},
    {
      '$_at/market-gaps/1': _with('market-gaps-one', {'answered_before': _before}),
    },
  ),
};

void main() {
  for (final MapEntry(key: name, value: (page, at, answers)) in _everyPage().entries) {
    testWidgets('$name reads from right to left, narrow, with large text and in the dark', (
      tester,
    ) async {
      final screen = await _open(tester, page, at, answers, locale: 'ar', isHard: true);
      expect(tester.takeException(), isNull);
      expect(screen.driftingFigures(), isEmpty);
      expect(screen.lines.where((line) => line.contains('strategy.')), isEmpty);
    });
  }

  group('of a competitor that two became', () {
    testWidgets('it says whose word the terms are, what else was said and by whom', (tester) async {
      final screen = await _who(_open(tester, 'strategy.rival', const {'party': '1'}, _rival()));
      expect(screen.says('Said by Huda Salem on'), isTrue);
      expect(screen.times('Said before they were joined'), 2);
      expect(screen.says('Skin care'), isTrue);
      expect(screen.says('Said by somebody on'), isTrue);
      expect(screen.says('They sell the same shampoo.'), isTrue);
      expect(screen.says('new prices are kept without saying'), isTrue);
      expect(screen.says('Holds where a page does not say it itself.'), isFalse);
    });

    testWidgets('terms nobody disputes hold where a page says nothing', (tester) async {
      final screen = await _who(
        _open(tester, 'strategy.rival', const {'party': '1'}, _rival(isDisputed: false)),
      );
      expect(screen.says('Holds where a page does not say it itself.'), isTrue);
      expect(screen.says('new prices are kept without saying'), isFalse);
    });

    testWidgets('a term with two answers is told with both, and the other term as it is', (
      tester,
    ) async {
      final screen = await _who(_open(tester, 'strategy.rival', const {'party': '1'}, _rival()));
      expect(
        screen.says(
          'Two answers stand against each other: Tax included, Without tax. Delivery not stated.',
        ),
        isTrue,
      );
      expect(screen.lines, isNot(contains('Tax included. Delivery not stated.')));
    });

    testWidgets('two answers on a term are known before anything is opened', (tester) async {
      const waits = 'Two answers stand against each other';
      for (final isDisputed in [true, false]) {
        final screen = await _open(tester, 'strategy.rival', const {
          'party': '1',
        }, _rival(isDisputed: isDisputed));

        expect(screen.says(waits), isDisputed);
      }
    });

    testWidgets('two answers on a term are settled by nobody who did not choose one', (
      tester,
    ) async {
      final screen = await _who(
        _open(
          tester,
          'strategy.rival',
          const {'party': '1'},
          {
            ..._rival(),
            'PATCH $_at/rivals/1': const {'data': <String, dynamic>{}},
          },
        ),
      );
      await tester.tap(find.text('Actions').last);
      await screen.settle();
      await screen.tap('Terms of their prices');
      expect(screen.says('Tax included, Without tax. What is chosen here settles it.'), isTrue);
      await screen.enter('What they compete in', 'Skin care');
      await screen.tap('Save');
      expect(_sent(screen), isEmpty);

      await screen.tap('Tax');
      await screen.tap('Without tax');
      await screen.tap('Save');
      expect(_sent(screen).single.body, {
        'scope': 'Skin care',
        'tax': 'excluded',
        'shipping': 'unknown',
      });
    });

    testWidgets('a kind that was worked out before says so, and one a person said does not', (
      tester,
    ) async {
      const before = 'Of before they were joined.';
      for (final (isSaid, worked, times) in [
        (false, 'direct', 1),
        (true, 'direct', 0),
        (true, 'indirect', 1),
      ]) {
        final screen = await _who(
          _open(
            tester,
            'strategy.rival',
            const {'party': '1'},
            {
              ..._rival(),
              '$_at/rivals/1': _with('rivals-one', {
                'kind': {
                  ..._data('rivals-one')['kind'] as Map,
                  'value': 'direct',
                  'is_said_by_a_person': isSaid,
                  'worked_out': worked,
                  'out_of_date': _said(before),
                },
              }),
            },
          ),
        );
        expect(screen.times(before), times, reason: '$isSaid $worked');
      }
    });

    testWidgets('its row in the list says that closeness and kind are of before', (tester) async {
      const before = 'Of before they were joined.';
      final answer = centerAnswer('rivals');
      final row = ((answer['data'] as List).first as Map).cast<String, dynamic>();
      for (final (fit, isSaid, says) in [
        ({...?row['fit'] as Map?, 'value': '60', 'out_of_date': _said(before)}, true, true),
        (null, false, true),
        (null, true, false),
      ]) {
        final screen = await _open(tester, 'strategy.rivals', const {}, {
          '$_at/rival-changes': centerAnswer('rival-changes'),
          '$_at/rivals': {
            ...answer,
            'data': [
              {
                ...row,
                'fit': fit,
                'kind': {
                  ...row['kind'] as Map,
                  'is_said_by_a_person': isSaid,
                  'out_of_date': _said(before),
                },
              },
            ],
          },
        });
        expect(screen.says(before), says, reason: '$fit $isSaid');
      }
    });

    testWidgets('what may follow says by itself that it is of before and was replaced', (
      tester,
    ) async {
      final about = (_data('rival-outlooks-one-effect')['about'] as Map).cast<String, dynamic>();
      Future<LegalScreen> shown(Map<String, Object?> over) => _open(
        tester,
        'strategy.rivalsChanges',
        const {'outlook': '5'},
        {
          '$_at/rival-outlooks/5/effect': _with('rival-outlooks-one-effect', {
            'about': {...about, ...over},
          }),
        },
      );

      final old = await shown({
        'state': _coded('replaced', 'Replaced'),
        'settled_on': '2026-10-02',
        'out_of_date': _said('Worked out before two were joined.'),
      });
      expect(old.lines, contains('Worked out before two were joined.'));
      expect(old.says('Replaced. 2 Oct 2026'), isTrue);

      final current = await shown({
        'state': _coded('current', 'Stands'),
        'settled_on': null,
        'out_of_date': null,
      });
      expect(current.says('Worked out before'), isFalse);
      expect(current.says('Stands'), isFalse);
    });

    testWidgets('a closeness of before says that it is out of date', (tester) async {
      final screen = await _open(tester, 'strategy.rival', const {'party': '1'}, _rival());
      expect(screen.says('Worked out before two competitors were joined'), isTrue);
    });

    for (final (how, status, says) in [
      ('closed to the reader is not there', 403, false),
      ('that fails says so in its place', 500, true),
    ]) {
      testWidgets('what is read beside the record and $how, and the record stands whole', (
        tester,
      ) async {
        final refused = (status, <String, dynamic>{'message': 'Refused'});
        final screen = await _who(
          _open(
            tester,
            'strategy.rival',
            const {'party': '1'},
            {..._rival(), '$_at/rival-changes': refused, '$_at/rival-comparisons': refused},
          ),
        );
        expect(screen.says('Quay Goods'), isTrue);
        expect(screen.says('Said by Huda Salem on'), isTrue);
        expect(screen.says('What they offer'), isTrue);
        expect(screen.times('Try again'), says ? 2 : 0);
        expect(screen.says('Changed last'), says);
        expect(screen.says('Something went wrong'), isFalse);
        if (!says) return;

        screen.asked.clear();
        await tester.tap(find.text('Try again').first);
        await screen.settle();
        expect([for (final one in screen.asked) one.path], ['$_at/rival-changes']);
      });
    }

    testWidgets('what may follow says it is of before, and of which day', (tester) async {
      final answer = centerAnswer('rival-outlooks');
      final row = ((answer['data'] as List).first as Map).cast<String, dynamic>();
      final screen = await _open(
        tester,
        'strategy.rivalsChanges',
        const {'view': 'ahead'},
        {
          '$_at/rival-outlooks': {
            ...answer,
            'data': [
              {
                ...row,
                'worked_on': '2026-09-30',
                'out_of_date': _said('Worked out before two were joined.'),
              },
            ],
          },
        },
      );
      expect(screen.says('Worked out before two were joined.'), isTrue);
      expect(screen.says('Worked out: 30 Sep 2026'), isTrue);
    });

    testWidgets('a match two people settled differently is disputed, with why and what each said', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.rivalsCompare',
        const {'view': 'matches'},
        {'$_at/rival-matches': _matches(), '$_at/rivals': centerAnswer('rivals')},
      );
      expect(screen.says('Not the same, by Omar Zayed on'), isTrue);
      expect(screen.says('Another size'), isTrue);
      await screen.tap('Confidence: low');
      expect(screen.says('Two people decided otherwise about it.'), isTrue);
    });
  });

  group('of an opportunity that is there twice', () {
    testWidgets('a person says which goes on, and this one points to it', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        const {'opportunity': '1'},
        {
          ..._chance(),
          'POST $_at/opportunities/1/join': const {'data': <String, dynamic>{}},
        },
      );
      expect(screen.says('Say which goes on.'), isTrue);
      expect(screen.says('Hotels in Kuwait'), isTrue);
      await screen.tap('Same as another');
      await tester.tap(find.text('Join them').last);
      await screen.settle();
      expect(_sent(screen), isEmpty, reason: 'a reason is kept with it');
      await screen.enter('Reason', 'One buyer');
      await tester.tap(find.text('Join them').last);
      await screen.settle();
      expect(_sent(screen).single.body, {
        'into': 7,
        'because': 'One buyer',
        'revision': _data('opportunities-one')['revision'],
      });
    });

    testWidgets('who may only read is shown the other and offered no word on it', (tester) async {
      final screen = await _open(
        tester,
        'strategy.opportunity',
        const {'opportunity': '1'},
        {
          '$_at/opportunities/1': _with('opportunities-one', {
            'twins': _twins,
            'may': {'prepare': false, 'see_money': false, 'approve': false},
          }),
        },
        permissions: const ['strategy.view'],
      );
      expect(screen.says('Say which goes on.'), isTrue);
      expect(screen.lines, isNot(contains('Same as another')));
    });
  });

  testWidgets('a paper of before what it rests on changed says so before its outcome', (
    tester,
  ) async {
    final screen = await _open(
      tester,
      'strategy.paper',
      const {'paper': '1'},
      {
        '$_at/opportunities/papers/1': _with('opportunities-papers-one', {
          'out_of_date': _said('What this rests on has changed since it was written.'),
        }),
      },
    );
    expect(screen.lines, contains('What this rests on has changed since it was written.'));
  });

  testWidgets('a yes is asked for with the paper said to be of before, above its outcome', (
    tester,
  ) async {
    const before = 'What this rests on has changed since it was written.';
    await _open(
      tester,
      'strategy.opportunity',
      const {'opportunity': '2'},
      {
        '$_at/opportunities/2': _with('opportunities-2', {
          'papers': [
            for (final paper in _data('opportunities-2')['papers'] as List)
              {...paper as Map, 'out_of_date': _said(before)},
          ],
        }),
        '$_at/opportunities/choices': centerAnswer('opportunities-choices'),
      },
    );
    final (said, outcome) = (find.text(before), find.text('What was asked for is met'));
    expect(said, findsWidgets);
    expect(tester.getTopLeft(said.first).dy, lessThan(tester.getTopLeft(outcome.first).dy));
    expect(
      tester.getTopLeft(said.first).dy,
      lessThan(tester.getTopLeft(find.text('Approve').first).dy),
    );
  });

  testWidgets('a paper whose last day is over says it in the list and gives no other outcome', (
    tester,
  ) async {
    final answer = centerAnswer('opportunities-papers');
    final row = ((answer['data'] as List).first as Map).cast<String, dynamic>();
    final screen = await _open(tester, 'strategy.papers', const {}, {
      '$_at/opportunities/papers': {
        ...answer,
        'data': [
          {
            ...row,
            'verdict': {..._coded('out_of_date', 'Out of date'), 'withheld': false},
            'out_of_date': _said('What this rests on has changed since it was written.'),
          },
        ],
      },
    });
    expect(screen.lines, contains('Out of date'));
    expect(screen.lines, contains('What this rests on has changed since it was written.'));
  });

  group('the plans an incident led to', () {
    testWidgets('say which piece of work, how far it is and by when', (tester) async {
      final screen = await _open(tester, 'strategy.incident', const {
        'incident': '1',
      }, _incident({'plans': _plans}));
      expect(screen.lines, containsAll(['Growth 2027', 'Held up', 'Work: Autumn campaign']));
      expect(screen.says('The plan: A draft'), isTrue);
      expect(screen.says('Due 15 Nov 2026'), isTrue);
      expect(screen.says('a part this version no longer has'), isTrue);
      expect(screen.says('The work of a plan does not end an incident.'), isTrue);
    });

    testWidgets('that are withheld are not told as none', (tester) async {
      final screen = await _open(tester, 'strategy.incident', const {
        'incident': '1',
      }, _incident({'plans': <Object>[], 'plans_withheld': 2}));
      expect(screen.says('No plan came out of it yet.'), isFalse);
      expect(find.byType(HangsOnPlans), findsOneWidget);
    });

    testWidgets('are none where nothing came of it yet', (tester) async {
      final screen = await _open(tester, 'strategy.incident', const {
        'incident': '1',
      }, _incident({'plans': <Object>[], 'plans_withheld': 0}));
      expect(screen.says('No plan came out of it yet.'), isTrue);
    });
  });

  group('where a partner is judged', () {
    testWidgets('the papers of the company are read, and brought on the web', (tester) async {
      final screen = await _open(tester, 'strategy.partner', const {'party': '2'}, _partner());
      await screen.tap('Papers');
      final paper = (centerAnswer('papers')['data'] as List).first as Map;
      expect(screen.lines, contains('${paper['title']}'));
      expect(screen.says('a paper is brought there'), isTrue);
    });

    testWidgets('who judges nobody is asked for no papers', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partner',
        const {'party': '2'},
        {'$_at/partners/2': centerAnswer('partners-one')},
        permissions: const ['strategy.view'],
      );
      expect(screen.asked.where((one) => one.path.endsWith('/papers')), isEmpty);
    });

    testWidgets('papers that did not come take nothing else away', (tester) async {
      final screen = await _open(
        tester,
        'strategy.partner',
        const {'party': '2'},
        {..._partner(), '$_at/papers': 500},
      );
      expect(screen.says('No paper was brought yet.'), isFalse);
      expect(screen.says('points are settled'), isTrue);
    });

    testWidgets('it is told what was answered and written before two were joined', (tester) async {
      final screen = await _open(tester, 'strategy.partner', const {'party': '2'}, _partner());
      expect(screen.says('before two partners were joined: No, by Omar Zayed on'), isTrue);
      expect(screen.says('The licence had lapsed'), isTrue);
      expect(screen.says('Has a cold store'), isTrue);
      expect(screen.says('Somebody, 12 Aug 2026'), isTrue);
    });
  });

  group('a question that is asked again', () {
    final pages = <String, (String, Map<String, String>, Map<String, Object>)>{
      'a gap': (
        'strategy.gaps',
        const {'gap': '1'},
        {
          '$_at/market-gaps/1': _with('market-gaps-one', {'answered_before': _before}),
        },
      ),
      'a finding of a site': (
        'strategy.presenceSite',
        const {'site': '1', 'finding': '2'},
        {
          '$_at/presence/findings/2': _with('presence-findings-one', {'answered_before': _before}),
          '$_at/presence/evidence': centerAnswer('presence-evidence'),
        },
      ),
      'advice': (
        'strategy.presenceAdvice',
        const {'advice': '1'},
        {
          '$_at/presence/advice/1': _with('presence-advice-one', {'answered_before': _before}),
        },
      ),
      'a paper on going in': (
        'strategy.entry',
        const {'entry': '1'},
        {
          '$_at/market-entries/1': _with('market-entries-one', {'answered_before': _before}),
        },
      ),
    };
    for (final MapEntry(key: name, value: (page, at, answers)) in pages.entries) {
      testWidgets('$name shows who answered it before, and that it does not cover it now', (
        tester,
      ) async {
        final screen = await _open(tester, page, at, answers);
        await screen.tap('Answered before');
        expect(screen.says('An earlier answer does not cover it now.'), isTrue);
        expect(screen.says('Set aside by Huda Salem on 1 Jul 2026'), isTrue);
        expect(screen.says('It was under repair.'), isTrue);
        expect(screen.says('Confirmed on 1 Jun 2026'), isTrue);
      });
    }

    testWidgets('nothing is said where nobody answered before', (tester) async {
      final screen = await _open(
        tester,
        'strategy.gaps',
        const {'gap': '1'},
        {
          '$_at/market-gaps/1': _with('market-gaps-one', {'answered_before': <Object>[]}),
        },
      );
      expect(find.byType(FormerAnswers), findsOneWidget);
      expect(screen.says('Answered before'), isFalse);
    });
  });

  testWidgets('the day of a piece of work is no later than today where the company is', (
    tester,
  ) async {
    // The server says it is still the ninth where they work, whatever day the phone is on.
    final screen = await _open(
      tester,
      'strategy.plan',
      const {'plan': '1', 'tab': 'work'},
      {
        '$_at/plans/1': centerAnswer('plans-1'),
        '$_at/plans/1/roadmap': _with('plans-one-roadmap', {'today': '2026-02-09'}),
        '$_at/plans/1/scorecard': centerAnswer('plans-one-scorecard'),
      },
    );
    // What is known of a piece of work stands under its row.
    await tester.tap(
      find
          .descendant(
            of: find.descendant(of: find.byType(WorkRows), matching: find.byType(FoldRow)),
            matching: find.byType(InkWell),
          )
          .first,
    );
    await screen.settle();
    await tester.tap(find.text('Say how far it is').first);
    await screen.settle();
    final form = tester.widget<FormSheet>(find.byType(FormSheet));
    final day = form.asks(const {}).firstWhere((ask) => ask.name == 'on');
    expect(day.to, DateTime.utc(2026, 2, 9));
  });

  group('the years of a market', () {
    testWidgets('that were measured are written out beneath the picture, the newest first', (
      tester,
    ) async {
      final screen = await _open(
        tester,
        'strategy.market',
        const {'market': '3'},
        {
          '$_at/markets/3': centerAnswer('markets-one'),
          '$_at/markets/3/series': centerAnswer('markets-one-series'),
          '$_at/markets/3/facts': centerAnswer('markets-one-facts'),
          '$_at/markets/3/offers': centerAnswer('markets-one-offers'),
        },
      );
      await screen.tap('Years that were measured');
      final years = screen.lines.where(RegExp(r'^20\d\d$').hasMatch).join(' ');
      expect(years, contains('2025 2024 2023 2022 2021'));
    });
  });

  group('a figure of a brief', () {
    const books = [
      Company(id: 1, name: 'A', displayName: 'A'),
      Company(id: 2, name: 'B', displayName: 'B'),
      Company(id: 3, name: 'C', displayName: 'C'),
    ];
    FiltersController standing({bool canCombine = true}) => FiltersController()
      ..setCanCombine(canCombine)
      ..setAvailable(books, landing: const [1]);
    const days = {'range': 'custom', 'start': '2026-05-01', 'end': '2026-05-31'};

    testWidgets('leads to its page with its companies and its days', (tester) async {
      late FiltersController view;
      final screen = await openStrategy(
        tester,
        pages: _pages,
        permissions: _all,
        answers: const {
          '/finance': {'data': <String, dynamic>{}},
        },
        otherwise: const {'data': <String, dynamic>{}},
        page: (auth, filters) {
          view = filters
            ..setCanCombine(true)
            ..setAvailable(books, landing: const [1]);

          return Builder(
            builder: (context) => TextButton(
              onPressed: legalLink(
                context,
                '/finance?companies=2,3&range=custom&start=2026-05-01&end=2026-05-31',
                auth: auth,
                filters: filters,
              ),
              child: const Text('Net sales'),
            ),
          );
        },
      );
      await screen.tap('Net sales');
      expect(find.byType(FinanceScreen), findsOneWidget);
      expect(view.companyIds, {2, 3});
      final asked = screen.asked.firstWhere((one) => one.path == '/finance');
      expect(asked.query, containsPair('start', '2026-05-01'));
      expect(asked.query, containsPair('end', '2026-05-31'));
    });

    test('is about its own companies, and following it stores no choice', () {
      final filters = standing();
      var chosen = 0;
      var told = 0;
      filters
        ..onCompaniesChosen = ((_) => chosen++)
        ..addListener(() => told++)
        ..follow({...days, 'companies': '2,3'});
      expect(filters.companyIds, {2, 3});
      expect(
        (filters.preset, filters.customStart, filters.customEnd),
        ('custom', DateTime(2026, 5), DateTime(2026, 5, 31)),
      );
      expect(chosen, 0);
      expect(told, 1);
    });

    testWidgets('is no way for whoever may not add its companies', (tester) async {
      final ways = <String, bool>{};
      await openStrategy(
        tester,
        pages: _pages,
        permissions: _all,
        answers: const {},
        page: (auth, filters) {
          filters
            ..setCanCombine(false)
            ..setAvailable(books, landing: const [1]);

          return Builder(
            builder: (context) {
              for (final of in ['companies=2,3&', 'companies=9&', 'companies=3&', '']) {
                ways[of] =
                    legalLink(
                      context,
                      '/finance?${of}range=last_90_days',
                      auth: auth,
                      filters: filters,
                    ) !=
                    null;
              }

              return const SizedBox();
            },
          );
        },
      );
      expect(ways, {
        'companies=2,3&': false,
        'companies=9&': false,
        'companies=3&': true,
        '': true,
      });
    });

    test('takes its days and its companies together or neither', () {
      for (final (canCombine, companies) in [(false, '2,3'), (true, '2,9'), (true, 'x')]) {
        final filters = standing(canCombine: canCombine);
        final before = filters.signature;
        filters.follow({...days, 'companies': companies});
        expect(filters.signature, before, reason: companies);
      }
    });

    test('of a company that is not theirs, or of several they may not add, keeps their own', () {
      final filters = standing()..follow(const {'companies': '2,9'});
      expect(filters.companyIds, {1});
      expect((standing(canCombine: false)..follow(const {'companies': '2,3'})).companyIds, {1});
      expect((standing(canCombine: false)..follow(const {'companies': '3'})).companyIds, {3});
      expect((standing()..follow(const {'companies': 'x'})).companyIds, {1});
    });

    test('days that are none, or end before they begin, are not taken', () {
      final filters = standing();
      final before = filters.signature;
      filters
        ..follow(const {'range': 'custom', 'start': '2026-05-31', 'end': '2026-05-01'})
        ..follow(const {'range': 'custom', 'start': 'May'})
        ..follow(const {'range': 'no_such_range'});
      expect(filters.signature, before);
      filters.follow(const {'range': 'last_90_days'});
      expect(filters.preset, 'last_90_days');
    });
  });
}
