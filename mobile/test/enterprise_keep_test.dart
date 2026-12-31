/// What a company hangs on, its plans and its procedures on the phone.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/hangs_on_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/plan_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/plans_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/procedure_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/write_procedure_screen.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

typedef _Json = Map<String, dynamic>;

_Json _say(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};

_Json _thing(int id, String name, [_Json over = const {}]) => {
  'id': id,
  'name': _say(name),
  'kind': 'payer',
  'kind_title': _say('Payment provider'),
  'state': 'stands',
  'weight': 'critical',
  'weight_title': _say('Critical'),
  'share': null,
  'share_of': null,
  'bears_minutes': null,
  'note': null,
  'risk': null,
  'has_risk': false,
  'plan': null,
  'is_single': false,
  'weak': <Object>[],
  'hangs': <Object>[],
  'lock_version': 3,
  ...over,
};

_Json _things({bool may = true}) => {
  'data': {
    'things': [
      _thing(1, 'Invented Pay', {
        'share': {'state': 'estimated', 'value': '80', 'kind': 'percent', 'decimals': 0},
        'share_of': 'payments',
        'share_of_title': _say('Of what is paid'),
        'bears_minutes': 1440,
        'weak': [
          {'kind': 'single', 'says': _say('Nothing could take over.')},
        ],
        'hangs': [
          {'id': 2, 'name': _say('Invented shop')},
        ],
      }),
      _thing(2, 'Invented shop', {'weight': null, 'weight_title': null}),
      _thing(3, 'Invented carrier', {'state': 'proposed'}),
    ],
    'ties': [
      {'id': 9, 'thing': 2, 'on': 1, 'how': 'needs', 'state': 'stands', 'lock_version': 1},
    ],
  },
  'meta': {'may_keep': may, 'may_open_a_risk': may},
};

_Json _version(int n, String standing, [_Json over = const {}]) => {
  'id': n * 10,
  'version': n,
  'standing': standing,
  'standing_title': _say(standing),
  'says': 'Go on by hand.',
  'steps': [
    {'text': 'Call the bank', 'who': 'The cashier', 'within_minutes': 120},
  ],
  'back_within_minutes': 1440,
  'loses_at_most_minutes': 0,
  'papers': [
    {'id': 5, 'title': null, 'link': null},
  ],
  'because': 'It is new',
  'from': standing == 'draft' ? null : '2026-01-01',
  'to': null,
  'review_on': standing == 'draft' ? null : '2027-01-01',
  'written_by': 'Invented Writer',
  'decided_by': standing == 'draft' ? null : 'Invented Owner',
  'lock_version': 4,
  ...over,
};

_Json _plan([_Json over = const {}]) => {
  'data': {
    'id': 7,
    'name': 'Without the payer',
    'for': _say('Invented Pay'),
    'owner_id': 1,
    'owner': 'Invented Owner',
    'is_over': false,
    'is_tried': false,
    'is_due': false,
    'may_keep': true,
    'today': '2026-05-15',
    'versions': [_version(2, 'draft'), _version(1, 'in_force')],
    'exercises': <Object>[],
    ...over,
  },
};

_Json _procedure(String day, [_Json over = const {}]) => {
  'data': {
    'id': 4,
    'title': 'Take back an order',
    'number': 12,
    'kind': 'procedure',
    'kind_title': _say('Procedure'),
    'owner_id': 1,
    'owner': 'Invented Owner',
    'area': null,
    'area_title': null,
    'process': 'return',
    'needs': [
      {
        'value': 'finance.view_profit',
        'title': {'en': 'See the profit', 'ar': 'رؤية الربح'},
      },
    ],
    'keeps_months': null,
    'may_keep': true,
    'today': '2026-05-15',
    'on_day': day,
    'holds': day.startsWith('2025') ? 10 : 20,
    'versions': [
      _version(2, 'in_force', {
        'title': 'Take back an order',
        'text': 'Within 3 days.',
        'papers': null,
      }),
      _version(1, 'replaced', {
        'title': 'Take back an order',
        'text': 'Within 14 days.',
        'papers': null,
        'to': '2025-12-31',
      }),
    ],
    'followed': {
      'is_known': true,
      'counts': [
        {'key': 'as_written', 'title': _say('As written'), 'count': 41},
        {'key': 'skipped', 'title': _say('A step left out'), 'count': 2},
      ],
      'cases': 43,
      'from': '2026-02-15',
      'to': '2026-05-15',
      'is_all': true,
      'before': 0,
      'steps': [
        {'activity': 'inspect', 'how': 'skipped', 'title': _say('Left out'), 'count': 2},
      ],
      'otherwise': <Object>[],
      'not_measured': ['Thank the customer.'],
    },
    ...over,
  },
};

const _at = '/enterprise/companies/1';
final _oneCompany = enterpriseCenterAnswer(companies: const [{}]);
const _choices = {
  'data': {
    'people': [
      {'id': 1, 'name': 'Invented Owner'},
    ],
    'papers': <Object>[],
    'rights': <Object>[],
    'processes': <Object>[],
  },
};

void main() {
  testWidgets('what hangs on a thing is told, and what was found is confirmed as it was read', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HangsOnScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/things': _things(),
        'POST $_at/continuity/decide': {'data': <String, Object>{}},
      },
    );
    // What is known of a thing opens under its row.
    for (final one in ['Invented Pay', 'Invented shop']) {
      await screen.tap(one);
    }
    for (final words in [
      'Invented Pay',
      'Nothing could take over.',
      'What hangs on it: Invented shop',
      'Can be without it for 1 day',
      'Needs: Invented Pay',
      'Invented carrier',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    await screen.tap('Confirm');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'is_yes': true,
      'things': [
        {'id': 3, 'lock_version': 3},
      ],
      'ties': <Object>[],
    });
  });

  testWidgets('whoever only reads is offered nothing to change', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HangsOnScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {'$_at/continuity/things': _things(may: false)},
    );
    for (final act in ['Confirm', 'Look again', 'Change', 'Open a risk']) {
      expect(screen.says(act), isFalse, reason: act);
    }
  });

  testWidgets('a plan nobody tried says so, in the list and on its own page', (tester) async {
    final list = await openEnterprise(
      tester,
      page: (auth, filters) => PlansScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/things': _things(),
        '$_at/continuity/plans': {
          'data': [
            {
              'id': 7,
              'name': 'Without the payer',
              'for': _say('Invented Pay'),
              'owner': 'Invented Owner',
              'state': 'never_tried',
              'state_title': _say('Never tried'),
              'version': 1,
              'back_within_minutes': 1440,
              'loses_at_most_minutes': null,
              'last_tried': null,
              'review_on': '2027-01-01',
              'waits': false,
              'has_draft': true,
            },
          ],
          'meta': {'may_keep': true},
        },
      },
    );
    expect(list.says('Nobody has tried it yet.'), isTrue);
    expect(list.says('Back within: 1 day. Loses at most: not agreed.'), isTrue);

    final page = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {'$_at/continuity/plans/7': _plan()},
    );
    for (final words in [
      'Nobody has tried this plan. Whether it works is not known.',
      'In force: version 1',
      'Draft of version 2',
      'nothing at all',
      'A paper you may not open.',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
  });

  testWidgets('approval is asked for with the state of the draft that was read', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/plans/7': _plan({
          'versions': [
            _version(1, 'draft', {'review_on': '2027-01-01'}),
          ],
        }),
        'POST $_at/continuity/plans/7/approval': {'data': <String, Object>{}},
      },
    );
    expect(screen.says('No version is in force'), isTrue);
    await screen.tap('Ask for approval');
    expect(
      screen.says('Somebody who did not write it decides. Until then nothing changes.'),
      isTrue,
    );
    await screen.send('Ask for approval');
    // The day to look at it again has to be said: nothing went out.
    expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
  });

  testWidgets('a procedure says what holds today, and for a case of last year what held then', (
    tester,
  ) async {
    Future<LegalScreen> open(String? day, {String locale = 'en'}) => openEnterprise(
      tester,
      page: (auth, filters) => ProcedureScreen(4, auth: auth, filters: filters, day: day),
      center: _oneCompany,
      locale: locale,
      answers: {'$_at/procedures/4': _procedure(day ?? '2026-05-15')},
    );
    final now = await open(null);
    for (final words in [
      'In force: version 2',
      'Within 3 days.',
      'See the profit',
      '41',
      'No source tells of these steps, so they are not measured: Thank the customer.',
    ]) {
      expect(now.says(words), isTrue, reason: words);
    }
    // The step brings a stop of its own: the sentence it closes has no second one.
    expect(now.says('Thank the customer..'), isFalse);

    final then = await open('2025-06-01');
    expect(then.says('This is what held on that day. It may not be what holds today.'), isTrue);
    expect(then.says('Within 14 days.'), isTrue);
    expect(then.asked.last.query['on_day'], '2025-06-01');

    final arabic = await open(null, locale: 'ar');
    expect(arabic.says('Within 3 days.'), isTrue);
  });

  testWidgets('a new procedure is a draft, sent with what was typed', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => WriteProcedureScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/procedures/choices': _choices,
        'POST $_at/procedures': {
          'data': {'id': 4},
        },
        '$_at/procedures/4': _procedure('2026-05-15'),
      },
    );
    await screen.tap('Begin writing');
    await screen.enter('Title', 'Take back an order');
    await screen.enter('Text', 'Pay back within 3 days.');
    await screen.enter('Why this version is written', 'It was asked for');
    await screen.send('Save the draft');
    expect(
      screen.asked.where((one) => one.method == 'POST'),
      isEmpty,
      reason: 'nobody answers for it',
    );
  });
}
