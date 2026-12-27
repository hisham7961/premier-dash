/// Budgets in versions: which there are, and one with all that stood before it. What came of them is told by the server.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../plan/budget_screen.dart';
import '../plan/budgets_of_company_screen.dart';

const planPages = [
  EnterpriseModule(
    'enterprise.budgets',
    piece: 'plan',
    name: 'budgets',
    behind: 'enterprise.treasury',
    about: About.company,
    opens: _budgets,
  ),
  EnterpriseModule(
    'enterprise.budget',
    piece: 'plan',
    name: 'budget',
    behind: 'enterprise.budgets',
    about: About.company,
    opens: _budget,
  ),
];

Widget _budgets(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BudgetsOfCompanyScreen(auth: auth, filters: filters);

Widget _budget(AuthController auth, FiltersController filters, Map<String, String> at) =>
    BudgetScreen(numberIn(at, 'version') ?? 0, auth: auth, filters: filters);
