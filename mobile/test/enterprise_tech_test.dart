import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tech/cost_rules_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tech/plan_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tech/plans_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _plans = '/enterprise/companies/1/project-plans';
const _costs = '/enterprise/companies/1/cost-rules';
const _reading = ['enterprise.view', 'enterprise.view_technology'];
const _acting = [..._reading, 'enterprise.plan_budgets'];

_Json _said(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};
_Json _word(String value, String title) => {'value': value, 'title': _said(title)};
final _holds = _word('holds', 'Holds');
final _waits = _word('proposed', 'Waits for a second person');
const _signed = {
  'proposed_by': 'First Person',
  'proposed_at': '2026-12-01T08:00:00Z',
  'decided_by': 'Second Person',
  'decided_at': '2026-12-02T08:00:00Z',
};
const _projects = [
  {'value': 4, 'title': 'Lantern'},
  {'value': 9, 'title': 'Compass'},
];

_Json _plan(int id, [_Json over = const {}]) => {
  'id': id,
  'project': {'id': 4, 'name': 'Lantern'},
  'name': 'Second generation',
  'why': 'What was agreed',
  'version': 1,
  'state': _holds,
  ..._signed,
  'progress': {
    'state': 'ok',
    'value': '50',
    'meta': {'unit': 'percent'},
  },
  ...over,
};

_Json _rule(int id, [_Json over = const {}]) => {
  'id': id,
  'about': _said('Costs labelled team = light'),
  'project': {'id': 4, 'name': 'Lantern'},
  'state': _holds,
  'version': 1,
  'grows': _word('variable', 'Grows with use'),
  'from_day': '2026-12-01',
  'why': 'So the team keeps them',
  ..._signed,
  ...over,
};

_Json _meta({bool may = true}) => {
  'may_propose': may,
  'projects': _projects,
  'needs': [_word('merged', 'Merged')],
  'labels': [
    {'value': 'team\nlight', 'title': 'team = light'},
  ],
  'services': [
    {'value': 'Invented hosting', 'title': 'Invented hosting'},
  ],
  'categories': [_word('network', 'Network')],
  'divided_by': [_word('named', 'Shares written down')],
};

void main() {
  test('what shows an item is kept by its kind and its number', () {
    expect(['change 12', 'Release  v2.0', 'run:8', 'somebody said so'].map(shownAsKept), [
      'change:12',
      'release:v2.0',
      'run:8',
      'somebody said so',
    ]);
  });

  testWidgets('what waits stands before what holds, and whoever only reads presses nothing', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PlansScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _plans: {
          'data': [
            _plan(1, {'state': _waits, 'decided_by': null, 'progress': null}),
            _plan(2),
          ],
          'meta': _meta(may: false),
        },
      },
    );

    for (final words in ['Waits for a second person', 'Second generation', '50%']) {
      expect(screen.says(words), isTrue, reason: words);
    }
    expect(
      tester.getTopLeft(find.text('Waits for a second person')).dy,
      lessThan(tester.getTopLeft(find.text('Plans as they were written')).dy),
    );
    // Compass has no plan, and whoever only reads is told so and presses nothing.
    expect(find.bySemanticsLabel(RegExp('Compass.*Projects without a plan')), findsOneWidget);
    expect(find.bySemanticsLabel(RegExp('Write a plan')), findsNothing);
  });

  testWidgets('a plan that waits alone leaves no empty list under it', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PlansScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _plans: {
          'data': [
            _plan(1, {'state': _waits, 'decided_by': null, 'progress': null}),
          ],
          'meta': _meta(may: false),
        },
      },
    );
    expect(screen.says('Waits for a second person'), isTrue);
    expect(screen.says('Plans as they were written'), isFalse);
  });

  testWidgets('a rule that holds no longer says whether it was refused or replaced', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CostRulesScreen(auth: auth, filters: filters),
      permissions: _reading,
      answers: {
        _costs: {
          'data': [
            _rule(1, {'state': _word('refused', 'Was refused')}),
            _rule(2, {'state': _word('replaced', 'Was replaced')}),
          ],
          'meta': _meta(may: false),
        },
      },
    );
    await screen.tap('No longer in force');
    expect(screen.says('Was refused'), isTrue);
    expect(screen.says('Was replaced'), isTrue);
  });

  testWidgets('a project without a plan is pressed to write its first one', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PlansScreen(auth: auth, filters: filters),
      permissions: _acting,
      answers: {
        _plans: {
          'data': [_plan(2)],
          'meta': _meta(),
        },
      },
    );

    await tester.tap(find.bySemanticsLabel(RegExp('^Write a plan: .*Compass')));
    await tester.pumpAndSettle();
    expect(screen.says('Name of the plan'), isTrue);
    // It is in the street, and chosen already in the sheet.
    expect(find.text('Compass'), findsNWidgets(2));
  });

  testWidgets('one plan tells each step, and who saw an item at work says how', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => PlanScreen(2, auth: auth, filters: filters),
      permissions: _acting,
      answers: {
        '$_plans/2': {
          'data': _plan(2, {
            'items': [
              {
                'id': 1,
                'code': 'A-1',
                'title': 'The first part',
                'weight': 2,
                'needs': _word('seen', 'seen'),
                'shown_by': ['change:12'],
                'is_done': false,
                'steps': [
                  {..._word('merged', 'merged'), 'is_shown': true, 'is_inferred': false},
                  {..._word('tested', 'tested'), 'is_shown': null, 'is_inferred': false},
                ],
                'seen': null,
              },
            ],
          }),
          'meta': {'may_propose': true},
        },
        'POST $_plans/2/items/1/seen': {'data': <String, Object>{}},
      },
    );

    expect(find.text('Nobody has said it was seen at work'), findsOneWidget);
    await tester.tap(find.text('The first part').last);
    await tester.pumpAndSettle();
    expect(screen.says('Shown: merged'), isTrue);
    expect(screen.says('Not told: tested'), isTrue);
    expect(screen.says('change 12'), isTrue);
    await screen.tap('Say it was seen');
    await screen.enter('How it was seen', 'Opened it with a customer');
    await screen.send('Say it was seen');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'how': 'Opened it with a customer',
    });
  });

  testWidgets('a cost is given to its project from a day on, and a rule that holds is ended', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CostRulesScreen(auth: auth, filters: filters),
      permissions: _acting,
      answers: {
        _costs: {
          'data': [
            _rule(2, {
              'project': null,
              'grows': null,
              'divided_by': _word('named', 'Shares written down'),
              'shares': [
                {'name': 'Lantern', 'weight': '2'},
              ],
            }),
          ],
          'meta': _meta(),
        },
        'POST $_costs/2/end': {'data': <String, Object>{}},
      },
    );

    // The rule is read where its thread is pressed.
    await tester.tap(find.bySemanticsLabel(RegExp('^Costs ')).first);
    await tester.pumpAndSettle();
    expect(screen.says('Divided by: Shares written down'), isTrue);
    expect(screen.says('Lantern: 2'), isTrue);
    await screen.tap('Say whose a cost is');
    expect(screen.says('Instead of a label.'), isTrue);
    await screen.tap('Label');
    await screen.tap('team = light');
    expect(screen.says('Instead of a label.'), isFalse);
  });

  testWidgets('one that holds is ended by one person', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => CostRulesScreen(auth: auth, filters: filters),
      permissions: _acting,
      answers: {
        _costs: {
          'data': [_rule(2)],
          'meta': _meta(),
        },
        'POST $_costs/2/end': {'data': <String, Object>{}},
      },
    );

    // The rule is read where its thread is pressed.
    await tester.tap(find.bySemanticsLabel(RegExp('^Costs ')).first);
    await tester.pumpAndSettle();
    await screen.tap('End it');
    await screen.send('End it');
    expect(screen.asked.where((one) => one.method == 'POST'), hasLength(1));
  });
}
