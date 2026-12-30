/// Where a record stands on its way, what the law says about it, and a card of the control tower.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show inLanguage;
import '../../../../theme/app_theme.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'facts.dart';
import 'figures.dart';
import 'said.dart';

/// The steps of a record with the one it stands at. Those before it are done; where it was stopped, it says so.
/// Nothing is drawn for a step that is none of them.
class StageBar extends StatelessWidget {
  const StageBar({super.key, required this.steps, required this.at, this.isStopped = false});

  /// What the steps are called, in their order.
  final List<String> steps;

  /// Counted from nought.
  final int at;
  final bool isStopped;

  @override
  Widget build(BuildContext context) {
    if (at < 0 || at >= steps.length) return const SizedBox.shrink();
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
                      color: index > at
                          ? colors.subtle.withValues(alpha: 0.3)
                          : isStopped
                          ? colors.muted
                          : colors.brand,
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
                ),
            ],
          ),
        ),
        Text(
          isStopped
              ? strings('strategy.parts.stage.stopped', {'stage': steps[at]})
              : strings('strategy.parts.stage.at', {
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

/// What the compliance center says about a plan: `{state, said, blockers, conditions, costs, references, as_of}`. It is
/// read there, and never decided here.
class LawCard extends StatelessWidget {
  const LawCard(this.standing, {super.key, this.title, this.onTap, this.opens});

  final Map<String, dynamic> standing;

  final String? title;

  /// Opens it in the compliance center, where it is theirs.
  final VoidCallback? onTap;

  /// Opens what a reference names, or null where it is not theirs. Such a one is named and is no link.
  final VoidCallback? Function(String? link)? opens;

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
    final references = [for (final one in listOf(standing['references'])) mapOf(one)];

    return SectionCard(
      title: title ?? t('title'),
      trailing: StateChip(t('states.$state'), _signal(state)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (sentenceOf(strings, standing['said']) case final said?) ProseText(said),
          SaidLines(standing['blockers'], title: t('blockers'), isInTheWay: true),
          // What stands in the way is shown whole. Of what is to be met there can be forty.
          if (sentencesOf(strings, standing['conditions']) case final met when met.isNotEmpty)
            FirstFew(
              count: met.length,
              most: 5,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SaidLines(met.take(shown).toList(), title: t('conditions')),
                  ...more,
                ],
              ),
            ),
          if (costs.isNotEmpty) Text(t('costs'), style: Theme.of(context).textTheme.titleSmall),
          for (final cost in costs)
            CenterFigure(
              label: sentenceOf(strings, cost['what']) ?? '',
              figure: {'metric': cost['metric']},
              kind: MetricKind.money,
            ),
          if (references.isNotEmpty) ...[
            Text(t('references'), style: Theme.of(context).textTheme.titleSmall),
            FirstFew(
              count: references.length,
              most: 5,
              builder: (context, shown, more) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  for (final one in references.take(shown))
                    if (inLanguage(strings, one['title'], one['title_ar']) case final name?)
                      if (opens?.call(one['link'] as String?) case final open?)
                        LinkLine(isolated(name), open)
                      else
                        ProseText(isolated(name)),
                  ...more,
                ],
              ),
            ),
          ],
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
  const TowerTile(this.card, {super.key, this.onTap, this.isUnderItsState = false});

  final Map<String, dynamic> card;
  final VoidCallback? onTap;

  /// The rows stand by their state, which is said over them. Each is then as low as it can be: how much of it is known
  /// and until when stand beside each other.
  final bool isUnderItsState;

  static const _signals = {
    'good': Signal.positive,
    'act': Signal.danger,
    'watch': Signal.warning,
    'unknown': Signal.none,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = card['state'] ?? 'unknown';
    final figure = mapOrNull(card['figure']);
    final metric = Metric.from(figure?['metric']);
    final count = shareOf(card['count']);
    final known = [
      if (card['coverage'] != null) Coverage(card['coverage'], isPlain: true),
      if (card['as_of'] case final String day) Freshness(asOf: day),
    ];

    return RowTile(
      title: sentenceOf(strings, card['title']) ?? '',
      figure: figure != null
          ? MetricText(metric, kind: kindOf(figure, metric), strong: true)
          : count != null
          ? Text(
              Formats(strings.locale.languageCode).count(count),
              style: Theme.of(context).textTheme.titleMedium,
            )
          : null,
      chips: [
        // One that only tells something carries no judgement.
        if (!isUnderItsState)
          if (_signals[state] case final signal?)
            StateChip(strings('strategy.parts.tower.$state'), signal),
      ],
      lines: [
        ...sentencesOf(strings, card['said']),
        if (figure != null) ...[
          for (final note in figureNotes([('', metric)], strings, basis: true)) note.text,
          daysTold(strings, figure['days']),
        ],
      ],
      onTap: onTap,
      children: isUnderItsState && known.length > 1
          ? [Wrap(spacing: Space.three, children: known)]
          : known,
    );
  }
}
