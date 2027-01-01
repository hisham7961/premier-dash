/// One matter of the alerts, one request that waits and the weights of the scores, on the phone.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/enterprise/plan/budget_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tower/alert_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tower/request_screen.dart';
import 'package:premier_dashboard/ui/screens/enterprise/tower/weights_screen.dart';

import 'enterprise_screen.dart';

typedef _Json = Map<String, dynamic>;

const _at = '/enterprise/companies/1/tower/alerts/guard.incident-3';
const _models = '/strategy/companies/1/score-models';

final _oneCompany = enterpriseCenterAnswer(companies: const [{}]);

_Json _say(String text) => {'key': 'x', 'text': text, 'text_ar': 'ع $text'};

_Json _seen(String key, String from) => {
  'key': key,
  'from': _say(from),
  'title': _say('$from says so'),
  'says': null,
  'severity': 'high',
  'severity_said': _say('High'),
  'state': 'new',
  'state_said': _say('New'),
  'since': '2026-05-10',
  'due': null,
  'as_of': '2026-05-15T06:00:00Z',
  'until': null,
  'worth': null,
  'who': null,
  'link': null,
};

_Json _alert([_Json may = const {}]) => {
  'data': {
    'key': 'guard.incident:3',
    'company': {'id': 1, 'name': 'Example Trading', 'name_ar': 'شركة المثال'},
    'title': _say('The invented fall'),
    'says': _say('It fell twice.'),
    'severity': 'critical',
    'severity_said': _say('Critical'),
    'state': 'new',
    'state_said': _say('New'),
    'since': '2026-05-10',
    'due': null,
    'worth': {'state': 'ok', 'value': '120.000', 'currency': 'KWD', 'unit': 'money', 'decimals': 3},
    'sure': _say('Sure'),
    'who': null,
    'link': null,
    'areas': [_say('Money')],
    'told': [_seen('guard.incident:3', 'The guardians'), _seen('case:9', 'The money')],
    'rank': {
      'version': 2,
      'first': true,
      'why': [_say('It is due in two days.')],
      'names': {'effect': _say('What it costs')},
      'score': {
        'value': '71',
        'coverage': '90',
        'why_none': null,
        'blockers': <Object>[],
        'parts': [
          {'key': 'effect', 'weight': '3', 'value': '80', 'contribution': '60', 'missing': null},
        ],
      },
    },
    'may': {
      'take': false,
      'put_off': false,
      'wake': false,
      'close': false,
      'closed_where': null,
      ...may,
    },
    'verdicts': [
      {'key': 'false_alarm', 'said': _say('False alarm')},
    ],
    'last_day': '2026-08-13',
  },
};

void main() {
  testWidgets('all who saw it stand under one title, and whoever may only read presses nothing', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AlertScreen('guard.incident-3', auth: auth, filters: filters),
      center: _oneCompany,
      answers: {_at: _alert()},
    );
    for (final words in [
      'The invented fall',
      'Critical',
      'Nobody yet',
      'The guardians',
      'The money',
      'It is critical, so it stands before everything else whatever the score.',
      'It is due in two days.',
    ]) {
      expect(screen.says(words), isTrue, reason: words);
    }
    for (final words in ['Put off', 'I look after it', 'Close it']) {
      expect(screen.says(words), isFalse, reason: words);
    }
  });

  testWidgets('it is taken at a press, and what is kept elsewhere is said to end there', (
    tester,
  ) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AlertScreen('guard.incident-3', auth: auth, filters: filters),
      center: _oneCompany,
      locale: 'ar',
      answers: {
        _at: _alert({'take': true, 'closed_where': '/enterprise/treasury?entity=1'}),
        'POST $_at/take': _alert(),
      },
    );
    expect(screen.says('تنتهي حيث هي محفوظة، حين يُصلح ما سببها.'), isTrue);
    await screen.tap('أنا أتولاها');
    expect(screen.asked.where((one) => one.method == 'POST').single.path, '$_at/take');
  });

  testWidgets(
    'under another company it says whose it is, and never that it no longer wants a hand',
    (tester) async {
      late FiltersController chosen;
      await openEnterprise(
        tester,
        page: (auth, filters) {
          chosen = filters;

          return AlertScreen('guard.incident-3', auth: auth, filters: filters);
        },
        answers: {_at: _alert(), _at.replaceFirst('/1/', '/2/'): 404},
      ).then((screen) async {
        chosen.enterprise.chooseCompany(2);
        await tester.pumpAndSettle();
        expect(screen.says('This belongs to '), isTrue);
        expect(screen.says('It no longer wants a hand.'), isFalse);
        // One press brings that company and the matter back.
        await screen.tap('See it under that company');
        expect(screen.says('This belongs to '), isFalse);
        expect(chosen.enterprise.companyFor(const {})?['id'], 1);
      });
    },
  );

  testWidgets('of several who saw it each says only what the matter itself does not say', (
    tester,
  ) async {
    final told = _alert();
    final data = told['data'] as _Json;
    data['told'] = [
      {..._seen('guard.incident:3', 'The guardians'), 'title': data['title'], 'says': data['says']},
      {
        ..._seen('notice:9', 'The notices'),
        'title': {
          'text': 'Nobody took this yet: The invented fall',
          'text_ar': 'لم يتولَّه أحد: ع The invented fall',
        },
      },
    ];
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AlertScreen('guard.incident-3', auth: auth, filters: filters),
      center: _oneCompany,
      answers: {_at: told},
    );
    expect(screen.says('Nobody took this yet'), isTrue);
    expect(screen.says('Nobody took this yet: The invented fall'), isFalse);
    expect(find.text('The invented fall'), findsOneWidget);
  });

  testWidgets(
    'until when it is put off is said with its state, and under each only where they differ',
    (tester) async {
      for (final days in const [
        ['2026-06-01', '2026-06-01'],
        ['2026-06-01', '2026-07-09'],
      ]) {
        final screen = await openEnterprise(
          tester,
          page: (auth, filters) => AlertScreen('guard.incident-3', auth: auth, filters: filters),
          permissions: const ['enterprise.view'],
          answers: {
            '/enterprise/center': _oneCompany,
            _at: {
              'data': {
                ..._alert()['data'] as _Json,
                'state': 'put_off',
                'state_said': _say('Put off'),
                'told': [
                  for (final (at, day) in days.indexed)
                    {..._seen('case:$at', 'Teller $at'), 'until': day},
                ],
              },
            },
          },
        );
        expect(screen.says('Put off until 1 Jun 2026'), isTrue, reason: '$days');
        expect(screen.says('Put off until 9 Jul 2026'), days.toSet().length > 1, reason: '$days');
      }
    },
  );

  testWidgets('it is closed with a verdict and why', (tester) async {
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => AlertScreen('guard.incident-3', auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        _at: _alert({'close': true}),
        'POST $_at/close': {'data': null},
      },
    );
    await screen.tap('Close it');
    await screen.tap('What was it?');
    await screen.tap('False alarm');
    await screen.enter('Why', 'It was a holiday');
    await screen.send('Close it');
    expect(screen.asked.lastWhere((one) => one.method == 'POST').body, {
      'verdict': 'false_alarm',
      'why': 'It was a holiday',
    });
  });

  testWidgets('the weights are read with who changed them, and only those of the tower', (
    tester,
  ) async {
    _Json model(String key, String name) => {
      'key': key,
      'name': name,
      'name_ar': name,
      'version': 2,
      'least_coverage': '50',
      'parts': [
        {'key': 'effect', 'name': 'What it costs', 'name_ar': 'الأثر', 'weight': '3'},
      ],
      'history': [
        {
          'version': 2,
          'because': 'Money first',
          'by': 'First Person',
          'since': '2026-05-01T00:00:00Z',
        },
      ],
      'proposal': {'by': 'Second Person'},
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => WeightsScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        _models: {
          'data': [
            model('tower.priority', 'How soon it matters'),
            model('growth.markets', 'Another score'),
          ],
        },
      },
    );
    expect(screen.says('How soon it matters'), isTrue);
    expect(screen.says('What it costs'), isTrue);
    expect(screen.says('Money first'), isTrue);
    expect(screen.says('They wait for approval.'), isTrue);
    expect(screen.says('Another score'), isFalse);
  });

  testWidgets('a weight is said as it is kept, with the places after its point', (tester) async {
    _Json kind(String key, String name, String weight) => {
      'key': key,
      'name': name,
      'name_ar': name,
      'version': 2,
      'least_coverage': '50',
      'parts': [
        {'key': 'finance', 'name': 'Money', 'name_ar': 'المال', 'weight': weight},
        {'key': 'law', 'name': 'The law', 'name_ar': 'القانون', 'weight': '3'},
      ],
      'history': <Object>[],
      'proposal': null,
    };
    final screen = await openEnterprise(
      tester,
      page: (auth, filters) => WeightsScreen(auth: auth, filters: filters),
      center: _oneCompany,
      answers: {
        _models: {
          'data': [
            kind('tower.health.goods', 'Sells goods', '2.5'),
            kind('tower.health.services', 'Sells services', '0.25'),
            kind('tower.priority', 'How soon it matters', '1.75'),
          ],
        },
      },
    );
    for (final weight in ['2.5', '0.25', '1.75']) {
      expect(screen.says(weight), isTrue, reason: weight);
    }
  });

  testWidgets('a request is read by whoever is asked, and one that has its answer waits no more', (
    tester,
  ) async {
    for (final waits in [true, false]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => RequestScreen(12, auth: auth, filters: filters),
        center: _oneCompany,
        answers: {
          '/enterprise/companies/1/tower/requests/12': {
            'data': {'id': 12},
            'waiting': [
              if (waits)
                {
                  'id': 12,
                  'operation_label': {'en': 'An improvement', 'ar': 'تحسين'},
                  'status': 'pending',
                  'summary': <Object>[],
                  'request_note': 'Nobody uses them',
                  'requested_by': 'First Person',
                  'requested_at': '2026-05-10T08:00:00Z',
                  'may_decide': true,
                  'is_mine': false,
                },
            ],
          },
        },
      );
      expect(screen.says('An improvement'), waits);
      expect(screen.says('Nobody uses them'), waits);
      expect(screen.says('It no longer waits.'), !waits);
    }
  });

  testWidgets('a request leads to the record it is about, and says one label once', (tester) async {
    Map<String, Object?> line(String label, String text, [String? href]) => {
      'label': {'en': label, 'ar': 'ع $label'},
      'kind': 'text',
      'text': {'en': text, 'ar': 'ع $text'},
      'href': href,
    };
    for (final link in ['/enterprise/budgets/7?entity=1', null]) {
      final screen = await openEnterprise(
        tester,
        page: (auth, filters) => RequestScreen(12, auth: auth, filters: filters),
        center: _oneCompany,
        answers: {
          '/enterprise/companies/1/budgets/7': 404,
          '/enterprise/companies/1/tower/requests/12': {
            'data': {'id': 12},
            'waiting': [
              {
                'id': 12,
                'operation_label': {'en': 'A version of a budget', 'ar': 'نسخة من ميزانية'},
                'status': 'pending',
                'summary': [
                  line('Budget for', 'Received at the bank', link),
                  line('What is new', '2 about servers'),
                  line('What is new', '3 about rights'),
                ],
                'requested_by': 'First Person',
                'requested_at': '2026-05-10T08:00:00Z',
                'may_decide': true,
                'is_mine': false,
              },
            ],
          },
        },
      );
      expect(screen.says('Received at the bank'), isTrue);
      expect(screen.says('Open the record'), link != null);
      expect(screen.times('What is new'), 1);
      expect(screen.says('2 about servers, 3 about rights'), isTrue);
      if (link == null) continue;
      await screen.tap('Open the record');
      expect(find.byType(BudgetScreen), findsOneWidget);
    }
  });
}
