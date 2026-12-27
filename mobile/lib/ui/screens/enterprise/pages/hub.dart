/// What happened at the sources and what came of it, what follows of each kind, and what providers tell.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../hub/event_screen.dart';
import '../hub/events_screen.dart';
import '../hub/follows_screen.dart';
import '../hub/messages_screen.dart';

const hubPages = [
  EnterpriseModule(
    'enterprise.events',
    piece: 'hub',
    name: 'events',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _events,
  ),
  EnterpriseModule(
    'enterprise.event',
    piece: 'hub',
    name: 'event',
    behind: 'enterprise.events',
    about: About.company,
    opens: _event,
  ),
  EnterpriseModule(
    'enterprise.follows',
    piece: 'hub',
    name: 'follows',
    behind: 'enterprise.events',
    about: About.company,
    opens: _follows,
  ),
  EnterpriseModule(
    'enterprise.messages',
    piece: 'hub',
    name: 'messages',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _messages,
  ),
];

Widget _events(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EventsScreen(auth: auth, filters: filters, start: at);

Widget _event(AuthController auth, FiltersController filters, Map<String, String> at) =>
    EventScreen(numberIn(at, 'event') ?? 0, auth: auth, filters: filters);

Widget _follows(AuthController auth, FiltersController filters, Map<String, String> at) =>
    FollowsScreen(auth: auth, filters: filters);

Widget _messages(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MessagesScreen(auth: auth, filters: filters, start: at);
