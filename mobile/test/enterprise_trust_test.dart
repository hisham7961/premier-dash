/// What contradicts and what changed on the phone, one contradiction with its answer, and who is believed with
/// what a change would do to a month.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/trust/authority_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/trust/believed.dart';
import 'package:premier_dashboard/ui/screens/enterprise/trust/conflict_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/trust/questions_screen.dart';

import 'enterprise_screen.dart';

Map<String, dynamic> _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
Map<String, dynamic> _money(String value) => {
  'state': 'ok',
  'value': value,
  'currency': 'KWD',
  'decimals': 3,
};

const _at = '/enterprise/companies/1/trust';
const _may = ['enterprise.view', 'enterprise.view_trust', 'enterprise.set_authority'];

Map<String, dynamic> get _conflict => {
  'id': 5,
  'kind_title': _said('One source says two things'),
  'state': 'open',
  'state_title': _said('Open'),
  'dataset_title': _said('Orders of a store'),
  'key': '1001',
  'day': '2026-05-04',
  'is_material': true,
  'weight': _said('A figure rests on it'),
  'source': 'Store of invention',
  'other_source': null,
};

Map<String, dynamic> _list(List<Object> data, {bool may = true}) => {
  'data': data,
  'meta': {
    'page': 1,
    'last_page': 1,
    'total': data.length,
    'may_decide': may,
    'datasets': <Object>[],
  },
};

void main() {
  testWidgets('both lists say which figures rest on it, and take what somebody found', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => QuestionsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/conflicts': _list([_conflict]),
        '$_at/drifts': _list([
          {
            'id': 9,
            'state_title': _said('Waits for somebody'),
            'dataset_title': _said('Orders of a store'),
            'source': 'Store of invention',
            'day': '2026-05-20',
            'says': _said('Tax is no longer told.'),
            'mend': _said('Look at the source.'),
            'touches': [
              {'en': 'Tax of the stores', 'ar': 'ضريبة المتاجر'},
            ],
            'may_look': true,
          },
        ]),
        'POST $_at/drifts/9/look': {'data': <String, Object>{}},
      },
    );

    for (final words in [
      'Orders of a store 1001',
      'A figure rests on it',
      'Decide which is right',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    // One source with few changes stands open, and its row takes what was found.
    for (final words in ['Tax is no longer told.', 'Look at the source.', 'Tax of the stores']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('20 May 2026');
    await screen.enter('Why', 'The shop sells without tax since May');
    await screen.send('I have looked');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/look')).body, {
      'why': 'The shop sells without tax since May',
    });
  });

  Map<String, dynamic> change(int id, String field, String figure) => {
    'id': id,
    'kind_title': _said('No longer told'),
    'state_title': _said('Waits for somebody'),
    'dataset_title': _said('Orders of a store'),
    'source': 'Store of invention',
    'day': '2026-05-${10 + id}',
    'says': _said('$field is no longer told.'),
    'mend': _said('Look at the source.'),
    'touches': [
      {'en': figure, 'ar': figure},
    ],
    'may_look': true,
  };

  testWidgets(
    'each change names the figures that rest on it, and what to do also to who only reads',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => QuestionsScreen(auth: auth, filters: filters),
        permissions: const ['enterprise.view', 'enterprise.view_trust'],
        answers: {
          '$_at/conflicts': _list([], may: false),
          '$_at/drifts': _list([
            change(1, 'Tax', 'Tax of the stores'),
            change(2, 'The discount', 'Discounts of the stores'),
          ], may: false),
        },
      );

      for (final words in ['Tax of the stores', 'Discounts of the stores', 'Look at the source.']) {
        expect(screen.says(words), isTrue, reason: '$words in ${screen.lines.join('\n')}');
      }
    },
  );

  testWidgets(
    'where the changes did not come the contradictions stand, and what was settled with them',
    (tester) async {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => QuestionsScreen(auth: auth, filters: filters),
        permissions: _may,
        answers: {
          '$_at/conflicts': _list([_conflict]),
          '$_at/drifts': 500,
        },
      );

      expect(screen.says('Orders of a store 1001'), isTrue, reason: screen.lines.join('\n'));
      await screen.tap('Waits for an answer');
      await screen.tap('Settled');
      expect(
        screen.asked.where((one) => one.query['state'] == 'settled').map((one) => one.path),
        contains('$_at/conflicts'),
      );
    },
  );

  testWidgets('a change is told beside what is usual there, and answered where it stands', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => QuestionsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/conflicts': _list([]),
        '$_at/drifts': _list([
          {
            'id': 9,
            'kind_title': _said('Unusual amount'),
            'state_title': _said('Waits for somebody'),
            'dataset_title': _said('Bank movements'),
            'source': 'Bank of invention',
            'day': '2026-05-20',
            'says': _said('17515.497 KWD, where 2758.572 KWD are usual.'),
            'mend': _said('Compare the day.'),
            'touches': <Object>[],
            'may_look': true,
          },
        ]),
        'POST $_at/drifts/9/look': {'data': <String, Object>{}},
      },
    );

    for (final words in [
      'Nothing contradicts anything else.',
      '17,515',
      '2,758',
      'Compare the day.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('I have looked');
    await screen.enter('Why', 'A payout of two weeks');
    await screen.send('I have looked');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/look')).body, {
      'why': 'A payout of two weeks',
    });
  });

  testWidgets('where nothing waits the page says so once, and what was settled is one press away', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => QuestionsScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {'$_at/conflicts': _list([]), '$_at/drifts': _list([])},
    );

    expect(screen.says('Nothing waits for anybody to look at it.'), isTrue);
    await screen.tap('Show what was settled');
    expect(
      screen.asked.where((one) => one.query['state'] == 'settled').map((one) => one.path),
      containsAll(['$_at/conflicts', '$_at/drifts']),
    );
  });

  testWidgets('one contradiction shows both, and is answered only by whoever may', (tester) async {
    final whole = {
      ..._conflict,
      'fields': [
        {
          'field': 'total',
          'title': {'en': 'Amount', 'ar': 'المبلغ'},
          'is_shown': true,
          'counts': '12',
          'other': '10',
        },
        {
          'field': 'customer',
          'title': {'en': 'Customer', 'ar': 'العميل'},
          'is_shown': false,
          'counts': null,
          'other': null,
        },
      ],
      'ways': [
        {'key': 'other', 'title': _said('The other one is right'), 'says': _said('Marked')},
      ],
      'touches': <Object>[],
      'lock': 'L1',
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConflictScreen(5, auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/conflicts/5': {
          'data': whole,
          'meta': {'may_decide': false},
        },
      },
    );
    for (final words in ['Amount', '12', '10', 'Differs, and is not shown here']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(screen.says('Somebody who may decide which source is believed has to answer.'), isTrue);
    expect(screen.says('The other one is right'), isFalse);
  });

  testWidgets('the answer that is pressed goes back with its reason and with what was read', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ConflictScreen(5, auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/conflicts/5': {
          'data': {
            ..._conflict,
            'fields': <Object>[],
            'touches': <Object>[],
            'lock': 'L1',
            'ways': [
              {'key': 'counts', 'title': _said('The one that counts'), 'says': _said('Not marked')},
              {'key': 'other', 'title': _said('The other one is right'), 'says': _said('Marked')},
            ],
          },
          'meta': {'may_decide': true},
        },
        'POST $_at/conflicts/5/decide': {'data': <String, Object>{}},
      },
    );
    await screen.tap('The other one is right');
    await screen.enter('Why', 'The refund came later');
    await screen.send('Keep the answer');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/decide')).body, {
      'believed': 'other',
      'why': 'The refund came later',
      'lock': 'L1',
    });
  });

  testWidgets('a change of who is believed shows the month before anybody is asked', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AuthorityScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/authorities': {
          'data': [
            {
              'fact': 'order_amount',
              'title': _said('Amount of an order'),
              'is_told': true,
              'now': {
                'from': null,
                'to': null,
                'is_approved': false,
                'origins': [
                  {'value': 'source:1', 'title': 'Store of invention'},
                ],
                'standing': _said('Usual, not approved'),
              },
              'choices': [
                {'value': 'source:1', 'title': 'Store of invention'},
              ],
              'history': [
                {
                  'id': 3,
                  'state': 'refused',
                  'state_title': _said('Refused'),
                  'from': '2026-05-01',
                  'to': null,
                  'is_usual': true,
                  'origins': <Object>[],
                  'because': 'Too early',
                  'proposed_by': 'Noor',
                  'decided_by': 'Sami',
                },
              ],
              'may_propose': true,
            },
          ],
        },
        '$_at/targets': {
          'data': [
            {
              'id': 1,
              'title': _said('Orders of a store'),
              'state': 'stands',
              'state_title': _said('Holds'),
              'whole_from': '2026-05-01',
              'whole_percent': '100.00',
              'fresh_minutes': 120,
              'tolerance_percent': '0.50',
              'because': 'Agreed',
            },
          ],
          'meta': {'datasets': <Object>[], 'may_propose': true},
        },
        'POST $_at/authorities': {'data': <String, Object?>{}},
        'POST $_at/authorities/preview': {
          'data': {
            'month': '2026-05',
            'left_out': 0,
            'rows': [
              {
                'figure': 'a',
                'name': {'en': 'Sales of the stores', 'ar': 'مبيعات'},
                'before': _money('19.000'),
                'after': _money('7.000'),
                'is_other': true,
              },
            ],
          },
        },
      },
    );
    for (final words in [
      'Usual, not approved',
      'Store of invention',
      'Proposed by Noor',
      '100% of the days',
      'up to 0.5%',
      'No older than 120 minutes',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Change who is believed');
    expect(screen.says('Show what it changes'), isTrue);
    await screen.tap('From day');
    await screen.tap('Take this day');
    await screen.send('Show what it changes');
    final looked = screen.asked.lastWhere((one) => one.path.endsWith('/preview')).body as Map;
    expect(looked['origins'], ['source:1'], reason: 'what counts now is held, by its value');
    expect(looked['fact'], 'order_amount');
    for (final words in [
      'Figures of 2026-05',
      'Sales of the stores',
      '19.000',
      '7.000',
      'Leave it',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Ask for approval');
    await screen.enter('Why should it be so?', 'One of them tells it twice');
    await screen.send('Ask for approval');
    expect(
      screen.asked
          .lastWhere((one) => one.method == 'POST' && one.path.endsWith('/authorities'))
          .body,
      {...looked, 'because': 'One of them tells it twice'},
    );
    expect(screen.says('Leave it'), isFalse);
  });

  testWidgets('a kind that is chosen among the strings stands in the piece beneath them', (
    tester,
  ) async {
    Map<String, Object?> fact(String key, String title, {bool waits = false}) => {
      'fact': key,
      'title': _said(title),
      'is_told': true,
      'now': {
        'from': null,
        'to': null,
        'is_approved': false,
        'origins': [
          {'value': 'source:1', 'title': 'Store of invention'},
        ],
        'standing': _said('Usual, not approved'),
      },
      'choices': [
        {'value': 'source:1', 'title': 'Store of invention'},
        {'value': 'source:2', 'title': 'Market of invention'},
      ],
      'history': [
        if (waits)
          {
            'id': 3,
            'state': 'proposed',
            'state_title': _said('Waits for approval'),
            'from': '2026-05-01',
            'to': null,
            'is_usual': false,
            'origins': [
              {'value': 'source:2', 'title': 'Market of invention'},
            ],
            'compared': {'rows': <Object>[]},
          },
      ],
      'may_propose': false,
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AuthorityScreen(auth: auth, filters: filters),
      permissions: _may,
      answers: {
        '$_at/authorities': {
          'data': [fact('payouts', 'Payouts'), fact('stock', 'Stock', waits: true)],
        },
        '$_at/targets': {
          'data': <Object>[],
          'meta': {'datasets': <Object>[], 'may_propose': false},
        },
      },
    );
    expect(screen.says('Stock: earlier and waiting'), isTrue, reason: 'what waits comes first');
    expect(screen.says('A change waits in the approval center.'), isTrue);
    expect(screen.says('Does not count'), isTrue);
    expect(screen.says('Change who is believed'), isFalse, reason: 'this reader may not ask');

    final strings = tester.getRect(find.byType(BeadStrings));
    await tester.tapAt(strings.centerLeft + Offset(strings.width / 4, 0));
    await screen.settle();
    expect(screen.says('Stock: earlier and waiting'), isFalse);
    expect(screen.says('A change waits in the approval center.'), isFalse);
    expect(screen.says('Stock'), isTrue, reason: 'it stands among the others now');
  });
}
