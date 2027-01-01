/// What can be pressed. One main act on a page; the rest stand back.
library;

import 'package:material_ui/material_ui.dart';

import '../../theme/app_theme.dart';
import 'signs.dart';

enum ActKind {
  /// The one act this page is for, in the colour of the signal.
  main,

  /// The strongest of an ordinary group: bone.
  bone,

  /// Any other, on a ground of its own.
  usual,

  /// Words alone.
  plain,
}

/// A button in words, at least 44 high, with an icon in front where it helps.
///
/// While [isUnderWay] it keeps its place and its width, turns, and cannot be pressed twice.
class Act extends StatelessWidget {
  const Act(
    this.words, {
    super.key,
    required this.onPressed,
    this.kind = ActKind.usual,
    this.sign,
    this.after,
    this.isUnderWay = false,
    this.isWide = false,
    this.harms = false,
    this.isAtEdge = false,
  });

  /// Its words begin where the text over it begins, and keep to that edge where they break.
  final bool isAtEdge;

  final String words;
  final VoidCallback? onPressed;
  final ActKind kind;
  final IconData? sign;

  /// Behind the words: where a press leads.
  final IconData? after;
  final bool isUnderWay;

  /// Over the whole line, as the acts at the foot of a sheet.
  final bool isWide;

  /// Something is taken away or refused by it.
  final bool harms;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final (ground, ink) = switch (kind) {
      ActKind.main => (shades.signal, shades.onSignal),
      ActKind.bone => (shades.bone, shades.onBone),
      ActKind.usual => (shades.up, harms ? shades.critical : shades.text),
      ActKind.plain => (const Color(0x00000000), harms ? shades.critical : shades.text),
    };
    final off = onPressed == null;

    return TextButton(
      onPressed: isUnderWay ? () {} : onPressed,
      style: ButtonStyle(
        minimumSize: WidgetStatePropertyAll(Size(isWide ? double.infinity : 44, isWide ? 50 : 44)),
        padding: WidgetStatePropertyAll(
          EdgeInsetsDirectional.symmetric(
            horizontal: kind == ActKind.plain ? Space.three : 18,
            vertical: Space.two,
          ).copyWith(start: isAtEdge ? 0 : null),
        ),
        backgroundColor: WidgetStatePropertyAll(off && kind != ActKind.plain ? shades.up : ground),
        foregroundColor: WidgetStatePropertyAll(off ? shades.text3 : ink),
        textStyle: WidgetStatePropertyAll(
          context.type.labelLarge?.copyWith(fontSize: isWide ? TypeStep.two : TypeStep.one),
        ),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          if (isUnderWay)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: Space.two),
              child: SizedBox.square(
                dimension: 16,
                child: CircularProgressIndicator(strokeWidth: 2, color: ink),
              ),
            )
          else if (sign != null)
            Padding(
              padding: const EdgeInsetsDirectional.only(end: Space.two),
              child: Icon(sign, size: 18),
            ),
          Flexible(child: Text(words, textAlign: isAtEdge ? TextAlign.start : TextAlign.center)),
          if (after != null)
            Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.one),
              child: Icon(after, size: 16),
            ),
        ],
      ),
    );
  }
}

/// The words of an act that is being done, with a mark that turns in front of them.
class TurningWords extends StatelessWidget {
  const TurningWords(this.words, {super.key});

  final Widget words;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      SizedBox.square(
        dimension: 16,
        child: CircularProgressIndicator(
          strokeWidth: 2,
          color: DefaultTextStyle.of(context).style.color,
        ),
      ),
      Flexible(child: words),
    ],
  );
}

/// A button that is an icon in a circle. It always has words, for whoever hears the page or holds a finger on it.
class RoundAct extends StatelessWidget {
  const RoundAct(
    this.sign, {
    super.key,
    required this.says,
    required this.onPressed,
    this.size = 44,
    this.ground,
    this.ink,
    this.count = 0,
    this.isChosen = false,
  });

  final IconData sign;
  final String says;
  final VoidCallback? onPressed;
  final double size;
  final Color? ground;
  final Color? ink;

  /// How much waits behind it.
  final int count;
  final bool isChosen;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final button = IconButton(
      onPressed: onPressed,
      tooltip: says,
      iconSize: 20,
      padding: EdgeInsets.zero,
      constraints: BoxConstraints.tightFor(width: size, height: size),
      style: ButtonStyle(
        fixedSize: WidgetStatePropertyAll(Size.square(size)),
        backgroundColor: WidgetStatePropertyAll(isChosen ? shades.bone : ground ?? shades.tile),
        foregroundColor: WidgetStatePropertyAll(
          onPressed == null
              ? shades.text3
              : isChosen
              ? shades.onBone
              : ink ?? shades.text,
        ),
      ),
      icon: Icon(sign),
    );
    if (count == 0) return button;

    return Stack(
      clipBehavior: Clip.none,
      children: [
        button,
        PositionedDirectional(
          top: 0,
          end: 0,
          child: IgnorePointer(
            child: Container(
              constraints: const BoxConstraints(minWidth: 18, minHeight: 18),
              padding: const EdgeInsets.symmetric(horizontal: Space.one),
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: shades.signal,
                borderRadius: BorderRadius.circular(Corner.pill),
              ),
              child: Text(
                count > 99 ? '99+' : '$count',
                textScaler: TextScaler.noScaling,
                style: TextStyle(
                  color: shades.onSignal,
                  fontSize: TypeStep.zero,
                  height: 1.35,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// Words and a mark that open something, small beside a line. Where they lead on, the arrow of every way on stands
/// after them; what they open where it stands says whether it is open, in its mark and to whoever hears it.
class WordLink extends StatelessWidget {
  const WordLink(this.words, {super.key, required this.onPressed, this.sign})
    : isOnward = false,
      isOpen = null;

  const WordLink.on(this.words, {super.key, required this.onPressed, this.sign})
    : isOnward = true,
      isOpen = null;

  const WordLink.folds(this.words, {super.key, required bool this.isOpen, required this.onPressed})
    : isOnward = false,
      sign = null;

  final String words;
  final VoidCallback? onPressed;
  final IconData? sign;
  final bool isOnward;
  final bool? isOpen;

  @override
  Widget build(BuildContext context) {
    final act = Act(
      words,
      onPressed: onPressed,
      kind: ActKind.plain,
      isAtEdge: true,
      sign: switch (isOpen) {
        true => Signs.up,
        false => Signs.down,
        null => sign,
      },
      after: isOnward ? Signs.onward : null,
    );

    // Where its column stretches it, it still begins under the text over it and not in the middle.
    return Align(
      alignment: AlignmentDirectional.centerStart,
      widthFactor: 1,
      heightFactor: 1,
      child: isOpen == null
          ? act
          : MergeSemantics(
              child: Semantics(expanded: isOpen, child: act),
            ),
    );
  }
}
