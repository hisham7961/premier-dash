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

/// No screen may name a typeface the app does not ship.
///
/// `pubspec.yaml` declares no fonts: the app uses the platform's own face through
/// `fontFamilyFallback`, which is why Arabic and Latin both render on a handset without a
/// 4 MB asset. A `fontFamily:` written into a widget asks for a family by name instead, and
/// a name the platform does not have is drawn as a row of empty boxes. Three screens had
/// asked for `monospace` that way; it is absent on iOS and it rendered as boxes in our own
/// screenshot harness, which is to say nobody could have verified it.
void _fontFamilyTests() {
  test('no screen names a typeface the app does not ship', () {
    final offenders = <String>[];

    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart')) continue;

      final source = file.readAsStringSync();
      for (final match in RegExp(r"fontFamily:\s*'([^']+)'").allMatches(source)) {
        offenders.add('${file.path}: ${match.group(1)}');
      }
    }

    expect(offenders, isEmpty, reason: 'a named family the platform may not have');
  });
}

void main() {
  _fontFamilyTests();

  _parityTests();
  _keysExistTests();
  _builtKeysTests();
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
/// Every literal key a screen asks for is one the table answers.
///
/// `Strings.call` falls back to the key itself when it is missing, so a typo — or a key
/// added to the web dictionary and forgotten here — renders as `app.delete` on a button
/// instead of "Delete". Nothing else catches that: it analyses, it builds, it ships, and it
/// is only visible to whoever happens to look at that control (which is how
/// `app.delete` reached two delete buttons in the Reports Centre).
void _keysExistTests() {
  test('every key a screen names is in the table', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();
    final declared = RegExp(
      r"^  '([^']+)':",
      multiLine: true,
    ).allMatches(source).map((match) => match.group(1)!).toSet();

    // The plural variants are reached by suffix, so the base key is what a screen names.
    const suffixes = ['Zero', 'One', 'Two', 'Few'];
    final asked = <String, String>{};

    for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
      if (!file.path.endsWith('.dart') || file.path.endsWith('strings.dart')) continue;
      final text = file.readAsStringSync();

      for (final call in RegExp(
        r"strings(?:\.or|\.plural)?\(\s*'([a-z][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)+)'",
      ).allMatches(text)) {
        asked[call.group(1)!] = file.path;
      }
    }

    expect(asked, isNotEmpty, reason: 'the scan found no keys at all, so it proves nothing');

    final missing = {
      for (final entry in asked.entries)
        if (!declared.contains(entry.key) &&
            !suffixes.any((suffix) => declared.contains('${entry.key}$suffix')))
          entry.key: entry.value,
    };

    expect(missing, isEmpty, reason: 'named by a screen but absent from the tables');
  });
}

/// Keys a screen builds rather than writes.
///
/// `_keysExistTests` scans for literal keys, so an interpolated one — `exports.revoked_$reason`,
/// where the server sends the reason — is invisible to it. The reasons are a closed set of two
/// (`ExportController::noLongerPermitted`), so they can be named here; if a third is ever added
/// server-side this is where it fails rather than on a phone.
void _builtKeysTests() {
  test('every key built from a server reason code exists in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();

    for (final reason in ['company_revoked', 'not_permitted']) {
      expect(
        RegExp("'exports.revoked_$reason':").allMatches(source).length,
        2,
        reason: 'exports.revoked_$reason is not in both tables',
      );
    }
  });

  /// `Metric.reasonText` builds `metric.reason.<code>` from whatever the server sent, so the
  /// parity test above cannot see these keys and neither can the existence test. Every reason
  /// the backend can actually send is listed here by hand, from `Unavailable`'s own constants.
  /// A code with no sentence showed the bare code on the handset — `never_synced` under a
  /// blank tile — which is what this list exists to stop coming back.
  test('every unavailable reason the server can send has a sentence in both tables', () {
    final source = File('lib/l10n/strings.dart').readAsStringSync();

    const reasons = [
      'missing_exchange_rate',
      'data_not_available',
      'no_cost_basis',
      'no_orders',
      'no_activity',
      'new_activity',
      'valuation_not_available',
      'accounts_not_classified',
      'no_company_in_scope',
      'not_permitted',
      'never_synced',
      'before_coverage',
      'no_target_set',
      'result_too_large',
      'insufficient_history',
      'dimension_not_available',
    ];

    for (final reason in reasons) {
      expect(
        RegExp("'metric.reason.$reason':").allMatches(source).length,
        2,
        reason: 'metric.reason.$reason is not in both tables',
      );
    }
  });
}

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

  group('the position grid', () {
    test('names the one balance that is not as at the end of the period', () {
      // Receivables, payables and cash in that grid are balances as at the end of the window
      // the reader chose. Stock value is not: `InventoryMetrics::stockValue` reads the
      // on-hand quantities with no date predicate at all and converts at today's rate,
      // because `inventory_balances` is a current-quantity mirror with no history behind it.
      // An owner closing June in July reads four figures under one heading of which one is as
      // at today. The web attaches a per-card note; the handset has none, so the label says
      // it.
      const en = Strings(Locale('en'));
      const ar = Strings(Locale('ar'));

      expect(en('kpi.stock_value.asAtToday'), 'Stock value (as at today)');
      expect(en('kpi.stock_value.asAtToday'), isNot(en('kpi.stock_value')));

      // And in Arabic, as a sentence rather than a key printed as itself.
      expect(ar('kpi.stock_value.asAtToday'), isNot('kpi.stock_value.asAtToday'));
      expect(ar('kpi.stock_value.asAtToday'), contains('اليوم'));
    });
  });
}
