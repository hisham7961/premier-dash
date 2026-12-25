/// What an office remembers, what one person wishes for themselves, and what every office may be told.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../memory/item_screen.dart';
import '../memory/memory_screen.dart';
import '../memory/preferences_screen.dart';
import '../memory/public_screen.dart';
import '../workforce_modules.dart';

const memoryPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.memory',
    piece: 'memory',
    name: 'memory',
    group: WorkforceGroup.learning,
    opens: _memory,
  ),
  WorkforceModule(
    'workforce.memoryItem',
    piece: 'memory',
    name: 'memoryItem',
    behind: 'workforce.memory',
    opens: _item,
  ),
  WorkforceModule(
    'workforce.preferences',
    piece: 'memory',
    name: 'preferences',
    behind: 'workforce.memory',
    whose: Whose.mine,
    opens: _preferences,
  ),
  WorkforceModule(
    'workforce.publicKnowledge',
    piece: 'memory',
    name: 'publicKnowledge',
    behind: 'workforce.memory',
    whose: Whose.center,
    opens: _public,
  ),
];

Widget _memory(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MemoryScreen(auth: auth, filters: filters, start: at);

Widget _item(AuthController auth, FiltersController filters, Map<String, String> at) =>
    MemoryItemScreen(auth: auth, filters: filters, item: numberIn(at, 'knowledge') ?? 0);

Widget _preferences(AuthController auth, FiltersController filters, Map<String, String> _) =>
    PreferencesScreen(auth: auth, filters: filters);

Widget _public(AuthController auth, FiltersController filters, Map<String, String> _) =>
    PublicKnowledgeScreen(auth: auth, filters: filters);
