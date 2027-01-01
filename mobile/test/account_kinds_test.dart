/// Expense accounts Odoo gives no kind for, on the handset: how much stands on them, who may say what
/// they are for, and that an answer carries the fingerprint of what was read.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/account_kinds_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'legal_screen.dart';

final _read = 'a' * 64;

Json _money(String amount) => {'amount': amount, 'currency': 'KWD', 'decimals': 3};

const _overhead = {'code': 'expense', 'en': 'Operating expense', 'ar': 'مصروف تشغيلي'};

Json _said({required bool mine}) => {
  'id': 9,
  'state': {'code': 'proposed', 'en': 'Waits for approval', 'ar': 'بانتظار الاعتماد'},
  'kind': _overhead,
  'valid_from': '2026-11-01',
  'valid_to': null,
  'reason': 'The account is used for rent',
  'evidence': 'Chart of accounts',
  'proposed_by': 'Amal',
  'proposed_at': '2026-12-20T06:00:00+00:00',
  'decided_by': null,
  'decided_at': null,
  'replaced_because': null,
  'is_applied': false,
  'waiting': {
    'id': 73,
    'status': 'pending',
    'payload_digest': _read,
    'requested_by': 'Amal',
    'requested_at': '2026-12-20T06:00:00+00:00',
    'request_note': null,
    'is_mine': mine,
    'may_decide': !mine,
    'may_withdraw': true,
    'needs_somebody_else': mine,
    'why_not_yours': null,
  },
};

Json _answer({bool mayPropose = true, List<Json> said = const [], bool none = false}) => {
  'data': {
    'companies': [
      {
        'id': 1,
        'name': 'Alpha',
        'may_propose': mayPropose,
        'expenses': none
            ? <Json>[]
            : [
                {
                  'currency': 'KWD',
                  'postings': 2,
                  'without_an_account': 0,
                  'unknown': _money('300.000000'),
                  'all': _money('2300.000000'),
                  'share_percent': '13.0',
                },
              ],
        'closed': <Json>[],
      },
    ],
    'kinds': [
      {..._overhead, 'means_en': 'Stands in operating expenses.', 'means_ar': 'ضمن المصروفات.'},
    ],
    'accounts': none
        ? <Json>[]
        : [
            {
              'account_id': 41,
              'company_id': 1,
              'code': '6990',
              'name': 'Sundries',
              'currency': 'KWD',
              'postings': 2,
              'unknown': 2,
              'amount': _money('300.000000'),
              'unknown_amount': _money('300.000000'),
              'first_on': '2026-11-02',
              'last_on': '2026-12-01',
              'source_says': null,
              'said': said,
            },
          ],
  },
  'meta': <String, dynamic>{},
};

Future<LegalScreen> _open(WidgetTester tester, Json answer, {String locale = 'en'}) =>
    openLegalScreen(
      tester,
      LegalModule.simulator,
      answers: {
        '/finance/account-kinds': answer,
        'POST /finance/account-kinds/1/9/approval': {'data': <String, dynamic>{}},
      },
      permissions: const ['finance.view_expenses', 'finance.classify_accounts'],
      locale: locale,
      page: (auth, filters) => AccountKindsScreen(auth: auth, filters: filters),
    );

void main() {
  testWidgets('it says how much is of a kind not known, and lets it be proposed', (tester) async {
    final page = await _open(tester, _answer());

    expect(page.says('13.0% of all expenses, on 2 postings, is of a kind not known'), isTrue);
    expect(page.lines, contains('6990 Sundries'));
    expect(page.lines, contains('Propose a kind'));
  });

  testWidgets('nobody is offered to propose who may not', (tester) async {
    final page = await _open(tester, _answer(mayPropose: false));

    expect(page.lines, isNot(contains('Propose a kind')));
  });

  testWidgets('an approval carries the fingerprint of what was read', (tester) async {
    final page = await _open(tester, _answer(said: [_said(mine: false)]));

    expect(page.lines, isNot(contains('Propose a kind')), reason: 'one is waiting already');
    await page.tap('Approve');
    expect(
      [
        for (final one in page.asked)
          if (one.method == 'POST') (one.path, one.body),
      ].single.toString(),
      ('/finance/account-kinds/1/9/approval', {'seen_digest': _read}).toString(),
    );
  });

  testWidgets('whoever proposed it is not offered to approve it', (tester) async {
    final page = await _open(tester, _answer(said: [_said(mine: true)]));

    expect(page.lines, isNot(contains('Approve')));
    expect(page.lines, contains('Withdraw'));
  });

  testWidgets('a closed row names the kind its account was given', (tester) async {
    final page = await _open(
      tester,
      _answer(
        mayPropose: false,
        said: [
          {
            ..._said(mine: false),
            'state': {'code': 'approved', 'en': 'Approved', 'ar': 'معتمد'},
            'is_applied': true,
            'waiting': null,
          },
        ],
      )..['data']['accounts'][0]['unknown'] = 0,
    );

    expect(page.lines, contains('Given a kind here'));
    expect(page.says('${_overhead['en']}'), isTrue);
  });

  testWidgets('with nothing to say it says so, in Arabic too', (tester) async {
    final page = await _open(tester, _answer(none: true, mayPropose: false), locale: 'ar');

    expect(page.lines, contains('لكل حساب مصروفات صنف'));
  });
}
