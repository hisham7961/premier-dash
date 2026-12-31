// A bucket coarser than a week is not a date, and labelling it with one misleads.
//
// `TrendChart` has always known this — its `grain` parameter carries the comment "a monthly
// bucket is labelled as a month, because '1 Dec' twice over on a thirteen-month axis names two
// different years" — and `Formats.bucketShort` has always known how to spell all six grains.
// What went wrong was simpler and quieter: two of the five call sites never passed the grain,
// so a thirteen-month dashboard trend fell to `dateShort` and drew "1 Dec" at each end of the
// axis for two different Decembers.
//
// It surfaced only when the range ladder was unified and `last_365_days` started bucketing by
// month instead of by week. Nothing failed; the chart just quietly said something untrue. A
// widget test over fl_chart's axis painting would be the heavier way to catch that and the
// more brittle one, so this reads the call sites instead, which is where the omission lives.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:premier_dashboard/core/formats.dart';

/// What draws figures along time: the chart of the widgets, and the three ways of the kit from figures to a drawing, which take the
/// language before the figures.
final _ways = RegExp(
  r'(?<![\w.])(?:TrendChart\((?!\{)|(?:plotsOf|daysOf|courseOf)\((?=\s*(?:strings|Strings\.of)\b))',
);

/// Every call of these in the app, with the arguments up to its closing paren.
Iterable<({String file, String call})> trendCalls() sync* {
  final sources = Directory('lib')
      .listSync(recursive: true)
      .whereType<File>()
      .where((f) => f.path.endsWith('.dart'));

  for (final file in sources) {
    final source = file.readAsStringSync();

    for (final match in _ways.allMatches(source)) {
      var depth = 1;
      var end = match.end;

      for (; end < source.length && depth > 0; end++) {
        if (source[end] == '(') depth++;
        if (source[end] == ')') depth--;
      }

      yield (file: file.path, call: source.substring(match.start, end));
    }
  }
}

void main() {
  group('the trend chart is told what a bucket is', () {
    test('every call site passes a grain', () {
      final calls = trendCalls().toList();

      expect(calls, isNotEmpty, reason: 'the scan found no call sites, so it proves nothing');

      final silent = [
        for (final call in calls)
          if (!call.call.contains('grain:')) call.file,
      ];

      expect(
        silent,
        isEmpty,
        reason: 'a chart with no grain labels every bucket as a date, so two Decembers read alike',
      );
    });

    test('and there are as many call sites as the app has trends', () {
      // A guard against the scan silently matching nothing after a rename.
      expect(trendCalls().length, greaterThanOrEqualTo(14));
    });
  });

  group('a coarse bucket is spelled as what it is', () {
    const formats = Formats('en');

    setUpAll(() => initializeDateFormatting('en'));

    test('a monthly bucket carries its year, so two Decembers differ', () {
      expect(formats.bucketShort('2025-12-01T00:00:00', 'month'), 'Dec 25');
      expect(formats.bucketShort('2026-12-01T00:00:00', 'month'), 'Dec 26');
      // A forecast names a month and no day of it.
      expect(formats.bucketShort('2027-03', 'month'), 'Mar 27');
      expect(formats.bucket('2027-03', 'month'), 'March 2027');
    });

    test('a daily bucket stays a day', () {
      expect(formats.bucketShort('2026-12-09T00:00:00', 'day'), '9 Dec');
    });

    test('a yearly bucket is just the year', () {
      expect(formats.bucketShort('2026-01-01T00:00:00', 'year'), '2026');
    });

    test('an hourly bucket is a time', () {
      expect(formats.bucketShort('2026-12-09T14:00:00', 'hour'), '14:00');
    });
  });
}
