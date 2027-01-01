import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/formats.dart';

/// A day in a row goes without its year only where nobody can take it for the same day of another year.
void main() {
  final turn = DateTime.utc(2027);

  test('a day of last month goes without its year in the first days of a new one', () {
    expect(Formats.goesWithoutYear(DateTime.utc(2026, 12, 23), today: turn), isTrue);
    expect(
      Formats.goesWithoutYear(DateTime.utc(2027, 1, 13), today: DateTime.utc(2026, 12, 31)),
      isTrue,
    );
    expect(Formats.goesWithoutYear(DateTime.utc(2026, 10, 14), today: turn), isFalse);
  });

  test('a day of the year that runs goes without it', () {
    expect(Formats.goesWithoutYear(DateTime.utc(2027, 3, 4), today: turn), isTrue);
    expect(
      Formats.goesWithoutYear(DateTime.utc(2026, 5, 4), today: DateTime.utc(2026, 12, 31)),
      isTrue,
    );
  });

  test('no day of any year can be read as its neighbour', () {
    for (var at = 0; at < 365; at++) {
      final today = turn.add(Duration(days: at));
      for (var far = -400; far <= 400; far++) {
        final day = today.add(Duration(days: far));
        final twin = DateTime.utc(day.year + 1, day.month, day.day);
        expect(
          Formats.goesWithoutYear(day, today: today) && Formats.goesWithoutYear(twin, today: today),
          isFalse,
          reason: '$day and $twin on $today',
        );
      }
    }
  });

  test('a day that is not known has no year to leave out', () {
    expect(Formats.goesWithoutYear(null), isFalse);
  });

  test('what happened after midnight here lies on that day, and not on the one that still is in London', () {
    const formats = Formats('ar');
    expect(formats.dayOn('2026-12-30T22:30:00+00:00'), '2026-12-31');
    expect(formats.dayOn('2026-12-30T22:30:00.000000Z'), '2026-12-31');
    expect(formats.dayOn('2026-12-30T20:59:00Z'), '2026-12-30');
    // A day is no moment, and neither is what a clock on a wall there showed: both stay as they are.
    expect(formats.dayOn('2026-12-31'), '2026-12-31');
    expect(formats.dayOn('2026-12-31T01:30'), '2026-12-31');
    expect(formats.dayOn(null), '');
    // In an office that lies further east the day begins earlier.
    final there = Formats(
      'ar',
      clock: PlaceClock.of({
        'ahead': [
          {'from': '2020-01-01T00:00:00Z', 'minutes': 480},
        ],
      }),
    );
    expect(there.dayOn('2026-12-30T16:30:00Z'), '2026-12-31');
  });

  test('no screen cuts the day out of a moment by its letters', () {
    final cut = RegExp(
      r"""(_at'\][^;\n]{0,12}|\bat|At)\.(substring\(0, ?10\)|split\('T'\)\.first)""",
    );
    final named = [
      for (final file in Directory('lib').listSync(recursive: true).whereType<File>())
        if (file.path.endsWith('.dart') && cut.hasMatch(file.readAsStringSync())) file.path,
    ];

    expect(named, isEmpty);
  });
}
