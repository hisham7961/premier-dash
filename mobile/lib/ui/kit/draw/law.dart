/// What is held of the law, drawn: a place and its subjects as a line of fields, and as a ring.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// How one subject stands in one place.
enum Held { inForce, notYet, nothing }

/// One field a subject: whole where a rule is in force, hatched where one is being prepared or begins later, an empty bed
/// where nobody has recorded anything.
class HeldFields extends StatelessWidget {
  const HeldFields(this.fields, {super.key});

  final List<Held> fields;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(painter: _Fields(context, fields), size: const Size(double.infinity, 20));
}

class _Fields extends Painted {
  _Fields(super.context, this.fields) : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Held> fields;
  final bool isRight;

  @override
  List<Object?> get drawn => [...fields, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 3.0;
    final wide = (size.width - gap * (fields.length - 1)) / fields.length;
    for (final (at, one) in fields.indexed) {
      final from = at * (wide + gap);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
        const Radius.circular(Corner.mark),
      );
      switch (one) {
        case Held.inForce:
          canvas.drawRRect(area, Paint()..color = own.hue);
        case Held.notYet:
          notYet(canvas, area, color: own.hue);
        case Held.nothing:
          canvas.drawRRect(area, Paint()..color = shades.text.withValues(alpha: 0.10));
      }
    }
  }
}

/// The seal of a place: its subjects around the number of those in force.
class LawSeal extends StatelessWidget {
  const LawSeal({
    super.key,
    required this.inForce,
    required this.of,
    this.notYet = 0,
    this.wide = 76,
    this.middle,
  });

  final int inForce;
  final int notYet;
  final int of;
  final double wide;

  /// What stands in the middle, where it is not the number in force.
  final Widget? middle;

  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: wide,
    child: CustomPaint(
      painter: _Seal(context, inForce, notYet, of),
      child: Center(child: middle),
    ),
  );
}

class _Seal extends Painted {
  _Seal(super.context, this.inForce, this.later, this.of)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final int inForce;
  final int later;
  final int of;
  final bool isRight;

  @override
  List<Object?> get drawn => [inForce, later, of, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    if (of == 0) return;
    final thick = size.width * 0.13;
    final ring = (Offset.zero & size).deflate(thick / 2);
    final step = 2 * math.pi / of;
    for (var at = 0; at < of; at++) {
      final way = isRight ? -1 : 1;
      canvas.drawArc(
        ring,
        -math.pi / 2 + way * (at * step + step * 0.1),
        way * step * 0.8,
        false,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = at < inForce || at >= inForce + later ? thick : thick * 0.45
          ..color = at < inForce + later ? own.hue : shades.text.withValues(alpha: 0.12),
      );
    }
  }
}

/// What the rules answered, as one band: what applies is whole, what nobody can decide is hatched, what was let go is whole
/// in its own hue, what does not apply is the groove. Bands under each other are measured by the longest of them ([most])
/// and carry their counts; the one under a figure ([isLead]) is as wide as its piece and carries none.
class AnswerBand extends StatelessWidget {
  const AnswerBand({
    super.key,
    required this.applies,
    required this.unknown,
    this.letGo = 0,
    this.not = 0,
    this.most,
    this.isLead = false,
  });

  final int applies;
  final int unknown;
  final int letGo;
  final int not;
  final int? most;
  final bool isLead;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Answers(context, [applies, unknown, letGo, not], most, isLead: isLead),
    size: Size(
      double.infinity,
      isLead
          ? 64
          : MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero) + 12,
    ),
  );
}

class _Answers extends Painted {
  _Answers(super.context, this.counts, this.most, {required this.isLead})
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<int> counts;
  final int? most;
  final bool isLead;
  final bool isRight;

  @override
  List<Object?> get drawn => [...counts, most, isLead, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 3.0;
    final corner = Radius.circular(isLead ? Corner.inner : Corner.mark);
    final all = counts.fold(0, (sum, one) => sum + one);
    final parts = counts.where((one) => one > 0).length;
    if (all == 0) return;
    // Wide enough for its count, however small its share is.
    final least = isLead ? 10.0 : scaler.scale(TypeStep.zero) + 10;
    final room = size.width * all / (most ?? all) - gap * (parts - 1);
    final spare = math.max(0.0, room - least * parts);

    var from = 0.0;
    for (final (at, count) in counts.indexed) {
      if (count == 0) continue;
      final wide = least + spare * count / all;
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
        corner,
      );
      final step = switch (at) {
        0 => hues.sky,
        1 => hues.amber,
        _ => hues.teal,
      };
      if (at == 1) {
        notYet(canvas, area, color: step.hue);
      } else {
        canvas.drawRRect(
          area,
          Paint()..color = at == 3 ? shades.text.withValues(alpha: 0.10) : step.hue,
        );
      }
      if (!isLead) {
        words(
          canvas,
          '$count',
          area.center - Offset(0, line / 2),
          color: at == 1 || at == 3 ? shades.text : step.on,
          isStrong: true,
          hasPlate: at == 1,
        );
      }
      from += wide + gap;
    }
  }
}

/// What a rule says, as one clause: on whom it falls, a stem that leads on from there, and what it lays down.
class Clause extends StatelessWidget {
  const Clause({super.key, required this.falls, required this.gives});

  final Widget falls;
  final Widget gives;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final (isFirst, part) in [(true, falls), (false, gives)])
        CustomPaint(
          painter: _Stem(context, isFirst: isFirst),
          child: Padding(
            padding: EdgeInsetsDirectional.only(start: Space.six, bottom: isFirst ? Space.five : 0),
            child: part,
          ),
        ),
    ],
  );
}

class _Stem extends Painted {
  _Stem(super.context, {required this.isFirst})
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final bool isFirst;
  final bool isRight;

  @override
  List<Object?> get drawn => [isFirst, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    // At the height of the small word that names each part.
    final mark = Offset(isRight ? size.width - 6 : 6, line * 0.65);
    final stroke = Paint()
      ..color = own.hue
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2;
    if (isFirst) {
      canvas
        ..drawCircle(mark, 5, stroke)
        ..drawLine(mark + const Offset(0, 5), Offset(mark.dx, size.height), stroke);
    } else {
      canvas
        ..drawLine(Offset(mark.dx, 0), mark, stroke)
        ..drawCircle(mark, 6, Paint()..color = own.hue);
    }
  }
}

/// The way of a version to force, a stretch a step: whole where it is done, on the signal and with a dot where it stands, cut
/// through where it did not hold, so that none of them is told by its hue alone.
class WayMarks extends StatelessWidget {
  const WayMarks(this.states, {super.key, this.high = 12});

  /// Of each step: `done`, `now`, `open`, or `failed` where it was tried and did not hold.
  final List<String> states;
  final double high;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(painter: _Way(context, states), size: Size(double.infinity, high));
}

class _Way extends Painted {
  _Way(super.context, this.states) : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<String> states;
  final bool isRight;

  @override
  List<Object?> get drawn => [...states, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    if (states.isEmpty) return;
    const gap = 3.0;
    final wide = (size.width - gap * (states.length - 1)) / states.length;
    for (final (at, state) in states.indexed) {
      final from = at * (wide + gap);
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
          Radius.circular(size.height / 2),
        ),
        Paint()
          ..color = switch (state) {
            'done' => own.hue,
            'now' => hues.lime.hue,
            'failed' => hues.coral.hue,
            _ => shades.text.withValues(alpha: 0.14),
          },
      );
      final middle = Offset(
        (isRight ? size.width - from - wide : from) + wide / 2,
        size.height / 2,
      );
      if (state == 'now') canvas.drawCircle(middle, size.height / 4, Paint()..color = hues.lime.on);
      if (state == 'failed') {
        final slant = Offset(size.height / 4, -size.height / 2);
        canvas.drawLine(
          middle - slant,
          middle + slant,
          Paint()
            ..color = hues.coral.on
            ..strokeWidth = 2,
        );
      }
    }
  }
}

/// How one source is read, as one lane of days: from the day of its last reading up to today, with a post on the day it is
/// to be read again, so that a reading that is late runs past it. One that was never read is hatched from end to end.
/// Its days run from left to right in both languages, as time does everywhere.
class ReadingLane extends StatelessWidget {
  const ReadingLane({
    super.key,
    required this.read,
    required this.every,
    this.isLate = false,
    this.high = 12,
  });

  /// The day it was last read.
  final DateTime? read;

  /// How many days may pass until it is read again.
  final int? every;
  final bool isLate;
  final double high;

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();

    return ExcludeSemantics(
      child: InHue(
        (hues) => isLate ? hues.coral : hues.sky,
        child: Builder(
          builder: (context) => CustomPaint(
            painter: _Lane(
              context,
              age: switch (read) {
                null => null,
                final day => math.max(
                  0,
                  DateTime(
                    now.year,
                    now.month,
                    now.day,
                  ).difference(DateTime(day.year, day.month, day.day)).inDays,
                ),
              },
              every: every,
            ),
            size: Size(double.infinity, high),
          ),
        ),
      ),
    );
  }
}

class _Lane extends Painted {
  _Lane(super.context, {required this.age, required this.every});

  final int? age;
  final int? every;

  @override
  List<Object?> get drawn => [age, every];

  @override
  void paint(Canvas canvas, Size size) {
    final round = Radius.circular(size.height / 2);
    final whole = RRect.fromRectAndRadius(Offset.zero & size, round);
    canvas.drawRRect(whole, Paint()..color = shades.text.withValues(alpha: 0.12));
    final days = age;
    if (days == null) {
      hatch(canvas, whole, color: shades.text.withValues(alpha: 0.34));

      return;
    }

    final most = math.max(days, every ?? 1) * 1.12;
    // Where nobody said how often it is to be read there is nothing to measure by: that it was read, and no length.
    final wide = every == null
        ? size.height
        : math.max(size.height, size.width * math.min(1, days / most));
    canvas.drawRRect(
      RRect.fromRectAndRadius(Rect.fromLTWH(0, 0, wide, size.height), round),
      Paint()..color = own.hue,
    );
    if (every case final due?) {
      final at = size.width * due / most;
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromCenter(center: Offset(at, size.height / 2), width: 3, height: size.height + 8),
          const Radius.circular(2),
        ),
        Paint()..color = shades.text,
      );
    }
  }
}

/// The broken line between two answers that do not agree: as high as the row they stand in.
class LineBetween extends StatelessWidget {
  const LineBetween({super.key});

  @override
  Widget build(BuildContext context) =>
      CustomPaint(painter: _Between(context), size: const Size(2, double.infinity));
}

class _Between extends Painted {
  _Between(super.context);

  @override
  List<Object?> get drawn => const [];

  @override
  void paint(Canvas canvas, Size size) {
    final ink = Paint()
      ..color = hues.coral.hue
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;
    for (var y = 1.0; y < size.height; y += 9) {
      canvas.drawLine(Offset(1, y), Offset(1, math.min(size.height, y + 4)), ink);
    }
  }
}

/// One thing that is somewhere since a day: what it is, the day it began, the day it ended where it has, and whether
/// somebody has confirmed it.
typedef Stay = ({String name, DateTime? from, DateTime? until, bool isKnown});

/// Who or what is somewhere and since when, a lane each on the same days up to today: whole where it is confirmed, hatched
/// where it was only stated. [starts] and [ends] are the first day and the last, in words.
class Stays extends StatelessWidget {
  const Stays(this.stays, {super.key, required this.starts, required this.ends});

  final List<Stay> stays;
  final String starts;
  final String ends;

  /// The first day any of them is there. Null where nobody recorded one.
  static DateTime? firstOf(Iterable<Stay> stays) => stays
      .map((one) => one.from)
      .nonNulls
      .fold<DateTime?>(null, (first, day) => first == null || day.isBefore(first) ? day : first);

  @override
  Widget build(BuildContext context) {
    final first = firstOf(stays);
    final now = DateTime.now();
    final days = first == null ? 1 : math.max(1, now.difference(first).inDays);
    double at(DateTime day) =>
        first == null ? 0 : (day.difference(first).inDays / days).clamp(0, 1);
    final way = Directionality.of(context);
    final small = context.type.bodySmall!.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in stays) ...[
          Text(one.name, style: small),
          const SizedBox(height: Space.one),
          CustomPaint(
            painter: _Stay(
              context,
              one.from == null ? null : at(one.from!),
              one.until == null ? 1 : at(one.until!),
              isKnown: one.isKnown,
            ),
            size: const Size(double.infinity, 16),
          ),
          const SizedBox(height: Space.three),
        ],
        // The days run from left to right, the words of a day as its language writes them.
        Directionality(
          textDirection: TextDirection.ltr,
          child: Row(
            children: [
              Expanded(
                child: Text(starts, textDirection: way, textAlign: TextAlign.left, style: small),
              ),
              Text(ends, textDirection: way, style: small),
            ],
          ),
        ),
      ],
    );
  }
}

class _Stay extends Painted {
  _Stay(super.context, this.from, this.until, {required this.isKnown});

  /// As shares of the days drawn. Null where nobody recorded when it began: then the lane is bare.
  final double? from;
  final double until;
  final bool isKnown;

  @override
  List<Object?> get drawn => [from, until, isKnown];

  @override
  void paint(Canvas canvas, Size size) {
    const corner = Radius.circular(Corner.mark);
    canvas.drawRRect(
      RRect.fromRectAndRadius(Offset.zero & size, corner),
      Paint()..color = shades.text.withValues(alpha: 0.08),
    );
    if (from case final from?) {
      final start = math.min(from * size.width, size.width - 8);
      final area = RRect.fromLTRBR(
        start,
        0,
        math.max(start + 8, until * size.width),
        size.height,
        corner,
      );
      isKnown
          ? canvas.drawRRect(area, Paint()..color = own.hue)
          : notYet(canvas, area, color: own.hue);
    }
  }
}

/// How it is drawn: whole where it stands, hatched where it has not begun or nobody agreed to it yet, an outline where it is over.
enum Holding { stands, ahead, over }

/// The lane of something that holds between two days, as shares of the days drawn: what is behind today quieter than what
/// is ahead, and the piece of today's stem that runs through it. The words beside it say what it draws.
class HoldLane extends StatelessWidget {
  const HoldLane(
    this.from,
    this.until, {
    super.key,
    required this.today,
    this.how = Holding.stands,
    this.hue,
    this.high = Space.four,
  });

  final double from;
  final double until;
  final double today;
  final Holding how;
  final HueStep Function(Spectrum hues)? hue;
  final double high;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Held(
      context,
      from,
      until,
      today: today,
      how: how,
      hue: hue?.call(context.hues) ?? InHue.of(context),
    ),
    size: Size(double.infinity, high),
  );
}

/// A lane: the days it holds on, those behind today quieter, and the piece of today's stem that runs through it.
class _Held extends Painted {
  _Held(
    super.context,
    this.from,
    this.until, {
    required this.today,
    required this.how,
    required this.hue,
  });

  final double from;
  final double until;
  final double today;
  final Holding how;
  final HueStep hue;

  @override
  List<Object?> get drawn => [from, until, today, how, hue];

  @override
  void paint(Canvas canvas, Size size) {
    const corner = Radius.circular(Corner.mark);
    canvas.drawRRect(
      RRect.fromRectAndRadius(Offset.zero & size, corner),
      Paint()..color = hues.track,
    );
    final start = math.min(from * size.width, size.width - Space.two);
    final area = RRect.fromLTRBR(
      start,
      0,
      math.max(start + Space.two, until * size.width),
      size.height,
      corner,
    );
    final now = (today * size.width).clamp(1.0, size.width - 1);
    switch (how) {
      case Holding.stands:
        canvas
          ..drawRRect(area, Paint()..color = hue.hue.withValues(alpha: 0.34))
          ..save()
          ..clipRect(Rect.fromLTRB(now, 0, size.width, size.height))
          ..drawRRect(area, Paint()..color = hue.hue)
          ..restore();
      case Holding.ahead:
        notYet(canvas, area, color: hue.hue);
      case Holding.over:
        canvas.drawRRect(
          area.deflate(0.75),
          Paint()
            ..color = shades.text2
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5,
        );
    }
    canvas.drawLine(
      Offset(now, 0),
      Offset(now, size.height),
      Paint()
        ..color = shades.text
        ..strokeWidth = 2,
    );
  }
}
