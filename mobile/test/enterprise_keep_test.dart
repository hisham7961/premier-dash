/// What a company hangs on, its plans and its procedures on the phone.
library;

import 'package:flutter/widgets.dart' show EditableText;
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

final _undecided = {
  'id': 3,
  'kind': 'tabletop',
  'kind_title': _say('Talked through'),
  'on_day': '2026-05-01',
  'outcome': 'partly',
  'outcome_title': _say('Partly held'),
  'played': 'The payer is gone for a day.',
  'found': 'Nobody knew the number.',
  'follows': null,
  'took_minutes': null,
  'recorded_by': 'Invented Owner',
  'version': 1,
  'decision': null,
  'decided_by': null,
  'papers': <Object>[],
  'may_decide': true,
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

  testWidgets('what is said of a thing that stands is changed under its row', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => HangsOnScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/things': _things(),
        'PUT $_at/continuity/things/1': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Invented Pay');
    await screen.tap('Actions');
    await screen.tap('Change');
    await screen.send('Save');
    final sent = screen.asked.lastWhere((one) => one.method == 'PUT');
    expect(sent.body, containsPair('bears_minutes', '1440'));
    expect(sent.body, containsPair('lock_version', 3));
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
    // How soon work goes on is the figure over the drawing, and the plan that wants somebody stands beside it.
    for (final words in [
      'Never tried',
      'Hatched: nobody has tried it',
      '1 day',
      'It has a draft.',
      'Open the plan',
    ]) {
      expect(list.says(words), isTrue, reason: words);
    }
    expect(list.says('Loses at most: not agreed, review on 1 Jan 2027'), isTrue);
    // What nobody planned for is named with how long the company can go without it.
    expect(list.says('Critical, we can go without it for 1 day'), isTrue);

    final page = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {'$_at/continuity/plans/7': _plan()},
    );
    for (final words in [
      'Nobody has tried it yet.',
      'In force: version 1',
      'Draft of version 2',
      'Loses at most: nothing at all',
      'Call the bank',
      'The cashier',
      'Step 1',
      'A paper you may not open.',
    ]) {
      expect(page.says(words), isTrue, reason: words);
    }
  });

  testWidgets('a plan in force that nobody tried asks for a trial before anything else', (
    tester,
  ) async {
    final page = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/plans/7': _plan({
          'versions': [_version(1, 'in_force')],
        }),
      },
    );
    expect(page.says('Nobody has tried this plan. Whether it works is not known.'), isTrue);
    expect(page.says('Write down a trial'), isTrue);
  });

  testWidgets(
    'what waits first takes nothing from a plan: its other answers stay, and that its day has come',
    (tester) async {
      Future<LegalScreen> open(_Json over) => openEnterprise(
        tester,
        page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
        center: _oneCompany,
        answers: {
          '$_at/continuity/plans/7': _plan({
            'is_tried': true,
            'exercises': [_undecided],
            ...over,
          }),
        },
      );

      // A version waits for somebody else: what follows from the trial is still to be answered, under its row.
      var page = await open({
        'is_due': true,
        'versions': [
          _version(2, 'waiting', {'written_by': 'Second Writer'}),
          _version(1, 'in_force'),
        ],
      });
      expect(page.says('Version 2 waits for approval.'), isTrue);
      expect(page.says('Written by Second Writer'), isTrue);
      expect(page.says('The day to look at this plan again has come.'), isTrue);
      expect(page.says('Decide'), isTrue);

      // The trial waits, and the day to look again has come: the next version can be begun all the same.
      page = await open({
        'is_due': true,
        'versions': [_version(1, 'in_force')],
      });
      expect(page.says('The day to look at this plan again has come.'), isTrue);
      expect(page.says('Decide'), isTrue);
      await page.tap('Actions');
      expect(page.says('Write a new version'), isTrue);

      // Nothing is in force: the draft keeps its reason and its acts beside the trial that waits.
      page = await open({
        'versions': [
          _version(2, 'draft'),
          _version(1, 'replaced', {'to': '2026-04-01'}),
        ],
      });
      expect(page.says('Draft of version 2. A draft rules nothing.'), isTrue);
      await page.tap('Actions');
      expect(page.says('Ask for approval'), isTrue);
    },
  );

  testWidgets('a plan that ended says who ended it and why, and offers nothing', (tester) async {
    final page = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(7, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/continuity/plans/7': _plan({
          'is_over': true,
          'state_title': _say('Ended'),
          'ended_by': 'Invented Owner',
          'ended_why': 'Two of them take the card now.',
          'versions': [
            _version(1, 'replaced', {'to': '2026-04-01'}),
          ],
        }),
      },
    );
    expect(page.says('Ended by Invented Owner: Two of them take the card now.'), isTrue);
    for (final act in ['Ask for approval', 'Write down a trial', 'Actions']) {
      expect(page.says(act), isFalse, reason: act);
    }
  });

  testWidgets('a version that waits says who wrote it and for which days', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ProcedureScreen(4, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/procedures/4': _procedure('2026-05-15', {
          'versions': [
            _version(3, 'waiting', {
              'title': 'Take back an order',
              'from': '2026-06-01',
              'written_by': 'Another Writer',
              'decided_by': null,
              'papers': null,
            }),
            _version(2, 'in_force', {'title': 'Take back an order', 'papers': null}),
          ],
        }),
      },
    );
    expect(screen.says('Written by Another Writer'), isTrue);
    expect(screen.says('no last day'), isTrue);
  });

  testWidgets('a draft can be read beside a day on which nothing held', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ProcedureScreen(4, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/procedures/4': _procedure('2024-05-15', {
          'holds': null,
          'followed': {'is_known': false, 'why': _say('Nothing is in force')},
          'versions': [
            _version(1, 'draft', {
              'title': 'Take back an order',
              'text': 'Within 3 days.',
              'papers': null,
            }),
          ],
        }),
      },
    );
    expect(screen.says('Nothing is in force'), isTrue);
    await screen.tap('Version 1');
    expect(screen.says('Within 3 days.'), isTrue);
  });

  testWidgets('a draft beside a version that waits can still be changed while nothing holds', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => ProcedureScreen(4, auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        '$_at/procedures/choices': _choices,
        '$_at/procedures/4': _procedure('2026-05-15', {
          'holds': null,
          'followed': {'is_known': false, 'why': _say('No case was told')},
          'versions': [
            for (final (number, standing) in [(2, 'draft'), (1, 'waiting')])
              _version(number, standing, {
                'title': 'Take back an order',
                'text': 'Within 3 days.',
                'papers': null,
              }),
          ],
        }),
      },
    );
    expect(screen.says('No case was told'), isTrue);
    await screen.tap('Change the draft');
    expect(screen.says('Within 3 days.'), isTrue);
    expect(find.byType(EditableText), findsWidgets);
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
    await screen.enter('Why this version is written', 'It was asked for');
    await screen.send('Save');
    expect(screen.says('Take back an order'), isTrue, reason: 'it reads as it was typed');
    await screen.tap('How it is done');
    await screen.enter('Text', 'Pay back within 3 days.');
    await screen.send('Save');
    expect(screen.says('Pay back within 3 days.'), isTrue);
    expect(screen.says('Save the draft'), isFalse, reason: 'nobody answers for it');
    expect(
      screen.asked.where((one) => one.method == 'POST'),
      isEmpty,
      reason: 'nobody answers for it',
    );
    await screen.tap('Who keeps it, who reads it');
    await screen.tap('Who answers for it');
    await screen.tap('Invented Owner');
    await screen.send('Save');
    await screen.tap('Save the draft');
    final sent = screen.asked.singleWhere((one) => one.method == 'POST').body! as Map;
    expect(sent['kind'], 'procedure');
    expect(sent['title'], 'Take back an order');
    expect(sent['text'], 'Pay back within 3 days.');
    expect(sent['because'], 'It was asked for');
    expect('${sent['owner_id']}', '1');
    expect(sent['needs'], isEmpty);
    expect(screen.says('In force: version 2'), isTrue, reason: 'what was kept is open');
  });
}
