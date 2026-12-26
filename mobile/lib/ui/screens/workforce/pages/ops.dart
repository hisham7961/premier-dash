/// The pages of `ops`, as the web lists them in `lib/workforce/pages/ops.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../ops/count_screen.dart';
import '../ops/day_screen.dart';
import '../ops/health_screen.dart';
import '../ops/schedule_screen.dart';
import '../ops/schedules_screen.dart';
import '../ops/tower_screen.dart';
import '../workforce_modules.dart';

const opsPages = <WorkforceModule>[
  WorkforceModule(
    'workforce.tower',
    piece: 'ops',
    name: 'tower',
    group: WorkforceGroup.operations,
    opens: _tower,
  ),
  WorkforceModule(
    'workforce.tower.count',
    piece: 'ops',
    name: 'count',
    behind: 'workforce.tower',
    opens: _count,
  ),
  WorkforceModule(
    'workforce.day',
    piece: 'ops',
    name: 'day',
    behind: 'workforce.tower',
    opens: _day,
  ),
  WorkforceModule(
    'workforce.schedules',
    piece: 'ops',
    name: 'schedules',
    group: WorkforceGroup.operations,
    opens: _schedules,
  ),
  WorkforceModule(
    'workforce.schedules.item',
    piece: 'ops',
    name: 'schedule',
    behind: 'workforce.schedules',
    opens: _schedule,
  ),
  WorkforceModule(
    'workforce.health',
    piece: 'ops',
    name: 'health',
    group: WorkforceGroup.governance,
    opens: _health,
  ),
];

/// `?view=all` opens all offices of the reader beside each other.
Widget _tower(AuthController auth, FiltersController filters, Map<String, String> at) =>
    TowerScreen(auth: auth, filters: filters, isOfAll: at['view'] == 'all');

Widget _count(AuthController auth, FiltersController filters, Map<String, String> at) =>
    CountScreen(at['count'] ?? '', auth: auth, filters: filters);

/// `?on=2026-12-20` tells a day that is over.
Widget _day(AuthController auth, FiltersController filters, Map<String, String> at) =>
    DayScreen(auth: auth, filters: filters, on: at['on']);

/// `?show=coming` opens the days ahead, `?show=heard` the events.
Widget _schedules(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SchedulesScreen(auth: auth, filters: filters, start: at);

Widget _schedule(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ScheduleScreen(numberIn(at, 'schedule') ?? 0, auth: auth, filters: filters);

Widget _health(AuthController auth, FiltersController filters, Map<String, String> at) =>
    HealthScreen(auth: auth, filters: filters);
