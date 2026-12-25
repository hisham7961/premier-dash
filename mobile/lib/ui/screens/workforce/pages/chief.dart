/// The pages of `chief`, as the web lists them in `lib/workforce/pages/chief.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../plan/ask_screen.dart';
import '../plan/project_screen.dart';
import '../plan/projects_screen.dart';
import '../workforce_modules.dart';

const chiefPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.ask',
    piece: 'chief',
    name: 'ask',
    group: WorkforceGroup.operations,
    opens: _ask,
  ),
  WorkforceModule(
    'workforce.projects',
    piece: 'chief',
    name: 'projects',
    group: WorkforceGroup.operations,
    opens: _projects,
  ),
  WorkforceModule(
    'workforce.projects.item',
    piece: 'chief',
    name: 'project',
    behind: 'workforce.projects',
    opens: _project,
  ),
];

Widget _ask(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AskScreen(auth: auth, filters: filters);

Widget _projects(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ProjectsScreen(auth: auth, filters: filters, start: at);

Widget _project(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ProjectScreen(numberIn(at, 'project') ?? 0, auth: auth, filters: filters);
