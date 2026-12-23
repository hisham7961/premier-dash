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
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    '/legal/entities/1/tax-settlements': _settlements(balances),
    '/legal/entities/1/tax-lateness': _nothingLate,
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

Future<LegalScreen> _provisions(
  WidgetTester tester,
  List<Json> entries, {
  List<String> permissions = _records,
}) => openLegalScreen(
  tester,
  LegalModule.taxLedger,
  answers: {
    '/legal/entities/1/tax-provisions': {
      'data': {
        'provisions': entries,
        'carried_total': estimate('100.000'),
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

    testWidgets('and not known stands apart, with a payment still to be recorded', (tester) async {
      final page = await _ledger(tester, [_unknown]);

      expect(page.says('What is not known'), isTrue);
      expect(page.says('Nothing is still owed'), isFalse);
      expect(page.lines, contains('Record a payment'));
    });
  });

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
