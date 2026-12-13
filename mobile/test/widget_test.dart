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

void main() {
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
  });
}
