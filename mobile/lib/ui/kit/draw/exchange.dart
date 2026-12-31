/// What went between two sides along the days of what binds them.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// How one thing that was asked stands: answered, still open, or open with its day behind.
enum WasAnswered { done, open, late }

/// One thing a side asked of the other: from the day it was asked to the day it was answered, or is needed by.
class WasAsked {
  const WasAsked(
    this.name, {
    required this.from,
    this.until,
    required this.how,
    required this.says,
  });

  final String name;
  final DateTime from;

  /// Null where it was never answered and no day was named.
  final DateTime? until;
  final WasAnswered how;
  final String says;
}

/// One side: what it is called, its hue, and what was asked.
typedef AskedSide = ({String name, HueStep Function(Spectrum hues) hue, List<WasAsked> asked});

/// The band of the engagement between its two days, over it what the one side asked and under it what the other did, each
/// from the day it was asked. What was answered steps back, what is open is whole until today and hatched to its day, and
/// coral once that day is behind. The finger names a mark; before that the key says how they are read. Days run from left
/// to right in both languages.
class Exchange extends StatefulWidget {
  const Exchange({
    super.key,
    required this.from,
    required this.until,
    required this.how,
    required this.today,
    required this.above,
    required this.below,
    required this.says,
    required this.dayIn,
    required this.names,
  });

  final DateTime from;
  final DateTime until;
  final Holding how;
  final DateTime today;
  final AskedSide above;
  final AskedSide below;

  /// What is drawn, for whoever hears the page.
  final String says;
  final String Function(DateTime day) dayIn;

  /// The words of the drawing, in the language of the page.
  final ({String today, String done, String open, String late}) names;

  @override
  State<Exchange> createState() => _ExchangeState();
}

class _ExchangeState extends State<Exchange> {
  WasAsked? _chosen;

  @override
  Widget build(BuildContext context) {
    final small = context.type.bodySmall!.copyWith(color: context.shades.text2);
    final way = Directionality.of(context);
    final all = [...widget.above.asked, ...widget.below.asked];
    final days = [
      widget.from,
      widget.until,
      widget.today,
      for (final one in all) ...[one.from, ?one.until],
    ]..sort();
    final (first, last) = (days.first, days.last);
    final whole = math.max(1, last.difference(first).inDays);
    double at(DateTime day) => day.difference(first).inDays / whole;
    final chosen = all.contains(_chosen) ? _chosen : null;

    Widget named(AskedSide side) => Row(
      spacing: Space.two,
      children: [
        HueMark(side.hue),
        Expanded(child: Text(side.name, style: context.type.labelLarge)),
      ],
    );

    return Semantics(
      container: true,
      label: widget.says,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (widget.above.asked.isNotEmpty) named(widget.above),
          LayoutBuilder(
            builder: (context, room) {
              final drawn = _Between(
                context,
                above: _laid(widget.above, room.maxWidth, at),
                below: _laid(widget.below, room.maxWidth, at),
                band: (at(widget.from), at(widget.until)),
                how: widget.how,
                today: at(widget.today),
                chosen: chosen,
              );

              return GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTapUp: (touch) => setState(() => _chosen = drawn.nearest(touch.localPosition)),
                child: CustomPaint(painter: drawn, size: Size(double.infinity, drawn.high)),
              );
            },
          ),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              spacing: Space.two,
              children: [
                if (first != widget.today)
                  Text(widget.dayIn(first), textDirection: way, style: small),
                Expanded(
                  child: Align(
                    alignment: Alignment(at(widget.today) * 2 - 1, 0),
                    child: Text(
                      widget.names.today,
                      textDirection: way,
                      style: context.type.labelMedium,
                    ),
                  ),
                ),
                if (last != widget.today)
                  Text(widget.dayIn(last), textDirection: way, style: small),
              ],
            ),
          ),
          if (widget.below.asked.isNotEmpty) named(widget.below),
          if (chosen != null)
            Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  NameText(chosen.name, style: context.type.titleSmall),
                  Text(chosen.says, style: small),
                ],
              ),
            )
          else if (all.isNotEmpty)
            DrawingKey([
              if (all.any((one) => one.how != WasAnswered.done)) (widget.names.open, null),
              if (all.any((one) => one.how == WasAnswered.late))
                (widget.names.late, context.hues.coral.hue),
              if (all.any((one) => one.how == WasAnswered.done))
                (widget.names.done, context.shades.text3),
            ]),
        ],
      ),
    );
  }

  /// As few rows as they need: each goes into the first whose last mark ended before it begins.
  static List<_Laid> _laid(AskedSide side, double wide, double Function(DateTime day) at) {
    final ends = <double>[];

    return [
      for (final one in [...side.asked]..sort((a, b) => a.from.compareTo(b.from)))
        () {
          final start = math.min(at(one.from) * wide, wide - _Between.least);
          final end = math.max(start + _Between.least, at(one.until ?? one.from) * wide);
          var row = ends.indexWhere((last) => last + 3 <= start);
          if (row < 0) {
            row = ends.length;
            ends.add(end);
          } else {
            ends[row] = end;
          }

          return (one: one, row: row, start: start, end: end, hue: side.hue);
        }(),
    ];
  }
}

typedef _Laid = ({
  WasAsked one,
  int row,
  double start,
  double end,
  HueStep Function(Spectrum hues) hue,
});

class _Between extends Painted {
  _Between(
    super.context, {
    required this.above,
    required this.below,
    required this.band,
    required this.how,
    required this.today,
    required this.chosen,
  });

  static const least = 14.0;
  static const _mark = 14.0;
  static const _apart = 5.0;
  static const _band = 10.0;

  final List<_Laid> above;
  final List<_Laid> below;
  final (double, double) band;
  final Holding how;
  final double today;
  final WasAsked? chosen;

  static double _deep(List<_Laid> side) =>
      side.fold(0, (most, one) => math.max(most, one.row + 1)) * (_mark + _apart);

  double get high => _deep(above) + _band + _apart + _deep(below) + _apart;

  @override
  List<Object?> get drawn => [
    for (final one in [...above, ...below]) ...[one.one, one.start, one.end],
    band,
    how,
    today,
    chosen,
  ];

  Rect _areaOf(_Laid one, {required bool isAbove}) {
    final middle = _apart + _deep(above);
    final top = isAbove
        ? middle - (one.row + 1) * (_mark + _apart)
        : middle + _band + _apart + one.row * (_mark + _apart);

    return Rect.fromLTRB(one.start, top, one.end, top + _mark);
  }

  /// The mark a finger means: marks are small, so the nearest one is taken and nothing beyond a thumb's width.
  WasAsked? nearest(Offset touch) {
    (WasAsked, double)? best;
    for (final (side, isAbove) in [(above, true), (below, false)]) {
      for (final one in side) {
        final area = _areaOf(one, isAbove: isAbove);
        final off = Offset(
          touch.dx - touch.dx.clamp(area.left, area.right),
          touch.dy - touch.dy.clamp(area.top, area.bottom),
        ).distance;
        if (off < 32 && (best == null || off < best.$2)) best = (one.one, off);
      }
    }

    return best?.$1;
  }

  @override
  void paint(Canvas canvas, Size size) {
    const corner = Radius.circular(Corner.mark);
    final now = (today * size.width).clamp(1.0, size.width - 1);
    void split(RRect area, HueStep hue, {required bool isBehindQuiet}) {
      canvas
        ..save()
        ..clipRect(Rect.fromLTRB(0, area.top, now, area.bottom))
        ..drawRRect(
          area,
          Paint()..color = isBehindQuiet ? hue.hue.withValues(alpha: 0.34) : hue.hue,
        )
        ..restore()
        ..save()
        ..clipRect(Rect.fromLTRB(now, area.top, size.width, area.bottom));
      isBehindQuiet
          ? canvas.drawRRect(area, Paint()..color = hue.hue)
          : notYet(canvas, area, color: hue.hue);
      canvas.restore();
    }

    final top = _apart + _deep(above);
    final held = RRect.fromLTRBR(
      band.$1 * size.width,
      top,
      math.max(band.$1 * size.width + Space.two, band.$2 * size.width),
      top + _band,
      corner,
    );
    switch (how) {
      case Holding.stands:
        split(held, own, isBehindQuiet: true);
      case Holding.ahead:
        notYet(canvas, held, color: own.hue);
      case Holding.over:
        canvas.drawRRect(
          held.deflate(0.75),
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
    for (final (side, isAbove) in [(above, true), (below, false)]) {
      for (final one in side) {
        final area = RRect.fromRectAndRadius(_areaOf(one, isAbove: isAbove), corner);
        final hue = one.hue(hues);
        switch (one.one.how) {
          case WasAnswered.done:
            canvas.drawRRect(area, Paint()..color = hue.hue.withValues(alpha: 0.4));
          case WasAnswered.open:
            split(area, hue, isBehindQuiet: false);
          case WasAnswered.late:
            canvas.drawRRect(area, Paint()..color = hues.coral.hue);
        }
        if (one.one == chosen) {
          canvas.drawRRect(
            area.inflate(2.5),
            Paint()
              ..color = shades.text
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5,
          );
        }
      }
    }
  }

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (side, isAbove) in [(above, true), (below, false)])
      for (final one in side) (_areaOf(one, isAbove: isAbove), '${one.one.name}. ${one.one.says}'),
  ];
}
