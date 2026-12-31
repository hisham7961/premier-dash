/// The pages about sources and the state of research. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../fetch/site_screens.dart';
import '../fetch/sources_screens.dart';
import '../strategy_modules.dart';

const fetchPages = <StrategyModule>[
  StrategyModule(
    'strategy.sources',
    piece: 'fetch',
    name: 'sources',
    group: StrategyGroup.administration,
    about: About.center,
    opens: _sources,
  ),
  StrategyModule(
    'strategy.site',
    piece: 'fetch',
    name: 'site',
    behind: 'strategy.sources',
    about: About.center,
    opens: _site,
  ),
  StrategyModule(
    'strategy.readPage',
    piece: 'fetch',
    name: 'readPage',
    behind: 'strategy.sources',
    about: About.center,
    opens: _readPage,
  ),
];

Widget _sources(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SourcesScreen(auth: auth, filters: filters);

Widget _site(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SiteScreen(auth: auth, filters: filters, id: int.parse(at['host']!));

Widget _readPage(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ReadPageScreen(auth: auth, filters: filters, id: int.parse(at['page']!));
