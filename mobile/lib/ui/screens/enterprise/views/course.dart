/// How something went over time: up to three lines with their gaps, what was expected of the first, and what happened
/// meanwhile. A touch reads one step; every step stands as a row behind the line under the picture.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/motion.dart' show ChartSweep;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import 'figures.dart';
import 'view_scope.dart';

/// Three lines are told apart by how they are drawn as well as by their colour.
const _strokes = <List<double>>[
  [],
  [7, 4],
  [2, 3],
];

List<Color> _inks(BuildContext context) {
  final colors = PremierColors.of(context);

  return [colors.brand, colors.warning, colors.info];
}

class CoursePart extends StatefulWidget {
  const CoursePart(this.block, {super.key});

  final CourseBlock block;

  @override
  State<CoursePart> createState() => _CoursePartState();
}

class _CoursePartState extends State<CoursePart> {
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
    final inks = _inks(context);
    final lines = _block.lines.take(_strokes.length).toList();
    final hasBand = _block.band.any((one) => one != null);
    // With one value there is nothing to draw: the row is the answer.
    final isDrawn =
        _block.steps.length > 1 &&
        lines.any((line) => line.values.any((one) => placeOf(one) != null));
    String step(int at) => _stepSaid(strings, formats, _block, at);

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
                    _Key(line.title.of(strings), ink: inks[at], stroke: _strokes[at]),
                  if (hasBand) _Key(groundSay(strings, 'expected'), ink: inks[0], isBand: true),
                ],
              ),
            ),
          const SizedBox(height: 8),
          Semantics(
            image: true,
            label: groundSay(strings, 'pictureOf', {'title': _block.title.of(strings)}),
            child: LayoutBuilder(
              builder: (context, box) => GestureDetector(
                onTapDown: (touch) => _touch(touch.localPosition.dx, box.maxWidth),
                onHorizontalDragUpdate: (touch) => _touch(touch.localPosition.dx, box.maxWidth),
                child: ChartSweep(
                  child: SizedBox(
                    height: 190,
                    width: double.infinity,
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
                                : (double.tryParse(one.low) ?? 0, double.tryParse(one.high) ?? 0),
                        ],
                        marks: {for (final mark in _block.marks) ?mark.at},
                        at: _at,
                        inks: inks,
                        ground: Theme.of(context).colorScheme.surfaceContainer,
                        guide: PremierColors.of(context).subtle,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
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
          style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
        ),
        for (final line in _block.lines)
          FactRow(line.title.of(strings), child: ViewFigure(line.values[_at])),
        if (_block.band.elementAtOrNull(_at) case final band?)
          ProseText(_bandSaid(strings, _block, band, _at), style: small),
      ],
    );
  }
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
  final unit = block.lines.firstOrNull?.values.where((one) => one.isAvailable).firstOrNull;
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
    ...whyMissing(context, [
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
                        fontWeight: FontWeight.w600,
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
  const _Key(this.words, {required this.ink, this.stroke = const [], this.isBand = false});

  final String words;
  final Color ink;
  final List<double> stroke;
  final bool isBand;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      SizedBox(
        width: 22,
        height: 10,
        child: CustomPaint(painter: _Stroke(ink, stroke, isBand: isBand)),
      ),
      Flexible(child: Text(words, style: Theme.of(context).textTheme.bodySmall)),
    ],
  );
}

class _Stroke extends CustomPainter {
  const _Stroke(this.ink, this.stroke, {required this.isBand});

  final Color ink;
  final List<double> stroke;
  final bool isBand;

  @override
  void paint(Canvas canvas, Size size) => isBand
      ? canvas.drawRect(Offset.zero & size, Paint()..color = ink.withValues(alpha: 0.2))
      : _along(
          canvas,
          Offset(0, size.height / 2),
          Offset(size.width, size.height / 2),
          _line(ink),
          stroke,
        );

  @override
  bool shouldRepaint(_Stroke old) => ink != old.ink;
}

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
  });

  final List<List<(double, bool)?>> lines;
  final List<(double, double)?> band;
  final Set<int> marks;
  final int at;
  final List<Color> inks;
  final Color ground;
  final Color guide;

  @override
  void paint(Canvas canvas, Size size) {
    final places = [
      for (final line in lines)
        for (final one in line)
          if (one != null) one.$1,
      for (final one in band)
        if (one != null) ...[one.$1, one.$2],
    ];
    if (places.isEmpty) return;
    // Amounts are read from nought up, or a small change would look like a great one.
    var low = math.min(0.0, places.reduce(math.min));
    var high = math.max(0.0, places.reduce(math.max));
    if (low == high) high = low + 1;
    final room = (high - low) * 0.06;
    high += room;
    if (low < 0) low -= room;

    final many = math.max(1, lines.first.length - 1);
    const edge = 5.0;
    double x(int step) => edge + (size.width - 2 * edge) * step / many;
    double y(double value) => size.height - (value - low) / (high - low) * size.height;

    final thin = Paint()
      ..color = guide.withValues(alpha: 0.2)
      ..strokeWidth = 1;
    for (var part = 1; part < 4; part++) {
      final height = size.height * part / 4;
      canvas.drawLine(Offset(0, height), Offset(size.width, height), thin);
    }
    canvas.drawLine(
      Offset(0, y(0)),
      Offset(size.width, y(0)),
      Paint()
        ..color = guide.withValues(alpha: 0.6)
        ..strokeWidth = 1,
    );

    final shade = Paint()..color = inks[0].withValues(alpha: 0.16);
    for (var step = 0; step + 1 < band.length; step++) {
      if ((band[step], band[step + 1]) case (final one?, final next?)) {
        canvas.drawPath(
          Path()
            ..moveTo(x(step), y(one.$1))
            ..lineTo(x(step), y(one.$2))
            ..lineTo(x(step + 1), y(next.$2))
            ..lineTo(x(step + 1), y(next.$1))
            ..close(),
          shade,
        );
      }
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

    for (final (nth, line) in lines.indexed) {
      final pen = _line(inks[nth]);
      for (var step = 0; step < line.length; step++) {
        final one = line[step];
        if (one == null) continue;
        final here = Offset(x(step), y(one.$1));
        final next = step + 1 < line.length ? line[step + 1] : null;
        if (next != null) {
          _along(canvas, here, Offset(x(step + 1), y(next.$1)), pen, _strokes[nth]);
        }
        final isAlone = next == null && (step == 0 || line[step - 1] == null);
        // An estimate is an open point, and one with nothing beside it would not be seen at all.
        if (one.$2 || isAlone || step == at) {
          canvas.drawCircle(here, 4, Paint()..color = inks[nth]);
          if (one.$2) canvas.drawCircle(here, 2.2, Paint()..color = ground);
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
      child: CustomPaint(painter: _Lately(course, PremierColors.of(context).brand)),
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
