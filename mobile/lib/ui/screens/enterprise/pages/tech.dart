/// What projects are measured against, and whose costs are. Everything else of technology is a page the server tells.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../tech/cost_rules_screen.dart';
import '../tech/plan_screen.dart';
import '../tech/plans_screen.dart';

const techPages = [
  EnterpriseModule(
    'enterprise.project_plans',
    piece: 'tech',
    name: 'plans',
    behind: 'enterprise.technology',
    about: About.company,
    opens: _plans,
  ),
  EnterpriseModule(
    'enterprise.project_plan',
    piece: 'tech',
    name: 'plan',
    behind: 'enterprise.project_plans',
    about: About.company,
    opens: _plan,
  ),
  EnterpriseModule(
    'enterprise.cost_rules',
    piece: 'tech',
    name: 'costRules',
    behind: 'enterprise.technology',
    about: About.company,
    opens: _costRules,
  ),
];

Widget _plans(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlansScreen(auth: auth, filters: filters);

Widget _plan(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PlanScreen(numberIn(at, 'plan') ?? 0, auth: auth, filters: filters);

Widget _costRules(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CostRulesScreen(auth: auth, filters: filters);
