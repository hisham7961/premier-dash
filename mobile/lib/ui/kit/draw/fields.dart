/// The small drawings that stand on a piece or on a block of colour: a course, a share as a hundred dots, one dot for
/// each of what is counted, what stands above and below the line, what was beside what is, and how often a goal fits
/// into what was reached.
library;

import 'dart:math' as math;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../hatch.dart';
import '../light.dart';
import '../signs.dart';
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

/// A course in small columns, the last one stronger. It carries no figures and is told as a whole. Nought is a point on the
/// line and what is not known a gap in it, so that a quiet day and a missing one do not look alike.
class Course extends StatelessWidget {
  const Course(
    this.plots, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.high = 64,
    this.isDated = false,
  });

  final List<Plot> plots;
  final String says;
  final Measure measure;
  final double high;

  /// Names its first and its last day under it, where nothing around it says what days they are.
  final bool isDated;

  @override
  Widget build(BuildContext context) {
    final drawn = _Drawn(
      high: high,
      says: says,
      painter: (context, done) => _Course(context, plots, measure, done),
    );
    if (!isDated || plots.isEmpty) return drawn;

    // Days run from left to right in both languages, and each is read in the direction of its page.
    final way = Directionality.of(context);
    Widget day(Plot one) => Flexible(
      child: Text(one.whole, textDirection: way, style: context.type.bodySmall),
    );

    return Column(
      spacing: Space.one,
      children: [
        drawn,
        ExcludeSemantics(
          child: Row(
            textDirection: TextDirection.ltr,
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            spacing: Space.three,
            children: [day(plots.first), if (plots.length > 1) day(plots.last)],
          ),
        ),
      ],
    );
  }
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
    // Where all of it is nought the points alone are the answer.
    final most = math.max(
      double.minPositive,
      plots.fold(0.0, (most, one) => math.max(most, (one.at ?? 0).abs())),
    );
    final slot = size.width / plots.length;
    final wide = math.max(2.0, math.min(slot * 0.66, 18.0));
    for (final (index, one) in plots.indexed) {
      final value = one.at;
      if (value == null) continue;
      if (value == 0) {
        final isLast = index == plots.length - 1;
        final dot = math.min(wide / 2, isLast ? 4.0 : 2.0);
        canvas.drawCircle(
          Offset(index * slot + slot / 2, size.height - dot),
          dot,
          Paint()..color = isLast ? hues.lime.hue : hues.mute.hue,
        );
        continue;
      }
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
  const CountDots(this.kinds, {super.key, required this.says, this.unsure = const {}});

  /// Those of [kinds], by their place, whose state nobody knows: rings, and no whole dots.
  final Set<int> unsure;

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
                [
                  for (final (at, (_, count, hue)) in kinds.indexed)
                    (count, hue(context.hues), unsure.contains(at)),
                ],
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

  final List<(int, HueStep, bool)> kinds;
  final double slot;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [
    for (final (count, hue, isUnsure) in kinds) ...[count, hue, isUnsure],
    slot,
    done,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final line = size.width ~/ slot;
    final across = size.width / line;
    final all = kinds.fold(0, (sum, one) => sum + one.$1);
    var n = 0;
    for (final (count, hue, isUnsure) in kinds) {
      final paint = Paint()..color = isUnsure ? hue.ink : hue.hue;
      if (isUnsure) {
        paint
          ..style = PaintingStyle.stroke
          ..strokeWidth = math.max(1.4, slot * 0.09);
      }
      for (var one = 0; one < count; one++, n++) {
        final x = (n % line + 0.5) * across;
        final arrived = ((done * all * 1.15 - n) / (all * 0.15 + 1)).clamp(0.0, 1.0);
        canvas.drawCircle(
          Offset(isRight ? size.width - x : x, (n ~/ line + 0.5) * slot),
          slot * (isUnsure ? 0.34 : 0.40) * arrived,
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
    // Over the line stand the names of what hangs from it, and a nought of what would stand on it: they
    // keep their room also where nothing stands there.
    final over = math.max(
      pillars.any((one) => one.isDown) ? names + 7 : 0.0,
      pillars.any((one) => !one.isDown) ? figure + 3 : 0.0,
    );
    var line = (up > 0 ? figure : 0) + up * scale + 2;
    if (line < over) {
      line = over;
      if (down > 0) scale = math.min(scale, (size.height - over - figure - 8) / down);
    }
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
                child: Text(
                  inOwnOrder(says),
                  style: context.type.titleSmall,
                  textDirection: TextDirection.ltr,
                ),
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
        bar(names.$1, nowSays, now, hues.lime, hues.lime.on),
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
  const DayOf(this.name, this.days, {required this.says, this.about, this.onOpen});

  final String name;
  final int days;

  /// The record it belongs to.
  final VoidCallback? onOpen;

  /// How far it is, in words.
  final String says;

  /// Quiet under it: the number of its lot, its day.
  final String? about;
}

/// What runs out, each under its own name on one scale of days: left of today what is over, right of it what is still
/// to come, in both languages. Today is one line through all of them and says so. How far it is stands in words beside
/// the name, so that no figure is without its unit.
///
/// One alone ([isAlone]) has its name and its day under its own bead, in both languages: what is over on the left, what
/// is still to come on the right. Of several the names stand under each other, where the reading begins.
class DaysAround extends StatelessWidget {
  const DaysAround(
    this.each, {
    super.key,
    required this.says,
    required this.today,
    this.isAlone = false,
  });

  final List<DayOf> each;
  final String says;

  /// What the line is called.
  final String today;

  final bool isAlone;

  /// Where the words of a day begin.
  TextDirection _from(BuildContext context, DayOf one) => !isAlone
      ? Directionality.of(context)
      : one.days < 0
      ? TextDirection.ltr
      : TextDirection.rtl;

  static const _lane = 20.0;

  @override
  Widget build(BuildContext context) {
    if (each.isEmpty) return const SizedBox.shrink();
    final (type, shades) = (context.type, context.shades);
    final past = each.fold(0, (most, one) => math.max(most, -one.days));
    final ahead = each.fold(0, (most, one) => math.max(most, one.days));
    // Room for a bead on both sides, and never less than a finger's breadth beside the line for its name.
    final at = past + ahead == 0 ? 0.5 : (past / (past + ahead)).clamp(0.08, 0.92);

    return Semantics(
      container: true,
      label: says,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            height: MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.4 + 6,
            child: CustomPaint(painter: _TodaySays(context, today, at)),
          ),
          for (final (index, one) in each.indexed)
            _Pressed(
              one.onOpen,
              child: Padding(
                padding: EdgeInsets.only(top: index == 0 ? 0 : Space.two),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SizedBox(
                      height: _lane,
                      child: Once(
                        builder: (context, done) => CustomPaint(
                          painter: _Lane(
                            context,
                            one,
                            at: at,
                            past: past,
                            ahead: ahead,
                            done: done,
                          ),
                        ),
                      ),
                    ),
                    Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      spacing: Space.three,
                      textDirection: _from(context, one),
                      children: [
                        Text(one.name, style: type.titleSmall),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          spacing: 5,
                          children: [
                            Icon(
                              one.days < 0 ? Signs.alert : Signs.clock,
                              size: 14,
                              color: one.days < 0 ? shades.critical : shades.watch,
                            ),
                            Flexible(
                              child: Text(
                                one.says,
                                style: type.labelMedium?.copyWith(
                                  color: one.days < 0 ? shades.critical : shades.watch,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                    if (one.about case final about?)
                      Align(
                        alignment: _from(context, one) == TextDirection.ltr
                            ? Alignment.centerLeft
                            : Alignment.centerRight,
                        child: Text(about, style: type.bodySmall?.copyWith(color: shades.text2)),
                      ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// One line of days as one thing to hear, and to press where a record lies behind it.
class _Pressed extends StatelessWidget {
  const _Pressed(this.onOpen, {required this.child});

  final VoidCallback? onOpen;
  final Widget child;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: onOpen == null
        ? child
        : Semantics(
            button: true,
            child: InkWell(
              onTap: onOpen,
              borderRadius: BorderRadius.circular(Corner.inner),
              child: child,
            ),
          ),
  );
}

/// The name of today's line, over it.
class _TodaySays extends Painted {
  _TodaySays(super.context, this.name, this.at);

  final String name;
  final double at;

  @override
  List<Object?> get drawn => [name, at];

  @override
  void paint(Canvas canvas, Size size) =>
      bubble(canvas, name, Offset(size.width * at, size.height), widest: size.width);
}

/// The lane of one of them, and the piece of today's line that runs through it.
class _Lane extends Painted {
  _Lane(
    super.context,
    this.of, {
    required this.at,
    required this.past,
    required this.ahead,
    required this.done,
  });

  final DayOf of;

  /// Where today stands, as a part of the width.
  final double at;
  final int past;
  final int ahead;
  final double done;

  @override
  List<Object?> get drawn => [of.days, at, past, ahead, done];

  @override
  void paint(Canvas canvas, Size size) {
    const bead = 5.5;
    final (today, y) = (size.width * at, size.height / 2);
    final before = past == 0 ? 0.0 : (today - bead - 1) / past;
    final after = ahead == 0 ? 0.0 : (size.width - today - bead - 1) / ahead;
    final reach = of.days * (of.days < 0 ? before : after) * done;
    final isOver = of.days < 0;
    final hue = isOver ? hues.coral : hues.amber;
    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTRB(0, y - 1.5, size.width, y + 1.5),
        const Radius.circular(2),
      ),
      Paint()..color = hues.track,
    );
    final (from, to) = (today, today + reach);
    final area = Rect.fromLTRB(math.min(from, to), y - 4.5, math.max(from, to), y + 4.5);
    // The ink of the hue and not its light: the bar has to be seen on white.
    if (!area.isEmpty) {
      canvas.drawRRect(
        RRect.fromRectAndRadius(area, const Radius.circular(4.5)),
        Paint()..color = shades.page.computeLuminance() > 0.5 ? hue.ink : hue.hue,
      );
    }
    canvas
      ..drawLine(
        Offset(from, 0),
        Offset(from, size.height),
        Paint()
          ..color = shades.text
          ..strokeWidth = 2,
      )
      ..drawCircle(Offset(to, y), bead + 2, Paint()..color = shades.tile)
      ..drawCircle(
        Offset(to, y),
        bead,
        Paint()..color = shades.page.computeLuminance() > 0.5 ? hue.ink : hue.lit,
      );
  }
}

/// One day of [WeekShares].
class WeekShare {
  const WeekShare(this.name, this.short, this.share, this.high);

  final String name;

  /// As it is written where seven whole names do not stand beside each other.
  final String short;

  /// Its part as it is written.
  final String share;

  /// How high it stands, from nought to one.
  final double high;
}

/// The days of a week by how much of the whole fell on each, the strongest in the full colour of its matter. All seven
/// stand on one line and are named in one size: whole where there is room, short where there is not, and lying under
/// each other where even that is too wide.
class WeekShares extends StatelessWidget {
  const WeekShares(this.days, {super.key, required this.says});

  final List<WeekShare> days;
  final String says;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final style = context.type.labelSmall!.copyWith(fontSize: TypeStep.zero, height: 1.3);
      final scaler = MediaQuery.textScalerOf(context);
      double widest(Iterable<String> names) => names.fold(0.0, (most, name) {
        final line = TextPainter(
          text: TextSpan(text: name, style: style),
          textDirection: Directionality.of(context),
          textScaler: scaler,
        )..layout();
        final width = line.width;
        line.dispose();

        return math.max(most, width);
      });
      final slot = room.maxWidth / math.max(1, days.length) - 6;
      final isWhole = widest([for (final one in days) one.name]) <= slot;
      final isShort =
          !isWhole &&
          widest([
                for (final one in days) ...[one.short, one.share],
              ]) <=
              slot;
      final spoken = '$says. ${days.map((one) => '${one.name} ${one.share}').join('. ')}';
      if (isWhole || isShort) {
        final text = scaler.scale(TypeStep.zero);

        return _Drawn(
          high: 100 + 3.1 * text,
          says: spoken,
          painter: (context, done) => _WeekShares(context, days, isWhole: isWhole, done: done),
        );
      }

      return Semantics(
        container: true,
        label: spoken,
        child: ExcludeSemantics(
          child: Column(
            spacing: 6,
            children: [
              for (final one in days)
                Row(
                  spacing: Space.two,
                  children: [
                    SizedBox(
                      width: widest([for (final one in days) one.name]) + 2,
                      child: Text(one.name, style: style.copyWith(color: context.shades.text2)),
                    ),
                    Expanded(
                      child: SizedBox(
                        height: 18,
                        child: Once(
                          builder: (context, done) =>
                              CustomPaint(painter: _LyingShare(context, one, _most(days), done)),
                        ),
                      ),
                    ),
                    SizedBox(
                      width: widest([for (final one in days) one.share]) + 2,
                      child: Text(
                        one.share,
                        textAlign: TextAlign.end,
                        style: style.copyWith(fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                ),
            ],
          ),
        ),
      );
    },
  );

  static double _most(List<WeekShare> days) =>
      days.fold(0.0, (most, one) => math.max(most, one.high));
}

class _WeekShares extends Painted {
  _WeekShares(super.context, this.days, {required this.isWhole, required this.done});

  final List<WeekShare> days;
  final bool isWhole;
  final double done;

  @override
  List<Object?> get drawn => [
    for (final one in days) ...[one.name, one.share, one.high],
    isWhole,
    done,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = size.width / days.length;
    final most = WeekShares._most(days);
    final names = [
      for (final one in days)
        _line(this, isWhole ? one.name : one.short, step: TypeStep.zero, color: shades.text2),
    ];
    // One foot for all seven, whatever the letters of a name need.
    final under = names.fold(0.0, (high, one) => math.max(high, one.height));
    final foot = size.height - under - 6;
    for (final (at, one) in days.indexed) {
      final x = (at + 0.5) * wide;
      final isMost = one.high == most;
      final over = _line(
        this,
        one.share,
        step: TypeStep.zero,
        heft: FontWeight.w600,
        color: isMost ? shades.text : shades.text2,
      );
      final tall = math.max(6.0, (foot - over.height - 5) * one.high * done);
      final area = Rect.fromLTRB(x - wide * 0.36, foot - tall, x + wide * 0.36, foot);
      canvas.drawRRect(
        RRect.fromRectAndRadius(area, Radius.circular(math.min(11, tall / 2))),
        Paint()..shader = (isMost ? own : hues.mute).run().createShader(area),
      );
      over.paint(canvas, Offset(x - over.width / 2, foot - tall - over.height - 4));
      names[at]
        ..paint(canvas, Offset(x - names[at].width / 2, foot + 6))
        ..dispose();
      over.dispose();
    }
  }
}

class _LyingShare extends Painted {
  _LyingShare(super.context, this.of, this.most, this.done)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final WeekShare of;
  final double most;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [of.name, of.high, most, done, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = math.max(6.0, size.width * of.high * done);
    lying(
      canvas,
      RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - wide : 0, 0, wide, size.height),
        const Radius.circular(7),
      ),
      of.high == most ? own : hues.mute,
      isStart: isRight,
    );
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
