/// The pages about markets, expansion and partners. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../markets/expansion_screens.dart';
import '../markets/gaps_screens.dart';
import '../markets/markets_screens.dart';
import '../markets/partners_screens.dart';
import '../strategy_modules.dart';

const marketsPages = <StrategyModule>[
  StrategyModule(
    'strategy.expansion',
    piece: 'markets',
    name: 'expansion',
    group: StrategyGroup.market,
    opens: _expansion,
  ),
  StrategyModule(
    'strategy.entry',
    piece: 'markets',
    name: 'entry',
    behind: 'strategy.expansion',
    opens: _entry,
  ),
  StrategyModule(
    'strategy.markets',
    piece: 'markets',
    name: 'markets',
    group: StrategyGroup.market,
    opens: _markets,
  ),
  StrategyModule(
    'strategy.market',
    piece: 'markets',
    name: 'market',
    behind: 'strategy.markets',
    opens: _market,
  ),
  StrategyModule(
    'strategy.gaps',
    piece: 'markets',
    name: 'gaps',
    group: StrategyGroup.market,
    opens: _gaps,
  ),
  StrategyModule(
    'strategy.partners',
    piece: 'markets',
    name: 'partners',
    group: StrategyGroup.opportunities,
    opens: _partners,
  ),
  StrategyModule(
    'strategy.partner',
    piece: 'markets',
    name: 'partner',
    behind: 'strategy.partners',
    opens: _partner,
  ),
];

Widget _expansion(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ExpansionScreen(auth: auth, filters: filters, start: at);

Widget _entry(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EntryScreen(
      auth: auth,
      filters: filters,
      id: int.parse(at['entry']!),
      version: numberIn(at, 'version'),
    );

Widget _markets(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MarketsScreen(auth: auth, filters: filters, start: at);

Widget _market(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MarketScreen(auth: auth, filters: filters, id: int.parse(at['market']!), start: at);

/// One gap opens in the list of the web, and is a page of its own here.
Widget _gaps(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'gap')) {
      final gap? => GapScreen(auth: auth, filters: filters, id: gap),
      null => GapsScreen(auth: auth, filters: filters, start: at),
    };

Widget _partners(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PartnersScreen(auth: auth, filters: filters, start: at);

Widget _partner(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PartnerScreen(auth: auth, filters: filters, id: int.parse(at['party']!));
