import '../l10n/strings.dart';

/// A filing period: a calendar quarter or a calendar year, never an analytics preset.
class FilingPeriod {
  const FilingPeriod({
    required this.key,
    required this.from,
    required this.to,
    required this.year,
    this.quarter,
  });

  final String key;
  final String from;
  final String to;
  final int year;
  final int? quarter;

  bool get isYear => quarter == null;

  /// The last eight quarters and the last three years, newest first.
  ///
  /// Built from a date the caller passes rather than from the clock, so a test states the period
  /// it means instead of depending on the day it runs — and so the golden pictures do not change
  /// every quarter.
  static List<FilingPeriod> around(DateTime now) {
    String two(int n) => n.toString().padLeft(2, '0');

    final year = now.year;
    final quarter = (now.month - 1) ~/ 3;
    final periods = <FilingPeriod>[];

    for (var back = 0; back < 8; back++) {
      final q = ((quarter - back) % 4 + 4) % 4;
      final y = year + ((quarter - back) / 4).floor();
      final first = q * 3 + 1;
      final lastDay = DateTime.utc(y, first + 3, 0).day;

      periods.add(
        FilingPeriod(
          key: '$y-Q${q + 1}',
          from: '$y-${two(first)}-01',
          to: '$y-${two(first + 2)}-${two(lastDay)}',
          year: y,
          quarter: q + 1,
        ),
      );
    }

    for (var back = 0; back < 3; back++) {
      final y = year - back;
      periods.add(FilingPeriod(key: '$y', from: '$y-01-01', to: '$y-12-31', year: y));
    }

    return periods;
  }

  /// The one of the same length that ends where this one begins, while it is among [periods].
  FilingPeriod? before(List<FilingPeriod> periods) => periods
      .where((one) => one.isYear == isYear)
      .skipWhile((one) => one.key != key)
      .skip(1)
      .firstOrNull;

  /// A year is an identifier and never a quantity: `2026`, not `2,026`.
  String label(Strings strings) => isYear
      ? strings('legal.tax.periodYear', {'year': '$year'})
      : strings('legal.tax.periodQuarter', {'quarter': '$quarter', 'year': '$year'});
}
