/// Tests for the parts of the app that must not be wrong about money.
///
/// Deliberately not a "the app renders" smoke test. What is worth testing here is the
/// decimal arithmetic, the metric envelope and the freshness flags, because those are where
/// a defect shows the owner a number that is not true rather than a screen that looks odd.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/models/freshness.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:flutter/widgets.dart' show Locale;
import 'package:premier_dashboard/l10n/strings.dart';

/// The bidi isolates `Strings.plural` wraps an Arabic count in, spelled as escapes.
///
/// Written out rather than pasted: the analyzer rejects a literal U+2068 in source, because a
/// code point that reorders the line it sits on makes the file read differently from how it
/// compiles. `data_quality_test.dart` names its own copy `_n` for the same reason.
String _n(String digits) => '\u2068$digits\u2069';

void main() {
  group('Strings.plural', () {
    const ar = Strings(Locale('ar'));
    const en = Strings(Locale('en'));

    test('English has one form and a plural', () {
      expect(en.plural('list.count', 1), '1 result');
      expect(en.plural('list.count', 7), '7 results');
      expect(en.plural('list.count', 441), '441 results');

      // Grouped from four figures up, and with no isolate: a left-to-right number in a
      // left-to-right sentence needs none, and two invisible code points in every English count
      // would reach exported text.
      expect(en.plural('list.count', 1441), '1,441 results');
    });

    test('Arabic uses the broken plural for three to ten, and only there', () {
      // The count carries its bidi isolates: the digits run left to right inside a right-to-left
      // sentence, and without the pair the character beside them resolves against the sentence.
      // The category is still chosen from the integer, so wrapping it changes which form is used
      // not at all — 7 still takes the broken plural and 11 still does not.
      expect(ar.plural('list.count', 1), 'نتيجة واحدة');
      expect(ar.plural('list.count', 7), '${_n('7')} نتائج');
      expect(ar.plural('list.count', 103), '${_n('103')} نتائج');
      expect(ar.plural('list.count', 441), '${_n('441')} نتيجة');
      expect(ar.plural('list.count', 11), '${_n('11')} نتيجة');
      expect(ar.plural('list.count', 0), '${_n('0')} نتيجة');

      // Grouped as well, so a four-figure count reads the same on both clients.
      expect(ar.plural('list.count', 1441), '${_n('1,441')} نتيجة');
    });

    test('a formatted count replaces the plain one without changing the form', () {
      expect(ar.plural('list.count', 1441, {'n': '1,441'}), '1,441 نتيجة');
      expect(en.plural('list.count', 1441, {'n': '1,441'}), '1,441 results');
    });

    test('a key with no few form falls back to the many form', () {
      expect(ar.plural('suppliers.ordersCount', 7), 'عدد الأوامر: ${_n('7')}');
    });
  });
  group('Decimal', () {
    test('reads an API decimal string without losing a digit', () {
      final value = Decimal.tryParse('665756.0035')!;
      expect(value.toString(), '665756.0035');
      expect(value.negative, isFalse);
    });

    test('reads a negative with either a hyphen or a real minus sign', () {
      expect(Decimal.tryParse('-154251.691')!.negative, isTrue);
      expect(Decimal.tryParse('−154251.691')!.negative, isTrue);
    });

    test('refuses anything that is not a decimal rather than guessing a zero', () {
      expect(Decimal.tryParse('abc'), isNull);
      expect(Decimal.tryParse('1.2.3'), isNull);
      expect(Decimal.tryParse(''), isNull);
      expect(Decimal.tryParse(null), isNull);
    });

    test('rounds half away from zero', () {
      expect(Decimal.tryParse('665756.0045')!.roundTo(3).toString(), '665756.005');
      expect(Decimal.tryParse('665756.0044')!.roundTo(3).toString(), '665756.004');
      expect(Decimal.tryParse('-0.0005')!.roundTo(3).toString(), '-0.001');
    });

    test('carries through nines without losing the extra digit', () {
      expect(Decimal.tryParse('9.9995')!.roundTo(3).toString(), '10.000');
      expect(Decimal.tryParse('999.9999')!.roundTo(3).toString(), '1000.000');
      expect(Decimal.tryParse('0.9999')!.roundTo(2).toString(), '1.00');
    });

    test('pads rather than truncates when asked for more decimals', () {
      expect(Decimal.tryParse('5.1')!.roundTo(3).toString(), '5.100');
    });

    test('does not go through a double on the way', () {
      // 0.1 + 0.2 in binary floating point is 0.30000000000000004. A value that long only
      // survives if nothing in the chain converted it.
      const long = '0.30000000000000004';
      expect(Decimal.tryParse(long)!.toString(), long);
    });
  });

  _displayDecimalsTests();

  group('MoneyFormat', () {
    const format = MoneyFormat();

    test('groups the whole part and keeps every decimal', () {
      expect(format.format(Decimal.tryParse('665756.004')!), '665,756.004');
      expect(format.format(Decimal.tryParse('1000')!), '1,000');
      expect(format.format(Decimal.tryParse('999')!), '999');
    });

    test('writes a real minus sign, never a hyphen', () {
      expect(format.format(Decimal.tryParse('-154251.691')!), '−154,251.691');
    });

    test('shows a plus only when asked, and never on zero', () {
      expect(format.format(Decimal.tryParse('10.11')!, signed: true), '+10.11');
      expect(format.format(Decimal.tryParse('0.00')!, signed: true), '0.00');
    });

    test('rounds to the currency decimals it is given', () {
      expect(format.format(Decimal.tryParse('665756.0049')!, decimals: 3), '665,756.005');
    });
  });

  group('Metric', () {
    test('an unavailable metric is not available, whatever its state says', () {
      final metric = Metric.from({'state': 'ok', 'value': null});
      expect(metric.isAvailable, isFalse);
      expect(metric.decimal, isNull);
    });

    test('an unavailable metric never becomes a zero', () {
      final metric = Metric.from({
        'state': 'unavailable',
        'value': null,
        'reason': 'no exchange rate',
      });
      expect(metric.isAvailable, isFalse);
      expect(metric.count, isNull);
      expect(metric.reason, 'no exchange rate');
    });

    test('keeps the currency and decimals the backend stated', () {
      final metric = Metric.from({
        'state': 'ok',
        'value': '665756.004',
        'currency': 'KWD',
        'decimals': 3,
      });
      expect(metric.isAvailable, isTrue);
      expect(metric.currency, 'KWD');
      expect(metric.decimals, 3);
      expect(metric.decimal!.toString(), '665756.004');
    });

    test('an estimate is a figure, shown with its basis and not hidden', () {
      // The server marks the estimated stock value `estimated` and states what it was built
      // from. Treating anything that was not `ok` as missing hid it behind "Not available".
      final metric = Metric.from({
        'state': 'estimated',
        'value': '24007727.444',
        'currency': 'KWD',
        'decimals': 3,
        'basis': 'current_standard_cost',
        'meta': {'products_without_cost': 16},
      });

      expect(metric.isAvailable, isTrue);
      expect(metric.isEstimate, isTrue);
      expect(metric.basis, 'current_standard_cost');
      expect(metric.decimal!.toString(), '24007727.444');
      expect(metric.meta['products_without_cost'], 16);
    });

    test('an exact figure is never badged as an estimate', () {
      final metric = Metric.from({'state': 'ok', 'value': '1.000', 'currency': 'KWD'});
      expect(metric.isEstimate, isFalse);
      expect(metric.basis, isNull);
    });

    test('a not-configured metric is its own state, not a missing one', () {
      expect(Metric.from({'state': 'not_configured'}).state, MetricState.notConfigured);
      expect(Metric.from({'state': 'no_data'}).state, MetricState.noData);
    });

    test('a series keeps all four parts even when some are missing', () {
      final series = MetricSeries.from({
        'current': {'state': 'ok', 'value': '10'},
        'previous': {'state': 'unavailable', 'value': null},
      });
      expect(series.current.isAvailable, isTrue);
      expect(series.previous.isAvailable, isFalse);
      expect(series.change.isAvailable, isFalse);
    });
  });

  group('Freshness', () {
    test('demo data is flagged as demo', () {
      final freshness = Freshness.from({'state': 'stale', 'demo': true, 'age_seconds': 3008});
      expect(freshness.demo, isTrue);
      expect(freshness.isStale, isTrue);
      expect(freshness.ageSeconds, 3008);
    });

    test('a model listed as failing makes the whole thing failing', () {
      final freshness = Freshness.from({
        'state': 'fresh',
        'failing_models': ['invoices'],
      });
      expect(freshness.isFailing, isTrue);
    });

    test('an absent block is unknown, not fresh', () {
      expect(Freshness.from(null).state, 'unknown');
      expect(Freshness.from(null).demo, isFalse);
    });

    test('never synced is its own state and not a kind of stale', () {
      final freshness = Freshness.from({
        'state': 'never_synced',
        'demo': false,
        'never_synced_models': ['ledger_lines', 'invoices'],
      });

      // It used to match none of the getters, so the screen drew no banner over figures
      // nobody had ever measured.
      expect(freshness.isNeverSynced, isTrue);
      expect(freshness.isStale, isFalse);
      expect(freshness.isFailing, isFalse);
      expect(freshness.neverSyncedModels, ['ledger_lines', 'invoices']);
      expect(freshness.neverSyncedCount, 2);
    });

    test('a named dataset says so even while the state reads fresh', () {
      // The server can be current on one dataset and have never read another.
      final freshness = Freshness.from({
        'state': 'fresh',
        'never_synced_models': ['payments'],
      });

      expect(freshness.isNeverSynced, isTrue);
      expect(freshness.neverSyncedCount, 1);
    });

    test('an unnamed count is absent rather than zero', () {
      final freshness = Freshness.from({'state': 'never_synced'});

      expect(freshness.isNeverSynced, isTrue);
      expect(freshness.neverSyncedCount, isNull);
      expect(freshness.neverSyncedModels, isEmpty);
    });

    test('a response without the field at all is not reported as never synced', () {
      final freshness = Freshness.from({'state': 'fresh', 'demo': false});

      expect(freshness.isNeverSynced, isFalse);
      expect(freshness.neverSyncedModels, isEmpty);
    });
  });
}

/// A quantity is not money, and does not come with the decimals money comes with.
///
/// Odoo keeps quantities to six decimal places. The inventory screen drew the stock on hand
/// as "221,658.000000" — the figure was right and unreadable at the same time.
void _displayDecimalsTests() {
  group('Metric.displayDecimals', () {
    Metric quantity(String value) => Metric.from({
      'state': 'ok',
      'value': value,
      'meta': {'unit': 'units'},
    });

    test('a whole quantity is drawn whole', () {
      expect(quantity('221658.000000').displayDecimals, 0);
    });

    test('a quantity that is not whole keeps the digits that say so', () {
      expect(quantity('12.500000').displayDecimals, 1);
      expect(quantity('0.250000').displayDecimals, 2);
    });

    test('and never more than three of them', () {
      expect(quantity('3.142857').displayDecimals, 3);
    });

    test('money is left exactly as the server stated it', () {
      final money = Metric.from({
        'state': 'ok',
        'value': '23355458.714',
        'currency': 'KWD',
        'decimals': 3,
      });

      expect(money.displayDecimals, 3);
    });

    test('a count is untouched', () {
      expect(Metric.from({'state': 'ok', 'value': 84}).displayDecimals, isNull);
    });
  });
}
