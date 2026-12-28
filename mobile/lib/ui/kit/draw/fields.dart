/// The small drawings that stand on a piece or on a block of colour: a course, a share as a hundred dots, one dot for
/// each of what is counted, what stands above and below the line, what was beside what is, and how often a goal fits
/// into what was reached.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../theme/app_theme.dart';
import '../hatch.dart';
import '../light.dart';
import 'drawing.dart';

/// Lays a painter over the width it is given and grows it once.
class _Drawn extends StatelessWidget {
  const _Drawn({required this.high, required this.says, required this.painter});

  final double high;
  final String says;
  final CustomPainter Function(BuildContext context, double done) painter;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: says,
    child: SizedBox(
      height: high,
      width: double.infinity,
      child: Once(builder: (context, done) => CustomPaint(painter: painter(context, done))),
    ),
  );
}

/// A course in small columns, the last one stronger. It carries no figures and is told as a whole.
class Course extends StatelessWidget {
  const Course(
    this.plots, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.high = 64,
  });

  final List<Plot> plots;
  final String says;
  final Measure measure;
  final double high;

  @override
  Widget build(BuildContext context) => _Drawn(
    high: high,
    says: says,
    painter: (context, done) => _Course(context, plots, measure, done),
  );
}

class _Course extends Painted {
  _Course(super.context, this.plots, this.measure, this.done);

  final List<Plot> plots;
  final Measure measure;
  final double done;

  @override
  List<Object?> get drawn => [...plots, done];

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in plots.indexed)
      (
        Rect.fromLTWH(index * size.width / plots.length, 0, size.width / plots.length, size.height),
        '${one.whole}: ${measure.write(one.value)}',
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (plots.isEmpty) return;
    final most = plots.fold(0.0, (most, one) => math.max(most, (one.at ?? 0).abs()));
    if (most == 0) return;
    final slot = size.width / plots.length;
    final wide = math.max(2.0, math.min(slot * 0.66, 18.0));
    for (final (index, one) in plots.indexed) {
      final value = one.at;
      if (value == null || value == 0) continue;
      final high = math.max(4.0, value.abs() / most * size.height * done);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(index * slot + (slot - wide) / 2, size.height - high, wide, high),
        Radius.circular(math.min(wide * 0.36, 6.0)),
      );
      if (value < 0) {
        notYet(canvas, area, color: hues.coral.hue);
      } else {
        column(canvas, area, hue: index == plots.length - 1 ? hues.lime : own, hasBead: false);
      }
    }
  }
}

/// A share as a hundred dots in five rows: those it holds are open rings where it is an estimate, whole where it is
/// known, and the rest lie quiet.
class ShareDots extends StatelessWidget {
  const ShareDots(this.percent, {super.key, required this.says, this.isEstimate = false});

  final double percent;
  final String says;
  final bool isEstimate;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final slot = math.min(room.maxWidth / 20, 13.0);

      return _Drawn(
        high: slot * 5,
        says: says,
        painter: (context, done) => _ShareDots(context, percent, isEstimate, slot, done),
      );
    },
  );
}

class _ShareDots extends Painted {
  _ShareDots(super.context, this.percent, this.isEstimate, this.slot, this.done)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final double percent;
  final bool isEstimate;
  final double slot;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [percent, isEstimate, slot, done, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final held = (percent.clamp(0, 100) * done).round();
    final wide = slot * 20;
    final across = size.width / 20;
    final ink = (hues.block == null ? own : hues.lime).hue;
    for (var n = 0; n < 100; n++) {
      final (line, place) = (n % 5, n ~/ 5);
      final x = (place + 0.5) * (wide < size.width ? across : slot);
      final at = Offset(isRight ? size.width - x : x, (line + 0.5) * slot);
      if (n >= held) {
        canvas.drawCircle(at, slot * 0.36, Paint()..color = hues.track);
      } else if (isEstimate) {
        canvas.drawCircle(
          at,
          slot * 0.30,
          Paint()
            ..color = ink
            ..style = PaintingStyle.stroke
            ..strokeWidth = slot * 0.2,
        );
      } else {
        canvas.drawCircle(at, slot * 0.38, Paint()..color = ink);
      }
    }
  }
}

/// One dot for each of what is counted, each kind in its own hue. Only for as many as can be told apart.
class CountDots extends StatelessWidget {
  const CountDots(this.kinds, {super.key, required this.says});

  /// The most that is drawn as dots. More of them are a figure and no field.
  static const int most = 240;

  final List<(String, int, HueStep Function(Spectrum hues))> kinds;
  final String says;

  int get _all => kinds.fold(0, (sum, one) => sum + one.$2);

  static double _slot(int all, double wide) {
    // As large as a finger tip where there are few of them, and never smaller than can be seen.
    for (var slot = 22.0; slot > 9; slot -= 1) {
      if ((all / (wide ~/ slot)).ceil() <= 6) return slot;
    }

    return 9;
  }

  @override
  Widget build(BuildContext context) => _all == 0 || _all > most
      ? const SizedBox.shrink()
      : LayoutBuilder(
          builder: (context, room) {
            final slot = _slot(_all, room.maxWidth);
            final rows = (_all / (room.maxWidth ~/ slot)).ceil();

            return _Drawn(
              high: rows * slot,
              says: says,
              painter: (context, done) => _CountDots(
                context,
                [for (final (_, count, hue) in kinds) (count, hue(context.hues))],
                slot,
                done,
              ),
            );
          },
        );
}

class _CountDots extends Painted {
  _CountDots(super.context, this.kinds, this.slot, this.done)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<(int, HueStep)> kinds;
  final double slot;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [
    for (final (count, hue) in kinds) ...[count, hue],
    slot,
    done,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final line = size.width ~/ slot;
    final across = size.width / line;
    final all = kinds.fold(0, (sum, one) => sum + one.$1);
    var n = 0;
    for (final (count, hue) in kinds) {
      final paint = Paint()..color = hue.hue;
      for (var one = 0; one < count; one++, n++) {
        final x = (n % line + 0.5) * across;
        final arrived = ((done * all * 1.15 - n) / (all * 0.15 + 1)).clamp(0.0, 1.0);
        canvas.drawCircle(
          Offset(isRight ? size.width - x : x, (n ~/ line + 0.5) * slot),
          slot * 0.40 * arrived,
          paint,
        );
      }
    }
  }
}

/// One pillar of [Pillars].
class Pillar {
  const Pillar(this.name, this.value, this.hue, {this.isBelow = false, this.isNotYet = false});

  final String name;

  /// Null where nobody knows, which is said and not drawn.
  final Decimal? value;
  final HueStep Function(Spectrum hues) hue;

  /// It is owed and not held, and hangs below the line.
  final bool isBelow;
  final bool isNotYet;

  bool get isDown => isBelow != (value?.negative ?? false);
  double get size => value == null ? 0 : double.parse('$value').abs();
}

/// What stands above the line and what hangs below it, on one scale, each with its figure at its end and its name on the
/// line.
class Pillars extends StatelessWidget {
  const Pillars(
    this.pillars, {
    super.key,
    required this.says,
    required this.unknown,
    this.measure = const Measure(),
    this.high = 148,
  });

  final List<Pillar> pillars;
  final String says;

  /// Written where a figure is not known.
  final String unknown;
  final Measure measure;
  final double high;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final names = _Pillars.namesOf(context, pillars, room.maxWidth);
      final line = MediaQuery.textScalerOf(context).scale(TypeStep.one) * 1.4;

      return _Drawn(
        high: high + 2 * line + 10,
        says: says,
        painter: (context, done) => _Pillars(context, pillars, measure, unknown, names, line, done),
      );
    },
  );
}

class _Pillars extends Painted {
  _Pillars(
    super.context,
    this.pillars,
    this.measure,
    this.unknown,
    this.names,
    this.figure,
    this.done,
  ) : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Pillar> pillars;
  final Measure measure;
  final String unknown;

  /// How high the names are, and a figure.
  final double names;
  final double figure;
  final double done;
  final bool isRight;

  static const _gap = 8.0;

  static TextPainter _name(BuildContext context, String name, double most) => TextPainter(
    text: TextSpan(
      text: name,
      style: context.type.bodySmall?.copyWith(height: 1.25, color: context.shades.text2),
    ),
    textAlign: TextAlign.center,
    textDirection: Directionality.of(context),
    textScaler: MediaQuery.textScalerOf(context),
  )..layout(maxWidth: most);

  static double namesOf(BuildContext context, List<Pillar> pillars, double wide) {
    final most = (wide - _gap * (pillars.length - 1)) / math.max(1, pillars.length);
    var high = 0.0;
    for (final one in pillars) {
      final line = _name(context, one.name, most);
      high = math.max(high, line.height);
      line.dispose();
    }

    return high;
  }

  @override
  List<Object?> get drawn => [
    for (final one in pillars) ...[one.name, '${one.value}', one.isBelow],
    done,
  ];

  double _slot(Size size) => (size.width - _gap * (pillars.length - 1)) / pillars.length;

  double _left(int index, Size size) {
    final slot = _slot(size);
    final x = index * (slot + _gap);

    return isRight ? size.width - x - slot : x;
  }

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in pillars.indexed)
      (
        Rect.fromLTWH(_left(index, size), 0, _slot(size), size.height),
        '${one.name}: ${one.value == null ? unknown : measure.write(one.value)}',
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final up = pillars
        .where((one) => !one.isDown)
        .fold(0.0, (most, one) => math.max(most, one.size));
    final down = pillars
        .where((one) => one.isDown)
        .fold(0.0, (most, one) => math.max(most, one.size));
    // Beside what hangs below the line there is room for the names of what stands on it.
    var scale = up + down == 0 ? 0.0 : (size.height - 2 * figure - 12) / (up + down);
    if (up > 0 && names + 8 > down * scale + figure) {
      scale = math.min((size.height - figure - names - 14) / up, scale);
    }
    final line = (up > 0 ? figure : 0) + up * scale + 2;
    final slot = _slot(size);
    for (final (index, one) in pillars.indexed) {
      final left = _left(index, size);
      final own = one.hue(hues);
      final high = math.max(one.size == 0 ? 0.0 : 6.0, one.size * scale * done);
      final middle = left + slot / 2;
      // The names stand under the line, and above it where the pillar hangs.
      final name = TextPainter(
        text: TextSpan(
          text: one.name,
          style: type.copyWith(height: 1.25, color: shades.text2),
        ),
        textAlign: TextAlign.center,
        textDirection: isRight ? TextDirection.rtl : TextDirection.ltr,
        textScaler: scaler,
      )..layout(maxWidth: slot);
      final foot = line + (one.isDown ? 0 : 7);
      if (one.isDown) {
        name.paint(canvas, Offset(middle - name.width / 2, line - 7 - name.height));
      } else {
        name.paint(canvas, Offset(middle - name.width / 2, foot));
      }
      name.dispose();
      if (one.value == null) {
        words(
          canvas,
          unknown,
          Offset(middle, line - figure - 4),
          widest: slot,
          color: shades.text3,
        );
        continue;
      }
      final area = RRect.fromRectAndRadius(
        one.isDown
            ? Rect.fromLTWH(left, line + 3, slot, high)
            : Rect.fromLTWH(left, line - 3 - high, slot, high),
        Radius.circular(math.min(18, high / 2)),
      );
      one.isNotYet
          ? notYet(canvas, area, color: own.hue)
          : column(canvas, area, hue: own, isDown: one.isDown, hasBead: false);
      words(
        canvas,
        measure.brief(one.value!),
        Offset(middle, one.isDown ? line + high + 5 : line - high - figure - 3),
        color: shades.text,
        isStrong: true,
        widest: slot + _gap,
      );
    }
    canvas.drawRect(Rect.fromLTWH(0, line - 0.5, size.width, 1), Paint()..color = shades.edge);
  }
}

/// What is, over what was: two bars on one scale, the older one weaker.
class WasNow extends StatelessWidget {
  const WasNow({
    super.key,
    required this.now,
    required this.was,
    required this.nowSays,
    required this.wasSays,
    required this.names,
  });

  final double now;
  final double was;
  final String nowSays;
  final String wasSays;

  /// What the two are called: now, before.
  final (String, String) names;

  @override
  Widget build(BuildContext context) {
    final most = math.max(now.abs(), was.abs());
    Widget bar(String name, String says, double value, HueStep hue, Color ink) => Semantics(
      container: true,
      label: '$name: $says',
      child: ExcludeSemantics(
        child: Row(
          spacing: Space.two,
          children: [
            SizedBox(
              width: MediaQuery.textScalerOf(context).scale(54),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                alignment: AlignmentDirectional.centerStart,
                child: Text(says, style: context.type.titleSmall, textDirection: TextDirection.ltr),
              ),
            ),
            Expanded(
              child: LayoutBuilder(
                builder: (context, room) => Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Container(
                    width: math.max(30, room.maxWidth * (most == 0 ? 0 : value.abs() / most)),
                    constraints: BoxConstraints(
                      minHeight: MediaQuery.textScalerOf(context).scale(24),
                    ),
                    alignment: AlignmentDirectional.centerStart,
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                    decoration: BoxDecoration(
                      color: hue.hue,
                      borderRadius: BorderRadius.circular(9),
                    ),
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      child: Text(name, style: context.type.labelMedium?.copyWith(color: ink)),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
    final (hues, shades) = (context.hues, context.shades);

    return Column(
      spacing: 6,
      children: [
        bar(names.$1, nowSays, now, hues.lime, shades.onBone),
        bar(names.$2, wasSays, was, hues.mute, shades.text),
      ],
    );
  }
}

/// How often the goal fits into what was reached: one capsule for each time, the last as full as it is. Up to a goal
/// that is not reached yet it is one capsule in ten parts, with a line where an even pace would stand.
class Capsules extends StatelessWidget {
  const Capsules(this.percent, {super.key, required this.says, this.pace, this.high = 48});

  final double percent;

  /// Where an even pace stands today, in percent of the goal.
  final double? pace;
  final String says;
  final double high;

  @override
  Widget build(BuildContext context) => _Drawn(
    high: high,
    says: says,
    painter: (context, done) => _Capsules(context, percent, pace, done),
  );
}

class _Capsules extends Painted {
  _Capsules(super.context, this.percent, this.pace, this.done)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final double percent;
  final double? pace;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [percent, pace, done, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final isWhole = percent > 100;
    // More than eight times over is written, and not drawn on.
    final parts = isWhole ? math.min(8, (percent / 100).ceil()) : 10;
    final each = isWhole ? 100.0 : 10.0;
    const gap = 6.0;
    final wide = math.min((size.width - gap * (parts - 1)) / parts, size.height * 1.5);
    final round = Radius.circular(math.min(wide, size.height) * 0.36);
    for (var n = 0; n < parts; n++) {
      final x = n * (wide + gap);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - x - wide : x, 0, wide, size.height),
        round,
      );
      final full = ((percent * done - n * each) / each).clamp(0.0, 1.0);
      if (full < 1) {
        canvas.drawRRect(area, Paint()..color = hues.track);
        hatch(canvas, area, color: hues.hatch.withValues(alpha: 0.55), step: 7);
      }
      if (full == 0) continue;
      canvas
        ..save()
        ..clipRRect(area)
        ..drawRect(
          Rect.fromLTRB(area.left, area.bottom - area.height * full, area.right, area.bottom),
          Paint()..shader = own.run().createShader(area.outerRect),
        )
        ..restore();
    }
    if (!isWhole && pace != null) {
      final x = size.width * (pace!.clamp(0, 100) / 100);
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromCenter(
            center: Offset(isRight ? size.width - x : x, size.height / 2),
            width: 3,
            height: size.height + 8,
          ),
          const Radius.circular(2),
        ),
        Paint()..color = shades.text,
      );
    }
  }
}

/// One thing with a day of its own, as days from today: below nought where the day has passed.
class DayOf {
  const DayOf(this.name, this.days, {required this.says});

  final String name;
  final int days;

  /// How far it is, in words.
  final String says;
}

/// What runs out, each on a line of its own from today to its day: to the left of today what is over, to the right
/// what is still to come. Today is the lime line.
class DaysAround extends StatelessWidget {
  const DaysAround(this.each, {super.key, required this.says});

  final List<DayOf> each;
  final String says;

  static const _line = 19.0;

  @override
  Widget build(BuildContext context) => _Drawn(
    high: each.length * _line + 14,
    says: '$says. ${each.map((one) => '${one.name}: ${one.says}').join('. ')}',
    painter: (context, done) => _DaysAround(context, each, done),
  );
}

class _DaysAround extends Painted {
  _DaysAround(super.context, this.each, this.done);

  final List<DayOf> each;
  final double done;

  @override
  List<Object?> get drawn => [
    for (final one in each) ...[one.name, one.days],
    done,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (each.isEmpty) return;
    const figure = 38.0;
    final past = each.fold(0, (most, one) => math.max(most, -one.days));
    final ahead = each.fold(0, (most, one) => math.max(most, one.days));
    final room = size.width - (past > 0 ? figure : 5) - (ahead > 0 ? figure : 5);
    final a = past + ahead == 0 ? 0.0 : room / (past + ahead);
    final today = (past > 0 ? figure : 5) + past * a;
    final high = (size.height - 14) / each.length;

    for (final (at, one) in each.indexed) {
      final y = 7 + (at + 0.5) * high;
      final isOver = one.days < 0;
      final hue = isOver ? hues.coral : hues.amber;
      final end = today + one.days * a * done;
      final area = RRect.fromRectAndRadius(
        Rect.fromLTRB(math.min(today, end), y - 5, math.max(today, end), y + 5),
        const Radius.circular(5),
      );
      if (one.days != 0) {
        canvas.drawRRect(
          area,
          Paint()
            ..shader = LinearGradient(
              begin: isOver ? Alignment.centerRight : Alignment.centerLeft,
              end: isOver ? Alignment.centerLeft : Alignment.centerRight,
              colors: [hue.deep.withValues(alpha: 0.35), hue.hue],
            ).createShader(area.outerRect),
        );
      }
      canvas.drawCircle(Offset(end, y), 6.5, Paint()..color = hue.lit);
      final words = _line(
        this,
        '${one.days}',
        step: TypeStep.zero,
        heft: FontWeight.w600,
        color: shades.text,
      );
      words.paint(canvas, Offset(isOver ? end - words.width - 11 : end + 11, y - words.height / 2));
    }
    canvas.drawLine(
      Offset(today, 1),
      Offset(today, size.height - 1),
      Paint()
        ..color = hues.lime.hue
        ..strokeWidth = 3
        ..strokeCap = StrokeCap.round,
    );
  }
}

/// The days of a week by how much of the whole fell on each, the strongest in the full colour of its matter.
class WeekShares extends StatelessWidget {
  const WeekShares(this.days, {super.key, required this.says});

  /// The name, its share as it is written, and how high it stands from nought to one.
  final List<(String, String, double)> days;
  final String says;

  @override
  Widget build(BuildContext context) {
    final text = MediaQuery.textScalerOf(context).scale(TypeStep.zero);
    return _Drawn(
      high: 96 + 3.4 * text,
      says: '$says. ${days.map((one) => '${one.$1} ${one.$2}').join('. ')}',
      painter: (context, done) => _WeekShares(context, days, done),
    );
  }
}

class _WeekShares extends Painted {
  _WeekShares(super.context, this.days, this.done);

  final List<(String, String, double)> days;
  final double done;

  @override
  List<Object?> get drawn => [
    for (final (name, share, high) in days) ...[name, share, high],
    done,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = size.width / days.length;
    final most = days.fold(0.0, (most, one) => math.max(most, one.$3));
    for (final (at, (name, share, high)) in days.indexed) {
      final x = (at + 0.5) * wide;
      // Seven names in a row: one that is too long for its place is set smaller, never cut.
      var under = _line(this, name, step: TypeStep.zero, color: shades.text2);
      if (under.width > wide - 3) {
        under = _line(
          this,
          name,
          step: TypeStep.zero * (wide - 3) / under.width,
          color: shades.text2,
        );
      }
      final over = _line(
        this,
        share,
        step: TypeStep.zero,
        heft: FontWeight.w600,
        color: high == most ? shades.text : shades.text2,
      );
      final foot = size.height - under.height - 6;
      final top = over.height + 5;
      final tall = math.max(6.0, (foot - top) * high * done);
      final area = Rect.fromLTRB(x - wide * 0.36, foot - tall, x + wide * 0.36, foot);
      canvas.drawRRect(
        RRect.fromRectAndRadius(area, Radius.circular(math.min(11, tall / 2))),
        Paint()..shader = (high == most ? own : hues.mute).run().createShader(area),
      );
      over.paint(canvas, Offset(x - over.width / 2, foot - tall - over.height - 4));
      under.paint(canvas, Offset(x - under.width / 2, foot + 6));
    }
  }
}

TextPainter _line(Painted of, String text, {double? step, FontWeight? heft, Color? color}) =>
    TextPainter(
      text: TextSpan(
        text: text,
        style: of.type.copyWith(fontSize: step, fontWeight: heft, color: color ?? of.shades.text2),
      ),
      textDirection: Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr,
      textScaler: of.scaler,
      maxLines: 1,
    )..layout();
