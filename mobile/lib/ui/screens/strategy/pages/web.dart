/// The page the frame of the center brings itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../settings_screen.dart';
import '../strategy_modules.dart';

const webPages = <StrategyModule>[
  StrategyModule(
    'strategy.settings',
    piece: 'web',
    name: 'settings',
    group: StrategyGroup.administration,
    about: About.center,
    opens: _settings,
  ),
];

Widget _settings(AuthController auth, FiltersController filters, Map<String, String> at) =>
    StrategySettingsScreen(auth: auth, filters: filters);
