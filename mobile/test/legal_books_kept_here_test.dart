/// The books a company keeps here, on a handset: what is on its way into them, how far a month is known
/// to be complete, and who may do what in them.
///
/// Whatever else changes: a step is offered only where the server says this reader may take it, what is
/// approved is what was on the screen, and no number of entries is ever a reason.
library;

import 'package:flutter_test/flutter_test.dart';

import 'legal_company.dart';
import 'legal_screen.dart';

const _books = '/legal/entities/1/books';
const _none = {
  'hand_in': false,
  'review': false,
  'approve': false,
  'send_back': false,
  'change': false,
  'put_away': false,
};

Json _entry(int id, String state, Json stateName, Json may, [Json over = const {}]) => {
  'id': id,
  'kind': 'entry',
  'state': state,
  'state_name': stateName,
  'digest': 'digest-$id',
  'date': '2026-03-04',
  'amount': '1200.0000',
  'currency': 'KWD',
  'debit': {'code': '1000', 'name': 'Bank'},
  'credit': {'code': '4000', 'name': 'Sales'},
  'description': 'March rent $id',
  'prepared_by': 'First Clerk',
  'may': {..._none, ...may},
  ...over,
};

final _month = <String, Object?>{
  'month': '2026-03',
  'state': 'partial',
  'state_name': called('Partial', 'ناقص'),
  'reasons': [
    {
      'code': 'not_there',
      ...called('Rent is expected here and is not there.', 'الإيجار متوقع هنا وغير موجود.'),
    },
  ],
  'approved_by': null,
  'approved_at': null,
};

Json _rightsOf({bool all = false}) => {
  for (final one in const ['prepare', 'record', 'review', 'approve']) one: all,
};

Map<String, Object> _answers({bool all = true, Json hand = const {}, Json may = const {}}) => {
  _books: {
    'data': const <Json>[],
    'meta': {'source': null, 'columns': const <Json>[], 'rights': _rightsOf(all: all)},
  },
  '$_books/months': {
    'data': [
      {
        'month': '2026-03',
        'state': 'booked',
        'state_name': called('Booked', 'مقيَّد'),
        'income': null,
        'expenses': null,
        'lines': 2,
      },
    ],
    'meta': {
      'year': 2026,
      'years': [2026],
      'currency': 'KWD',
      'books': {'read_from': 'entries', 'said': 'Its own entries.', 'said_ar': 'قيودها.'},
      'quiet': const <Json>[],
      'accounts': [
        {'code': '1000', 'name': 'Bank', 'type': 'asset'},
      ],
      'account_types': const <Json>[],
      'rights': _rightsOf(all: all),
    },
  },
  '$_books/entries': {
    'data': {'entries': const <Json>[], 'lines': const <Json>[], 'lines_in_all': 0},
  },
  '$_books/records': {
    'data': {
      'mine': const <Json>[],
      'of_others': const <Json>[],
      'to_review': const <Json>[],
      'to_approve': const <Json>[],
      ...hand,
    },
  },
  '$_books/completeness': {
    'data': [_month],
    'meta': {
      'year': 2026,
      'years': [2026],
      'currency': 'KWD',
      'rights': _rightsOf(all: all),
      'expected': [
        {
          'id': 5,
          'kind': 'balance',
          'code': '1000',
          'name': 'Bank',
          'every_months': 1,
          'from': '2026-01',
          'until': null,
          'said_by': 'Second Clerk',
          'said_at': '2026-04-01T09:00:00Z',
        },
      ],
      'proposed': [
        {
          'kind': 'entry',
          'code': null,
          'name': 'Rent',
          'every_months': 1,
          'from': '2026-04',
          'in_months': 3,
        },
      ],
      'accounts': [
        {'code': '1000', 'name': 'Bank'},
      ],
    },
  },
  '$_books/completeness/2026-03': {
    'data': {
      ..._month,
      'digest': 'digest-of-march',
      'items': [
        {
          'id': 5,
          'what': 'balance',
          'code': '1000',
          'name': 'Bank',
          'met': false,
          'accepted': false,
        },
      ],
      'balances': [
        {
          'id': 9,
          'code': '1000',
          'name': 'Bank',
          'amount': '1000.0000',
          'currency': 'KWD',
          'side': 'debit',
          'on': '2026-03-31',
          'agrees': false,
          'off_by': '200.0000',
          'document': null,
          'entered_by': 'First Clerk',
        },
      ],
      'gaps': [
        {
          'id': 7,
          'what': 'One invoice has not come.',
          'state': 'open',
          'state_name': called('Open', 'مفتوح'),
          'opened_by': 'First Clerk',
        },
      ],
      'may': {'put': false, 'approve': false, 'take_back': false, ...may},
    },
  },
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Map<String, Object> answers, {
  List<String> permissions = const ['legal.view', 'finance.view'],
  bool hasEntries = false,
}) => openCompany(
  tester,
  recordOf(sections: [sectionOf('money', 'Bank accounts and books', 'unknown')], more: answers),
  company: {
    'own_books': {'are_read': true, 'have_entries': hasEntries},
  },
  permissions: permissions,
  then: const ['Bank accounts and books'],
);

void main() {
  testWidgets(
    'each record offers the step the server says, and what is approved is what was read',
    (tester) async {
      final page = await _open(tester, {
        ..._answers(
          hand: {
            'to_approve': [
              _entry(
                11,
                'reviewed',
                called('Waiting for approval', 'بانتظار الاعتماد'),
                const {'approve': true, 'send_back': true},
                {'reviewed_by': 'Second Clerk', 'reviewed_at': '2026-04-02T09:00:00Z'},
              ),
            ],
            'mine': [
              _entry(12, 'sent_back', called('Sent back', 'مُعاد'), const {}, {
                'sent_back': {
                  'by': 'Second Clerk',
                  'at': '2026-04-02T09:00:00Z',
                  'reason': 'The invoice says 1,250.',
                },
              }),
            ],
          },
        ),
        'POST $_books/11/approve': {'data': <String, dynamic>{}},
      });

      page.inOrder([
        'On its way into the books',
        'Waiting for approval',
        'March rent 11',
        'Reviewed by Second Clerk, 2 Apr 2026',
        'Yours',
        'March rent 12',
        'Sent back by Second Clerk, 2 Apr 2026: The invoice says 1,250.',
      ]);
      expect(page.lines.where((line) => line == 'Approve'), hasLength(1));
      expect(page.lines, isNot(contains('Hand in')));

      await page.tap('Approve');
      await page.tap('Approve');
      expect(page.sent('$_books/11/approve'), {'seen_digest': 'digest-11'});
    },
  );

  testWidgets('a month says why it is not complete, and its reader is offered nothing to do', (
    tester,
  ) async {
    final page = await _open(tester, _answers(all: false));

    page.inOrder([
      'How complete the books are',
      'March 2026',
      'Partial',
      'Rent is expected here and is not there.',
      'What to expect',
      'A paper that shows its balance, every month',
      'From January 2026',
      'Seen in earlier months',
      'Seen in 3 months of the last year',
    ]);
    for (final act in const ['Expect this', 'Say what to expect', 'Add an entry']) {
      expect(page.lines, isNot(contains(act)));
    }

    await page.tap('Partial');
    page.inOrder([
      'How complete the books are',
      'Partial',
      'Rent is expected here and is not there.',
      'What this month lacks',
      'One invoice has not come.',
      'Noted by First Clerk',
      '1000 Bank',
      'Differs',
    ]);
    // What the paper says of the account lies in its row.
    await page.tap('1000 Bank');
    page.inOrder([
      '1000 Bank',
      'Differs',
      'Debit balance at the end of 31 Mar 2026',
      'Expected in this month',
    ]);
    for (final act in const ['Settle', 'Accept as missing', 'Approve as complete']) {
      expect(page.lines, isNot(contains(act)));
    }
  });

  testWidgets('a month is approved as it was read, and what is missing is accepted with a reason', (
    tester,
  ) async {
    final page = await _open(tester, {
      ..._answers(may: const {'approve': true}),
      'POST $_books/completeness/2026-03/approve': {'data': <String, dynamic>{}},
      'POST $_books/gaps/7/accept': {'data': <String, dynamic>{}},
    });
    await page.tap('Partial');

    await page.tap('Accept as missing');
    await page.tap('Accept as missing');
    expect(page.says('This is needed first.'), isTrue);
    await page.enter('Why', 'The supplier has closed.');
    await page.tap('Accept as missing');
    expect(page.sent('$_books/gaps/7/accept'), {'reason': 'The supplier has closed.'});

    await page.tap('Approve as complete');
    await page.tap('Approve as complete');
    expect(page.sent('$_books/completeness/2026-03/approve'), {'seen_digest': 'digest-of-march'});
  });

  testWidgets('who does what is asked for only by whoever may say so', (tester) async {
    final rights = <String, Object>{
      '$_books/rights': {
        'data': {
          'people': [
            {
              'id': 3,
              'name': 'First Clerk',
              'is_owner': false,
              'holds': ['books.prepare'],
            },
            {'id': 4, 'name': 'The Owner', 'is_owner': true, 'holds': <String>[]},
          ],
          'grants': const <Json>[],
          'rule': {'one_person_reviews_and_approves': false, 'because': null, 'said_by': null},
          'closed_accounts': null,
        },
        'meta': {
          'permissions': [
            {'key': 'books.prepare', ...called('Prepare entries', 'إعداد القيود')},
            {'key': 'books.approve', ...called('Approve entries', 'اعتماد القيود')},
          ],
          'may_give': ['books.prepare'],
          'may_say_who_answers': false,
          'accounts': const <Json>[],
        },
      },
    };
    final reader = await _open(tester, {..._answers(), ...rights});
    expect(reader.asked.where((one) => one.path == '$_books/rights'), isEmpty);

    final giver = await _open(
      tester,
      {
        ..._answers(),
        ...rights,
        'POST $_books/rights': {'data': <String, dynamic>{}},
      },
      permissions: const ['legal.view', 'finance.view', 'admin.manage_users'],
    );
    await giver.tap('Who does what in these books');
    giver.inOrder([
      'Prepare entries',
      'Approve',
      'First Clerk',
      'The Owner',
      'Owner, may do everything',
    ]);
    expect(find.bySemanticsLabel(RegExp('First Clerk.*Prepare entries')), findsOneWidget);
    expect(giver.says('Two different people'), isTrue);
    expect(giver.lines, isNot(contains('Change')));

    await giver.tap('Give somebody a right');
    await giver.tap('To whom');
    expect(giver.lines.where((line) => line == 'The Owner'), hasLength(1));
    await giver.tap('First Clerk');
    await giver.tap('What they may do');
    expect(giver.lines, isNot(contains('Approve entries')));
    await giver.tap('Prepare entries');
    await giver.enter('What for', 'Keeps the ledger.');
    await giver.tap('Give somebody a right');
    expect(giver.sent('$_books/rights'), {
      'user_id': 3,
      'permission': 'books.prepare',
      'purpose': 'Keeps the ledger.',
    });
  });

  testWidgets('what was given for the company stands with its end, and is taken back by name', (
    tester,
  ) async {
    Json grant(int id, String who, {required bool stands, String? until}) => {
      'id': id,
      'user': {'id': id, 'name': who},
      'permission': 'books.prepare',
      'purpose': 'Keeps the ledger.',
      'stands': stands,
      'given_by': 'The Owner',
      'given_at': '2026-02-01T09:00:00+03:00',
      'until': until,
      'ended_at': stands ? null : '2026-03-01T09:00:00+03:00',
      'ended_by': stands ? null : 'The Owner',
      'ended_because': stands ? null : 'The work is done.',
    };
    final page = await _open(
      tester,
      {
        ..._answers(),
        '$_books/rights': {
          'data': {
            'people': [
              {
                'id': 3,
                'name': 'First Clerk',
                'is_owner': false,
                'holds': ['books.prepare', 'books.view_sensitive'],
              },
              {'id': 5, 'name': 'Nobody Yet', 'is_owner': false, 'holds': <String>[]},
            ],
            'grants': [
              grant(3, 'Given Now', stands: true, until: '2027-03-31'),
              grant(5, 'Given Before', stands: false),
            ],
            'rule': {
              'one_person_reviews_and_approves': true,
              'because': 'There are only two of us.',
              'said_by': 'The Owner',
              'said_at': '2026-02-01T09:00:00+03:00',
            },
            'closed_accounts': [
              {'code': '5100', 'name': 'Salaries', 'marked_by': 'The Owner', 'marked_at': null},
            ],
          },
          'meta': {
            'permissions': const <Json>[],
            'may_give': const <String>[],
            'may_say_who_answers': true,
            'accounts': const <Json>[],
          },
        },
        'POST $_books/rights/3/revocation': {'data': <String, dynamic>{}},
        'POST $_books/closed-accounts': {'data': <String, dynamic>{}},
      },
      permissions: const ['legal.view', 'finance.view', 'admin.manage_users'],
    );
    expect(page.says('Reviewing and approving: One person may do both'), isTrue);
    await page.tap('Who does what in these books');
    expect(page.says('Nothing in these books: Nobody Yet'), isTrue);
    expect(page.says('Read the sensitive accounts: First Clerk'), isTrue);
    expect(page.says('There are only two of us.'), isTrue);

    expect(page.says('Given Before'), isFalse);
    await page.tap('1 that no longer counts');
    await page.tap('Given Before');
    expect(page.says('Taken back by The Owner'), isTrue);
    expect(page.says('The work is done.'), isTrue);
    expect(page.lines, isNot(contains('Take back')));

    expect(page.says('Until'), isTrue);
    await page.tap('Given Now');
    await page.tap('Take back');
    expect(page.says('Given Now: Prepare entries'), isTrue, reason: 'the window names it');
    await page.enter('Why', 'They left.');
    await page.tap('Take back');
    expect(page.sent('$_books/rights/3/revocation'), {'reason': 'They left.'});

    await page.tap('Remove the mark');
    await page.tap('Remove the mark');
    expect(page.sent('$_books/closed-accounts'), containsPair('sensitive', false));
  });

  testWidgets('a statement is written in the places of its currency and says once what it lacks', (
    tester,
  ) async {
    Json column(String id, String label, String type) => {
      'id': id,
      'label': label,
      'label_ar': label,
      'type': type,
      'localised': id == 'line',
    };
    Json line(String level, String name, Object? amount) => {
      'id': '$level-$name',
      'level': level,
      'line': name,
      'line_ar': name,
      'amount': amount,
      'prior': null,
      'currency': 'KWD',
    };
    final page = await _open(tester, hasEntries: true, {
      ..._answers(),
      '$_books/statements/profit_and_loss': {
        'data': {
          'statement': 'profit_and_loss',
          'from': '2026-01-01',
          'to': '2026-01-31',
          'columns': [
            column('line', 'Line', 'text'),
            column('amount', 'This period', 'money'),
            column('prior', 'Period before', 'money'),
          ],
          'rows': [
            line('account', 'Management fees', '12500.0000'),
            line('total', 'Total expenses', '0'),
            line('total', 'Net profit', '12499.9995'),
          ],
        },
        'meta': {
          'statements': [
            {'key': 'profit_and_loss', 'en': 'Profit and loss', 'ar': 'قائمة الأرباح والخسائر'},
          ],
        },
      },
    });

    expect(page.says('12,500.000'), isTrue);
    expect(page.says('12,500.0000'), isFalse);
    expect(page.says('0.000'), isTrue);
    expect(
      page.says('12,499.9995'),
      isTrue,
      reason: 'a place that holds something is never left out',
    );
    expect(page.lines.where((one) => one.contains('Period before')), hasLength(1));
  });
}
