/// Connectors written here, and one version of one. What is still written is written on the web.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../builder/connectors_screen.dart';
import '../builder/version_screen.dart';
import '../enterprise_modules.dart';

const builderPages = [
  EnterpriseModule(
    'enterprise.connectors',
    piece: 'builder',
    name: 'connectors',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _connectors,
  ),
  EnterpriseModule(
    'enterprise.connector.version',
    piece: 'builder',
    name: 'version',
    behind: 'enterprise.connectors',
    about: About.company,
    opens: _version,
  ),
];

Widget _connectors(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ConnectorsScreen(auth: auth, filters: filters);

Widget _version(AuthController auth, FiltersController filters, Map<String, String> at) =>
    VersionScreen(numberIn(at, 'version') ?? 0, auth: auth, filters: filters);
