/// What a company says of its own prices. Everything else of commerce is a page the server tells.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../commerce/price_rules_screen.dart';
import '../enterprise_modules.dart';

const commercePages = [
  EnterpriseModule(
    'enterprise.price_rules',
    piece: 'commerce',
    name: 'priceRules',
    behind: 'enterprise.commerce',
    about: About.company,
    opens: _priceRules,
  ),
];

Widget _priceRules(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PriceRulesScreen(auth: auth, filters: filters);
