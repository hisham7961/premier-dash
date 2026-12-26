/// The pages of `office`, as the web lists them in `lib/workforce/pages/office.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/workforce_view.dart';
import '../office/office_screen.dart';
import '../workforce_modules.dart';

const officePages = <WorkforceModule>[
  WorkforceModule(
    'workforce.office',
    piece: 'office',
    name: 'office',
    group: WorkforceGroup.headquarters,
    takes: {WorkforceFilter.department, WorkforceFilter.role},
    isDrawn: true,
    opens: _office,
  ),
];

Widget _office(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficeScreen(auth: auth, filters: filters, at: at['at']);
