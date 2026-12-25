/// The pages of `cost`, as the web lists them in `lib/workforce/pages/cost.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../cost/budgets_screen.dart';
import '../cost/cost_screen.dart';
import '../cost/lines_screen.dart';
import '../cost/load_screen.dart';
import '../workforce_modules.dart';

const _within = 'workforce.costs';

const costPages = <WorkforceModule>[
  WorkforceModule(
    _within,
    piece: 'cost',
    name: 'cost',
    group: WorkforceGroup.learning,
    opens: _costs,
  ),
  WorkforceModule(
    'workforce.costs.budgets',
    piece: 'cost',
    name: 'budgets',
    behind: _within,
    opens: _budgets,
  ),
  WorkforceModule(
    'workforce.costs.lines',
    piece: 'cost',
    name: 'lines',
    behind: _within,
    opens: _lines,
  ),
  WorkforceModule(
    'workforce.costs.load',
    piece: 'cost',
    name: 'load',
    behind: _within,
    opens: _load,
  ),
];

Widget _costs(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CostScreen(auth: auth, filters: filters, start: at);

Widget _budgets(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BudgetsScreen(auth: auth, filters: filters);

Widget _lines(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CostLinesScreen(auth: auth, filters: filters, start: at);

Widget _load(AuthController auth, FiltersController filters, Map<String, String> at) =>
    LoadScreen(auth: auth, filters: filters);
