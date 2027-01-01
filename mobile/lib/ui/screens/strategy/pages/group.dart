/// The pages about the portfolio of the group. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../group/capital_screens.dart';
import '../group/compare_screen.dart';
import '../group/portfolio_screen.dart';
import '../group/record_screen.dart';
import '../group/records_screens.dart';
import '../strategy_modules.dart';

const groupPages = <StrategyModule>[
  StrategyModule(
    'strategy.capitalOptions',
    piece: 'group',
    name: 'capitalOptions',
    group: StrategyGroup.opportunities,
    opens: _options,
  ),
  StrategyModule(
    'strategy.capitalOption',
    piece: 'group',
    name: 'capitalOption',
    behind: 'strategy.capitalOptions',
    opens: _option,
  ),
  StrategyModule(
    'strategy.portfolio',
    piece: 'group',
    name: 'portfolio',
    group: StrategyGroup.overview,
    about: About.group,
    opens: _portfolio,
  ),
  StrategyModule(
    'strategy.portfolioCompare',
    piece: 'group',
    name: 'portfolioCompare',
    behind: 'strategy.portfolio',
    about: About.group,
    opens: _compare,
  ),
  StrategyModule(
    'strategy.portfolioCapital',
    piece: 'group',
    name: 'portfolioCapital',
    behind: 'strategy.portfolio',
    about: About.group,
    opens: _capital,
  ),
  StrategyModule(
    'strategy.portfolioRecords',
    piece: 'group',
    name: 'portfolioRecords',
    behind: 'strategy.portfolio',
    about: About.group,
    opens: _records,
  ),
  StrategyModule(
    'strategy.portfolioRecord',
    piece: 'group',
    name: 'portfolioRecord',
    behind: 'strategy.portfolioRecords',
    about: About.group,
    opens: _record,
  ),
];

Widget _options(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CapitalOptionsScreen(auth: auth, filters: filters, at: at);

Widget _option(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CapitalOptionScreen(auth: auth, filters: filters, id: int.parse(at['option']!));

Widget _portfolio(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PortfolioScreen(auth: auth, filters: filters);

Widget _compare(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CompareScreen(auth: auth, filters: filters, at: at);

Widget _capital(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CapitalScreen(auth: auth, filters: filters, at: at);

Widget _records(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PortfolioRecordsScreen(auth: auth, filters: filters, at: at);

Widget _record(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PortfolioRecordScreen(auth: auth, filters: filters, id: int.parse(at['record']!));
