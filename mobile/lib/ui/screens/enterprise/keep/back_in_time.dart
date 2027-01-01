/// How soon work goes on by each plan, against how long the company can be without the thing: a lane up to the time the
/// plan promises, hatched as long as nobody has tried it, and across it the line of what was said to be bearable. What of a
/// lane goes past that line is coral. The way grows by hour, day and week and not by minutes, so that an hour and a
/// fortnight both can be seen.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../stretches.dart';
import 'keep_parts.dart';

typedef Promise = ({String name, int back, int? bears, bool isTried, VoidCallback? onOpen});

/// The times a way is read by.
const ringsOfTime = [('hour', 60), ('day', 1440), ('week', 10080), ('month', 43200)];

class BackInTime extends StatelessWidget {
  const BackInTime(this.plans, {super.key});

  /// The one that is latest against what can be borne stands first; its time is the figure over the drawing.
  final List<Promise> plans;

  static bool isLate(Promise one) => one.bears != null && one.back > one.bears!;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final told = [
      for (final one in plans) ...[one.back, ?one.bears],
    ].where((one) => one > 0);
    final least = told.fold(60, math.min) / 3;
    final most = told.fold(1440, math.max) * 1.2;
    double placeOf(int minutes) =>
        minutes <= 0 ? 0 : math.log(math.max(minutes, least) / least) / math.log(most / least);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in plans.indexed)
          MergeSemantics(
            child: InkWell(
              onTap: one.onOpen,
              borderRadius: BorderRadius.circular(Corner.small),
              child: Padding(
                padding: EdgeInsets.only(top: at == 0 ? 0 : Space.three),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.three,
                      children: [
                        Expanded(child: NameText(one.name, style: context.type.labelLarge)),
                        if (at > 0) Text(span(strings, one.back), style: context.type.labelLarge),
                      ],
                    ),
                    Stretches(
                      [
                        (
                          from: 0,
                          to: placeOf(isLate(one) ? one.bears! : one.back),
                          look: one.isTried ? StretchLook.whole : StretchLook.hatched,
                          hue: (hues) => hues.teal,
                        ),
                        if (isLate(one))
                          (
                            from: placeOf(one.bears!),
                            to: placeOf(one.back),
                            look: one.isTried ? StretchLook.whole : StretchLook.hatched,
                            hue: (hues) => hues.coral,
                          ),
                      ],
                      high: 28,
                      isTime: true,
                      marks: [if (one.bears case final bears? when bears > 0) placeOf(bears)],
                    ),
                    if (one.bears case final bears?)
                      Text(
                        _opening(keepSay(strings, 'bearsOnly', {'span': span(strings, bears)})),
                        style: context.type.bodySmall,
                      ),
                  ],
                ),
              ),
            ),
          ),
        const SizedBox(height: Space.two),
        ExcludeSemantics(
          child: CustomPaint(
            painter: TimeRings(context, [
              for (final (key, minutes) in ringsOfTime)
                if (minutes > least && minutes < most)
                  (keepSay(strings, 'rings.$key'), placeOf(minutes)),
            ]),
            size: Size(double.infinity, MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 2),
          ),
        ),
      ],
    );
  }
}

/// What the stroke and the hatching mean, one under the other.
class BackInTimeKey extends StatelessWidget {
  const BackInTimeKey(this.plans, {super.key});

  final List<Promise> plans;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        if (plans.any((one) => one.bears != null))
          Text.rich(
            TextSpan(
              children: [
                WidgetSpan(
                  alignment: PlaceholderAlignment.middle,
                  child: Padding(
                    padding: const EdgeInsetsDirectional.only(end: Space.two),
                    child: Container(width: 2, height: 14, color: context.shades.text),
                  ),
                ),
                TextSpan(text: keepSay(strings, 'limitKey')),
              ],
            ),
            style: small,
          ),
        if (plans.any((one) => !one.isTried)) Text(keepSay(strings, 'hatchedKey'), style: small),
      ],
    );
  }
}

/// The times a way is read by, each at a short stroke, from left to right in both languages.
class TimeRings extends Painted {
  TimeRings(super.context, this.rings);

  final List<(String, double)> rings;

  @override
  List<Object?> get drawn => rings;

  @override
  void paint(Canvas canvas, Size size) {
    var free = double.negativeInfinity;
    for (final (name, place) in rings) {
      final x = place * size.width;
      canvas.drawLine(
        Offset(x, 0),
        Offset(x, 5),
        Paint()
          ..color = shades.edge
          ..strokeWidth = 1,
      );
      final align = place > 0.88
          ? TextAlign.right
          : place < 0.1
          ? TextAlign.left
          : TextAlign.center;
      // Two that would lie over each other leave the later one out: its stroke stands.
      if (x < free) continue;
      free = x + words(canvas, name, Offset(x, 7), align: align) + 14;
    }
  }
}

/// A line of its own begins with a capital; the same words stand inside a sentence elsewhere.
String _opening(String said) =>
    said.isEmpty ? said : '${said[0].toUpperCase()}${said.substring(1)}';
