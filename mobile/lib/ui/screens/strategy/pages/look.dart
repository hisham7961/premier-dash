/// The pages about research, coverage and watchlists. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../look/finds_screens.dart';
import '../look/research_screens.dart';
import '../look/watch_screens.dart';
import '../strategy_modules.dart';

const lookPages = <StrategyModule>[
  StrategyModule(
    'strategy.coverage',
    piece: 'look',
    name: 'coverage',
    group: StrategyGroup.overview,
    about: About.company,
    opens: _coverage,
  ),
  StrategyModule(
    'strategy.research',
    piece: 'look',
    name: 'research',
    group: StrategyGroup.market,
    about: About.company,
    opens: _research,
  ),
  StrategyModule(
    'strategy.run',
    piece: 'look',
    name: 'run',
    behind: 'strategy.research',
    about: About.company,
    opens: _run,
  ),
  StrategyModule(
    'strategy.finds',
    piece: 'look',
    name: 'finds',
    group: StrategyGroup.market,
    about: About.company,
    opens: _finds,
  ),
  StrategyModule(
    'strategy.find',
    piece: 'look',
    name: 'find',
    behind: 'strategy.finds',
    about: About.company,
    opens: _find,
  ),
  StrategyModule(
    'strategy.exclusions',
    piece: 'look',
    name: 'exclusions',
    behind: 'strategy.finds',
    about: About.company,
    opens: _exclusions,
  ),
  StrategyModule(
    'strategy.watchlists',
    piece: 'look',
    name: 'watchlists',
    group: StrategyGroup.market,
    about: About.company,
    opens: _watchlists,
  ),
  StrategyModule(
    'strategy.watchlist',
    piece: 'look',
    name: 'watchlist',
    behind: 'strategy.watchlists',
    about: About.company,
    opens: _watchlist,
  ),
  StrategyModule(
    'strategy.watched',
    piece: 'look',
    name: 'watched',
    behind: 'strategy.watchlists',
    about: About.company,
    opens: _watched,
  ),
];

Widget _coverage(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CoverageScreen(auth: auth, filters: filters, at: at);

Widget _research(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ResearchScreen(auth: auth, filters: filters, at: at);

Widget _run(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ResearchRunScreen(auth: auth, filters: filters, id: int.parse(at['run']!));

Widget _finds(AuthController auth, FiltersController filters, Map<String, String> at) =>
    FindsScreen(auth: auth, filters: filters, at: at);

Widget _find(AuthController auth, FiltersController filters, Map<String, String> at) =>
    FindScreen(auth: auth, filters: filters, id: int.parse(at['find']!));

Widget _exclusions(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ExclusionsScreen(auth: auth, filters: filters);

Widget _watchlists(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WatchlistsScreen(auth: auth, filters: filters, at: at);

Widget _watchlist(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WatchlistScreen(auth: auth, filters: filters, id: int.parse(at['watchlist']!));

Widget _watched(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WatchedScreen(auth: auth, filters: filters, id: int.parse(at['item']!));
