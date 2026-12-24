/// The pages about opportunities and feasibility papers. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/strategy_view.dart';
import '../chances/opportunity_screen.dart';
import '../chances/papers_screens.dart';
import '../chances/pipeline_screen.dart';
import '../strategy_modules.dart';

const chancesPages = <StrategyModule>[
  StrategyModule(
    'strategy.opportunities',
    piece: 'chances',
    name: 'pipeline',
    group: StrategyGroup.opportunities,
    takes: {StrategyFilter.country},
    opens: _pipeline,
  ),
  StrategyModule(
    'strategy.opportunity',
    piece: 'chances',
    name: 'opportunity',
    behind: 'strategy.opportunities',
    opens: _opportunity,
  ),
  StrategyModule(
    'strategy.papers',
    piece: 'chances',
    name: 'papers',
    group: StrategyGroup.opportunities,
    opens: _papers,
  ),
  StrategyModule(
    'strategy.paper',
    piece: 'chances',
    name: 'paper',
    behind: 'strategy.papers',
    opens: _paper,
  ),
];

Widget _pipeline(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PipelineScreen(auth: auth, filters: filters, start: at);

Widget _opportunity(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OpportunityScreen(
      auth: auth,
      filters: filters,
      id: int.parse(at['opportunity']!),
      tab: at['tab'],
    );

Widget _papers(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PapersScreen(auth: auth, filters: filters, start: at);

Widget _paper(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PaperScreen(
      auth: auth,
      filters: filters,
      id: int.parse(at['paper']!),
      version: numberIn(at, 'version'),
    );
