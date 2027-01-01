/// A year of months by what came in and what went out in each of them.
library;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// One month: what came in and what went out, null where that is not known or nothing was written down.
class MonthMoved {
  const MonthMoved(
    this.name,
    this.says, {
    required this.short,
    this.came,
    this.went,
    this.isUnknown = false,
  });

  final String name;

  /// What it came to or how it stands, in words.
  final String says;
  final String short;
  final double? came;
  final double? went;

  /// Nobody has said anything about it.
  final bool isUnknown;
}

/// What came in over the line and what went out under it, a place for each month: hatched where nobody has
/// said anything, an outline where the month is not over. The finger reads a month.
class CameAndWent extends StatefulWidget {
  const CameAndWent(this.months, {super.key, required this.says, required this.names});

  /// The earliest first, never empty.
  final List<MonthMoved> months;
  final String says;

  /// What is over the line, and what is under it.
  final (String, String) names;

  @override
  State<CameAndWent> createState() => _CameAndWentState();
}

class _CameAndWentState extends State<CameAndWent> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final months = widget.months;
    final at = _at == null || _at! >= months.length ? null : _at;
    final quiet = context.type.labelSmall?.copyWith(color: context.shades.text2);

    return Drawing(
      says: widget.says,
      hasTable: false,
      rows: [for (final one in months) (one.name, one.says)],
      readout: at == null
          ? Padding(
              padding: const EdgeInsetsDirectional.only(top: Space.two),
              child: DrawingKey([
                (widget.names.$1, context.hues.violet.hue),
                (widget.names.$2, context.hues.coral.hue),
              ]),
            )
          : Readout(months[at].name, Text(months[at].says, style: context.type.titleSmall)),
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Finger(
              count: months.length,
              chosen: at,
              onChoose: (index) => setState(() => _at = index),
              child: CustomPaint(
                painter: _Year(context, months, at),
                size: const Size(double.infinity, 112),
              ),
            ),
            ExcludeSemantics(
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  for (final end in {months.first, months.last}) Text(end.short, style: quiet),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Year extends Painted {
  _Year(super.context, this.months, this.at);

  final List<MonthMoved> months;
  final int? at;

  @override
  List<Object?> get drawn => [
    at,
    for (final one in months) ...[one.came, one.went, one.isUnknown],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    double most(double? Function(MonthMoved one) of) =>
        months.fold(0, (most, one) => (of(one) ?? 0) > most ? of(one)! : most);
    final (up, down) = (most((one) => one.came), most((one) => one.went));
    const least = 12.0;
    final room = size.height - 2 * least - 2;
    final all = up + down;
    final over = all == 0 ? room / 2 : room * up / all;
    final floor = least + over;
    final wide = size.width / months.length;
    const gap = 5.0;

    for (final (index, one) in months.indexed) {
      final (from, until) = (index * wide + gap / 2, (index + 1) * wide - gap / 2);
      Color shown(Color color) =>
          color.withValues(alpha: color.a * (at != null && at != index ? 0.4 : 1));
      if (one.came == null && one.went == null) {
        final bed = RRect.fromRectAndRadius(
          Rect.fromLTRB(from, floor - least, until, floor + least + 2),
          const Radius.circular(6),
        );
        if (one.isUnknown) {
          notYet(canvas, bed, color: shown(hues.amber.hue));
        } else {
          canvas.drawRRect(
            bed.deflate(0.75),
            Paint()
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5
              ..color = shown(shades.text3),
          );
        }
        continue;
      }
      void post(double? amount, double most, double span, {required bool isUp}) {
        final tall = amount == null || most == 0 ? 0.0 : span * amount / most;
        final high = tall < 3 ? 3.0 : tall;
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            isUp
                ? Rect.fromLTRB(from, floor - high, until, floor)
                : Rect.fromLTRB(from, floor + 2, until, floor + 2 + high),
            Radius.circular(high < 8 ? 1.5 : 5),
          ),
          Paint()
            ..color = shown(tall == 0 ? shades.text3 : (isUp ? hues.violet.hue : hues.coral.hue)),
        );
      }

      post(one.came, up, over, isUp: true);
      post(one.went, down, room - over, isUp: false);
    }
  }
}
