/// The pages of `talk`, as the web lists them in `lib/workforce/pages/talk.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../talk/meeting_screen.dart';
import '../talk/meetings_screen.dart';
import '../talk/message_screen.dart';
import '../talk/messages_screen.dart';
import '../talk/my_assistant_screen.dart';
import '../workforce_modules.dart';

const talkPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.meetings',
    piece: 'talk',
    name: 'meetings',
    group: WorkforceGroup.headquarters,
    opens: _meetings,
  ),
  WorkforceModule(
    'workforce.meetings.one',
    piece: 'talk',
    name: 'meeting',
    behind: 'workforce.meetings',
    opens: _meeting,
  ),
  WorkforceModule(
    'workforce.assistant',
    piece: 'talk',
    name: 'assistant',
    group: WorkforceGroup.workforce,
    opens: _assistant,
  ),
  WorkforceModule(
    'workforce.messages',
    piece: 'talk',
    name: 'messages',
    group: WorkforceGroup.operations,
    opens: _messages,
  ),
  WorkforceModule(
    'workforce.messages.one',
    piece: 'talk',
    name: 'message',
    behind: 'workforce.messages',
    opens: _message,
  ),
];

Widget _meetings(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MeetingsScreen(auth: auth, filters: filters, start: at);

Widget _meeting(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MeetingScreen(numberIn(at, 'meeting') ?? 0, auth: auth, filters: filters);

Widget _assistant(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MyAssistantScreen(auth: auth, filters: filters);

/// `?to=d12` opens the form for a message to somebody, `?order=4` narrows the list to one piece of work.
Widget _messages(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MessagesScreen(auth: auth, filters: filters, start: at);

Widget _message(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MessageScreen(numberIn(at, 'message') ?? 0, auth: auth, filters: filters);
