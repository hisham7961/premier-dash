/// The places of the app, under the thumb: a bar that floats over the foot of a phone, a dock along
/// the side of anything wider, and beside either of them whose figures are being read.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'rows.dart' show NameText;
import 'signs.dart';
import 'touch.dart';

/// One place of the app: its name, its icon, and how much waits there.
typedef Place = ({String name, IconData sign, int count});

/// The words of the bar grow with the text of the phone, as far as a bar can.
TextScaler _scaler(BuildContext context) =>
    MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.35);

/// What floats: a pill with a ring of the page around it, so that what runs beneath never touches it.
BoxDecoration _floats(Shades shades, Color ground, double corner) => BoxDecoration(
  color: ground,
  borderRadius: BorderRadius.circular(corner),
  boxShadow: [
    BoxShadow(color: shades.page, spreadRadius: 6),
    const BoxShadow(
      color: Color(0x4D000000),
      offset: Offset(0, 10),
      blurRadius: 30,
      spreadRadius: 6,
    ),
  ],
);

/// The bar of a phone. [beside] stands next to it: whose figures these are.
class PlaceBar extends StatelessWidget {
  const PlaceBar({
    super.key,
    required this.places,
    required this.chosen,
    required this.onChoose,
    this.beside,
  });

  final List<Place> places;
  final int chosen;
  final ValueChanged<int> onChoose;
  final Widget? beside;

  static const double _inset = 6;

  /// How high the bar stands with the text as large as the reader has it.
  static double heightOf(BuildContext context) =>
      math.max(68, 2 * _inset + 34 + _scaler(context).scale(TypeStep.zero) * 1.5 + 4);

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final foot = MediaQuery.viewPaddingOf(context).bottom;

    return Padding(
      padding: EdgeInsets.fromLTRB(12, 0, 12, math.max(14, foot)),
      child: SizedBox(
        height: heightOf(context),
        child: Row(
          spacing: 14,
          children: [
            Expanded(
              child: DecoratedBox(
                decoration: _floats(shades, shades.up, 34),
                child: Padding(
                  padding: const EdgeInsets.all(_inset),
                  child: LayoutBuilder(
                    builder: (context, room) => Row(children: _shared(context, room.maxWidth)),
                  ),
                ),
              ),
            ),
            ?beside,
          ],
        ),
      ),
    );
  }

  /// Every place gets as much of the bar as its name needs. Where the names do not all fit, only the
  /// chosen place shows its own; the others still say theirs to whoever hears the page.
  List<Widget> _shared(BuildContext context, double width) {
    final style = context.type.labelMedium!.copyWith(fontSize: TypeStep.zero);
    final wide = [
      for (final place in places)
        _width(place.name, style, _scaler(context), Directionality.of(context)) + 8,
    ];
    final all = wide.fold(0.0, (sum, one) => sum + one);
    final fits = all <= width;
    final spare = fits ? (width - all) / places.length : 0.0;
    final own = math.min(math.max(wide[chosen] + 8, 58.0), width * 0.45);

    return [
      for (final (index, place) in places.indexed)
        SizedBox(
          width: fits
              ? wide[index] + spare
              : index == chosen
              ? own
              : (width - own) / (places.length - 1),
          child: PlaceKey(
            place,
            isChosen: index == chosen,
            isNamed: fits || index == chosen,
            says: MaterialLocalizations.of(context)
                .tabLabel(tabIndex: index + 1, tabCount: places.length),
            onTap: () => onChoose(index),
          ),
        ),
    ];
  }

  static double _width(String words, TextStyle style, TextScaler scaler, TextDirection direction) {
    final line = TextPainter(
      text: TextSpan(text: words, style: style),
      textDirection: direction,
      textScaler: scaler,
      maxLines: 1,
    )..layout();
    final width = line.width;
    line.dispose();

    return width.ceilToDouble();
  }
}

/// One place of the bar or the dock. The chosen one is bone.
class PlaceKey extends StatelessWidget {
  const PlaceKey(
    this.place, {
    super.key,
    required this.isChosen,
    required this.onTap,
    this.isNamed = true,
    this.says,
  });

  final Place place;
  final bool isChosen;
  final bool isNamed;

  /// Which of how many it is.
  final String? says;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = isChosen ? shades.onBone : shades.text2;
    final key = AnimatedContainer(
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.quick,
      curve: spring,
      decoration: BoxDecoration(
        color: isChosen ? shades.bone : shades.bone.withValues(alpha: 0),
        borderRadius: BorderRadius.circular(28),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Stack(
            clipBehavior: Clip.none,
            children: [
              Icon(place.sign, size: 22, color: ink),
              if (place.count > 0)
                PositionedDirectional(
                  top: -2,
                  end: -5,
                  child: Container(
                    width: 9,
                    height: 9,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: shades.signal),
                  ),
                ),
            ],
          ),
          if (isNamed)
            Text(
              place.name,
              maxLines: 1,
              softWrap: false,
              overflow: TextOverflow.ellipsis,
              textScaler: _scaler(context),
              style: context.type.labelMedium?.copyWith(
                fontSize: TypeStep.zero,
                height: 1.5,
                color: ink,
              ),
            ),
        ],
      ),
    );

    return Semantics(
      container: true,
      button: true,
      selected: isChosen,
      label: [place.name, ?says].join('\n'),
      onTap: onTap,
      child: Tooltip(
        message: place.name,
        excludeFromSemantics: true,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          excludeFromSemantics: true,
          onTap: () {
            if (!isChosen) Feel.choose();
            onTap();
          },
          child: ExcludeSemantics(child: SizedBox.expand(child: key)),
        ),
      ),
    );
  }
}

/// Whose figures these are, under the thumb. A press opens the choice, a stroke along the line takes
/// the next one, and both are felt.
class WhoseKey extends StatefulWidget {
  const WhoseKey({
    super.key,
    required this.name,
    required this.says,
    required this.hint,
    required this.spoken,
    required this.next,
    required this.before,
    required this.onTap,
    required this.onStep,
    this.isWide = false,
  });

  /// Short enough to stand here. [spoken] is the whole of it.
  final String name;

  /// What the button is for.
  final String says;
  final String hint;
  final String spoken;

  /// What a stroke either way would bring, for whoever hears the page.
  final String next;
  final String before;
  final VoidCallback onTap;

  /// The next one along the line, or the one before.
  final ValueChanged<int> onStep;

  /// In the dock, over its whole width.
  final bool isWide;

  @override
  State<WhoseKey> createState() => _WhoseKeyState();
}

class _WhoseKeyState extends State<WhoseKey> {
  /// How far the finger has gone, and which way the last one came in.
  double _gone = 0;
  int _way = 1;

  void _step(int way) {
    Feel.choose();
    setState(() => _way = way);
    widget.onStep(way);
  }

  void _let(DragEndDetails _) {
    final gone = _gone;
    setState(() => _gone = 0);
    if (gone.abs() < 24) return;
    // The next one lies where the line goes on, and is pulled in from there.
    final rtl = Directionality.of(context) == TextDirection.rtl;
    _step((gone < 0) == rtl ? -1 : 1);
  }

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final still = MediaQuery.disableAnimationsOf(context);
    final way = Directionality.of(context) == TextDirection.rtl ? -_way : _way;

    return Semantics(
      container: true,
      button: true,
      label: widget.says,
      hint: widget.hint,
      value: widget.spoken,
      increasedValue: widget.next,
      decreasedValue: widget.before,
      onIncrease: () => _step(1),
      onDecrease: () => _step(-1),
      onTap: widget.onTap,
      child: ExcludeSemantics(
        child: Tooltip(
          message: widget.spoken,
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: () {
              Feel.choose();
              widget.onTap();
            },
            onHorizontalDragUpdate: (drag) => setState(() => _gone += drag.delta.dx),
            onHorizontalDragEnd: _let,
            onHorizontalDragCancel: () => setState(() => _gone = 0),
            child: Container(
              width: widget.isWide ? double.infinity : 76,
              constraints: const BoxConstraints(minHeight: 68),
              clipBehavior: Clip.antiAlias,
              // In the rail of a window nothing runs beneath it.
              decoration: widget.isWide
                  ? BoxDecoration(color: shades.bone, borderRadius: BorderRadius.circular(34))
                  : _floats(shades, shades.bone, 34),
              alignment: Alignment.center,
              child: Transform.translate(
                offset: Offset(_gone.clamp(-28.0, 28.0) * 0.6, 0),
                child: AnimatedSwitcher(
                  duration: still ? Duration.zero : Time.base,
                  switchInCurve: spring,
                  transitionBuilder: (child, coming) => FadeTransition(
                    opacity: coming,
                    child: SlideTransition(
                      position: Tween(
                        begin: Offset(
                          child.key == ValueKey(widget.name) ? way * 0.6 : way * -0.6,
                          0,
                        ),
                        end: Offset.zero,
                      ).animate(coming),
                      child: child,
                    ),
                  ),
                  child: Padding(
                    key: ValueKey(widget.name),
                    padding: const EdgeInsets.symmetric(horizontal: 6),
                    child: MediaQuery.withNoTextScaling(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Signs.upDown, size: 16, color: shades.onBone),
                          NameText(
                            widget.name,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            textAlign: TextAlign.center,
                            style: context.type.labelMedium?.copyWith(
                              fontSize: MediaQuery.textScalerOf(context)
                                  .clamp(maxScaleFactor: 1.15)
                                  .scale(TypeStep.zero),
                              height: 1.25,
                              color: shades.onBone,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// The dock of a wide window: the same places from the top down, and whose figures these are at its foot.
class Dock extends StatelessWidget {
  const Dock({
    super.key,
    required this.places,
    required this.chosen,
    required this.onChoose,
    this.beside,
  });

  final List<Place> places;
  final int chosen;
  final ValueChanged<int> onChoose;
  final Widget? beside;

  static const double width = 104;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final high = 34 + _scaler(context).scale(TypeStep.zero) * 1.5 + 18;

    return SafeArea(
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(12, 12, 0, 14),
        child: SizedBox(
          width: width - 12,
          child: LayoutBuilder(
            builder: (context, room) => SingleChildScrollView(
              child: ConstrainedBox(
                constraints: BoxConstraints(minHeight: room.maxHeight),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    DecoratedBox(
                      decoration: BoxDecoration(
                        color: shades.tile,
                        borderRadius: BorderRadius.circular(34),
                      ),
                      child: Padding(
                        padding: const EdgeInsets.all(6),
                        child: Column(
                          spacing: 4,
                          children: [
                            for (final (index, place) in places.indexed)
                              SizedBox(
                                height: high,
                                child: PlaceKey(
                                  place,
                                  isChosen: index == chosen,
                                  says: MaterialLocalizations.of(context)
                                      .tabLabel(tabIndex: index + 1, tabCount: places.length),
                                  onTap: () => onChoose(index),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                    if (beside != null)
                      Padding(padding: const EdgeInsets.only(top: 24), child: beside),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
