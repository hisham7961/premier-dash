/// What a company says of its supply. Everything else of supply is a page the server tells.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../supply/supply_rules_screen.dart';

const supplyPages = [
  EnterpriseModule(
    'enterprise.supply_rules',
    piece: 'supply',
    name: 'rules',
    behind: 'enterprise.supply',
    about: About.company,
    opens: _supplyRules,
  ),
];

Widget _supplyRules(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SupplyRulesScreen(auth: auth, filters: filters);
