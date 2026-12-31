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

/// A sentence of the server as the name of a row: it runs the way of the reader's language, also where it
/// begins with a name in the other one.
String sentenceRow(Strings strings, String said) =>
    strings.isArabic ? asSaid(strings, said) : '\u2066$said\u2069';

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
            what: sentenceRow(strings, sentenceOf(strings, one['said']) ?? ''),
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

/// Cheaper than before is coral, dearer teal, as beside our own price; what moved no price is an outline.
HueStep? hueOfChange(BuildContext context, Json one) => switch (shareOf(one['percent'])) {
  null || 0 => null,
  < 0 => context.hues.coral,
  _ => context.hues.teal,
};

/// What moved at them, day after day: a price that fell hangs under the line and one that rose stands on it,
/// as far as it moved. The one that is held is told over the drawing, the newest at first.
class ChangesInTime extends StatefulWidget {
  const ChangesInTime(this.changes, {super.key, required this.reader});

  /// The newest first, as the server gives them.
  final List<Json> changes;
  final RivalReader reader;

  @override
  State<ChangesInTime> createState() => _ChangesInTimeState();
}

class _ChangesInTimeState extends State<ChangesInTime> {
  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = [
      for (final one in widget.changes.reversed)
        if (shareOf(one['percent']) != null) one,
    ];
    final at = (_chosen ?? all.length - 1).clamp(0, all.length - 1);
    final one = all[at];
    final open = widget.reader.tap(context, '/strategy/changes?change=${one['id']}');

    return Tile(
      rank: Rank.lead,
      title: strings('strategy.phone.rivals.moved'),
      about: seenOf(context, one),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: Text(
              sentenceRow(strings, sentenceOf(strings, one['said']) ?? ''),
              textAlign: readersEdge(context),
              style: context.type.headlineSmall,
            ),
          ),
          LayoutBuilder(
            builder: (context, room) => GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTapDown: (press) => setState(
                () => _chosen = (press.localPosition.dx / room.maxWidth * all.length).floor().clamp(
                  0,
                  all.length - 1,
                ),
              ),
              child: CustomPaint(
                size: Size(room.maxWidth, 128),
                painter: _Moves(
                  [for (final each in all) shareOf(each['percent'])!.toDouble()],
                  [for (final each in all) sentenceOf(strings, each['said']) ?? ''],
                  at,
                  (
                    dayOf(context, all.first['seen_on']) ?? '',
                    dayOf(context, all.last['seen_on']) ?? '',
                  ),
                  context,
                ),
              ),
            ),
          ),
          if (open != null)
            AtStart(WordLink.on(rivalSays(context, 'changes.effect'), onPressed: open)),
        ]),
      ),
    );
  }
}

class _Moves extends Painted {
  _Moves(this.moves, this.says, this.chosen, this.ends, super.context);

  final List<double> moves;
  final List<String> says;
  final int chosen;
  final (String, String) ends;

  @override
  List<Object?> get drawn => [chosen, ends, ...moves];

  Rect _at(int index, Size size) {
    final (most, least) = (moves.fold(0.0, math.max), moves.fold(0.0, math.min));
    final room = size.height - line - 20;
    final whole = math.max(most - least, 1);
    final nought = 14 + room * most / whole;
    final step = size.width / moves.length;
    final wide = math.min(step - 6, 26.0);
    final far = moves[index] / whole * room;
    final left = step * index + (step - wide) / 2;

    return Rect.fromLTRB(
      left,
      math.min(nought, nought - far),
      left + wide,
      math.max(nought, nought - far),
    );
  }

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, said) in says.indexed) (_at(index, size).inflate(4), said),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final first = _at(0, size);
    final nought = moves.first < 0 ? first.top : first.bottom;
    for (final (index, move) in moves.indexed) {
      final hue = move < 0 ? hues.coral : hues.teal;
      canvas.drawRRect(
        RRect.fromRectAndRadius(_at(index, size), const Radius.circular(Corner.mark)),
        Paint()..color = index == chosen ? hue.hue : hue.hue.withValues(alpha: 0.4),
      );
    }
    canvas.drawLine(
      Offset(0, nought),
      Offset(size.width, nought),
      Paint()
        ..color = shades.text2
        ..strokeWidth = 2,
    );
    final foot = size.height - line;
    words(canvas, ends.$1, Offset(0, foot), align: TextAlign.left);
    words(canvas, ends.$2, Offset(size.width, foot), align: TextAlign.right);
  }
}
