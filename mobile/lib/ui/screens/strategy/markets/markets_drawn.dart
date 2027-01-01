/// The markets as they are seen first: what we know of each that is followed, a dot for a thing, and the first that is
/// worth a look with its answer.
library;

import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/compliance_pieces.dart' show ActBar;
import '../parts/charts.dart' show Bead, Beads;
import '../parts/coded.dart' show wordOf;
import '../parts/said.dart' show sentencesOf;
import '../parts/words.dart' show PartsBelow;
import 'market_desk.dart';
import 'markets_screens.dart';

int factsOf(Json one) => countOfNumber(one['facts']);
int gapsOf(Json one) => countOfNumber(one['gaps']);

/// Somebody wrote something down about it, or a gap was found in it.
bool isKnown(Json one) => factsOf(one) + gapsOf(one) > 0;

/// A place is on record for it, and not the region it lies in.
bool lacksRegion(Json one) => switch (mapOrNull(one['place'])) {
  final place? => mapOrNull(place['region']) == null,
  null => false,
};

/// What a market is where that is not a country, where it lies, and what the profile leaves out of it.
String? aboutMarket(
  MarketDesk desk,
  Json one, {
  bool saysRelation = false,
  bool saysNoRegion = false,
}) {
  final words = [
    desk.formats.facts(
      amidLines(
        [
          if (saysRelation) desk.label(one['relation']),
          if (wordOf(one['kind']) != 'country') desk.label(one['kind']),
          if (mapOrNull(mapOf(one['place'])['region']) case final region?)
            isolated(desk.name(region))
          else if (saysNoRegion && lacksRegion(one))
            desk.t('list.noRegion'),
          if (mapOrNull(one['parent']) case final parent?)
            desk.t('list.within', {'name': named(desk.name(parent))}),
          desk.label(one['buyers']),
        ].nonNulls.where((said) => said.isNotEmpty),
      ),
    ),
    ?leftOutText(desk, one),
  ].where((line) => line.isNotEmpty);

  return words.isEmpty ? null : words.join('\n');
}

/// How much is known of a market, in words. Of a suggestion it is said as well that no gap was found: whoever answers it
/// weighs that somebody looked.
String knownOf(MarketDesk desk, Json one) => desk.formats.facts([
  factsOf(one) == 0 ? desk.t('list.noFacts') : desk.many('list.known', factsOf(one)),
  if (gapsOf(one) > 0 || wordOf(one['state']) == 'suggested') desk.many('market.gaps', gapsOf(one)),
]);

/// What leads: every followed market of which something is known, a lane each on one measure, those where the company
/// sells first. A full dot is a thing that was written down, a ring a gap that was found there.
class MarketLanes extends StatelessWidget {
  const MarketLanes(
    this.markets, {
    super.key,
    required this.desk,
    this.count,
    this.grip,
    this.saysNoRegion = false,
    this.noneHasRegion = false,
  });

  final List<Json> markets;
  final MarketDesk desk;

  /// How many are followed in all, once that is known.
  final int? count;
  final Cuts? grip;

  /// A lane without a region says so beside others that have one; where none has, that is said once over all.
  final bool saysNoRegion;
  final bool noneHasRegion;

  /// So many marks stand in a lane before one of them is several, and then in every lane.
  static const _most = 18;

  @override
  Widget build(BuildContext context) {
    final each = max(
      1,
      (markets.fold(0, (most, one) => max(most, factsOf(one) + gapsOf(one))) / _most).ceil(),
    );
    int marks(int of) => of == 0 ? 0 : max(1, (of / each).round());
    final relations = <String, List<Json>>{};
    for (final one in markets) {
      (relations[wordOf(one['relation'])] ??= []).add(one);
    }
    final order = relations.keys.toList()
      ..sort((one, other) => (other == 'present' ? 1 : 0) - (one == 'present' ? 1 : 0));

    return Tile(
      title: desk.t('list.followed'),
      about: count == null && !noneHasRegion
          ? null
          : desk.formats.facts([
              if (count != null) desk.many('list.count', count!),
              if (noneHasRegion) desk.t('list.noRegion'),
            ]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final (facts, gaps) = (context.hues.sky, context.hues.amber);

          return PartsBelow(spacing: Space.two, [
            for (final relation in order) ...[
              Text(
                desk.label(relations[relation]!.first['relation']) ?? '',
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
              for (final one
                  in relations[relation]!..sort(
                    (one, other) =>
                        factsOf(other) * 1000 + gapsOf(other) - factsOf(one) * 1000 - gapsOf(one),
                  ))
                EntryRow(
                  name: desk.name(one),
                  about: aboutMarket(desk, one, saysNoRegion: saysNoRegion),
                  figure: Text(knownOf(desk, one), style: context.type.bodySmall),
                  beneath: isKnown(one)
                      ? Beads(size: 14, [
                          for (var at = 0; at < marks(factsOf(one)); at++) (facts, Bead.done),
                          for (var at = 0; at < marks(gapsOf(one)); at++) (gaps, Bead.ahead),
                        ])
                      : null,
                  onTap: desk.tap(context, '/strategy/markets/${one['id']}'),
                ),
            ],
            if (markets.any(isKnown))
              AboveGrip(
                grip,
                child: Wrap(
                  spacing: Space.three,
                  runSpacing: Space.one,
                  children: [
                    _key(context, (facts, Bead.done), desk.t('list.facts')),
                    if (markets.any((one) => gapsOf(one) > 0))
                      _key(context, (gaps, Bead.ahead), desk.t('pages.gaps')),
                    if (each > 1)
                      Text(
                        desk.t('phone.dot', {'n': desk.count(each)}),
                        style: context.type.bodySmall,
                      ),
                  ],
                ),
              )
            else if (grip != null)
              AboveGrip(grip),
          ]);
        },
      ),
    );
  }

  Widget _key(BuildContext context, (HueStep, Bead) mark, String words) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.one,
    children: [
      Beads(size: 12, [mark]),
      Flexible(child: Text(words, style: context.type.bodySmall)),
    ],
  );
}

/// The first market nobody has answered: what speaks for it, and whether it is followed.
class WorthALook extends StatelessWidget {
  const WorthALook(this.one, {super.key, required this.desk, this.count, this.grip});

  final Json one;
  final MarketDesk desk;
  final int? count;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: desk.mayFollow ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(
            [desk.t('list.suggested'), if (count case final n?) desk.count(n)].join(' '),
            style: context.type.titleSmall,
          ),
        ),
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.25,
          child: NameText(desk.name(one), style: context.type.titleLarge),
        ),
        for (final line in [
          desk.formats.facts([
            desk.label(one['kind']),
            amidLine(desk.label(one['relation'])),
            if (mapOrNull(one['parent']) case final parent?)
              desk.t('list.within', {'name': named(desk.name(parent))}),
            desk.label(one['buyers']),
          ]),
          ?leftOutText(desk, one),
        ])
          Text(line, style: context.type.bodySmall),
        for (final why in sentencesOf(desk.strings, one['because'])) ProseText(why),
        Text(knownOf(desk, one), style: context.type.bodySmall),
        ProseText(desk.t('list.suggestedNote'), style: context.type.bodySmall),
        if (desk.mayFollow)
          ActBar(first: followMarket(desk, one), others: [setMarketAside(desk, one)]),
        if (desk.tap(context, '/strategy/markets/${one['id']}') case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(desk.t('phone.openMarket'), onPressed: open),
          ),
      ]),
    ),
  );
}
