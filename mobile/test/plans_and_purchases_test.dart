/// Money somebody plans for and what to buy, answered on their own pages.
///
/// What has to hold on a handset: an answer carries the fingerprint of what was read; whoever was a
/// moment later is told so and sees who decided; what has moved is read again with the reason beside
/// it; and nobody is offered an act the server would refuse them.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/reorder_screen.dart';

import 'legal_screen.dart';

final _read = 'a' * 64;
final _moved = 'b' * 64;

/// A request beside the thing it is about, as somebody sees it who may answer it.
Json _asks([Json over = const {}]) => {
  'id': 73,
  'status': 'pending',
  'payload_digest': _read,
  'requested_by': 'Amal',
  'requested_at': '2026-12-20T06:00:00+00:00',
  'request_note': null,
  'is_mine': false,
  'may_decide': true,
  'may_withdraw': true,
  'needs_somebody_else': false,
  'why_not_yours': null,
  ...over,
};

final _byMe = _asks({'is_mine': true, 'may_decide': false, 'needs_somebody_else': true});

/// The same as somebody sees it who may not.
Json _closed(String missing) => _asks({
  'may_decide': false,
  'may_withdraw': false,
  'why_not_yours': {'en': missing, 'ar': 'يحتاج إلى صلاحية.'},
});

Json _rent([Json over = const {}]) => {
  'id': 24,
  'company_id': 1,
  'direction': 'outflow',
  'label': 'Rent of the second shop',
  'amount': '900.250000',
  'currency': 'KWD',
  'currency_decimals': 3,
  'expected_on': '2027-01-15',
  'status': 'proposed',
  'note': null,
  'pays_for': null,
  'decided_by': null,
  'decided_at': null,
  'decision_note': null,
  'waiting': _asks(),
  ...over,
};

final _approved = _rent({
  'status': 'approved',
  'decided_by': 'Badr',
  'decided_at': '2026-12-22T06:00:00+00:00',
  'waiting': null,
});

final _statement = <String, dynamic>{
  'data': {
    'horizon': {'as_of': '2026-12-22', 'to': '2027-03-21', 'days': 90, 'grain': 'week'},
    'basis': 'expected',
    'scenario': 'base',
    'opening_cash': money('900.000'),
    'closing_cash': money('800.000'),
    'minimum_cash': money('800.000'),
    'minimum_on': '2027-01-30',
    'first_shortfall': null,
    'has_assumptions': false,
    'buckets': [
      {
        'bucket': '2027-01-30',
        'opening': money('900.000'),
        'inflow': money('0.000'),
        'outflow': money('100.000'),
        'closing': money('800.000'),
      },
    ],
    'inputs': <String, dynamic>{},
    'warnings': <Object>[],
  },
  'meta': {
    'currency': 'KWD',
    'currency_decimals': 3,
    'horizon_presets': [30, 60, 90],
    'bases': ['confirmed', 'expected'],
    'scenarios': ['base'],
  },
};

Json _suggestion([Json over = const {}]) => {
  'product_id': 42,
  'company_id': 1,
  'product': 'Example Hand Gel 50ml',
  'risk': 'critical',
  'actionable': true,
  'unit': null,
  'on_hand': '50.000',
  'cover_days': 10,
  'reorder_point': '96.774',
  'suggested_quantity': '46.774',
  'depletion_date': '2026-12-28',
  'estimated_cost': '70.161',
  'cost_currency': 'KWD',
  'decision': null,
  'decision_moved': null,
  'waiting': null,
  ...over,
};

Json _toBuy(String quantity, [Json over = const {}]) => _asks({
  'asked': {'unit': null, 'decision': 'approved', 'quantity': quantity, 'reference': null},
  ...over,
});

const _changed = 'What you were shown has changed since.';
final (int, Object) _refused = (
  422,
  {
    'message': 'Nothing was changed.',
    'message_ar': 'لم يتغيّر شيء.',
    'problems': ['digest_mismatch'],
    'details': [
      {'code': 'digest_mismatch', 'en': _changed, 'ar': 'تغيّر ما عُرض عليك.'},
    ],
  },
);

/// The cash page with one plan on it, and with [then] once an answer was sent and it is read again.
Future<LegalScreen> _withPlan(
  WidgetTester tester,
  Json first, {
  Json? then,
  Object answer = const <String, dynamic>{},
  String locale = 'en',
}) {
  var sent = false;

  return openLegalScreen(
    tester,
    LegalModule.simulator,
    answers: {
      '/analytics/cash-flow': _statement,
      '/analytics/cash-flow/assumptions': (Asked _) => {
        'data': [sent ? then : first],
        'meta': {
          'permissions': {'finance.plan_cash': true},
          'needs_somebody_else': true,
        },
      },
      'PATCH /analytics/cash-flow/assumptions/24': (Asked _) {
        sent = true;

        return answer;
      },
    },
    permissions: const ['finance.view', 'finance.plan_cash'],
    locale: locale,
    page: (auth, filters) => CashFlowScreen(auth: auth, filters: filters),
  );
}

/// The page of what to buy with one suggestion on it, where two people have to agree.
Future<LegalScreen> _withSuggestion(
  WidgetTester tester,
  Json first, {
  Json? then,
  Object answer = const <String, dynamic>{},
  bool mayDecide = true,
  String locale = 'en',
}) {
  var sent = false;

  return openLegalScreen(
    tester,
    LegalModule.simulator,
    answers: {
      '/analytics/metrics': {'data': <Object>[], 'meta': <String, dynamic>{}},
      '/kpis/definitions': {'data': <Object>[], 'meta': <String, dynamic>{}},
      '/analytics/reorder': (Asked _) => {
        'data': [sent ? then : first],
        'meta': {
          'by_risk': {'critical': 1},
          'products_asked': 1,
          'recommendations': 1,
          'actionable': 1,
          'can_decide': mayDecide,
          'needs_somebody_else': true,
        },
      },
      'POST /analytics/reorder/decisions': (Asked _) {
        sent = true;

        return answer;
      },
    },
    permissions: const ['inventory.view', 'inventory.decide_reorder'],
    locale: locale,
    page: (auth, filters) => ReorderScreen(auth: auth, filters: filters),
  );
}

List<Object?> _written(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method != 'GET') one.body,
];

int _readings(LegalScreen page) => [
  for (final one in page.asked)
    if (one.method == 'GET' && one.path == '/analytics/reorder') one,
].length;

List<String> _offers(LegalScreen page) => [
  for (final label in const ['Approve', 'Refuse', 'Withdraw', 'Ask to buy it', 'Decide to buy'])
    if (page.lines.contains(label)) label,
];

void main() {
  testWidgets('a plan is approved for what was read, and whoever was a moment later is told so', (
    tester,
  ) async {
    const late = 'This plan was not found, or it has been decided already.';

    for (final (answer, said) in <(Object, String)>[
      ({'data': _approved}, 'Approved.'),
      ((404, {'message': late, 'message_ar': 'سبق البتّ فيه.'}), late),
    ]) {
      final page = await _withPlan(tester, _rent(), then: _approved, answer: answer);
      expect(page.says('Asked by Amal'), isTrue);

      await page.tap('Approve');
      expect(_written(page), [
        {'status': 'approved', 'seen_digest': _read},
      ]);
      expect(page.lines, contains(said));
      expect(page.says('Approved by Badr'), isTrue);
      expect(page.says('Asked by Amal'), isFalse, reason: 'nothing waits any more');
    }
  });

  testWidgets('a purchase that moved is read again, and the next answer is to what stands now', (
    tester,
  ) async {
    final page = await _withSuggestion(
      tester,
      _suggestion({'waiting': _toBuy('46.774')}),
      then: _suggestion({
        'suggested_quantity': '86.774',
        'waiting': _toBuy('86.774', {'payload_digest': _moved}),
      }),
      answer: _refused,
    );

    await page.tap('Approve');
    expect(_readings(page), 2);
    expect(page.lines, contains('Waiting for approval to buy 86.774'));
    expect(page.says(_changed), isTrue, reason: 'the reason stays beside what stands now');

    await page.tap('Approve');
    expect([for (final body in _written(page)) (body! as Json)['seen_digest']], [_read, _moved]);
  });

  testWidgets('what is refused on the sheet is what was read when it was opened', (tester) async {
    final page = await _withSuggestion(
      tester,
      _suggestion({'waiting': _toBuy('46.774')}),
      then: _suggestion({
        'waiting': _toBuy('46.774', {'payload_digest': _moved}),
      }),
      answer: _refused,
    );

    await page.tap('Refuse');
    await page.enter('Why, for whoever asked', 'Too much');
    await page.tap('Refuse');
    await page.tap('Refuse');

    expect(
      _written(page),
      List.filled(2, {
        'company': 1,
        'product': 42,
        'status': 'rejected',
        'note': 'Too much',
        'seen_digest': _read,
      }),
    );
  });

  testWidgets('whoever asked takes it back, and whoever may not decide is told what is missing', (
    tester,
  ) async {
    final mine = await _withPlan(
      tester,
      _rent({'waiting': _byMe}),
      then: _rent({'status': 'withdrawn', 'waiting': null}),
    );
    expect(mine.says('somebody else decides it'), isTrue);
    expect(_offers(mine), ['Withdraw']);

    await mine.tap('Withdraw');
    expect(_written(mine), [
      {'status': 'withdrawn'},
    ]);

    const missing = 'It needs the permission “Decide on reorder recommendations”.';
    final theirs = await _withSuggestion(
      tester,
      _suggestion({'waiting': _closed(missing)}),
      mayDecide: false,
    );
    expect(theirs.lines, contains(missing));
    expect(theirs.lines, contains('A decision about buying it is waiting for approval'));
    expect(_offers(theirs), isEmpty);
  });

  testWidgets('in Arabic what waits reads in Arabic, with its figures in place', (tester) async {
    final plan = await _withPlan(tester, _rent(), locale: 'ar');
    expect(plan.says('طلبه Amal في'), isTrue);
    expect(plan.driftingFigures(), isEmpty);

    final purchase = await _withSuggestion(
      tester,
      _suggestion({'waiting': _toBuy('46.774')}),
      locale: 'ar',
    );
    expect(purchase.says('بانتظار الموافقة على شراء 46.774'), isTrue);
    expect(purchase.driftingFigures(), isEmpty);
  });
}
