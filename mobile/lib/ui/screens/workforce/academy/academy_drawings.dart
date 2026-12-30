/// The drawings of the academy: what each of an office has shown, side by side, and what one of them has.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';

/// Everybody of an office side by side, each as high as the skills it is there for: whole where a skill was passed for,
/// an empty bed where it was not. The finger goes along them; whom it stands on is told by the page.
class SkillTowers extends StatelessWidget {
  const SkillTowers(
    this.people, {
    super.key,
    required this.chosen,
    required this.onChoose,
    this.high = 124,
  });

  /// How many skills each has shown, and how many it is there for.
  final List<({int shown, int of})> people;
  final int chosen;
  final ValueChanged<int> onChoose;
  final double high;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    // The first of them stands where the reading begins.
    int turned(int at) => isRight ? people.length - 1 - at : at;

    return ExcludeSemantics(
      child: Finger(
        count: people.length,
        chosen: turned(chosen),
        onChoose: (at) => onChoose(turned(at)),
        child: CustomPaint(
          painter: _Towers(context, people, chosen, isRight),
          size: Size(double.infinity, high),
        ),
      ),
    );
  }
}

class _Towers extends Painted {
  _Towers(super.context, this.people, this.chosen, this.isRight);

  final List<({int shown, int of})> people;
  final int chosen;
  final bool isRight;

  @override
  List<Object?> get drawn => [...people, chosen, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 3.0;
    final most = people.fold(1, (most, one) => math.max(most, one.of));
    // A few of them do not become walls: each keeps the width of a tower.
    final slot = math.min(size.width / people.length, 38.0);
    final wide = math.max(3.0, slot - (slot > 16 ? 6 : 3));
    final storey = math.min((size.height - 8) / most, 12.0);
    for (final (at, one) in people.indexed) {
      final from = at * slot + (slot - wide) / 2;
      final left = isRight ? size.width - from - wide : from;
      if (at == chosen) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTRB(
              left - (slot - wide) / 2,
              size.height - storey * math.max(one.of, 1) - 8,
              left + wide + (slot - wide) / 2,
              size.height,
            ),
            const Radius.circular(Corner.mark),
          ),
          Paint()..color = shades.text.withValues(alpha: 0.18),
        );
      }
      for (var skill = 0; skill < one.of; skill++) {
        final bed = RRect.fromRectAndRadius(
          Rect.fromLTWH(left, size.height - 4 - (skill + 1) * storey + gap / 2, wide, storey - gap),
          Radius.circular(math.min(3, storey / 3)),
        );
        if (skill < one.shown) {
          canvas.drawRRect(bed, Paint()..color = own.hue);
        } else {
          canvas.drawRRect(
            bed.deflate(0.5),
            Paint()
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1
              ..color = shades.text.withValues(alpha: at == chosen ? 0.8 : 0.38),
          );
        }
      }
    }
  }
}

/// How an exercise went the last time.
enum Went { right, wrong, notTried }

/// Somebody in the ring of its exercises, each a part of it by its last answer.
class ExerciseRing extends StatelessWidget {
  const ExerciseRing(this.exercises, {super.key, this.middle, this.wide = 156, this.thick = 13});

  final List<Went> exercises;
  final Widget? middle;
  final double wide;

  /// How strong a part is that was tried.
  final double thick;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: wide,
    child: CustomPaint(
      painter: _Ring(context, exercises, thick),
      child: Center(child: middle),
    ),
  );
}

class _Ring extends Painted {
  _Ring(super.context, this.exercises, this.thick)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Went> exercises;
  final double thick;
  final bool isRight;

  @override
  List<Object?> get drawn => [...exercises, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    if (exercises.isEmpty) return;
    final area = Rect.fromLTWH(0, 0, size.width, size.height).deflate(thick / 2 + 1);
    final part = 2 * math.pi / exercises.length;
    final gap = math.min(part * 0.3, (thick / 3 + 1) / (area.width / 2));
    for (final (at, one) in exercises.indexed) {
      final from = isRight
          ? -math.pi / 2 - (at + 1) * part + gap / 2
          : -math.pi / 2 + at * part + gap / 2;
      final stroke = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = one == Went.notTried ? thick / 4 : thick
        ..color = switch (one) {
          Went.right => own.hue,
          Went.wrong => hues.coral.hue,
          Went.notTried => shades.text.withValues(alpha: 0.42),
        };
      canvas.drawArc(area, from, part - gap, false, stroke);
    }
  }
}

/// Names that belong together, as many on a line as there is room for: whole where they hold, an outline where they
/// do not yet.
class NamesHeld extends StatelessWidget {
  const NamesHeld(this.names, {super.key, this.isHeld = true});

  final List<String> names;
  final bool isHeld;

  @override
  Widget build(BuildContext context) {
    final own = InHue.of(context);

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        for (final name in names)
          DecoratedBox(
            decoration: BoxDecoration(
              color: isHeld ? own.hue.withValues(alpha: 0.22) : null,
              borderRadius: BorderRadius.circular(Corner.small),
              border: isHeld
                  ? null
                  : Border.all(color: context.shades.text.withValues(alpha: 0.24)),
            ),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
              child: Text(name, style: context.type.labelLarge),
            ),
          ),
      ],
    );
  }
}
