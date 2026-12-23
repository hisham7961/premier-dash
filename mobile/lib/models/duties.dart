/// What the pages about duties, dates and official texts say in words, from what the server sends.
///
/// The rules are the web's (`resources/js/lib/legalDuty.js`), so that a duty reads the same on both.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'json.dart' show mapOf;
import 'papers.dart';

/// Every status, in the order that asks for attention first.
const dutyStatuses = [
  'non_compliant',
  'at_risk',
  'under_review',
  'unknown',
  'pending',
  'compliant',
  'not_applicable',
];

/// `{en, ar}` as the server words it, in the reader's language, or null where it sent none.
String? saidOf(Strings strings, Object? words) =>
    words is Map ? inLanguage(strings, words['en'], words['ar']) : null;

/// Why a duty stands as it does, where the status alone does not say it.
String? reasonOf(Strings strings, Json row) =>
    const {'compliant', 'not_applicable', 'under_review', 'pending'}.contains(row['status'])
    ? null
    : saidOf(strings, row['because']);

/// Of a period that was over before anybody looked, with nothing recorded about it since.
bool isUntold(Json row) =>
    row['status'] == 'unknown' && mapOf(row['because'])['code'] == 'nothing_is_recorded_about_it';

/// Whether a day has passed on a duty nobody has shown to be met. One that nothing is recorded about
/// is not said to have been missed.
bool isLate(Json row, String today) {
  final due = row['due_on'];

  return due is String &&
      due.compareTo(today) < 0 &&
      !isUntold(row) &&
      !const {'compliant', 'not_applicable'}.contains(row['status']);
}

/// The period a duty is for, as a reader names it: `2026-Q3`, `2026-07`, `2026-H1`, `2026`, `FY2026`,
/// a part of the company's own year (`FY2026-Q3`), or days an authority chose (`2026-02-to-2026-04`).
///
/// A key nobody foresaw is printed as it is. Guessing at it would name the wrong period.
String periodName(Strings strings, Object? key) {
  final text = '${key ?? ''}';
  final formats = Formats(strings.locale.languageCode);
  final part = RegExp(r'^(\d{4})-(Q[1-4]|H[12]|\d{2})$').firstMatch(text);
  final (year, which) = (part?[1], part?[2] ?? '');
  final own = RegExp(r'^FY(\d{4})-(?:H([12])|Q([1-4]))$').firstMatch(text);
  final given = RegExp(r'^(\d{4}-\d{2}(?:-\d{2})?)-to-(\d{4}-\d{2}(?:-\d{2})?)$').firstMatch(text);

  return switch (text) {
    'once' => strings('legal.duty.period.once'),
    _ when RegExp(r'^\d{4}$').hasMatch(text) => text,
    _ when RegExp(r'^FY\d{4}$').hasMatch(text) => strings('legal.duty.period.fiscal', {
      'year': text.substring(2),
    }),
    _ when own?[3] != null => strings('legal.duty.period.fiscalQuarter', {
      'quarter': own![3],
      'year': own[1],
    }),
    _ when own != null => strings('legal.duty.period.fiscalHalf${own[2]}', {'year': own[1]}),
    _ when given != null && text.length == 18 => formats.monthRange(given[1]!, given[2]!),
    _ when given != null && text.length == 24 => formats.range(given[1], given[2]) ?? text,
    _ when RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(text) => formats.date(text),
    _ when which.startsWith('Q') => strings('legal.tax.periodQuarter', {
      'quarter': which.substring(1),
      'year': year,
    }),
    _ when which.startsWith('H') => strings('legal.duty.period.half${which.substring(1)}', {
      'year': year,
    }),
    _ when year != null => formats.bucket('$text-01', 'month'),
    _ => text,
  };
}

/// "Kuwait, Q3 2026": where a duty is owed and for when.
String placeAndPeriod(Strings strings, String? place, Object? key) {
  final period = periodName(strings, key);

  return place == null
      ? period
      : strings('legal.duty.placeAndPeriod', {'place': place, 'period': period});
}

/// Whole days from one day to another, `2026-12-22` to `2026-12-31`. Neither has an hour.
int daysBetween(String from, String to) =>
    DateTime.parse('${to}T00:00:00Z').difference(DateTime.parse('${from}T00:00:00Z')).inDays;

/// "In 9 days", "Today", "3 days ago".
String howFar(Strings strings, int days) => switch (days) {
  0 => strings('legal.when.today'),
  > 0 => strings.plural('legal.when.ahead', days),
  _ => strings.plural('legal.when.ago', -days),
};

/// How long evidence still holds, where it was said to end.
String? lastsFor(Strings strings, Json freshness) => switch (freshness['days_left']) {
  0 => strings('legal.duty.runsOutToday'),
  final int left when left > 0 => strings.plural('legal.duty.runsOut', left),
  _ => null,
};

/// A piece nobody recorded, by the name its rule gives it, or by what the entity's page calls it.
String pieceName(Strings strings, Json piece) {
  final input = '${piece['input'] ?? ''}';

  return saidOf(strings, piece['called']) ??
      switch (piece['fact_key']) {
        final String fact => strings.or('legal.entity.fact.$fact', input),
        _ when piece['stops'] == 'date' && input.isEmpty => strings('legal.duty.dueDate'),
        _ => input,
      };
}

/// What the way to a missing piece is called, by where it leads.
String wayOut(Strings strings, String path) => strings(switch (path) {
  _ when path.startsWith('/legal/entities') => 'legal.duty.openEntity',
  _ when path.startsWith('/legal/jurisdictions') => 'legal.duty.openPlaces',
  _ when path.startsWith('/legal/rules') => 'legal.duty.openRules',
  _ when path.startsWith('/legal/cross-border/classifications') => 'legal.duty.openKinds',
  _ when path.startsWith('/legal/cross-border/related-parties') => 'legal.duty.openParties',
  _ when path.startsWith('/legal/cross-border') => 'legal.duty.openSupplies',
  _ => 'legal.duty.openSources',
});

/// What somebody wrote, quoted inside a sentence of the reader's language.
String quoted(Object? words) => named(words);
