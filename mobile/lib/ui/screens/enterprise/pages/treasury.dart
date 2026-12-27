/// The accounts of a company at its banks, and what a person says of the money there.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../treasury/accounts_screen.dart';

const treasuryPages = [
  EnterpriseModule(
    'enterprise.accounts',
    piece: 'treasury',
    name: 'accounts',
    behind: 'enterprise.treasury',
    about: About.company,
    opens: _accounts,
  ),
];

Widget _accounts(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AccountsScreen(auth: auth, filters: filters, start: at);
