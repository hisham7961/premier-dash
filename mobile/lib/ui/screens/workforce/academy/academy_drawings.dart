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

/// How far a paper is: nothing on it yet, added, its words confirmed, in use, or no longer used.
enum PaperStands { empty, added, confirmed, used, over }

/// A sheet with its corner turned. The further the paper is, the more of the sheet is there: an outline, a breath of its
/// hue, half of it, the whole; one that is no longer used is an outline again.
class PaperSheet extends StatelessWidget {
  const PaperSheet({
    super.key,
    required this.stands,
    this.hasLines = true,
    this.isChosen = false,
    this.fold = 20,
    this.child,
  });

  final PaperStands stands;

  /// There are words on it: they are its lines.
  final bool hasLines;
  final bool isChosen;

  /// How much of its corner is turned.
  final double fold;
  final Widget? child;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Sheet(context, stands, hasLines: hasLines, isChosen: isChosen, fold: fold),
    child: child,
  );
}

class _Sheet extends Painted {
  _Sheet(
    super.context,
    this.stands, {
    required this.hasLines,
    required this.isChosen,
    required this.fold,
  }) : isRight = Directionality.of(context) == TextDirection.rtl;

  final PaperStands stands;
  final bool hasLines;
  final bool isChosen;
  final double fold;
  final bool isRight;

  @override
  List<Object?> get drawn => [stands, hasLines, isChosen, fold, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final corner = math.min(Corner.small, size.width / 6);
    final round = Radius.circular(corner);
    final sheet = Path()
      ..moveTo(corner, 0)
      ..lineTo(size.width - fold, 0)
      ..lineTo(size.width, fold)
      ..lineTo(size.width, size.height - corner)
      ..arcToPoint(Offset(size.width - corner, size.height), radius: round)
      ..lineTo(corner, size.height)
      ..arcToPoint(Offset(0, size.height - corner), radius: round)
      ..lineTo(0, corner)
      ..arcToPoint(Offset(corner, 0), radius: round)
      ..close();
    final turned = Path()
      ..moveTo(size.width - fold, 0)
      ..lineTo(size.width - fold, fold)
      ..lineTo(size.width, fold)
      ..close();
    final isQuiet = stands == PaperStands.empty || stands == PaperStands.over;
    final line = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = isChosen ? 2.5 : 1.5
      ..strokeJoin = StrokeJoin.round
      ..color = isChosen
          ? shades.text
          : isQuiet
          ? shades.text.withValues(alpha: 0.42)
          : own.hue;
    // What lies under it does not shine through.
    if (stands != PaperStands.empty) canvas.drawPath(sheet, Paint()..color = shades.tile);
    final whole = switch (stands) {
      PaperStands.used => 1.0,
      PaperStands.confirmed || PaperStands.added => 0.24,
      _ => 0.0,
    };
    if (whole > 0) canvas.drawPath(sheet, Paint()..color = own.hue.withValues(alpha: whole));
    if (stands == PaperStands.confirmed) {
      canvas
        ..save()
        ..clipPath(sheet)
        ..drawRect(
          Rect.fromLTRB(0, size.height / 2, size.width, size.height),
          Paint()..color = own.hue,
        )
        ..restore();
    }
    canvas
      ..drawPath(sheet, line)
      ..drawPath(turned, Paint()..color = whole == 1 ? own.deep : shades.tile)
      ..drawPath(turned, line);
    if (!hasLines) return;
    final (margin, step) = (size.width * 0.2, size.height * 0.14);
    for (final (at, wide) in const [(0, 0.5), (1, 0.6), (2, 0.55), (3, 0.34)]) {
      final y = size.height * 0.37 + at * step;
      final from = isRight ? size.width - margin : margin;
      final long = size.width * wide;
      final isOnHue = whole == 1 || (stands == PaperStands.confirmed && y > size.height / 2);
      canvas.drawLine(
        Offset(from, y),
        Offset(isRight ? from - long : from + long, y),
        Paint()
          ..strokeWidth = 1.5
          ..color = isOnHue
              ? own.on
              : isQuiet
              ? shades.text.withValues(alpha: 0.42)
              : own.hue,
      );
    }
  }
}

/// Papers side by side, the first where the reading begins, each over the next as far as they have no room beside each
/// other. The one the finger stands on is lifted out of them; what it is, the page says.
class PapersLaid extends StatelessWidget {
  const PapersLaid(this.papers, {super.key, required this.chosen, required this.onChoose});

  final List<PaperStands> papers;
  final int chosen;
  final ValueChanged<int> onChoose;

  static const _high = 92.0;
  static const _lift = 14.0;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    int turned(int at) => isRight ? papers.length - 1 - at : at;

    return ExcludeSemantics(
      child: LayoutBuilder(
        builder: (context, room) {
          const wide = 70.0;
          final step = papers.length < 2
              ? 0.0
              : math.min((room.maxWidth - wide) / (papers.length - 1), wide + Space.two);
          Widget sheet(int at) => AnimatedPositionedDirectional(
            duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.quick,
            start: at * step,
            top: at == chosen ? 0 : _lift,
            width: wide,
            height: _high,
            child: PaperSheet(stands: papers[at], isChosen: at == chosen, fold: 18),
          );

          return Align(
            alignment: AlignmentDirectional.centerStart,
            child: SizedBox(
              width: wide + step * (papers.length - 1),
              child: Finger(
                count: papers.length,
                chosen: turned(chosen),
                onChoose: (at) => onChoose(turned(at)),
                child: SizedBox(
                  height: _high + _lift,
                  child: Stack(
                    children: [
                      for (var at = papers.length - 1; at >= 0; at--)
                        if (at != chosen) sheet(at),
                      sheet(chosen),
                    ],
                  ),
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// A test as it went, one exercise beside the other: what was right in it stands over the line, what was wrong hangs
/// under it, a piece for each thing that was looked at. One that was not run is an outline over the line. The finger goes
/// along them; which one it stands on is told by the page.
class WentStrip extends StatelessWidget {
  const WentStrip(this.exercises, {super.key, required this.chosen, required this.onChoose});

  /// How it went, and of how many things that were compared how many were right.
  final List<({Went went, int right, int wrong})> exercises;
  final int chosen;
  final ValueChanged<int> onChoose;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    int turned(int at) => isRight ? exercises.length - 1 - at : at;
    final (up, down) = _reach(exercises);

    return ExcludeSemantics(
      child: Finger(
        count: exercises.length,
        chosen: turned(chosen),
        onChoose: (at) => onChoose(turned(at)),
        child: CustomPaint(
          painter: _WentPainter(context, exercises, chosen, isRight),
          size: Size(double.infinity, (up + down) * _WentPainter.storey + 14),
        ),
      ),
    );
  }

  /// The highest over the line and the deepest under it.
  static (int, int) _reach(List<({Went went, int right, int wrong})> all) => (
    all.fold(1, (most, one) => math.max(most, one.right)),
    all.fold(0, (most, one) => math.max(most, one.went == Went.wrong ? math.max(1, one.wrong) : 0)),
  );
}

class _WentPainter extends Painted {
  _WentPainter(super.context, this.exercises, this.chosen, this.isRight);

  static const storey = 14.0;

  final List<({Went went, int right, int wrong})> exercises;
  final int chosen;
  final bool isRight;

  @override
  List<Object?> get drawn => [...exercises, chosen, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final (up, _) = WentStrip._reach(exercises);
    final line = up * storey + 4;
    final slot = math.min(size.width / exercises.length, 34.0);
    final wide = math.max(4.0, slot - (slot > 14 ? 6 : 3));
    final long = slot * exercises.length;
    canvas.drawLine(
      Offset(isRight ? size.width - long : 0, line),
      Offset(isRight ? size.width : long, line),
      Paint()
        ..strokeWidth = 1
        ..color = shades.text.withValues(alpha: 0.32),
    );
    for (final (at, one) in exercises.indexed) {
      final from = at * slot + (slot - wide) / 2;
      final left = isRight ? size.width - from - wide : from;
      if (at == chosen) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTRB(left - 3, 0, left + wide + 3, size.height),
            const Radius.circular(Corner.mark),
          ),
          Paint()..color = shades.text.withValues(alpha: 0.18),
        );
      }
      RRect piece(int step, {required bool isUnder}) => RRect.fromRectAndRadius(
        Rect.fromLTWH(
          left,
          isUnder ? line + 4 + step * storey : line - 4 - (step + 1) * storey + 3,
          wide,
          storey - 3,
        ),
        const Radius.circular(Corner.mark / 2),
      );
      if (one.went == Went.notTried) {
        canvas.drawRRect(
          piece(0, isUnder: false).deflate(0.5),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1
            ..color = shades.text.withValues(alpha: 0.7),
        );
        continue;
      }
      for (var step = 0; step < math.max(one.right, one.went == Went.right ? 1 : 0); step++) {
        canvas.drawRRect(piece(step, isUnder: false), Paint()..color = own.hue);
      }
      for (var step = 0; step < math.max(one.wrong, one.went == Went.wrong ? 1 : 0); step++) {
        canvas.drawRRect(piece(step, isUnder: true), Paint()..color = hues.coral.hue);
      }
    }
  }
}
