import 'dart:async';

import 'package:flutter/semantics.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/workforce/staff_repository.dart';
import 'package:premier_dashboard/data/workforce/workforce_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/models/compliance.dart' show rowsOf;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employees_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/org_tree.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/organisation_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/people_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/person_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/who.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';

import 'legal_screen.dart';
import 'workforce_answers.dart';
import 'workforce_kept.dart';
import 'workforce_screen.dart';

const _pages = {
  'workforce.organisation': 'open',
  'workforce.employees': 'open',
  'workforce.employee': 'open',
  'workforce.people': 'open',
  'workforce.person': 'open',
  // Held by workforce_work_test.dart, beside the work it leads to.
  'workforce.mine': 'open',
};

const _office = '/workforce/offices/21';

final _answers = <String, Object>{
  '$_office/departments': departmentsAnswer,
  '$_office/organisation': organisationAnswer,
  '$_office/employees': employeesAnswer,
  // Nobody has a desk yet, so that no team leads the list.
  '$_office/now': const {
    'data': {'figures': <Object>[]},
  },
  '$_office/deployments/12': {'data': wholeEmployee},
  '$_office/people': peopleAnswer,
  '$_office/colleagues/7': wholePerson(),
  '$_office/deployments/12/history': historyOfLayla,
  '$_office/deployments/12/officer': officerOfLayla,
  '$_office/performance/12': performanceOfLayla,
  '$_office/academy/employees/12': kept('academy')['$_office/academy/employees/12']!,
  '$_office/knowledge': const {'data': <Object>[], 'meta': <String, Object>{}},
  '$_office/people/candidates': candidatesAnswer,
};

/// Every kind of page of the staff, each with the words it stands or falls with.
final _screens = <String, Widget Function(AuthController, FiltersController)>{
  'organisation': (auth, filters) => OrganisationScreen(auth: auth, filters: filters),
  'department': (auth, filters) => DepartmentScreen(auth: auth, filters: filters, id: 4),
  'employees': (auth, filters) => EmployeesScreen(auth: auth, filters: filters),
  'employee': (auth, filters) => EmployeeScreen(auth: auth, filters: filters, id: 12),
  'people': (auth, filters) => PeopleScreen(auth: auth, filters: filters),
  'person': (auth, filters) => PersonScreen(auth: auth, filters: filters, user: 7),
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    String screen, {
    Map<String, Object> answers = const {},
    Object? offices,
    Map<String, String> pages = _pages,
    String locale = 'en',
    double textScale = 1,
    Size size = const Size(390, 3400),
    Brightness brightness = Brightness.light,
    void Function(FiltersController filters)? seen,
  }) => openWorkforce(
    tester,
    pages: pages,
    offices: offices,
    locale: locale,
    textScale: textScale,
    size: size,
    brightness: brightness,
    answers: {..._answers, ...answers},
    page: (auth, filters) {
      seen?.call(filters);

      return _screens[screen]!(auth, filters);
    },
  );

  for (final MapEntry(key: name) in _screens.entries) {
    group('the page of $name', () {
      testWidgets('stands in both languages, light and dark, narrow and in large text', (
        tester,
      ) async {
        for (final (locale, size, textScale, brightness) in const [
          ('en', Size(390, 4200), 1.0, Brightness.light),
          ('ar', Size(320, 7000), 2.0, Brightness.dark),
          ('ar', Size(1100, 3400), 1.0, Brightness.light),
        ]) {
          final screen = await open(
            tester,
            name,
            locale: locale,
            size: size,
            textScale: textScale,
            brightness: brightness,
          );
          expect(tester.takeException(), isNull, reason: '$locale $size');
          expect(screen.lines.where((line) => line.contains('workforce.')), isEmpty);
          expect(screen.lines.where((line) => line.contains('null')), isEmpty);
          expect(screen.driftingFigures(), isEmpty, reason: locale);
          if (locale == 'ar') {
            expect(
              screen.lines.where(
                (line) => RegExp('[A-Za-z]{2}').hasMatch(line.replaceAll('USD', '')),
              ),
              isEmpty,
              reason: 'said in Arabic',
            );
          }
        }
      });

      testWidgets('is closed with a sentence where a part of the books is missing', (tester) async {
        final screen = await open(
          tester,
          name,
          offices: workforceOffices(
            offices: const [
              {'why': 'part_of_the_books'},
            ],
          ),
        );

        expect(screen.says('is not open to you here'), isTrue);
        expect(screen.asked.where((one) => one.path.startsWith('/workforce/offices')), isEmpty);
      });
    });
  }

  testWidgets('a row that leads to somebody is one button, and is called by the name', (
    tester,
  ) async {
    final handle = tester.ensureSemantics();
    await open(tester, 'employees');
    var rows = 0;
    bool look(SemanticsNode node) {
      final data = node.getSemanticsData();
      if (data.hasAction(SemanticsAction.tap) && data.flagsCollection.isButton) {
        expect('${data.label}${data.tooltip}'.trim(), isNotEmpty);
        rows += data.label.contains('AI employee') ? 1 : 0;
      }
      node.visitChildren(look);

      return true;
    }

    look(
      tester.binding.rootPipelineOwner.semanticsOwner?.rootSemanticsNode ??
          tester.getSemantics(find.byType(Scaffold).first),
    );
    expect(rows, greaterThan(1));
    handle.dispose();
  });

  testWidgets('a page that is off leads whoever may turn it on to the settings', (tester) async {
    final screen = await open(
      tester,
      'employees',
      pages: {..._pages, 'workforce.settings': 'open'},
      offices: workforceOffices(isOn: false),
    );
    await screen.tap('Open the settings');
    expect(screen.says('Where the center works') || screen.says('The whole center'), isTrue);
  });

  group('without data', () {
    testWidgets('each says what is not there', (tester) async {
      for (final (name, answers, words) in const [
        (
          'organisation',
          <String, Object>{
            '$_office/departments': {
              'data': {'may': <String>[], 'departments': <Object>[], 'could_open': <Object>[]},
            },
            '$_office/organisation': {
              'data': {'nodes': <Object>[], 'empty': <Object>[]},
            },
          },
          'No department is open in this office yet.',
        ),
        (
          'employees',
          <String, Object>{
            '$_office/employees': {
              'data': <Object>[],
              'meta': {'total': 0, 'current_page': 1, 'last_page': 1, 'per_page': 25},
            },
          },
          'No AI employee works in this office yet.',
        ),
        (
          'people',
          <String, Object>{
            '$_office/people': {
              'data': {'may': <String>[], 'people': <Object>[]},
            },
          },
          'No colleague was taken into this office yet.',
        ),
        (
          'person',
          <String, Object>{'$_office/colleagues/7': 404},
          'This person is no colleague of this office',
        ),
      ]) {
        final screen = await open(tester, name, answers: answers);
        expect(screen.says(words), isTrue, reason: name);
      }
    });

    testWidgets('an employee of another office is not here', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12': (Asked _) async =>
              (404, {'code': 'not_found', 'message': 'No', 'message_ar': 'لا'}),
        },
      );

      expect(screen.says('This employee is not in this office'), isTrue);
    });
  });

  group('an AI employee and a person', () {
    testWidgets('are told apart by a word wherever they stand', (tester) async {
      final employees = await open(tester, 'employees');
      expect(employees.says('AI employee, Accountant'), isTrue);

      final people = await open(tester, 'people');
      // The page is that of the colleagues; whoever hears it is told so with each of them.
      expect(people.says('Colleagues'), isTrue);
      expect(find.bySemanticsLabel(RegExp('Colleague, Head of accounts')), findsOneWidget);
    });
  });

  group('an employee', () {
    testWidgets('has its acts at the foot, and the page over them', (tester) async {
      final screen = await open(tester, 'employee', size: const Size(390, 800));

      final act = tester.getRect(find.text('Change its place'));
      expect(act.top, greaterThan(700), reason: 'in reach of the thumb');
      expect(tester.getRect(find.byType(WhoFace).first).bottom, lessThan(act.top));
      expect(screen.says('AI employee, Accountant'), isTrue);
    });

    testWidgets('is offered only what the server says may be done', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12': {
            'data': {...wholeEmployee, 'may': <String>[]},
          },
        },
      );

      expect(screen.says('Change its place'), isFalse);
      expect(screen.says('Actions'), isFalse);
    });

    testWidgets('is paused only after what it changes was read, with a reason', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12/moves': (Asked one) async => {
            'data': wouldChange(to: 'suspended', needsReason: true),
          },
          'POST $_office/deployments/12/moves': {'data': wholeEmployee},
        },
      );

      await screen.act('Suspend it');
      expect(screen.says('Suspend Layla?'), isTrue);
      expect(screen.says('Then: Suspended'), isTrue);
      expect(screen.says('Now: Active'), isTrue);

      // Without a reason nothing leaves.
      await screen.tap('Suspend it');
      expect(screen.says('Say why, in a few words.'), isTrue);
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);

      await screen.enter('Reason', 'Stocktaking');
      await screen.tap('Suspend it');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'lock_version': 5,
        'to': 'suspended',
        'reason': 'Stocktaking',
      });
      expect(screen.says('It is suspended.'), isTrue);
    });

    testWidgets('gives on only the work an advice ticked, and hands its note back', (tester) async {
      const key = 'bbbbbbbbbbbbbbbbbbbb';
      final screen = await openWorkforce(
        tester,
        pages: _pages,
        size: const Size(390, 3400),
        permissions: const ['workforce.view', 'workforce.staff', 'workforce.assign'],
        page: (auth, filters) =>
            EmployeeScreen(auth: auth, filters: filters, id: 12, act: 'hand_over', advice: key),
        answers: {
          ..._answers,
          '$_office/quality/advice/$key': {
            'data': {
              'key': key,
              'because': [
                {'en': 'Nine pieces wait.', 'ar': 'تسعة أعمال تنتظر.'},
              ],
              'filled': {
                'to': 'u7',
                'orders': [
                  {'id': 31, 'title': 'Count the stock', 'title_ar': null, 'ticked': true},
                  {'id': 32, 'title': null, 'title_ar': null, 'ticked': false},
                ],
              },
              'note': 'sealed',
            },
          },
          'POST $_office/deployments/12/hand-over': {
            'data': {'left': <Object>[]},
          },
          'POST $_office/quality/advice/carried-out': {'data': <String, Object>{}},
        },
      );
      await screen.settle();
      expect(screen.says('Nine pieces wait.'), isTrue);
      expect(screen.says('Count the stock'), isTrue);
      expect(screen.says('Work that is closed to you'), isTrue);
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);

      await screen.enter('What is done so far', 'The first shelf is counted');
      await screen.tap('Hand over');
      await screen.settle();
      final sent = screen.asked.where((one) => one.method == 'POST').toList();
      expect(sent.map((one) => one.path), [
        '$_office/deployments/12/hand-over',
        '$_office/quality/advice/carried-out',
      ]);
      expect(sent.first.body, containsPair('orders', [31]));
    });

    testWidgets('that has work in hand is not retired before somebody takes over', (tester) async {
      var left = <Object>[
        {
          'order': {'title': 'Close the month', 'title_ar': 'إقفال الشهر'},
          'why': [
            {'en': 'It is being written.', 'ar': 'يُكتب الآن.'},
          ],
        },
      ];
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12': {
            'data': {...wholeEmployee, 'in_hand': 2},
          },
          'POST $_office/deployments/12/hand-over': (Asked _) => {
            'data': {'handed': <Object>[], 'left': left},
          },
          '$_office/deployments/12/moves': (Asked one) async => {
            'data': wouldChange(
              to: 'retired',
              needsReason: true,
              orders: 2,
              problem: one.query['successor_deployment_id'] == null
                  ? (
                      code: 'somebody_has_to_review_in_its_place',
                      en: 'Say who takes that over.',
                      ar: 'اذكر من يتولى ذلك.',
                    )
                  : null,
            ),
          },
          'POST $_office/deployments/12/moves': {'data': wholeEmployee},
        },
      );

      await screen.act('Retire it');
      expect(screen.says('Say who takes that over.'), isTrue);
      expect(screen.says('2 pieces of work are in its hands.'), isTrue);
      expect(screen.isShut('Retire it'), isTrue);

      // Its work goes to a person, and whom it reviews to an employee.
      await tester.tap(find.text('Nobody').first);
      await screen.settle();
      await screen.tap('هدى سالم');
      expect(screen.says('Say who takes that over.'), isTrue);
      await screen.tap('Nobody');
      await screen.tap('Omar');
      expect(screen.says('Say who takes that over.'), isFalse);
      await screen.enter('Reason', 'Not needed');
      await screen.tap('Retire it');
      expect(screen.says('Still needed: What is done so far.'), isTrue);
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);

      // What stays with it keeps it here, and is said.
      await screen.enter('What is done so far', 'Half of it');
      await screen.tap('Retire it');
      expect(screen.says('Close the month: It is being written.'), isTrue);
      final handed = screen.asked.singleWhere((one) => one.method == 'POST');
      expect(handed.path, '$_office/deployments/12/hand-over');
      expect(handed.body, {'to': 'u7', 'reviews': 'd13', 'done': 'Half of it'});

      left = [];
      await screen.tap('Retire it');
      expect(
        screen.asked.lastWhere((one) => one.method == 'POST').body,
        allOf(containsPair('successor_deployment_id', 13), containsPair('to', 'retired')),
      );
    });

    testWidgets('is promoted after what it changes was read, with a reason', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12/moves': (Asked one) async => {
            'data': {
              ...wouldChange(to: 'promotion', needsReason: true),
              'changes': [
                {
                  'what': 'title',
                  'from': {'name': 'Accountant', 'name_ar': 'محاسبة'},
                  'to': {'name': 'Senior accountant', 'name_ar': 'محاسبة أولى'},
                },
                {'what': 'next_level', 'from': null, 'to': 3},
              ],
            },
          },
          'POST $_office/deployments/12/promotion': {'data': wholeEmployee},
        },
      );
      await screen.act('Promote');
      await screen.enter('Title, in English', 'Senior accountant');
      await screen.tap('Read what it changes');
      expect(screen.asked.last.query, {'to': 'promotion', 'title_en': 'Senior accountant'});
      expect(screen.says('Then: Senior accountant'), isTrue);
      expect(screen.says('Level once approved'), isTrue);
      await screen.tap('Promote');
      expect(screen.asked.where((one) => one.method == 'POST'), isEmpty);
      await screen.enter('Reason', 'A good quarter');
      await screen.tap('Promote');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'title_en': 'Senior accountant',
        'lock_version': 5,
        'reason': 'A good quarter',
      });
    });

    testWidgets('tells its history with the reasons, and what of its place changed', (
      tester,
    ) async {
      final screen = await open(tester, 'employee');
      expect(screen.asked.where((one) => one.path.endsWith('/history')), isEmpty);
      await screen.tap('History');
      expect(screen.says('Its work was right for a quarter.'), isTrue);
      expect(screen.says('Finance'), isTrue);
    });

    testWidgets('that is an officer tells what its own center says', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12': {
            'data': {...wholeEmployee, 'officer': 'legal'},
          },
        },
      );
      expect(screen.says('Rests until its next turn'), isTrue);
      expect(screen.says('Paused until 28 Dec 2026'), isTrue);
      expect(screen.says('This center is not open to you.'), isTrue);
      final other = await open(tester, 'employee');
      expect(other.asked.where((one) => one.path.endsWith('/officer')), isEmpty);
    });

    testWidgets('has its performance told only to whoever may read it', (tester) async {
      final screen = await open(tester, 'employee');
      await screen.tap('Memory and performance');
      expect(screen.says('98.4%'), isTrue);
      expect(screen.says('2 of 9'), isTrue);
      expect(screen.says('Not known'), isTrue);

      final closed = await open(tester, 'employee', answers: {'$_office/performance/12': 403});
      await closed.tap('Memory and performance');
      expect(closed.lines.where((line) => line == 'Performance'), isEmpty);
      expect(closed.says('It has learned nothing here yet.'), isTrue);
    });

    testWidgets('has its place changed with only what is another', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12/foreseen': (Asked one) async => {
            'data': wouldChange(to: 'place')..remove('needs'),
          },
          'PUT $_office/deployments/12/place': {'data': wholeEmployee},
        },
      );

      await screen.tap('Change its place');
      await screen.tap('Finance');
      await screen.tap('Treasury');
      await screen.tap('Read what it changes');
      expect(screen.says('Change its place?'), isTrue);
      await screen.tap('Change its place');

      expect(screen.asked.singleWhere((one) => one.path.endsWith('/foreseen')).query, {
        'department_id': '5',
      });
      expect(screen.asked.singleWhere((one) => one.method == 'PUT').body, {
        'department_id': 5,
        'lock_version': 5,
      });
    });

    testWidgets('somebody else changed meanwhile is read again, and the refusal is said', (
      tester,
    ) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          '$_office/deployments/12/moves': (Asked one) async => {
            'data': wouldChange(to: 'limited', needsReason: false),
          },
          'POST $_office/deployments/12/moves': (Asked _) async => (
            409,
            {
              'code': 'not_saved',
              'message': 'Nothing was changed.',
              'message_ar': 'لم يتغير شيء.',
              'details': [
                {'en': 'Somebody changed this while you were looking at it.', 'ar': 'تغيّر'},
              ],
            },
          ),
        },
      );

      await screen.act('Let it work with limits');
      await screen.tap('Let it work with limits');
      expect(screen.says('Somebody changed this while you were looking at it.'), isTrue);
      expect(screen.asked.where((one) => one.path == '$_office/deployments/12'), hasLength(2));
    });

    testWidgets('goes to another office only where one is open, and is not carried along', (
      tester,
    ) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
          'POST $_office/deployments/12/hand-over': const {
            'data': {'handed': <Object>[], 'left': <Object>[]},
          },
          '$_office/deployments/12/moves': (Asked one) async => {
            'data': wouldChange(to: 'transfer', needsReason: true),
          },
          'POST $_office/deployments/12/transfer': {
            'data': {
              'ended': wholeEmployee,
              'began': {'office_id': 22, 'deployment_id': 40, 'state': 'draft'},
            },
          },
        },
      );

      await screen.act('End its work here and move it');
      await screen.tap('Choose an office');
      await screen.tap('Second Retail');
      // Two pieces of work stand open with it here, and they stay here with somebody else.
      await screen.enter('What is done so far', 'Counted twice');
      await screen.enter('Reason', 'More work there');
      await screen.tap('End its work here and move it');
      expect(screen.asked.singleWhere((one) => one.path.endsWith('/transfer')).body, {
        'lock_version': 5,
        'office_id': 22,
        'reason': 'More work there',
      });

      final alone = await open(tester, 'employee', offices: workforceOffices(offices: const [{}]));
      await alone.tap('Actions');
      expect(alone.says('End its work here and move it'), isFalse);
    });
  });

  testWidgets('whoever is in the office leads the list, by what they are at', (tester) async {
    final screen = await open(
      tester,
      'employees',
      answers: {
        '$_office/now': {
          'data': {
            'counts': {'employees': 2},
            'figures': [
              {
                'id': 'd12',
                'being': 'ai',
                'name': 'Basma',
                'name_ar': 'بسمة',
                'state': 'waiting_answer',
              },
              {
                'id': 'd13',
                'being': 'ai',
                'name': 'Rakan',
                'name_ar': 'راكان',
                'state': 'available',
              },
              {'id': 'u7', 'being': 'human', 'name': 'Huda', 'name_ar': 'هدى', 'state': 'unknown'},
            ],
          },
        },
      },
    );
    for (final said in const [
      'In the office now',
      '2',
      'Waits for an answer',
      'Basma',
      'Available',
      'Rakan',
    ]) {
      expect(screen.says(said), isTrue, reason: said);
    }
    expect(screen.says('Huda'), isFalse);
  });

  testWidgets(
    'where the office did not come its place says so and asks again, and the rows stand',
    (tester) async {
      var asked = 0;
      final screen = await open(
        tester,
        'employees',
        answers: {
          '$_office/now': (Asked _) async => ++asked <= 1
              ? 500
              : {
                  'data': {
                    'counts': {'employees': 1},
                    'figures': [
                      {'id': 'd12', 'being': 'ai', 'name': 'Basma', 'state': 'available'},
                    ],
                  },
                },
        },
      );
      expect(screen.says('In the office now'), isTrue);
      expect(screen.says('Layla'), isTrue);
      expect(screen.says('Basma'), isFalse);

      await screen.tap('Try again');
      expect(screen.says('Basma'), isTrue);

      // Whoever may not see it is told nothing of it.
      final closed = await open(tester, 'employees', answers: {'$_office/now': 403});
      expect(closed.says('In the office now'), isFalse);
      expect(closed.says('Layla'), isTrue);
    },
  );

  testWidgets('where the measures did not come their place says so, and the team stands', (
    tester,
  ) async {
    const office = {
      'data': {
        'counts': {'employees': 1},
        'figures': [
          {'id': 'd12', 'being': 'ai', 'name': 'Basma', 'state': 'available'},
        ],
      },
    };
    final screen = await open(
      tester,
      'employees',
      pages: const {..._pages, 'workforce.performance': 'open'},
      answers: {'$_office/now': office, '$_office/performance': 500},
    );
    expect(screen.says('Basma'), isTrue);
    expect(screen.says('Quality to watch'), isTrue);
    expect(screen.says('Try again'), isTrue);

    final closed = await open(
      tester,
      'employees',
      pages: const {..._pages, 'workforce.performance': 'open'},
      answers: {'$_office/now': office, '$_office/performance': 403},
    );
    expect(closed.says('Basma'), isTrue);
    expect(closed.says('Quality to watch'), isFalse);
  });

  testWidgets('the rows after the first page are reached to the last one', (tester) async {
    final screen = await open(
      tester,
      'employees',
      size: const Size(390, 700),
      answers: {
        '$_office/employees': (Asked one) {
          final page = int.parse(one.query['page'] ?? '1');

          return {
            'data': [
              for (var at = page * 10; at < page * 10 + 10; at++)
                {...employeeRow, 'id': at, 'name': 'Employee $at', 'name_ar': 'موظف $at'},
            ],
            'meta': {'current_page': page, 'last_page': 3, 'total': 30, 'per_page': 10},
          };
        },
      },
    );
    expect(screen.says('Employee 39'), isFalse);
    for (var at = 0; at < 6; at++) {
      await screen.readOn();
    }
    expect(screen.says('Employee 39'), isTrue);
  });

  testWidgets('an answer of the office that was left is dropped', (tester) async {
    final late = Completer<Object>();
    final screen = await open(
      tester,
      'employees',
      answers: {
        '$_office/employees': (Asked _) => late.future,
        '/workforce/offices/22/now': const {
          'data': {'figures': <Object>[]},
        },
        '/workforce/offices/22/employees': {
          ...employeesAnswer,
          'data': [
            {...employeeRow, 'id': 50, 'name': 'Nora', 'name_ar': 'نورة'},
          ],
        },
      },
    );
    await screen.tap('First Trading');
    await screen.tap('Second Retail');
    expect(screen.says('Nora'), isTrue);

    late.complete(employeesAnswer);
    await screen.settle();
    expect(screen.says('Layla'), isFalse);
  });

  group('the organisation', () {
    test('keeps a department whose parent is not in the list', () {
      final tree = asATree([
        {'id': 1, 'under': null},
        {'id': 2, 'under': 9},
        {'id': 3, 'under': 1},
      ]);
      expect([for (final (depth, one) in tree) (depth, one['id'])], [(0, 1), (1, 3), (0, 2)]);
    });

    test('ends where departments stand in a circle', () {
      final tree = asATree([
        {'id': 1, 'under': 2},
        {'id': 2, 'under': 1},
        {'id': 3, 'under': null},
      ]);
      expect([for (final (_, one) in tree) one['id']], [3]);
    });

    test('counts everybody under somebody once, and finds the way up from anyone', () {
      final teams = Teams([
        {'id': 'u1', 'under': null},
        {'id': 'u2', 'under': null},
        {'id': 'd1', 'under': 'u2'},
        {'id': 'd2', 'under': 'd1'},
        {'id': 'd3', 'under': 'gone'},
        {'id': 'd4', 'under': 'd5'},
        {'id': 'd5', 'under': 'd4'},
      ]);
      expect(teams.tops.map((one) => one['id']), ['u2', 'u1', 'd3']);
      expect(teams.below('u2'), 2);
      expect(teams.over('d2').map((one) => one['id']), ['u2', 'd1']);
      expect(teams.below('d4'), 1);
    });

    testWidgets('goes into a team and back up, and says which place nobody has', (tester) async {
      final screen = await open(tester, 'organisation');
      expect(screen.says('Nobody leads Treasury'), isTrue);
      expect(screen.says('2 under them'), isTrue);

      await screen.tap('Layla');
      expect(screen.says('1 under them'), isTrue);
      await screen.tap('Huda');
      expect(screen.says('2 under them'), isTrue);
    });

    testWidgets('names whoever leads a department nobody leads, and keeps the rest of it', (
      tester,
    ) async {
      final wanted = {
        'data': {
          ...departmentsAnswer['data'] as Map<String, dynamic>,
          'departments': [
            {...rowsOf(mapOf(departmentsAnswer['data'])['departments']).first, 'lead': null},
          ],
        },
      };
      final screen = await open(
        tester,
        'department',
        answers: {'$_office/departments': wanted, 'PUT $_office/departments/4': departmentsAnswer},
      );
      expect(screen.says('Nobody leads it'), isTrue);

      // Those who could lead it stand over the rows of those who work in it.
      await tester.tap(find.textContaining('Layla').first);
      await screen.settle();
      expect(screen.says('Who leads Finance'), isTrue);
      await screen.tap('Fill');
      final sent = screen.asked.singleWhere((one) => one.method == 'PUT').body as Map;
      expect(sent['lead_deployment_id'], 12);
      expect(sent['manager_user_id'], isNotNull);
      expect(sent['name_en'], 'Finance');
      expect(sent['lock_version'], 3);
    });

    testWidgets('gets a department of its own under another', (tester) async {
      final screen = await open(
        tester,
        'organisation',
        answers: {'POST $_office/departments': departmentsAnswer},
      );

      await screen.act('Add a department of our own');
      await screen.enter('Name of the department, in English', 'Stores');
      await screen.enter('Name of the department, in Arabic', 'المخازن');
      await screen.tap('Add a department of our own');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'name_en': 'Stores',
        'name_ar': 'المخازن',
        'parent_id': null,
      });
      expect(screen.says('The department was added.'), isTrue);
    });

    testWidgets('closes a department and says where its people go', (tester) async {
      final screen = await open(
        tester,
        'department',
        answers: {'POST $_office/departments/4/close': departmentsAnswer},
      );

      await screen.act('Close the department');
      expect(screen.says('Close Finance?'), isTrue);
      await screen.tap('Where they go');
      await screen.tap('Treasury');
      await screen.tap('Close the department');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'lock_version': 3,
        'to_department_id': 5,
      });
    });
  });

  group('the colleagues', () {
    testWidgets('stand under the word they said, and say their own among them', (tester) async {
      final screen = await open(
        tester,
        'people',
        answers: {
          '$_office/people': {
            'data': {
              'may': ['take_in'],
              'people': [
                colleagueRow(),
                {
                  ...colleagueRow(),
                  'id': 4,
                  'standing': null,
                  'standing_until': null,
                  'may': <String>[],
                },
              ],
            },
          },
          'PUT $_office/people/3/standing': {'data': colleagueRow()},
        },
      );
      expect(screen.says('Has not said whether they are there'), isTrue);
      expect(screen.says('All of them:'), isFalse);
      expect(screen.says('Take in a colleague'), isTrue);

      await screen.tap('Whether I am there');
      await screen.tap('Busy');
      await screen.tap('Available');
      await screen.tap('Say it');
      expect(screen.asked.singleWhere((one) => one.method == 'PUT').body, {
        'standing': 'available',
        'until': null,
      });
    });

    testWidgets('who left stand behind one press, and are asked for only then', (tester) async {
      final screen = await open(
        tester,
        'people',
        answers: {
          '$_office/people': (Asked one) async => {
            'data': {
              'may': <String>[],
              'people': [if (one.query['former'] == null) colleagueRow()],
            },
          },
        },
      );
      expect(screen.asked.where((one) => one.query['former'] != null), isEmpty);
      await screen.tap('Former');
      expect(screen.says('Nobody has left this office.'), isTrue);
    });
  });

  group('a colleague', () {
    testWidgets('says themselves whether they are there', (tester) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          'PUT $_office/people/3/standing': {'data': colleagueRow()},
        },
      );
      expect(screen.says('Busy, until'), isTrue);

      await screen.tap('Whether I am there');
      await screen.tap('Busy');
      await screen.tap('Available');
      await screen.tap('Say it');
      expect(screen.asked.singleWhere((one) => one.method == 'PUT').body, {
        'standing': 'available',
        'until': null,
      });
    });

    testWidgets('who does, reviews and answers for work is told how much of it there is in all', (
      tester,
    ) async {
      final answer = {
        'data': {
          ...mapOf(wholePerson()['data']),
          'in_hand': 3,
          'to_review': 2,
          'answered_for': 3,
          'open_orders': 5,
        },
      };
      final screen = await open(tester, 'person', answers: {'$_office/colleagues/7': answer});

      expect(screen.says('Open work'), isTrue);
      expect(screen.says('5 pieces of work'), isTrue);
    });

    testWidgets('of whom nobody knows whether they are there is said to be not known', (
      tester,
    ) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          '$_office/colleagues/7': wholePerson(
            part: const {
              'standing': null,
              'standing_until': null,
              'standing_at': null,
              'may': <String>[],
            },
          ),
        },
      );

      expect(screen.says('Has not said whether they are there'), isTrue);
      expect(screen.says('Whether I am there'), isFalse);
    });

    testWidgets('who begins later or whose last day is over is said to, with the day', (
      tester,
    ) async {
      final later = await open(
        tester,
        'person',
        answers: {
          '$_office/colleagues/7': wholePerson(
            part: const {
              'here': false,
              'begins_later': true,
              'from_on': '2027-02-01',
              'may': <String>[],
            },
          ),
        },
      );
      expect(later.says('Begins on 1 Feb 2027.'), isTrue);

      final over = await open(
        tester,
        'person',
        answers: {
          '$_office/colleagues/7': wholePerson(
            part: const {
              'here': false,
              'begins_later': false,
              'until_on': '2026-12-20',
              'may': ['leave'],
            },
          ),
        },
      );
      expect(over.says('Worked here until 20 Dec 2026.'), isTrue);
      expect(over.says('Busy'), isFalse);
    });

    testWidgets('hands over their work, what they answer for and what they review to others', (
      tester,
    ) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          '$_office/colleagues/7': wholePerson(
            over: const {
              'in_hand': 1,
              'to_review': 2,
              'may': ['hand_over'],
            },
          ),
          'POST $_office/people/3/hand-over': {
            'data': {
              'handed': <Object>[],
              'left': [
                {
                  'order': null,
                  'why': [
                    {'en': 'It is being written.', 'ar': 'يُكتب الآن.'},
                  ],
                },
              ],
            },
          },
        },
      );
      await screen.act('Hand over their work');
      // They answer for nothing that is open, so nobody is asked for that.
      expect(screen.says('Who answers for it from now on'), isFalse);
      await screen.tap('Who has it from now on');
      await screen.tap('Layla');
      await screen.tap('Who reviews from now on what they were to review');
      await screen.tap('Omar');
      await screen.enter('What is done so far', 'The first half');
      await screen.tap('Hand over');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'to': 'd12',
        'reviews': 'd13',
        'done': 'The first half',
      });
      expect(screen.says('This stayed'), isTrue);
      // Each by its name, and why right under it.
      final stayed = screen.lines.indexOf('Work that is not open to you');
      expect(stayed, isNonNegative);
      expect(screen.lines[stayed + 1], 'It is being written.');
    });

    testWidgets('who only reaches the office can be taken in from their page', (tester) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          '$_office/colleagues/7': wholePerson(
            over: const {
              'colleague': null,
              'may': ['take_in'],
              'may_approve': [
                {
                  'key': 'workforce_budget_raise',
                  'may': false,
                  'why': 'without_the_permission',
                  'permission': {'name': 'Set budgets', 'name_ar': 'تحديد الميزانيات'},
                },
              ],
            },
          ),
          'POST $_office/people': {'data': <String, Object>{}},
        },
      );
      expect(screen.says('Reaches this office and has no part in it yet.'), isTrue);
      expect(screen.says('Set budgets'), isTrue);
      await screen.tap('Take in a colleague');
      await tester.tap(find.text('Take in a colleague').last);
      await screen.settle();
      expect(
        screen.asked.singleWhere((one) => one.method == 'POST').body,
        allOf(containsPair('user_id', 7), containsPair('part', 'member')),
      );
    });
  });

  group('the repository', () {
    Future<StaffRepository> of(WidgetTester tester, Map<String, Object> answers) async {
      late StaffRepository staff;
      final screen = await openWorkforce(
        tester,
        page: (auth, _) {
          staff = StaffRepository(WorkforceDesk.ofOffice(auth.api, 21));

          return const SizedBox();
        },
        answers: {..._answers, ...answers},
      );
      expect(screen.lines, isEmpty);

      return staff;
    }

    testWidgets('chooses among the colleagues where the list of candidates is closed', (
      tester,
    ) async {
      final staff = await of(tester, {
        '$_office/people/candidates': (Asked _) async =>
            (403, {'code': 'forbidden', 'message': 'No', 'message_ar': 'لا'}),
      });

      await tester.runAsync(() async {
        final all = await staff.candidates();
        expect([for (final one in all) one['id']], [7]);
        expect(all.single.containsKey('may_review'), isFalse);
      });
    });
  });

  test('the pages of the staff are the ones the frame lists', () {
    expect([
      for (final page in workforcePages)
        if (page.piece == 'people') page.page,
    ], _pages.keys);
    expect(mapOf(wholeEmployee), isNotEmpty);
  });
}
