/// What crossed a border, drawn: the documents of a period at the line of one country, and the way of a single supply
/// from one end to the other. Solid is settled or known, hatched and open is not.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'market_pieces.dart' show ListNarrowing;

/// A parcel for each document: beyond the line what was sent out, before it what came in, and on it, hatched, what nobody
/// has settled. A heap narrows the rows beneath. What the page leads with has no count here; a direction nothing took is
/// named once under the drawing.
class BorderGate extends StatelessWidget {
  const BorderGate(this.counts, {super.key, required this.home, this.led, this.grip});

  final Map<String, int> counts;

  /// The country whose border it is, where the company has one on record.
  final String? home;

  /// The direction whose count and name stand over the drawing already.
  final String? led;
  final Cuts? grip;

  static const _inside = ['import', 'domestic'];
  static const _outside = ['export', 'between_other_countries'];

  /// The most parcels a reader still takes in.
  static const _most = 60;

  int _count(String direction) => counts[direction] ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Three places beside each other want names that fit a third of the line.
    final isRoomy = MediaQuery.textScalerOf(context).scale(1) < 1.3;
    final all = counts.values.fold(0, (sum, one) => sum + one);
    final each = const [
      1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, //
    ].firstWhere((n) => all / n <= _most, orElse: () => 1000);
    final none = [
      for (final one in directions)
        if (one != 'undetermined' && _count(one) == 0) strings('legal.crossBorder.direction.$one'),
    ];
    String side(String key) =>
        home == null ? '' : strings('legal.crossBorder.supply.$key', {'country': named(home)});
    List<Widget> heaps(List<String> of) => [
      for (final one in of)
        if (_count(one) > 0)
          _Heap(one, count: _count(one), all: all, each: each, isLed: isRoomy && one == led),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (isRoomy)
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _Place(side('inside'), heaps(_inside))),
                Expanded(
                  child: Stack(
                    alignment: Alignment.topCenter,
                    children: [
                      Positioned.fill(
                        child: Center(child: Container(width: 3, color: context.shades.text2)),
                      ),
                      if (_count('undetermined') > 0)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: Space.four),
                          child: Center(child: heaps(const ['undetermined']).single),
                        ),
                    ],
                  ),
                ),
                Expanded(child: _Place(side('outside'), heaps(_outside), isBeyond: true)),
              ],
            ),
          )
        else
          for (final one in [..._inside, 'undetermined', ..._outside]) ...heaps([one]),
        AboveGrip(
          grip,
          child: SmallWords([
            if (each > 1) strings('look.dot', {'n': formatsOf(context).count(each)}),
            if (none.isNotEmpty)
              '${together(strings, [for (final (at, name) in none.indexed) at == 0 ? name : amidLine(name)])}: '
                  '${amidLine(strings('legal.crossBorder.dealing.none'))}',
          ]),
        ),
      ],
    );
  }
}

class _Place extends StatelessWidget {
  const _Place(this.name, this.heaps, {this.isBeyond = false});

  final String name;
  final List<Widget> heaps;
  final bool isBeyond;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: isBeyond ? CrossAxisAlignment.end : CrossAxisAlignment.start,
    spacing: Space.two,
    children: [
      Text(
        name,
        textAlign: isBeyond ? TextAlign.end : TextAlign.start,
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      ),
      ...heaps,
    ],
  );
}

class _Heap extends StatelessWidget {
  const _Heap(
    this.direction, {
    required this.count,
    required this.all,
    required this.each,
    required this.isLed,
  });

  final String direction;
  final int count;

  /// How many documents there are together, and how many of them one parcel stands for.
  final int all;
  final int each;
  final bool isLed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = strings('legal.crossBorder.direction.$direction');
    final figure = isolated(formatsOf(context).count(count));
    final list = ListNarrowing.of(context);
    final isChosen = list.narrowed['direction'] == direction;
    final isOpen = direction == 'undetermined';
    final parcels = math.max(1, (count / each).round());
    // Many of them are small, so that a heap stays inside its third of the line.
    final (side, gap) = all / each > 24 ? (10.0, 2.0) : (16.0, 3.0);
    final room = (MediaQuery.sizeOf(context).width - Space.eight) / 3 - 2 * Space.one;
    final across = math
        .sqrt(parcels * 1.6)
        .ceil()
        .clamp(2, math.max(2, ((room + gap) / (side + gap)).floor()));
    final hue = switch (direction) {
      'export' || 'between_other_countries' => context.hues.sky.hue,
      _ => context.hues.mute.hue,
    };

    void choose() {
      Feel.choose();
      list.narrow({'direction': isChosen ? '' : direction});
    }

    return Semantics(
      button: true,
      selected: isChosen,
      label: '$name: $figure',
      excludeSemantics: true,
      onTap: choose,
      child: InkWell(
        onTap: choose,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
          padding: const EdgeInsets.all(Space.one),
          // On the line the heap has the ground of the piece behind it, so the line runs into it and out again.
          decoration: BoxDecoration(
            color: isChosen ? Ground.raised(context) : null,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: isOpen ? CrossAxisAlignment.center : CrossAxisAlignment.start,
            children: [
              for (var row = 0; row * across < parcels; row++)
                Padding(
                  padding: EdgeInsets.only(top: row == 0 ? 0 : gap),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: gap,
                    children: [
                      for (var at = row * across; at < math.min(parcels, (row + 1) * across); at++)
                        Container(
                          width: side,
                          height: side,
                          decoration: bead(
                            context,
                            isOpen ? Ground.raised(context) : hue,
                            corner: 3,
                          ),
                          child: isOpen
                              ? Hatched(
                                  radius: BorderRadius.circular(3),
                                  step: 4,
                                  color: context.shades.text,
                                )
                              : null,
                        ),
                    ],
                  ),
                ),
              if (!isLed)
                Padding(
                  padding: const EdgeInsets.only(top: Space.two),
                  child: Text.rich(
                    TextSpan(
                      children: [
                        TextSpan(text: '$figure ', style: context.type.titleMedium),
                        TextSpan(text: name),
                      ],
                    ),
                    style: context.type.bodySmall,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// One end of a way: the place, or null where nobody knows it, and whether a person said it or the books do.
typedef WayEnd = ({String? place, String? role, bool isByPeople});

/// From one end to the other. A place a person recorded is whole, one out of the books is a ring, and one nobody knows is
/// broken off. The line between is whole once it is settled.
class SupplyWay extends StatelessWidget {
  const SupplyWay({
    super.key,
    required this.from,
    required this.to,
    this.isWhole = false,
    this.over,
    this.isOverByPeople = true,
    this.hue,
  });

  final WayEnd from;
  final WayEnd to;
  final bool isWhole;

  /// What goes that way, over the line.
  final String? over;
  final bool isOverByPeople;
  final HueStep Function(Spectrum hues)? hue;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colour = (hue ?? (Spectrum hues) => hues.sky)(context.hues).hue;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    Widget mark(WayEnd end, {double size = 18}) => Container(
      width: size,
      height: size,
      decoration: bead(
        context,
        end.place != null && end.isByPeople ? colour : null,
        edge: end.place == null ? context.shades.edge : colour,
        width: size / 6,
      ),
    );
    Widget said(WayEnd end, {required bool isLast}) => MergeSemantics(
      child: Column(
        crossAxisAlignment: isLast ? CrossAxisAlignment.end : CrossAxisAlignment.start,
        children: [
          if (end.role case final role?)
            Text(role, style: quiet, textAlign: isLast ? TextAlign.end : TextAlign.start),
          Text(
            end.place == null ? strings('legal.crossBorder.supply.notSaid') : isolated(end.place!),
            textAlign: isLast ? TextAlign.end : TextAlign.start,
            style: end.place == null
                ? context.type.bodyMedium?.copyWith(color: context.shades.text2)
                : context.type.titleSmall,
          ),
          if (end.place != null && end.role != null)
            Semantics(
              label: strings(
                end.isByPeople
                    ? 'legal.crossBorder.supply.byPeople'
                    : 'legal.crossBorder.supply.fromBooks',
              ),
            ),
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (over case final words?)
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            spacing: Space.two,
            children: [
              mark((place: words, role: null, isByPeople: isOverByPeople), size: 10),
              Flexible(child: Text(words, style: context.type.titleSmall)),
            ],
          ),
        Row(
          spacing: Space.one,
          children: [
            mark(from),
            Expanded(
              child: isWhole
                  ? Container(height: 4, decoration: bead(context, colour))
                  : SizedBox(
                      height: 6,
                      child: Hatched(
                        radius: BorderRadius.circular(Corner.pill),
                        step: 5,
                        color: context.shades.text2,
                      ),
                    ),
            ),
            mark(to),
          ],
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Expanded(child: said(from, isLast: false)),
            Expanded(child: said(to, isLast: true)),
          ],
        ),
      ],
    );
  }
}

/// The ends of a record as its countries stand, with nothing said of who recorded them.
WayEnd endOf(Strings strings, Json countries, String field) =>
    (place: countryName(strings, countries[field]), role: null, isByPeople: true);
