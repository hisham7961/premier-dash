/// The pages about plans, objectives and strategic health. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../plans/analyses_screen.dart';
import '../plans/analysis_screen.dart';
import '../plans/goals_part.dart';
import '../plans/health_screen.dart';
import '../plans/initiatives_screen.dart';
import '../plans/plan_screen.dart';
import '../plans/plans_screen.dart';
import '../strategy_modules.dart';

const plansPages = <StrategyModule>[
  StrategyModule(
    'strategy.health',
    piece: 'plans',
    name: 'health',
    group: StrategyGroup.overview,
    opens: _health,
  ),
  StrategyModule(
    'strategy.plans',
    piece: 'plans',
    name: 'plans',
    group: StrategyGroup.opportunities,
    opens: _plans,
  ),
  StrategyModule(
    'strategy.plan',
    piece: 'plans',
    name: 'plan',
    behind: 'strategy.plans',
    opens: _plan,
  ),
  StrategyModule(
    'strategy.objectives',
    piece: 'plans',
    name: 'objectives',
    group: StrategyGroup.opportunities,
    opens: _objectives,
  ),
  StrategyModule(
    'strategy.initiatives',
    piece: 'plans',
    name: 'initiatives',
    group: StrategyGroup.opportunities,
    opens: _initiatives,
  ),
  StrategyModule(
    'strategy.analyses',
    piece: 'plans',
    name: 'analyses',
    group: StrategyGroup.opportunities,
    opens: _analyses,
  ),
  StrategyModule(
    'strategy.analysis',
    piece: 'plans',
    name: 'analysis',
    behind: 'strategy.analyses',
    opens: _analysis,
  ),
];

Widget _health(AuthController auth, FiltersController filters, Map<String, String> at) =>
    HealthScreen(auth: auth, filters: filters);

Widget _plans(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlansScreen(auth: auth, filters: filters, at: at);

Widget _plan(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlanScreen(auth: auth, filters: filters, id: numberIn(at, 'plan') ?? 0, at: at);

Widget _objectives(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ObjectivesScreen(auth: auth, filters: filters);

Widget _initiatives(AuthController auth, FiltersController filters, Map<String, String> at) =>
    InitiativesScreen(auth: auth, filters: filters, at: at);

Widget _analyses(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AnalysesScreen(auth: auth, filters: filters, at: at);

Widget _analysis(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AnalysisScreen(auth: auth, filters: filters, id: numberIn(at, 'analysis') ?? 0);
