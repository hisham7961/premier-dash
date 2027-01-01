/// One of a few, all of them on show. The chosen one is bone, and its ground slides to the next.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'more.dart';
import 'page/block.dart' show HueMark;
import 'tile.dart';
import 'touch.dart';

class Segments<T> extends StatelessWidget {
  const Segments({
    super.key,
    required this.choices,
    required this.chosen,
    required this.onChoose,
    this.isWide = false,
    this.ground,
  });

  /// What can be chosen, with its words. A count goes into the words.
  final List<(T, String)> choices;
  final T chosen;
  final ValueChanged<T> onChoose;

  /// Over the whole line, each as wide as the others.
  final bool isWide;
  final Color? ground;

  /// Round at the ends for one line, and no egg for a name that takes three.
  static const _shape = RoundedRectangleBorder(
    borderRadius: BorderRadius.all(Radius.circular(Corner.tile)),
  );

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final style = context.type.labelLarge!;
    final still = MediaQuery.disableAnimationsOf(context);

    Widget one(int at, {required bool fills, double most = double.infinity}) {
      final (value, words) = choices[at];
      final isChosen = value == chosen;

      return Semantics(
        inMutuallyExclusiveGroup: true,
        selected: isChosen,
        button: true,
        child: InkWell(
          onTap: isChosen
              ? null
              : () {
                  Feel.choose();
                  onChoose(value);
                },
          customBorder: _shape,
          child: AnimatedContainer(
            duration: still ? Duration.zero : Time.quick,
            curve: spring,
            constraints: BoxConstraints(minHeight: 44, minWidth: 48, maxWidth: most),
            padding: EdgeInsets.symmetric(horizontal: fills ? Space.one : 14, vertical: Space.one),
            decoration: ShapeDecoration(
              color: isChosen ? shades.bone : shades.bone.withValues(alpha: 0),
              shape: _shape,
            ),
            // As wide as its words, and no wider because it might be.
            child: Align(
              widthFactor: fills ? null : 1,
              heightFactor: 1,
              child: Text(
                words,
                textAlign: TextAlign.center,
                style: style.copyWith(color: isChosen ? shades.onBone : shades.text2),
              ),
            ),
          ),
        ),
      );
    }

    return LayoutBuilder(
      builder: (context, room) {
        // Four words that do not fit beside each other are a line that is drawn sideways, not four halves.
        final scaler = MediaQuery.textScalerOf(context);
        double widthOf(String words) {
          final painter = TextPainter(
            text: TextSpan(text: words, style: style),
            textDirection: Directionality.of(context),
            textScaler: scaler,
          )..layout();
          final width = painter.width;
          painter.dispose();
          return width;
        }

        final each = [for (final (_, words) in choices) widthOf(words)];
        final widest = each.fold(0.0, (a, b) => a > b ? a : b);
        final fits =
            room.maxWidth.isFinite && (widest + Space.two) * choices.length <= room.maxWidth;
        final plate = ShapeDecoration(color: ground ?? Ground.raised(context), shape: _shape);
        // Names of unlike lengths that stand beside each other, but not in equal parts, share the line by their length.
        final all = each.fold(0.0, (sum, one) => sum + one + 2 * Space.three);
        if (isWide && (fits || room.maxWidth.isFinite && all <= room.maxWidth)) {
          return DecoratedBox(
            decoration: plate,
            child: Row(
              children: [
                for (final (at, width) in each.indexed)
                  Expanded(
                    flex: fits ? 1 : (width + 2 * Space.three).round(),
                    child: one(at, fills: true),
                  ),
              ],
            ),
          );
        }

        return ClipPath(
          clipper: const ShapeBorderClipper(shape: _shape),
          child: DecoratedBox(
            decoration: plate,
            child: MoreAside(
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    for (final (at, (value, _)) in choices.indexed)
                      InSight(
                        isChosen: value == chosen,
                        child: one(at, fills: false, most: math.max(48, room.maxWidth)),
                      ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

/// Draws a line of choices sideways until the chosen one is in sight.
class InSight extends StatefulWidget {
  const InSight({super.key, required this.isChosen, required this.child});

  final bool isChosen;
  final Widget child;

  @override
  State<InSight> createState() => _InSightState();
}

class _InSightState extends State<InSight> {
  @override
  void initState() {
    super.initState();
    if (widget.isChosen) _show(Duration.zero);
  }

  @override
  void didUpdateWidget(InSight old) {
    super.didUpdateWidget(old);
    if (widget.isChosen && !old.isChosen) _show(Time.base);
  }

  void _show(Duration within) => WidgetsBinding.instance.addPostFrameCallback((_) {
    if (!mounted) return;
    final line = Scrollable.maybeOf(context);
    final piece = context.findRenderObject();
    if (line == null || piece == null) return;
    line.position.ensureVisible(
      piece,
      alignment: 0.5,
      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : within,
      curve: spring,
    );
  });

  @override
  Widget build(BuildContext context) => widget.child;
}

/// One thing that is on or off among others that can be on with it: a filter.
class Choice extends StatelessWidget {
  const Choice(
    this.words, {
    super.key,
    required this.isOn,
    required this.onChange,
    this.sign,
    this.hue,
  });

  final String words;
  final bool isOn;
  final ValueChanged<bool>? onChange;
  final IconData? sign;

  /// The hue it has in the drawing over it, so that the line of choices is the key of that drawing.
  final HueStep Function(Spectrum hues)? hue;

  @override
  Widget build(BuildContext context) => FilterChip(
    // What does not fit beside its mark goes on beneath: a chip would let it fade out.
    label: Text(words, softWrap: true, maxLines: 4, overflow: TextOverflow.ellipsis),
    avatar: hue != null
        ? Center(child: HueMark(hue!, size: 10))
        : sign == null
        ? null
        : Icon(sign, size: 16, color: isOn ? context.shades.onBone : context.shades.text2),
    selected: isOn,
    onSelected: onChange == null
        ? null
        : (now) {
            Feel.choose();
            onChange!(now);
          },
  );
}
