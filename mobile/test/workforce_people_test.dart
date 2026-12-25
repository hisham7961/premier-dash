import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/data/workforce/staff_repository.dart';
import 'package:premier_dashboard/data/workforce/workforce_desk.dart';
import 'package:premier_dashboard/models/json.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employees_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/organisation_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/people_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/person_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/parts/who.dart';
import 'package:premier_dashboard/ui/screens/workforce/people/employee_screen.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_modules.dart';

import 'legal_screen.dart';
import 'workforce_answers.dart';
import 'workforce_screen.dart';

const _pages = {
  'workforce.organisation': 'open',
  'workforce.employees': 'open',
  'workforce.employee': 'open',
  'workforce.people': 'open',
  'workforce.person': 'open',
};

const _office = '/workforce/offices/21';

final _answers = <String, Object>{
  '$_office/departments': departmentsAnswer,
  '$_office/employees': employeesAnswer,
  '$_office/deployments/12': {'data': wholeEmployee},
  '$_office/people': peopleAnswer,
  '$_office/people/3': {'data': wholeColleague},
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
          <String, Object>{
            '$_office/people': {
              'data': {'may': <String>[], 'people': <Object>[]},
            },
          },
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
      expect(people.says('Colleague, Head of accounts'), isTrue);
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

    testWidgets('that has work in hand is not retired before somebody takes over', (tester) async {
      final screen = await open(
        tester,
        'employee',
        answers: {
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

      await screen.tap('Nobody');
      await screen.tap('Omar');
      expect(screen.says('Say who takes that over.'), isFalse);
      await screen.enter('Reason', 'Not needed');
      await screen.tap('Retire it');
      expect(
        screen.asked.singleWhere((one) => one.method == 'POST').body,
        containsPair('successor_deployment_id', 13),
      );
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

      await screen.act('Move it to another office');
      await screen.tap('Choose an office');
      await screen.tap('Second Retail');
      await screen.enter('Reason', 'More work there');
      await screen.tap('Move it to another office');
      expect(screen.asked.singleWhere((one) => one.method == 'POST').body, {
        'lock_version': 5,
        'office_id': 22,
        'reason': 'More work there',
      });

      final alone = await open(tester, 'employee', offices: workforceOffices(offices: const [{}]));
      await alone.tap('Actions');
      expect(alone.says('Move it to another office'), isFalse);
    });
  });

  testWidgets('an answer of the office that was left is dropped', (tester) async {
    final late = Completer<Object>();
    final screen = await open(
      tester,
      'employees',
      answers: {
        '$_office/employees': (Asked _) => late.future,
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

    testWidgets('gets a department of its own under another', (tester) async {
      final screen = await open(
        tester,
        'organisation',
        answers: {'POST $_office/departments': departmentsAnswer},
      );

      await screen.tap('Add a department of our own');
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

      await screen.tap('Close the department');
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

  group('a colleague', () {
    testWidgets('says themselves whether they are there', (tester) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          'PUT $_office/people/3/standing': {'data': wholeColleague},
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

    testWidgets('of whom nobody knows whether they are there is said to be not known', (
      tester,
    ) async {
      final screen = await open(
        tester,
        'person',
        answers: {
          '$_office/people/3': {
            'data': {
              ...wholeColleague,
              'standing': null,
              'standing_until': null,
              'standing_at': null,
              'may': <String>[],
            },
          },
        },
      );

      expect(screen.says('Has not said whether they are there'), isTrue);
      expect(screen.says('Whether I am there'), isFalse);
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

    testWidgets('finds a colleague by their account, among those who left as well', (tester) async {
      final staff = await of(tester, {
        '$_office/people': (Asked one) async => one.query['former'] == null
            ? {
                'data': {'may': <String>[], 'people': <Object>[]},
              }
            : peopleAnswer,
      });

      await tester.runAsync(() async {
        expect((await staff.colleagueOf(7))?['id'], 3);
        expect(await staff.colleagueOf(99), isNull);
      });
    });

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
