/// What a record is asked for, thing by thing, and how each of them stands.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import 'drawing.dart';

/// How one thing stands that a record is asked for.
enum Asked {
  /// On record, and somebody checked it.
  held,

  /// On record, and nobody checked it.
  unchecked,

  /// On record, and kept from this reader.
  withheld,

  /// On record, and not enough.
  short,

  /// Not on record.
  missing,
}

/// A mark for each thing a record is asked for: whole where it holds, a ring where nobody checked it, hatched where it is
/// withheld, coral where it falls short, and an empty place where there is nothing. Beside a name they stand in one line as
/// wide as they are; [isLead] is the drawing of a piece and takes all of its width.
class AskedMarks extends StatelessWidget {
  const AskedMarks(this.states, {super.key, this.isLead = false});

  final List<Asked> states;
  final bool isLead;

  /// Of the counts of a part, in the order they are drawn.
  static List<Asked> of(int Function(String count) counts) => [
    for (final (state, count) in const [
      (Asked.held, 'on_record'),
      (Asked.unchecked, 'to_check'),
      (Asked.withheld, 'withheld'),
      (Asked.short, 'falls_short'),
      (Asked.missing, 'not_recorded'),
    ])
      for (var n = 0; n < counts(count); n++) state,
  ];

  static const _gap = 4.0;

  @override
  Widget build(BuildContext context) {
    if (states.isEmpty) return const SizedBox.shrink();
    if (!isLead) {
      return ExcludeSemantics(
        child: CustomPaint(
          painter: _Marks(context, states, across: states.length),
          size: Size(states.length * (10 + _gap) - _gap, 18),
        ),
      );
    }

    return ExcludeSemantics(
      child: LayoutBuilder(
        builder: (context, room) {
          // One line of them where each is still as wide as a finger's nail, and two or three where they are many.
          final lines = math.max(1, (states.length * 20 / room.maxWidth).ceil());
          const high = 34.0;

          return CustomPaint(
            painter: _Marks(context, states, across: (states.length / lines).ceil()),
            size: Size(room.maxWidth, lines * (high + _gap) - _gap),
          );
        },
      ),
    );
  }
}

class _Marks extends Painted {
  _Marks(super.context, this.states, {required this.across})
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Asked> states;

  /// How many stand in one line.
  final int across;
  final bool isRight;

  @override
  List<Object?> get drawn => [...states, across, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = AskedMarks._gap;
    final lines = (states.length / across).ceil();
    final wide = (size.width - gap * (across - 1)) / across;
    final high = (size.height - gap * (lines - 1)) / lines;

    for (final (at, state) in states.indexed) {
      final from = (at % across) * (wide + gap);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(
          isRight ? size.width - from - wide : from,
          (at ~/ across) * (high + gap),
          wide,
          high,
        ),
        Radius.circular(math.min(wide, high) / 2.5),
      );
      switch (state) {
        case Asked.held:
          canvas.drawRRect(area, Paint()..color = hues.teal.hue);
        case Asked.short:
          canvas.drawRRect(area, Paint()..color = hues.coral.hue);
        case Asked.withheld:
          notYet(canvas, area, color: hues.mute.hue);
        case Asked.unchecked:
          canvas.drawRRect(
            area.deflate(1),
            Paint()
              ..color = hues.sky.ink
              ..style = PaintingStyle.stroke
              ..strokeWidth = 2,
          );
        case Asked.missing:
          canvas.drawRRect(area, Paint()..color = shades.text.withValues(alpha: 0.13));
      }
    }
  }
}

/// The round mark of a step with its number or its sign: whole on [ground], and a [ring] where there is none yet.
class StepMark extends StatelessWidget {
  const StepMark({super.key, required this.ground, required this.ring, required this.child});

  final Color? ground;
  final Color ring;
  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    width: 30,
    height: 30,
    alignment: Alignment.center,
    decoration: BoxDecoration(
      color: ground,
      shape: BoxShape.circle,
      border: ground == null ? Border.all(color: ring, width: 1.5) : null,
    ),
    child: child,
  );
}
