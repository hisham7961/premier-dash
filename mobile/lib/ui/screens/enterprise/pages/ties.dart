/// Where money does not agree, one such case, what may pass, and the way from an order to its money.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../ties/case_screen.dart';
import '../ties/cases_screen.dart';
import '../ties/money_screen.dart';
import '../ties/tolerances_screen.dart';
import '../ties/way_screen.dart';

const tiesPages = [
  EnterpriseModule(
    'enterprise.cases',
    piece: 'ties',
    name: 'cases',
    behind: 'enterprise.treasury',
    about: About.company,
    opens: _cases,
  ),
  EnterpriseModule(
    'enterprise.case',
    piece: 'ties',
    name: 'case',
    behind: 'enterprise.cases',
    about: About.company,
    opens: _case,
  ),
  EnterpriseModule(
    'enterprise.tolerances',
    piece: 'ties',
    name: 'tolerances',
    behind: 'enterprise.cases',
    about: About.company,
    opens: _tolerances,
  ),
  EnterpriseModule(
    'enterprise.money',
    piece: 'ties',
    name: 'money',
    behind: 'enterprise.treasury',
    about: About.company,
    opens: _money,
  ),
  EnterpriseModule(
    'enterprise.money.way',
    piece: 'ties',
    name: 'way',
    behind: 'enterprise.money',
    about: About.company,
    opens: _way,
  ),
];

Widget _cases(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CasesScreen(auth: auth, filters: filters, start: at);

Widget _case(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CaseScreen(numberIn(at, 'case') ?? 0, auth: auth, filters: filters);

Widget _tolerances(AuthController auth, FiltersController filters, Map<String, String> at) =>
    TolerancesScreen(auth: auth, filters: filters);

Widget _money(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MoneyScreen(auth: auth, filters: filters, number: at['number'] ?? '');

Widget _way(AuthController auth, FiltersController filters, Map<String, String> at) => WayScreen(
  kind: at['kind'] ?? '',
  origin: at['origin'] ?? '',
  number: at['key'] ?? '',
  auth: auth,
  filters: filters,
);
