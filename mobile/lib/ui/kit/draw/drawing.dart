/// What every drawing of the kit stands in: the figure under the finger, the drawing itself, and the
/// same as a table, by a button for everybody and at once for whoever hears the page.
///
/// Time runs from left to right in both languages. Solid happened; hatched did not: a plan, a forecast,
/// an estimate, what is not known.
library;

import 'dart:math' as math;

import 'package:flutter/semantics.dart' show SemanticsProperties;
import 'package:flutter/services.dart';
import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../act.dart';
import '../figure.dart';
import '../hatch.dart';
import '../light.dart';
import '../said.dart';
import '../signs.dart';
import '../touch.dart';

/// What the amounts of a drawing are, and so how they are written.
class Measure {
  const Measure({this.currency, this.decimals, this.unit = ''});

  final String? currency;
  final int? decimals;

  /// What follows the digits: a per cent, points.
  final String unit;

  String write(Decimal? value, {bool signed = false}) => value == null
      ? '—'
      : readsFromTheRight(unit)
      ? '\u2067${figureRun(_plain(value, signed), currency: currency)}$unit\u2069'
      : figureRun('${_plain(value, signed)}$unit', currency: currency);

  String _plain(Decimal value, bool signed) =>
      const MoneyFormat().format(value, decimals: decimals, signed: signed);

  /// Rounded to what fits at a mark: 1.74M. Under a thousand no more places than [decimals], and none that it has not.
  String brief(Decimal value) {
    if (value.isZero) return '0$unit';
    const money = MoneyFormat();
    final words = money.compact(value);
    final rounded = money.format(value, decimals: decimals);

    return '${words == money.format(value) && rounded.length < words.length ? rounded : words}$unit';
  }

  Widget digits(Decimal? value, {FigureSize size = FigureSize.head, bool signed = false}) =>
      Builder(
        builder: (context) => Digits(
          value,
          currency: currency,
          decimals: decimals,
          unit: unit,
          signed: signed,
          style: size.style(context),
        ),
      );
}

/// One place along a drawing.
class Plot {
  const Plot(
    this.label,
    this.value, {
    String? whole,
    this.isNotYet = false,
    this.isPartial = false,
    this.isEstimate = false,
    this.isMarked = false,
  }) : whole = whole ?? label;

  /// Short, under its mark. [whole] is said while it is chosen and in the table.
  final String label;
  final String whole;

  /// Null where nobody knows, which is drawn as nothing and said in words.
  final Decimal? value;

  /// It has not happened.
  final bool isNotYet;

  /// Some of it has: a month that is not over. What there is of it is known and still not the whole.
  final bool isPartial;

  /// Worked out from an approximation.
  final bool isEstimate;

  /// It stands out from the others, and the page says why.
  final bool isMarked;

  bool get isHatched => isNotYet || isPartial || isEstimate;

  /// Its name, and why it is hatched: it has not happened, it is not all there, it is worked out.
  String said(Strings strings) => [
    whole,
    if (isNotYet) strings('kit.notYet') else if (isPartial) strings('metric.partial'),
    if (isEstimate) strings('metric.estimate'),
  ].join(' · ');

  double? get at => value == null ? null : double.parse('$value');
}

/// The place that stands highest over nothing: what a drawing says before a finger is on it. Null where every place is
/// nought, below it or not known.
int? highestOf(List<Plot> plots) {
  int? found;
  for (final (index, one) in plots.indexed) {
    if ((one.at ?? 0) > 0 && one.at! > (found == null ? 0 : plots[found].at!)) found = index;
  }

  return found;
}

class Drawing extends StatefulWidget {
  const Drawing({
    super.key,
    required this.says,
    required this.rows,
    required this.child,
    this.readout,
    this.hasTable = true,
    this.isTable,
  });

  /// The finding, or what is drawn, for whoever hears the page.
  final String says;

  /// Everything that is drawn, by name and as it is written.
  final List<(String, String)> rows;
  final Widget child;

  /// What the finger is on, over the drawing.
  final Widget? readout;

  /// False where the same stands beside the drawing in words already.
  final bool hasTable;

  /// Whether it stands as a table, where the page has the [TableTurn] in a line of its own. Null leaves both to it.
  final bool? isTable;

  @override
  State<Drawing> createState() => _DrawingState();
}

/// Turns a drawing into its table and back.
class TableTurn extends StatelessWidget {
  const TableTurn({super.key, required this.isTable, required this.onTurn});

  final bool isTable;
  final VoidCallback onTurn;

  @override
  Widget build(BuildContext context) => RoundAct(
    isTable ? Signs.insight : Signs.rows,
    says: Strings.of(context)(isTable ? 'kit.drawing' : 'kit.table'),
    ground: const Color(0x00000000),
    ink: context.shades.text2,
    onPressed: onTurn,
  );
}

class _DrawingState extends State<Drawing> {
  bool? _asTable;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (widget.rows.isEmpty) return Blank(title: strings('metric.noData'), room: Room.row);

    final asTable =
        widget.hasTable &&
        (widget.isTable ?? _asTable ?? MediaQuery.accessibleNavigationOf(context));
    final turn = !widget.hasTable || widget.isTable != null
        ? null
        : TableTurn(isTable: asTable, onTurn: () => setState(() => _asTable = !asTable));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.readout != null || turn != null)
          Row(
            children: [
              Expanded(child: widget.readout ?? const SizedBox.shrink()),
              ?turn,
            ],
          ),
        if (asTable)
          _Table(says: widget.says, rows: widget.rows)
        else
          Semantics(container: true, label: widget.says, child: widget.child),
      ],
    );
  }
}

class _Table extends StatelessWidget {
  const _Table({required this.says, required this.rows});

  final String says;
  final List<(String, String)> rows;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: says,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, (name, figure)) in rows.indexed)
          MergeSemantics(
            child: Container(
              constraints: const BoxConstraints(minHeight: 40),
              decoration: index == 0
                  ? null
                  : BoxDecoration(
                      border: Border(top: BorderSide(color: context.shades.line)),
                    ),
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: Row(
                spacing: Space.three,
                children: [
                  Expanded(
                    child: Text(
                      name,
                      style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  Text(figure, style: context.type.labelLarge?.copyWith(fontFeatures: tabular)),
                ],
              ),
            ),
          ),
      ],
    ),
  );
}

/// The name of what is chosen, and its figure.
class Readout extends StatelessWidget {
  const Readout(this.name, this.figure, {super.key});

  /// Before a finger is on the drawing: its highest place, named as that. The last day of a period is often nought, and
  /// under the sum of the period it reads as a second answer. Nothing where nothing stands over the line.
  static Widget? atRest(BuildContext context, List<Plot> plots, Measure measure) {
    final at = highestOf(plots);
    if (at == null) return null;
    final strings = Strings.of(context);

    return Readout(
      strings('kit.highest', {'name': plots[at].said(strings)}),
      measure.digits(plots[at].value, size: FigureSize.head),
    );
  }

  final String name;
  final Widget figure;

  @override
  Widget build(BuildContext context) => Semantics(
    liveRegion: true,
    child: Wrap(
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: 10,
      children: [
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: figure,
        ),
        Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    ),
  );
}

/// Follows the finger along a drawing of [count] places, each as wide as the next. The arrows of a
/// keyboard do the same.
class Finger extends StatelessWidget {
  const Finger({
    super.key,
    required this.count,
    required this.chosen,
    required this.onChoose,
    required this.child,
    this.isDown = false,
  });

  final int count;
  final int? chosen;
  final ValueChanged<int> onChoose;
  final Widget child;

  /// The places lie under each other, and are pressed one by one.
  final bool isDown;

  void _to(int index) {
    if (index == chosen) return;
    Feel.choose();
    onChoose(index);
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      void at(Offset place, double high) => _to(
        ((isDown ? place.dy / high : place.dx / room.maxWidth) * count).floor().clamp(0, count - 1),
      );
      double high() => (context.findRenderObject()! as RenderBox).size.height;

      return Focus(
        onKeyEvent: (_, key) {
          if (key is KeyUpEvent) return KeyEventResult.ignored;
          final step = switch (key.logicalKey) {
            LogicalKeyboardKey.arrowLeft => -1,
            LogicalKeyboardKey.arrowRight => 1,
            _ => 0,
          };
          if (step == 0) return KeyEventResult.ignored;
          _to(((chosen ?? count) + step).clamp(0, count - 1));

          return KeyEventResult.handled;
        },
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          excludeFromSemantics: true,
          onTapDown: (press) => at(press.localPosition, high()),
          onHorizontalDragStart: isDown ? null : (drag) => at(drag.localPosition, high()),
          onHorizontalDragUpdate: isDown ? null : (drag) => at(drag.localPosition, high()),
          child: child,
        ),
      );
    },
  );
}

/// What the painters of the kit share: the shades, the words at the marks, and what is heard at each.
abstract class Painted extends CustomPainter {
  Painted(BuildContext context)
    : shades = context.shades,
      hues = context.hues,
      own = InHue.of(context),
      type = context.type.labelSmall!.copyWith(fontSize: TypeStep.zero, height: 1.2),
      scaler = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4);

  final Shades shades;
  final Spectrum hues;

  /// The hue of the matter that is drawn: of every mark that has none of its own.
  final HueStep own;
  final TextStyle type;
  final TextScaler scaler;

  /// What is drawn, compared to know whether it has to be drawn again.
  List<Object?> get drawn;

  /// Each mark by its place, with its name and figure.
  List<(Rect, String)> heard(Size size) => const [];

  double get line => scaler.scale(TypeStep.zero) * 1.2;

  /// Words at a mark, on a plate where they lie over others. [at] is the middle, or with [align] the edge they start or end at.
  double words(
    Canvas canvas,
    String text,
    Offset at, {
    Color? color,
    TextAlign align = TextAlign.center,
    bool isStrong = false,
    bool hasPlate = false,
    double? widest,
  }) {
    final line = TextPainter(
      text: TextSpan(
        text: text,
        style: type.copyWith(
          color: color ?? shades.text2,
          fontWeight: isStrong ? FontWeight.w700 : FontWeight.w400,
        ),
      ),
      textDirection: Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr,
      textScaler: scaler,
      maxLines: 1,
      ellipsis: '…',
    )..layout(maxWidth: widest ?? double.infinity);
    final shift = switch (align) {
      TextAlign.left => 0.0,
      TextAlign.right => line.width,
      _ => line.width / 2,
    };
    if (hasPlate) {
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          (at - Offset(shift + 4, 1)) & Size(line.width + 8, line.height + 2),
          const Radius.circular(Corner.mark),
        ),
        Paint()..color = shades.tile.withValues(alpha: 0.9),
      );
    }
    line.paint(canvas, at - Offset(shift, 0));
    final width = line.width;
    line.dispose();

    return width;
  }

  TextPainter _told(String text) => TextPainter(
    text: TextSpan(
      text: text,
      style: type.copyWith(
        color: hues.block == null ? shades.onSignal : shades.onBone,
        fontWeight: FontWeight.w700,
      ),
    ),
    textDirection: Bidi.detectRtlDirectionality(text) ? TextDirection.rtl : TextDirection.ltr,
    textScaler: scaler,
    maxLines: 1,
  )..layout();

  /// How wide the pill of [bubble] is.
  double bubbleWidth(String text) {
    final line = _told(text);
    final width = line.width + 18;
    line.dispose();

    return width;
  }

  /// The figure of the mark that stands out, on a pill whose point is [at], kept inside a drawing [widest] wide. Where
  /// marks beside it reach higher the pill stands at [clear], over all of them, and a stem leads down to its own.
  void bubble(Canvas canvas, String text, Offset at, {required double widest, double? clear}) {
    final line = _told(text);
    final (wide, high) = (line.width + 18, line.height + 6);
    final left = (at.dx - wide / 2).clamp(0.0, math.max(0.0, widest - wide)).toDouble();
    final foot = math.min(at.dy, clear ?? at.dy);
    final plate = Rect.fromLTWH(left, foot - 5 - high, wide, high);
    final ground = Paint()..color = shades.signal;
    final tip = at.dx.clamp(left + 9, left + wide - 9).toDouble();
    canvas.drawRRect(RRect.fromRectAndRadius(plate, Radius.circular(high / 2)), ground);
    if (at.dy - foot > 3) {
      canvas.drawLine(
        Offset(tip, plate.bottom - 1),
        Offset(tip, at.dy),
        Paint()
          ..color = shades.signal
          ..strokeWidth = 2
          ..strokeCap = StrokeCap.round,
      );
    } else {
      canvas.drawPath(
        Path()
          ..moveTo(tip - 6, plate.bottom - 1)
          ..lineTo(tip + 6, plate.bottom - 1)
          ..lineTo(at.dx.clamp(left + 4, left + wide - 4).toDouble(), at.dy)
          ..close(),
        ground,
      );
    }
    line
      ..paint(canvas, Offset(left + 9, plate.top + 3))
      ..dispose();
  }

  double widthOf(String text) {
    final line = TextPainter(
      text: TextSpan(text: text, style: type),
      textDirection: TextDirection.ltr,
      textScaler: scaler,
    )..layout();
    final width = line.width;
    line.dispose();

    return width;
  }

  /// A mark that stands up, lit at its cap. Wide enough, it carries a bead there.
  void column(
    Canvas canvas,
    RRect area, {
    HueStep? hue,
    bool isDown = false,
    double strength = 1,
    bool hasBead = true,
  }) {
    final of = (hue ?? own).behind(shades.tile, strength);
    canvas.drawRRect(
      area,
      Paint()
        ..shader = (isDown ? of.run(Alignment.bottomCenter, Alignment.topCenter) : of.run())
            .createShader(area.outerRect),
    );
    if (hasBead) _bead(canvas, area, of.lit, isDown: isDown);
  }

  /// The groove in the cap and the bead that lies in it.
  void _bead(Canvas canvas, RRect area, Color color, {bool isDown = false}) {
    if (area.width < 13 || area.height < area.width * 0.8) return;
    final r = math.min(area.width * 0.24, 7.0);
    final at = Offset(area.center.dx, isDown ? area.bottom - r * 0.55 : area.top + r * 0.55);
    canvas
      ..drawCircle(at, r * 1.75, Paint()..color = shades.tile)
      ..drawCircle(at, r, Paint()..color = color);
  }

  /// The chosen one, and what stands now: the mark of now with the wave running up in it.
  void bone(Canvas canvas, RRect area, {bool hasBead = true}) {
    canvas.drawRRect(area, Paint()..color = shades.now);
    if (area.width >= 9 && area.height >= 16) {
      final isBlack = shades.now.computeLuminance() < 0.2;
      final wave = Paint()
        ..color = isBlack ? shades.signal : shades.onSignal.withValues(alpha: 0.42)
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.7;
      canvas
        ..save()
        ..clipRRect(area.deflate(isBlack ? 1.5 : 0));
      final (left, right, half) = (area.left, area.right, area.width / 2);
      for (var y = area.bottom - 4; y > area.top + 5; y -= 7) {
        canvas.drawPath(
          Path()
            ..moveTo(left, y)
            ..quadraticBezierTo(left + half / 2, y - 5, left + half, y)
            ..quadraticBezierTo(right - half / 2, y + 5, right, y),
          wave,
        );
      }
      canvas.restore();
    }
    if (hasBead) _bead(canvas, area, shades.now);
  }

  /// A mark that lies: lit where it ends, deep where it begins.
  void lying(Canvas canvas, RRect area, HueStep hue, {required bool isStart}) => canvas.drawRRect(
    area,
    Paint()
      ..shader =
          (isStart
                  ? hue.run(Alignment.centerRight, Alignment.centerLeft)
                  : hue.run(Alignment.centerLeft, Alignment.centerRight))
              .createShader(area.outerRect),
  );

  /// The hue a colour with a meaning is drawn in.
  HueStep hueOf(Color color) => hueFor(shades, hues, color, own);

  void dashes(Canvas canvas, Offset from, Offset to, Color color, {double wide = 1}) {
    final (whole, paint) = (
      (to - from).distance,
      Paint()
        ..color = color
        ..strokeWidth = wide,
    );
    if (whole == 0) return;
    final way = (to - from) / whole;
    for (var at = 0.0; at < whole; at += 7) {
      canvas.drawLine(from + way * at, from + way * math.min(at + 4, whole), paint);
    }
  }

  @override
  SemanticsBuilderCallback get semanticsBuilder =>
      (size) => [
        for (final (rect, says) in heard(size))
          CustomPainterSemantics(
            rect: rect,
            properties: SemanticsProperties(label: says, textDirection: TextDirection.ltr),
          ),
      ];

  @override
  bool shouldRepaint(covariant Painted oldDelegate) =>
      oldDelegate.shades != shades ||
      oldDelegate.scaler != scaler ||
      !_same(oldDelegate.drawn, drawn);

  @override
  bool shouldRebuildSemantics(covariant Painted oldDelegate) => shouldRepaint(oldDelegate);

  static bool _same(List<Object?> a, List<Object?> b) {
    if (a.length != b.length) return false;
    for (var i = 0; i < a.length; i++) {
      if (a[i] != b[i]) return false;
    }

    return true;
  }
}

/// The key of a drawing: what a mark is, in words beside a small piece of it.
class DrawingKey extends StatelessWidget {
  const DrawingKey(this.marks, {super.key});

  /// The colour of a mark, or null for what is hatched.
  final List<(String, Color?)> marks;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 14,
    runSpacing: 6,
    children: [
      for (final (name, color) in marks)
        Row(
          mainAxisSize: MainAxisSize.min,
          spacing: 6,
          children: [
            SizedBox(width: 16, height: 10, child: CustomPaint(painter: _KeyMark(context, color))),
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

class _KeyMark extends Painted {
  _KeyMark(super.context, this.color);

  final Color? color;

  @override
  List<Object?> get drawn => [color];

  @override
  void paint(Canvas canvas, Size size) {
    final area = RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(Corner.mark));
    if (color case final color?) {
      lying(canvas, area, hueOf(color), isStart: true);
    } else {
      notYet(canvas, area);
    }
  }
}

/// The hue a colour with a meaning is drawn in: better, worse, to be watched, harmful, chosen.
HueStep hueFor(Shades shades, Spectrum hues, Color color, HueStep own) {
  if (color == shades.outflow || color == shades.critical) return hues.coral;
  if (color == shades.signal || color == shades.accent || color == shades.signalInk) {
    return hues.lime;
  }
  if (color == shades.watch || color == shades.fourth) return hues.amber;
  if (color == shades.good || color == shades.inflow) return hues.teal;
  if (color == shades.third) return hues.violet;
  if (color == shades.bone || color == shades.text) return own;
  if (color == shades.text3 || color == shades.body || color == shades.text2) return hues.mute;

  return HueStep(
    Color.lerp(color, Colors.white, 0.25)!,
    color,
    Color.lerp(color, Colors.black, 0.25)!,
    color,
    from: color,
    to: color,
    on: shades.onBone,
  );
}

extension Hatching on Painted {
  /// What did not happen: slanted lines inside an edge.
  void notYet(Canvas canvas, RRect area, {Color? color}) {
    final ink = color ?? hues.hatch;
    canvas.drawRRect(area, Paint()..color = ink.withValues(alpha: 0.10));
    hatch(canvas, area, color: ink, step: 6);
    canvas.drawRRect(
      area.deflate(0.5),
      Paint()
        ..color = ink
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.3,
    );
  }
}
