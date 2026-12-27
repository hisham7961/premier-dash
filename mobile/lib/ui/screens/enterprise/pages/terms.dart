/// What contracts promise in numbers: every term of a company, and one beside the passage it rests on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../terms/agreement_screen.dart';
import '../terms/agreements_screen.dart';

const termsPages = [
  EnterpriseModule(
    'enterprise.agreements',
    piece: 'terms',
    name: 'agreements',
    behind: 'enterprise.supply',
    about: About.company,
    opens: _agreements,
  ),
  EnterpriseModule(
    'enterprise.agreement',
    piece: 'terms',
    name: 'agreement',
    behind: 'enterprise.agreements',
    about: About.company,
    opens: _agreement,
  ),
];

Widget _agreements(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AgreementsScreen(auth: auth, filters: filters);

Widget _agreement(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AgreementScreen(numberIn(at, 'term') ?? 0, auth: auth, filters: filters);
