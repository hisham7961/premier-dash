/// What was agreed, as houses on one ground: a project filled as high as its plan is shown to be done, and one plan as
/// houses that are as wide as each item weighs and as many floors high as it has to come through.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/metric.dart';
import '../../../widgets/figure_text.dart';
import '../../../widgets/primitives.dart';
import '../../../kit/kit.dart';
import 'tech_parts.dart';

/// Whole is what is shown, barred what only follows from the days, barred in grey what nobody tells, and an outline what is
/// not there yet or waits for a yes.
enum FloorLook { shown, follows, untold, open }

/// A house from the ground up. Each floor takes its share of the height, and what is left over stays bare.
class HouseFront extends StatelessWidget {
  const HouseFront(this.floors, {super.key, this.isBroken = false});

  final List<(double share, FloorLook look)> floors;

  /// Nothing stands here yet: the plot alone.
  final bool isBroken;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Front(context, floors, isBroken: isBroken),
    size: Size.infinite,
  );
}

class _Front extends Painted {
  _Front(super.context, this.floors, {required this.isBroken});

  final List<(double, FloorLook)> floors;
  final bool isBroken;

  @override
  List<Object?> get drawn => [...floors, isBroken];

  @override
  void paint(Canvas canvas, Size size) {
    final gap = floors.length > 1 ? 3.0 : 0.0;
    var foot = size.height;
    void edge(RRect area, Color color) => canvas.drawRRect(
      area.deflate(0.75),
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.5,
    );
    if (isBroken) {
      final area = Path()
        ..addRRect(
          RRect.fromRectAndRadius(
            (Offset.zero & size).deflate(0.75),
            const Radius.circular(Corner.small),
          ),
        );
      for (final line in area.computeMetrics()) {
        for (var at = 0.0; at < line.length; at += 9) {
          canvas.drawPath(
            line.extractPath(at, math.min(at + 5, line.length)),
            Paint()
              ..color = shades.text3
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5,
          );
        }
      }

      return;
    }
    for (final (share, look) in floors) {
      final high = share * size.height;
      final area = RRect.fromLTRBR(
        0,
        foot - math.max(high - gap, 2),
        size.width,
        foot,
        Radius.circular(math.min(Corner.small, high / 3)),
      );
      switch (look) {
        case FloorLook.shown:
          canvas.drawRRect(area, Paint()..color = hues.teal.hue);
        case FloorLook.follows:
          canvas.drawRRect(area, Paint()..color = hues.teal.hue.withValues(alpha: 0.22));
          hatch(canvas, area, color: hues.teal.hue);
        case FloorLook.untold:
          notYet(canvas, area);
        case FloorLook.open:
          edge(area, shades.text3);
      }
      foot -= high;
    }
  }
}

/// What the looks of a drawing mean, only those that are in it.
class FloorKey extends StatelessWidget {
  const FloorKey(this.marks, {super.key});

  final List<(FloorLook, String)> marks;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 14,
    runSpacing: 6,
    children: [
      for (final (look, name) in marks)
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: 6,
          children: [
            SizedBox(width: 18, height: 12, child: HouseFront([(1, look)])),
            Flexible(
              child: Text(
                name,
                style: context.type.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: context.shades.text2,
                ),
              ),
            ),
          ],
        ),
    ],
  );
}

/// A place in the street: a project with its plan, or the plot of one nobody wrote a plan for.
class Site {
  const Site(this.name, {required this.says, this.far, this.waits, this.hasPlan = true, this.open});

  final String name;

  /// What is heard of it.
  final String says;

  /// How far it is, where its plan holds.
  final Metric? far;

  /// The word for a plan nobody has answered yet.
  final String? waits;
  final bool hasPlan;
  final VoidCallback? open;
}

/// Every project of a company on one ground, filled as high as its plan is shown to be done. A plot without a plan is pressed to write its
/// first one.
class Street extends StatelessWidget {
  const Street(this.places, {super.key});

  final List<Site> places;

  static const _high = 104.0;
  static const _plot = 48.0;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final letters = MediaQuery.textScalerOf(context).scale(10) / 10;
      final most = (room.maxWidth / (102 * letters)).floor().clamp(2, 6);
      final across = math.max(math.min(places.length, most), math.min(most, 3));

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (var from = 0; from < places.length; from += across)
            _row(context, places.sublist(from, math.min(from + across, places.length)), across),
        ],
      );
    },
  );

  /// They stand on one ground, however much is written over one of them, and the names hang under it.
  Widget _row(BuildContext context, List<Site> its, int across) {
    final over = FigureSize.row.style(context);
    final high =
        its.any((one) => one.hasPlan && one.waits != null) && !its.any((one) => one.far != null)
        ? _high
        : its.any((one) => one.hasPlan)
        ? _high + MediaQuery.textScalerOf(context).scale(over.fontSize!) * 1.5 + Space.one
        : _plot;

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final one in its) Expanded(child: _Lot(one, high)),
        for (var bare = its.length; bare < across; bare++) const Expanded(child: SizedBox.shrink()),
      ],
    );
  }
}

class _Lot extends StatelessWidget {
  const _Lot(this.site, this.reach);

  final Site site;

  /// From the ground to the top of the highest of its row, with its figure.
  final double reach;

  @override
  Widget build(BuildContext context) {
    final (type, shades) = (context.type, context.shades);
    final strings = Strings.of(context);
    final small = type.bodySmall!.copyWith(color: shades.text2);
    final far = site.far;
    final (low, high) = far == null ? (null, null) : sharesOf(far);
    final isKnown = high != null;

    return Semantics(
      container: true,
      button: site.open != null,
      label: site.says,
      onTap: site.open,
      child: ExcludeSemantics(
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: site.open,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                height: reach,
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.end,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (site.hasPlan && site.waits == null)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(start: 2, bottom: Space.one),
                        child: Align(
                          alignment: AlignmentDirectional.bottomStart,
                          heightFactor: 1,
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: AlignmentDirectional.centerStart,
                            child: Text(
                              isKnown ? farAs(far!, isShort: true) : techWord(strings, 'isUntold'),
                              style: isKnown ? FigureSize.row.style(context) : small,
                              maxLines: 1,
                            ),
                          ),
                        ),
                      ),
                    Padding(
                      padding: const EdgeInsetsDirectional.only(end: Space.two),
                      child: SizedBox(
                        height: site.hasPlan ? Street._high : Street._plot,
                        child: Stack(
                          fit: StackFit.expand,
                          children: [
                            if (!site.hasPlan)
                              const HouseFront([], isBroken: true)
                            else if (site.waits != null)
                              const HouseFront([(1, FloorLook.open)])
                            else if (!isKnown)
                              const HouseFront([(1, FloorLook.untold)])
                            else ...[
                              const HouseFront([(1, FloorLook.open)]),
                              HouseFront([
                                if (low! > 0) (low, FloorLook.shown),
                                if (high > low) (high - low, FloorLook.untold),
                              ]),
                            ],
                            if (site.waits case final waits?)
                              Center(
                                child: Padding(
                                  padding: const EdgeInsets.all(Space.two),
                                  child: Text(waits, style: small, textAlign: TextAlign.center),
                                ),
                              ),
                            if (!site.hasPlan && site.open != null)
                              Icon(Signs.add, size: 20, color: shades.text),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              Container(
                height: 2,
                margin: const EdgeInsets.only(top: 3, bottom: Space.two),
                color: shades.text3,
              ),
              Padding(
                padding: const EdgeInsetsDirectional.only(end: Space.two),
                child: Text(
                  site.name,
                  style: type.bodySmall!.copyWith(color: shades.text),
                  textDirection: directionOf(site.name),
                  textAlign: readersEdge(context),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// An item of a plan as a house: how much it weighs, and its floors up to the step it needs.
typedef House = ({String name, double weight, List<FloorLook> floors, String says});

/// One plan. The finger goes along the houses, and what it is on is read under them.
class Skyline extends StatelessWidget {
  const Skyline(
    this.houses, {
    super.key,
    required this.floors,
    required this.chosen,
    required this.onChoose,
  });

  final List<House> houses;

  /// The names of the steps from the ground up.
  final List<String> floors;
  final int? chosen;
  final ValueChanged<int> onChoose;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final scaler = MediaQuery.textScalerOf(context);
      final small = context.type.bodySmall!.copyWith(
        fontSize: TypeStep.zero,
        height: 1.2,
        color: context.shades.text2,
      );
      final line = scaler.scale(TypeStep.zero) * 1.2;
      final floor = math.max(36.0, line * 2 + 6);
      final high = floor * floors.length;
      final named = room.maxWidth * (line > 18 ? 0.34 : 0.24);
      final wide = room.maxWidth - named - Space.two;
      final all = houses.fold(0.0, (sum, one) => sum + one.weight);
      final widths = [for (final one in houses) all > 0 ? wide * one.weight / all : 0.0];
      final isTurned = Directionality.of(context) == TextDirection.rtl;

      void at(double x) {
        final from = isTurned ? wide - x : x;
        var end = 0.0;
        for (final (index, own) in widths.indexed) {
          end += own;
          if (from > end && index < widths.length - 1) continue;
          if (index != chosen) {
            Feel.choose();
            onChoose(index);
          }

          return;
        }
      }

      return Semantics(
        label: houses.map((one) => one.says).join('\n'),
        child: ExcludeSemantics(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              SizedBox(
                width: named,
                child: Column(
                  children: [
                    for (final name in floors.reversed)
                      SizedBox(
                        height: floor,
                        child: Align(
                          alignment: AlignmentDirectional.centerStart,
                          child: Text(name, style: small, maxLines: 2),
                        ),
                      ),
                  ],
                ),
              ),
              GestureDetector(
                behavior: HitTestBehavior.opaque,
                excludeFromSemantics: true,
                onTapDown: (press) => at(press.localPosition.dx),
                onHorizontalDragStart: (drag) => at(drag.localPosition.dx),
                onHorizontalDragUpdate: (drag) => at(drag.localPosition.dx),
                child: SizedBox(
                  width: wide,
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      for (final (index, one) in houses.indexed)
                        SizedBox(
                          width: widths[index],
                          child: AnimatedOpacity(
                            duration: MediaQuery.disableAnimationsOf(context)
                                ? Duration.zero
                                : Time.quick,
                            opacity: chosen == null || chosen == index ? 1 : 0.35,
                            child: _house(context, one, widths[index], high, small, scaler),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      );
    },
  );

  Widget _house(
    BuildContext context,
    House one,
    double wide,
    double high,
    TextStyle small,
    TextScaler scaler,
  ) {
    final name = TextPainter(
      text: TextSpan(text: inOwnOrder(one.name), style: small),
      textDirection: TextDirection.ltr,
      textScaler: scaler,
    )..layout();
    final words = Text(
      inOwnOrder(one.name),
      style: small,
      textDirection: TextDirection.ltr,
      maxLines: 1,
      softWrap: false,
    );

    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 1.5),
          child: SizedBox(
            height: high,
            child: HouseFront([for (final look in one.floors) (1 / floors.length, look)]),
          ),
        ),
        Container(
          height: 2,
          margin: const EdgeInsets.only(bottom: Space.one),
          color: context.shades.text3,
        ),
        if (name.width <= wide - 4)
          words
        else if (name.height <= wide)
          RotatedBox(quarterTurns: 1, child: words),
      ],
    );
  }
}
