/// What of the running wants a look, in the order of what holds up most, and what is tried again and when. Nothing is
/// measured here: every sentence stands on a mark of the server.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/moments.dart';
import 'ops_words.dart';

/// Something that stands still: what, since when where that is known, what a person can do, and where.
typedef Standstill = ({String says, Object? since, String does, String? to});

/// Something that rests and is tried again: what, and when next.
typedef Rest = ({String says, String does});

/// That the clock of the server has stopped looking. Null while it looks.
String? clockStands(BuildContext context, Json clock) => clock['late'] != true
    ? null
    : switch (clock['last']) {
        null => opsSay(Strings.of(context), 'health.look.never'),
        final last => opsSay(Strings.of(context), 'health.look.late', {
          'when': momentOf(context, last),
        }),
      };

/// Whether the AI models answer, in a sentence.
String modelSays(Strings strings, Json models) => switch (models['state']) {
  'failing' => strings.plural(
    'workforce.ops.tower.model.failing',
    (models['failures'] as num? ?? 0).toInt(),
  ),
  final String state when const {'closed', 'open', 'off'}.contains(state) => opsSay(
    strings,
    'tower.model.$state',
  ),
  _ => opsSay(strings, 'tower.model.unknown'),
};

/// So long: seconds up to two minutes, and minutes after that.
String soLong(Strings strings, num seconds) => seconds.round() == 0
    ? opsSay(strings, 'health.underASecond')
    : seconds < 120
    ? strings.plural('workforce.ops.health.seconds', seconds.round())
    : strings.plural('workforce.ops.health.minutes', (seconds / 60).round());

/// What a use of a skill takes. Null where it was not measured.
String? tookSo(BuildContext context, Object? ms) => switch (ms) {
  final num ms when ms < 1000 => opsSay(Strings.of(context), 'health.ms', {
    'n': isolated(formatsOf(context).count(ms)),
  }),
  final num ms => soLong(Strings.of(context), ms / 1000),
  _ => null,
};

String skillCalled(Strings strings, Object? names) => switch (saidIn(strings, names)) {
  final name? when name.isNotEmpty => isolated(name),
  _ => opsSay(strings, 'health.otherTool'),
};

/// What stands still.
List<Standstill> standsStill(BuildContext context, Json now) {
  final strings = Strings.of(context);
  String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'health.$key', args);
  String does(String key) => opsPhone(strings, 'health.do.$key');
  int many(String group, String key) => (mapOf(now[group])[key] as num? ?? 0).toInt();
  final late = [
    for (final look in rowsOf(now['looks']))
      if (look['late'] == true) look,
  ];
  final last = [for (final look in late) ?look['last'] as String?]..sort();
  final alarms = rowsOf(now['alarms']);

  return [
    if (late.isNotEmpty)
      (
        says: clockStands(context, {'late': true, 'last': last.firstOrNull})!,
        since: last.firstOrNull,
        does: does('looks'),
        to: null,
      ),
    if (mapOf(now['queue'])['why'] != null)
      (says: t('queue'), since: null, does: does('queue'), to: null),
    if (many('runs', 'without_a_worker') case final lost when lost > 0)
      (
        says: strings.plural('workforce.ops.health.without', lost),
        since: null,
        does: does('without'),
        to: null,
      ),
    for (final alarm in alarms)
      (
        says: saidIn(strings, alarm['words']) ?? '',
        since: alarm['since'],
        does: alarm['of'] == null ? '' : does('employee'),
        to: alarm['of'] == null ? null : '/workforce/employees/${alarm['of']}',
      ),
    // Where the office has said it as an alarm already, it is not told twice.
    if (mapOf(now['models'])['state'] == 'open' && !alarms.any((one) => one['key'] == 'models'))
      (says: t('model'), since: null, does: does('models'), to: null),
    if (many('schedules', 'missed') case final missed when missed > 0)
      (
        says: strings.plural('workforce.ops.health.missed', missed),
        since: null,
        // Over all offices there is no list: no company is named there.
        does: now['offices'] == null ? does('missed') : '',
        to: now['offices'] == null ? listOfCount('schedules.missed') : null,
      ),
  ];
}

/// What rests after it failed, and when it is tried again.
List<Rest> restsNow(BuildContext context, Json now) {
  final strings = Strings.of(context);
  final models = mapOf(now['models']);

  return [
    if (models['state'] == 'open')
      (
        says: switch (models['opens_in']) {
          final num seconds when seconds > 0 => opsPhone(strings, 'health.modelsRest', {
            'time': soLong(strings, seconds),
          }),
          _ => opsPhone(strings, 'health.modelsNext'),
        },
        does: '',
      ),
    for (final skill in rowsOf(now['left_in_peace']))
      (
        says: opsSay(strings, 'health.resting', {
          'name': skillCalled(strings, skill['names']),
          'when': momentOf(context, skill['until']),
        }),
        does: opsPhone(strings, 'health.do.rests'),
      ),
  ];
}
