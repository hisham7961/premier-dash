/// One fact in one place: a figure of the books, a count, a score, a sentence, or words somebody wrote.
/// Where there is none it says so and why, and never shows a nought or an empty line.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import 'said.dart';

/// How a figure of the server is written. It says so itself (`kind`), and one that does not is an amount
/// where it has a currency and a count where it has none.
MetricKind kindOf(Map<String, dynamic> figure, Metric metric) => switch (figure['kind']) {
  'money' => MetricKind.money,
  'percent' => MetricKind.percent,
  'count' || 'quantity' || 'decimal' => MetricKind.count,
  _ => metric.currency == null ? MetricKind.count : MetricKind.money,
};

class FactValue extends StatelessWidget {
  const FactValue(this.fact, {super.key});

  /// `{figure?, count?, value?, said?, text?, why_none?, standing?, as_of?, stale?, coverage?}`, or null
  /// where nothing is known.
  final Map<String, dynamic>? fact;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final fact = this.fact ?? const <String, dynamic>{};
    final figure = mapOrNull(fact['figure']);
    final metric = Metric.from(figure?['metric']);
    final strong = context.type.titleSmall;

    final (Widget value, bool isKnown) = switch (fact) {
      _ when figure != null => (
        MetricText(metric, kind: kindOf(figure, metric), strong: true),
        true,
      ),
      {'count': final Object count} => (
        Text(Formats(strings.locale.languageCode).count(shareOf(count)), style: strong),
        true,
      ),
      {'value': final Object points} => (
        Text('${pointsText(strings, points)}', style: strong),
        true,
      ),
      {'text': final String typed} when typed.isNotEmpty => (
        Text(isolated(typed), style: context.type.bodyMedium),
        true,
      ),
      _ when sentenceOf(strings, fact['said']) != null => (SaidLines(fact['said']), true),
      _ => (
        Text(
          strings('strategy.parts.notKnown'),
          style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
        ),
        false,
      ),
    };
    final reasons = figure == null
        ? fact['why_none']
        : [
            for (final note in figureNotes([('', metric)], strings, basis: true)) note.text,
          ];
    final coverage = shareOf(fact['coverage']);

    // How it is known, from when, and how much of it, on one line where they fit.
    final beside = [
      // Said once: that nobody knows it, and not again as what it rests on.
      if (fact['standing'] case final String standing when isKnown || standing != 'unknown')
        StandingChip(standing),
      if (fact['as_of'] != null || fact['stale'] != null && fact['stale'] != false)
        Freshness(asOf: fact['as_of'] as String?, stale: fact['stale']),
      // Only where something is missing: a line under every fact that all is known would hide the one
      // that is not.
      if (coverage != null && coverage < 100) Coverage(coverage, isPlain: true),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        value,
        SaidLines(reasons, isQuiet: true),
        if (beside.isNotEmpty) Wrap(spacing: Space.three, runSpacing: 2, children: beside),
      ],
    );
  }
}
