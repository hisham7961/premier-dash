/// A change at a competitor where it leads: what moved, from what to what, and the way to what it means for us.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../office/brief_points.dart' show asSaid;
import '../parts/said.dart';
import 'rival_words.dart';
import 'rivals_drawn.dart';

/// When a change was seen, and on which day before that it was not there yet.
String seenOf(BuildContext context, Json one) {
  final day = dayOf(context, one['seen_on']);

  return switch (dayOf(context, one['was_seen_on'])) {
    final before? => rivalSays(context, 'changes.seenBetween', {'day': day, 'before': before}),
    null => rivalSays(context, 'changes.seenOn', {'day': day}),
  };
}

/// The changes that weighed most lately, one at a time, each with what a price was and is.
class LatelyChanged extends StatelessWidget {
  const LatelyChanged(this.changes, {super.key, required this.reader, this.grip, this.title});

  final List<Json> changes;
  final RivalReader reader;
  final Cuts? grip;
  final String? title;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final named = title ?? strings('strategy.phone.rivals.lately');

    return Matters(
      [
        for (final one in changes)
          Matter(
            key: one['id'] as Object,
            what: asSaid(strings, sentenceOf(strings, one['said']) ?? ''),
            due: seenOf(context, one),
            figure: PriceMoved.of(context, one),
            onOpen: reader.tap(context, '/strategy/changes?change=${one['id']}'),
          ),
      ],
      title: named,
      emptySays: rivalSays(context, 'directory.noNews'),
      grip: grip,
      onAll: reader.tap(context, '/strategy/changes'),
    );
  }
}

/// An offer of ours with one item of theirs that compares with it.
typedef PricePair = ({Json offer, Json cell});

/// Every pair of a comparison that has a distance, the one farthest under ours first.
List<PricePair> pairsOf(List<Json> rows) => [
  for (final row in rows)
    for (final cell in rowsOf(row['cells']))
      if (cell['state'] == 'compares' && shareOf(mapOf(cell['pair'])['percent']) != null)
        (offer: mapOf(row['offer']), cell: cell),
]..sort((a, b) => percentOfPair(a).compareTo(percentOfPair(b)));

double percentOfPair(PricePair one) => shareOf(mapOf(one.cell['pair'])['percent'])!.toDouble();

/// How far from ours the farthest of them lies: the scale all of them are drawn on.
double widestOf(List<PricePair> pairs) =>
    [for (final one in pairs) percentOfPair(one).abs()].fold(0, math.max);

/// One of theirs beside one of ours: how far apart, drawn from our price, and the two amounts on the basis
/// both share.
class PairLane extends StatelessWidget {
  const PairLane(
    this.pair, {
    super.key,
    required this.name,
    required this.widest,
    this.onTap,
    this.isLed = false,
  });

  final PricePair pair;
  final String name;
  final double widest;
  final VoidCallback? onTap;

  /// It is what its page leads with.
  final bool isLed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final both = mapOf(pair.cell['pair']);
    final match = mapOf(pair.cell['match']);
    final isUnsure = mapOf(match['state'])['value'] == 'suggested';

    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ProseText(name, style: isLed ? context.type.bodySmall : context.type.titleSmall),
            Text(
              farFromOurs(context, both['percent']),
              textAlign: readersEdge(context),
              style: isLed ? FigureSize.high.style(context) : context.type.titleMedium,
            ),
            FromOurs(percentOfPair(pair), widest: widest, isUnsure: isUnsure),
            ProseText(
              rivalSays(context, 'compare.basis', {
                'basis': codedOf(strings, both['basis']),
                'ours': moneyOf(both['ours']),
                'theirs': moneyOf(both['theirs']),
              }),
              style: context.type.bodySmall,
            ),
            if (isUnsure || pair.cell['is_far_off'] == true)
              ProseText(
                beside(strings, [
                  if (isUnsure) codedOf(strings, match['state']),
                  if (pair.cell['is_far_off'] == true) rivalSays(context, 'compare.farOff'),
                ]),
                style: context.type.bodySmall?.copyWith(color: context.hues.amber.ink),
              ),
          ],
        ),
      ),
    );
  }
}

/// The prices of one competitor beside ours, on one scale.
class PricesBesideOurs extends StatelessWidget {
  const PricesBesideOurs(this.pairs, {super.key, required this.reader, this.grip});

  final List<PricePair> pairs;
  final RivalReader reader;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final widest = widestOf(pairs);
    final party = pairs.firstOrNull?.cell['party_id'];
    final compare = reader.tap(context, '/strategy/comparisons?rivals=$party');

    return Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Text(
                strings('strategy.phone.rivals.besideOurs'),
                style: context.type.titleSmall,
              ),
            ),
            for (final one in pairs)
              PairLane(
                one,
                widest: widest,
                name: switch (mapOf(one.cell['item'])) {
                  final item => isolated(inLanguage(strings, item['name'], item['name_ar']) ?? ''),
                },
                onTap: reader.tap(
                  context,
                  '/strategy/competitors/$party?tab=items&item=${mapOf(one.cell['item'])['id']}',
                ),
              ),
            if (compare != null)
              AtStart(WordLink.on(rivalSays(context, 'one.compare'), onPressed: compare)),
          ],
        ),
      ),
    );
  }
}

/// A way on stands where the reader begins, and not in the middle of its piece.
class AtStart extends StatelessWidget {
  const AtStart(this.child, {super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      Align(alignment: AlignmentDirectional.centerStart, child: child);
}
