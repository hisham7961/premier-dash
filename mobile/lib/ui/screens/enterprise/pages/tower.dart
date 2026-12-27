/// One matter with everybody who saw it, and the weights behind the scores.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../tower/alert_screen.dart';
import '../tower/weights_screen.dart';

const towerPages = [
  EnterpriseModule(
    'enterprise.alert',
    piece: 'tower',
    name: 'alert',
    behind: 'enterprise',
    about: About.company,
    opens: _alert,
  ),
  EnterpriseModule(
    'enterprise.weights',
    piece: 'tower',
    name: 'weights',
    behind: 'enterprise',
    about: About.company,
    opens: _weights,
  ),
];

Widget _alert(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AlertScreen(at['alert'] ?? '', auth: auth, filters: filters);

Widget _weights(AuthController auth, FiltersController filters, Map<String, String> at) =>
    WeightsScreen(auth: auth, filters: filters);
