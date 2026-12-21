/// A figure known only to fall between two bounds, as the handset reads it.
///
/// §21's penalty rules state bands — "between 1,000 and 5,000" — and a band has no single
/// amount. The two figures a program reaches for when it wants one anyway are both untrue: the
/// midpoint is a figure nobody worked out, and each bound is true only at that end. So the
/// envelope carries `low` and `high` with `value` null, and this holds the handset to reading it
/// that way.
///
/// The part a careless change breaks is [Metric.isAvailable]. Admitting `range` to it would make
/// every tile on the handset print one end of a band as though it were the amount, silently.
library;

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';

Metric band(Object? low, Object? high, {String currency = 'KWD', int decimals = 3}) =>
    Metric.from({
      'state': 'range',
      'value': null,
      'low': low,
      'high': high,
      'currency': currency,
      'decimals': decimals,
    });

void main() {
  test('a band is parsed as a range and carries both of its ends', () {
    final metric = band('1000.000', '5000.000');

    expect(metric.state, MetricState.range);
    expect(metric.isRange, isTrue);
    expect(metric.lowDecimal?.toString(), '1000.000');
    expect(metric.highDecimal?.toString(), '5000.000');
    expect(metric.currency, 'KWD');
    expect(metric.decimals, 3);
  });

  test('a band is not a figure, so no tile may draw it as one', () {
    final metric = band('1000.000', '5000.000');

    // The whole fail-closed rule in one line. A screen that has not been taught to draw a band
    // asks this, gets false, and prints "Not available" — which is true — rather than 1,000 KWD,
    // which is one end of a band presented as the amount.
    expect(metric.isAvailable, isFalse);
    expect(metric.isEstimate, isFalse);
    expect(metric.decimal, isNull);
    expect(metric.count, isNull);
  });

  test('half a band is not a band', () {
    // A producer that sends a low and no high has sent something this screen cannot honestly
    // draw. Answering true here would put "1,000 KWD to " on the page.
    expect(band('1000.000', null).isRange, isFalse);
    expect(band(null, '5000.000').isRange, isFalse);
    expect(band(null, null).isRange, isFalse);
  });

  test('an unknown state is still read as unknown, not as a range', () {
    // The reverse guard: `range` was added to the parser, and nothing else was.
    expect(Metric.from({'state': 'approximately'}).state, MetricState.unknown);
    expect(Metric.from({'state': 'approximately', 'low': '1', 'high': '2'}).isRange, isFalse);
  });

  test('both languages explain why there is no single figure', () {
    const en = Strings(Locale('en'));
    const ar = Strings(Locale('ar'));

    for (final strings in [en, ar]) {
      expect(strings('metric.range'), isNotEmpty);
      expect(strings('metric.range'), isNot(contains('metric.')));
      expect(strings('metric.rangeNote'), isNotEmpty);
      expect(strings('metric.rangeNote'), isNot(contains('metric.')));
      expect(strings('metric.rangeSpan'), contains('{low}'));
      expect(strings('metric.rangeSpan'), contains('{high}'));
    }

    // And the two languages are not the same string, which is how an untranslated key shows up
    // as "translated" to a test that only counts.
    expect(en('metric.rangeNote'), isNot(ar('metric.rangeNote')));
  });
}
