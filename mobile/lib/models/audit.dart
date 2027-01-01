/// Reading what the audit answers: the words written for this reader, each reason once, what became
/// of each check, and how the past stands beside the law of its own time.
library;

import 'dart:math' show max;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'json.dart';
import 'recovery.dart' show lengthOf;

typedef AuditRow = Map<String, dynamic>;

List<AuditRow> rowsOf(Object? raw) => [
  for (final row in listOf(raw).whereType<Map<dynamic, dynamic>>()) row.cast<String, dynamic>(),
];

int countOf(Object? raw) => (raw as num?)?.toInt() ?? 0;

/// `title` and `title_ar` stand side by side in every answer: the one written for this reader, or
/// the other where there is none.
String? wordsOf(Strings strings, AuditRow row, String key) {
  final english = '${row[key] ?? ''}';
  final arabic = '${row['${key}_ar'] ?? ''}';
  final (first, second) = strings.isArabic ? (arabic, english) : (english, arabic);

  return first.isNotEmpty ? first : (second.isNotEmpty ? second : null);
}

/// What became of each check over one stretch of the books, kept apart: finding nothing, having
/// nothing to look at, and not being able to look are three different answers.
class Outcomes {
  const Outcomes(this.checks);

  final List<AuditRow> checks;

  List<AuditRow> _in(String state) => [
    for (final check in checks)
      if (check['state'] == state) check,
  ];

  static bool _hadNothing(AuditRow check) => check['code'] == 'nothing_to_examine';

  List<AuditRow> get found => _in('found');
  List<AuditRow> get clean => _in('clean');
  List<AuditRow> get nothingOfTheKind => _in('not_checked').where(_hadNothing).toList();
  List<AuditRow> get notMade => [
    for (final check in _in('not_checked'))
      if (!_hadNothing(check)) check,
  ];
  List<AuditRow> get notReached => _in('not_attempted');

  /// How many of the checks looked at these books, whatever they found there.
  int get made => found.length + clean.length;
}

/// Things that share a reason, under it once. The reason most of them share comes first.
class ReasonGroup {
  ReasonGroup(this.reason);

  final String reason;
  final List<AuditRow> rows = [];

  static List<ReasonGroup> of(Strings strings, List<AuditRow> rows) {
    final groups = <String, ReasonGroup>{};

    for (final row in rows) {
      final reason = wordsOf(strings, row, 'reason') ?? '';
      groups.putIfAbsent(reason, () => ReasonGroup(reason)).rows.add(row);
    }

    return groups.values.toList()..sort((a, b) => b.rows.length.compareTo(a.rows.length));
  }
}

const _severities = ['urgent', 'notable', 'informational'];

/// The most urgent first, and among those the one that names the most records.
List<AuditRow> worstFirst(List<AuditRow> checks, int Function(AuditRow check) records) =>
    [...checks]..sort((a, b) {
      final urgency = _severities
          .indexOf('${a['severity']}')
          .compareTo(_severities.indexOf('${b['severity']}'));

      return urgency != 0 ? urgency : records(b).compareTo(records(a));
    });

/// What several rows all say, to be said once over them. Null where they differ, or there is only one.
String? saidByAll(List<AuditRow> rows, String? Function(AuditRow row) said) {
  final words = rows.length > 1 ? said(rows.first) : null;

  return words != null && rows.every((row) => said(row) == words) ? words : null;
}

/// What the books call the record: a month in words, and nothing where a finding is about none.
String? recordName(Formats formats, AuditRow row) {
  final reference = '${row['reference'] ?? ''}';
  if (reference.isEmpty) return null;

  return row['kind'] == 'month' ? monthLabel(formats, reference) : reference;
}

/// What every one of these records says of itself, to be said once over them: null where they
/// differ, or where one of them has no name and is told from the others by what it says.
String? noteOfAll(Strings strings, Formats formats, List<AuditRow> rows) =>
    rows.every((row) => recordName(formats, row) != null)
    ? saidByAll(rows, (row) => wordsOf(strings, row, 'note'))
    : null;

/// What three in four of these records or more say of themselves, to be said once over them while the others keep their own words: null
/// where the list is short, or where one of them says nothing, for it would be read as saying the same.
String? noteOfMost(Strings strings, Formats formats, List<AuditRow> rows) {
  final said = [
    for (final row in rows)
      if (recordName(formats, row) != null) wordsOf(strings, row, 'note'),
  ];
  if (said.length < 4 || said.contains(null)) return null;
  final times = <String, int>{};
  for (final words in said.nonNulls) {
    times.update(words, (n) => n + 1, ifAbsent: () => 1);
  }
  final most = times.entries.reduce((one, other) => other.value > one.value ? other : one);

  return most.value * 4 >= said.length * 3 ? most.key : null;
}

/// A stretch no record is held for: every check says so of itself, and there is one thing to tell.
bool holdsNothing(AuditRow stretch) {
  final checks = rowsOf(stretch['checks']);

  return checks.isNotEmpty &&
      checks.every(
        (check) => check['state'] == 'not_checked' && check['code'] == 'outside_coverage',
      );
}

/// How many periods could not be compared, or that none could, where there is anything to say.
String? notComparedLine(Strings strings, AuditRow counts) {
  final missed = countOf(counts['not_checked']);
  if (missed == 0) return null;
  final none = countOf(counts['examined']) == 0 && missed == countOf(counts['total']);

  return strings.plural('legal.audit.law.${none ? 'noneCompared' : 'someNotCompared'}', missed);
}

/// `2024` for a whole year, and the days themselves for part of one.
String stretchLabel(Formats formats, AuditRow stretch) {
  final from = '${stretch['from']}';
  final to = '${stretch['to']}';
  final year = from.split('-').first;

  return from == '$year-01-01' && to == '$year-12-31' ? year : formats.range(from, to) ?? year;
}

/// `2024-Q3`, `2024-03` or `2024`, as a person writes it.
String periodLabel(Strings strings, Formats formats, String key) {
  final [year, ...rest] = key.split('-');
  final part = rest.firstOrNull;

  if (part == null) return year;
  if (part.startsWith('Q')) {
    return strings('legal.tax.periodQuarter', {'quarter': part.substring(1), 'year': year});
  }

  return monthLabel(formats, key);
}

/// `2026-03` as "March 2026".
String monthLabel(Formats formats, String key) => formats.bucket('$key-01', 'month');

/// What the past can be compared for, in the order somebody is asked.
const comparedSubjects = ['sales_tax', 'purchase_tax', 'withholding_tax', 'profit_tax', 'duties'];

/// How long a period of one may be. Nothing to choose where there is one length only.
List<String> lengthsFor(String subject) => switch (subject) {
  'profit_tax' || 'duties' => const [],
  _ => const ['month', 'quarter', 'year'],
};

/// The tax on sales goes forward while somebody looks at it. The server carries the others by itself.
bool goesOnAlone(String subject) => subject != 'sales_tax';

/// What the periods of one comparison are called.
///
/// The key of a company's own financial year names no days, and two companies begin theirs on
/// different ones, so such a year is called by its first and last day.
String Function(String key) periodNames(Strings strings, Formats formats, AuditRow run) {
  final own = {
    if (run['period_frequency'] == 'financial_year')
      for (final year in rowsOf(run['periods']))
        '${year['key']}': stretchLabel(formats, {'from': year['start'], 'to': year['end']}),
  };

  return (key) => own[key] ?? periodLabel(strings, formats, key);
}

/// The days a duty was about: a month, a quarter or a year by its name where they are a whole one.
String daysLabel(Strings strings, Formats formats, String from, String to) {
  final first = DateTime.parse('${from}T00:00:00Z');
  final next = DateTime.parse('${to}T00:00:00Z').add(const Duration(days: 1));
  final months = first.day == 1 && next.day == 1
      ? (next.year - first.year) * 12 + next.month - first.month
      : null;

  return switch (months) {
    1 => monthLabel(formats, from.substring(0, 7)),
    3 when first.month % 3 == 1 => periodLabel(
      strings,
      formats,
      '${first.year}-Q${(first.month + 2) ~/ 3}',
    ),
    _ => stretchLabel(formats, {'from': from, 'to': to}),
  };
}

/// How a duty of a past year can stand, what wants a look first.
const dutyStands = [
  'nothing_on_record',
  'not_met',
  'after_its_day',
  'not_settled',
  'on_record',
  'not_due_yet',
  'excused',
  'not_reached',
];

/// How many duties stand how, over every year of a comparison.
Map<String, int> standingOf(AuditRow run) {
  final total = <String, int>{};

  for (final year in rowsOf(run['periods'])) {
    for (final MapEntry(:key, :value) in mapOf(mapOf(year['compared'])['counts']).entries) {
      total[key] = (total[key] ?? 0) + countOf(value);
    }
  }

  return total;
}

/// Every tax of every period, each beside the key of its period.
///
/// A period that was not compared gives its reason where it is listed. What another of its lines
/// lacks is told of the line.
List<AuditRow> taxesOf(AuditRow run) => [
  for (final period in rowsOf(run['periods']))
    for (final line in rowsOf(mapOf(period['compared'])['taxes']))
      if (period['state'] == 'examined' || mapOf(line['reason'])['en'] != period['reason'])
        {...line, 'period': period['key']},
];

/// How a tax stood that no finding is about: what it agrees with, or why that could not be told.
/// Null for one that a finding is about.
String? restOf(Strings strings, AuditRow line) {
  final reason = mapOf(line['reason']);
  if (reason.isNotEmpty) return '${reason[strings.isArabic ? 'ar' : 'en'] ?? ''}';
  if (line['stands'] != 'on_record' && line['stands'] != 'no_tax_came_out') return null;

  // A comparison of an earlier version says the same of a tax on record beside nothing.
  return line['beside'] == null
      ? strings('legal.audit.law.nothingAsked')
      : strings('legal.audit.law.beside.${line['beside']}');
}

/// How long the work has taken and, while it goes on, about how long it still needs.
List<String> timeLines(Strings strings, AuditRow run) {
  final time = mapOf(run['time']);
  final spent = countOf(time['spent_seconds']);
  final worked = spent < 60
      ? strings('legal.audit.law.time.short')
      : lengthOf(strings, (spent / 60).round());

  return run['state'] == 'open'
      ? [
          strings('legal.audit.law.time.spent', {'time': worked}),
          if (time['left_seconds'] case final num left)
            strings('legal.audit.law.time.left', {
              'time': lengthOf(strings, max(1, (left / 60).ceil())),
            }),
        ]
      : [
          strings('legal.audit.law.time.took', {'time': worked}),
        ];
}

/// The months a finding is about, each unbroken run of three or more by its first and last.
String monthsLabel(Strings strings, Formats formats, List<String> months) {
  final runs = <List<String>>[];

  for (final month in months) {
    if (runs.isNotEmpty && _after(runs.last.last) == month) {
      runs.last.add(month);
    } else {
      runs.add([month]);
    }
  }

  return formats.list([
    for (final run in runs)
      if (run.length < 3)
        for (final month in run) monthLabel(formats, month)
      else
        strings('legal.audit.finding.span', {
          'from': monthLabel(formats, run.first),
          'to': monthLabel(formats, run.last),
        }),
  ]);
}

String _after(String month) {
  final [year, number] = [for (final part in month.split('-')) int.parse(part)];

  return DateTime.utc(year, number + 1).toIso8601String().substring(0, 7);
}
