/// Who works in an office and how it is ordered: departments, employees and colleagues.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../people/employee_screen.dart';
import '../people/employees_screen.dart';
import '../people/organisation_screen.dart';
import '../people/people_screen.dart';
import '../people/person_screen.dart';
import '../work/mine_screen.dart';
import '../workforce_modules.dart';

const peoplePages = <WorkforceModule>[
  WorkforceModule(
    'workforce.organisation',
    piece: 'people',
    name: 'organisation',
    group: WorkforceGroup.headquarters,
    opens: _organisation,
  ),
  WorkforceModule(
    'workforce.employees',
    piece: 'people',
    name: 'employees',
    group: WorkforceGroup.workforce,
    takes: {WorkforceFilter.department, WorkforceFilter.role},
    opens: _employees,
  ),
  WorkforceModule(
    'workforce.employee',
    piece: 'people',
    name: 'employee',
    behind: 'workforce.employees',
    opens: _employee,
  ),
  WorkforceModule(
    'workforce.people',
    piece: 'people',
    name: 'people',
    group: WorkforceGroup.workforce,
    takes: {WorkforceFilter.department},
    opens: _people,
  ),
  WorkforceModule(
    'workforce.person',
    piece: 'people',
    name: 'person',
    behind: 'workforce.people',
    opens: _person,
  ),
  WorkforceModule(
    'workforce.mine',
    piece: 'people',
    name: 'myWork',
    group: WorkforceGroup.operations,
    whose: Whose.mine,
    opens: _mine,
  ),
];

/// What waits for the reader over all their offices. It is drawn with the work it is about.
Widget _mine(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MineScreen(auth: auth, filters: filters);

/// A department has no address of its own. It opens in the organisation, and here on a screen of its own.
Widget _organisation(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'department')) {
      final id? => DepartmentScreen(auth: auth, filters: filters, id: id),
      null => OrganisationScreen(auth: auth, filters: filters),
    };

Widget _employees(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EmployeesScreen(auth: auth, filters: filters, start: at);

Widget _employee(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EmployeeScreen(
      auth: auth,
      filters: filters,
      id: numberIn(at, 'deployment') ?? 0,
      part: at['part'],
      act: at['act'],
      advice: at['advice'],
    );

Widget _people(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PeopleScreen(auth: auth, filters: filters);

/// The address names a colleague by their account, as every link of the server does.
Widget _person(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PersonScreen(auth: auth, filters: filters, user: numberIn(at, 'person') ?? 0);
