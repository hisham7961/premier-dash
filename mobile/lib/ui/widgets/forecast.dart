/// Measured history and what is projected beyond it, on one axis and told apart at a glance.
///
/// Three decisions carry the whole chart, and they are the same three the web client makes,
/// because an owner who looks at one on a phone and the other on a desk must not have to
/// learn two pictures:
///
/// - The measured line is solid and the projection is dashed. Where the record stops is visible
///   without reading a legend.
/// - The band is a ribbon under the projection, never error bars. Its width at each step is
///   what `ForecastEngine::band()` computed for *that* step — 1.96 times the spread of the
///   backtest errors measured at that same distance ahead — so it may widen, stay flat or
///   narrow. It does not widen with distance by construction, and this comment used to say
///   it did: a claim about the shape of uncertainty that the engine does not make, in the
///   file an engineer would edit, next to a root-step widening that was removed as a defect.
/// - Where the engine withheld a band — a step the backtest never reached — none is drawn.
///   A ribbon of zero width reads as certainty.
///
/// No smoothing: a spline draws values nobody measured and nothing projected.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/forecast.dart';
import '../kit/kit.dart';

class ForecastChart extends StatelessWidget {
  const ForecastChart({
    super.key,
    required this.forecast,
    this.height = 150,
    this.waitsForFinger = false,
    this.atRest,
  });

  final Forecast forecast;
  final double height;

  /// The figure over it is the first that is still to come, so it reads no other until a finger is on it.
  final bool waitsForFinger;

  /// What stands over it until then.
  final Widget? atRest;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final history = forecast.history;
    final points = forecast.projection.points;

    if (history.where((point) => double.tryParse(point.value) != null).length < 2) {
      return Blank(title: strings('statistics.tooFewPoints'), room: Room.row);
    }

    final flagged = forecast.flagged;
    final supposed = history.where((point) => point.isEstimate).length;
    String on(String bucket) => bucket.replaceAll(' ', 'T');

    return Balance(
      [
        for (final point in history)
          Day(
            formats.bucketShort(on(point.bucket), forecast.grain),
            Decimal.tryParse(point.value),
            whole: formats.bucket(on(point.bucket), forecast.grain),
            isEstimate: point.isEstimate,
            isMarked: flagged.contains(point.bucket),
          ),
        for (final point in points)
          Day(
            formats.bucketShort(on(point.bucket), forecast.grain),
            Decimal.tryParse(point.value),
            whole: formats.bucket(on(point.bucket), forecast.grain),
            isNotYet: true,
            low: point.hasBand ? Decimal.tryParse(point.lower) : null,
            high: point.hasBand ? Decimal.tryParse(point.upper) : null,
          ),
      ],
      high: height,
      waitsForFinger: waitsForFinger,
      atRest: atRest,
      measure: Measure(currency: forecast.currency, decimals: forecast.currencyDecimals),
      says: formats.facts([
        // One that holds estimates alone has nothing measured in it, and is not said to count some.
        if (supposed < history.length)
          strings.plural('outlook.nMeasured', history.length - supposed),
        if (supposed > 0) strings.plural('outlook.nEstimated', supposed),
        if (points.isNotEmpty) strings.plural('outlook.nProjected', points.length),
      ]),
    );
  }
}
