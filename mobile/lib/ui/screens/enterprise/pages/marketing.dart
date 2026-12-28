/// What people write about advertising: what was tried, one of them, and what the creatives are about.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../marketing/experiment_screen.dart';
import '../marketing/experiments_screen.dart';
import '../marketing/themes_screen.dart';

const marketingPages = [
  EnterpriseModule(
    'enterprise.experiments',
    piece: 'marketing',
    name: 'experiments',
    behind: 'enterprise.marketing',
    about: About.company,
    opens: _experiments,
  ),
  EnterpriseModule(
    'enterprise.experiment',
    piece: 'marketing',
    name: 'experiment',
    behind: 'enterprise.experiments',
    about: About.company,
    opens: _experiment,
  ),
  EnterpriseModule(
    'enterprise.creative_themes',
    piece: 'marketing',
    name: 'themes',
    behind: 'enterprise.marketing',
    about: About.company,
    opens: _themes,
  ),
];

Widget _experiments(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ExperimentsScreen(auth: auth, filters: filters, start: at);

Widget _experiment(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ExperimentScreen(numberIn(at, 'experiment') ?? 0, auth: auth, filters: filters);

Widget _themes(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ThemesScreen(auth: auth, filters: filters);
