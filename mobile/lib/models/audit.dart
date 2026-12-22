/// Reading what the audit answers: the words written for this reader, each reason once, and what
/// became of each check.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'json.dart';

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
