/// A score with the parts it is made of, how much of them is known, and what stands in its way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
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
  });

  /// `{value, coverage, parts: [{key, weight, value, contribution, missing}], blockers, why_none}`.
  final Map<String, dynamic> score;
  final String title;

  /// What a part of this model is called, by its key.
  final String Function(String key) partName;
  final Map<String, dynamic>? confidence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('strategy.parts.score.$key', args);
    final formats = Formats(strings.locale.languageCode);
    final theme = Theme.of(context).textTheme;
    final value = shareOf(score['value']);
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
            Text(t('of', {'value': formats.count(value)}), style: theme.headlineSmall),
          Coverage(shareOf(score['coverage'])),
          if (confidence case final sure?) ConfidenceNote(sure),
          SaidLines(score['blockers'], title: t('blockers')),
          if (parts.isNotEmpty)
            Folded(
              bare: true,
              title: t('parts'),
              children: [for (final part in parts) _part(context, strings, formats, part)],
            ),
        ],
      ),
    );
  }

  Widget _part(
    BuildContext context,
    Strings strings,
    Formats formats,
    Map<String, dynamic> part,
  ) {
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
              value == null ? strings('strategy.parts.score.notKnown') : formats.count(value),
              style: Theme.of(context).textTheme.titleSmall,
            ),
          ),
          if (value != null) ExcludeSemantics(child: ProgressBar(percent: value.toDouble(), height: 6)),
          if (sentenceOf(strings, part['missing']) case final why? when value == null)
            ProseText(why, style: small),
          if (part['weight'] != null)
            Text(
              strings('strategy.parts.score.weight', {
                'weight': formats.count(shareOf(part['weight'])),
              }),
              style: small,
            ),
        ],
      ),
    );
  }
}
