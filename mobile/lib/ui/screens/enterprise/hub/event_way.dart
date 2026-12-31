/// The way of one event, drawn from left to right as its time ran: outside where it happened, in through a message or a
/// reading, told once, and from there a thread to everybody who heard of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import 'hub_parts.dart';

/// A stop of the way, with the moment it was passed where that is known.
typedef WayStop = ({String name, String? at, bool isOpen});

class EventWay extends StatelessWidget {
  const EventWay({super.key, required this.stops, required this.turns, required this.label});

  /// From where it happened to where it was told.
  final List<WayStop> stops;

  /// Who heard of it, in the order they stand in under the drawing.
  final List<Json> turns;

  /// What the drawing is called.
  final String label;

  @override
  Widget build(BuildContext context) {
    final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.2;
    final quiet = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(label, style: context.type.labelMedium?.copyWith(color: context.shades.text2)),
        ExcludeSemantics(
          child: SizedBox(
            height: (Space.six * turns.length).clamp(Space.eight, Space.eight * 3).toDouble(),
            child: CustomPaint(painter: _Way(context, stops, turns)),
          ),
        ),
        // Three names beside each other want small letters. Larger ones stand under each other, in the same order.
        if (isLarge)
          for (final one in stops)
            NameAndFigure(
              least: Space.eight,
              way: Directionality.of(context),
              children: [
                Text(one.name, style: context.type.titleSmall),
                Text(one.at ?? '', style: quiet),
              ],
            )
        else
          Row(
            textDirection: TextDirection.ltr,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final one in stops)
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 2),
                    child: MergeSemantics(
                      child: Column(
                        children: [
                          Text(
                            one.name,
                            style: context.type.labelLarge,
                            textAlign: TextAlign.center,
                          ),
                          if (one.at case final at?)
                            Text(at, style: quiet, textAlign: TextAlign.center),
                        ],
                      ),
                    ),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// The hue of how it stands with one who heard.
HueStep Function(Spectrum hues) hueOfTurn(Json turn) => switch (codeOf(turn['state'])) {
  'done' => (hues) => hues.teal,
  'set_aside' => (hues) => hues.coral,
  'held_back' => (hues) => hues.amber,
  'waiting' || 'working' => (hues) => hues.aqua,
  _ => (hues) => hues.mute,
};

class _Way extends Painted {
  _Way(super.context, this.stops, this.turns);

  final List<WayStop> stops;
  final List<Json> turns;

  @override
  List<Object?> get drawn => [...stops, ...turns];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.height / 2;
    final column = size.width / stops.length;
    final at = [for (final (nth, _) in stops.indexed) column * (nth + 0.5)];
    Paint brush(Color colour, double wide) => Paint()
      ..color = colour
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = wide;

    // Outside until it was met here, and what passes between systems from there on.
    canvas.drawLine(
      Offset(at.first, middle),
      Offset(at[1], middle),
      brush(hues.sky.hue, 4)
        ..shader = LinearGradient(colors: [hues.sky.hue, hues.teal.hue])
            .createShader(Rect.fromLTRB(at.first, 0, at[1], size.height)),
    );
    if (at.length > 2) {
      canvas.drawLine(Offset(at[1], middle), Offset(at.last, middle), brush(hues.teal.hue, 4));
    }

    const end = 9.0;
    final to = size.width - end;
    final each = size.height / (turns.isEmpty ? 1 : turns.length);
    for (final (nth, turn) in turns.indexed) {
      final y = each * (nth + 0.5);
      final colour = hueOfTurn(turn)(hues).hue;
      final isDone = codeOf(turn['state']) == 'done';
      final half = (at.last + to) / 2;
      final thread = Path()
        ..moveTo(at.last, middle)
        ..cubicTo(half, middle, half, y, to - end, y);
      if (isDone) {
        canvas.drawPath(thread, brush(colour, 3));
      } else {
        // Broken: nothing came of it yet.
        for (final part in thread.computeMetrics()) {
          for (var gone = 0.0; gone < part.length; gone += 9) {
            canvas.drawPath(part.extractPath(gone, gone + 4), brush(colour, 2.5));
          }
        }
      }
      canvas.drawCircle(
        Offset(to, y),
        isDone ? 7 : 6,
        isDone ? (Paint()..color = colour) : brush(colour, 2.5),
      );
    }

    for (final (nth, stop) in stops.indexed) {
      final hue = nth == 0 ? hues.sky : hues.teal;
      final here = Offset(at[nth], middle);
      canvas
        ..drawCircle(here, 11, Paint()..color = stop.isOpen ? shades.tile : hue.hue)
        ..drawCircle(here, 4, Paint()..color = stop.isOpen ? hue.hue : hue.on);
      if (stop.isOpen) canvas.drawCircle(here, 10, brush(hue.hue, 2.5));
    }
  }
}
