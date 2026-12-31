/// What the center paints. A score is a rose of its parts. Two pictures compare things: a field of points on two axes, and a grid of a few steps
/// each way. Every point carries a number, and the list under the picture says whose it is with both of
/// its values, so nothing is read from the picture alone. A screen reader hears one sentence for the
/// picture and then the list.
library;

import 'dart:math' as math;

import 'package:flutter/foundation.dart' show listEquals;
import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show FewRows;
import 'said.dart';

/// One thing in a [ScatterField], with its place on both axes. A value that is not known is null: the
/// thing is listed and has no point, because a nought would put it in a corner nobody measured.
class ScatterPoint {
  const ScatterPoint({
    required this.name,
    required this.across,
    required this.up,
    this.group,
    this.onTap,
  });

  final String name;

  /// A number or its text, as the server sends it.
  final Object? across;
  final Object? up;

  /// The key of the [ScatterGroup] it belongs to.
  final String? group;
  final VoidCallback? onTap;

  bool get _isPlaced => shareOf(across) != null && shareOf(up) != null;
}

/// What an axis stands for and how far it runs. Where no end is said it runs as far as the values do.
class ScatterAxis {
  const ScatterAxis(
    this.label, {
    this.isPercent = false,
    this.min,
    this.max,
    this.line,
    this.lineLabel,
    this.write,
  });

  final String label;
  final bool isPercent;
  final num? min;
  final num? max;

  /// A line across the picture to read the points against, and what it is.
  final num? line;
  final String? lineLabel;

  /// How a value is written where it is more than a number: an amount in its currency, days as days.
  final String Function(Object value)? write;

  /// Both ends, so that every value lies between them.
  (double, double) _ends(Iterable<num> values) {
    final all = [...values, ?line];
    var low = [?min ?? (isPercent ? 0 : null), ...all].reduce(math.min).toDouble();
    var high = [?max, ...all].reduce(math.max).toDouble();
    if (low == high) (low, high) = (low - 1, high + 1);

    return (low, high);
  }
}

/// Those that belong together, told apart by their shape as well as by their colour.
typedef ScatterGroup = ({String key, String label});

class ScatterField extends StatelessWidget {
  const ScatterField({
    super.key,
    required this.points,
    required this.across,
    required this.up,
    this.groups = const [],
    this.sentence,
  });

  /// The most a phone can tell apart in one picture. The list has all of them.
  static const mostDrawn = 24;

  final List<ScatterPoint> points;
  final ScatterAxis across;
  final ScatterAxis up;

  /// Three at the most, in a lasting order: a filter that leaves one out changes no colour.
  final List<ScatterGroup> groups;

  /// What the picture shows, for whoever cannot see it. How many there are and the axes otherwise.
  final String? sentence;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final formats = Formats(strings.locale.languageCode);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.chart.$key', args);

    final placed = points.where((point) => point._isPlaced).toList();
    final without = points.where((point) => !point._isPlaced).toList();
    final drawn = placed.take(mostDrawn).toList();
    String written(Object? value, ScatterAxis axis) => value != null && axis.write != null
        ? axis.write!(value)
        : valueText(strings, value, axis.isPercent ? 'percent' : null) ?? t('notKnown');

    final acrossEnds = drawn.isEmpty
        ? (0.0, 1.0)
        : across._ends([for (final one in drawn) shareOf(one.across)!]);
    final upEnds = drawn.isEmpty
        ? (0.0, 1.0)
        : up._ends([for (final one in drawn) shareOf(one.up)!]);
    double share(num value, (double, double) ends) => (value - ends.$1) / (ends.$2 - ends.$1);
    // The axis says how far it runs, because nothing else on the picture does.
    String runs(ScatterAxis axis, (double, double) ends) =>
        '${axis.label}: ${strings('strategy.parts.figure.between', {'from': written(ends.$1, axis), 'to': written(ends.$2, axis)})}';
    final inks = [colors.brand, colors.warning, colors.info];
    int groupOf(ScatterPoint point) =>
        groups.indexWhere((group) => group.key == point.group).clamp(0, inks.length - 1);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (drawn.isEmpty)
          ProseText(t('nothing'), style: small)
        else ...[
          if (groups.length > 1) ...[
            Wrap(
              spacing: Space.two,
              runSpacing: 4,
              children: [
                for (final (index, group) in groups.take(inks.length).indexed)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: 6,
                    children: [
                      _Mark(shape: index, color: inks[index]),
                      Flexible(child: Text(group.label, style: small)),
                    ],
                  ),
              ],
            ),
            const SizedBox(height: 8),
          ],
          Text(runs(up, upEnds), style: small),
          const SizedBox(height: 8),
          Semantics(
            label:
                sentence ??
                t('scatterSays', {
                  'count': formats.count(points.length),
                  'across': across.label,
                  'up': up.label,
                }),
            child: ExcludeSemantics(
              child: SizedBox(
                height: 240,
                child: CustomPaint(
                  size: Size.infinite,
                  painter: _Field(
                    at: [
                      for (final one in drawn)
                        (
                          share(shareOf(one.across)!, acrossEnds),
                          share(shareOf(one.up)!, upEnds),
                          groupOf(one),
                        ),
                    ],
                    lineAcross: across.line == null ? null : share(across.line!, acrossEnds),
                    lineUp: up.line == null ? null : share(up.line!, upEnds),
                    inks: inks,
                    ink: Theme.of(context).colorScheme.surface,
                    guide: colors.subtle,
                    mark: colors.muted,
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 8),
          Text(runs(across, acrossEnds), style: small),
          for (final axis in [across, up])
            if (axis.line != null && axis.lineLabel != null)
              Text('${axis.lineLabel}: ${written(axis.line, axis)}', style: small),
          if (placed.length > drawn.length)
            ProseText(t('drawn', {'n': formats.count(drawn.length)}), style: small),
          if (without.isNotEmpty)
            ProseText(
              strings.plural('strategy.parts.chart.unplaced', without.length),
              style: small,
            ),
        ],
        const SizedBox(height: 8),
        FewRows([
          for (final (index, point) in [...placed, ...without].indexed)
            ListTile(
              contentPadding: EdgeInsets.zero,
              // One that is only in the list has no number, because nothing in the picture carries it.
              leading: index < drawn.length
                  ? _Number(index + 1, color: inks[groupOf(point)])
                  : null,
              title: Text(isolated(point.name)),
              subtitle: Text(
                [
                  if (groups.length > 1)
                    ?groups.where((group) => group.key == point.group).firstOrNull?.label,
                  '${across.label}: ${written(point.across, across)}',
                  '${up.label}: ${written(point.up, up)}',
                ].join('\n'),
                style: small,
              ),
              onTap: point.onTap,
            ),
        ], most: 6),
      ],
    );
  }
}

/// The shape of a group, as it stands in the picture.
class _Mark extends StatelessWidget {
  const _Mark({required this.shape, required this.color});

  final int shape;
  final Color color;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox.square(dimension: 14, child: CustomPaint(painter: _Shape(shape, color))),
  );
}

class _Shape extends CustomPainter {
  const _Shape(this.shape, this.color);

  final int shape;
  final Color color;

  @override
  void paint(Canvas canvas, Size size) => canvas.drawPath(
    _shapeOf(shape, size.center(Offset.zero), size.width / 2),
    Paint()..color = color,
  );

  @override
  bool shouldRepaint(_Shape old) => old.shape != shape || old.color != color;
}

/// A circle, a square and a diamond: the three that hold a number.
Path _shapeOf(int shape, Offset centre, double radius) => switch (shape) {
  1 => Path()..addRect(Rect.fromCircle(center: centre, radius: radius * 0.88)),
  2 =>
    Path()..addPolygon([
      centre - Offset(0, radius * 1.25),
      centre + Offset(radius * 1.25, 0),
      centre + Offset(0, radius * 1.25),
      centre - Offset(radius * 1.25, 0),
    ], true),
  _ => Path()..addOval(Rect.fromCircle(center: centre, radius: radius)),
};

/// The number of a point, as it stands in the picture.
class _Number extends StatelessWidget {
  const _Number(this.number, {required this.color});

  final int number;
  final Color color;

  @override
  Widget build(BuildContext context) => CircleAvatar(
    radius: 13,
    backgroundColor: color,
    child: Text(
      '$number',
      textScaler: TextScaler.noScaling,
      style: TextStyle(
        fontSize: TypeStep.zero,
        fontWeight: FontWeight.w500,
        color: Theme.of(context).colorScheme.surface,
      ),
    ),
  );
}

/// The numbers of an axis rise from left to right in every language, so this is painted the same in both.
class _Field extends CustomPainter {
  const _Field({
    required this.at,
    required this.lineAcross,
    required this.lineUp,
    required this.inks,
    required this.ink,
    required this.guide,
    required this.mark,
  });

  /// Where each stands, as a share of the picture, and which group it is of.
  final List<(double, double, int)> at;
  final double? lineAcross;
  final double? lineUp;
  final List<Color> inks;
  final Color ink;
  final Color guide;
  final Color mark;

  static const _radius = 11.0;

  @override
  void paint(Canvas canvas, Size size) {
    final lines = Paint()
      ..color = guide.withValues(alpha: 0.35)
      ..strokeWidth = 1;
    for (final step in const [0.0, 0.5, 1.0]) {
      canvas
        ..drawLine(Offset(0, size.height * step), Offset(size.width, size.height * step), lines)
        ..drawLine(Offset(size.width * step, 0), Offset(size.width * step, size.height), lines);
    }

    final (wide, high) = (size.width - _radius * 2, size.height - _radius * 2);
    Offset place(double across, double up) =>
        Offset(_radius + wide * across, _radius + high * (1 - up));
    final against = Paint()
      ..color = mark
      ..strokeWidth = 1.5;
    if (lineAcross case final x?) {
      canvas.drawLine(Offset(place(x, 0).dx, 0), Offset(place(x, 0).dx, size.height), against);
    }
    if (lineUp case final y?) {
      canvas.drawLine(Offset(0, place(0, y).dy), Offset(size.width, place(0, y).dy), against);
    }

    // The first of the list lies on top where two fall together.
    for (final (index, (across, up, group)) in at.indexed.toList().reversed) {
      final centre = place(across, up);
      final shape = _shapeOf(group, centre, _radius);
      canvas
        ..drawPath(shape, Paint()..color = inks[group])
        ..drawPath(
          shape,
          Paint()
            ..color = ink
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1.5,
        );
      final number = TextPainter(
        text: TextSpan(
          text: '${index + 1}',
          style: TextStyle(color: ink, fontSize: TypeStep.zero, fontWeight: FontWeight.w500),
        ),
        textDirection: TextDirection.ltr,
      )..layout();
      number.paint(canvas, centre - Offset(number.width / 2, number.height / 2));
    }
  }

  @override
  bool shouldRepaint(_Field old) =>
      !listEquals(old.at, at) ||
      old.lineAcross != lineAcross ||
      old.lineUp != lineUp ||
      !listEquals(old.inks, inks) ||
      old.guide != guide;
}

/// One thing in a [StepMatrix]: its step on both axes, counted from the lowest. One whose step nobody said is
/// null there: it is listed and stands in no cell.
typedef MatrixEntry = ({String name, int? across, int? up, VoidCallback? onTap});

/// A grid of a few steps each way, how likely against how grave for instance. A cell says how many stand
/// in it, and a tap lists them. Under it stand all of them, the gravest cell first.
class StepMatrix extends StatefulWidget {
  const StepMatrix({
    super.key,
    required this.entries,
    required this.across,
    required this.up,
    required this.acrossSteps,
    required this.upSteps,
    this.row,
  });

  final List<MatrixEntry> entries;

  /// How one of them is listed, where the page has more to say of it than its name and its place.
  final Widget Function(MatrixEntry one)? row;

  final String across;
  final String up;

  /// What the steps are called, from the lowest.
  final List<String> acrossSteps;
  final List<String> upSteps;

  @override
  State<StepMatrix> createState() => _StepMatrixState();
}

class _StepMatrixState extends State<StepMatrix> {
  (int, int)? _chosen;

  @override
  void didUpdateWidget(StepMatrix old) {
    super.didUpdateWidget(old);
    if (_chosen case final cell? when _in(cell).isEmpty) _chosen = null;
  }

  static int _weight(MatrixEntry one) =>
      one.across == null || one.up == null ? -1 : one.across! + one.up!;

  static String _named(Strings strings, List<String> steps, int? at) =>
      at == null || at < 0 || at >= steps.length
      ? strings('strategy.parts.chart.notKnown')
      : steps[at];

  List<MatrixEntry> _in((int, int) cell) => [
    for (final one in widget.entries)
      if ((one.across, one.up) == cell) one,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final shown = _chosen == null ? [...widget.entries] : _in(_chosen!);
    shown.sort((a, b) => _weight(b).compareTo(_weight(a)));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(widget.up, style: small),
        const SizedBox(height: 6),
        for (var up = widget.upSteps.length - 1; up >= 0; up--)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(widget.upSteps[up], style: small),
                const SizedBox(height: 2),
                Row(
                  spacing: 4,
                  children: [
                    for (var across = 0; across < widget.acrossSteps.length; across++)
                      Expanded(child: _cell(context, strings, across, up)),
                  ],
                ),
              ],
            ),
          ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            for (final step in widget.acrossSteps)
              Expanded(
                child: Text(step, style: small, textAlign: TextAlign.center),
              ),
          ],
        ),
        const SizedBox(height: 4),
        Text(widget.across, style: small, textAlign: TextAlign.end),
        const SizedBox(height: 8),
        if (_chosen case (final across, final up))
          Row(
            children: [
              Expanded(
                child: Text(
                  strings('strategy.parts.chart.cell', {
                    'up': widget.upSteps[up],
                    'across': widget.acrossSteps[across],
                  }),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
              ),
              TextButton(
                onPressed: () => setState(() => _chosen = null),
                child: Text(strings('strategy.parts.chart.showAll')),
              ),
            ],
          ),
        FewRows([
          for (final one in shown)
            if (widget.row case final row?)
              row(one)
            else
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(isolated(one.name)),
                subtitle: Text(
                  '${widget.up}: ${_named(strings, widget.upSteps, one.up)}\n'
                  '${widget.across}: ${_named(strings, widget.acrossSteps, one.across)}',
                  style: small,
                ),
                onTap: one.onTap,
              ),
        ], most: 6),
      ],
    );
  }

  Widget _cell(BuildContext context, Strings strings, int across, int up) {
    final colors = PremierColors.of(context);
    final scheme = Theme.of(context).colorScheme;
    final held = _in((across, up)).length;
    final most = widget.acrossSteps.length + widget.upSteps.length - 2;
    // The two light grades of the app carry its text, the darkest one its ground, as in the risk grid.
    final (fill, ink) = held == 0
        ? (scheme.surfaceContainerHighest.withValues(alpha: 0.4), colors.muted)
        : switch (most == 0 ? 0 : ((across + up) * 2 / most).round()) {
            0 => (colors.heat[0], colors.text),
            1 => (colors.heat[1], colors.text),
            _ => (colors.heat[3], scheme.surfaceContainer),
          };

    return Semantics(
      button: held > 0,
      selected: _chosen == (across, up),
      label: strings('strategy.parts.chart.cellSays', {
        'count': Formats(strings.locale.languageCode).count(held),
        'up': widget.upSteps[up],
        'across': widget.acrossSteps[across],
      }),
      excludeSemantics: true,
      child: Material(
        color: fill,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(Corner.mark),
          side: _chosen == (across, up)
              ? BorderSide(color: colors.text, width: 2)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: held == 0
              ? null
              : () => setState(() => _chosen = _chosen == (across, up) ? null : (across, up)),
          child: SizedBox(
            height: 48,
            child: Center(
              child: held == 0
                  ? null
                  : Text(
                      '$held',
                      style: TextStyle(fontWeight: FontWeight.w500, color: ink),
                    ),
            ),
          ),
        ),
      ),
    );
  }
}

/// A part of a score: its name, what it weighs and how it stands.
class Petal {
  const Petal({required this.name, required this.weight, required this.value});

  final String name;
  final double weight;

  /// Out of a hundred, or null where nobody knows.
  final double? value;
}

/// The hue of a part by its place in the score, the same in the petal and in its row.
HueStep hueOfPart(int place, Spectrum hues) =>
    [hues.teal, hues.violet, hues.azure, hues.amber, hues.orchid, hues.sky, hues.coral][place % 7];

/// A score and what it is made of: every part is a petal as wide as it weighs and as long as it stands, out of a hundred.
/// A part nothing is known of is hatched to its whole length and never short. The finger holds one petal, and the page
/// reads it.
class Rose extends StatelessWidget {
  const Rose(
    this.petals, {
    super.key,
    required this.says,
    required this.middle,
    this.chosen,
    required this.onChoose,
  });

  final List<Petal> petals;

  /// All parts with their figures, for whoever hears the page.
  final String says;

  /// What stands in the open middle: the score itself.
  final Widget? middle;
  final int? chosen;

  /// Null where the finger let the petal go again.
  final ValueChanged<int?> onChoose;

  static const double widest = 300;
  static const double _hole = 0.34;

  double get _whole => petals.fold<double>(0, (sum, one) => sum + one.weight);

  /// Which petal lies at [place], or null in the middle and outside.
  int? _at(Offset place, double wide) {
    final from = place - Offset(wide / 2, wide / 2);
    if (from.distance < wide / 2 * _hole || from.distance > wide / 2) return null;
    var turn =
        (math.atan2(from.dy, from.dx) + math.pi / 2) % (math.pi * 2) / (math.pi * 2) * _whole;
    for (final (index, one) in petals.indexed) {
      if ((turn -= one.weight) <= 0) return index;
    }

    return null;
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final wide = math.min(room.maxWidth, widest);

      return Center(
        child: Semantics(
          container: true,
          image: true,
          label: says,
          child: GestureDetector(
            onTapUp: (tap) {
              final at = _at(tap.localPosition, wide);
              Feel.choose();
              onChoose(at == chosen ? null : at);
            },
            child: SizedBox.square(
              dimension: wide,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  Positioned.fill(child: CustomPaint(painter: _Petals(this, context))),
                  if (middle != null)
                    ExcludeSemantics(
                      child: SizedBox(
                        width: wide * _hole * 0.86,
                        child: FittedBox(fit: BoxFit.scaleDown, child: middle),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      );
    },
  );
}

class _Petals extends Painted {
  _Petals(this.of, super.context);

  final Rose of;

  @override
  List<Object?> get drawn => [
    of.chosen,
    for (final one in of.petals) ...[one.weight, one.value],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.center(Offset.zero);
    final outer = size.width / 2;
    final inner = outer * Rose._hole;
    final whole = of._whole == 0 ? 1 : of._whole;
    var at = -math.pi / 2;

    for (final (index, one) in of.petals.indexed) {
      final span = one.weight / whole * math.pi * 2;
      Path wedge(double radius) => _wedge(middle, inner, radius, at, span);
      final isQuiet = of.chosen != null && of.chosen != index;
      final hue = hueOfPart(index, hues).hue;
      if (one.value case final value?) {
        canvas.drawPath(wedge(outer), Paint()..color = hues.track);
        if (value > 0) {
          canvas.drawPath(
            wedge(inner + (outer - inner) * (value / 100).clamp(0.05, 1)),
            Paint()..color = isQuiet ? hue.withValues(alpha: 0.35) : hue,
          );
        }
      } else {
        canvas
          ..save()
          ..clipPath(wedge(outer));
        hatch(
          canvas,
          RRect.fromRectXY(Offset.zero & size, 0, 0),
          color: isQuiet ? shades.text3.withValues(alpha: 0.4) : shades.text3,
        );
        canvas.restore();
      }
      at += span;
    }
  }

  /// A piece of the ring with a gap of the same width along its whole length and rounded shoulders.
  static Path _wedge(Offset middle, double inner, double outer, double from, double span) {
    const gap = 2.5;
    Offset point(double angle, double radius) =>
        middle + Offset(math.cos(angle), math.sin(angle)) * radius;
    (double, double) edges(double radius) {
      final off = math.min(gap / radius, span / 3);

      return (from + off, from + span - off);
    }

    final (a, b) = edges(inner);
    final (c, d) = edges(outer);
    final round = math.min(Corner.small, (outer - inner) / 3);
    final turned = math.min(round / outer, (d - c) / 3);
    final start = point(a, inner);
    final up = point(c, outer - round);
    final shoulder = point(c, outer);
    final over = point(d - turned, outer);
    final corner = point(d, outer);
    final down = point(d, outer - round);
    final back = point(b, inner);
    final far = point(c + turned, outer);

    return Path()
      ..moveTo(start.dx, start.dy)
      ..lineTo(up.dx, up.dy)
      ..quadraticBezierTo(shoulder.dx, shoulder.dy, far.dx, far.dy)
      ..arcToPoint(over, radius: Radius.circular(outer), largeArc: d - c > math.pi)
      ..quadraticBezierTo(corner.dx, corner.dy, down.dx, down.dy)
      ..lineTo(back.dx, back.dy)
      ..arcToPoint(
        start,
        radius: Radius.circular(inner),
        largeArc: b - a > math.pi,
        clockwise: false,
      )
      ..close();
  }
}

/// What a kind of analysis looks like, as a mark: the shape its own page draws. Points on a stem, forces pressing on a
/// middle, a field in four, two axes, one way that parts in three, sums over each other. Hollow where nothing was
/// written into it yet.
class KindShape extends StatelessWidget {
  const KindShape(this.kind, {super.key, this.isOpen = false, this.hue, this.size = 40});

  final String kind;
  final bool isOpen;
  final HueStep? hue;
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size.square(size), painter: _Kind(this, context)),
  );

  /// The threads of a shape, each a run of points, and its marks as (x, y, r), on a field of 64.
  static const _shapes =
      <String, ({List<List<(double, double)>> lines, List<(double, double, double)> dots})>{
        'swot': (
          lines: [
            [(32, 6), (32, 58)],
            [(32, 16), (14, 16)],
            [(32, 26), (52, 26)],
            [(32, 38), (16, 38)],
            [(32, 48), (46, 48)],
          ],
          dots: [(12, 16, 5), (54, 26, 7), (13, 38, 7), (49, 48, 4)],
        ),
        'pestle': (
          lines: [
            [(32, 6), (32, 58)],
            [(32, 12), (12, 12)],
            [(32, 20), (52, 20)],
            [(32, 29), (12, 29)],
            [(32, 37), (52, 37)],
            [(32, 46), (12, 46)],
            [(32, 54), (52, 54)],
          ],
          dots: [(10, 12, 4), (54, 20, 4), (10, 29, 4), (54, 37, 4), (10, 46, 4), (54, 54, 4)],
        ),
        'forces': (
          lines: [
            [(32, 6), (32, 20)],
            [(7, 26), (20, 29)],
            [(57, 26), (44, 29)],
            [(15, 56), (24, 43)],
            [(49, 56), (40, 43)],
          ],
          dots: [
            (32, 33, 9),
            (32, 6, 3.5),
            (7, 26, 3.5),
            (57, 26, 3.5),
            (15, 56, 3.5),
            (49, 56, 3.5),
          ],
        ),
        'bcg': (
          lines: [
            [(6, 6), (58, 6), (58, 58), (6, 58), (6, 6)],
            [(32, 6), (32, 58)],
            [(6, 32), (58, 32)],
          ],
          dots: [(20, 19, 8), (45, 22, 4), (18, 46, 5), (46, 46, 3)],
        ),
        'positioning': (
          lines: [
            [(32, 4), (32, 60)],
            [(4, 32), (60, 32)],
          ],
          dots: [(46, 16, 6), (18, 24, 4), (22, 48, 4), (50, 44, 4)],
        ),
        'scenarios': (
          lines: [
            [(6, 32), (22, 32), (52, 12)],
            [(22, 32), (52, 32)],
            [(22, 32), (52, 52)],
          ],
          dots: [(6, 32, 4), (55, 12, 5), (55, 32, 5), (55, 52, 5)],
        ),
        'capital': (
          lines: [
            [(6, 8), (6, 58)],
            [(6, 16), (54, 16)],
            [(6, 32), (36, 32)],
            [(6, 48), (22, 48)],
          ],
          dots: [(56, 16, 5), (40, 32, 5), (26, 48, 5)],
        ),
      };
}

class _Kind extends Painted {
  _Kind(this.of, super.context);

  final KindShape of;

  @override
  List<Object?> get drawn => [of.kind, of.isOpen, of.hue?.hue];

  @override
  void paint(Canvas canvas, Size size) {
    final its = KindShape._shapes[of.kind];
    if (its == null) return;
    final by = size.width / 64;
    final ink = of.isOpen ? shades.text3 : of.hue?.hue ?? shades.text;
    final thread = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.5
      ..strokeCap = StrokeCap.round
      ..color = of.isOpen ? ink.withValues(alpha: 0.6) : ink.withValues(alpha: 0.7);
    for (final line in its.lines) {
      final way = Path()..moveTo(line.first.$1 * by, line.first.$2 * by);
      for (final (x, y) in line.skip(1)) {
        way.lineTo(x * by, y * by);
      }
      canvas.drawPath(way, thread);
    }
    final mark = Paint()
      ..style = of.isOpen ? PaintingStyle.stroke : PaintingStyle.fill
      ..strokeWidth = 1.5
      ..color = ink;
    for (final (x, y, r) in its.dots) {
      canvas.drawCircle(Offset(x, y) * by, r * by, mark);
    }
  }
}

/// One of those that stand in a [MarkField]: how far across and how far up it is, each as a part of the whole way.
class FieldMark {
  const FieldMark(this.name, this.across, this.up, {required this.hue, this.isUnsure = false});

  final String name;
  final double across;
  final double up;
  final HueStep hue;

  /// Not measured, but put in the place of what was: hollow.
  final bool isUnsure;
}

/// Where several stand between two pairs of ends, across from left to right and up from the foot, each a ball with its
/// name. The finger holds one, and the page reads it.
class MarkField extends StatelessWidget {
  const MarkField(
    this.marks, {
    super.key,
    required this.says,
    required this.lines,
    this.ends = (left: '', right: '', foot: '', top: ''),
    this.chosen,
    required this.onChoose,
  });

  final List<FieldMark> marks;
  final String says;

  /// The two lines that part the field in four, or null where nobody drew one.
  final (double?, double?) lines;
  final ({String left, String right, String foot, String top}) ends;
  final int? chosen;
  final ValueChanged<int?> onChoose;

  static const double high = 240;
  static const double _ball = 9;

  /// A mark at the very end stands whole inside the field.
  static const double _edge = Space.five;

  static Offset _at(double across, double up, Size size) => Offset(
    _edge + across.clamp(0, 1) * (size.width - _edge * 2),
    size.height - _edge - up.clamp(0, 1) * (size.height - _edge * 2),
  );

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final size = Size(room.maxWidth, high);

      return Semantics(
        container: true,
        image: true,
        label: says,
        child: GestureDetector(
          onTapUp: (tap) {
            int? nearest;
            var least = 32.0;
            for (final (index, one) in marks.indexed) {
              final far = (_at(one.across, one.up, size) - tap.localPosition).distance;
              if (far < least) (nearest, least) = (index, far);
            }
            Feel.choose();
            onChoose(nearest == chosen ? null : nearest);
          },
          child: CustomPaint(size: size, painter: _Marks(this, context)),
        ),
      );
    },
  );
}

class _Marks extends Painted {
  _Marks(this.of, super.context);

  final MarkField of;

  @override
  List<Object?> get drawn => [
    of.chosen,
    of.ends,
    of.lines,
    for (final one in of.marks) ...[one.name, one.across, one.up, one.hue.hue, one.isUnsure],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final (across, up) = of.lines;
    final thread = Paint()
      ..strokeWidth = 1.5
      ..strokeCap = StrokeCap.round
      ..color = shades.text3.withValues(alpha: 0.6);
    canvas.drawRRect(
      RRect.fromRectXY(Offset.zero & size, Corner.inner, Corner.inner),
      Paint()..color = hues.track,
    );
    final cross = MarkField._at(across ?? 0, up ?? 0, size);
    if (across != null) canvas.drawLine(Offset(cross.dx, 0), Offset(cross.dx, size.height), thread);
    if (up != null) canvas.drawLine(Offset(0, cross.dy), Offset(size.width, cross.dy), thread);
    final ends = of.ends;
    final half = size.width / 2 - Space.three;
    if (ends.top.isNotEmpty) {
      words(canvas, ends.top, Offset(size.width / 2, Space.one), hasPlate: true);
    }
    if (ends.foot.isNotEmpty) {
      words(
        canvas,
        ends.foot,
        Offset(size.width / 2, size.height - line - Space.one),
        hasPlate: true,
      );
    }
    if (ends.left.isNotEmpty) {
      words(
        canvas,
        ends.left,
        Offset(Space.two, cross.dy + Space.one),
        align: TextAlign.left,
        widest: half,
      );
    }
    if (ends.right.isNotEmpty) {
      words(
        canvas,
        ends.right,
        Offset(size.width - Space.two, cross.dy + Space.one),
        align: TextAlign.right,
        widest: half,
      );
    }

    for (final (index, one) in of.marks.indexed) {
      final at = MarkField._at(one.across, one.up, size);
      final isQuiet = of.chosen != null && of.chosen != index;
      final ink = isQuiet ? one.hue.hue.withValues(alpha: 0.35) : one.hue.hue;
      final ball = Paint()..color = ink;
      if (one.isUnsure) {
        ball
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2.5;
      }
      canvas.drawCircle(at, MarkField._ball, ball);
      // Beyond a handful the names would lie on each other: then only the one that is held says its own.
      if (of.marks.length > 6 && of.chosen != index) continue;
      final isRight = one.across < 0.55;
      words(
        canvas,
        one.name,
        at + Offset((isRight ? 1 : -1) * (MarkField._ball + Space.two), -line / 2),
        color: isQuiet ? shades.text3 : shades.text,
        align: isRight ? TextAlign.left : TextAlign.right,
        isStrong: !isQuiet,
        hasPlate: true,
        widest: size.width * 0.45,
      );
    }
  }
}

/// A sheet with its corner folded away: whole in the hue of its state, an outline while it is a draft, with a check once
/// it was approved.
class StudyMark extends StatelessWidget {
  const StudyMark(this.hue, {super.key, this.isApproved = false, this.high = 28});

  /// Null while it is a draft.
  final HueStep? hue;
  final bool isApproved;
  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      width: high * 0.8,
      height: high,
      child: CustomPaint(
        painter: _Sheet(hue?.hue, context),
        child: isApproved
            ? Center(
                child: Icon(Signs.check, size: high * 0.5, color: hue?.on),
              )
            : null,
      ),
    ),
  );
}

class _Sheet extends Painted {
  _Sheet(this.hue, super.context);

  final Color? hue;

  @override
  List<Object?> get drawn => [hue];

  @override
  void paint(Canvas canvas, Size size) {
    final (wide, high) = (size.width, size.height);
    final fold = wide * 0.34;
    const round = Radius.circular(Corner.mark);
    final sheet = Path()
      ..moveTo(0, Corner.mark)
      ..arcToPoint(const Offset(Corner.mark, 0), radius: round)
      ..lineTo(wide - fold, 0)
      ..lineTo(wide, fold)
      ..lineTo(wide, high - Corner.mark)
      ..arcToPoint(Offset(wide - Corner.mark, high), radius: round)
      ..lineTo(Corner.mark, high)
      ..arcToPoint(Offset(0, high - Corner.mark), radius: round)
      ..close();
    canvas
      ..drawPath(sheet, Paint()..color = hue ?? shades.tile)
      ..drawPath(
        sheet,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = hue ?? shades.text2,
      );
  }
}

/// A competitor with how close they stand, by the place they have among all whose closeness was worked out.
typedef Near = ({int place, Map<String, dynamic> rival, double score});

/// We in the middle of the ground line, and round us whoever competes: the nearer a ball, the more both have
/// in common. A finger on a ball chooses it.
class NearUs extends StatelessWidget {
  const NearUs(
    this.all, {
    super.key,
    required this.us,
    required this.chosen,
    required this.onChoose,
    required this.nameOf,
    this.high = 148,
  });

  final List<Near> all;
  final String us;
  final int chosen;
  final ValueChanged<int> onChoose;
  final String Function(Near one) nameOf;
  final double high;

  static const _ball = 15.0;
  static const _own = 24.0;

  /// Where a ball lies. A hundred of a hundred touches us, nought lies on the outer line.
  static Offset at(int index, int count, double score, Size size) {
    final middle = Offset(size.width / 2, size.height - _own);
    final turn = math.pi * (0.88 - 0.76 * (count == 1 ? 0.5 : index / (count - 1)));
    // On the outer line, whose half is as high as the drawing and wider than that.
    final (wide, tall) = (size.width / 2 - _ball, size.height - _own - _ball);
    final (across, up) = (tall * math.cos(turn), wide * math.sin(turn));
    final far = wide * tall / math.sqrt(across * across + up * up);
    final way = _own + _ball + 4 + (far - _own - _ball - 4) * (1 - score.clamp(0, 100) / 100);

    return middle + Offset(math.cos(turn) * way, -math.sin(turn) * way);
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final size = Size(room.maxWidth, high);

      return GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (press) {
          var (best, least) = (chosen, double.infinity);
          for (final (index, one) in all.indexed) {
            final far = (at(index, all.length, one.score, size) - press.localPosition).distance;
            if (far < least) (best, least) = (index, far);
          }
          if (least < 44) onChoose(best);
        },
        child: CustomPaint(size: size, painter: _Near(this, context)),
      );
    },
  );
}

class _Near extends Painted {
  _Near(this.of, super.context);

  final NearUs of;

  @override
  List<Object?> get drawn => [of.chosen, of.us, for (final one in of.all) one.score];

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in of.all.indexed)
      (
        Rect.fromCircle(
          center: NearUs.at(index, of.all.length, one.score, size),
          radius: NearUs._ball + 6,
        ),
        of.nameOf(one),
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = Offset(size.width / 2, size.height - NearUs._own);
    canvas
      ..save()
      ..clipRect(Offset.zero & size);
    for (final (index, part) in const [1.0, 0.72, 0.44].indexed) {
      canvas.drawArc(
        Rect.fromCenter(
          center: middle,
          width: size.width * part,
          height: (size.height - NearUs._own) * 2 * part,
        ),
        math.pi,
        math.pi,
        false,
        Paint()
          ..style = index == 0 ? PaintingStyle.fill : PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = index == 0 ? hues.track : shades.text3.withValues(alpha: 0.35),
      );
    }
    for (final (index, one) in of.all.indexed) {
      final (at, isChosen) = (NearUs.at(index, of.all.length, one.score, size), index == of.chosen);
      final hue = hues.sky;
      canvas.drawLine(
        middle,
        at,
        Paint()
          ..strokeWidth = isChosen ? 3 : 1.5
          ..color = hue.hue.withValues(alpha: isChosen ? 1 : 0.4),
      );
      canvas.drawCircle(at, NearUs._ball + 3, Paint()..color = shades.tile);
      canvas.drawCircle(
        at,
        NearUs._ball,
        Paint()..color = isChosen ? hue.hue : hue.behind(shades.tile, 0.45).hue,
      );
      words(
        canvas,
        '${one.place}',
        at - Offset(0, line / 2),
        color: isChosen ? hue.on : shades.text,
        isStrong: true,
      );
    }
    canvas
      ..drawCircle(middle, NearUs._own, Paint()..color = shades.text)
      ..restore();
    words(canvas, of.us, middle - Offset(0, line / 2), color: shades.tile, isStrong: true);
  }
}

/// What moved, one after the other from left to right: what fell hangs under the line and what rose stands on
/// it, as far as it moved. A finger chooses one.
class Moves extends StatelessWidget {
  const Moves(
    this.moves, {
    super.key,
    required this.says,
    required this.chosen,
    required this.ends,
    required this.onChoose,
  });

  /// In percent, with their sign.
  final List<double> moves;
  final List<String> says;
  final int chosen;

  /// The first day and the last.
  final (String, String) ends;
  final ValueChanged<int> onChoose;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) => GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTapDown: (press) => onChoose(
        (press.localPosition.dx / room.maxWidth * moves.length).floor().clamp(0, moves.length - 1),
      ),
      child: CustomPaint(
        size: Size(room.maxWidth, 128),
        painter: _Moves(moves, says, chosen, ends, context),
      ),
    ),
  );
}

class _Moves extends Painted {
  _Moves(this.moves, this.says, this.chosen, this.ends, super.context);

  final List<double> moves;
  final List<String> says;
  final int chosen;
  final (String, String) ends;

  @override
  List<Object?> get drawn => [chosen, ends, ...moves];

  Rect _at(int index, Size size) {
    final (most, least) = (moves.fold(0.0, math.max), moves.fold(0.0, math.min));
    final room = size.height - line - 20;
    final whole = math.max(most - least, 1);
    final nought = 14 + room * most / whole;
    final step = size.width / moves.length;
    final wide = math.min(step - 6, 26.0);
    final far = moves[index] / whole * room;
    final left = step * index + (step - wide) / 2;

    return Rect.fromLTRB(
      left,
      math.min(nought, nought - far),
      left + wide,
      math.max(nought, nought - far),
    );
  }

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, said) in says.indexed) (_at(index, size).inflate(4), said),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final first = _at(0, size);
    final nought = moves.first < 0 ? first.top : first.bottom;
    for (final (index, move) in moves.indexed) {
      final hue = move < 0 ? hues.coral : hues.teal;
      canvas.drawRRect(
        RRect.fromRectAndRadius(_at(index, size), const Radius.circular(Corner.mark)),
        Paint()..color = index == chosen ? hue.hue : hue.hue.withValues(alpha: 0.4),
      );
    }
    canvas.drawLine(
      Offset(0, nought),
      Offset(size.width, nought),
      Paint()
        ..color = shades.text2
        ..strokeWidth = 2,
    );
    final foot = size.height - line;
    words(canvas, ends.$1, Offset(0, foot), align: TextAlign.left);
    words(canvas, ends.$2, Offset(size.width, foot), align: TextAlign.right);
  }
}

/// How much of a hundred was left, as a vessel filled from its foot: what was lost instead stands in coral, and
/// one nobody knows is an outline. The figure stands in it.
class Vessel extends StatelessWidget {
  const Vessel(
    this.share, {
    super.key,
    this.isLoss = false,
    this.isChosen = false,
    this.high = 132,
    this.child,
  });

  /// Of a hundred. Null where it is not known.
  final double? share;
  final bool isLoss;
  final bool isChosen;
  final double high;

  /// Written at the foot, where what is in it carries it, and at the head otherwise.
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final carries = (share ?? 0) >= 36;
    final hue = isLoss ? context.hues.coral : context.hues.violet;

    return CustomPaint(
      painter: _Vessel(share, isLoss, isChosen, context),
      child: SizedBox(
        height: high,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.three),
          child: Align(
            alignment: carries ? AlignmentDirectional.bottomStart : AlignmentDirectional.topStart,
            child: DefaultTextStyle.merge(
              style: TextStyle(color: carries ? hue.on : context.shades.text),
              child: child ?? const SizedBox.shrink(),
            ),
          ),
        ),
      ),
    );
  }
}

class _Vessel extends Painted {
  _Vessel(this.share, this.isLoss, this.isChosen, super.context);

  final double? share;
  final bool isLoss;
  final bool isChosen;

  static const _round = Radius.circular(Corner.inner);

  @override
  List<Object?> get drawn => [share, isLoss, isChosen];

  @override
  void paint(Canvas canvas, Size size) {
    final whole = RRect.fromRectAndRadius(Offset.zero & size, _round);
    if (share case final share?) {
      final hue = isLoss ? hues.coral : hues.violet;
      final top = size.height * (1 - share.clamp(0, 100) / 100);
      canvas
        ..drawRRect(whole, Paint()..color = hue.hue.withValues(alpha: 0.2))
        ..save()
        ..clipRRect(whole);
      if (share > 0) {
        column(
          canvas,
          RRect.fromRectAndCorners(
            Rect.fromLTRB(0, top, size.width, size.height),
            topLeft: const Radius.circular(Corner.mark),
            topRight: const Radius.circular(Corner.mark),
          ),
          hue: hue,
          hasBead: false,
        );
      }
      canvas.restore();
    } else {
      notYet(canvas, whole);
    }
    if (isChosen) {
      canvas.drawRRect(
        whole.inflate(3.5),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2
          ..color = shades.text,
      );
    }
  }
}

/// Lengths one after the other on lines that share one scale, each line from where the reader begins: what is in
/// hand over what is owed, or one whole by its parts.
class Lengths extends StatelessWidget {
  const Lengths(this.lines, {super.key, this.most, this.high = 14});

  final List<List<(double, HueStep)>> lines;

  /// What a full line is. The longest of them unless it is said; what is left of it stays a quiet track.
  final double? most;
  final double high;

  @override
  Widget build(BuildContext context) => CustomPaint(
    size: Size(double.infinity, lines.length * (high + 3) - 3),
    painter: _Lengths(this, context),
  );
}

class _Lengths extends Painted {
  _Lengths(this.of, super.context) : isRight = Directionality.of(context) == TextDirection.rtl;

  final Lengths of;
  final bool isRight;

  @override
  List<Object?> get drawn => [
    isRight,
    of.most,
    of.high,
    for (final line in of.lines) ...[line.length, ...line],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    double sum(List<(double, HueStep)> line) => line.fold(0, (all, one) => all + one.$1);
    final most = math.max(of.most ?? 0, of.lines.map(sum).fold(0.0, math.max));
    if (most <= 0) return;
    const round = Radius.circular(Corner.mark);
    for (final (index, line) in of.lines.indexed) {
      final top = index * (of.high + 3);
      RRect part(double from, double to) => RRect.fromRectAndRadius(
        Rect.fromLTRB(
          isRight ? size.width - to : from,
          top,
          isRight ? size.width - from : to,
          top + of.high,
        ),
        round,
      );
      if (of.most != null) canvas.drawRRect(part(0, size.width), Paint()..color = hues.track);
      var at = 0.0;
      for (final (value, hue) in line) {
        if (value <= 0) continue;
        final wide = value / most * size.width;
        canvas.drawRRect(
          part(at, math.max(at + 2, at + wide - 2)),
          Paint()
            ..shader = hue
                .run(
                  isRight ? Alignment.centerRight : Alignment.centerLeft,
                  isRight ? Alignment.centerLeft : Alignment.centerRight,
                )
                .createShader(Rect.fromLTWH(0, top, size.width, of.high)),
        );
        at += wide;
      }
    }
  }
}

/// The months that were, solid, and those to come, hatched, on one line from left to right in both languages. It is
/// read as a whole, before it is opened for its figures.
class MonthsRun extends StatelessWidget {
  const MonthsRun(this.were, this.come, {super.key, this.high = 44});

  final List<double> were;
  final List<double> come;
  final double high;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(size: Size(double.infinity, high), painter: _MonthsRun(were, come, context));
}

class _MonthsRun extends Painted {
  _MonthsRun(this.were, this.come, super.context);

  final List<double> were;
  final List<double> come;

  @override
  List<Object?> get drawn => [were.length, ...were, ...come];

  @override
  void paint(Canvas canvas, Size size) {
    final all = [...were, ...come];
    final (most, least) = (all.fold(0.0, math.max), all.fold(0.0, math.min));
    if (most == least) return;
    final nought = size.height * most / (most - least);
    final step = size.width / all.length;
    final wide = math.min(step - 3, 18.0);
    for (final (index, value) in all.indexed) {
      final to = nought - value / (most - least) * size.height;
      final area = RRect.fromRectAndRadius(
        Rect.fromLTRB(
          index * step + (step - wide) / 2,
          math.min(nought - 2, to),
          index * step + (step + wide) / 2,
          math.max(nought, to),
        ),
        const Radius.circular(Corner.mark),
      );
      if (index >= were.length) {
        notYet(canvas, area, color: own.hue);
      } else {
        column(canvas, area, isDown: value < 0, hasBead: false);
      }
    }
  }
}
