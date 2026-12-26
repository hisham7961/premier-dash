/// Every moment in the center is told, and typed, by the clock of the office somebody stands in.
library;

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart' show formatsOf;
import 'package:premier_dashboard/ui/screens/workforce/parts/moments.dart';
import 'package:premier_dashboard/ui/screens/workforce/workforce_page.dart';

import 'workforce_screen.dart';

/// An office an hour ahead of the business, and further ahead in its summer.
const _clock = {
  'zone': 'Invented/Harbour',
  'ahead': [
    {'from': '2025-01-01T00:00:00+00:00', 'minutes': 240},
    {'from': '2027-03-28T01:00:00+00:00', 'minutes': 300},
  ],
};
const _at = '2027-01-05T20:30:00+00:00';

void main() {
  testWidgets('a page, and a sheet opened from it, tell a moment by the clock of their office', (
    tester,
  ) async {
    final screen = await openWorkforce(
      tester,
      pages: const {'workforce.work': 'open'},
      offices: workforceOffices(
        offices: const [
          {'clock': _clock},
        ],
      ),
      page: (auth, filters) => WorkforcePage(
        page: 'workforce.work',
        auth: auth,
        filters: filters,
        regions: (context, office) => [
          const SinceWhen(on: _at),
          Builder(
            builder: (context) => TextButton(
              onPressed: () => showModalBottomSheet<void>(
                context: context,
                builder: (context) => Text('In the sheet ${formatsOf(context).time(_at)}'),
              ),
              child: const Text('Look'),
            ),
          ),
        ],
      ),
    );
    expect(find.textContaining('00:30'), findsOneWidget);
    await screen.tap('Look');
    expect(find.text('In the sheet 00:30'), findsOneWidget);
  });

  test('an hour is told and typed as it was on that day, summer and winter', () {
    final clock = PlaceClock.of(_clock);
    expect(Formats('en', clock: clock).dateTime('2027-07-01T06:00:00Z'), contains('11:00'));
    for (final wall in ['2027-01-05T09:00', '2027-07-01T09:00']) {
      expect(clock.there(clock.instantOf(wall)).toIso8601String().substring(0, 16), wall);
    }
    expect(clock.instantOf('2027-07-01T09:00'), DateTime.utc(2027, 7, 1, 4));
    expect(
      const Formats('en').time(_at),
      '23:30',
      reason: 'outside an office it is the clock of the business',
    );
  });

  test('nothing in the center tells or takes a time by another clock', () {
    final other = RegExp(
      r"toBusiness\(|\+03:00|\.toLocal\(|DateFormat\(|Formats\([^)]*\)\s*\.(dateTime|time)\(",
    );
    final guilty = [
      for (final file in Directory(
        'lib/ui/screens/workforce',
      ).listSync(recursive: true).whereType<File>())
        if (file.path.endsWith('.dart') && other.hasMatch(file.readAsStringSync())) file.path,
    ];
    expect(guilty, isEmpty);
  });
}
