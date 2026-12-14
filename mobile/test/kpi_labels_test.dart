/// Every figure the API can put on a screen has a name in both languages.
///
/// The dashboard builds its labels as `kpi.<the key the server used>`, and a key with no
/// entry in the string tables falls through to the key itself — so the owner was shown
/// `kpi.net_invoiced_sales`, `kpi.gross_profit` and `kpi.collections`, in raw English, in
/// the middle of an Arabic dashboard. Nothing failed; it just read like a debug build.
///
/// This walks the recorded analytics payloads in tools/screens/fixtures, finds every value
/// shaped like a metric (an envelope with a `state`), and insists both tables name it.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';

/// The keys of every metric envelope in the payload, however deeply it sits.
const _shapes = {'current', 'previous', 'change', 'percent', 'freshness'};

Set<String> _metricKeys(Object? node) {
  final found = <String>{};

  void walk(Object? value) {
    if (value is Map) {
      value.forEach((key, child) {
        if (child is Map && child.containsKey('state') && !_shapes.contains('$key')) {
          found.add('$key');
        }
        // Shapes, not names: a comparison holds `current`/`previous`/`change` under the
        // metric's own name, the ageing maps carry bucket labels of their own ("1–30"), and
        // `freshness` is the honesty envelope rather than a figure.
        if (!_shapes.contains('$key') && !'$key'.endsWith('_ageing')) walk(child);
      });
    } else if (value is List) {
      for (final item in value) {
        walk(item);
      }
    }
  }

  walk(node);
  return found;
}

void main() {
  _parityTests();
  const english = Strings(Locale('en'));
  const arabic = Strings(Locale('ar'));

  // Shapes rather than figures: a trend point, a row in a table, the parts of a target.
  const notLabels = {'target', 'achieved', 'remaining', 'pace'};

  for (final payload in const ['dashboard', 'sales', 'finance', 'inventory']) {
    test('$payload: every metric has a name in both languages', () {
      final body = jsonDecode(File('../tools/screens/fixtures/$payload.json').readAsStringSync());
      final keys = _metricKeys((body as Map)['data']).difference(notLabels);

      expect(keys, isNotEmpty, reason: 'the fixture holds no metrics at all');

      for (final key in keys) {
        expect(
          english('kpi.$key'),
          isNot('kpi.$key'),
          reason: 'no English name for kpi.$key, so the screen prints the key',
        );
        expect(
          arabic('kpi.$key'),
          isNot('kpi.$key'),
          reason: 'no Arabic name for kpi.$key, so the Arabic screen prints English',
        );
      }
    });
  }
}

/// Both tables name the same things.
///
/// The string tables are hand-written and private, so this reads the source rather than
/// the maps: a key added to one table and forgotten in the other shows the owner English
/// text on an Arabic screen, which is the exact failure this suite exists to catch.
/// Arabic alone carries the zero, the dual and the 3-to-10 plural, so `Zero`, `Two` and `Few`
/// are expected
/// to be missing from English.
void _parityTests() {
  test('every key is in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();
    Set<String> keysOf(String table) {
      final body = RegExp(
        'const Map<String, String> $table = \\{(.*?)\\n\\};',
        dotAll: true,
      ).firstMatch(source)!.group(1)!;
      return RegExp(
        r"^  '([^']+)':",
        multiLine: true,
      ).allMatches(body).map((match) => match.group(1)!).toSet();
    }

    final english = keysOf('_en');
    final arabic = keysOf('_ar');
    final arabicOnly = arabic
        .difference(english)
        .where((key) => !key.endsWith('Zero') && !key.endsWith('Two') && !key.endsWith('Few'));

    expect(english, isNotEmpty);
    expect(english.difference(arabic), isEmpty, reason: 'missing from the Arabic table');
    expect(arabicOnly, isEmpty, reason: 'in Arabic but not in English');
  });
}
