/// Approvals, rules, emergencies and the trail of an office on the phone: a yes is given to what was read, one
/// list opens one place to answer, and what was asked to rest is not told as resting.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/ui/screens/legal/approvals_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/approval_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/approvals_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/emergency_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/governance_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/gov/trail_screen.dart';

import 'legal_screen.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

Opens _approval(int id) =>
    (auth, filters) => OfficeApprovalScreen(id, auth: auth, filters: filters);

final _pages = <String, Opens>{
  'approvals': (auth, filters) => OfficeApprovalsScreen(auth: auth, filters: filters),
  'a version': _approval(7),
  'a piece of work': _approval(8),
  'a lent permission': _approval(9),
  'a request of the law': _approval(11),
  'governance': (auth, filters) => GovernanceScreen(auth: auth, filters: filters),
  'emergency': (auth, filters) => EmergencyScreen(auth: auth, filters: filters),
  'trail': (auth, filters) => TrailScreen(auth: auth, filters: filters),
};

/// The names of people, and what they wrote themselves.
final _latin = RegExp(
  "Sami Hadi|Huda Nasser|Test reader|Compare the prices of three suppliers|Close the month|"
  "It cannot see our own[^\n]*|The comparison of the[^\n]*|The figures of November[^\n]*|"
  "They were put right\\.|Tasks for colleagues[^\n]*|No longer needed\\.|Odoo|Omar Adel: [^\n]*|^[A-Z]{2}\$",
);

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    Opens page, {
    Map<String, Object> answers = const {},
    String locale = 'en',
    Map<String, String> pages = const {},
  }) => openWorkforce(
    tester,
    page: page,
    pages: {...everyPage, ...pages},
    answers: {...kept('gov'), ...answers},
    permissions: const ['workforce.view', 'workforce.view_costs', 'legal.view'],
    locale: locale,
    size: const Size(390, 7000),
  );

  standsEverywhere(_pages, () => kept('gov'), latin: _latin);

  testWidgets('what waits for the reader comes first and is not told twice', (tester) async {
    final screen = await open(tester, _pages['approvals']!);
    final rows = rowsOf((kept('gov')['$office/approvals']! as Map)['data']);
    final mine = [
      for (final one in rows)
        if (one['waits_for_you'] == true) one,
    ];

    expect(mine, isNotEmpty);
    expect(screen.lines, contains('Waits for you'));
    expect(screen.lines, contains('All other requests'));
  });

  testWidgets('a yes goes with the fingerprint of what was read', (tester) async {
    final screen = await open(
      tester,
      _approval(7),
      answers: {
        'POST $office/approvals/7/approve': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Approve');
    await screen.tap('Approve');

    expect(sentTo(screen, 'POST', '$office/approvals/7/approve'), [
      {'digest': 'a' * 64},
    ]);
  });

  testWidgets(
    'where it changed meanwhile nothing is approved: what is new is shown, and it is asked again',
    (tester) async {
      final before = kept('gov')['$office/approvals/7']!;
      final asked = rowsOf(mapOf((before as Map)['data'])['asked']);
      var moved = false;
      Object now() => withData(before, {
        'digest': 'b' * 64,
        'asked': [
          for (final line in asked) line['kind'] == 'money' ? {...line, 'amount': '90.00'} : line,
        ],
      });
      final screen = await open(
        tester,
        _approval(7),
        answers: {
          '$office/approvals/7': (Asked _) async => moved ? now() : before,
          'POST $office/approvals/7/approve': (Asked one) async {
            if ((one.body as Map)['digest'] == 'b' * 64) return {'data': <String, Object>{}};
            moved = true;

            return (
              409,
              {
                'message': 'Nothing was saved.',
                'problems': ['digest_mismatch'],
                'details': <Object>[],
              },
            );
          },
        },
      );
      await screen.tap('Approve');
      await screen.tap('Approve');

      expect(screen.says('It changed since you read it'), isTrue);
      expect(screen.says('You read: 40.00 USD'), isTrue);
      expect(screen.says('Now: 90.00 USD'), isTrue);

      await screen.tap('Approve');
      await screen.tap('Approve');
      expect(sentTo(screen, 'POST', '$office/approvals/7/approve'), [
        {'digest': 'a' * 64},
        {'digest': 'b' * 64},
      ]);
      expect(screen.says('It changed since you read it'), isFalse);
    },
  );

  testWidgets('a no takes a reason', (tester) async {
    final screen = await open(
      tester,
      _approval(7),
      answers: {
        'POST $office/approvals/7/refuse': {'data': <String, Object>{}},
      },
    );
    await screen.tap('Turn down');
    await screen.tap('Turn down');
    expect(sentTo(screen, 'POST', '$office/approvals/7/refuse'), isEmpty);

    await screen.enter('Reason', 'Not this quarter.');
    await screen.tap('Turn down');
    expect(sentTo(screen, 'POST', '$office/approvals/7/refuse'), [
      {'digest': 'a' * 64, 'note': 'Not this quarter.'},
    ]);
  });

  testWidgets('whoever prepared it reads why they do not decide it, and may take it back', (
    tester,
  ) async {
    final screen = await open(tester, _approval(9));

    expect(screen.lines, isNot(contains('Approve')));
    expect(screen.lines, contains('Withdraw'));
    expect(screen.lines, isNot(contains('It waits for you.')));
  });

  testWidgets('what the law asks is not answered here but opened there', (tester) async {
    final screen = await open(tester, _approval(11));

    expect(screen.lines, contains('Where it is decided'));
    expect(screen.says('Version 1'), isTrue);
    expect(screen.lines, isNot(contains('Approve')));
    expect(screen.lines, isNot(contains('Turn down')));
  });

  testWidgets('the plan of a project says whom each part is given to and when it changed', (
    tester,
  ) async {
    final asked = mapOf((kept('gov')['$office/approvals/8']! as Map)['data']);
    final about = mapOf(asked['about']);
    final screen = await open(
      tester,
      _approval(8),
      answers: {
        '$office/approvals/8': {
          'data': {
            ...asked,
            'about': {
              'kind': 'plan',
              'id': 12,
              'to': '/workforce/projects/12',
              'is_the_same': false,
              'employee': about['employee'],
              'parts': [
                {
                  'title': 'Results of the month',
                  'title_ar': 'نتائج الشهر',
                  'employee': about['employee'],
                },
                {'title': 'What is owed', 'title_ar': 'المستحقات', 'employee': null},
              ],
            },
          },
        },
      },
    );

    for (final line in const ['Who each part is given to', 'Results of the month', 'Nobody yet']) {
      expect(screen.says(line), isTrue, reason: line);
    }
    expect(screen.says('The work has changed since this was asked'), isTrue);
  });

  testWidgets(
    'what a run may use is told by the limits it has a word for, and no print is a version',
    (tester) async {
      final asked = mapOf((kept('gov')['$office/approvals/8']! as Map)['data']);
      final screen = await open(
        tester,
        _approval(8),
        answers: {
          '$office/approvals/8': {
            'data': {
              ...asked,
              'version': 'fa82518854872bd2',
              'about': {
                ...mapOf(asked['about']),
                'limits': {'money': null, 'tokens': 4000, 'attempts': 3, 'children': 8},
              },
            },
          },
        },
      );

      expect(screen.says('4,000'), isTrue);
      expect(screen.says('workforce.'), isFalse);
      expect(screen.says('fa82518854872bd2'), isFalse);
    },
  );

  testWidgets('the last day of a lent permission is said', (tester) async {
    final asked = mapOf(kept('gov')['$office/approvals/9'])['data'];
    final screen = await open(
      tester,
      _approval(9),
      answers: {
        '$office/approvals/9': {
          'data': {
            ...mapOf(asked),
            'asked': [
              ...listOf(mapOf(asked)['asked']),
              {
                'label': {'en': 'Until', 'ar': 'حتى'},
                'kind': 'day',
                'on': '2027-01-12',
              },
            ],
          },
        },
      },
    );

    expect(screen.says('12 Jan 2027'), isTrue);
  });

  testWidgets('a request that is not here any more says so', (tester) async {
    final screen = await open(tester, _approval(77), answers: {'$office/approvals/77': 404});

    expect(screen.lines, contains('There is no such request here'));
  });

  testWidgets('the one list of approvals opens a request of an office on its page there', (
    tester,
  ) async {
    final screen = await open(
      tester,
      (auth, filters) => ApprovalsScreen(auth: auth, filters: filters),
      pages: const {'legal.approvals': 'open'},
      answers: {
        '/legal/approvals': {
          'data': [
            {
              'id': 7,
              'operation': 'workforce.version.approve',
              'operation_label': 'Approve the terms of an AI employee',
              'subject_type': 'workforce_deployment_version',
              'subject_id': 31,
              'scope_kind': 'legal_entity',
              'legal_entity_id': 1,
              'status': 'pending',
              'may_decide': true,
              'is_mine': false,
              'requested_at': '2026-12-21T08:00:00Z',
            },
          ],
          'meta': {'pending': 1, 'waiting': 1},
        },
      },
    );
    expect(screen.lines, isNot(contains('Read and decide')));
    await screen.tap('Open');

    expect(find.byType(OfficeApprovalScreen), findsOneWidget);
    expect(screen.asked.map((one) => one.path), isNot(contains('/legal/approvals/7')));
  });

  testWidgets('a request of the office of a group is opened in that office', (tester) async {
    Json asked(int id, int? office) => {
      'id': id,
      'operation': 'workforce.work.approve',
      'operation_label': 'Let work go on',
      'subject_type': 'workforce_order',
      'subject_id': 1,
      'scope_kind': 'office',
      'legal_entity_id': null,
      'workforce_office_id': office,
      'status': 'pending',
      'may_decide': true,
      'is_mine': false,
      'requested_at': '2026-12-21T08:00:00Z',
    };
    final screen = await openWorkforce(
      tester,
      page: (auth, filters) => ApprovalsScreen(auth: auth, filters: filters),
      pages: {...everyPage, 'legal.approvals': 'open'},
      offices: workforceOffices(offices: const [{}, groupOffice]),
      size: const Size(390, 7000),
      answers: {
        ...kept('gov'),
        '/legal/approvals': {
          'data': [asked(7, 30)],
          'meta': {'pending': 1, 'waiting': 1},
        },
        '/workforce/offices/30/approvals/7': kept('gov')['$office/approvals/7']!,
      },
      otherwise: const {'data': <String, Object>{}},
    );
    await screen.tap('Open');

    expect(find.byType(OfficeApprovalScreen), findsOneWidget);
    expect(screen.asked.map((one) => one.path), contains('/workforce/offices/30/approvals/7'));
  });

  testWidgets('a permission is asked for with the work of the employee it is for', (tester) async {
    final screen = await open(
      tester,
      _pages['governance']!,
      answers: {
        '$office/governance': withData(kept('gov')['$office/governance'], {
          'may': ['ask_grant'],
        }),
        'POST $office/governance/employees/12/grants': const {'data': <String, Object>{}},
      },
    );
    await screen.tap('Ask for permissions');
    for (final one in const [
      'Employee',
      'Omar Adel',
      'For one task',
      'Compare the prices of three rivals',
      'Employee',
      'Nura Salem',
      'Permissions',
      'View reports',
      'Apply',
    ]) {
      await screen.tap(one);
    }
    await screen.enter('What for', 'Figures');
    await screen.enter('Reason', 'Needed');
    await screen.enter('For how many days', '3');
    await screen.tap('Send the request');

    expect(sentTo(screen, 'POST', '$office/governance/employees/12/grants'), [
      {
        'permissions': ['reports.view'],
        'purpose': 'Figures',
        'because': 'Needed',
        'days': 3,
      },
    ]);
  });

  group('an emergency', () {
    Object hold(String state) => {
      'data': {
        ...rowsOf(mapOf((kept('gov')['$office/emergency']! as Map)['data'])['standing']).first,
        'state': state,
      },
    };

    testWidgets('says what would stand still before anybody puts it to rest', (tester) async {
      final screen = await open(
        tester,
        _pages['emergency']!,
        answers: {'POST $office/emergency': hold('stopping')},
      );
      await screen.tap('Stop the office');

      expect(screen.says('2 pieces of work run now'), isTrue);
      expect(screen.says('0.35 USD is held for calls that were sent already.'), isTrue);
      expect(sentTo(screen, 'POST', '$office/emergency'), isEmpty);
      expect(screen.asked.lastWhere((one) => one.path.endsWith('foreseen')).query, {
        'scope': 'office',
        'kind': 'stop',
      });

      // Neither without a reason nor before the warning was confirmed.
      await screen.tap('Stop');
      expect(sentTo(screen, 'POST', '$office/emergency'), isEmpty);
      await tester.tap(find.byType(Switch).last);
      await screen.enter('Reason', 'The figures are wrong.');
      await screen.tap('Stop');

      expect(sentTo(screen, 'POST', '$office/emergency'), [
        {
          'scope': 'office',
          'kind': 'stop',
          'why': 'The figures are wrong.',
          'confirmed': ['the_law_is_followed_up_by_nobody'],
        },
      ]);
      expect(
        screen.says('It was asked for. It is confirmed once the last step has ended.'),
        isTrue,
      );
    });

    testWidgets('what still runs is told as asked for and never as resting', (tester) async {
      final screen = await open(tester, _pages['emergency']!);

      expect(screen.says('Asked for, not at rest yet'), isTrue);
      expect(screen.says('At rest, confirmed'), isFalse);
      expect(screen.says('2 pieces of work have not ended their step yet'), isTrue);
    });

    testWidgets('a pause of one department asks which one first', (tester) async {
      final screen = await open(tester, _pages['emergency']!);
      final onThePage = screen.times('Marketing');
      expect(onThePage, greaterThan(0));
      await screen.tap('Choose a department');
      // The one that rests already is not offered.
      expect(screen.times('Marketing'), onThePage);
      await screen.tap('Finance');

      expect(screen.asked.lastWhere((one) => one.path.endsWith('foreseen')).query, {
        'scope': 'department',
        'kind': 'pause',
        'target': '3',
      });
    });

    testWidgets('every office is stopped at the desk of the center', (tester) async {
      final screen = await open(tester, _pages['emergency']!);
      await screen.tap('Stop every office');

      expect(screen.asked.last.path, '/workforce/center/emergency/foreseen');
      expect(screen.says('3 offices'), isTrue);
    });
  });

  testWidgets('a rule about what costs money can only forbid it', (tester) async {
    final screen = await open(tester, _pages['governance']!);
    await screen.tap('Add a rule');
    final choices = mapOf((kept('gov')['$office/governance/choices']! as Map)['data']);
    final spend = rowsOf(choices['acts']).singleWhere((one) => one['key'] == 'spend');
    await screen.tap('What it is about');
    await screen.tap('${spend['name']}');
    await screen.tap('What holds');

    expect(screen.lines, contains('Forbidden'));
    expect(screen.times('Only with an approval'), 1);
  });

  testWidgets(
    'the trail tells what changed in the words of its pages, and an act it does not know as another',
    (tester) async {
      final screen = await open(tester, _pages['trail']!);

      expect(screen.says('State: from On to Paused'), isTrue);
      expect(screen.says('Permissions: View reports'), isTrue);
      expect(screen.lines, contains('Another act'));
      expect(screen.lines.where((line) => line.contains('something.new')), isEmpty);
    },
  );

  testWidgets('a page the reader has no more leaves no button behind', (tester) async {
    final screen = await open(tester, _approval(7), answers: {'$office/approvals/7': 403});

    expect(screen.lines, isNot(contains('Approve')));
    expect(screen.lines, isNot(contains('Turn down')));
  });
}
