/// What is done outside the platform, on a handset.
///
/// Nothing leaves from the page: an act is asked for, approved, done by a person and then recorded against the approval it
/// had. The page says how many stand at each of these stages, and offers the one that comes next.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/outside_screen.dart';

import 'legal_duties.dart' show both;
import 'legal_screen.dart';

const _outside = '/legal/entities/1/outward';

Map<String, dynamic> _operation(
  String key,
  String label, {
  bool here = false,
  bool never = false,
}) => {
  'key': key,
  'label': label,
  'label_ar': label,
  'about': 'The exact one that was approved.',
  'about_ar': 'The exact one that was approved.',
  'connected': false,
  'never_done_here': never,
  'asked_for_here': here,
  'can_be_about': [both('Contract', 'عقد', 'contract')],
};

Map<String, dynamic> _act(int id, String state, {bool mayRecord = false}) => {
  'id': id,
  'operation': both('Pay', 'الدفع', 'pay'),
  'state': both(state, state, state),
  'about': {
    'kind': both('Tax line', 'بند ضريبي', 'tax_line'),
    'title': 'Example payment $id',
    'title_ar': 'Example payment $id',
  },
  'asked_by': {'id': 5, 'name': 'Example asker'},
  'asked_at': '2026-10-01T08:00:00+00:00',
  'decided_by': state == 'waiting' ? null : {'id': 6, 'name': 'Example approver'},
  'decided_at': state == 'waiting' ? null : '2026-10-02T08:00:00+00:00',
  'expires_at': state == 'waiting' ? null : '2026-12-01T08:00:00+00:00',
  'may_record': mayRecord,
  'to': '/legal/approvals?request=$id',
};

const _deed = {
  'id': 3,
  'operation': {'code': 'pay', 'en': 'Pay', 'ar': 'الدفع'},
  'about': null,
  'done_on': '2026-09-20',
  'recorded_by': {'id': 5, 'name': 'Example asker'},
  'reference': 'EX-204',
  'evidence': null,
  'approval': {'id': 9, 'to': '/legal/approvals?request=9'},
};

Map<String, dynamic> _answer({
  List<Map<String, dynamic>> allowed = const [],
  List<Map<String, dynamic>> done = const [],
  bool mayAsk = true,
  bool moreDone = false,
}) => {
  'data': {'allowed': allowed, 'done': done, 'tried': const <Object>[]},
  'meta': {
    'may_ask': mayAsk,
    'may_try': false,
    'shown': 50,
    'more': {'allowed': false, 'done': moreDone, 'tried': false},
    'not_named': {'allowed': 0, 'done': 0, 'tried': 0},
    'operations': [
      _operation('pay', 'Pay', here: true),
      _operation('sign_a_contract', 'Sign a contract', here: true),
      _operation('change_the_books', 'Change the books', never: true),
    ],
  },
};

Future<LegalScreen> _open(WidgetTester tester, Map<String, dynamic> answer) => openLegalScreen(
  tester,
  LegalModule.approvals,
  answers: {_outside: answer},
  page: (auth, filters) => OutsideScreen(auth: auth, filters: filters),
);

void main() {
  testWidgets('where nothing was asked for, each kind of act is one press from its questions', (
    tester,
  ) async {
    final screen = await _open(tester, _answer());

    expect(screen.says('Nothing has been asked for'), isTrue);
    expect(find.text('Change the books'), findsNothing);

    await screen.tap('Sign a contract', first: true);
    // The act is chosen already, and what it asks is there.
    expect(screen.says('Whoever decides sees exactly what you write here'), isTrue);
    expect(find.text('Sign a contract'), findsWidgets);
  });

  testWidgets('what is approved comes first and is recorded where it stands', (tester) async {
    final screen = await _open(
      tester,
      _answer(allowed: [_act(1, 'waiting'), _act(2, 'allowed', mayRecord: true)], done: [_deed]),
    );

    expect(screen.says('Approved and not yet recorded as done'), isTrue);
    expect(find.text('Example payment 2'), findsOneWidget);
    expect(screen.says('Approved by Example approver on 2 Oct 2026.'), isTrue);

    await screen.tap('Record that it was done', first: true);
    expect(screen.says('The paper that shows it'), isTrue);
  });

  testWidgets('whoever may not ask is offered no act', (tester) async {
    await _open(tester, _answer(allowed: [_act(1, 'waiting')], mayAsk: false));

    expect(find.text('Ask for approval'), findsNothing);
    expect(find.text('Sign a contract'), findsNothing);
    expect(find.text('Record that it was done'), findsNothing);
  });

  testWidgets('a count that is not known is not told', (tester) async {
    await _open(tester, _answer(done: [_deed], moreDone: true));

    expect(find.text('Only the latest 50 are shown.'), findsOneWidget);
    // None waits and none is to be done; of what is done only the newest are here.
    expect(find.text('0'), findsNWidgets(2));
    expect(find.text('1'), findsNothing);
  });
}
