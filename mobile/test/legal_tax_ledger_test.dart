/// The tax ledger on a handset: what is owed and paid, and the registers beside it.
///
/// What has to hold: what is owed to two authorities is never one sum; a payment nobody recorded is
/// not a payment of nought; an entry of a register counts only while it is in force; and nobody is
/// offered a step the server would refuse them.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/data/tax_repository.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/models/tax_ledger.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_ledger_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/tax_register_screen.dart';

import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

/// Both permissions on estimated tax, which the ledger and every register beside it take.
const _reads = ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'];
const _records = [..._reads, 'tax.prepare_calculations'];
const _decides = [..._reads, 'tax.review_calculations'];

const _kuwait = {'id': 1, 'name': 'Kuwait', 'name_ar': 'الكويت'};
const _oman = {'id': 2, 'name': 'Oman', 'name_ar': 'عُمان'};

final _notRecorded = unavailable('nobody_recorded_it', 'No payment of it is recorded here.');
final _notKnown = unavailable('worked_out_from_an_unknown', 'What is due is not known.');

Json _balance([Json over = const {}]) => {
  'place': _kuwait,
  'tax': 'vat',
  'label': 'Value added tax',
  'label_ar': 'ضريبة القيمة المضافة',
  'period': {'from': '2026-07-01', 'to': '2026-09-30'},
  'due_on': null,
  'duty': null,
  'basis': 'worked_out',
  'in_books': null,
  'filing': null,
  'due': estimate('900.000'),
  'paid': _notRecorded,
  'given_back': _notRecorded,
  'awaited': _notRecorded,
  'outstanding': estimate('900.000'),
  ...over,
};

final _inOman = _balance({
  'place': _oman,
  'due': estimate('400.000'),
  'outstanding': estimate('400.000'),
});
final _unknown = _balance({
  'tax': 'payroll',
  'label': 'Payroll taxes',
  'due': _notKnown,
  'outstanding': _notKnown,
});

Json _settlements(List<Json> balances) => {
  'data': {
    'company': {'id': 1, 'name': 'First Trading', 'currency': 'KWD'},
    'period': {'from': '2026-07-01', 'to': '2026-09-30'},
    'balances': balances,
    'payments': <Json>[],
    'claims': <Json>[],
    'taxes': [
      {'key': 'vat', 'label': 'Value added tax', 'label_ar': 'ضريبة القيمة المضافة'},
    ],
  },
};

const _nothingLate = <String, dynamic>{
  'data': {'late': <dynamic>[], 'label': 'Potential', 'label_ar': 'محتملة'},
  'meta': <String, dynamic>{},
};

Future<LegalScreen> _ledger(
  WidgetTester tester,
  List<Json> balances, {
  List<String> permissions = _records,
  String locale = 'en',
  Json more = const {},
  Json late = _nothingLate,
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    '/legal/entities/1/tax-settlements': {
      'data': {..._settlements(balances)['data'] as Json, ...more},
    },
    '/legal/entities/1/tax-lateness': late,
  },
  permissions: permissions,
  locale: locale,
  page: (auth, filters) => TaxLedgerScreen(
    auth: auth,
    filters: filters
      ..setAvailable(const [Company(id: 1, name: 'First Trading', displayName: 'First Trading')]),
    now: DateTime.utc(2026, 9, 1),
  ),
);

Json _provision(int id, Json over) => {
  'id': id,
  'jurisdiction': _kuwait,
  'tax_type': 'vat',
  'period': {'from': '2026-0$id-01', 'to': '2026-0$id-28'},
  'currency': 'KWD',
  'status': 'approved',
  'is_carried': true,
  'supersedes_id': null,
  'superseded_by_id': null,
  'decision_note': null,
  'release_note': null,
  'amount': estimate('${id}00.000'),
  'approval': null,
  ...over,
};

/// An amount of a schedule, as the server keeps it.
Json _kept(String amount) => {'amount': amount, 'currency': 'KWD', 'decimals': 3};

Future<LegalScreen> _provisions(
  WidgetTester tester,
  List<Json> entries, {
  List<String> permissions = _records,
  Json? total,
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    '/legal/entities/1/tax-provisions': {
      'data': {
        'provisions': entries,
        'carried_total': total ?? estimate('100.000'),
        'counts': {'carried': 1, 'awaiting_decision': 1, 'superseded': 0, 'released': 0},
      },
      'meta': {
        'tax_types': ['vat'],
      },
    },
    'POST /legal/tax-provisions/3/approve': {'data': <String, dynamic>{}},
  },
  permissions: permissions,
  page: (auth, filters) =>
      TaxRegisterScreen(auth: auth, filters: filters, register: TaxRegister.provisions),
);

/// An invented country, an invented customer and invented amounts.
const _exampleland = {'id': 20, 'code': 'YY', 'name': 'Exampleland', 'name_ar': 'بلد المثال'};

Json _credit(int id, [Json over = const {}]) => {
  ..._provision(id, const {}),
  'tax_type': 'corporate_income',
  'amount': estimate(
    '${id}50.000',
    basis: 'The certificate of the customer.',
    basisAr: 'شهادة العميل.',
  ),
  'eligibility': 'eligible',
  'evidence_kind': null,
  'evidence_is_referenced': false,
  'taxed_in': null,
  'taxed_on': null,
  'income': null,
  'paper': null,
  'documents': 0,
  'withheld_from': <Json>[],
  ...over,
};

Json _document(int id, [Json over = const {}]) => {
  'id': id,
  'name': 'INV/2026/00$id',
  'on': '2026-08-04',
  'customer': {'name': 'Example Buyer LLC', 'name_withheld': false},
  'held_back': '50.000',
  'income': '1000.000',
  'currency': 'KWD',
  'credit_id': null,
  ...over,
};

Json _abroad([Json over = const {}]) => {
  'code': 'YY',
  'name': 'Exampleland',
  'name_ar': 'بلد المثال',
  'is_on_record': true,
  'waiting': 2,
  'held_back': money('100.000'),
  'income': money('2000.000'),
  'documents': [_document(11), _document(12)],
  ...over,
};

/// What customers in other countries held back in one period.
Json _heldBack([Json over = const {}]) => {
  'data': {
    'period': {
      'from': '2026-07-01',
      'to': '2026-09-30',
      'name': 'Quarter 3, 2026',
      'name_ar': 'الربع الثالث 2026',
    },
    'why': null,
    'claimed_in': [_kuwait],
    'countries': <Json>[],
    'not_listed': 0,
    'unplaced': 0,
    'unsorted': 0,
    'incomplete': null,
    ...over,
  },
  'meta': {
    'names_withheld': false,
    'may_propose': true,
    'eligibilities': ['eligible', 'uncertain', 'ineligible'],
    'note': 'Nothing here comes off a tax before it is approved.',
    'note_ar': 'لا يُنقص شيء هنا ضريبةً قبل اعتماده.',
  },
};

const _list = '/legal/entities/1/tax-withheld-abroad';

/// The register of credits, to somebody who may read the tax recorded in the books as well.
Future<LegalScreen> _credits(
  WidgetTester tester,
  List<Json> entries, {
  Json? heldBack,
  Map<String, Object> more = const {},
  List<String> permissions = const [
    ..._records,
    'finance.view',
    'finance.view_tax',
    'tax.view_registrations',
  ],
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    '/legal/entities/1/tax-credits': {
      'data': {
        'credits': entries,
        'counts': {'carried': entries.length, 'awaiting_decision': 0, 'to_review': 0},
      },
      'meta': {
        'tax_types': ['vat', 'corporate_income'],
        'taxed_on': ['branch_profit', 'income_received'],
        'taxes_on_a_profit': ['corporate_income'],
      },
    },
    _list: heldBack ?? _heldBack(),
    ...more,
  },
  permissions: permissions,
  locale: locale,
  page: (auth, filters) => TaxRegisterScreen(
    auth: auth,
    filters: filters
      ..setAvailable(const [Company(id: 1, name: 'First Trading', displayName: 'First Trading')]),
    register: TaxRegister.credits,
  ),
);

const _steps = [
  'Ask for approval',
  'Put it in force',
  'Refuse',
  'Take it back',
  'Revise',
  'Ask to take it off',
  'Take it off',
];

/// Which steps the page offers, whatever they are offered on.
List<String> _offered(LegalScreen page) => [
  for (final step in _steps)
    if (page.lines.contains(step)) step,
];

void main() {
  group('How a period stands', () {
    TaxStandings of(List<Json> rows, {String today = '2026-12-22'}) =>
        TaxStandings.of([for (final row in rows) TaxBalance(row)], today: today);

    test('one that nobody can work out is not one with nothing owed', () {
      expect(of([_unknown]).standing, Owing.unknown);

      final paidUp = _balance({'paid': money('900.000'), 'outstanding': money('0.000')});
      final both = of([paidUp, _unknown]);
      expect((both.standing, both.unknown), (Owing.settled, 1));
    });

    test('it is late once its day has passed, and only while something is left to pay', () {
      final due = _balance({'due_on': '2026-10-30'});
      expect(of([due]).late, 1);
      expect(of([due], today: '2026-10-30').late, 0, reason: 'the day itself is not past');
      expect(of([_balance()]).late, 0, reason: 'no day was ever set');
      expect(
        of([
          _balance({'due_on': '2026-10-30', 'outstanding': money('0.000')}),
        ]).late,
        0,
      );
    });

    test('what is owed back to the business is not something it owes', () {
      final back = of([
        _balance({'outstanding': money('-50.000')}),
      ]);
      expect((back.owed, back.standing), (0, Owing.settled));
    });
  });

  group('What is owed', () {
    testWidgets('to two authorities is two figures, and they are never added up', (tester) async {
      final page = await _ledger(tester, [_balance(), _inOman]);

      expect(page.says('2 taxes are still owed'), isTrue);
      expect(page.says('they are not added up'), isTrue);
      expect(page.says('900.000 KWD'), isTrue);
      expect(page.says('400.000 KWD'), isTrue);
      expect(page.says('1,300.000'), isFalse);
    });

    testWidgets('with no payment on record is not paid nought', (tester) async {
      final page = await _ledger(tester, [_balance()]);

      expect(page.reads(['Paid', 'None recorded']), isTrue);
      expect(page.lines.where((line) => line.startsWith('0.000')), isEmpty);
    });

    testWidgets('says what nothing shows yet, and which open entry may be it', (tester) async {
      final page = await _ledger(tester, [
        _balance({
          'in_books': {'id': 9, 'number': 'MISC/2026/0012', 'share': null, 'waits': true},
          'said_paid': money('30.000'),
        }),
        _balance({
          'place': _oman,
          'entries_offered': [
            {
              'number': 'MISC/2026/0044',
              'dated': '2026-10-05',
              'amount': '900.000',
              'currency': 'KWD',
            },
          ],
        }),
      ]);

      // What is on record of a tax opens under it.
      await page.tap('Value added tax, Kuwait');
      await page.tap('Value added tax, Oman');

      expect(page.says('MISC/2026/0012'), isTrue);
      expect(page.says('Recorded as paid without a document'), isTrue);
      expect(page.reads(['Paid', 'None shown by a document']), isTrue);
      expect(page.lines, contains('Add what shows it is the tax'));
      expect(page.says('MISC/2026/0044'), isTrue);
      expect(page.says('may be this tax'), isTrue);
    });

    testWidgets('and not known stands apart, with a payment still to be recorded', (tester) async {
      final page = await _ledger(tester, [_unknown]);

      expect(page.says('What is not known'), isTrue);
      expect(page.says('Nothing is still owed'), isFalse);
      expect(page.lines, contains('Record a payment'));
    });
  });

  testWidgets('the tax whose day comes first leads, and its payment is recorded under its day', (
    tester,
  ) async {
    final page = await _ledger(tester, [
      _balance({'due_on': '2027-03-30'}),
      _balance({
        'place': _oman,
        'due_on': '2027-02-11',
        'due': money('700.000'),
        'paid': money('250.000'),
        'outstanding': money('450.000'),
      }),
    ]);

    expect(page.lines.indexOf('Value added tax, Oman'), isNonNegative);
    expect(
      page.lines.indexOf('Value added tax, Oman') < page.lines.indexOf('Value added tax, Kuwait'),
      isTrue,
    );
    expect(page.says('11 Feb 2027'), isTrue);
    expect(page.says('700.000 KWD'), isTrue);

    await page.tap('Record a payment', first: true);
    expect(page.says('Without its receipt it is kept and shown'), isTrue);
  });

  testWidgets('what is on record of a tax is read under it, and of no tax in the list by itself', (
    tester,
  ) async {
    Json paid(int id, String tax, String label, String reference) => {
      'id': id,
      'place': _kuwait,
      'tax': tax,
      'label': label,
      'period': {'from': '2026-07-01', 'to': '2026-09-30'},
      'amount': '120.000',
      'currency': 'KWD',
      'paid_on': '2026-10-04',
      'reference': reference,
      'paper': null,
      'note': null,
      'recorded_by': 'Example accountant',
      'recorded_at': '2026-10-05T06:00:00Z',
    };
    final page = await _ledger(
      tester,
      [_balance()],
      more: {
        'payments': [
          paid(1, 'vat', 'Value added tax', 'TT-7781'),
          paid(2, 'customs', 'Customs duty', 'TT-7782'),
        ],
      },
      late: {
        'data': {
          'label': 'Potential',
          'label_ar': 'محتملة',
          'late': [
            {
              'place': _kuwait,
              'tax': 'vat',
              'label': 'Value added tax',
              'charged_by_an_authority': <Json>[],
              'delays': [
                {
                  'label': 'The tax is not paid',
                  'days_late': 12,
                  'since': '2026-10-30',
                  'until': '2026-11-11',
                  'charges': [
                    {
                      'title': 'Late payment',
                      'figure': estimate('45.000'),
                      'reached_the_cap': 'no',
                    },
                  ],
                },
              ],
            },
          ],
        },
        'meta': <String, dynamic>{},
      },
    );

    expect(page.says('On record for other taxes'), isTrue);
    expect(page.says('TT-7782'), isTrue);
    expect(page.says('TT-7781'), isFalse, reason: 'it lies under its tax');
    expect(page.says('What being late could cost'), isTrue);
    expect(page.says('Potential'), isTrue);
    expect(page.says('45.000 KWD'), isTrue);

    // The row of the list: the piece that leads and the cost of being late name the tax as well.
    await page.tap('No day on record');
    expect(page.says('TT-7781'), isTrue);
    expect(page.says('No receipt on file'), isTrue);
    expect(page.lines, contains('Add the receipt'));
    expect(page.lines, contains('Take it out'));
  });

  testWidgets(
    'over every company it says how many are owed, late and not known, and whose books cannot be read',
    (tester) async {
      Json company(int id, String name, int unknown, {int books = 1}) => {
        'legal_entity_id': id,
        'legal_entity': name,
        'counts': {
          'owed': 0,
          'late': 0,
          'not_known': unknown,
          'books': books,
          'books_closed': 0,
          'register_is_on': true,
          'as_of': null,
        },
      };
      final page = await openLegalScreen(
        tester,
        LegalModule.taxLedger,
        answers: {
          '/legal/tax-settlements': {
            'data': [
              {..._unknown, 'id': 1, 'legal_entity_id': 1, 'legal_entity': 'First Trading'},
            ],
            'meta': {
              'companies': [
                company(1, 'First Trading', 1),
                company(2, 'Second Trading', 0, books: 0),
              ],
              'turned_off_for': 0,
              'total': 1,
              'current_page': 1,
              'last_page': 1,
            },
          },
        },
        permissions: [..._records, 'reports.view_combined'],
        page: (auth, filters) => TaxLedgerScreen(
          auth: auth,
          filters: filters
            ..setAvailable(const [
              Company(id: 1, name: 'First Trading', displayName: 'First Trading'),
              Company(id: 2, name: 'Second Trading', displayName: 'Second Trading'),
            ])
            ..legal.chooseEvery(),
          now: DateTime.utc(2026, 9, 1),
        ),
      );

      expect(page.lines, contains('In each of them: Taxes owed: 0, Late: 0.'));
      expect(page.says('Still owed: Not known.'), isTrue);
      expect(page.says('there are none to read: Second Trading.'), isTrue);
    },
  );

  testWidgets('a reader records nothing, and so does whoever only decides', (tester) async {
    for (final who in [_reads, _decides]) {
      final page = await _ledger(tester, [_balance()], permissions: who);

      expect(page.says('900.000 KWD'), isTrue);
      for (final act in ['Record a payment', 'Name its entry in the books']) {
        expect(page.says(act), isFalse, reason: act);
      }
    }
  });

  testWidgets('neither the ledger nor a register opens without both permissions on estimated tax', (
    tester,
  ) async {
    for (final missing in const ['legal.view_financial_exposure', 'tax.view_exposure']) {
      final others = [..._reads.where((one) => one != missing), 'finance.view', 'finance.view_tax'];

      for (final page in [
        await _ledger(tester, [_balance()], permissions: others),
        await _provisions(tester, [_provision(1, const {})], permissions: others),
      ]) {
        expect(page.says('00.000 KWD'), isFalse, reason: 'without $missing');
        expect(
          page.asked.where((one) => one.path.contains('/tax-')),
          isEmpty,
          reason: 'without $missing',
        );
      }
    }
  });

  group('Tax paid in another country', () {
    testWidgets('says where, on what, and what proves it', (tester) async {
      final page = await _credits(tester, [
        _credit(1, {
          'taxed_in': _exampleland,
          'taxed_on': 'income_received',
          'income': '3000.000',
          'documents': 2,
          'paper': {
            'id': 61,
            'title': 'Certificate of the authority',
            'title_ar': 'شهادة الجهة',
            'withheld': false,
          },
          'withheld_from': [
            {'name': 'INV/2026/0011', 'on': '2026-08-04', 'tax': '50.000', 'income': '1000.000'},
            {'name': 'INV/2026/0012', 'on': '2026-08-04', 'tax': '100.000', 'income': '2000.000'},
          ],
        }),
        _credit(2, {
          'taxed_in': _exampleland,
          'taxed_on': 'branch_profit',
          'documents': 3,
          'paper': {'id': null, 'title': null, 'title_ar': null, 'withheld': true},
        }),
      ]);

      expect(page.says('2 credits in force'), isTrue);
      await page.tap('1 Jan 2026 – 28 Jan 2026');
      expect(page.says('Held back in Exampleland on money received from there.'), isTrue);
      expect(page.says('It was paid on 3,000.000 KWD before costs.'), isTrue);
      expect(page.lines, contains('Certificate of the authority'));
      expect(page.says('INV/2026/0011'), isFalse, reason: 'they are read when they are asked for');
      await page.tap('2 documents');
      expect(page.says('INV/2026/0011'), isTrue);
      expect(page.says('On 1,000.000 KWD before tax.'), isTrue);

      await page.tap('1 Feb 2026 – 28 Feb 2026');
      expect(page.says('Paid in Exampleland on the profit of a branch there.'), isTrue);
      expect(page.says('Made from 3 documents in the books.'), isTrue);
      expect(page.says('The paper that proves it is not open to you.'), isTrue);
    });

    testWidgets('is asked for only where the tax is one on a profit', (tester) async {
      final page = await _credits(
        tester,
        const [],
        more: {
          '/legal/jurisdictions': {
            'data': [
              {..._kuwait, 'code': 'KW', 'level': 'country'},
              {..._exampleland, 'level': 'country'},
              {'id': 21, 'code': 'YY-1', 'name': 'North Province', 'level': 'province'},
            ],
          },
        },
      );

      await page.tap('Record a credit');
      await page.tap('Tax');
      await page.tap('Value added tax');
      expect(page.says('Country it was paid in'), isFalse);

      await page.tap('Tax');
      await page.tap('Corporate income tax');
      expect(page.says('What was taxed there'), isFalse, reason: 'most credits are paid at home');
      await page.tap('Country it was paid in');
      expect(page.says('North Province'), isFalse, reason: 'it was paid in a country');
      await page.tap('Exampleland');
      expect(page.says('What was taxed there'), isTrue);
      expect(page.says('Income it was paid on'), isTrue);
    });
  });

  group('Tax a customer in another country held back', () {
    testWidgets('is listed by country, with what no line holds beneath', (tester) async {
      final page = await _credits(
        tester,
        const [],
        heldBack: _heldBack({
          'countries': [
            _abroad({
              'waiting': 1,
              'documents': [
                _document(11),
                _document(12, {
                  'credit_id': 71,
                  'customer': {'name': null, 'name_withheld': true},
                }),
              ],
            }),
            _abroad({
              'code': 'QQ',
              'name': 'Sampleland',
              'is_on_record': false,
              'waiting': 1,
              'held_back': null,
              'income': null,
              'documents': [_document(13)],
            }),
          ],
          'not_listed': 3,
          'unplaced': 1,
          'unsorted': 2,
          'incomplete': unavailable('missing_exchange_rate', 'A rate for one day is missing.'),
        }),
      );

      final asked = page.last(_list).query;
      expect(asked['company_id'], '1');
      expect(asked['from'], matches(RegExp(r'^\d{4}-\d{2}-01$')));
      expect(asked['to']!.compareTo(asked['from']!), greaterThan(0));

      expect(page.says('Exampleland'), isTrue);
      expect(page.says('100.000 KWD'), isTrue);
      expect(page.times('1 document is not on the register yet.'), 2);
      expect(page.says('This country is not among the places on record'), isTrue);
      expect(page.says('3 more documents are not listed. Choose a shorter period.'), isTrue);
      expect(page.says('1 document with tax held back names a customer with no country'), isTrue);
      expect(page.says('2 documents to customers abroad have a tax taken off them'), isTrue);
      expect(page.lines, contains('Sort taxes'));
      expect(page.says('A rate for one day is missing.'), isTrue);
      expect(page.times('Put it on the register'), 1, reason: 'a credit has to name its country');

      await page.tap('2 documents');
      expect(page.says('Example Buyer LLC'), isTrue);
      expect(page.says('On the register'), isTrue);
    });

    testWidgets('is put on the register with its paper, for the documents somebody chose', (
      tester,
    ) async {
      final page = await _credits(
        tester,
        const [],
        heldBack: _heldBack({
          'countries': [_abroad()],
        }),
        more: {
          '/legal/entities/1/documents': {
            'data': [
              {'id': 61, 'title': 'Certificate of the authority', 'title_ar': 'شهادة الجهة'},
            ],
          },
          'POST $_list': {
            'data': {'id': 73},
          },
        },
      );

      await page.tap('Put it on the register');
      expect(page.says('Put tax held back in Exampleland on the register'), isTrue);
      expect(page.says('The amounts are taken from the documents.'), isTrue);
      expect(page.says('Comes off the tax in'), isFalse, reason: 'one place is no choice');
      await page.tap('Documents');
      await page.tap('INV/2026/0012');
      await page.tap('Apply');
      await page.tap('May it be taken?');
      await page.tap('It may be taken');
      await page.tap('The paper that proves it');
      await page.enter('Search', 'cert');
      await tester.pump(const Duration(seconds: 1));
      await page.settle();
      await page.tap('Certificate of the authority');
      await page.enter('What it rests on (In English)', 'The certificate names the payment.');
      await page.enter('What it rests on (In Arabic)', 'الشهادة تسمّي الدفعة.');
      await page.tap('Put it on the register');

      expect(page.asked.lastWhere((one) => one.method == 'POST').body, {
        'documents': [11],
        'eligibility': 'eligible',
        'document_id': 61,
        'eligibility_basis': 'The certificate names the payment.',
        'eligibility_basis_ar': 'الشهادة تسمّي الدفعة.',
        'company_id': 1,
        'country': 'YY',
        'period_from': '2026-07-01',
        'period_to': '2026-09-30',
      });
      expect(
        page.asked.where((one) => one.path == '/legal/entities/1/tax-credits'),
        hasLength(2),
        reason: 'the register is read again',
      );
    });

    testWidgets('is not shown without the right to recorded tax, nor put down by a reader', (
      tester,
    ) async {
      final estimates = await _credits(tester, [_credit(1)], permissions: _records);
      expect(estimates.says('Tax held back abroad'), isFalse);
      expect(estimates.asked.where((one) => one.path == _list), isEmpty);

      final reader = await _credits(
        tester,
        const [],
        heldBack: _heldBack({
          'countries': [_abroad()],
        }),
        permissions: const [..._reads, 'finance.view', 'finance.view_tax'],
      );
      expect(reader.says('2 documents are not on the register yet.'), isTrue);
      expect(reader.says('Put it on the register'), isFalse);
    });

    testWidgets('says why where the books cannot be read, and none only where there is none', (
      tester,
    ) async {
      final closed = await _credits(
        tester,
        const [],
        heldBack: _heldBack({
          'why': unavailable('no_company_in_scope', 'Its books hold no documents.'),
        }),
      );
      expect(closed.says('Its books hold no documents.'), isTrue);
      expect(
        closed.says('No document of this period shows'),
        isFalse,
        reason: 'unknown is not none',
      );

      expect(
        (await _credits(
          tester,
          const [],
        )).says('No document of this period shows tax held back in another country.'),
        isTrue,
      );
    });

    testWidgets('reads in Arabic with its figures where they were written', (tester) async {
      final page = await _credits(
        tester,
        [
          _credit(1, {
            'taxed_in': _exampleland,
            'taxed_on': 'income_received',
            'income': '3000.000',
          }),
        ],
        heldBack: _heldBack({
          'countries': [_abroad()],
          'not_listed': 3,
          'unplaced': 1,
          'unsorted': 2,
        }),
        locale: 'ar',
      );

      expect(page.says('بلد المثال'), isTrue);
      expect(page.driftingFigures(), isEmpty);
    });
  });

  group('An entry of a register', () {
    test('counts only while it is in force', () {
      EntryStanding of(Json over) => RegisterEntry(_provision(1, over)).standing;

      expect(of(const {}), EntryStanding.carried);
      expect(
        of(const {'is_carried': false, 'superseded_by_id': 9}),
        EntryStanding.replaced,
        reason: 'the one after it counts and this one does not',
      );
      expect(of(const {'is_carried': false, 'status': 'proposed'}), EntryStanding.proposed);
      expect(of(const {'is_carried': false, 'status': 'released'}), EntryStanding.released);
    });

    testWidgets('that was proposed waits for an approval, which its author does not give', (
      tester,
    ) async {
      final proposed = _provision(2, const {'is_carried': false, 'status': 'proposed'});
      final asked = {
        ...proposed,
        'approval': {'id': 41, 'status': 'approved'},
      };

      expect(_offered(await _provisions(tester, [proposed])), ['Ask for approval', 'Take it back']);
      // Once it is approved, somebody who may decide carries it out, and nobody else.
      expect(_offered(await _provisions(tester, [asked])), ['Take it back']);
      expect(_offered(await _provisions(tester, [asked], permissions: _decides)), [
        'Put it in force',
        'Refuse',
      ]);
    });

    testWidgets('that waits is decided on the piece beside the sum, with what it rests on', (
      tester,
    ) async {
      final page = await _provisions(tester, [
        _provision(1, const {}),
        _provision(2, {
          'is_carried': false,
          'status': 'proposed',
          'approval': {'id': 40, 'status': 'pending'},
          'amount': estimate('200.000', basis: 'The first to come.'),
        }),
        _provision(3, {
          'is_carried': false,
          'status': 'proposed',
          'amount': estimate('300.000', basis: 'Nine per cent of a profit.'),
        }),
      ]);

      // The one this reader can take further goes before the one that waits for somebody else.
      expect(page.says('Nine per cent of a profit.'), isTrue);
      expect(page.times('300.000 KWD'), 1, reason: 'it stands in no list beneath');
      expect(page.says('The first to come.'), isFalse);
      expect(page.says('Request 40 is waiting for a decision.'), isTrue);
      expect(page.times('Ask for approval'), 1);
      await page.tap('1 Feb 2026 – 28 Feb 2026');
      expect(page.says('The first to come.'), isTrue);
    });

    testWidgets('of the results is drawn as the way of the losses, each period under it', (
      tester,
    ) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.taxLedger,
        answers: {
          '/legal/entities/1/tax-period-results': {
            'data': {
              'results': [
                {..._provision(1, const {}), 'amount': null, 'result': estimate('-48.000')},
              ],
              'counts': {'carried': 1, 'awaiting_decision': 0},
            },
            'meta': {
              'tax_types': ['vat'],
            },
          },
          '/legal/entities/1/tax-loss-schedule': {
            'data': {
              'currency': 'KWD',
              'closing_balance': estimate('30.000'),
              'closing_as_at': '2024-12-31',
              'periods': [
                {
                  'period': {'from': '2023-01-01', 'to': '2023-12-31'},
                  'result': _kept('-48.000'),
                  'opening_balance': _kept('0.000'),
                  'closing_balance': _kept('48.000'),
                  'movement': {
                    'arising': _kept('48.000'),
                    'utilised': _kept('0.000'),
                    'expired': _kept('0.000'),
                  },
                },
                {
                  'period': {'from': '2024-01-01', 'to': '2024-12-31'},
                  'result': _kept('30.000'),
                  'opening_balance': _kept('48.000'),
                  'closing_balance': _kept('30.000'),
                  'ceiling': _kept('18.000'),
                  'profit_after_losses': _kept('12.000'),
                  'movement': {
                    'arising': _kept('0.000'),
                    'utilised': _kept('18.000'),
                    'expired': _kept('0.000'),
                  },
                },
              ],
            },
          },
        },
        permissions: _records,
        page: (auth, filters) =>
            TaxRegisterScreen(auth: auth, filters: filters, register: TaxRegister.results),
      );

      expect(page.says('New loss 2023'), isTrue);
      expect(page.says('Used 2024'), isTrue);
      expect(page.says('Used 2023'), isFalse, reason: 'a step of nothing is none');
      expect(page.says('Profit left to tax'), isFalse);
      await page.tap('How the losses were used');
      expect(page.says('No more than 18.000 KWD could be used.'), isTrue);
      expect(page.says('Profit left to tax: 12.000 KWD.'), isTrue);
      expect(_offered(page), ['Revise', 'Ask to take it off']);
    });

    testWidgets('of nought says what the nought counts, with nothing to open first', (
      tester,
    ) async {
      const basis = 'What is on record here, and not what is owed.';
      final page = await _provisions(
        tester,
        const [],
        total: {...estimate('0.000'), 'basis': basis},
      );

      expect(page.lines, containsAllInOrder(['No provision is recorded.', basis]));
    });

    testWidgets('of closed entries alone does not say that nothing was recorded', (tester) async {
      final page = await _provisions(tester, [
        _provision(1, {'is_carried': false, 'status': 'released'}),
      ], total: estimate('0.000'));

      expect(page.says('No provision is recorded.'), isFalse, reason: '${page.lines}');
      expect(page.says('No provision is in force.'), isTrue, reason: '${page.lines}');
    });

    testWidgets('that waits for its approvers offers the way to them and nothing to press', (
      tester,
    ) async {
      final page = await _provisions(tester, [
        _provision(2, const {
          'is_carried': false,
          'status': 'proposed',
          'approval': {'id': 41, 'status': 'pending'},
        }),
      ], permissions: _decides);

      expect(page.lines, contains('Open Approvals'));
      expect(_offered(page), ['Refuse']);
    });

    testWidgets('in force comes off only by an approval of its own', (tester) async {
      final carried = _provision(1, const {});
      expect(_offered(await _provisions(tester, [carried])), ['Revise', 'Ask to take it off']);
      expect(_offered(await _provisions(tester, [carried], permissions: _decides)), isEmpty);

      final released = {
        ...carried,
        'approval': {'id': 42, 'status': 'approved'},
      };
      expect(_offered(await _provisions(tester, [released], permissions: _decides)), [
        'Take it off',
      ]);
    });

    testWidgets('is put in force under the approval that was given for it', (tester) async {
      final page = await _provisions(tester, [
        _provision(3, const {
          'is_carried': false,
          'status': 'proposed',
          'approval': {'id': 41, 'status': 'approved'},
        }),
      ], permissions: _decides);

      await page.tap('Put it in force');
      await page.tap('Put it in force');

      expect(page.last('/legal/tax-provisions/3/approve').body, {'approval_id': 41});
    });

    testWidgets('is only read by whoever may only read', (tester) async {
      final page = await _provisions(tester, [_provision(1, const {})], permissions: _reads);

      expect(page.says('100.000 KWD'), isTrue);
      expect(_offered(page), isEmpty);
      expect(page.lines, isNot(contains('Record a provision')));
    });
  });
}
