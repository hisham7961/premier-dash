/// Where a record stands on its way, what the law says about it, and a card of the control tower.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'figures.dart';
import 'said.dart';

/// The steps of a record with the one it stands at. Those before it are done.
class StageBar extends StatelessWidget {
  const StageBar({super.key, required this.steps, required this.at});

  /// What the steps are called, in their order.
  final List<String> steps;

  /// Counted from nought.
  final int at;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(strings.locale.languageCode);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        ExcludeSemantics(
          child: Row(
            spacing: 3,
            children: [
              for (final (index, _) in steps.indexed)
                Expanded(
                  child: Container(
                    height: 6,
                    decoration: BoxDecoration(
                      color: index <= at ? colors.brand : colors.subtle.withValues(alpha: 0.3),
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
                ),
            ],
          ),
        ),
        Text(
          strings('strategy.parts.stage.at', {
            'stage': steps[at],
            'n': formats.count(at + 1),
            'of': formats.count(steps.length),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}

/// What the compliance center says about a plan: `{state, said, blockers, conditions, costs, as_of}`. It is
/// read there, and never decided here.
class LawCard extends StatelessWidget {
  const LawCard(this.standing, {super.key, this.onTap});

  final Map<String, dynamic> standing;

  /// Opens it in the compliance center, where it is theirs.
  final VoidCallback? onTap;

  static Signal _signal(Object? state) => switch (state) {
    'clear' => Signal.positive,
    'blocked' => Signal.danger,
    'partly_known' => Signal.warning,
    _ => Signal.none,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.parts.law.$key');
    final state = '${standing['state'] ?? 'not_researched'}';
    final costs = [for (final cost in listOf(standing['costs'])) mapOf(cost)];

    return SectionCard(
      title: t('title'),
      trailing: StateChip(t('states.$state'), _signal(state)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (sentenceOf(strings, standing['said']) case final said?) ProseText(said),
          SaidLines(standing['blockers'], title: t('blockers')),
          SaidLines(standing['conditions'], title: t('conditions')),
          for (final cost in costs)
            FigureRow(
              start: Text(sentenceOf(strings, cost['what']) ?? isolated('${cost['what'] ?? ''}')),
              end: MetricText(Metric.from(cost['metric'])),
            ),
          if (standing['as_of'] case final String day) Freshness(asOf: day),
          if (onTap case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(onPressed: open, child: Text(t('open'))),
            ),
        ],
      ),
    );
  }
}

/// A card of the control tower: `{key, title, state, said, figure, count, as_of, coverage}`. One that has
/// nothing to say yet says that, and is no good news.
class TowerTile extends StatelessWidget {
  const TowerTile(this.card, {super.key, this.onTap});

  final Map<String, dynamic> card;
  final VoidCallback? onTap;

  static Signal _signal(Object? state) => switch (state) {
    'good' => Signal.positive,
    'act' => Signal.danger,
    'watch' => Signal.warning,
    _ => Signal.none,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = '${card['state'] ?? 'unknown'}';
    final figure = mapOrNull(card['figure']);
    final count = card['count'];

    return RowTile(
      title: sentenceOf(strings, card['title']) ?? '${card['title'] ?? ''}',
      figure: figure != null
          ? MetricText(Metric.from(figure['metric']), strong: true)
          : count is num
          ? Text(
              Formats(strings.locale.languageCode).count(count),
              style: Theme.of(context).textTheme.titleMedium,
            )
          : null,
      chips: [
        // What only tells something carries no judgement.
        if (state != 'plain') StateChip(strings('strategy.parts.tower.$state'), _signal(state)),
      ],
      lines: [
        sentenceOf(strings, card['said']),
        if (figure != null) daysTold(strings, mapOf(figure['days'])),
      ],
      onTap: onTap,
      children: [if (card['as_of'] case final String day) Freshness(asOf: day)],
    );
  }
}
