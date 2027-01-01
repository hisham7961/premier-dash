/// The questions whether two are one on the phone: both sides, what speaks for it, one answer for several, and
/// nothing to decide where a side is not shown.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/links/match_parts.dart' show QuestionInHand;
import 'package:premier_dashboard/ui/screens/enterprise/links/match_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/links/matches_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/links/thing_screen.dart';

import 'enterprise_screen.dart';

Map<String, dynamic> _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
Map<String, dynamic> _word(String key, String title) => {'key': key, 'title': _said(title)};
Map<String, dynamic> _money(String value) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
};

Map<String, dynamic> _part(int id, String name, String origin) => {
  'id': id,
  'hidden': false,
  'origin': _said(origin),
  'calls': _said('Product p$id'),
  'name': name,
  'seen_at': '2026-12-20T08:00:00+00:00',
  'is_there': true,
  'link': null,
  'values': [
    {'key': 'price', 'title': _said('Price'), 'type': 'figure', 'value': _money('5.000')},
  ],
};

const _hidden = {
  'id': 13,
  'hidden': true,
  'origin': {'text': 'Odoo (Books)', 'text_ar': 'أودو (Books)'},
  'calls': null,
  'name': null,
  'is_there': null,
  'link': null,
  'values': <Object>[],
};

Map<String, dynamic> _match(int id, [Map<String, dynamic> over = const {}]) => {
  'id': id,
  'kind': 'product',
  'state': _word('proposed', 'Waiting for an answer'),
  'rule': _word('like_name', 'A similar name'),
  'sureness': _word('likely', 'Likely'),
  'worth': _money('120.000'),
  'thing': 40 + id,
  'name': _said('Rose cream $id'),
  'lock_version': 3,
  'may_decide': true,
  'ours': [_part(10 + id, 'Rose cream $id', 'Store of invention')],
  'theirs': [_part(20 + id, 'Rose creme $id', 'Second store')],
  'for': [
    {
      'code': 'like_name',
      'title': _said('Similar name'),
      'ours': 'Rose cream',
      'theirs': 'Rose creme',
    },
  ],
  'against': <Object>[],
  ...over,
};

const _at = '/enterprise/companies/1';

void main() {
  testWidgets('a row of the queue says what both sides hold, where their names do not say it', (
    tester,
  ) async {
    Map<String, dynamic> question(int id, String amount) => _match(id, {
      'for': [
        {
          'code': 'same_amount',
          'title': _said('Same amount'),
          'ours': '$amount KWD',
          'theirs': '$amount KWD',
        },
      ],
    });
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MatchesScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.match'],
      answers: {
        '$_at/matches': {
          'data': [question(1, '410.500'), question(2, '77.250'), question(3, '18.125')],
          'meta': {'page': 1, 'last_page': 1, 'total': 3},
        },
      },
    );

    expect(screen.says('77.250'), isTrue, reason: screen.lines.join('\n'));
    expect(screen.says('18.125'), isTrue);
  });

  testWidgets(
    'a row says what both sides hold also where their records say it: nobody sees those here',
    (tester) async {
      Map<String, dynamic> side(int id) => {
        ..._part(id, 'Rose cream', 'Store of invention'),
        'values': [
          {'key': 'sku', 'title': _said('SKU'), 'type': 'code', 'value': 'RC-$id'},
        ],
      };
      Map<String, dynamic> question(int id) => _match(id, {
        'rule': _word('same_sku', 'The same SKU'),
        'ours': [side(id)],
        'theirs': [side(id)],
        'for': [
          {'code': 'same_sku', 'title': _said('Same SKU'), 'ours': 'RC-$id', 'theirs': 'RC-$id'},
        ],
      });
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => MatchesScreen(auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.match'],
        answers: {
          '$_at/matches': {
            'data': [question(1), question(2), question(3)],
            'meta': {'page': 1, 'last_page': 1, 'total': 3},
          },
        },
      );

      for (final sku in ['RC-1', 'RC-2', 'RC-3']) {
        expect(screen.says(sku), isTrue, reason: screen.lines.join('\n'));
      }
    },
  );

  testWidgets(
    'an open question says by which rule it was found, and two currencies as two amounts',
    (tester) async {
      Map<String, dynamic> side(int id, String currency) => {
        ..._part(id, 'Brand words', 'Store of invention'),
        'values': [
          {
            'key': 'budget_day',
            'title': _said('A day'),
            'type': 'figure',
            'value': {..._money('45.250'), 'currency': currency},
          },
        ],
      };
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => MatchScreen(1, auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.match'],
        answers: {
          '$_at/matches/1': {
            'data': {
              ..._match(1, {
                'rule': _word('campaign_words', 'Orders and visits name the campaign'),
                'ours': [side(11, 'KWD')],
                'theirs': [side(21, 'USD')],
              }),
              'touches': {'keys': 1, 'money': <Object>[], 'rests': <Object>[]},
            },
          },
        },
      );

      expect(screen.says('Orders and visits name the campaign'), isTrue);
      expect(screen.says('KWD'), isTrue);
      expect(screen.says('USD'), isTrue);
    },
  );

  testWidgets('the question asked first says how sure it is, over what speaks for it', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => MatchesScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.match'],
      answers: {
        '$_at/matches': {
          'data': [_match(1), _match(2)],
          'meta': {'page': 1, 'last_page': 1, 'total': 2},
        },
      },
    );

    expect(
      find.descendant(of: find.byType(QuestionInHand), matching: find.text('Likely')),
      findsOneWidget,
    );
  });

  testWidgets('where the queue could not be read it can still be looked for once more', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MatchesScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.match'],
      answers: const {'$_at/matches': 500},
    );

    expect(screen.says('Look again now'), isTrue, reason: screen.lines.join('\n'));
  });

  testWidgets(
    'the queue answers in one go what goes together, and leaves out what something speaks against',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => MatchesScreen(auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.match'],
        answers: {
          '$_at/matches': {
            'data': [
              _match(1),
              _match(2),
              _match(3, {
                'against': [
                  {
                    'code': 'price_differs',
                    'title': _said('Prices far apart'),
                    'ours': null,
                    'theirs': null,
                  },
                  {
                    'code': 'day_differs',
                    'title': _said('Days far apart'),
                    'ours': '2026-11-04',
                    'theirs': '2026-11-23',
                  },
                ],
              }),
            ],
            'meta': {
              'page': 1,
              'last_page': 1,
              'total': 3,
              'kinds': [
                {'key': 'product', 'title': _said('Products'), 'open': 3},
              ],
              'sureness': <Object>[],
            },
          },
          'POST $_at/matches/several': {'data': <Object>[]},
        },
      );

      expect(screen.says('Is Rose cream 1 the same as Rose creme 1?'), isTrue);
      expect(screen.says('Prices far apart'), isTrue);
      expect(screen.says('4 Nov 2026'), isTrue);
      expect(screen.says('2026-11'), isFalse);
      final boxes = tester.widgetList<Checkbox>(find.byType(Checkbox)).toList();
      expect([for (final one in boxes) one.onChanged != null], [true, true, false]);

      for (final nth in [0, 1]) {
        await tester.tap(find.byType(Checkbox).at(nth));
        await screen.settle();
      }
      expect(screen.says('2 questions chosen'), isTrue);
      await screen.tap('Yes, they are one');
      await screen.enter('Why', 'The packs were laid side by side');
      await screen.send('Yes, they are one');

      final sent =
          screen.asked.lastWhere((one) => one.path.endsWith('/matches/several')).body! as Map;
      expect(sent['yes'], isTrue);
      expect(sent['matches'], [
        {'id': 1, 'lock_version': 3},
        {'id': 2, 'lock_version': 3},
      ]);
    },
  );

  testWidgets(
    'a question says what a yes moves, and is not answered by whoever is not shown a side',
    (tester) async {
      final touches = {
        'keys': 1,
        'money': [
          {'dataset': _said('Orders of a store'), 'amount': _money('120.000'), 'rows': 4},
        ],
        'rests': [_said('One page shows it.')],
      };
      var screen = await openEnterprise(
        tester,
        page: (auth, filters) => MatchScreen(1, auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.match'],
        answers: {
          '$_at/matches/1': {
            'data': {..._match(1), 'other_thing': 60, 'touches': touches},
          },
        },
      );
      for (final words in [
        'Yes, they are one',
        'Second store',
        'Orders of a store',
        '1 record moves',
        'One page shows it.',
        'What the other one is made of',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }

      await tester.pumpWidget(const SizedBox());
      screen = await openEnterprise(
        tester,
        page: (auth, filters) => MatchScreen(1, auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.match'],
        answers: {
          '$_at/matches/1': {
            'data': {
              ..._match(1, {
                'may_decide': false,
                'theirs': [_hidden],
              }),
              'other_thing': null,
              'touches': touches,
            },
          },
        },
      );
      expect(screen.says('Not shown to you'), isTrue);
      expect(screen.says('Yes, they are one'), isFalse);
    },
  );

  testWidgets('under another company a question says whose it is, and one press brings it back', (
    tester,
  ) async {
    late FiltersController chosen;
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) {
        chosen = filters;

        return MatchScreen(1, auth: auth, filters: filters);
      },
      permissions: const ['enterprise.view', 'enterprise.match'],
      answers: {
        '$_at/matches/1': {
          'data': {..._match(1), 'other_thing': 60},
        },
        '/enterprise/companies/2/matches/1': 404,
      },
    );
    expect(screen.says('Second store'), isTrue);
    chosen.enterprise.chooseCompany(2);
    await tester.pumpAndSettle();
    expect(screen.says('This belongs to '), isTrue);
    expect(screen.says('Second store'), isFalse);
    await screen.tap('See it under that company');
    expect(screen.says('Second store'), isTrue);
  });

  testWidgets('a thing shows its parts and its decisions, in Arabic', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ThingScreen(41, auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.match'],
      locale: 'ar',
      answers: {
        '$_at/things/41': {
          'data': {
            'id': 41,
            'kind': 'product',
            'name': _said('Rose cream'),
            'lock_version': 3,
            'joined_into': null,
            'questions': <Object>[],
            'parts': [
              for (final id in [11, 12])
                {
                  ..._part(id, 'Rose cream', 'Second store'),
                  'rule': _word('same_sku', 'The same SKU'),
                  'sureness': _word('certain', 'Certain'),
                  'since': '2026-12-20T08:00:00+00:00',
                },
            ],
            'changes': [
              {
                'id': 5,
                'act': _word('join', 'Joined'),
                'why': _said('The same SKU'),
                'by': null,
                'at': '2026-12-20T08:00:00+00:00',
                'may_undo': true,
                'lock_version': 3,
              },
            ],
          },
        },
      },
    );
    for (final words in ['السجلات التي تنتمي إليه', 'ع Certain', 'القرارات']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // What may be done about a decision stands under it, in sight.
    expect(screen.says('تراجع'), isTrue);
  });

  testWidgets('one that went into another leads on to that one, and says no count of its own', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ThingScreen(41, auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.match'],
      answers: {
        '$_at/things/41': {
          'data': {
            'id': 41,
            'kind': 'product',
            'name': _said('Rose cream'),
            'lock_version': 4,
            'joined_into': 7,
            'questions': <Object>[],
            'parts': <Object>[],
            'changes': <Object>[],
          },
        },
      },
    );
    for (final words in ['Rose cream', 'This one became part of another.', 'Open that one']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    for (final words in ['Records that belong to it', 'Nobody has decided anything about it']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });
}
