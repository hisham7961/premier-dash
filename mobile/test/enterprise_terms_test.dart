import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/terms/agreement_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/terms/agreements_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart' show LegalScreen;

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1/terms';

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String value, String title) => {'value': value, 'title': _said(title)};
_Json _kwd(String value) => {'state': 'ok', 'value': value, 'currency': 'KWD', 'decimals': 3};

const _paper = {'id': 3, 'title': 'Invented supply agreement', 'link': null};

_Json _short(int id, [_Json over = const {}]) => {
  'id': id,
  'kind': _word('rebate', 'Rebate'),
  'state': _word('verified', 'In force'),
  'of': 'supply',
  'partner': 'Invented mill',
  'paper': _paper,
  'section': '4.1',
  'from': '2026-01-01',
  'last_day': '2026-12-31',
  'body': {
    'steps': [
      {'from': '100000', 'percent': '5', 'is_over': true},
    ],
    'currency': 'KWD',
    'measure': 'amount',
    'by': 'year',
  },
  'lacks': <Object>[],
  'read_how': _word('rules', 'By rules'),
  'version': 2,
  'approval_id': null,
  ...over,
};

_Json _field(String key, String title, String type, {List<_Json>? choices, bool must = false}) => {
  'key': key,
  'title': _said(title),
  'type': type,
  'choices': choices,
  'is_needed': must,
};

final _fields = [
  _field('steps', 'Steps', 'steps', must: true),
  _field('measure', 'Measured by', 'choice', choices: [_word('amount', 'Amount')], must: true),
  _field(
    'by',
    'Counted over',
    'choice',
    choices: [_word('year', 'A year'), _word('quarter', 'A quarter')],
  ),
  _field('currency', 'Currency', 'currency'),
];

_Json _line(String number, [_Json over = const {}]) => {
  'number': number,
  'on': '2026-04-10',
  'name': 'Rose soap',
  'is_back': false,
  'pieces': '50000',
  'amount': _kwd('50000'),
  'link': null,
  ...over,
};

_Json _whole([_Json over = const {}]) => {
  ..._short(1),
  'fields': _fields,
  'supplier': {'value': 8, 'title': 'Invented mill'},
  'source': null,
  'service': null,
  'partner_name': null,
  'owes': _word('they', 'The other side'),
  'to': '2026-12-31',
  'notice_days': 30,
  'claim_days': 60,
  'passage': {
    'words': 'An annual rebate of 5% once purchases exceed KWD 100,000.',
    'line': 12,
    'page': 2,
    'section': '4.1',
  },
  'not_in_passage': <Object>[],
  'credit_tax': _word('net', 'before tax'),
  'open': <Object>[],
  'prices': null,
  'read_by': 'First Person',
  'verified_by': 'Second Person',
  'days': {'from': '2026-01-01', 'to': '2026-06-01'},
  'reckoning': {
    'why': null,
    'periods': [
      {
        'from': '2026-01-01',
        'to': '2026-12-31',
        'measure': 'amount',
        'amount': _kwd('108000'),
        'pieces': '108000',
        'worked_out': _kwd('5400'),
        'credited': _kwd('1000'),
        'open': _kwd('4400'),
        'beyond': _kwd('0'),
        'because': [_said('The year still runs.')],
        'rests': [
          _line('PO-1'),
          _line('PO-2', {'is_back': true}),
        ],
        'rests_number': 2,
        'out': [
          {
            'why': _word('cancelled', 'Cancelled'),
            'number': 1,
            'lines': [_line('PO-3')],
          },
        ],
      },
    ],
  },
  'beside': [
    {
      'key': 'b1',
      'kind': _word('not_credited', 'Not credited'),
      'said': _said('For 2025 less was credited than follows from the clause.'),
      'could_ask': _said('Ask for the rest.'),
      'on': '2025-12-31',
      'worth': _kwd('6000'),
      'ask_until': '2026-07-19',
      'link': null,
      'follows_from': null,
    },
  ],
  'gaps': <Object>[],
  'credits': [
    {
      'id': 5,
      'on': '2026-05-20',
      'for': '2025-12-31',
      'amount': _kwd('4000'),
      'number': 'CN-1',
      'is_of_the_books': false,
    },
  ],
  'credit_notes': <Object>[],
  'could_replace': <Object>[],
  'may_keep': true,
  ...over,
};

_Json _draft([_Json over = const {}]) => _whole({
  'state': _word('draft', 'Draft'),
  'verified_by': null,
  'reckoning': null,
  'beside': <Object>[],
  'credits': <Object>[],
  ...over,
});

const _reading = ['enterprise.view', 'enterprise.view_supply'];
const _keeping = [..._reading, 'enterprise.keep_terms'];

final _choices = {
  'data': {
    'forms': {'rebate': _fields},
    'currency': 'KWD',
    'owes': [_word('they', 'The other side'), _word('we', 'We')],
    'tables': <Object>[],
  },
};

void main() {
  Future<LegalScreen> list(
    WidgetTester tester,
    Map<String, Object> answers, {
    List<String> may = _keeping,
  }) => openEnterprise(
    tester,
    page: (auth, filters) => AgreementsScreen(auth: auth, filters: filters),
    permissions: may,
    answers: answers,
  );
  Future<LegalScreen> term(
    WidgetTester tester,
    _Json one, {
    Map<String, Object> more = const {},
    List<String> may = _keeping,
  }) => openEnterprise(
    tester,
    page: (auth, filters) => AgreementScreen(1, auth: auth, filters: filters),
    permissions: may,
    answers: {
      '$_at/1': {'data': one},
      '$_at/choices': _choices,
      ...more,
    },
  );

  testWidgets('drafts stand before what holds, and a contract is read', (tester) async {
    final screen = await list(tester, {
      _at: {
        'data': [
          _short(2, {
            'state': _word('draft', 'Draft'),
            'lacks': [
              {'key': 'owes', 'title': _said('Which side owes it')},
            ],
          }),
          _short(1),
        ],
        'meta': {
          'may_keep': true,
          'kinds': [_word('rebate', 'Rebate')],
          'papers': [_paper],
        },
      },
      'POST $_at/papers/3/read': {
        'data': {'made': 2, 'known': 1, 'thrown_away': 0},
      },
    });

    for (final words in [
      'It counts nowhere until then',
      'Which side owes it',
      'Invented mill',
      '4.1',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Read a contract');
    await screen.send('Read a contract');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
    expect(screen.says('New drafts: 2.'), isTrue);
  });

  testWidgets('a contract is laid out sentence by sentence, and any of them becomes a draft', (
    tester,
  ) async {
    final screen = await list(tester, {
      _at: {
        'data': [_short(1)],
        'meta': {
          'may_keep': true,
          'kinds': [_word('rebate', 'Rebate')],
          'papers': [_paper],
        },
      },
      '$_at/papers/3': {
        'data': {
          'why_not': null,
          'sentences': [
            {'at': 0, 'words': 'The term is two years.', 'section': '1.1', 'page': 2, 'line': 7},
            {'at': 1, 'words': 'Invoices are paid within 45 days.', 'section': '2.1', 'page': 3},
          ],
        },
      },
      'POST $_at/papers/3/write': {'data': _short(2)},
    });

    await screen.tap('The contract, sentence by sentence');
    await screen.tap('Contract');
    await screen.tap('Invented supply agreement');
    for (final words in ['The term is two years.', '1.1', 'Invoices are paid within 45 days.']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(find.text('Make a draft'), findsOneWidget);
    await screen.tap('Invoices are paid within 45 days.');
    expect(screen.says('Make a draft of this sentence'), isTrue);
  });

  testWidgets('a term stands beside its passage with what it came to', (tester) async {
    final screen = await term(tester, _whole());

    for (final words in [
      'An annual rebate of 5%',
      'page 2',
      'Second Person',
      'Worked out',
      'Not credited',
      'The year still runs.',
      'What it rests on: 2',
      'Cancelled: 1',
      'Ask for the rest.',
      'somebody qualified',
      'CN-1',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
  });

  testWidgets('a term that has ended says so beside who verified it', (tester) async {
    final screen = await term(tester, _whole({'state': _word('ended', 'Ended')}));

    expect(screen.says('Ended'), isTrue);
    expect(screen.says('Second Person'), isTrue);
  });

  testWidgets('a draft is changed box by box and keeps what was not touched', (tester) async {
    final screen = await term(
      tester,
      _draft(),
      more: {
        'PUT $_at/1': {'data': _draft()},
      },
    );

    await screen.tap('Actions');
    await screen.tap('Change');
    await screen.enter('Days to ask afterwards', '٩٠');
    await screen.send('Save the draft');
    final sent = screen.asked.lastWhere((one) => one.method == 'PUT').body! as _Json;
    expect(sent['body'], {
      'steps': [
        {'from': '100000', 'percent': '5', 'is_over': true},
      ],
      'measure': 'amount',
      'by': 'year',
      'currency': 'KWD',
    });
    expect(
      (sent['version'], sent['supplier'], '${sent['claim_days']}', sent['owes']),
      (2, 8, '90', 'they'),
    );
  });

  testWidgets('a number that is not in the passage is named before asking', (tester) async {
    final screen = await term(
      tester,
      _draft({
        'not_in_passage': ['7'],
      }),
      more: {
        'POST $_at/1/ask': {'data': _draft()},
      },
    );

    expect(screen.says('These numbers are not in the passage'), isTrue);
    await screen.tap('Ask for a second look');
    expect(screen.says('Whoever verifies is told so'), isTrue);
    await screen.send('Ask for a second look');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {'version': 2});
  });

  testWidgets('a draft whose words are gone says so and is not asked about', (tester) async {
    final screen = await term(tester, _draft({'not_in_passage': null}));

    expect(screen.says('words of the contract are not kept any more'), isTrue);
    expect(screen.says('Ask for a second look'), isFalse);
  });

  testWidgets('a credit says whether it is with tax or before it', (tester) async {
    final screen = await term(tester, _whole());

    await screen.tap('Enter a credit');
    expect(screen.says('Amount before tax'), isTrue);
  });

  testWidgets('whoever only reads is offered nothing to press', (tester) async {
    final screen = await term(tester, _whole({'may_keep': false}), may: _reading);

    expect(screen.says('Worked out'), isTrue);
    for (final words in ['Enter a credit', 'End it', 'Change']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });
}
