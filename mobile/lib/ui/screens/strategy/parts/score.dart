/// A score: the figure, how much of it is known and how sure it is, beside a rose of its parts, each as wide as it weighs and
/// as long as it stands. What stands in its way comes under them, and the parts one by one in a fold.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;
import 'charts.dart' show Petal, Rose, hueOfPart;
import 'lights.dart';
import 'said.dart';
import 'words.dart' show beside;

class ScoreCard extends StatefulWidget {
  const ScoreCard({
    super.key,
    required this.score,
    required this.title,
    required this.partName,
    this.confidence,
    this.asOf,
    this.stale,
    this.rank = Rank.usual,
    this.grip,
    this.about = const [],
    this.measure,
    this.foot = const [],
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

  /// Where the score leads its page: the piece is named for whom it is of, [about] says who that is, and [measure] what
  /// the figure counts.
  final Rank rank;
  final Cuts? grip;
  final List<Widget> about;
  final String? measure;
  final List<Widget> foot;

  @override
  State<ScoreCard> createState() => _ScoreCardState();
}

class _ScoreCardState extends State<ScoreCard> {
  /// The petal the finger holds.
  int? _held;

  double get _wide => widget.rank == Rank.lead ? 164 : 132;

  // What is written on the piece takes its inks from the ground it stands on.
  @override
  Widget build(BuildContext context) => Tile(
    title: widget.title,
    rank: widget.rank,
    grip: widget.grip,
    child: Builder(builder: _within),
  );

  Widget _within(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.score.$key', args);
    final score = widget.score;
    final value = pointsText(strings, score['value']);
    final parts = [for (final part in listOf(score['parts'])) mapOf(part)];
    // Two parts are said sooner than drawn, and what weighs nothing has no place in the round.
    final isDrawn = parts.length > 2 && parts.every((one) => (shareOf(one['weight']) ?? 0) > 0);
    final says = [
      if (widget.measure case final name?) Text(name, style: context.type.titleSmall),
      // A score that cannot be worked out is no nought. The reason stands in its place.
      if (value == null)
        ProseText(
          sentenceOf(strings, score['why_none']) ?? t('none'),
          style: context.type.titleMedium,
        )
      else
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: Text(t('of', {'value': value}), style: context.type.headlineMedium),
        ),
      // Under the score a bar would be read as the score. Where the reason says it all, once is enough.
      if (value != null || score['why_none'] == null) Coverage(score['coverage'], isPlain: true),
      if (widget.asOf != null || widget.stale != null && widget.stale != false)
        Freshness(asOf: widget.asOf, stale: widget.stale),
      if (widget.confidence case final sure?) ConfidenceNote(sure),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ...widget.about,
        LayoutBuilder(
          builder: (context, room) {
            final words = Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: says,
            );
            if (!isDrawn) return words;
            final isBeside = room.maxWidth - _wide > MediaQuery.textScalerOf(context).scale(160);

            return isBeside
                ? Row(
                    spacing: Space.four,
                    children: [
                      Expanded(child: words),
                      SizedBox(width: _wide, child: _rose(strings, parts)),
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      words,
                      Center(
                        child: SizedBox(width: _wide * 1.4, child: _rose(strings, parts)),
                      ),
                    ],
                  );
          },
        ),
        if (_held case final held? when held < parts.length)
          _part(strings, parts[held], place: isDrawn ? held : null),
        SaidLines(score['blockers'], title: t('blockers'), isInTheWay: true),
        if (parts.isNotEmpty)
          FoldRow(
            name: t('parts'),
            figureText: Formats(strings.locale.languageCode).count(parts.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                quietly(context, [t('note')]),
                for (final (place, part) in parts.indexed)
                  _part(strings, part, place: isDrawn ? place : null),
              ],
            ),
          ),
        ...widget.foot,
        if (widget.grip case final grip?) AboveGrip(grip),
      ],
    );
  }

  Widget _rose(Strings strings, List<Map<String, dynamic>> parts) => Rose(
    [
      for (final one in parts)
        Petal(
          name: widget.partName('${one['key']}'),
          weight: shareOf(one['weight'])!.toDouble(),
          value: shareOf(one['value'])?.toDouble(),
        ),
    ],
    says: beside(strings, [
      for (final one in parts)
        '${widget.partName('${one['key']}')} '
            '${pointsText(strings, one['value']) ?? strings('strategy.parts.score.notKnown')}',
    ]),
    middle: null,
    chosen: _held,
    onChoose: (place) => setState(() => _held = place),
  );

  /// One part with its light, the hue of its petal, or its bar where no petals are drawn.
  Widget _part(Strings strings, Map<String, dynamic> part, {required int? place}) {
    final value = shareOf(part['value']);

    return EntryRow(
      name: widget.partName('${part['key']}'),
      lead: place == null
          ? null
          : PointLight(value == null ? null : hueOfPart(place, context.hues)),
      figureText: pointsText(strings, part['value']) ?? strings('strategy.parts.score.notKnown'),
      about: part['weight'] == null
          ? null
          : beside(strings, [
              strings('strategy.parts.score.weight', {
                'weight': pointsText(strings, part['weight']),
              }),
              if (pointsText(strings, part['contribution']) case final gives?)
                strings('strategy.parts.score.gives', {'points': gives}),
            ]),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (place == null && value != null)
            ExcludeSemantics(
              child: Bullet(value: value.toDouble(), of: 100, high: Space.two),
            ),
          quietly(context, [sentenceOf(strings, part['missing'])]),
        ],
      ),
    );
  }
}
