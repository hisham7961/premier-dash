/// The dates of the compliance calendar, laid out by month and by day.
///
/// A date here is a day on a calendar and never an instant, so nothing moves with the phone's clock.
library;

import 'package:intl/intl.dart';

import 'json.dart';
import 'papers.dart';

/// One day and all that falls on it.
typedef DayHeld = ({String on, List<Json> holidays, List<Json> entries});

/// What falls on each day, under its month, a day once however much falls on it.
List<({String month, List<DayHeld> days})> byMonth(
  List<Json> entries, [
  List<Json> holidays = const [],
]) {
  final days = <String, DayHeld>{};
  DayHeld day(Object? on) => days.putIfAbsent('$on', () => (on: '$on', holidays: [], entries: []));

  for (final holiday in holidays) {
    day(holiday['on']).holidays.add(holiday);
  }
  for (final entry in entries) {
    day(entry['on']).entries.add(entry);
  }

  final months = <String, List<DayHeld>>{};
  for (final on in days.keys.toList()..sort()) {
    (months[on.substring(0, 7)] ??= []).add(days[on]!);
  }

  return [
    for (final MapEntry(key: month, value: held) in months.entries) (month: month, days: held),
  ];
}

/// The day so many days after another.
String daysFrom(String on, int days) =>
    DateTime.parse('${on}T00:00:00Z').add(Duration(days: days)).toIso8601String().substring(0, 10);

/// The name of a weekday, 1 for Monday to 7 for Sunday, as the server numbers them.
String weekdayName(int day, String locale) =>
    DateFormat('EEEE', locale).format(DateTime.utc(2024, 1, day));

/// The weekday a date falls on, by name.
String weekdayOf(String on, String locale, {bool short = false}) =>
    DateFormat(short ? 'EEE' : 'EEEE', locale).format(DateTime.parse('${on}T00:00:00Z'));

/// What makes one date uncertain: what it rests on, and a day off that may still move it.
List<Json> _doubts(Json entry) {
  final because = mapOf(entry['because']);
  final dayOff = mapOf(entry['day_off']);

  return [
    if (because.isNotEmpty) because,
    if (dayOff['code'] == 'may_move' && because['code'] != 'it_may_move_off_a_day_off') dayOff,
  ];
}

/// Each reason a date is not certain, once, with how many dates it stands for.
List<({Json words, int count})> whyNotCertain(List<Json> entries) {
  final reasons = <Object?, ({Json words, int count})>{};
  for (final entry in entries) {
    if (mapOf(entry['standing'])['code'] != 'uncertain') continue;
    for (final why in _doubts(entry)) {
      reasons.update(
        why['code'],
        (held) => (words: held.words, count: held.count + 1),
        ifAbsent: () => (words: why, count: 1),
      );
    }
  }

  return reasons.values.toList()..sort((a, b) => b.count.compareTo(a.count));
}

/// How many dates fall on a day off under a rule that does not say what follows from it.
int leftThere(List<Json> entries) =>
    entries.where((entry) => mapOf(entry['day_off'])['needs_a_look'] == true).length;

/// What is on record about the days nobody works, a line for each place.
List<({Json place, List<int>? weekend, List<({int year, bool? whole, List<Json> lacking})> years})>
byPlace(List<Json> workingDays) {
  final places =
      <
        int,
        ({
          Json place,
          List<int>? weekend,
          List<({int year, bool? whole, List<Json> lacking})> years,
        })
      >{};
  for (final one in workingDays) {
    final place = mapOf(one['jurisdiction']);
    places
        .putIfAbsent(
          idOf(place['id']),
          () => (
            place: place,
            weekend: one['weekend'] == null ? null : listOf(one['weekend']).map(idOf).toList(),
            years: [],
          ),
        )
        .years
        .add((
          year: idOf(one['year']),
          whole: one['is_complete'] as bool?,
          // The places above it whose list keeps the year open.
          lacking: [
            for (final other in rowsOf(one['not_whole']))
              if (idOf(other['id']) != idOf(place['id'])) other,
          ],
        ));
  }

  return places.values.toList();
}
