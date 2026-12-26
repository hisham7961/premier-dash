/// The pages of `arrange`, as the web lists them in `lib/workforce/pages/arrange.js`. Arranging the furniture itself
/// stays there (`workforceWebOnly`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../office/look_screens.dart';
import '../office/rooms_screen.dart';
import '../office/versions_screen.dart';
import '../workforce_modules.dart';

const arrangePages = <WorkforceModule>[
  WorkforceModule(
    'workforce.rooms',
    piece: 'arrange',
    name: 'rooms',
    group: WorkforceGroup.headquarters,
    opens: _rooms,
  ),
  WorkforceModule(
    'workforce.rooms.versions',
    piece: 'arrange',
    name: 'versions',
    behind: 'workforce.rooms',
    opens: _versions,
  ),
  WorkforceModule(
    'workforce.employee.look',
    piece: 'arrange',
    name: 'look',
    behind: 'workforce.employees',
    opens: _look,
  ),
  WorkforceModule(
    'workforce.look',
    piece: 'arrange',
    name: 'myLook',
    group: WorkforceGroup.operations,
    whose: Whose.mine,
    opens: _myLook,
  ),
];

Widget _rooms(AuthController auth, FiltersController filters, Map<String, String> at) =>
    RoomsScreen(auth: auth, filters: filters);

Widget _versions(AuthController auth, FiltersController filters, Map<String, String> at) =>
    VersionsScreen(auth: auth, filters: filters);

Widget _look(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EmployeeLookScreen(auth: auth, filters: filters, deployment: int.parse(at['deployment']!));

Widget _myLook(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MyLookScreen(auth: auth, filters: filters);
