/// The pages about guardians, incidents and forecasts. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../guard/forecasts_screen.dart';
import '../guard/guardians_screens.dart';
import '../guard/incident_screen.dart';
import '../guard/incidents_screen.dart';
import '../strategy_modules.dart';

const guardPages = <StrategyModule>[
  StrategyModule(
    'strategy.guard',
    piece: 'guard',
    name: 'guardians',
    group: StrategyGroup.autopilot,
    opens: _guardians,
  ),
  StrategyModule(
    'strategy.guardian',
    piece: 'guard',
    name: 'guardian',
    behind: 'strategy.guard',
    opens: _guardian,
  ),
  StrategyModule(
    'strategy.incidents',
    piece: 'guard',
    name: 'incidents',
    group: StrategyGroup.autopilot,
    opens: _incidents,
  ),
  StrategyModule(
    'strategy.incident',
    piece: 'guard',
    name: 'incident',
    behind: 'strategy.incidents',
    opens: _incident,
  ),
  StrategyModule(
    'strategy.forecasts',
    piece: 'guard',
    name: 'forecasts',
    group: StrategyGroup.autopilot,
    opens: _forecasts,
  ),
  StrategyModule(
    'strategy.remedies',
    piece: 'guard',
    name: 'remediation',
    group: StrategyGroup.autopilot,
    opens: _remedies,
  ),
];

Widget _guardians(AuthController auth, FiltersController filters, Map<String, String> at) =>
    GuardiansScreen(auth: auth, filters: filters);

Widget _guardian(AuthController auth, FiltersController filters, Map<String, String> at) =>
    GuardianScreen(auth: auth, filters: filters, of: at['guardian'] ?? '');

Widget _incidents(AuthController auth, FiltersController filters, Map<String, String> at) =>
    IncidentsScreen(auth: auth, filters: filters, at: at);

Widget _incident(AuthController auth, FiltersController filters, Map<String, String> at) =>
    IncidentScreen(auth: auth, filters: filters, id: numberIn(at, 'incident') ?? 0);

Widget _forecasts(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ForecastsScreen(auth: auth, filters: filters);

Widget _remedies(AuthController auth, FiltersController filters, Map<String, String> at) =>
    RemediesScreen(auth: auth, filters: filters, at: at);
