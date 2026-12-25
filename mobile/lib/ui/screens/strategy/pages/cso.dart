/// The pages about the strategy adviser and the workspace. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../cso/officer_screen.dart';
import '../cso/workspace_screen.dart';
import '../strategy_modules.dart';

const csoPages = <StrategyModule>[
  StrategyModule(
    'strategy.workspace',
    piece: 'cso',
    name: 'workspace',
    group: StrategyGroup.administration,
    opens: _workspace,
  ),
  StrategyModule(
    'strategy.officer',
    piece: 'cso',
    name: 'officer',
    group: StrategyGroup.administration,
    opens: _officer,
  ),
];

Widget _workspace(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WorkspaceScreen(auth: auth, filters: filters, at: at);

Widget _officer(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficerScreen(auth: auth, filters: filters, at: at);
