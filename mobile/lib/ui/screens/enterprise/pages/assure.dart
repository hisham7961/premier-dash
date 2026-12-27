/// One improvement from what was seen to what was learned, and money that seems to be missing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../assure/begin_improvement_screen.dart';
import '../assure/improvement_screen.dart';
import '../assure/leak_screen.dart';
import '../enterprise_modules.dart';

const assurePages = [
  EnterpriseModule(
    'enterprise.improvement.new',
    piece: 'assure',
    name: 'begin',
    behind: 'enterprise.excellence',
    about: About.company,
    opens: _begin,
  ),
  EnterpriseModule(
    'enterprise.improvement',
    piece: 'assure',
    name: 'improvement',
    behind: 'enterprise.excellence',
    about: About.company,
    opens: _improvement,
  ),
  EnterpriseModule(
    'enterprise.leak',
    piece: 'assure',
    name: 'leak',
    behind: 'enterprise.treasury',
    about: About.company,
    opens: _leak,
  ),
];

Widget _begin(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BeginImprovementScreen(auth: auth, filters: filters, seen: at);

Widget _improvement(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ImprovementScreen(numberIn(at, 'improvement') ?? 0, auth: auth, filters: filters);

Widget _leak(AuthController auth, FiltersController filters, Map<String, String> at) =>
    LeakScreen(numberIn(at, 'leak') ?? 0, auth: auth, filters: filters);
