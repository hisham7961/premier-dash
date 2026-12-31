/// The pages about digital presence and reputation. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/strategy_view.dart';
import '../presence/advice_screens.dart';
import '../presence/channel_screens.dart';
import '../presence/finding_screen.dart';
import '../presence/mention_screen.dart';
import '../presence/reputation_screens.dart';
import '../presence/score_screen.dart';
import '../presence/site_screens.dart';
import '../strategy_modules.dart';

const presencePages = <StrategyModule>[
  StrategyModule(
    'strategy.presence',
    piece: 'presence',
    name: 'presence',
    group: StrategyGroup.market,
    opens: _presence,
  ),
  StrategyModule(
    'strategy.presenceSite',
    piece: 'presence',
    name: 'presenceSite',
    behind: 'strategy.presence',
    opens: _site,
  ),
  StrategyModule(
    'strategy.channels',
    piece: 'presence',
    name: 'channels',
    group: StrategyGroup.market,
    opens: _channels,
  ),
  StrategyModule(
    'strategy.reputation',
    piece: 'presence',
    name: 'reputation',
    group: StrategyGroup.market,
    opens: _reputation,
  ),
  StrategyModule(
    'strategy.brandScore',
    piece: 'presence',
    name: 'brandScore',
    group: StrategyGroup.market,
    takes: {StrategyFilter.brand},
    opens: _score,
  ),
  StrategyModule(
    'strategy.presenceAdvice',
    piece: 'presence',
    name: 'presenceAdvice',
    behind: 'strategy.presence',
    opens: _advice,
  ),
];

Widget _presence(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PresenceScreen(auth: auth, filters: filters, at: at);

/// One site, or one finding on it.
Widget _site(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'finding')) {
      final id? => FindingScreen(auth: auth, filters: filters, id: id),
      null => SiteScreen(auth: auth, filters: filters, id: int.parse(at['site']!), at: at),
    };

Widget _channels(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'channel')) {
      final id? => ChannelScreen(auth: auth, filters: filters, id: id, at: at),
      null => ChannelsScreen(auth: auth, filters: filters),
    };

Widget _reputation(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'mention')) {
      final id? => MentionScreen(auth: auth, filters: filters, id: id),
      null => ReputationScreen(auth: auth, filters: filters, at: at),
    };

Widget _score(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BrandScoreScreen(auth: auth, filters: filters);

Widget _advice(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'advice')) {
      final id? => OneAdviceScreen(auth: auth, filters: filters, id: id),
      null => AdviceScreen(auth: auth, filters: filters, at: at),
    };
