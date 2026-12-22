/// What the page of one's own work says and offers, from what the server sends.
///
/// The rules are the web's (`resources/js/lib/legalWork.js`).
library;

import 'package:intl/intl.dart';

import '../l10n/strings.dart';
import 'dates.dart';
import 'json.dart';
import 'papers.dart';

/// What is late first, and what has no date last.
const dueStates = ['overdue', 'next_7_days', 'next_30_days', 'later', 'no_date'];

/// The groups that have something in them, in that order.
List<({Json words, List<Json> items})> byDue(List<Json> items) => [
  for (final code in dueStates)
    if ([
          for (final one in items)
            if (mapOf(one['due'])['code'] == code) one,
        ]
        case final held when held.isNotEmpty)
      (words: mapOf(held.first['due']), items: held),
];

/// What each thing a holder may say makes of the work.
const stepStates = {
  'start': 'in_progress',
  'resume': 'in_progress',
  'stop': 'blocked',
  'done': 'done',
};

/// What usually comes next, first. Work that ends with a decision elsewhere is not finished from a
/// list.
List<String> stepsFor(Json item) {
  if (mapOf(item['kind'])['code'] != 'task') return const [];

  final steps = switch (mapOf(item['state'])['code']) {
    'open' => const ['start', 'done'],
    'in_progress' => const ['done', 'stop'],
    'blocked' => const ['resume', 'done'],
    _ => const <String>[],
  };

  return [
    for (final step in steps)
      if (step != 'done' || item['closes_here'] == true) step,
  ];
}

// ─── Work that comes round ───

const byTheMonth = {'monthly', 'quarterly', 'annual'};

/// An hour of the day as a clock shows it, 0 to 23.
String clockTime(int hour) => '${'$hour'.padLeft(2, '0')}:00';

/// "January", or with a day "10 January". Neither belongs to a year.
String inTheYear(int month, int? day, String locale) {
  final name = DateFormat('MMMM', locale).format(DateTime.utc(2024, month));

  return day == null ? name : '$day $name';
}

/// A weekday as these number it: 0 for Sunday to 6 for Saturday.
String turnDay(int weekday, String locale) => weekdayName(weekday == 0 ? 7 : weekday, locale);

/// "Every Sunday at 09:00".
String turnOf(Strings strings, Json row) {
  final cadence = mapOf(row['cadence'])['code'];
  final locale = strings.locale.languageCode;
  final month = row['month'] == null ? 1 : idOf(row['month']);
  final day = row['day_of_month'] == null ? null : idOf(row['day_of_month']);

  return strings(
    cadence == 'quarterly'
        ? 'legal.inbox.recurring.turn.quarterly$month'
        : 'legal.inbox.recurring.turn.$cadence',
    {
      'at': clockTime(idOf(row['hour'] ?? 0)),
      if (cadence == 'weekly') 'day': turnDay(idOf(row['weekday'] ?? 0), locale) else 'day': ?day,
      if (cadence == 'annual') 'on': inTheYear(month, day, locale),
    },
  );
}
