/// The pages about competitors and comparisons. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/strategy_view.dart';
import '../rivals/ahead_screens.dart';
import '../rivals/compare_screen.dart';
import '../rivals/rival_screens.dart';
import '../rivals/rivals_screen.dart';
import '../strategy_modules.dart';

const rivalsPages = <StrategyModule>[
  StrategyModule(
    'strategy.rivals',
    piece: 'rivals',
    name: 'competitors',
    group: StrategyGroup.market,
    takes: {StrategyFilter.country},
    opens: _rivals,
  ),
  StrategyModule(
    'strategy.rival',
    piece: 'rivals',
    name: 'competitor',
    behind: 'strategy.rivals',
    opens: _rival,
  ),
  StrategyModule(
    'strategy.rivalsCompare',
    piece: 'rivals',
    name: 'comparisons',
    group: StrategyGroup.market,
    opens: _compare,
  ),
  StrategyModule(
    'strategy.rivalsChanges',
    piece: 'rivals',
    name: 'changes',
    group: StrategyGroup.market,
    opens: _changes,
  ),
];

Widget _rivals(AuthController auth, FiltersController filters, Map<String, String> at) =>
    RivalsScreen(auth: auth, filters: filters, at: at);

Widget _rival(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'item')) {
      final item? => RivalItemScreen(
        auth: auth,
        filters: filters,
        rival: int.parse(at['party']!),
        id: item,
      ),
      null => RivalScreen(auth: auth, filters: filters, id: int.parse(at['party']!), at: at),
    };

Widget _compare(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CompareScreen(auth: auth, filters: filters, at: at);

/// One change, one outlook or one answer, or the lists of them.
Widget _changes(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch ((numberIn(at, 'change'), numberIn(at, 'outlook'), numberIn(at, 'response'))) {
      (final id?, _, _) => EffectScreen(auth: auth, filters: filters, of: 'change', id: id),
      (_, final id?, _) => EffectScreen(auth: auth, filters: filters, of: 'outlook', id: id),
      (_, _, final id?) => RivalAnswerScreen(auth: auth, filters: filters, id: id),
      _ => RivalChangesScreen(auth: auth, filters: filters, at: at),
    };
