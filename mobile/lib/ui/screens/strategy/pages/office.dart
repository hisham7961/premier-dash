/// The pages about the control tower, briefings and the executive office. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../office/briefing_screen.dart';
import '../office/briefings_screens.dart';
import '../office/meeting_screen.dart';
import '../office/tower_screen.dart';
import '../strategy_modules.dart';

const officePages = <StrategyModule>[
  StrategyModule(
    'strategy.tower',
    piece: 'office',
    name: 'tower',
    group: StrategyGroup.overview,
    about: About.either,
    opens: _tower,
  ),
  StrategyModule(
    'strategy.briefing',
    piece: 'office',
    name: 'briefing',
    group: StrategyGroup.overview,
    opens: _briefing,
  ),
  StrategyModule(
    'strategy.office',
    piece: 'office',
    name: 'office',
    group: StrategyGroup.executive,
    opens: _office,
  ),
  StrategyModule(
    'strategy.briefings',
    piece: 'office',
    name: 'briefings',
    group: StrategyGroup.executive,
    opens: _briefings,
  ),
  StrategyModule(
    'strategy.brief',
    piece: 'office',
    name: 'brief',
    behind: 'strategy.briefings',
    opens: _brief,
  ),
];

Widget _tower(AuthController auth, FiltersController filters, Map<String, String> at) =>
    TowerScreen(auth: auth, filters: filters, over: numberIn(at, 'over'));

Widget _briefing(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BriefingScreen(auth: auth, filters: filters, show: at['show']);

Widget _office(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OfficeScreen(auth: auth, filters: filters, at: at);

Widget _briefings(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BriefingsScreen(auth: auth, filters: filters, at: at);

Widget _brief(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BriefScreen(auth: auth, filters: filters, id: numberIn(at, 'brief') ?? 0);
