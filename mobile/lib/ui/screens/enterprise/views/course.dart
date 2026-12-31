/// How something went over time: up to three lines with their gaps, what was expected of the first, and what happened
/// meanwhile. A touch reads one step; every step stands as a row behind the line under the picture.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/hatch.dart' show hatch;
import '../../../widgets/motion.dart' show ChartSweep;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import 'figures.dart';
import 'view_scope.dart';

/// How an estimate is drawn: solid happened, broken did not.
const _broken = <double>[5, 4];

/// Three lines are told apart by the shape on them as well as by their colour.
enum _Point { round, square, point }

List<Color> _inks(BuildContext context, int many) => [
  context.hues.azure.hue,
  context.hues.violet.hue,
  context.hues.amber.hue,
];

class CoursePart extends StatefulWidget {
  const CoursePart(this.block, {super.key});

  final CourseBlock block;

  @override
  State<CoursePart> createState() => _CoursePartState();
}

class _CoursePartState extends State<CoursePart> {
  static const _height = 190.0;

  /// The step that is read. The last one of which anything is known, until somebody touches another.
  int? _touched;

  CourseBlock get _block => widget.block;

  int get _at =>
      _touched ??
      _block.steps.indices.lastWhere(
        (step) => _block.lines.any((line) => placeOf(line.values[step]) != null),
        orElse: () => 0,
      );

  @override
  void didUpdateWidget(CoursePart old) {
    super.didUpdateWidget(old);
    if (old.block.steps.length != _block.steps.length) _touched = null;
  }

  void _touch(double x, double width) {
    final many = _block.steps.length - 1;
    final at = (x / width * many).round().clamp(0, many);
    if (at != _at) setState(() => _touched = at);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final lines = _block.lines.take(_Point.values.length).toList();
    final inks = _inks(context, lines.length);
    final hasBand = _block.band.any((one) => one != null);
    // With one value there is nothing to draw: the row is the answer.
    final isDrawn =
        _block.steps.length > 1 &&
        lines.any((line) => line.values.any((one) => placeOf(one) != null));
    String step(int at) => _stepSaid(strings, formats, _block, at);
    final scale = _Scale.of(strings, _block, lines);
    Widget end(String said) => ExcludeSemantics(
      child: Text(said, textAlign: TextAlign.left, style: small),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isDrawn) ...[
          if (lines.length > 1 || hasBand)
            ExcludeSemantics(
              child: Wrap(
                spacing: 16,
                runSpacing: 4,
                children: [
                  for (final (at, line) in lines.indexed)
                    _Key(line.title.of(strings), ink: inks[at], point: _Point.values[at]),
                  if (hasBand) _Key(groundSay(strings, 'expected'), ink: inks[0]),
                ],
              ),
            ),
          const SizedBox(height: 8),
          if (scale.top case final said?) end(said),
          Semantics(
            image: true,
            label: groundSay(strings, 'pictureOf', {'title': _block.title.of(strings)}),
            child: SizedBox(
              height: _height,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                textDirection: TextDirection.ltr,
                spacing: 6,
                children: [
                  Align(
                    widthFactor: 1,
                    alignment: Alignment(0, scale.down(0, _height) / _height * 2 - 1),
                    child: end(formats.count(0)),
                  ),
                  Expanded(
                    child: LayoutBuilder(
                      builder: (context, box) => GestureDetector(
                        onTapDown: (touch) => _touch(touch.localPosition.dx, box.maxWidth),
                        onHorizontalDragUpdate: (touch) =>
                            _touch(touch.localPosition.dx, box.maxWidth),
                        child: ChartSweep(
                          child: SizedBox.expand(
                            child: CustomPaint(
                              painter: _Course(
                                lines: [
                                  for (final line in lines)
                                    [
                                      for (final one in line.values)
                                        switch (placeOf(one)) {
                                          final place? => (place, one.isEstimate),
                                          null => null,
                                        },
                                    ],
                                ],
                                band: [
                                  for (final one in _block.band)
                                    one == null
                                        ? null
                                        : (
                                            double.tryParse(one.low) ?? 0,
                                            double.tryParse(one.high) ?? 0,
                                          ),
                                ],
                                marks: {for (final mark in _block.marks) ?mark.at},
                                at: _at,
                                inks: inks,
                                ground: context.shades.tile,
                                guide: context.shades.text3,
                                chosen: context.shades.bone,
                                scale: scale,
                              ),
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (scale.bottom case final said?) end(said),
          const SizedBox(height: 4),
          // Time runs from left to right in both languages, and so do its two ends.
          ExcludeSemantics(
            child: Row(
              textDirection: TextDirection.ltr,
              spacing: 12,
              children: [
                Expanded(
                  child: Text(
                    formats.bucketShort(_block.steps.first, _block.every),
                    textAlign: TextAlign.left,
                    style: small,
                  ),
                ),
                Expanded(
                  child: Text(
                    formats.bucketShort(_block.steps.last, _block.every),
                    textAlign: TextAlign.right,
                    style: small,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
        ],
        Text(
          step(_at),
          style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
        ),
        for (final line in _block.lines)
          FactRow(line.title.of(strings), child: ViewFigure(line.values[_at])),
        if (_block.band.elementAtOrNull(_at) case final band?)
          ProseText(_bandSaid(strings, _block, band, _at), style: small),
      ],
    );
  }
}

/// What the height of the picture stands for: from the lowest figure in it to the highest, and always from nought, or
/// a small change would look like a great one. Its ends are written as the figures they are.
class _Scale {
  const _Scale._(this.low, this.high, {this.top, this.bottom});

  factory _Scale.of(Strings strings, CourseBlock block, List<LineOf> lines) {
    final unit = block.unit;
    final ends = [
      for (final line in lines)
        for (final one in line.values)
          if (placeOf(one) case final place?) (place, () => figureSaid(strings, one)),
      for (final band in block.band.nonNulls)
        for (final end in [band.low, band.high])
          if (double.tryParse(end) case final place?)
            (place, () => unit == null ? end : valueSaid(strings, end, unit)),
    ];
    if (ends.isEmpty) return const _Scale._(0, 1);
    final least = ends.reduce((one, other) => other.$1 < one.$1 ? other : one);
    final most = ends.reduce((one, other) => other.$1 > one.$1 ? other : one);
    if (least.$1 == 0 && most.$1 == 0) return const _Scale._(0, 1);

    return _Scale._(
      math.min(0, least.$1),
      math.max(0, most.$1),
      top: most.$1 > 0 ? most.$2() : null,
      bottom: least.$1 < 0 ? least.$2() : null,
    );
  }

  final double low;
  final double high;

  /// The highest figure, where it is above nought, and the lowest, where that is below it.
  final String? top;
  final String? bottom;

  static const _edge = 5.0;

  /// How far below the top of a picture of [height] a figure stands.
  double down(double place, double height) =>
      _edge + (high - place) / (high - low) * (height - 2 * _edge);
}

extension on List<Object?> {
  List<int> get indices => [for (var at = 0; at < length; at++) at];
}

String _stepSaid(Strings strings, Formats formats, CourseBlock block, int at) {
  final day = formats.bucket(block.steps[at], block.every);

  return switch (block.every) {
    'week' => '${groundSay(strings, 'every.week')} $day',
    'hour' => formats.dateTime(block.steps[at]),
    'quarter' => '${groundSay(strings, 'every.quarter')}: $day',
    _ => day,
  };
}

String _bandSaid(Strings strings, CourseBlock block, BandOf band, int at) {
  final unit = block.unit;
  String said(String value) => unit == null ? value : valueSaid(strings, value, unit);

  return phoneSay(strings, 'expectedBetween', {'low': said(band.low), 'high': said(band.high)});
}

/// What happened meanwhile, why something is missing, and every step with its figures.
List<Widget> courseFoot(BuildContext context, CourseBlock block) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final small = Theme.of(context).textTheme.bodySmall;

  return [
    for (final mark in block.marks)
      if ('${formats.date(mark.day)}: ${mark.said.of(strings)}' case final words)
        switch (context.opens(mark.link)) {
          final open? => LinkLine(words, open),
          null => ProseText(words, style: small),
        },
    ...whyLine(context, [
      for (final line in block.lines)
        for (final (at, one) in line.values.indexed) (_stepSaid(strings, formats, block, at), one),
    ]),
    if (block.steps.length > 1)
      Folded(
        title: phoneSay(strings, 'asFigures'),
        bare: true,
        children: [
          for (final at in block.steps.indices.reversed)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: MergeSemantics(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    Text(
                      _stepSaid(strings, formats, block, at),
                      style: small?.copyWith(
                        color: PremierColors.of(context).text,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    for (final line in block.lines)
                      ProseText(
                        '${line.title.of(strings)}: ${figureSaid(strings, line.values[at])}',
                        style: small,
                      ),
                  ],
                ),
              ),
            ),
        ],
      ),
  ];
}

class _Key extends StatelessWidget {
  const _Key(this.words, {required this.ink, this.point});

  final String words;
  final Color ink;

  /// Null for what was expected, which is a stretch and no line.
  final _Point? point;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      SizedBox(width: 22, height: 10, child: CustomPaint(painter: _Stroke(ink, point))),
      Flexible(child: Text(words, style: Theme.of(context).textTheme.bodySmall)),
    ],
  );
}

class _Stroke extends CustomPainter {
  const _Stroke(this.ink, this.point);

  final Color ink;
  final _Point? point;

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.height / 2;
    if (point case final point?) {
      canvas.drawLine(Offset(0, middle), Offset(size.width, middle), _line(ink));
      _mark(canvas, Offset(size.width / 2, middle), point, Paint()..color = ink);
    } else {
      hatch(canvas, RRect.fromRectXY(Offset.zero & size, 3, 3), color: ink, step: 5);
    }
  }

  @override
  bool shouldRepaint(_Stroke old) => ink != old.ink;
}

/// The shape of a line on one of its steps.
void _mark(Canvas canvas, Offset at, _Point point, Paint ink, [double half = 3.6]) =>
    switch (point) {
      _Point.round => canvas.drawCircle(at, half, ink),
      _Point.square => canvas.drawRect(Rect.fromCircle(center: at, radius: half - 0.4), ink),
      _Point.point => canvas.drawPath(
        Path()..addPolygon([
          at.translate(0, -half - 0.8),
          at.translate(half + 0.8, 0),
          at.translate(0, half + 0.8),
          at.translate(-half - 0.8, 0),
        ], true),
        ink,
      ),
    };

Paint _line(Color ink) => Paint()
  ..color = ink
  ..strokeWidth = 2
  ..strokeCap = StrokeCap.round;

/// A line from one point to another, broken as [stroke] says: so much drawn, so much left out.
void _along(Canvas canvas, Offset from, Offset to, Paint paint, List<double> stroke) {
  if (stroke.isEmpty) return canvas.drawLine(from, to, paint);
  final length = (to - from).distance;
  final way = (to - from) / math.max(length, 1);
  for (var gone = 0.0; gone < length; gone += stroke[0] + stroke[1]) {
    canvas.drawLine(from + way * gone, from + way * math.min(gone + stroke[0], length), paint);
  }
}

/// Painted from left to right in both languages, as every course in this app. A step nobody knows is a gap.
class _Course extends CustomPainter {
  const _Course({
    required this.lines,
    required this.band,
    required this.marks,
    required this.at,
    required this.inks,
    required this.ground,
    required this.guide,
    required this.chosen,
    required this.scale,
  });

  final _Scale scale;
  final List<List<(double, bool)?>> lines;
  final List<(double, double)?> band;
  final Set<int> marks;
  final int at;
  final List<Color> inks;
  final Color ground;
  final Color guide;
  final Color chosen;

  /// Beyond so many steps a shape on each would hide the line.
  static const _mostShapes = 16;

  @override
  void paint(Canvas canvas, Size size) {
    final many = math.max(1, lines.first.length - 1);
    const edge = 5.0;
    double x(int step) => edge + (size.width - 2 * edge) * step / many;
    double y(double value) => scale.down(value, size.height);

    // Every line across stands for a figure that is written beside it.
    for (final place in {scale.high, scale.low, 0.0}) {
      canvas.drawLine(
        Offset(0, y(place)),
        Offset(size.width, y(place)),
        Paint()
          ..color = guide.withValues(alpha: place == 0 ? 0.6 : 0.3)
          ..strokeWidth = 1,
      );
    }

    final stretch = Path();
    for (var step = 0; step + 1 < band.length; step++) {
      if ((band[step], band[step + 1]) case (final one?, final next?)) {
        stretch
          ..moveTo(x(step), y(one.$1))
          ..lineTo(x(step), y(one.$2))
          ..lineTo(x(step + 1), y(next.$2))
          ..lineTo(x(step + 1), y(next.$1))
          ..close();
      }
    }
    final around = stretch.getBounds();
    if (!around.isEmpty) {
      canvas
        ..save()
        ..clipPath(stretch);
      hatch(canvas, RRect.fromRectAndRadius(around, Radius.zero), color: guide, step: 6);
      canvas.restore();
    }

    for (final step in marks) {
      _along(
        canvas,
        Offset(x(step), 0),
        Offset(x(step), size.height),
        Paint()
          ..color = guide
          ..strokeWidth = 1,
        const [3, 3],
      );
    }
    canvas.drawLine(
      Offset(x(at), 0),
      Offset(x(at), size.height),
      Paint()
        ..color = guide.withValues(alpha: 0.5)
        ..strokeWidth = 1,
    );

    // One course alone stands on its ground, from nought to where it is.
    if (lines.length == 1) {
      final under = Path();
      for (var step = 0; step + 1 < lines.first.length; step++) {
        if ((lines.first[step], lines.first[step + 1]) case (final one?, final next?)) {
          under.addPolygon([
            Offset(x(step), y(0)),
            Offset(x(step), y(one.$1)),
            Offset(x(step + 1), y(next.$1)),
            Offset(x(step + 1), y(0)),
          ], true);
        }
      }
      canvas.drawPath(under, Paint()..color = inks.first.withValues(alpha: 0.2));
    }

    for (final (nth, line) in lines.indexed) {
      final pen = _line(inks[nth]);
      for (var step = 0; step < line.length; step++) {
        final one = line[step];
        if (one == null) continue;
        final here = Offset(x(step), y(one.$1));
        final next = step + 1 < line.length ? line[step + 1] : null;
        if (next != null) {
          final isEstimate = one.$2 || next.$2;
          _along(
            canvas,
            here,
            Offset(x(step + 1), y(next.$1)),
            pen,
            isEstimate ? _broken : const [],
          );
        }
        final isAlone = next == null && (step == 0 || line[step - 1] == null);
        final shape = _Point.values[nth];
        final hasShape = lines.length > 1 && line.length <= _mostShapes;
        // An estimate is open, and one with nothing beside it would not be seen at all.
        if (one.$2 || isAlone || hasShape || step == at) {
          final ink = step == at ? chosen : inks[nth];
          _mark(canvas, here, shape, Paint()..color = ground, step == at ? 6.4 : 5);
          _mark(canvas, here, shape, Paint()..color = ink, step == at ? 4.6 : 3.6);
          if (one.$2) _mark(canvas, here, shape, Paint()..color = ground, 1.8);
        }
      }
    }
  }

  @override
  bool shouldRepaint(_Course old) =>
      at != old.at || lines != old.lines || inks[0] != old.inks[0] || ground != old.ground;
}

/// Where a figure stood lately, beside it. Drawn between its own ends, for it shows the way and no amount.
class CourseLately extends StatelessWidget {
  const CourseLately(this.course, {super.key, required this.label});

  final List<double?> course;
  final String label;

  @override
  Widget build(BuildContext context) => Semantics(
    image: true,
    label: label,
    child: SizedBox(
      height: 32,
      width: double.infinity,
      child: CustomPaint(painter: _Lately(course, context.shades.text2)),
    ),
  );
}

class _Lately extends CustomPainter {
  const _Lately(this.course, this.ink);

  final List<double?> course;
  final Color ink;

  @override
  void paint(Canvas canvas, Size size) {
    final known = course.nonNulls.toList();
    if (known.length < 2) return;
    final (low, high) = (known.reduce(math.min), known.reduce(math.max));
    Offset at(int step, double value) => Offset(
      3 + (size.width - 6) * step / (course.length - 1),
      high == low ? size.height / 2 : 3 + (size.height - 6) * (1 - (value - low) / (high - low)),
    );
    for (var step = 0; step < course.length; step++) {
      final (one, next) = (course[step], course.elementAtOrNull(step + 1));
      if (one == null) continue;
      if (next != null) canvas.drawLine(at(step, one), at(step + 1, next), _line(ink));
      if (step == course.length - 1 || (next == null && (step == 0 || course[step - 1] == null))) {
        canvas.drawCircle(at(step, one), 2.6, Paint()..color = ink);
      }
    }
  }

  @override
  bool shouldRepaint(_Lately old) => course != old.course || ink != old.ink;
}
