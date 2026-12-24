/// The pages about the war room, decisions and accountability. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../board/accountability_screen.dart';
import '../board/decision_screen.dart';
import '../board/decisions_screens.dart';
import '../board/war_room_screens.dart';
import '../strategy_modules.dart';

const boardPages = <StrategyModule>[
  StrategyModule(
    'strategy.warRoom',
    piece: 'board',
    name: 'warRoom',
    group: StrategyGroup.executive,
    about: About.company,
    opens: _warRoom,
  ),
  StrategyModule(
    'strategy.boardSession',
    piece: 'board',
    name: 'session',
    behind: 'strategy.warRoom',
    about: About.company,
    opens: _session,
  ),
  StrategyModule(
    'strategy.decisions',
    piece: 'board',
    name: 'decisions',
    group: StrategyGroup.executive,
    about: About.company,
    opens: _decisions,
  ),
  StrategyModule(
    'strategy.request',
    piece: 'board',
    name: 'request',
    behind: 'strategy.decisions',
    about: About.company,
    opens: _request,
  ),
  StrategyModule(
    'strategy.decision',
    piece: 'board',
    name: 'decision',
    behind: 'strategy.decisions',
    about: About.company,
    opens: _decision,
  ),
  StrategyModule(
    'strategy.accountability',
    piece: 'board',
    name: 'accountability',
    group: StrategyGroup.executive,
    about: About.company,
    opens: _accountability,
  ),
];

Widget _warRoom(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WarRoomScreen(auth: auth, filters: filters, at: at);

Widget _session(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SessionScreen(auth: auth, filters: filters, id: int.parse(at['session']!), at: at);

Widget _decisions(AuthController auth, FiltersController filters, Map<String, String> at) =>
    DecisionsScreen(auth: auth, filters: filters, at: at);

Widget _request(AuthController auth, FiltersController filters, Map<String, String> at) =>
    RequestScreen(auth: auth, filters: filters, id: int.parse(at['request']!));

Widget _decision(AuthController auth, FiltersController filters, Map<String, String> at) =>
    DecisionScreen(auth: auth, filters: filters, id: int.parse(at['decision']!), at: at);

Widget _accountability(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AccountabilityScreen(auth: auth, filters: filters);
