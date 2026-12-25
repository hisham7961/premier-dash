/// The page the frame of the center brings itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../shell/settings_screen.dart';
import '../workforce_modules.dart';

const shellPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.settings',
    piece: 'shell',
    name: 'settings',
    group: WorkforceGroup.governance,
    whose: Whose.center,
    opens: _settings,
  ),
];

Widget _settings(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficeSettingsScreen(auth: auth, filters: filters);
