/// The pages the frame of the center brings itself: its nine areas and its settings.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/strategy_view.dart';
import '../area_screen.dart';
import '../enterprise_modules.dart';
import '../settings_screen.dart';

const basePages = <EnterpriseModule>[
  EnterpriseModule(
    'enterprise',
    piece: 'base',
    name: 'tower',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _tower,
  ),
  EnterpriseModule(
    'enterprise.integrations',
    piece: 'base',
    name: 'integrations',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _integrations,
  ),
  EnterpriseModule(
    'enterprise.data',
    piece: 'base',
    name: 'data',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _data,
  ),
  EnterpriseModule(
    'enterprise.marketing',
    piece: 'base',
    name: 'marketing',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _marketing,
  ),
  EnterpriseModule(
    'enterprise.commerce',
    piece: 'base',
    name: 'commerce',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _commerce,
  ),
  EnterpriseModule(
    'enterprise.treasury',
    piece: 'base',
    name: 'treasury',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _treasury,
  ),
  EnterpriseModule(
    'enterprise.supply',
    piece: 'base',
    name: 'supply',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _supply,
  ),
  EnterpriseModule(
    'enterprise.technology',
    piece: 'base',
    name: 'technology',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _technology,
  ),
  EnterpriseModule(
    'enterprise.excellence',
    piece: 'base',
    name: 'excellence',
    group: EnterpriseGroup.areas,
    takes: {StrategyFilter.days},
    opens: _excellence,
  ),
  EnterpriseModule(
    'enterprise.settings',
    piece: 'base',
    name: 'settings',
    group: EnterpriseGroup.inside,
    about: About.center,
    opens: _settings,
  ),
];

Widget _tower(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('tower', auth: auth, filters: filters, said: at);

Widget _integrations(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('integrations', auth: auth, filters: filters, said: at);

Widget _data(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('data', auth: auth, filters: filters, said: at);

Widget _marketing(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('marketing', auth: auth, filters: filters, said: at);

Widget _commerce(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('commerce', auth: auth, filters: filters, said: at);

Widget _treasury(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('treasury', auth: auth, filters: filters, said: at);

Widget _supply(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('supply', auth: auth, filters: filters, said: at);

Widget _technology(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('technology', auth: auth, filters: filters, said: at);

Widget _excellence(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AreaScreen('excellence', auth: auth, filters: filters, said: at);

Widget _settings(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EnterpriseSettingsScreen(auth: auth, filters: filters);
