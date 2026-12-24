/// A score with the parts it is made of, how much of them is known, and what stands in its way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'said.dart';

class ScoreCard extends StatelessWidget {
  const ScoreCard({
    super.key,
    required this.score,
    required this.title,
    required this.partName,
    this.confidence,
    this.asOf,
    this.stale,
  });

  /// `{value, coverage, parts: [{key, weight, value, contribution, missing}], blockers, why_none}`.
  final Map<String, dynamic> score;
  final String title;

  /// What a part of this model is called, by its key.
  final String Function(String key) partName;
  final Map<String, dynamic>? confidence;
  final String? asOf;

  /// As [Freshness] takes it.
  final Object? stale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.score.$key', args);
    final theme = Theme.of(context).textTheme;
    final value = pointsText(strings, score['value']);
    final parts = [for (final part in listOf(score['parts'])) mapOf(part)];

    return SectionCard(
      title: title,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          // A score that cannot be worked out is no nought. The reason stands in its place.
          if (value == null)
            ProseText(sentenceOf(strings, score['why_none']) ?? t('none'), style: theme.bodyLarge)
          else
            Text(t('of', {'value': value}), style: theme.headlineSmall),
          // Under the score a bar would be read as the score. Where the reason says it all, once is enough.
          if (value != null || score['why_none'] == null)
            Coverage(score['coverage'], isPlain: true),
          if (asOf != null || stale != null && stale != false) Freshness(asOf: asOf, stale: stale),
          if (confidence case final sure?) ConfidenceNote(sure),
          SaidLines(score['blockers'], title: t('blockers'), isInTheWay: true),
          if (parts.isNotEmpty)
            Folded(
              bare: true,
              title: t('parts'),
              children: [
                ProseText(t('note'), style: theme.bodySmall),
                for (final part in parts) _part(context, strings, part),
              ],
            ),
        ],
      ),
    );
  }

  Widget _part(BuildContext context, Strings strings, Map<String, dynamic> part) {
    final value = shareOf(part['value']);
    final small = Theme.of(context).textTheme.bodySmall;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          FigureRow(
            start: Text(partName('${part['key']}')),
            end: Text(
              pointsText(strings, part['value']) ?? strings('strategy.parts.score.notKnown'),
              style: Theme.of(context).textTheme.titleSmall,
            ),
          ),
          if (value != null)
            ExcludeSemantics(child: ProgressBar(percent: value.toDouble(), height: 6)),
          if (sentenceOf(strings, part['missing']) case final why?) ProseText(why, style: small),
          if (part['weight'] != null)
            Text(
              [
                strings('strategy.parts.score.weight', {
                  'weight': pointsText(strings, part['weight']),
                }),
                if (pointsText(strings, part['contribution']) case final gives?)
                  strings('strategy.parts.score.gives', {'points': gives}),
              ].join(strings.isArabic ? '، ' : ', '),
              style: small,
            ),
        ],
      ),
    );
  }
}
