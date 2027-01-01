/// Where a record stands on its way, what the law says about it, and a card of the control tower.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show inLanguage;
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import 'facts.dart';
import 'figures.dart';
import 'lights.dart';
import 'said.dart';

/// The steps of a record with the one it stands at: teal behind it, sky where it stands. Where it was stopped, it says so.
/// Nothing is drawn for a step that is none of them.
class StageBar extends StatelessWidget {
  const StageBar({
    super.key,
    required this.steps,
    required this.at,
    this.isStopped = false,
    this.isNamedAbove = false,
  });

  /// The step it stands at is the word over it: then only whoever hears the page is told here.
  final bool isNamedAbove;

  /// What the steps are called, in their order.
  final List<String> steps;

  /// Counted from nought.
  final int at;
  final bool isStopped;

  @override
  Widget build(BuildContext context) {
    if (at < 0 || at >= steps.length) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    final said = isStopped
        ? strings('strategy.parts.stage.stopped', {'stage': steps[at]})
        : strings('strategy.parts.stage.at', {
            'stage': steps[at],
            'n': formats.count(at + 1),
            'of': formats.count(steps.length),
          });

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Semantics(
          label: isNamedAbove ? said : null,
          excludeSemantics: true,
          child: Row(
            spacing: Space.one,
            children: [
              for (final (index, _) in steps.indexed)
                Expanded(
                  child: Container(
                    height: Space.two,
                    decoration: bead(
                      context,
                      index > at
                          ? context.hues.track
                          : isStopped
                          ? context.shades.text3
                          : index < at
                          ? context.hues.teal.hue
                          : context.hues.sky.hue,
                    ),
                  ),
                ),
            ],
          ),
        ),
        if (!isNamedAbove) Text(said, style: context.type.bodyMedium),
      ],
    );
  }
}

/// The hue of what the law says: teal where nothing is in the way, amber where part is open, coral where something stands
/// there. What nobody looked into is an outline.
HueStep? hueOfLaw(Object? state, Spectrum hues) => switch (state) {
  'clear' => hues.teal,
  'blocked' => hues.coral,
  'partly_known' => hues.amber,
  _ => null,
};

/// What the compliance center says about a plan: `{state, said, blockers, conditions, costs, references, as_of}`. It is
/// read there, and never decided here. What stands in the way is said whole; what has to be met, what it costs and where
/// it is written down are a row each with how many there are, and open on them.
class LawCard extends StatelessWidget {
  const LawCard(
    this.standing, {
    super.key,
    this.title,
    this.onTap,
    this.opens,
    this.isInItsRow = false,
  });

  final Map<String, dynamic> standing;

  final String? title;

  /// It lies under a row that says whose law this is and how it stands, and does not say it again.
  final bool isInItsRow;

  /// Opens it in the compliance center, where it is theirs.
  final VoidCallback? onTap;

  /// Opens what a reference names, or null where it is not theirs. Such a one is named and is no link.
  final VoidCallback? Function(String? link)? opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    String t(String key) => strings('strategy.parts.law.$key');
    final state = '${standing['state'] ?? 'not_researched'}';
    final conditions = sentencesOf(strings, standing['conditions']);
    final costs = [for (final cost in listOf(standing['costs'])) mapOf(cost)];
    final references = [
      for (final one in listOf(standing['references']).map(mapOf))
        if (inLanguage(strings, one['title'], one['title_ar']) case final name?)
          (isolated(name), opens?.call(one['link'] as String?)),
    ];
    Widget part(String key, int count, List<Widget> rows) =>
        FoldRow(name: t(key), figureText: formats.count(count), within: (_) => ShortList(rows));

    final says = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!isInItsRow)
          Row(
            spacing: Space.two,
            children: [
              PointLight(hueOfLaw(state, context.hues)),
              Flexible(child: Text(t('states.$state'), style: context.type.titleMedium)),
            ],
          ),
        if (sentenceOf(strings, standing['said']) case final said?) ProseText(said),
        SaidLines(standing['blockers'], title: t('blockers'), isInTheWay: true),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (conditions.isNotEmpty)
              part('conditions', conditions.length, [
                for (final one in conditions)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: Space.one),
                    child: ProseText(one),
                  ),
              ]),
            if (costs.isNotEmpty)
              part('costs', costs.length, [
                // A name, its amount and what is said of it are one thing, apart from the next.
                for (final (index, cost) in costs.indexed)
                  Padding(
                    padding: EdgeInsets.only(top: index == 0 ? 0 : Space.four),
                    child: CenterFigure(
                      label: sentenceOf(strings, cost['what']) ?? '',
                      figure: {'metric': cost['metric']},
                      kind: MetricKind.money,
                    ),
                  ),
              ]),
            if (references.isNotEmpty)
              part('references', references.length, [
                for (final (name, open) in references)
                  EntryRow(name: name, onTap: open, goesOn: open != null),
              ]),
          ],
        ),
        if (standing['as_of'] case final String day) Freshness(asOf: day),
        if (onTap case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(t('open'), onPressed: open),
          ),
      ],
    );

    return isInItsRow ? says : Tile(title: title ?? t('title'), child: says);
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
