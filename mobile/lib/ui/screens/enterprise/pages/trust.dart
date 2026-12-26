/// How far the data can be trusted: what contradicts or changed, one contradiction, and which source is believed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../trust/authority_screen.dart';
import '../trust/conflict_screen.dart';
import '../trust/questions_screen.dart';

const trustPages = [
  EnterpriseModule(
    'enterprise.questions',
    piece: 'trust',
    name: 'questions',
    group: EnterpriseGroup.inside,
    about: About.company,
    opens: _questions,
  ),
  EnterpriseModule(
    'enterprise.conflict',
    piece: 'trust',
    name: 'conflict',
    behind: 'enterprise.questions',
    about: About.company,
    opens: _conflict,
  ),
  EnterpriseModule(
    'enterprise.authority',
    piece: 'trust',
    name: 'authority',
    group: EnterpriseGroup.inside,
    about: About.company,
    opens: _authority,
  ),
];

Widget _questions(AuthController auth, FiltersController filters, Map<String, String> at) =>
    QuestionsScreen(auth: auth, filters: filters, start: at);

Widget _conflict(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ConflictScreen(numberIn(at, 'conflict') ?? 0, auth: auth, filters: filters);

Widget _authority(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AuthorityScreen(auth: auth, filters: filters);
