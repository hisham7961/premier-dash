/// What the tower, the day, the schedules and the health read out of the answers of the server: which numbers
/// stand under which question, how a rhythm is said in words, and by which clock a time is told.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/last_answers.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/moments.dart';
import '../quality/quality_words.dart' show saidIn;

export '../quality/quality_words.dart' show saidIn;

String opsSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.ops.$key', args);

/// What only this app says.
String opsPhone(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.phone.ops.$key', args);

/// Opens an address of this app, or null where it is not the reader's or not here.
typedef Tap = VoidCallback? Function(String? link);

/// The list a number of the tower opens, by the same query.
String listOfCount(String count) => '/workforce/tower/$count';

// ─── The numbers of the tower ───

/// What needs somebody, that first which this reader alone can answer and then what holds up most.
const needsSomebody = [
  'approvals.for_you',
  'quality.for_you',
  'work.stuck',
  'work.late',
  'work.failed_today',
  'projects.stuck',
  'projects.late',
  'projects.to_decide',
  'schedules.stopped',
  'schedules.missed',
  'schedules.due_and_waiting',
  'schedules.proposed',
  'work.needs_answer',
  'work.needs_approval',
  'work.at_risk',
  'quality.waiting_long',
];

/// Two of these are part of what is stuck: their number is told, and their rows are there already.
const _toldWith = {'work.needs_answer': 'work.stuck', 'work.needs_approval': 'work.stuck'};

/// How the house runs, group by group. The first of a group is told also where it is nought.
const howItRuns = {
  'work': ['open', 'running', 'queued', 'waiting', 'in_review', 'critical', 'high'],
  'employees': ['at_work', 'busy', 'free', 'suspended', 'being_prepared'],
  'projects': ['open'],
  'schedules': ['today', 'paused'],
  'quality': ['waiting', 'given_today', 'sent_back_today'],
};

/// A number of the tower. Null where nobody counted it, which is no nought.
int? countIn(Json counts, String key) {
  final [group, name] = key.split('.');

  return (mapOf(counts[group])[name] as num?)?.toInt();
}

/// Those of [needsSomebody] that are not nought.
List<String> needsNow(Json counts) => [
  for (final key in needsSomebody)
    if ((countIn(counts, key) ?? 0) > 0) key,
];

/// Whether a number of [needsSomebody] says that something is wrong, and not only that a word of somebody is waited for.
bool isWrong(String key) => !const {
  'approvals.for_you',
  'quality.for_you',
  'projects.to_decide',
  'schedules.proposed',
  'work.needs_answer',
  'work.needs_approval',
}.contains(key);

/// Those whose first rows are read out beside the numbers.
List<String> readOut(List<String> needs) => [
  for (final key in needs)
    if (!needs.contains(_toldWith[key])) key,
].take(8).toList();

/// Numbers whose words are a thing that is counted, and bend with it.
const _bends = {
  'work.needs_answer',
  'work.needs_approval',
  'projects.stuck',
  'projects.to_decide',
  'projects.late',
  'schedules.missed',
  'schedules.due_and_waiting',
  'schedules.proposed',
  'schedules.stopped',
  'quality.for_you',
  'quality.waiting_long',
  'approvals.for_you',
};

/// What a number counts, beside the number itself.
String countWords(Strings strings, String key, int count) => _bends.contains(key)
    ? strings.plural('workforce.ops.counts.said.$key', count)
    : opsSay(strings, 'counts.$key');

/// The same as the name of a list or of a line, where it begins with it.
String countName(Strings strings, String key) => asALine(opsSay(strings, 'counts.$key'));

/// Whether this app has words for a number, which a link may name.
bool isACount(Strings strings, String key) => strings.or('workforce.ops.how.$key', '').isNotEmpty;

String asALine(String words) =>
    words.replaceFirstMapped(RegExp('^[a-z]'), (first) => first[0]!.toUpperCase());

// ─── Moments ───

/// A time by the clock of the place, as the server wrote it beside the moment. One that carries none is told by
/// the clock of the business.
String thereOf(BuildContext context, Object? there, [Object? at]) => momentOf(context, at, there);

/// The hour alone, `08:00`.
String hourThere(BuildContext context, Json time) => switch (time['there']) {
  final String wall when wall.length >= 16 => isolated(wall.substring(11, 16)),
  _ => isolated(formatsOf(context).time(time['at'] as String?)),
};

/// How long something has been so, from one moment of the server to another and never by the clock of the phone.
String? ageOf(Strings strings, Object? since, Object? asOf) {
  final (from, to) = (DateTime.tryParse('${since ?? ''}'), DateTime.tryParse('${asOf ?? ''}'));
  if (from == null || to == null) return null;
  final (unit, amount) = Formats.age(to.difference(from).inSeconds.clamp(0, 1 << 40));

  return unit == 'second'
      ? opsPhone(strings, 'justNow')
      : strings.plural('workforce.phone.ops.${unit}s', amount);
}

/// Since when, and how long that is. After other words where [isAfter].
String? sinceSaid(BuildContext context, Object? since, Object? asOf, {bool isAfter = false}) =>
    switch (ageOf(Strings.of(context), since, asOf)) {
      final age? => opsPhone(Strings.of(context), 'since', {
        'age': isAfter ? age : asALine(age),
        'when': formatsOf(context)
            .momentInList(since as String?, isAged: _isOfTheYear(since, asOf)),
      }),
      null => null,
    };

/// Less than ten months from one moment to the other, so that no month stands for two of them.
bool _isOfTheYear(Object? since, Object? asOf) =>
    switch ((DateTime.tryParse('${since ?? ''}'), DateTime.tryParse('${asOf ?? ''}'))) {
      (final from?, final to?) => to.difference(from).inDays < 300,
      _ => false,
    };

/// `Friday, 25 December 2026`, a day of the office whichever clock this phone keeps.
String longDay(Strings strings, String day) {
  final on = DateTime.tryParse('${day}T00:00:00Z');
  if (on == null) return isolated(day);
  final formats = Formats(strings.isArabic ? 'ar' : 'en');

  return '${opsSay(strings, 'every.names.${on.weekday}')}${strings.isArabic ? '،' : ','} '
      '${isolated(formats.date(day))}';
}

/// The month of a day by its name alone, under days that say their number.
String monthOf(BuildContext context, String day) =>
    formatsOf(context).dateShort(day).replaceAll(RegExp(r'[\s\d٠-٩]'), '');

/// A day before or after another.
String dayFrom(String day, int by) =>
    isoDayOf(DateTime.parse('${day}T00:00:00Z').add(Duration(days: by)));

String isoDayOf(DateTime day) => day.toIso8601String().substring(0, 10);

// ─── A schedule ───

/// The clock of the office as people call it: Kuwait Time.
String clockName(Strings strings, Object? clock) =>
    isolated(inLanguage(strings, mapOf(clock)['name'], mapOf(clock)['name_ar']) ?? '');

/// On which days: every Sunday, on day 5 of every month.
String daysSaid(Strings strings, Json one) => one['every'] == 'week'
    ? opsSay(strings, 'every.on.${one['on_day']}')
    : opsSay(strings, 'every.${one['every']}', {'day': isolated('${one['on_day']}')});

/// Every Sunday at 08:00, Kuwait Time, Layla prepares “The week” for Finance.
String rhythmSaid(Strings strings, Json one) {
  final (key, words) = rhythmTold(strings, one);

  return opsSay(strings, key, words);
}

/// Which sentence says a schedule, and the words that stand in it.
(String, Map<String, Object?>) rhythmTold(Strings strings, Json one) {
  String? called(Object? who, [String key = 'name']) =>
      switch (inLanguage(strings, mapOf(who)[key], mapOf(who)['${key}_ar'])) {
        final name? when name.isNotEmpty => isolated(name),
        _ => null,
      };
  final department = called(one['who'], 'department');
  final words = {
    'days': daysSaid(strings, one),
    'at': isolated('${one['at']}'),
    'clock': clockName(strings, one['clock']),
    'work': isolated(saidIn(strings, one['work'] ?? one['names']) ?? ''),
    'who': called(one['who']) ?? '',
    'department': department ?? '',
  };
  if (one['does'] == 'day_end') {
    return (
      'sentence.day_end',
      {...words, 'who': called(one['for']) ?? opsSay(strings, 'sentence.whoever')},
    );
  }
  final hasSomebody = mapOrNull(one['who']) != null;

  return (
    'sentence.${!hasSomebody
        ? 'nobody'
        : one['does'] == 'project'
        ? 'project'
        : department == null
        ? 'workOfNone'
        : 'work'}',
    words,
  );
}

String scheduleCalled(Strings strings, Json one) => isolated(saidIn(strings, one['names']) ?? '');

/// How it stands: a pause lies over what is on, and is said in its place.
String standsAs(Json one) => mapOrNull(one['paused']) != null ? 'paused' : '${one['state']}';

/// What stopped it or holds it, in a sentence of the server or in the words of whoever paused it.
String? heldBy(Strings strings, Json one) => switch (mapOrNull(one['paused'])) {
  final paused? => switch ('${paused['why'] ?? ''}'.trim()) {
    '' => null,
    final words => isolated(words),
  },
  null => saidIn(strings, one['state_why'] ?? one['waits']),
};

/// Those whose last time was missed and that are to come again.
bool isMissed(Json one) => standsAs(one) == 'on' && mapOf(one['last'])['came_to'] == 'missed';

/// What of these has come and was not begun, and what comes nearest. A minute or two is left to the clock of the server.
({List<Json> due, Json? next}) comingOf(List<Json> schedules, {DateTime? now}) {
  final until = (now ?? LastAnswers.now()).subtract(const Duration(minutes: 2));
  DateTime? at(Json one) =>
      '${one['next_there'] ?? ''}'.length < 16 ? null : DateTime.tryParse('${one['next_at']}');
  final all = [
    for (final one in schedules)
      if (at(one) != null) one,
  ]..sort((one, other) => at(one)!.compareTo(at(other)!));
  bool isDue(Json one) => at(one)!.isBefore(until);

  return (due: [...all.where(isDue)], next: all.where((one) => !isDue(one)).firstOrNull);
}

/// The day it is where the office is.
String todayThere(BuildContext context) =>
    isoDayOf(OfficeTime.of(context).there(LastAnswers.now()));
