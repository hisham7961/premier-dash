/// How long the company can go without each thing it hangs on, on one line of time from an hour to a year. The body at its
/// end is as large as what goes through it, coral where nothing holds when it is gone.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import 'keep_parts.dart';

typedef Without = ({String name, int minutes, double? share, bool isCovered});

const _hour = 60;
const _day = 24 * _hour;

const _rings = [('hour', _hour), ('day', _day), ('week', 7 * _day), ('year', 365 * _day)];

/// Where so many minutes stand on the line: each further stretch is as many times the one before.
double _placeOf(int minutes) =>
    (math.log(math.max(minutes, 20) / 20) / math.log(365 * _day / 20)).clamp(0.0, 1.0);

class HoursWithout extends StatelessWidget {
  const HoursWithout(this.things, {super.key});

  /// The one that is missed first stands first.
  final List<Without> things;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => keepSay(strings, key);
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in things.indexed)
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (at > 0) const SizedBox(height: Space.three),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [
                    Expanded(child: NameText(one.name, style: context.type.labelLarge)),
                    // The first one's time is the figure over the drawing.
                    if (at > 0) Text(span(strings, one.minutes), style: context.type.labelLarge),
                  ],
                ),
                Semantics(
                  label: t(one.isCovered ? 'coveredKey' : 'bareKey'),
                  child: CustomPaint(
                    painter: _Without(context, one),
                    size: const Size(double.infinity, 34),
                  ),
                ),
              ],
            ),
          ),
        ExcludeSemantics(
          child: CustomPaint(
            painter: _Line(context, [
              for (final (key, minutes) in _rings) (t('rings.$key'), _placeOf(minutes)),
            ]),
            size: Size(
              double.infinity,
              MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.4,
            ),
          ),
        ),
        const SizedBox(height: Space.two),
        Wrap(
          spacing: Space.four,
          runSpacing: Space.one,
          children: [
            for (final isCovered in const [false, true])
              if (things.any((one) => one.isCovered == isCovered))
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    HueMark((hues) => isCovered ? hues.teal : hues.coral),
                    Flexible(child: Text(t(isCovered ? 'coveredKey' : 'bareKey'), style: small)),
                  ],
                ),
            Text(t('largerKey'), style: small),
          ],
        ),
      ],
    );
  }
}

class _Without extends Painted {
  _Without(super.context, this.one);

  final Without one;

  @override
  List<Object?> get drawn => [one];

  @override
  void paint(Canvas canvas, Size size) {
    final y = size.height / 2;
    final grid = Paint()
      ..color = shades.edge
      ..strokeWidth = 1;
    for (final (_, minutes) in _rings) {
      final x = _placeOf(minutes) * (size.width - 1);
      canvas.drawLine(Offset(x, 0), Offset(x, size.height), grid);
    }
    final hue = (one.isCovered ? hues.teal : hues.coral).hue;
    // As large as its share by the area; nobody said a share where it is a ring.
    final radius = one.share == null ? 5.0 : 5 + math.sqrt(one.share!.clamp(0, 100) / 100) * 8;
    final x = (_placeOf(one.minutes) * size.width).clamp(radius + 1, size.width - radius - 1);
    canvas.drawLine(
      Offset(0, y),
      Offset(x - radius, y),
      Paint()
        ..color = hue
        ..strokeWidth = 4
        ..strokeCap = StrokeCap.round,
    );
    canvas.drawCircle(
      Offset(x, y),
      one.share == null ? radius - 1 : radius,
      Paint()
        ..color = hue
        ..strokeWidth = 2.5
        ..style = one.share == null ? PaintingStyle.stroke : PaintingStyle.fill,
    );
  }
}

/// The times the line is read by, from left to right in both languages.
class _Line extends Painted {
  _Line(super.context, this.rings);

  final List<(String, double)> rings;

  @override
  List<Object?> get drawn => rings;

  @override
  void paint(Canvas canvas, Size size) {
    for (final (name, place) in rings) {
      words(
        canvas,
        name,
        Offset(place == 1 ? size.width : place * size.width, 2),
        align: place == 1 ? TextAlign.right : TextAlign.center,
      );
    }
  }
}
