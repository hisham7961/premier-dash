/// The pages about the budget of research and what was used. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../spend/budget_screen.dart';
import '../strategy_modules.dart';

const spendPages = <StrategyModule>[
  StrategyModule(
    'strategy.budget',
    piece: 'spend',
    name: 'budget',
    group: StrategyGroup.administration,
    about: About.either,
    opens: _budget,
  ),
];

Widget _budget(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BudgetScreen(auth: auth, filters: filters);
