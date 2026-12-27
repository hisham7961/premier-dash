/// What a company hangs on, its plans for the day something is gone, and how things are done there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../keep/hangs_on_screen.dart';
import '../keep/plan_screen.dart';
import '../keep/plans_screen.dart';

const keepPages = [
  EnterpriseModule(
    'enterprise.things_we_need',
    piece: 'keep',
    name: 'hangsOn',
    behind: 'enterprise.excellence',
    about: About.company,
    opens: _hangsOn,
  ),
  EnterpriseModule(
    'enterprise.plans',
    piece: 'keep',
    name: 'plans',
    behind: 'enterprise.excellence',
    about: About.company,
    opens: _plans,
  ),
  EnterpriseModule(
    'enterprise.plan',
    piece: 'keep',
    name: 'plan',
    behind: 'enterprise.plans',
    about: About.company,
    opens: _plan,
  ),
];

Widget _hangsOn(AuthController auth, FiltersController filters, Map<String, String> at) =>
    HangsOnScreen(auth: auth, filters: filters);

Widget _plans(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlansScreen(auth: auth, filters: filters, thing: numberIn(at, 'thing'));

Widget _plan(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlanScreen(numberIn(at, 'plan') ?? 0, auth: auth, filters: filters);
