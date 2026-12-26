/// Which things are one: the questions that wait for a person, one of them, and what one thing is made of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../links/match_screen.dart';
import '../links/matches_screen.dart';
import '../links/thing_screen.dart';

const linksPages = [
  EnterpriseModule(
    'enterprise.matches',
    piece: 'links',
    name: 'matches',
    group: EnterpriseGroup.inside,
    about: About.company,
    opens: _matches,
  ),
  EnterpriseModule(
    'enterprise.match',
    piece: 'links',
    name: 'match',
    behind: 'enterprise.matches',
    about: About.company,
    opens: _match,
  ),
  EnterpriseModule(
    'enterprise.thing',
    piece: 'links',
    name: 'thing',
    behind: 'enterprise.matches',
    about: About.company,
    opens: _thing,
  ),
];

Widget _matches(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MatchesScreen(auth: auth, filters: filters, start: at);

Widget _match(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MatchScreen(numberIn(at, 'match') ?? 0, auth: auth, filters: filters);

Widget _thing(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ThingScreen(numberIn(at, 'thing') ?? 0, auth: auth, filters: filters);
