/// Where money does not agree on the phone: the cases each in its currency, one case and what a person decides,
/// and the way from an order to its money.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Tile;
import 'package:premier_dashboard/ui/screens/enterprise/ties/case_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ties/cases_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ties/money_parts.dart' show sidesSaid;
import 'package:premier_dashboard/ui/screens/enterprise/ties/money_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ties/tolerances_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/ties/way_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String key, String title) => {'key': key, 'title': _said(title)};
_Json _sum(String value, [String currency = 'KWD']) => {
  'state': 'ok',
  'value': value,
  'currency': currency,
  'decimals': currency == 'KWD' ? 3 : 2,
};

_Json _side(String kind, String title, String key, [_Json over = const {}]) => {
  'kind': _word(kind, title),
  'place': 'Store of invention',
  'hidden': false,
  'gone': false,
  'origin': 'source:4',
  'key': key,
  'name': '#$key',
  'day': '2026-12-01',
  'amount': _sum('300.000'),
  ...over,
};

final _payout = _side('payout', 'Payout', 'P1');
final _movement = _side('movement', 'Bank movement', '91', {
  'origin': 'source:9',
  'name': 'REF 5512',
  'amount': _sum('294.000'),
});

_Json _row(int id, [_Json over = const {}]) => {
  'id': id,
  'lock_version': 2,
  'kind': _word('payout_bank', 'Payout and bank'),
  'state': _word('open', 'Open'),
  'reason': _word('fee', 'A fee nobody told'),
  'about': {..._payout, 'number': 1},
  'expected': _sum('300.000'),
  'observed': _sum('294.000'),
  'difference': _sum('6.000'),
  'days': 3,
  'due_on': null,
  'waits_for_a_second': false,
  ...over,
};

_Json _tie([_Json over = const {}]) => {
  'id': 31,
  'state': _word('proposed', 'Waits for an answer'),
  'from': _payout,
  'to': _movement,
  'amount': _sum('294.000'),
  'rate': null,
  'for': [
    {'key': 'day', 'title': _said('Within the days a payout takes'), 'said': '2 days'},
  ],
  'against': <Object>[],
  'decided_by': null,
  'why': null,
  ...over,
};

_Json _one([_Json over = const {}]) => {
  ..._row(5),
  'side': _payout,
  'tolerance': _sum('0.001'),
  'tolerance_version': null,
  'parts': <Object>[],
  'way': [
    {'key': 'fee', 'title': _said('Fees'), 'amount': _sum('6.000')},
  ],
  'gross': _sum('306.000'),
  'notes': <Object>[],
  'closes': _said('A movement of 6 KWD, or a fee that explains it.'),
  'ties': [_tie()],
  'more_ties': false,
  'rests': [_said('Cash of the month')],
  'choices': <Object>[],
  'steps': [
    {
      'id': 1,
      'what': _word('opened', 'Opened'),
      'reason': _word('fee', 'A fee nobody told'),
      'at': '2026-12-03T08:00:00Z',
      'by': null,
      'why': null,
      'expected': _sum('300.000'),
      'observed': _sum('294.000'),
    },
  ],
  'accepted': null,
  'request': null,
  'may': {'decide': true},
  ...over,
};

final _request = {
  'id': 88,
  'what': _word('enterprise.case.accept', 'Accept a difference'),
  'by': 'Invented Person',
  'at': '2026-12-04',
  'why': 'The bank keeps it',
  'digest': 'abc',
  'may_answer': true,
  'is_mine': false,
};

const _at = '/enterprise/companies/1';
const _deciding = ['enterprise.view', 'enterprise.reconcile'];

void main() {
  testWidgets('the cases stand each in its currency, and whoever only reads starts nothing', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CasesScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/cases': {
          'data': [
            _row(5),
            _row(6, {
              'about': {..._side('order', 'Order', 'x'), 'key': null, 'number': 12},
              'difference': _sum('40.00', 'SAR'),
              'observed': null,
              'waits_for_a_second': true,
            }),
          ],
          'meta': {
            'page': 1,
            'last_page': 1,
            'total': 2,
            'kinds': [
              {'key': 'payout_bank', 'title': _said('Payout and bank'), 'count': 2, 'open': 2},
            ],
            'open': [
              {'count': 1, 'amount': _sum('6.000')},
              {'count': 1, 'amount': _sum('40.00', 'SAR')},
            ],
            'explained': 7,
            'states': [_word('unsettled', 'Not settled')],
          },
        },
      },
    );

    for (final words in [
      'Payout #P1',
      '12 records of',
      'A fee nobody told',
      'Nothing yet',
      'On its way',
      'Waits for a second person',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('46.000'), isFalse, reason: 'two currencies were added');
    expect(
      screen.asked.where((one) => one.path == '$_at/cases'),
      hasLength(1),
      reason: 'the lead that comes with the answer had the list asked again',
    );
    expect(screen.says('Compare now'), isFalse);
  });

  testWidgets('with nothing open the page says so, and leads to what was settled', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CasesScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view', 'enterprise.reconcile'],
      answers: {
        '$_at/cases': {
          'data': <Object>[],
          'meta': {
            'page': 1,
            'last_page': 1,
            'total': 0,
            'kinds': <Object>[],
            'open': <Object>[],
            'explained': 0,
            'states': [_word('unsettled', 'Not settled'), _word('settled', 'Settled')],
          },
        },
      },
    );

    for (final words in ['Nothing is open', 'Compare now', 'State: Settled']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Kind'), isFalse, reason: 'there is nothing to narrow');
  });

  testWidgets('two sides of one amount are said in one line', (tester) async {
    const strings = Strings(Locale('en'));
    expect(sidesSaid(strings, _row(5)), hasLength(2));
    final same = sidesSaid(strings, _row(5, {'observed': _sum('300.000')}));
    expect(same.single, allOf(contains('Expected, seen'), contains('300.000')));
  });

  testWidgets('where what is tied did not come, its second try stands clear of the search', (
    tester,
  ) async {
    await openEnterprise(
      tester,
      page: (auth, filters) => MoneyScreen(auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {'$_at/money/agreed': 500},
    );

    final again = find.ancestor(of: find.text('Try again'), matching: find.byType(InkWell)).first;
    final search = find.ancestor(of: find.text('Follow one number'), matching: find.byType(Tile));
    expect(tester.getRect(again).bottom, lessThan(tester.getRect(search.first).top));
  });

  testWidgets('one case is accepted with a reason, and two records are tied from their own ends', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CaseScreen(5, auth: auth, filters: filters),
      permissions: _deciding,
      answers: {
        '$_at/cases/5': {
          'data': _one({
            'ties': <Object>[],
            'choices': [
              {..._movement, 'end': 'to'},
            ],
          }),
        },
        'POST $_at/cases/5/accept': {'data': <String, Object>{}},
        'POST $_at/money/ties': {'data': <String, Object>{}},
      },
    );

    for (final words in [
      'A movement of 6 KWD',
      'What was kept back',
      'Cash of the month',
      'It could be one of these',
      'REF 5512',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // What happened to it lies under its own name.
    await screen.tap('What happened');
    expect(screen.says('Opened'), isTrue);
    await screen.tap('Accept the difference');
    await screen.enter('Why', 'The bank keeps it');
    await screen.send('Accept the difference');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/cases/5/accept')).body, {
      'why': 'The bank keeps it',
      'lock_version': 2,
    });

    await screen.tap('Tie');
    await screen.enter('Why', 'The slip names it');
    await screen.send('Tie');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/money/ties')).body, {
      'from': {'kind': 'payout', 'origin': 'source:4', 'key': 'P1'},
      'to': {'kind': 'movement', 'origin': 'source:9', 'key': '91'},
      'why': 'The slip names it',
    });
  });

  testWidgets('a case says that its record is there no more', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CaseScreen(5, auth: auth, filters: filters),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/cases/5': {
          'data': _one({
            'side': {..._payout, 'gone': true, 'amount': null},
          }),
        },
      },
    );

    expect(screen.says('No longer there'), isTrue);
  });

  testWidgets('a record beyond those shown on its way says itself what it is', (tester) async {
    final start = _side('order', 'Order', '1001', {'gone': true});
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => WayScreen(
        kind: 'order',
        origin: 'source:4',
        number: '1001',
        auth: auth,
        filters: filters,
      ),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/money/way/order/source%3A4/1001': {
          'data': {
            'start': start,
            'sale': null,
            'levels': <Object>[],
            'ties': <Object>[],
            'cases': <Object>[],
          },
        },
      },
    );

    expect(screen.says('No longer there'), isTrue);
  });

  testWidgets('what waits for a second person is answered with exactly what was read', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CaseScreen(5, auth: auth, filters: filters),
      permissions: _deciding,
      answers: {
        '$_at/cases/5': {
          'data': _one({'request': _request}),
        },
        'POST $_at/cases/requests/88/approve': {'data': <String, Object>{}},
      },
    );

    expect(screen.says('Accept the difference'), isFalse);
    expect(screen.says('Take them apart'), isFalse);
    await screen.tap('Approve');
    await screen.send('Approve');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/88/approve')).body, {
      'seen_digest': 'abc',
    });
  });

  testWidgets(
    'from an order to the bank, with what is hidden said and nothing left out in silence',
    (tester) async {
      final start = _side('order', 'Order', '1001');
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => WayScreen(
          kind: 'order',
          origin: 'source:4',
          number: '1001',
          auth: auth,
          filters: filters,
        ),
        permissions: const ['enterprise.view'],
        answers: {
          '$_at/money/way/order/source%3A4/1001': {
            'data': {
              'start': start,
              'sale': {
                'words': [
                  {
                    'key': 'agreed',
                    'title': _said('Agreed'),
                    'hidden': false,
                    'amounts': [_sum('300.000')],
                    'state': _word('sure', 'Sure'),
                  },
                  {
                    'key': 'claimed',
                    'title': _said('Claimed by campaigns'),
                    'hidden': true,
                    'amounts': <Object>[],
                    'state': _word('none', 'None'),
                  },
                ],
                'same': 1,
              },
              'levels': [
                {
                  'key': 0,
                  'count': 1,
                  'sides': [start],
                },
                {
                  'key': 1,
                  'count': 60,
                  'sides': [_payout],
                },
              ],
              'ties': [
                _tie({'state': _word('tied', 'Tied')}),
              ],
              'cases': [_row(5)],
            },
          },
        },
      );

      for (final words in [
        'Order #1001',
        'Claimed by campaigns',
        'Not shown to you',
        'One other order is the same sale',
        'And 59 more',
        'REF 5512',
        'A fee nobody told',
      ]) {
        expect(screen.says(words), isTrue, reason: words);
      }
    },
  );

  testWidgets('a question on the way is answered by whoever may, and by nobody else', (
    tester,
  ) async {
    for (final may in [true, false]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => WayScreen(
          kind: 'order',
          origin: 'source:4',
          number: '1001',
          auth: auth,
          filters: filters,
        ),
        permissions: _deciding,
        answers: {
          '$_at/money/way/order/source%3A4/1001': {
            'data': {
              'start': _side('order', 'Order', '1001'),
              'sale': null,
              'levels': <Object>[],
              'ties': [_tie()],
              'cases': <Object>[],
              'may': {'decide': may},
            },
          },
          'POST $_at/money/ties/31/confirm': {'data': <String, Object>{}},
        },
      );

      expect(screen.says('Waits for an answer'), isTrue);
      // The question stands open with both answers in sight.
      expect(screen.says('Yes, tie them'), may);
      expect(screen.says('Take them apart'), may);

      if (may) {
        await screen.tap('Yes, tie them');
        await screen.enter('Why', 'The amount is that of this order');
        await screen.send('Yes, tie them');
        expect(screen.asked.lastWhere((one) => one.path.endsWith('/ties/31/confirm')).body, {
          'why': 'The amount is that of this order',
        });
      }
    }
  });

  testWidgets('a number finds its records, and what cannot be tied is told with its reason', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => MoneyScreen(auth: auth, filters: filters, number: '1001'),
      permissions: const ['enterprise.view'],
      answers: {
        '$_at/money/find': {
          'data': [_side('order', 'Order', '1001')],
        },
        '$_at/money/agreed': {
          'data': [
            {
              'dataset': _word('payouts', 'Payouts'),
              'currency': 'KWD',
              'count': 3,
              'amount': _sum('900.000'),
              'tied': 2,
              'tied_amount': _sum('600.000'),
              'cannot': 1,
              'cannot_amount': _sum('300.000'),
              'why': _said('No movements of an account were read.'),
            },
          ],
          'meta': {'from': '2026-12-01', 'to': '2026-12-26'},
        },
      },
    );

    for (final words in [
      'Order #1001',
      'Cannot be tied',
      'No movements of an account were read.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(find.byType(TextField), findsOneWidget);
  });

  testWidgets('a difference that may pass is proposed in the currency it stands in', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => TolerancesScreen(auth: auth, filters: filters),
      permissions: _deciding,
      answers: {
        '$_at/cases/tolerances': {
          'data': {
            'rules': [
              {
                'key': 'by_hand',
                'title': _said('Decided by one person'),
                'now': null,
                'proposed': null,
                'versions': 0,
              },
            ],
            'requests': [
              {
                ..._request,
                'amount': _sum('6.000'),
                'case': 5,
                'may_answer': false,
                'is_mine': true,
              },
            ],
          },
        },
        'POST $_at/cases/tolerances': {'data': <String, Object>{}},
      },
    );

    expect(screen.says('Nothing: always two people'), isTrue);
    expect(screen.says('Open the case'), isTrue);
    expect(screen.says('Approve'), isFalse);
    await screen.tap('Propose another');
    await screen.enter('Up to', '2.000');
    await screen.enter('Why', 'The provider rounds');
    await screen.send('Propose another');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'kind': 'by_hand',
      'amount': '2.000',
      'currency': 'KWD',
      'why': 'The provider rounds',
    });
  });

  testWidgets('a kind says what may pass of it and who approved it, and is pressed for another', (
    tester,
  ) async {
    Map<String, Object?> rule(String key, String name, {String? now, String? proposed}) => {
      'key': key,
      'title': _said(name),
      'versions': 1,
      for (final (since, amount) in [('now', now), ('proposed', proposed)])
        since: amount == null
            ? null
            : {
                'amount': _sum(amount),
                'percent': since == 'now' ? '1.5' : null,
                'why': 'It keeps its fee',
                'approved_by': 'Invented Person',
                'since': '2026-11-04',
              },
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => TolerancesScreen(auth: auth, filters: filters),
      permissions: _deciding,
      answers: {
        '$_at/cases/tolerances': {
          'data': {
            'rules': [
              rule('by_hand', 'Decided by one person', now: '20.000', proposed: '30.000'),
              rule('order_invoice', 'Order and invoice'),
              rule('payout_bank', 'Payout and bank', now: '2.000'),
              rule('cod', 'Cash on delivery', proposed: '1.250'),
            ],
            'requests': <Object>[],
          },
        },
        'POST $_at/cases/tolerances': {'data': <String, Object>{}},
      },
    );

    expect(screen.says('of 3 kinds have an amount of their own'), isTrue);
    expect(screen.says('or 1.5%, approved by: Invented Person, 4 Nov 2026'), isTrue);
    // Both that wait for a second person say so and take no other amount until it is answered.
    expect(find.textContaining('Waits for a second person'), findsNWidgets(2));
    expect(screen.says('Propose another'), isFalse);

    await screen.tap('Order and invoice');
    await screen.enter('Up to', '0.500');
    await screen.enter('Why', 'Rounded on the paper');
    await screen.send('Propose another');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'kind': 'order_invoice',
      'amount': '0.500',
      'currency': 'KWD',
      'why': 'Rounded on the paper',
    });
  });
}
