/// One's own work on a handset.
///
/// Work is started, stopped and finished here. A decision and a request to step in are answered
/// where what they are about can be read, so neither is ever ticked off from the list; and work of
/// a company that is not selected is counted and never described.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show ChoiceRow, EntryRow, FoldRow, RoundAct;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/legal/inbox_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';

import 'layout_fit.dart';
import 'legal_duties.dart';
import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

const _inbox = '/legal/inbox';
const _recurring = '/legal/standing-tasks';
const _mayOblige = ['legal.view', 'legal.manage_obligations'];

const _first = {
  'id': 1,
  'name': 'First Trading Company W.L.L.',
  'name_ar': 'شركة الأولى للتجارة ذ.م.م',
};
const _second = {
  'id': 2,
  'name': 'Second Trading Company W.L.L.',
  'name_ar': 'شركة الثانية للتجارة ذ.م.م',
};

final _kinds = {
  'task': both('Work given to you', 'عمل أُسند إليك', 'task'),
  'decision': both('Waits for your decision', 'بانتظار قرارك', 'decision'),
  'step_in': both('You were asked to step in', 'طُلب منك التدخل', 'step_in'),
};
final _due = {
  'overdue': both('Overdue', 'متأخر', 'overdue'),
  'next_7_days': both('In the next 7 days', 'خلال 7 أيام', 'next_7_days'),
  'next_30_days': both('In the next 30 days', 'خلال 30 يوماً', 'next_30_days'),
  'later': both('Later', 'لاحقاً', 'later'),
  'no_date': both('No date', 'بلا تاريخ', 'no_date'),
};
final _states = {
  'open': both('Not started', 'لم يبدأ', 'open'),
  'in_progress': both('In progress', 'قيد العمل', 'in_progress'),
  'blocked': both('Stopped', 'متوقف', 'blocked'),
  'waiting': both('Waiting', 'بالانتظار', 'waiting'),
};
final _cadences = {
  'daily': both('Every day', 'كل يوم', 'daily'),
  'weekly': both('Every week', 'كل أسبوع', 'weekly'),
  'monthly': both('Every month', 'كل شهر', 'monthly'),
  'quarterly': both('Every quarter', 'كل ربع سنة', 'quarterly'),
  'annual': both('Every year', 'كل سنة', 'annual'),
};

/// Work given for a day five days off, and not started.
Map<String, dynamic> _work([Map<String, dynamic> over = const {}, String state = 'open']) => {
  'key': 'task:${over['id'] ?? 3}',
  'kind': _kinds['task'],
  'id': 3,
  'what': both('Prepare a filing', 'تجهيز إقرار', 'obligation_filing'),
  'title': both('Prepare the return', 'تجهيز الإقرار'),
  'is_title_withheld': false,
  'about': both('Sales tax return (example)', 'إقرار ضريبة المبيعات (مثال)'),
  'period_key': '2026-Q4',
  'closes_here': true,
  'detail': null,
  'state': _states[state],
  'blocked_reason': null,
  'due': _due['next_7_days'],
  'on': '2026-12-27',
  'days_left': 5,
  'target_on': '2026-12-27',
  'statutory_due_on': '2027-01-30',
  'since': '2026-12-20T08:00:00+00:00',
  'from': {'id': 9, 'name': 'Example manager'},
  'entity': _first,
  'company': null,
  'link': '/legal/status/1?entity=1',
  ...over,
};

Map<String, dynamic> _toDecide([Map<String, dynamic> over = const {}]) => _work({
  'key': 'decision:34',
  'kind': _kinds['decision'],
  'id': 34,
  'what': null,
  'title': both('Accept evidence that a duty was met', 'قبول دليل على الوفاء بالتزام'),
  'about': null,
  'period_key': null,
  'closes_here': false,
  'due': _due['no_date'],
  'on': null,
  'days_left': null,
  'target_on': null,
  'statutory_due_on': null,
  'link': '/legal/approvals?request=34&entity=1',
  ...over,
}, 'waiting');

Map<String, dynamic> _toStepIn() => _work({
  'key': 'step_in:1',
  'kind': _kinds['step_in'],
  'id': 1,
  'what': null,
  'title': both('Sales tax return (example)', 'إقرار ضريبة المبيعات (مثال)'),
  'about': null,
  'period_key': '2026-Q3',
  'closes_here': false,
  'detail': 'Nobody has started it.',
  'due': _due['overdue'],
  'on': '2026-10-30',
  'days_left': -53,
  'target_on': null,
  'statutory_due_on': '2026-10-30',
  'link': '/legal/status/16?entity=1',
}, 'waiting');

Map<String, dynamic> _waiting(
  List<Map<String, dynamic>> items, {
  int elsewhere = 0,
  List<Map<String, dynamic>>? all,
}) => {
  'data': items,
  'meta': {
    'counts': {
      'total': (all ?? items).length,
      for (final code in _kinds.keys)
        code: (all ?? items).where((one) => (one['kind'] as Map)['code'] == code).length,
      for (final code in _due.keys)
        code: (all ?? items).where((one) => (one['due'] as Map)['code'] == code).length,
    },
    'elsewhere': elsewhere,
    'limit': 500,
    'kinds': _kinds.values.toList(),
    'due_states': _due.values.toList(),
    'states': _states.values.toList(),
  },
};

/// Work that opens a task on the first of every month.
Map<String, dynamic> _comesRound([
  Map<String, dynamic> over = const {},
  String cadence = 'monthly',
]) => {
  'id': 1,
  'entity': _first,
  'company': null,
  'title': 'Reconcile the ledger',
  'detail': null,
  'cadence': _cadences[cadence],
  'hour': 9,
  'weekday': null,
  'day_of_month': 1,
  'month': null,
  'zone': 'Asia/Kuwait',
  'days_to_do_it': 5,
  'enabled': true,
  'owner': {'id': 9, 'name': 'Example manager'},
  'assignee': {'id': 4, 'name': 'Example clerk'},
  'next_on': '2027-01-01',
  'last': null,
  ...over,
};

Map<String, dynamic> _rounds([List<Map<String, dynamic>> rows = const []]) => {
  'data': rows,
  'meta': {'cadences': _cadences.values.toList()},
};

Future<LegalScreen> _open(
  WidgetTester tester,
  Object answer, {
  Object? recurring,
  Map<String, Object> more = const {},
  List<String> permissions = const ['legal.view'],
  List<Map<String, dynamic>> entities = const [_first],
  List<Company> companies = const [],
  int? task,
  String locale = 'en',
  double textScale = 1,
  Brightness brightness = Brightness.light,
}) async {
  final page = await openLegalScreen(
    tester,
    LegalModule.inbox,
    answers: {_inbox: answer, _recurring: recurring ?? _rounds(), ...more},
    page: (auth, filters) {
      if (companies.isNotEmpty) {
        filters
          ..setCanCombine(true)
          ..setAvailable(companies, landing: [for (final one in companies) one.id]);
      }

      return InboxScreen(auth: auth, filters: filters, task: task);
    },
    permissions: permissions,
    entities: legalEntities(entities),
    locale: locale,
    textScale: textScale,
    brightness: brightness,
  );
  await _unfold(tester, page);

  return page;
}

/// Opens every line that holds more under it, so that a test reads all there is on the page.
Future<void> _unfold(WidgetTester tester, LegalScreen page) async {
  final folds = find.byWidgetPredicate((widget) => widget is FoldRow && !widget.isOpen);
  for (var at = 0; at < folds.evaluate().length; at++) {
    final name = find.descendant(of: folds.at(at), matching: find.byType(Text)).first;
    await tester.ensureVisible(name);
    await tester.pump();
    await tester.tap(name);
    await page.settle();
  }
}

Map<String, String> _asked(LegalScreen page, [String path = _inbox]) => {
  for (final MapEntry(:key, :value) in page.last(path).query.entries)
    if (!key.startsWith('companies')) key: value,
};

/// The arrows of the work itself: not those that turn to the next piece, nor the one to everybody's work at the foot.
Finder _waysIn() => find.byElementPredicate(
  (element) =>
      element.widget is Icon &&
      (element.widget as Icon).icon == Signs.onward &&
      element.findAncestorWidgetOfExactType<RoundAct>() == null &&
      element.findAncestorWidgetOfExactType<EntryRow>()?.name != 'Everybody’s work',
);

void main() {
  testWidgets('what waits is listed by when, the late first, and says what is asked and by whom', (
    tester,
  ) async {
    final page = await _open(tester, _waiting([_work(), _toDecide(), _toStepIn()]));
    final lines = page.lines;

    expect(page.reads(['Waiting for you', '3']), isTrue);
    expect(page.says('1 is overdue'), isTrue);
    expect(page.says('1 is due in the next 7 days'), isTrue);
    expect(
      [lines.indexOf('Overdue'), lines.indexOf('In the next 7 days'), lines.indexOf('No date')],
      allOf(
        everyElement(isNonNegative),
        orderedEquals([
          ...[
            lines.indexOf('Overdue'),
            lines.indexOf('In the next 7 days'),
            lines.indexOf('No date'),
          ]..sort(),
        ]),
      ),
    );
    expect(page.says('Prepare a filing, for Sales tax return (example), Q4 2026'), isTrue);
    expect(page.says('In 5 days'), isTrue);
    expect(page.says('53 days ago'), isTrue);
    expect(page.says('The law gives until 30 Jan 2027'), isTrue);
    expect(page.says('From Example manager, 20 Dec 2026'), isTrue);
    // Whose it is goes without saying while there is only one entity in reach.
    expect(page.says('First Trading'), isFalse);
  });

  testWidgets('work the legal officer put there says so and names nobody, until it is handed on', (
    tester,
  ) async {
    final mark = fromTheOfficer(
      because: const {
        'code': 'work',
        'en': 'Work to put on the list',
        'ar': 'أعمال تُضاف إلى القائمة',
      },
      standsAs: const {'code': 'open', 'en': 'Open task', 'ar': 'مهمة مفتوحة'},
    );
    const made =
        'Made by the legal officer on 20 Dec 2026, while it went through: Work to put on the list.';

    final page = await _open(
      tester,
      _waiting([
        _work({'from': null, 'from_the_officer': mark}),
      ]),
    );
    expect(page.says(made), isTrue);
    expect(page.says('Example manager'), isFalse);
    expect(page.says('Since 20 Dec 2026'), isFalse);

    final handedOn = await _open(
      tester,
      _waiting([
        _work({'from_the_officer': mark}),
      ]),
    );
    expect(handedOn.says(made), isTrue);
    expect(handedOn.says('From Example manager, 20 Dec 2026'), isTrue);
  });

  testWidgets('a decision and a request to step in are answered where they can be read', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([
        _toDecide(),
        _toStepIn(),
        // Reading a changed text ends with the decision on it, so it is started and not finished.
        _work({
          'id': 8,
          'closes_here': false,
          'title': both('Read the new text', 'قراءة النص الجديد'),
        }),
      ]),
    );

    expect(page.lines, contains('Start'));
    expect(page.lines, isNot(contains('Finish')));
    expect(page.times('Start'), 1);
    expect(_waysIn(), findsNWidgets(3));
  });

  testWidgets(
    'a title that can name somebody is withheld, and the work is still there to be done',
    (tester) async {
      final page = await _open(
        tester,
        _waiting([
          _work({'title': null, 'is_title_withheld': true, 'link': null}),
        ]),
      );

      expect(page.says('Title withheld, because it can name somebody'), isTrue);
      expect(page.lines, contains('Start'));
      expect(_waysIn(), findsNothing);
    },
  );

  testWidgets('work for a later day and work without one are counted like the rest', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([
        _work(),
        _work({'id': 4, 'due': _due['later'], 'on': '2027-06-30', 'days_left': 190}),
        _toDecide(),
      ]),
    );
    expect(page.says('1 is due in the next 7 days'), isTrue);
    expect(page.says('1 is due later'), isTrue);
    expect(page.says('1 has no date'), isTrue);
  });

  testWidgets('work in companies that are not selected is counted and not described', (
    tester,
  ) async {
    final page = await _open(tester, _waiting([_work()], elsewhere: 2));
    expect(page.says('2 wait in companies you have not selected'), isTrue);

    final none = await _open(tester, _waiting([], elsewhere: 1));
    expect(none.says('Nothing waits for you in the selected companies'), isTrue);
    expect(none.says('1 waits in a company you have not selected'), isTrue);
  });

  testWidgets('it is narrowed by entity, company, kind, day and state, each taken off again', (
    tester,
  ) async {
    final all = [_work(), _toDecide()];
    final page = await _open(
      tester,
      (Asked request) => request.query.containsKey('kind')
          ? _waiting([
              _work({'entity': _second}),
            ], all: all)
          : _waiting(all),
      entities: const [_first, _second],
      companies: const [
        Company(id: 1, name: 'First Co', displayName: 'First Co'),
        Company(id: 2, name: 'Second Co', displayName: 'Second Co'),
      ],
    );
    expect(page.says('First Trading Company W.L.L.'), isTrue, reason: 'two entities are in reach');

    await page.tap('Filters');
    await page.tap('Legal entity');
    await page.tap('Second Trading Company W.L.L.');
    await page.tap('What is asked of you');
    await page.tap('Work given to you');
    await page.tap('When');
    await tester.tap(find.widgetWithText(ChoiceRow, 'In the next 7 days'));
    await page.settle();
    await page.tap('State');
    await tester.tap(find.widgetWithText(ChoiceRow, 'Not started'));
    await page.settle();
    await page.tap('Company');
    await page.tap('Second Co');
    await page.tap('Apply');

    expect(_asked(page), {
      'entity': '2',
      'kind': 'task',
      'due': 'next_7_days',
      'state': 'open',
      'company': '2',
    });
    expect(_asked(page, _recurring), {'entity': '2'});
    expect(page.reads(['Waiting for you', '2']), isTrue, reason: 'how much there is stays');

    await tester.tap(find.byTooltip('Show everything').first);
    await page.settle();
    expect(_asked(page).containsKey('entity'), isFalse);
  });

  testWidgets('nothing waiting, nothing that matches, a refusal and a failure are four pages', (
    tester,
  ) async {
    final empty = await _open(tester, _waiting([]));
    expect(empty.says('Nothing waits for you'), isTrue);
    expect(empty.lines, isNot(contains('Filters')));

    final unmatched = await _open(
      tester,
      (Asked request) =>
          request.query.containsKey('kind') ? _waiting([], all: [_work()]) : _waiting([_work()]),
    );
    await unmatched.tap('Filters');
    await unmatched.tap('What is asked of you');
    await unmatched.tap('Waits for your decision');
    await unmatched.tap('Apply');
    expect(unmatched.says('Nothing matches these filters.'), isTrue);

    final refused = await _open(tester, 403);
    expect(refused.says('Your account does not have access to this.'), isTrue);
    expect(refused.says('Nothing waits for you'), isFalse);

    final failed = await _open(tester, 500);
    expect(failed.says('Something went wrong'), isTrue);
    expect(failed.lines, contains('Try again'));
  });

  testWidgets('a link to a piece of work opens on it alone, or says that it is not on the list', (
    tester,
  ) async {
    final items = [
      _work({'id': 3}),
      _work({'id': 7, 'title': both('Renew the licence', 'تجديد الرخصة')}),
    ];
    final page = await _open(tester, _waiting(items), task: 7);
    expect(page.says('The work you followed'), isTrue);
    expect(page.says('Renew the licence'), isTrue);
    expect(page.says('Prepare the return'), isFalse);

    await page.tap('Show all');
    expect(page.says('Prepare the return'), isTrue);

    final gone = await _open(tester, _waiting(items), task: 99);
    expect(gone.says('The work you followed is not on your list.'), isTrue);
    expect(gone.says('Prepare the return'), isTrue);
  });

  testWidgets(
    'work is started at once, stopped only with a reason, and finished after a question',
    (tester) async {
      var state = 'open';
      const progress = '/legal/inbox/tasks/3/progress';
      final page = await _open(
        tester,
        (Asked _) => _waiting([_work(const {}, state)]),
        more: {
          'POST $progress': (Asked request) {
            state = '${(request.body as Map)['state']}';

            return {
              'data': {'id': 3, 'state': state},
            };
          },
        },
      );

      await page.tap('Start');
      expect(page.last(progress).body, {'state': 'in_progress'});
      expect(page.says('In progress'), isTrue);

      await page.tap('Stop');
      await page.tap('Stop');
      expect(page.says('This is needed first.'), isTrue, reason: 'a reason is asked for');
      expect(state, 'in_progress');
      await page.enter('Reason', 'The bank has not answered.');
      await page.tap('Stop');
      expect(page.last(progress).body, {
        'state': 'blocked',
        'reason': 'The bank has not answered.',
      });

      await page.tap('Take up again');
      expect(state, 'in_progress');
      await page.tap('Finish');
      expect(page.says('Is it finished?'), isTrue);
      expect(state, 'in_progress', reason: 'the question is not the answer');
      await page.tap('Finish');
      expect(state, 'done');
      expect(page.lines, contains('Finished'));
    },
  );

  testWidgets('why something could not be done is said under the work it is about', (tester) async {
    final page = await _open(
      tester,
      _waiting([
        _work({'id': 3}),
        _work({'id': 5, 'title': both('Renew the licence', 'تجديد الرخصة'), 'closes_here': false}),
      ]),
      more: {
        'POST /legal/inbox/tasks/3/progress': (
          422,
          {
            'message': 'Refused',
            'refusals': [
              both('Somebody else has taken this over.', 'تولّى هذا العمل شخص آخر.', 'not_yours'),
            ],
          },
        ),
      },
    );

    await tester.tap(find.widgetWithText(FilledButton, 'Start'));
    await page.settle();
    final lines = page.lines;
    expect(
      lines.indexOf('Somebody else has taken this over.'),
      allOf(
        greaterThan(lines.indexOf('Prepare the return')),
        lessThan(lines.indexOf('Renew the licence')),
      ),
    );
  });

  testWidgets('work that comes round says when, for whom and what became of its last turn', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([]),
      recurring: _rounds([
        _comesRound({
          'last': {
            'at': '2026-12-01T06:00:00+00:00',
            'outcome': both('A task was opened', 'فُتحت مهمة', 'opened'),
            'why': null,
          },
        }),
        _comesRound({
          'id': 2,
          'title': 'Read the gazette',
          'weekday': 0,
          'enabled': false,
          'last': {
            'at': '2026-12-06T06:00:00+00:00',
            'outcome': both('Nothing was opened', 'لم يُفتح شيء', 'refused'),
            'why': both('Its owner may not give out work.', 'لا يحق لصاحبه إسناد عمل.', 'x'),
          },
        }, 'weekly'),
        _comesRound({
          'id': 3,
          'title': 'Check the licences',
          'month': 3,
          'day_of_month': 12,
        }, 'annual'),
        _comesRound({'id': 4, 'title': 'Close the quarter', 'month': 2}, 'quarterly'),
      ]),
    );

    expect(page.says('On day 1 of every month at 09:00, for Example clerk'), isTrue);
    expect(page.says('Next on 1 Jan 2027'), isTrue);
    expect(page.says('Last turn on 1 Dec 2026: A task was opened'), isTrue);
    expect(page.says('Every Sunday at 09:00'), isTrue);
    expect(page.says('Switched off'), isTrue);
    // Why a turn came to nothing says more than that it did.
    expect(page.says('Last turn on 6 Dec 2026: Its owner may not give out work.'), isTrue);
    expect(page.says('On 12 March every year at 09:00'), isTrue);
    expect(page.says('On day 1 of the second month of every quarter at 09:00'), isTrue);
    for (final act in ['Add recurring work', 'Change', 'Remove']) {
      expect(page.lines, isNot(contains(act)), reason: 'the reader may only read');
    }
  });

  testWidgets('recurring work is given to somebody who may open it, for the entity it is about', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([]),
      permissions: _mayOblige,
      entities: const [_first, _second],
      more: {
        '/legal/tasks/people': {
          'data': [
            {'id': 4, 'name': 'Example clerk'},
          ],
        },
        'POST $_recurring': (
          201,
          {
            'data': {'id': 9},
          },
        ),
      },
    );
    expect(page.says('No recurring work is set up.'), isTrue);

    await page.tap('Add recurring work');
    await page.tap('Second Trading Company W.L.L.');
    expect(_asked(page, '/legal/tasks/people'), {'kind': 'general', 'entity': '2'});

    await page.enter('What is to be done', 'Read the gazette');
    await page.tap('Who does it');
    await page.tap('Example clerk');
    await page.tap('How often');
    await page.tap('Every quarter');
    await page.tap('Month of the quarter');
    await page.tap('The second');
    await page.enter('Day of the month', '10');
    await page.tap('Add recurring work');

    expect(page.last(_recurring).body, isNull, reason: 'it is read again once it is set up');
    expect(page.asked.lastWhere((one) => one.method == 'POST').body, {
      'title': 'Read the gazette',
      'detail': null,
      'assigned_to': 4,
      'cadence': 'quarterly',
      'month': 2,
      'day_of_month': 10,
      'hour': 9,
      'days_to_do_it': null,
      'entity_id': 2,
    });
    expect(page.says('Recurring work added'), isTrue);
  });

  testWidgets('changing it sends the whole of it and keeps its company, and removing asks first', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([]),
      permissions: _mayOblige,
      recurring: _rounds([
        _comesRound({
          'company': {'id': 7, 'name': 'First Co'},
        }),
      ]),
      more: {
        '/legal/tasks/people': {
          'data': [
            {'id': 4, 'name': 'Example clerk'},
          ],
        },
        'PUT $_recurring/1': {
          'data': {'id': 1},
        },
        'DELETE $_recurring/1': <String, dynamic>{},
      },
    );

    await page.tap('Change');
    expect(page.says('Change Reconcile the ledger'), isTrue);
    await tester.tap(find.byType(Switch));
    await page.settle();
    await page.tap('Save');
    expect(page.asked.lastWhere((one) => one.method == 'PUT').body, {
      'title': 'Reconcile the ledger',
      'detail': null,
      'assigned_to': 4,
      'cadence': 'monthly',
      'day_of_month': 1,
      'hour': 9,
      'days_to_do_it': 5,
      'enabled': false,
      'company_id': 7,
    });

    await page.tap('Remove');
    expect(page.says('Remove Reconcile the ledger?'), isTrue);
    expect(page.asked.any((one) => one.method == 'DELETE'), isFalse);
    await page.tap('Remove');
    expect(page.asked.any((one) => one.method == 'DELETE'), isTrue);
  });

  testWidgets('in Arabic one\'s own work is Arabic, with Western digits that stay in place', (
    tester,
  ) async {
    final page = await _open(
      tester,
      _waiting([
        _work({
          'from': {'id': 9, 'name': 'مدير المثال'},
        }),
      ]),
      recurring: _rounds([
        _comesRound({
          'title': 'مطابقة الدفتر',
          'assignee': {'id': 4, 'name': 'موظف المثال'},
        }),
      ]),
      locale: 'ar',
    );

    expect(page.says('تجهيز إقرار، لأجل إقرار ضريبة المبيعات (مثال)'), isTrue);
    expect(page.says('بعد 5 أيام'), isTrue);
    expect(page.says('يمهل القانون حتى 30 يناير 2027'), isTrue);
    expect(page.says('يوم 1 من كل شهر الساعة 09:00'), isTrue);
    expect(page.driftingFigures(), isEmpty);
    expect(page.lines.where((line) => RegExp('[٠-٩]').hasMatch(line)), isEmpty);
    expect(page.lines.where((line) => RegExp(r'[A-Za-z]{3,}').hasMatch(line)), isEmpty);
  });

  for (final locale in ['ar', 'en']) {
    for (final brightness in Brightness.values) {
      testWidgets('it fits a phone at one and a half times the text size: $locale $brightness', (
        tester,
      ) async {
        await _open(
          tester,
          _waiting([_work(), _toDecide(), _toStepIn()], elsewhere: 1),
          recurring: _rounds([_comesRound()]),
          permissions: _mayOblige,
          entities: const [_first, _second],
          locale: locale,
          textScale: 1.5,
          brightness: brightness,
        );

        expect(tester.takeException(), isNull);
        expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      });
    }
  }
}
