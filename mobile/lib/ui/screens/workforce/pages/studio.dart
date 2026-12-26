/// Preparing employees: the studio, taking somebody in, a version in its steps, and the templates of an office.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../studio/compare_screen.dart';
import '../studio/new_employee_screen.dart';
import '../studio/preview_screen.dart';
import '../studio/studio_screen.dart';
import '../studio/templates_screen.dart';
import '../studio/version_screen.dart';
import '../workforce_modules.dart';

const studioPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.studio',
    piece: 'studio',
    name: 'studio',
    group: WorkforceGroup.workforce,
    opens: _studio,
  ),
  WorkforceModule(
    'workforce.studio.new',
    piece: 'studio',
    name: 'new',
    behind: 'workforce.studio',
    opens: _new,
  ),
  WorkforceModule(
    'workforce.studio.templates',
    piece: 'studio',
    name: 'templates',
    group: WorkforceGroup.workforce,
    opens: _templates,
  ),
  WorkforceModule(
    'workforce.studio.template',
    piece: 'studio',
    name: 'template',
    behind: 'workforce.studio.templates',
    opens: _template,
  ),
  WorkforceModule(
    'workforce.studio.version',
    piece: 'studio',
    name: 'version',
    behind: 'workforce.studio',
    opens: _version,
  ),
  WorkforceModule(
    'workforce.studio.preview',
    piece: 'studio',
    name: 'preview',
    behind: 'workforce.studio',
    opens: _preview,
  ),
  WorkforceModule(
    'workforce.studio.compare',
    piece: 'studio',
    name: 'compare',
    behind: 'workforce.studio',
    opens: _compare,
  ),
];

Widget _studio(AuthController auth, FiltersController filters, Map<String, String> at) =>
    StudioScreen(
      auth: auth,
      filters: filters,
      change: numberIn(at, 'change'),
      advice: at['advice'],
    );

Widget _new(AuthController auth, FiltersController filters, Map<String, String> at) =>
    NewEmployeeScreen(
      auth: auth,
      filters: filters,
      from: beginsWith(at['from'], whose: numberIn(at, 'for'), kind: at['kind']),
      advice: at['advice'],
      proposal: at['proposal'],
    );

Widget _templates(AuthController auth, FiltersController filters, Map<String, String> _) =>
    TemplatesScreen(auth: auth, filters: filters);

Widget _template(AuthController auth, FiltersController filters, Map<String, String> at) =>
    TemplateScreen(auth: auth, filters: filters, template: numberIn(at, 'template') ?? 0);

Widget _version(AuthController auth, FiltersController filters, Map<String, String> at) =>
    VersionScreen(
      auth: auth,
      filters: filters,
      version: numberIn(at, 'version') ?? 0,
      step: at['step'],
    );

Widget _preview(AuthController auth, FiltersController filters, Map<String, String> at) =>
    PreviewScreen(auth: auth, filters: filters, version: numberIn(at, 'version') ?? 0);

Widget _compare(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CompareScreen(auth: auth, filters: filters, version: numberIn(at, 'version') ?? 0);
