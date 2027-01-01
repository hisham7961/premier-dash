/// What is known of a figure besides itself: how it moved, what an estimate rests on, and its course as the server
/// sends it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/analysis.dart';
import '../../../models/metric.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart' show ChangeBadge, MoneyText, ProseText;
import '../draw/draw.dart';
import '../mark.dart';
import '../signs.dart';

/// How a figure moved, and what it was before.
class Moved extends StatelessWidget {
  const Moved(this.series, {super.key, this.isPreviousShown = true});

  final MetricSeries series;
  final bool isPreviousShown;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);
    final previous = series.previous;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      spacing: 2,
      children: [
        ChangeBadge(
          series.percent,
          points: series.points,
          direction: series.direction,
          favourable: series.favourable,
        ),
        if (isPreviousShown && previous.isAvailable)
          Wrap(
            spacing: 5,
            children: [
              Text(strings('metric.previous'), style: quiet),
              MoneyText(
                previous.decimal,
                currency: previous.currency,
                decimals: previous.decimals,
                style: quiet,
              ),
              if (previous.isEstimate) EstimateMark(strings('metric.estimate')),
            ],
          ),
      ],
    );
  }
}

/// What the estimates of a tile rest on. The names of the figures stand there; a press opens the sentence under
/// each. One sentence that is true of several of them is said once.
class Basis extends StatefulWidget {
  const Basis(this.figures, {super.key});

  final List<(String, Metric)> figures;

  /// Each sentence with the names of the figures it is about.
  static Map<String, List<String>> of(Strings strings, List<(String, Metric)> figures) {
    final said = <String, List<String>>{};
    for (final (name, metric) in figures) {
      if (!metric.isEstimate) continue;
      final why = metric.basisText(strings.isArabic, strings.or, strings('metric.estimate'));
      if (why != null) said.putIfAbsent(why, () => []).add(name);
    }

    return said;
  }

  @override
  State<Basis> createState() => _BasisState();
}

class _BasisState extends State<Basis> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final said = Basis.of(strings, widget.figures);
    if (said.isEmpty) return const SizedBox.shrink();
    final formats = Formats(strings.locale.languageCode);
    final names = formats.list([for (final own in said.values) ...own]);
    final small = context.type.bodySmall;

    return Semantics(
      container: true,
      button: true,
      expanded: _isOpen,
      child: InkWell(
        borderRadius: BorderRadius.circular(Corner.inner),
        onTap: () => setState(() => _isOpen = !_isOpen),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Unfold(
            child: Row(
              crossAxisAlignment: _isOpen ? CrossAxisAlignment.start : CrossAxisAlignment.center,
              children: [
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: Space.two),
                    child: !_isOpen
                        ? Row(
                            children: [
                              ExcludeSemantics(
                                child: EstimateMark(strings('metric.estimate'), isSignOnly: true),
                              ),
                              const SizedBox(width: Space.one + 1),
                              // Named as what they are: "Estimate: Actual" would say two things of one figure.
                              Expanded(
                                child: Wrap(
                                  children: [
                                    for (final words in ['${strings('metric.estimated')}: ', names])
                                      Text(words, style: small?.copyWith(color: shades.text3)),
                                  ],
                                ),
                              ),
                            ],
                          )
                        : Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: Space.three,
                            children: [
                              for (final MapEntry(key: why, value: names) in said.entries)
                                Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  spacing: 2,
                                  children: [
                                    EstimateMark(strings('metric.estimate')),
                                    Text(formats.list(names), style: context.type.labelLarge),
                                    ProseText(why, style: small?.copyWith(color: shades.text2)),
                                  ],
                                ),
                            ],
                          ),
                  ),
                ),
                const SizedBox(width: Space.two),
                Padding(
                  padding: EdgeInsets.only(top: _isOpen ? Space.two : 0),
                  child: Icon(_isOpen ? Signs.up : Signs.down, size: 16, color: shades.text3),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Lets a tile grow to what was opened in it, at once where the reader asked for no movement.
class Unfold extends StatelessWidget {
  const Unfold({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => AnimatedSize(
    duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.base,
    curve: spring,
    alignment: AlignmentDirectional.topStart,
    child: child,
  );
}

/// The course of a figure as the server sends it, `{ bucket, value }` for each hour, day, week or month, as columns.
/// From [partialFrom] on the time is not over.
List<Plot> plotsOf(Strings strings, List<dynamic> points, {String? grain, int? partialFrom}) => [
  for (final (label, whole, value, isPartial) in _course(strings, points, grain, partialFrom))
    Plot(label, value, whole: whole, isPartial: isPartial),
];

/// The course of one figure as the engine answers it, the earliest first whatever order it came in.
List<Plot> courseOf(Strings strings, AnalysisResult? found, String metric, {String? grain}) {
  final rows = [
    for (final row in found?.rows ?? const <AnalysisRow>[])
      if (row.bucket != null) row,
  ]..sort((a, b) => a.bucket!.compareTo(b.bucket!));

  return plotsOf(strings, [
    for (final row in rows)
      {
        'bucket': row.bucket,
        'value': switch (row.metrics[metric]) {
          final Metric one when one.isAvailable => one.decimal?.toString() ?? '${one.raw}',
          _ => null,
        },
      },
  ], grain: grain);
}

/// The same as a balance or a long line. [isNotYet] where all of it lies ahead.
List<Day> daysOf(
  Strings strings,
  List<dynamic> points, {
  String? grain,
  int? partialFrom,
  bool isNotYet = false,
}) => [
  for (final (label, whole, value, isPartial) in _course(strings, points, grain, partialFrom))
    Day(label, value, whole: whole, isPartial: isPartial, isNotYet: isNotYet),
];

Iterable<(String, String, Decimal?, bool)> _course(
  Strings strings,
  List<dynamic> points,
  String? grain,
  int? partialFrom,
) {
  final formats = Formats(strings.locale.languageCode);

  return points.whereType<Map<dynamic, dynamic>>().indexed.map((entry) {
    final (at, one) = entry;
    final on = '${one['bucket']}'.replaceAll(' ', 'T');

    return (
      grain == null ? formats.dateShort(on) : formats.bucketShort(on, grain),
      grain == null ? formats.date(on) : formats.bucket(on, grain),
      Decimal.tryParse(one['value']),
      partialFrom != null && partialFrom > 0 && at >= partialFrom,
    );
  });
}
