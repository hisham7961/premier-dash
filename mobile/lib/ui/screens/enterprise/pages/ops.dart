/// What is agreed on how work runs in a company, and what somebody thinks is behind something.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../ops/processes_screen.dart';

const opsPages = [
  EnterpriseModule(
    'enterprise.processes',
    piece: 'ops',
    name: 'processes',
    behind: 'enterprise.excellence',
    about: About.company,
    opens: _processes,
  ),
];

Widget _processes(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ProcessesScreen(auth: auth, filters: filters, start: at);
