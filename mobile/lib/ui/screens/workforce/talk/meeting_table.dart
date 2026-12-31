/// The table of a meeting: what it is about lies on it, and whoever takes part sits round it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart' hide openPage;
import '../parts/who.dart';

/// One place at the table.
typedef Seat = ({
  Somebody who,

  /// They sat down, or gave their part: a whole ring. A thin one is for whoever was asked in and did not come.
  bool came,

  /// What they did, under the name.
  String? did,
  VoidCallback? onTap,
});

class MeetingTable extends StatelessWidget {
  const MeetingTable({
    super.key,
    required this.seats,
    required this.top,
    this.places = 0,
    this.onFree,
    this.leaves = false,
  });

  final List<Seat> seats;

  /// What lies on the table.
  final Widget top;

  /// So many places stand at it from the first moment, whoever sits there.
  final int places;

  /// A press on a place nobody has.
  final VoidCallback? onFree;

  /// A press on somebody takes them from the table again.
  final bool leaves;

  static const double _face = 52;
  static const double _wide = 76;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final all = [
      for (final seat in seats) _taken(context, strings, seat),
      for (var free = seats.length; free < places; free++) _free(context),
    ];
    // The first half behind the table, the others before it.
    final half = (all.length / 2).ceil();
    Widget side(Iterable<Widget> of) => Wrap(
      alignment: WrapAlignment.spaceEvenly,
      spacing: Space.two,
      runSpacing: Space.two,
      children: [...of],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (half > 0) side(all.take(half)),
        Tile(block: (hues) => hues.sky, child: top),
        if (all.length > half) side(all.skip(half)),
      ],
    );
  }

  Widget _taken(BuildContext context, Strings strings, Seat seat) {
    final (:who, :came, :did, :onTap) = seat;
    final shades = context.shades;
    final corner = who.isAi ? _face * 0.34 : Corner.pill;
    final quiet = context.type.bodySmall?.copyWith(color: shades.text2, fontSize: TypeStep.zero);
    final name = who.name(strings);
    final comma = strings.isArabic ? '، ' : ', ';

    return Semantics(
      button: onTap != null,
      label: leaves
          ? strings('workforce.phone.talk.standsUp', {'name': name})
          : [name, who.being(strings), ?did].join(comma),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: SizedBox(
          // Large letters get a wider seat, three of which still stand beside each other on a small phone.
          width: MediaQuery.textScalerOf(context).scale(_wide).clamp(_wide, 92),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              Stack(
                clipBehavior: Clip.none,
                children: [
                  Container(
                    padding: const EdgeInsets.all(Space.one),
                    decoration: bead(
                      context,
                      null,
                      corner: corner,
                      edge: came ? context.hues.sky.hue : shades.text3,
                      width: came ? 2.5 : 1,
                    ),
                    child: WhoFace(who, size: _face, isMarked: !leaves),
                  ),
                  if (leaves)
                    PositionedDirectional(
                      top: -2,
                      end: -4,
                      child: Container(
                        padding: const EdgeInsets.all(3),
                        decoration: bead(context, shades.bone),
                        child: Icon(Signs.close, size: 12, color: shades.onBone),
                      ),
                    ),
                ],
              ),
              Text(
                name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                textAlign: TextAlign.center,
                style: context.type.bodySmall,
              ),
              if (did != null) Text(did, textAlign: TextAlign.center, style: quiet),
            ],
          ),
        ),
      ),
    );
  }

  /// Heard by nobody: whom to ask in is asked by its own piece under the table.
  Widget _free(BuildContext context) => ExcludeSemantics(
    child: InkWell(
      onTap: onFree,
      borderRadius: BorderRadius.circular(Corner.pill),
      child: Container(
        width: _face + 2 * Space.one,
        height: _face + 2 * Space.one,
        alignment: Alignment.center,
        decoration: bead(context, null, edge: context.shades.text3),
        child: Icon(Signs.add, size: 18, color: context.shades.text3),
      ),
    ),
  );
}
