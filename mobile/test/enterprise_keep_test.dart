/// What a company hangs on, its plans and its procedures on the phone.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/hangs_on_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/plan_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/keep/plans_screen.dart';

import 'enterprise_screen.dart';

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

const _at = '/enterprise/companies/1';
final _oneCompany = enterpriseCenterAnswer(companies: const [{}]);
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
        'POST $_at/continuity/plans/7/ask': {'data': <String, Object>{}},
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
}
