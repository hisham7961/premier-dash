/// The pages about the business, its brands and what the center knows of them. What stands in a row is said in `strategy_modules.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../../../state/strategy_view.dart';
import '../know/fact_screen.dart';
import '../know/knowledge_screen.dart';
import '../know/onboarding_screen.dart';
import '../know/registers_screens.dart';
import '../strategy_modules.dart';

const knowPages = <StrategyModule>[
  StrategyModule(
    'strategy.onboarding',
    piece: 'know',
    name: 'onboarding',
    group: StrategyGroup.business,
    opens: _onboarding,
  ),
  StrategyModule(
    'strategy.knowledge',
    piece: 'know',
    name: 'knowledge',
    group: StrategyGroup.business,
    opens: _knowledge,
  ),
  StrategyModule(
    'strategy.assets',
    piece: 'know',
    name: 'assets',
    group: StrategyGroup.business,
    takes: {StrategyFilter.activity, StrategyFilter.brand, StrategyFilter.country},
    opens: _assets,
  ),
  StrategyModule(
    'strategy.brands',
    piece: 'know',
    name: 'brands',
    group: StrategyGroup.business,
    takes: {StrategyFilter.brand},
    opens: _brands,
  ),
  StrategyModule(
    'strategy.brand',
    piece: 'know',
    name: 'brand',
    behind: 'strategy.brands',
    opens: _brand,
  ),
];

Widget _onboarding(AuthController auth, FiltersController filters, Map<String, String> at) =>
    OnboardingScreen(auth: auth, filters: filters, at: at);

Widget _knowledge(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch ((numberIn(at, 'fact'), numberIn(at, 'version'))) {
      (final id?, _) => FactScreen(auth: auth, filters: filters, id: id),
      (_, final number?) => VersionScreen(auth: auth, filters: filters, number: number),
      _ => KnowledgeScreen(auth: auth, filters: filters, at: at),
    };

Widget _assets(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'asset')) {
      final id? => AssetScreen(auth: auth, filters: filters, id: id),
      null => AssetsScreen(auth: auth, filters: filters, at: at),
    };

Widget _brands(AuthController auth, FiltersController filters, Map<String, String> at) =>
    switch (numberIn(at, 'offer')) {
      final id? => OfferScreen(auth: auth, filters: filters, id: id),
      null => BrandsScreen(auth: auth, filters: filters, at: at),
    };

Widget _brand(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BrandScreen(auth: auth, filters: filters, id: int.parse(at['brand']!));
