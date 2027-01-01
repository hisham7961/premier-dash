/// What the center paints. A score is a rose of its parts. Two pictures compare things: a field of points on two axes, and a grid of a few steps
/// each way. The list under a picture names each thing with both of its values, so nothing is read from the picture
/// alone. A screen reader hears one sentence for the picture and then the list.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show FewRows;
import 'lights.dart';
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

/// Where many stand on two axes. The finger holds one or goes from one to the next: it is ringed and named, the others step
/// back, and its row comes up directly under the field with both of its values. The shapes hold apart what the colours do, and whatever has no place in the
/// field is an outline in the list.
class ScatterField extends StatefulWidget {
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
  State<ScatterField> createState() => _ScatterFieldState();
}

class _ScatterFieldState extends State<ScatterField> {
  int? _held;

  static const double _high = 260;

  @override
  void didUpdateWidget(ScatterField old) {
    super.didUpdateWidget(old);
    if (old.points.length != widget.points.length) _held = null;
  }

  /// What is judged keeps the hue of its judgement; any other groups take three hues that are far apart.
  static HueStep _hueOf(String? key, int place, Spectrum hues) => switch (key) {
    'good' => hues.teal,
    'watch' => hues.amber,
    'act' => hues.coral,
    _ => [hues.violet, hues.amber, hues.sky][place],
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final formats = Formats(strings.locale.languageCode);
    final ScatterField(:points, :across, :up, :groups) = widget;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.parts.chart.$key', args);

    final placed = points.where((point) => point._isPlaced).toList();
    final without = points.where((point) => !point._isPlaced).toList();
    final drawn = placed.take(ScatterField.mostDrawn).toList();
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
    int placeOf(ScatterPoint point) =>
        groups.indexWhere((group) => group.key == point.group).clamp(0, 2);
    HueStep hueOf(ScatterPoint point) =>
        _hueOf(groups.isEmpty ? null : point.group, placeOf(point), context.hues);
    final balls = [
      for (final one in drawn)
        (
          name: isolated(one.name),
          across: share(shareOf(one.across)!, acrossEnds),
          up: share(shareOf(one.up)!, upEnds),
          shape: placeOf(one),
          color: hueOf(one).hue,
        ),
    ];

    Widget row(ScatterPoint point, {required bool isDrawn}) => EntryRow(
      name: isolated(point.name),
      lead: isDrawn
          ? _Mark(shape: placeOf(point), color: hueOf(point).hue)
          : const PointLight(null),
      about: [
        if (groups.length > 1)
          ?groups.where((group) => group.key == point.group).firstOrNull?.label,
        '${across.label}: ${written(point.across, across)}',
        '${up.label}: ${written(point.up, up)}',
      ].join('\n'),
      onTap: point.onTap,
      goesOn: point.onTap != null,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (drawn.isEmpty)
          ProseText(t('nothing'), style: small)
        else ...[
          if (groups.length > 1) ...[
            Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                for (final (index, group) in groups.take(3).indexed)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.two,
                    children: [
                      _Mark(shape: index, color: _hueOf(group.key, index, context.hues).hue),
                      Flexible(child: Text(group.label, style: context.type.labelLarge)),
                    ],
                  ),
              ],
            ),
            const SizedBox(height: Space.three),
          ],
          Text(runs(up, upEnds), style: small),
          const SizedBox(height: Space.two),
          Semantics(
            image: true,
            label:
                widget.sentence ??
                t('scatterSays', {
                  'count': formats.count(points.length),
                  'across': across.label,
                  'up': up.label,
                }),
            child: ExcludeSemantics(
              child: SizedBox(
                height: _high,
                child: LayoutBuilder(
                  builder: (context, room) => GestureDetector(
                    onTapUp: (tap) => _hold(balls, tap.localPosition, Size(room.maxWidth, _high)),
                    onHorizontalDragUpdate: (drag) => _hold(
                      balls,
                      drag.localPosition,
                      Size(room.maxWidth, _high),
                      isDrawnAlong: true,
                    ),
                    child: CustomPaint(
                      size: Size.infinite,
                      painter: _Field(
                        balls,
                        context,
                        held: _held,
                        lineAcross: across.line == null ? null : share(across.line!, acrossEnds),
                        lineUp: up.line == null ? null : share(up.line!, upEnds),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: Space.two),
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
        const SizedBox(height: Space.two),
        ShortList([
          // The one under the finger comes up, wherever it stood.
          if (_held case final held?) row(drawn[held], isDrawn: true),
          for (final (index, point) in placed.indexed)
            if (index != _held) row(point, isDrawn: index < drawn.length),
          for (final point in without) row(point, isDrawn: false),
        ]),
      ],
    );
  }

  /// A press holds the nearest or lets it go; a finger drawn along goes from one to the next and keeps the last.
  void _hold(List<_Ball> balls, Offset at, Size size, {bool isDrawnAlong = false}) {
    int? nearest;
    var least = 32.0;
    for (final (index, one) in balls.indexed) {
      final far = (_Field.at(one, size) - at).distance;
      if (far < least) (nearest, least) = (index, far);
    }
    if (isDrawnAlong && (nearest == null || nearest == _held)) return;
    Feel.choose();
    setState(() => _held = nearest == _held ? null : nearest);
  }
}

typedef _Ball = ({String name, double across, double up, int shape, Color color});

/// The shape of a group, as it stands in the picture.
class _Mark extends StatelessWidget {
  const _Mark({required this.shape, required this.color});

  final int shape;
  final Color color;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox.square(
      dimension: Space.three,
      child: CustomPaint(painter: _Shape(shape, color)),
    ),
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

/// A circle, a square and a diamond.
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

/// The numbers of an axis rise from left to right in every language, so this is painted the same in both.
class _Field extends Painted {
  _Field(this.balls, super.context, {this.held, this.lineAcross, this.lineUp});

  /// Where each stands, as a share of the picture.
  final List<_Ball> balls;
  final int? held;
  final double? lineAcross;
  final double? lineUp;

  static const double _radius = 8;

  static Offset at(_Ball one, Size size) => _at(one.across, one.up, size);

  /// A mark at the very end stands whole inside the field, and at the top there is room for the name of the one held.
  static Offset _at(double across, double up, Size size) => Offset(
    Space.five + across * (size.width - Space.five * 2),
    size.height - Space.five - up * (size.height - Space.five - Space.seven),
  );

  @override
  List<Object?> get drawn => [...balls, held, lineAcross, lineUp];

  @override
  void paint(Canvas canvas, Size size) {
    canvas.drawRRect(
      RRect.fromRectXY(Offset.zero & size, Corner.inner, Corner.inner),
      Paint()..color = hues.track,
    );
    final thread = Paint()
      ..strokeWidth = 1.5
      ..color = shades.text3.withValues(alpha: 0.6);
    final cross = _at(lineAcross ?? 0, lineUp ?? 0, size);
    if (lineAcross != null) {
      canvas.drawLine(Offset(cross.dx, 0), Offset(cross.dx, size.height), thread);
    }
    if (lineUp != null) {
      canvas.drawLine(Offset(0, cross.dy), Offset(size.width, cross.dy), thread);
    }

    // The first of the list lies on top where two fall together, and the one that is held over all of them.
    for (final (index, one) in balls.indexed.toList().reversed) {
      if (index != held) _ball(canvas, one, size, alpha: held == null ? 1 : 0.3);
    }
    if (held case final index?) {
      final one = balls[index];
      final centre = at(one, size);
      final guide = Paint()
        ..strokeWidth = 1.5
        ..color = one.color;
      canvas
        ..drawLine(Offset(centre.dx, size.height), centre, guide)
        ..drawLine(Offset(0, centre.dy), centre, guide)
        ..drawPath(
          _shapeOf(one.shape, centre, _radius + 5),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2
            ..color = shades.text,
        );
      _ball(canvas, one, size);
      bubble(canvas, one.name, centre - const Offset(0, _radius + 6), widest: size.width);
    }
  }

  void _ball(Canvas canvas, _Ball one, Size size, {double alpha = 1}) => canvas.drawPath(
    _shapeOf(one.shape, at(one, size), _radius),
    Paint()..color = one.color.withValues(alpha: alpha),
  );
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

    final press = held == 0
        ? null
        : () => setState(() => _chosen = _chosen == (across, up) ? null : (across, up));

    return Semantics(
      button: held > 0,
      selected: _chosen == (across, up),
      label: strings('strategy.parts.chart.cellSays', {
        'count': Formats(strings.locale.languageCode).count(held),
        'up': widget.upSteps[up],
        'across': widget.acrossSteps[across],
      }),
      excludeSemantics: true,
      onTap: press,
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
          onTap: press,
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

  /// A mark at the very end stands whole inside the field, and at the top there is room for the name of the one held.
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
    this.high = whole,
    this.child,
  });

  static const double whole = 132;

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

/// How far the result moves with one thing: from its lowest to its highest on the scale all of them share, with a stroke
/// where the plan stands. It grows the way the page is read.
class Swing extends StatelessWidget {
  const Swing(this.amounts, {super.key, required this.scale, this.planned});

  final List<double> amounts;

  /// From the least to the most of all that stand under each other.
  final (double, double) scale;
  final double? planned;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(size: const Size(double.infinity, Space.five), painter: _Swing(this, context));
}

class _Swing extends Painted {
  _Swing(this.of, super.context) : isRight = Directionality.of(context) == TextDirection.rtl;

  final Swing of;
  final bool isRight;

  @override
  List<Object?> get drawn => [...of.amounts, of.scale, of.planned, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final Swing(:amounts, :scale, :planned) = of;
    final (least, most) = scale;
    double x(double value) {
      final at = 2 + (most == least ? 0.5 : (value - least) / (most - least)) * (size.width - 4);

      return isRight ? size.width - at : at;
    }

    const round = Radius.circular(Corner.mark);
    RRect part(double from, double to, double inset) => RRect.fromLTRBR(
      math.min(x(from), x(to)),
      inset,
      math.max(x(from), x(to)),
      size.height - inset,
      round,
    );
    final (low, high) = (amounts.reduce(math.min), amounts.reduce(math.max));
    canvas.drawRRect(
      RRect.fromLTRBR(0, size.height / 2 - 1, size.width, size.height / 2 + 1, round),
      Paint()..color = hues.track,
    );
    final middle = (planned ?? low).clamp(low, high).toDouble();
    if (middle > low) notYet(canvas, part(low, middle, 3), color: hues.coral.hue);
    if (high > middle) notYet(canvas, part(middle, high, 3), color: hues.teal.hue);
    if (planned case final at?) {
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromCenter(center: Offset(x(at), size.height / 2), width: 3, height: size.height),
          round,
        ),
        Paint()..color = shades.text,
      );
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

/// What the last visit found at a place.
enum Visit { open, shut, held, never }

/// A place as a door: ajar where the last visit read it, crossed where nobody comes in.
class Door extends StatelessWidget {
  const Door(this.look, {super.key, this.width, required this.height});

  const Door.small(this.look, {super.key}) : width = 18, height = 26;

  final Visit look;
  final double? width;
  final double height;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Door(look, context),
      child: SizedBox(width: width, height: height),
    ),
  );
}

class _Door extends Painted {
  _Door(this.look, super.context);

  final Visit look;

  @override
  List<Object?> get drawn => [look];

  @override
  void paint(Canvas canvas, Size size) {
    final isSmall = size.height < 40;
    final thick = isSmall ? 2.0 : 3.0;
    final arch = Radius.circular(size.width / 2);
    final foot = Radius.circular(isSmall ? 3 : Corner.mark);
    final door = RRect.fromRectAndCorners(
      Offset.zero & size,
      topLeft: arch,
      topRight: arch,
      bottomLeft: foot,
      bottomRight: foot,
    );
    void edge(Color color) => canvas.drawRRect(
      door.deflate(thick / 2),
      Paint()
        ..color = color
        ..style = PaintingStyle.stroke
        ..strokeWidth = thick,
    );
    switch (look) {
      case Visit.open:
        column(canvas, door, hue: hues.teal, hasBead: false);
        // It stands ajar: what is behind it is bright.
        canvas
          ..save()
          ..clipRRect(door)
          ..drawPath(
            Path()
              ..moveTo(size.width, 0)
              ..lineTo(size.width * 0.62, size.height * 0.14)
              ..lineTo(size.width * 0.62, size.height * 0.9)
              ..lineTo(size.width, size.height)
              ..close(),
            Paint()..color = hues.teal.lit.withValues(alpha: 0.55),
          )
          ..restore();
      case Visit.shut:
        canvas.drawRRect(door, Paint()..color = hues.coral.hue.withValues(alpha: 0.16));
        edge(hues.coral.hue);
        final cross = Paint()
          ..color = hues.coral.hue
          ..strokeWidth = thick
          ..strokeCap = StrokeCap.round;
        final reach = size.width * 0.22;
        final middle = Offset(size.width / 2, size.height * 0.56);
        canvas
          ..drawLine(middle + Offset(-reach, -reach), middle + Offset(reach, reach), cross)
          ..drawLine(middle + Offset(reach, -reach), middle + Offset(-reach, reach), cross);
      case Visit.held:
        canvas
          ..save()
          ..clipRRect(door)
          ..drawRect(
            Rect.fromLTRB(0, size.height / 2, size.width, size.height),
            Paint()..color = hues.amber.hue,
          )
          ..restore();
        edge(hues.amber.hue);
      case Visit.never:
        notYet(canvas, door);
    }
  }
}

/// From the first reading of a page to our last visit: a knot for each version, solid as long as it could be read,
/// hatched where the last visits found nothing. Left to right in both languages.
class PageCourse extends StatelessWidget {
  const PageCourse({
    super.key,
    required this.versions,
    required this.readTo,
    required this.seenTo,
    required this.says,
  });

  final List<DateTime> versions;
  final DateTime readTo;
  final DateTime seenTo;
  final String says;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says,
    child: CustomPaint(
      painter: _Course(versions, readTo, seenTo, context),
      child: const SizedBox(height: 34, width: double.infinity),
    ),
  );
}

class _Course extends Painted {
  _Course(this.versions, this.readTo, this.seenTo, super.context);

  final List<DateTime> versions;
  final DateTime readTo;
  final DateTime seenTo;

  @override
  List<Object?> get drawn => [...versions, readTo, seenTo];

  @override
  void paint(Canvas canvas, Size size) {
    final from = versions.reduce((a, b) => a.isBefore(b) ? a : b);
    final all = math.max(1, seenTo.difference(from).inHours);
    const edge = 13.0;
    double at(DateTime day) =>
        edge + (size.width - edge * 2) * (day.difference(from).inHours / all).clamp(0, 1);
    final middle = size.height / 2;
    RRect run(double a, double b) => RRect.fromRectAndRadius(
      Rect.fromLTRB(a, middle - 7, b, middle + 7),
      const Radius.circular(Corner.pill),
    );
    final (first, read, seen) = (at(from), at(readTo), at(seenTo));
    if (seen - read > 14) notYet(canvas, run(read - 7, seen + 7));
    canvas.drawRRect(
      run(first - 7, math.max(read, first) + 7),
      Paint()
        ..shader = LinearGradient(colors: [hues.teal.deep, hues.teal.hue])
            .createShader(Rect.fromLTRB(first, 0, math.max(read, first + 1), size.height)),
    );
    for (final day in versions) {
      canvas
        ..drawCircle(Offset(at(day), middle), 12, Paint()..color = hues.teal.lit)
        ..drawCircle(Offset(at(day), middle), 5, Paint()..color = hues.teal.deep);
    }
    // Our last visit.
    canvas
      ..drawCircle(Offset(seen, middle), 9, Paint()..color = shades.tile)
      ..drawCircle(
        Offset(seen, middle),
        9,
        Paint()
          ..color = shades.text
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3,
      );
  }
}

/// By whose word something is so: the records prove it, the company says it, it was seen outside, it was
/// concluded, or nobody settled it. [none] is a place where nothing is written.
enum Word { proven, said, found, guess, open, none }

HueStep? hueOfWord(Spectrum hues, Word word) => switch (word) {
  Word.proven => hues.teal,
  Word.said => hues.violet,
  Word.found => hues.sky,
  Word.guess || Word.open || Word.none => null,
};

/// One statement as a stone in the hue of who says so. What nobody settled is hatched in amber, what was only
/// concluded in grey, and where nothing is written its place is empty.
class Stone extends StatelessWidget {
  const Stone(this.word, {super.key, this.size = const Size(14, 14), this.isSettled = true});

  final Word word;
  final Size size;

  /// Whether somebody confirmed it. What only waits is an outline, whoever says it.
  final bool isSettled;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: size, painter: _Stone(word, isSettled, context)),
  );
}

void _stone(Painted on, Canvas canvas, RRect area, Word word, {bool isSettled = true}) {
  final hue = hueOfWord(on.hues, word);
  if (hue != null && isSettled) {
    canvas.drawRRect(area, Paint()..shader = hue.run().createShader(area.outerRect));
  } else if (word == Word.guess || word == Word.open) {
    on.notYet(canvas, area, color: word == Word.open ? on.hues.amber.hue : null);
  } else {
    canvas.drawRRect(
      area.deflate(0.75),
      Paint()
        ..color = hue?.hue ?? on.shades.text3
        ..style = PaintingStyle.stroke
        ..strokeWidth = hue == null ? 1.2 : 2,
    );
  }
}

class _Stone extends Painted {
  _Stone(this.word, this.isSettled, super.context);

  final Word word;
  final bool isSettled;

  @override
  List<Object?> get drawn => [word, isSettled];

  @override
  void paint(Canvas canvas, Size size) => _stone(
    this,
    canvas,
    RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(Corner.mark)),
    word,
    isSettled: isSettled,
  );
}

/// The parts of a whole side by side, each a pile of its statements with their number under it. A pile that would
/// not fit goes on in three dots, and its number says how many it holds. The finger chooses one.
class Piles extends StatelessWidget {
  const Piles(
    this.piles, {
    super.key,
    required this.counts,
    required this.says,
    required this.onChoose,
    this.chosen,
  });

  final List<List<Word>> piles;
  final List<String> counts;
  final String says;
  final int? chosen;
  final ValueChanged<int> onChoose;

  static const _most = 6;
  static const _step = 18.0;

  @override
  Widget build(BuildContext context) {
    final high = piles.fold(1, (most, pile) => math.max(most, math.min(pile.length, _most)));
    final foot = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero);
    final isRight = Directionality.of(context) == TextDirection.rtl;

    return Semantics(
      label: says,
      child: LayoutBuilder(
        builder: (context, room) {
          void at(Offset place) {
            final from = isRight ? room.maxWidth - place.dx : place.dx;
            final to = (from / room.maxWidth * piles.length).floor().clamp(0, piles.length - 1);
            if (to != chosen) onChoose(to);
          }

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (press) => at(press.localPosition),
            onHorizontalDragUpdate: (move) => at(move.localPosition),
            child: CustomPaint(
              size: Size(room.maxWidth, high * _step + foot * 1.5 + Space.three),
              painter: _Piles(this, isRight, foot * 1.5 + Space.two, context),
            ),
          );
        },
      ),
    );
  }
}

class _Piles extends Painted {
  _Piles(this.of, this.isRight, this.foot, super.context);

  final Piles of;
  final bool isRight;
  final double foot;

  @override
  List<Object?> get drawn => [
    isRight,
    of.chosen,
    ...of.counts,
    for (final pile in of.piles) ...[pile.length, ...pile],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final step = size.width / of.piles.length;
    final wide = math.min(step - 4, 30.0);
    final ground = size.height - foot;
    for (final (index, pile) in of.piles.indexed) {
      final middle = (isRight ? of.piles.length - 1 - index : index) * step + step / 2;
      if (index == of.chosen) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTRB(middle - step / 2, 0, middle + step / 2, size.height),
            const Radius.circular(Corner.inner / 2),
          ),
          Paint()..color = hues.track,
        );
      }
      final isMore = pile.length > Piles._most;
      final shown = pile.isEmpty
          ? const [Word.none]
          : pile.take(isMore ? Piles._most - 1 : pile.length);
      for (final (at, word) in shown.indexed) {
        final foot = ground - at * Piles._step - 2;
        _stone(
          this,
          canvas,
          RRect.fromRectAndRadius(
            Rect.fromLTRB(middle - wide / 2, foot - Piles._step + 3, middle + wide / 2, foot),
            const Radius.circular(Corner.mark),
          ),
          word,
        );
      }
      if (isMore) {
        for (final aside in const [-1, 0, 1]) {
          canvas.drawCircle(
            Offset(middle + aside * 6, ground - (Piles._most - 0.5) * Piles._step),
            1.8,
            Paint()..color = shades.text2,
          );
        }
      }
      final figure = TextPainter(
        text: TextSpan(
          text: of.counts[index],
          style: type.copyWith(color: index == of.chosen ? shades.text : shades.text2),
        ),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
      )..layout();
      figure.paint(canvas, Offset(middle - figure.width / 2, ground + Space.one));
    }
  }
}

/// How a way to the web stands: what is read comes in by it, something is missing, it was turned off, or everything
/// is on hold.
enum Road { ready, broken, off, held }

/// The ways to the web side by side, those that cost nothing first. Those that are ready run together into the one
/// stream that ends over the figures under it; a broken one stops where something is missing, one that is off is a
/// thread. The finger chooses one.
class WebWays extends StatelessWidget {
  const WebWays(
    this.roads, {
    super.key,
    required this.free,
    required this.names,
    required this.says,
    required this.chosen,
    required this.onChoose,
  });

  final List<Road> roads;

  /// How many of them cost nothing. They stand first.
  final int free;

  /// What stands over those that cost nothing, and over the others.
  final (String, String) names;
  final String says;
  final int chosen;
  final ValueChanged<int> onChoose;

  static double _apart(WebWays of) => of.free > 0 && of.free < of.roads.length ? Space.four : 0;

  @override
  Widget build(BuildContext context) {
    final isRight = Directionality.of(context) == TextDirection.rtl;
    final head = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero);

    return Semantics(
      label: says,
      child: LayoutBuilder(
        builder: (context, room) {
          void at(Offset place) {
            final from = isRight ? room.maxWidth - place.dx : place.dx;
            final step = (room.maxWidth - _apart(this)) / roads.length;
            final gap = from > free * step ? _apart(this) : 0.0;
            final to = ((from - gap) / step).floor().clamp(0, roads.length - 1);
            if (to != chosen) onChoose(to);
          }

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (press) => at(press.localPosition),
            onHorizontalDragUpdate: (move) => at(move.localPosition),
            child: CustomPaint(
              size: Size(room.maxWidth, 164 + head * 1.5),
              painter: _WebWays(this, isRight, head * 1.5 + Space.one, context),
            ),
          );
        },
      ),
    );
  }
}

class _WebWays extends Painted {
  _WebWays(this.of, this.isRight, this.head, super.context);

  final WebWays of;
  final bool isRight;
  final double head;

  @override
  List<Object?> get drawn => [isRight, of.free, of.chosen, of.names, ...of.roads];

  @override
  void paint(Canvas canvas, Size size) {
    final apart = WebWays._apart(of);
    final step = (size.width - apart) / of.roads.length;
    final wide = math.min(step * 0.5, 22.0);
    final top = head + Space.two;
    final low = head + (size.height - head) * 0.52;
    double at(double from) => isRight ? size.width - from : from;
    double startOf(int index) => index * step + (index >= of.free ? apart : 0);
    double middleOf(int index) => at(startOf(index) + step / 2);

    for (final (name, from, many) in [
      (of.names.$1, 0, of.free),
      (of.names.$2, of.free, of.roads.length - of.free),
    ]) {
      if (many < 1) continue;
      words(
        canvas,
        name,
        Offset(at(startOf(from) + Space.one), 0),
        align: isRight ? TextAlign.right : TextAlign.left,
        widest: many * step + (from == 0 ? 0 : apart),
      );
    }

    canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromLTRB(
          middleOf(of.chosen) - step / 2 + 1,
          head,
          middleOf(of.chosen) + step / 2 - 1,
          low + Space.two,
        ),
        const Radius.circular(Corner.inner / 2),
      ),
      Paint()..color = hues.track,
    );

    // What comes in runs together, each beside the one before it.
    final ready = [
      for (final (index, road) in of.roads.indexed)
        if (road == Road.ready) index,
    ];
    for (final (place, index) in ready.indexed) {
      final from = middleOf(index);
      final to = at(place * (wide - 0.5) + wide / 2);
      canvas
        ..drawPath(
          Path()
            ..moveTo(from, top + wide / 2)
            ..lineTo(from, low - Space.three)
            ..cubicTo(from, low + (size.height - low) * 0.62, to, low, to, size.height),
          Paint()
            ..shader = hues.sky.run().createShader(Rect.fromLTRB(0, head, size.width, size.height))
            ..style = PaintingStyle.stroke
            ..strokeWidth = wide,
        )
        ..drawCircle(Offset(from, top + wide / 2), wide / 2 + 1, Paint()..color = hues.sky.lit);
    }
    for (final (index, road) in of.roads.indexed) {
      if (road == Road.ready) continue;
      final middle = middleOf(index);
      if (road == Road.off) {
        canvas.drawLine(
          Offset(middle, top + wide),
          Offset(middle, low),
          Paint()
            ..color = shades.text3
            ..strokeWidth = 2,
        );
      } else {
        notYet(
          canvas,
          RRect.fromRectAndRadius(
            Rect.fromLTRB(middle - wide / 2, top + wide + 3, middle + wide / 2, low),
            const Radius.circular(Corner.mark),
          ),
          color: road == Road.broken ? hues.coral.hue : null,
        );
      }
      canvas.drawCircle(
        Offset(middle, top + wide / 2),
        wide / 2 - 1.5,
        Paint()
          ..color = road == Road.broken ? hues.coral.hue : shades.text3
          ..style = PaintingStyle.stroke
          ..strokeWidth = road == Road.broken ? 3 : 2,
      );
    }
  }
}

/// A name nobody goes to look for: it stands behind a hatched bar, and what kind of thing it is at its end.
class Barred extends StatelessWidget {
  const Barred(this.name, {super.key, this.kind});

  final String name;
  final String? kind;

  @override
  Widget build(BuildContext context) => CustomPaint(
    painter: _Barred(context),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
      child: Row(
        mainAxisSize: kind == null ? MainAxisSize.min : MainAxisSize.max,
        spacing: Space.three,
        children: [
          Flexible(
            fit: kind == null ? FlexFit.loose : FlexFit.tight,
            child: NameText(breakableSite(name), style: context.type.titleMedium),
          ),
          if (kind case final said?) Text(said, style: context.type.bodySmall),
        ],
      ),
    ),
  );
}

class _Barred extends Painted {
  _Barred(super.context);

  @override
  List<Object?> get drawn => const [];

  @override
  void paint(Canvas canvas, Size size) => notYet(
    canvas,
    RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(Corner.inner / 2)),
    color: shades.text3.withValues(alpha: 0.4),
  );
}

/// What somebody said to a thing that was found: yes, nothing yet, or no.
enum Verdict { yes, waits, no }

/// All that was found on one line from what does not fit to what fits altogether, a ball for each: full where somebody
/// said yes, a ring where it waits, hatched where it was left out. What cannot be said to fit or not stands apart at the
/// beginning. The finger chooses those that stand together.
class FitField extends StatelessWidget {
  const FitField(
    this.finds, {
    super.key,
    required this.says,
    required this.ends,
    required this.onChoose,
    this.chosen = const {},
    this.lit,
  });

  /// How well each fits, of a hundred, or null where nobody can say.
  final List<(double?, Verdict)> finds;
  final String says;
  final ({String least, String most, String unknown}) ends;

  /// Which the finger holds, by their place in [finds].
  final Set<int> chosen;
  final ValueChanged<Set<int>> onChoose;

  /// Those that are looked at. The others step back. Null where all of them are.
  final Set<int>? lit;

  static const double _ball = 20;
  static const double _step = 23;
  static const double _apart = 72;

  /// The piles, each with the middle it stands on, counted from where the reader begins.
  List<(double, List<int>)> _piles(double wide) {
    final isApart = finds.any((one) => one.$1 == null);
    final from = isApart ? _apart : 0.0;
    final room = wide - from - _ball;
    final places = math.max(1, room ~/ _step);
    final piles = <int, List<int>>{};
    for (final (index, (fit, _)) in finds.indexed) {
      final at = fit == null ? -1 : (fit.clamp(0, 100) / 100 * places).round();
      piles.putIfAbsent(at, () => []).add(index);
    }
    // What was said yes to at the foot, then what waits.
    for (final pile in piles.values) {
      pile.sort((one, other) => finds[one].$2.index - finds[other].$2.index);
    }

    return [
      for (final MapEntry(key: at, :value) in piles.entries)
        (at < 0 ? _ball / 2 : from + _ball / 2 + at / places * room, value),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final foot = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero);
    final isRight = Directionality.of(context) == TextDirection.rtl;

    return Semantics(
      label: says,
      image: true,
      child: LayoutBuilder(
        builder: (context, room) {
          final piles = _piles(room.maxWidth);
          final high = piles.fold(1, (most, pile) => math.max(most, pile.$2.length)).clamp(2, 5);
          void at(Offset place) {
            final from = isRight ? room.maxWidth - place.dx : place.dx;
            var nearest = const <int>[];
            var least = _step * 1.5;
            for (final (middle, pile) in piles) {
              if ((middle - from).abs() < least) (nearest, least) = (pile, (middle - from).abs());
            }
            if (nearest.toSet() case final held
                when held.length != chosen.length || !held.containsAll(chosen)) {
              onChoose(held);
            }
          }

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (press) => at(press.localPosition),
            onHorizontalDragUpdate: (move) => at(move.localPosition),
            child: CustomPaint(
              size: Size(room.maxWidth, high * _step + foot * 1.5 + Space.four),
              painter: _FitField(this, piles, isRight, foot * 1.5 + Space.one, context),
            ),
          );
        },
      ),
    );
  }
}

class _FitField extends Painted {
  _FitField(this.of, this.piles, this.isRight, this.foot, super.context);

  final FitField of;
  final List<(double, List<int>)> piles;
  final bool isRight;
  final double foot;

  @override
  List<Object?> get drawn => [
    isRight,
    ...of.chosen,
    of.lit?.length,
    ...?of.lit,
    of.ends,
    for (final (fit, said) in of.finds) ...[fit, said],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    double from(double at) => isRight ? size.width - at : at;
    final ground = size.height - foot - Space.two;
    final isApart = of.finds.any((one) => one.$1 == null);
    final start = isApart ? FitField._apart : 0.0;
    void base(double begin, double end, {bool isKnown = true}) {
      final area = RRect.fromRectAndRadius(
        Rect.fromPoints(Offset(from(begin), ground), Offset(from(end), ground + Space.one)),
        const Radius.circular(Corner.mark),
      );
      isKnown ? canvas.drawRRect(area, Paint()..color = hues.track) : notYet(canvas, area);
    }

    base(start, size.width);
    if (isApart) base(0, start - Space.three, isKnown: false);
    final under = ground + Space.two;
    final (begins, ends) = isRight
        ? (TextAlign.right, TextAlign.left)
        : (TextAlign.left, TextAlign.right);
    if (isApart) words(canvas, of.ends.unknown, Offset(from(0), under), align: begins);
    words(canvas, of.ends.least, Offset(from(start), under), align: begins);
    words(canvas, of.ends.most, Offset(from(size.width), under), align: ends);

    for (final (middle, pile) in piles) {
      const radius = FitField._ball / 2;
      final top = ground - radius - 2;
      // More of them than there is room for stand closer, and none is left out.
      final step = pile.length < 2
          ? 0.0
          : math.min(FitField._step, (top - radius - 1) / (pile.length - 1));
      for (final (at, index) in pile.indexed) {
        final place = Offset(from(middle), top - at * step);
        final isQuiet =
            !(of.lit?.contains(index) ?? true) ||
            (of.chosen.isNotEmpty && !of.chosen.contains(index));
        final round = Rect.fromCircle(center: place, radius: radius);
        switch (of.finds[index].$2) {
          case Verdict.yes:
            canvas.drawCircle(
              place,
              radius,
              isQuiet
                  ? (Paint()..color = hues.teal.hue.withValues(alpha: 0.3))
                  : (Paint()..shader = hues.teal.run().createShader(round)),
            );
          case Verdict.waits:
            canvas.drawCircle(
              place,
              radius - 1.5,
              Paint()
                ..color = hues.sky.hue.withValues(alpha: isQuiet ? 0.35 : 1)
                ..style = PaintingStyle.stroke
                ..strokeWidth = 2.5,
            );
          case Verdict.no:
            notYet(
              canvas,
              RRect.fromRectAndRadius(round.deflate(0.5), const Radius.circular(radius)),
              color: shades.text3.withValues(alpha: isQuiet ? 0.4 : 1),
            );
        }
      }
    }
  }
}

/// One of those balls beside its word.
class VerdictMark extends StatelessWidget {
  const VerdictMark(this.said, {super.key});

  final Verdict said;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: const Size.square(12), painter: _VerdictMark(said, context)),
  );
}

class _VerdictMark extends Painted {
  _VerdictMark(this.said, super.context);

  final Verdict said;

  @override
  List<Object?> get drawn => [said];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.center(Offset.zero);
    switch (said) {
      case Verdict.yes:
        canvas.drawCircle(middle, size.width / 2, Paint()..color = hues.teal.hue);
      case Verdict.waits:
        canvas.drawCircle(
          middle,
          size.width / 2 - 1.25,
          Paint()
            ..color = hues.sky.hue
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2.5,
        );
      case Verdict.no:
        notYet(
          canvas,
          RRect.fromRectAndRadius(Offset.zero & size, Radius.circular(size.width / 2)),
          color: shades.text3,
        );
    }
  }
}

/// The last searches in the order of their days, each a pile of what it found with their number under it. One that found
/// nothing is an empty ring, and one that has not come to its end is hatched. The finger chooses one.
class RunPiles extends StatelessWidget {
  const RunPiles(
    this.runs, {
    super.key,
    required this.counts,
    required this.ends,
    required this.says,
    required this.onChoose,
    this.chosen,
  });

  /// How many each found, and whether it is over. The oldest first.
  final List<(int, bool)> runs;
  final List<String> counts;

  /// The first and the last day.
  final (String, String) ends;
  final String says;
  final int? chosen;
  final ValueChanged<int> onChoose;

  static const int most = 6;
  static const double _ball = 22;
  static const double _step = 25;

  @override
  Widget build(BuildContext context) {
    final high = runs.fold(1, (all, one) => math.max(all, math.min(one.$1, most))).clamp(3, most);
    final scale = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4);
    final (figure, foot) = (scale.scale(TypeStep.three) * 1.4, scale.scale(TypeStep.zero) * 1.5);

    return Semantics(
      label: says,
      image: true,
      child: LayoutBuilder(
        builder: (context, room) {
          void at(Offset place) {
            final to = (place.dx / room.maxWidth * runs.length).floor().clamp(0, runs.length - 1);
            if (to != chosen) onChoose(to);
          }

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTapDown: (press) => at(press.localPosition),
            onHorizontalDragUpdate: (move) => at(move.localPosition),
            child: CustomPaint(
              size: Size(room.maxWidth, high * _step + figure + foot + Space.four),
              painter: _RunPiles(this, figure, foot, context),
            ),
          );
        },
      ),
    );
  }
}

class _RunPiles extends Painted {
  _RunPiles(this.of, this.figure, this.foot, super.context);

  final RunPiles of;
  final double figure;
  final double foot;

  @override
  List<Object?> get drawn => [
    of.chosen,
    of.ends,
    ...of.counts,
    for (final (finds, isOver) in of.runs) ...[finds, isOver],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final step = size.width / of.runs.length;
    final ground = size.height - foot - figure - Space.one;
    for (final (index, (finds, isOver)) in of.runs.indexed) {
      final middle = index * step + step / 2;
      final isChosen = index == of.chosen;
      if (isChosen) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTRB(
              middle - math.min(step / 2, 24),
              0,
              middle + math.min(step / 2, 24),
              size.height - foot,
            ),
            const Radius.circular(Corner.inner / 2),
          ),
          Paint()..color = hues.track,
        );
      }
      const radius = RunPiles._ball / 2;
      final isMore = finds > RunPiles.most;
      for (var at = 0; at < math.max(1, isMore ? RunPiles.most - 1 : finds); at++) {
        final place = Offset(middle, ground - radius - 2 - at * RunPiles._step);
        final round = Rect.fromCircle(center: place, radius: radius);
        if (!isOver) {
          notYet(
            canvas,
            RRect.fromRectAndRadius(round, const Radius.circular(radius)),
            color: hues.amber.hue,
          );
        } else if (finds == 0) {
          canvas.drawCircle(
            place,
            radius - 1.5,
            Paint()
              ..color = shades.text3
              ..style = PaintingStyle.stroke
              ..strokeWidth = 2,
          );
        } else {
          canvas.drawCircle(place, radius, Paint()..shader = hues.sky.run().createShader(round));
        }
      }
      if (isMore) {
        for (final aside in const [-1, 0, 1]) {
          canvas.drawCircle(
            Offset(middle + aside * 6, ground - (RunPiles.most - 0.5) * RunPiles._step),
            1.8,
            Paint()..color = shades.text2,
          );
        }
      }
      final said = TextPainter(
        text: TextSpan(
          text: of.counts[index],
          style: type.copyWith(
            fontSize: TypeStep.three,
            color: isChosen ? shades.text : shades.text2,
          ),
        ),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
      )..layout();
      said.paint(canvas, Offset(middle - said.width / 2, ground + Space.one));
    }
    final under = size.height - foot + Space.one;
    words(canvas, of.ends.$1, Offset(0, under), align: TextAlign.left);
    if (of.runs.length > 1) {
      words(canvas, of.ends.$2, Offset(size.width, under), align: TextAlign.right);
    }
  }
}

/// What became of one step, or how well one find fits: full in its hue, hatched where it did not happen or was left out,
/// an outline where its turn is still to come.
enum Bead { done, amiss, ahead }

/// A bead for each of what is counted, from where the reader begins and on into the next line.
class Beads extends StatelessWidget {
  const Beads(this.all, {super.key, this.size = 20});

  final List<(HueStep?, Bead)> all;

  /// Smaller where several rows of them stand under each other and are held against each other.
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Wrap(
      spacing: size < 20 ? Space.one : Space.two,
      runSpacing: size < 20 ? Space.one : Space.two,
      children: [
        for (final (hue, bead) in all)
          CustomPaint(size: Size.square(size), painter: _Bead(hue, bead, context)),
      ],
    ),
  );
}

class _Bead extends Painted {
  _Bead(this.hue, this.bead, super.context);

  final HueStep? hue;
  final Bead bead;

  @override
  List<Object?> get drawn => [hue, bead];

  @override
  void paint(Canvas canvas, Size size) {
    final (middle, radius) = (size.center(Offset.zero), size.width / 2);
    final area = Offset.zero & size;
    switch (bead) {
      case Bead.done:
        canvas.drawCircle(middle, radius, Paint()..shader = (hue ?? own).run().createShader(area));
      case Bead.amiss:
        notYet(
          canvas,
          RRect.fromRectAndRadius(area, Radius.circular(radius)),
          color: hue?.hue ?? shades.text3,
        );
      case Bead.ahead:
        canvas.drawCircle(
          middle,
          radius - 1,
          Paint()
            ..color = hue?.hue ?? shades.text3
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
    }
  }
}

/// How a followed thing stands, from what is worst to what is well, and then what nobody is to look at now.
enum Stood {
  cannot,
  held,
  stale,
  unseen,
  fresh,
  suggested,
  rests;

  static Stood of(String? code) => switch (code) {
    'cannot' => cannot,
    'held' => held,
    'stale' => stale,
    'not_seen_yet' => unseen,
    'fresh' => fresh,
    'suggested' => suggested,
    _ => rests,
  };

  /// Nothing is late where nobody is to look.
  bool get isLookedAt => index < suggested.index;

  HueStep? hueIn(Spectrum hues) => switch (this) {
    cannot => hues.coral,
    held || stale => hues.amber,
    unseen || suggested => hues.sky,
    fresh => hues.teal,
    rests => null,
  };
}

/// How one thing stands, as a shape: a full ball seen on time, the hand of a clock late, a cross where nobody comes in, two bars held back,
/// hatched never seen, a plus where it asks to be followed, and a bare ring at rest.
class StoodMark extends StatelessWidget {
  const StoodMark(this.stood, {super.key, this.size = 20});

  final Stood stood;
  final double size;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size.square(size), painter: _StoodMark(stood, context)),
  );
}

class _StoodMark extends Painted {
  _StoodMark(this.stood, super.context);

  final Stood stood;

  @override
  List<Object?> get drawn => [stood];

  @override
  void paint(Canvas canvas, Size size) =>
      _stood(this, canvas, size.center(Offset.zero), size.width / 2, stood);
}

void _stood(Painted on, Canvas canvas, Offset middle, double radius, Stood stood) {
  final hue = stood.hueIn(on.hues);
  final round = Rect.fromCircle(center: middle, radius: radius);
  if (stood == Stood.fresh) {
    canvas.drawCircle(middle, radius, Paint()..shader = hue!.run().createShader(round));
    return;
  }
  if (stood == Stood.unseen) {
    on.notYet(canvas, RRect.fromRectAndRadius(round, Radius.circular(radius)), color: hue?.hue);
    return;
  }
  final pen = Paint()
    ..color = hue?.hue ?? on.shades.text3
    ..style = PaintingStyle.stroke
    ..strokeCap = StrokeCap.round
    ..strokeWidth = radius / 4.5;
  canvas.drawCircle(middle, radius * 0.88, pen);
  final reach = radius * 0.34;
  Offset to(double across, double down) => middle + Offset(across * reach, down * reach);
  final strokes = switch (stood) {
    Stood.cannot => [(to(-1, -1), to(1, 1)), (to(1, -1), to(-1, 1))],
    Stood.held => [(to(-0.7, -1), to(-0.7, 1)), (to(0.7, -1), to(0.7, 1))],
    Stood.stale => [(middle, to(0, -1.5)), (middle, to(1.1, 0.7))],
    Stood.suggested => [(to(0, -1.1), to(0, 1.1)), (to(-1.1, 0), to(1.1, 0))],
    _ => const <(Offset, Offset)>[],
  };
  for (final (from, end) in strokes) {
    canvas.drawLine(from, end, pen);
  }
}

/// When one thing was last seen, up to now at the right: a mark on the day of the last visit, calm from there until the next was due, amber
/// since. Hatched all along where it was never seen; what rests has its mark and nothing after it. Time runs from the left.
class SeenLane extends StatelessWidget {
  const SeenLane({
    super.key,
    required this.stood,
    required this.from,
    required this.now,
    this.seen,
    this.due,
  });

  final Stood stood;

  /// The first day all lanes of a page begin at.
  final DateTime from;
  final DateTime now;
  final DateTime? seen;
  final DateTime? due;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: const Size(double.infinity, 16), painter: _SeenLane(this, context)),
  );
}

class _SeenLane extends Painted {
  _SeenLane(this.of, super.context);

  final SeenLane of;

  @override
  List<Object?> get drawn => [of.stood, of.from, of.now, of.seen, of.due];

  @override
  void paint(Canvas canvas, Size size) {
    const high = 6.0;
    final middle = size.height / 2;
    final all = math.max(1, of.now.difference(of.from).inMinutes);
    double at(DateTime day) =>
        (day.difference(of.from).inMinutes / all).clamp(0.0, 1.0) * (size.width - high) + high / 2;
    RRect run(double from, double to, [double tall = high]) => RRect.fromLTRBR(
      from,
      middle - tall / 2,
      math.max(from, to),
      middle + tall / 2,
      Radius.circular(tall / 2),
    );
    canvas.drawRRect(run(0, size.width), Paint()..color = hues.track);
    final seen = of.seen;
    if (seen == null) {
      if (of.stood.isLookedAt) {
        notYet(canvas, run(0, size.width, high + 4), color: of.stood.hueIn(hues)?.hue);
      }
      return;
    }
    final start = at(seen);
    if (of.stood.isLookedAt) {
      final isLate = of.stood != Stood.fresh && of.due != null;
      final due = isLate ? math.max(start, at(of.due!)) : size.width;
      if (isLate) {
        canvas.drawRRect(run(due - high / 2, size.width), Paint()..color = hues.amber.hue);
      }
      final calm = run(start, due);
      canvas.drawRRect(calm, Paint()..shader = hues.teal.run().createShader(calm.outerRect));
    }
    final radius = middle - 1;
    canvas.drawCircle(
      Offset(start.clamp(radius, size.width - radius), middle),
      radius,
      Paint()..color = of.stood.isLookedAt ? hues.teal.lit : shades.text3,
    );
  }
}

/// What an amount was from one visit to the next: a step on the day a visit found it changed, up to the last visit. From there to now it is
/// hatched, for nobody has looked. A finger on it says the step that stood then. Time runs from the left.
class SeenSteps extends StatefulWidget {
  const SeenSteps(
    this.steps, {
    super.key,
    required this.seen,
    required this.now,
    required this.says,
  });

  /// The day, the amount, how it is written, and how it is told under a finger.
  final List<(DateTime, double, String, String)> steps;
  final DateTime seen;
  final DateTime now;
  final String says;

  @override
  State<SeenSteps> createState() => _SeenStepsState();
}

class _SeenStepsState extends State<SeenSteps> {
  int? _held;

  void _hold(double at, double width) {
    final from = widget.steps.first.$1;
    final day = from.add(widget.now.difference(from) * (at / width).clamp(0.0, 1.0));
    final held = widget.steps.lastIndexWhere((one) => !one.$1.isAfter(day));
    if (math.max(0, held) != _held) setState(() => _held = math.max(0, held));
  }

  @override
  Widget build(BuildContext context) => Semantics(
    label: widget.says,
    child: LayoutBuilder(
      builder: (context, room) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (press) => _hold(press.localPosition.dx, room.maxWidth),
        onHorizontalDragUpdate: (drag) => _hold(drag.localPosition.dx, room.maxWidth),
        onHorizontalDragEnd: (_) => setState(() => _held = null),
        child: CustomPaint(
          size: Size(room.maxWidth, 132),
          painter: _SeenSteps(widget, _held, context),
        ),
      ),
    ),
  );
}

class _SeenSteps extends Painted {
  _SeenSteps(this.of, this.held, super.context);

  final SeenSteps of;
  final int? held;

  @override
  List<Object?> get drawn => [...of.steps, of.seen, of.now, held];

  @override
  void paint(Canvas canvas, Size size) {
    const edge = 9.0;
    final from = of.steps.first.$1;
    final all = math.max(1, of.now.difference(from).inMinutes);
    double x(DateTime day) =>
        edge + (day.difference(from).inMinutes / all).clamp(0.0, 1.0) * (size.width - edge * 2);
    final amounts = [for (final one in of.steps) one.$2];
    final (low, high) = (amounts.reduce(math.min), amounts.reduce(math.max));
    final (top, foot) = (line + 20, size.height - 26);
    double y(double amount) =>
        high == low ? (top + foot) / 2 : foot - (amount - low) / (high - low) * (foot - top);

    final seen = x(of.seen);
    if (size.width - seen > edge + 4) {
      notYet(
        canvas,
        RRect.fromLTRBR(
          seen,
          line + 6,
          size.width,
          size.height,
          const Radius.circular(Corner.mark),
        ),
      );
    }
    final path = Path()..moveTo(x(from), y(of.steps.first.$2));
    for (final (at, one) in of.steps.indexed) {
      final end = at + 1 < of.steps.length ? x(of.steps[at + 1].$1) : seen;
      path
        ..lineTo(x(one.$1), y(one.$2))
        ..lineTo(end, y(one.$2));
    }
    final under = Path.from(path)
      ..lineTo(seen, size.height)
      ..lineTo(x(from), size.height)
      ..close();
    canvas
      ..drawPath(under, Paint()..color = own.hue.withValues(alpha: 0.18))
      ..drawPath(
        path,
        Paint()
          ..color = own.hue
          ..style = PaintingStyle.stroke
          ..strokeJoin = StrokeJoin.round
          ..strokeCap = StrokeCap.round
          ..strokeWidth = 5,
      );
    // What it is now stands over the drawing at the size of the page; here stand those before it, as far as they have room.
    var free = double.negativeInfinity;
    for (final (at, one) in of.steps.indexed) {
      final place = Offset(x(one.$1), y(one.$2));
      canvas.drawCircle(place, at == held ? 9 : 7, Paint()..color = own.lit);
      // The line comes down to what fell, so its words begin after it.
      final start = place.dx + (at > 0 && one.$2 < of.steps[at - 1].$2 ? Space.two : -7);
      if (held != null || at == of.steps.length - 1 || start < free) continue;
      if (start + widthOf(one.$3) > seen) continue;
      free =
          start +
          words(
            canvas,
            one.$3,
            Offset(start, place.dy - line - 11),
            align: TextAlign.left,
            color: shades.text,
            isStrong: true,
          ) +
          Space.two;
    }
    final last = Offset(seen, y(of.steps.last.$2));
    canvas
      ..drawCircle(last, 8, Paint()..color = shades.tile)
      ..drawCircle(
        last,
        8,
        Paint()
          ..color = shades.text
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3,
      );
    if (held case final at?) {
      final one = of.steps[at];
      bubble(canvas, one.$4, Offset(x(one.$1), y(one.$2) - 9), widest: size.width);
    }
  }
}

/// The prices that were seen there, from the lowest to the highest with the one in the middle cut out of them, and where
/// ours would stand between them.
class PricesSeen extends StatelessWidget {
  const PricesSeen({
    super.key,
    required this.low,
    required this.high,
    this.middle,
    this.ours,
    required this.ends,
    required this.says,
  });

  final Decimal low;
  final Decimal high;
  final Decimal? middle;
  final Decimal? ours;

  /// The lowest and the highest, as they are written.
  final (String, String) ends;
  final String says;

  @override
  Widget build(BuildContext context) {
    final style = context.type.bodySmall?.copyWith(color: context.shades.text3);

    return Semantics(
      container: true,
      label: says,
      child: ExcludeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            SizedBox(
              height: 24,
              width: double.infinity,
              child: CustomPaint(painter: _Seen(this, context)),
            ),
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                Text(ends.$1, style: style),
                Text(ends.$2, style: style),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Seen extends Painted {
  _Seen(this.of, super.context)
    : isTurned = Directionality.of(context) == TextDirection.rtl,
      ground = Theme.of(context).colorScheme.surface;

  final PricesSeen of;
  final bool isTurned;
  final Color ground;

  @override
  List<Object?> get drawn => [of.low, of.high, of.middle, of.ours, isTurned, ground];

  @override
  void paint(Canvas canvas, Size size) {
    double of1(Decimal amount) => double.parse('$amount');
    final (low, high) = (of1(of.low), of1(of.high));
    final ours = of.ours == null ? null : of1(of.ours!);
    final least = ours == null || ours > low ? low : ours;
    final most = ours == null || ours < high ? high : ours;
    double at(double value) {
      final share = most == least ? 0.5 : (value - least) / (most - least);
      final along = 4 + share * (size.width - 8);

      return isTurned ? size.width - along : along;
    }

    final bar = Rect.fromLTRB(at(low) - 4, 6, at(high) + 4, size.height - 6);
    final seen = isTurned ? Rect.fromLTRB(at(high) - 4, 6, at(low) + 4, size.height - 6) : bar;
    canvas.drawRRect(
      RRect.fromRectAndRadius(seen, Radius.circular(seen.height / 2)),
      Paint()..shader = hues.sky.run().createShader(seen),
    );
    void post(double value, double wide, double high, Color color) => canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromCenter(center: Offset(at(value), size.height / 2), width: wide, height: high),
        Radius.circular(wide / 2),
      ),
      Paint()..color = color,
    );
    if (of.middle case final middle?) post(of1(middle), 2, seen.height, ground);
    if (ours != null) {
      post(ours, 10, size.height, ground);
      post(ours, 6, size.height, hues.violet.hue);
    }
  }
}

/// What a score counts, unrolled: a field for each part, as wide as the part weighs, and in it how the thing stands of a
/// hundred. A part nothing is known of is hatched whole. A part keeps its place and its hue in every row, and in the rose
/// that is read behind it.
class PartFields extends StatelessWidget {
  const PartFields(this.parts, {super.key, this.high = 30});

  final List<({double weight, double? value})> parts;
  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(size: Size(double.infinity, high), painter: _PartFields(this, context)),
  );
}

class _PartFields extends Painted {
  _PartFields(this.of, super.context) : isRight = Directionality.of(context) == TextDirection.rtl;

  final PartFields of;
  final bool isRight;

  @override
  List<Object?> get drawn => [
    for (final one in of.parts) ...[one.weight, one.value],
    isRight,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    const apart = 3.0;
    final all = of.parts.fold(0.0, (sum, one) => sum + one.weight);
    if (all <= 0) return;
    final room = size.width - apart * (of.parts.length - 1);
    const round = Radius.circular(Corner.mark);
    var from = 0.0;
    for (final (index, one) in of.parts.indexed) {
      final wide = one.weight / all * room;
      final left = isRight ? size.width - from - wide : from;
      final field = RRect.fromLTRBR(left, 0, left + wide, size.height, round);
      if (one.value case final value?) {
        canvas.drawRRect(field, Paint()..color = hues.track);
        final tall = math.max(4, size.height * (value / 100).clamp(0, 1));
        final full = RRect.fromLTRBR(left, size.height - tall, left + wide, size.height, round);
        canvas.drawRRect(
          full,
          Paint()..shader = hueOfPart(index, hues).run().createShader(full.outerRect),
        );
      } else {
        hatch(canvas, field, color: hues.hatch.withValues(alpha: 0.5), step: 6);
      }
      from += wide + apart;
    }
  }
}

/// One stop on the way from who makes a thing to who sells it: what it is called, what stands under the name, and who could
/// take it in each of the places. Nobody is an open ring.
class WayStop {
  const WayStop(this.name, this.beads, {required this.says, this.about, this.onTap});

  final String name;
  final List<List<(HueStep, Bead)>> beads;

  /// Who is there, for whoever hears the page.
  final String says;
  final String? about;
  final VoidCallback? onTap;
}

/// A thread for each place, running down past the same stops: whoever could take a stop there hangs on it as a bead, and a
/// stop nobody takes stays open, so that it is seen where somebody is missing.
class WayThreads extends StatelessWidget {
  const WayThreads({super.key, required this.places, required this.stops});

  final List<String> places;
  final List<WayStop> stops;

  static const _size = 14.0;
  static const _apart = 4.0;

  /// How many hang beside each other before the next ones hang under them.
  static int across(double wide) => math.max(1, ((wide + _apart) / (_size + _apart)).floor());

  /// How wide the longest word of all names is, as large as the reader has it.
  double _longest(BuildContext context) {
    final painter = TextPainter(
      textDirection: Directionality.of(context),
      textScaler: MediaQuery.textScalerOf(context),
    );
    var widest = 0.0;
    for (final word in stops.expand((stop) => stop.name.split(' '))) {
      painter
        ..text = TextSpan(text: word, style: context.type.titleSmall)
        ..layout();
      widest = math.max(widest, painter.width);
    }
    painter.dispose();

    return widest.ceilToDouble() + _apart;
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      // A name keeps room for its longest word: what the places have is what is left of the line.
      final wide = [
        Space.eight * 2,
        room.maxWidth * 0.6 / math.max(1, places.length),
        math.max(_size + _apart, (room.maxWidth - _longest(context)) / math.max(1, places.length)),
      ].reduce(math.min);
      Widget row(Widget name, List<Widget> cells) => Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(child: name),
          for (final cell in cells) SizedBox(width: wide, child: cell),
        ],
      );

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.2,
            child: row(const SizedBox.shrink(), [
              for (final place in places)
                // One word is set a little smaller before it is broken.
                if (place.contains(' '))
                  Text(
                    place,
                    textAlign: TextAlign.center,
                    maxLines: 2,
                    style: context.type.labelSmall,
                  )
                else
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: Space.one),
                      child: Text(place, maxLines: 1, style: context.type.labelSmall),
                    ),
                  ),
            ]),
          ),
          for (final (index, stop) in stops.indexed)
            Semantics(
              button: stop.onTap != null,
              label: '${stop.name}: ${stop.says}',
              onTap: stop.onTap,
              child: ExcludeSemantics(
                child: InkWell(
                  onTap: stop.onTap,
                  borderRadius: BorderRadius.circular(Corner.mark),
                  child: CustomPaint(
                    painter: _WayThreads(stop.beads, (index, stops.length), wide, context),
                    child: ConstrainedBox(
                      constraints: BoxConstraints(
                        minHeight: math.max(
                          44,
                          Space.four +
                              (_size + _apart) *
                                  stop.beads.fold(
                                    1,
                                    (most, some) => math.max(
                                      most,
                                      (some.length / across(wide - Space.two)).ceil(),
                                    ),
                                  ),
                        ),
                      ),
                      child: row(
                        Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(stop.name, style: context.type.titleSmall),
                            if (stop.about case final about?)
                              Text(about, style: context.type.bodySmall),
                          ],
                        ),
                        [for (final _ in places) const SizedBox.shrink()],
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      );
    },
  );
}

class _WayThreads extends Painted {
  _WayThreads(this.beads, this.at, this.wide, super.context)
    : isRight = Directionality.of(context) == TextDirection.rtl,
      _of = context;

  final List<List<(HueStep, Bead)>> beads;

  /// Which stop of how many.
  final (int, int) at;
  final double wide;
  final bool isRight;
  final BuildContext _of;

  @override
  List<Object?> get drawn => [for (final some in beads) ...some, at, wide, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final (one, apart) = (WayThreads._size, WayThreads._apart);
    final (index, all) = at;
    final middle = size.height / 2;
    final across = WayThreads.across(wide - Space.two);
    Color along(double share) =>
        Color.lerp(hues.teal.hue, hues.violet.hue, all < 2 ? 0 : (share / (all - 1)).clamp(0, 1))!;
    for (final (place, some) in beads.indexed) {
      final from = (beads.length - 1 - place) * wide + wide / 2;
      final centre = isRight ? from : size.width - from;
      final rows = (some.length / across).ceil();
      final half = some.isEmpty ? 5.0 : (rows * (one + apart) - apart) / 2;
      void thread(double top, double foot, double share) => canvas.drawLine(
        Offset(centre, top),
        Offset(centre, foot),
        Paint()
          ..color = along(share)
          ..strokeWidth = 2,
      );
      if (index > 0) thread(0, middle - half - 2, index - 0.25);
      if (index < all - 1) thread(middle + half + 2, size.height, index + 0.25);
      if (some.isEmpty) {
        canvas.drawCircle(
          Offset(centre, middle),
          4,
          Paint()
            ..color = shades.text3
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
        continue;
      }
      for (final (number, (hue, bead)) in some.indexed) {
        final (line, column) = (number ~/ across, number % across);
        final here = line == rows - 1 ? some.length - line * across : across;
        final start = centre - (here * (one + apart) - apart) / 2;
        final step = isRight ? here - 1 - column : column;
        canvas
          ..save()
          ..translate(start + step * (one + apart), middle - half + line * (one + apart));
        _Bead(hue, bead, _of).paint(canvas, Size.square(one));
        canvas.restore();
      }
    }
  }
}

/// One place over the days, from the left: from the day it was first seen to the last an outline while it is open and whole
/// where somebody said yes or no to it, and hatched from there to today, for nobody saw it since. It is looked for once a day,
/// so that a day more is none.
class PlaceOverDays extends StatelessWidget {
  const PlaceOverDays({
    super.key,
    required this.from,
    required this.to,
    required this.today,
    required this.hue,
    required this.isOpen,
    required this.says,
  });

  final DateTime from;
  final DateTime to;
  final DateTime today;
  final HueStep hue;
  final bool isOpen;

  /// Whether it was seen up to now.
  static bool isSeen(DateTime to, DateTime today) => today.difference(to).inDays <= 1;

  /// For whoever hears the page.
  final String says;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says,
    image: true,
    child: CustomPaint(
      size: const Size(double.infinity, Space.eight),
      painter: _PlaceOverDays(this, context),
    ),
  );
}

class _PlaceOverDays extends Painted {
  _PlaceOverDays(this.of, super.context);

  final PlaceOverDays of;

  @override
  List<Object?> get drawn => [of.from, of.to, of.today, of.hue, of.isOpen];

  @override
  void paint(Canvas canvas, Size size) {
    final seen = math.max(0, of.to.difference(of.from).inDays) + 1;
    final since = PlaceOverDays.isSeen(of.to, of.today) ? 0 : of.today.difference(of.to).inDays;
    final round = Radius.circular(size.height / 2);
    // A single day keeps the round mark a gap has everywhere.
    final wide = since == 0
        ? size.width
        : (size.width * seen / (seen + since)).clamp(size.height, size.width - Space.four);
    final place = RRect.fromLTRBR(0, 0, wide, size.height, round);
    if (since > 0) {
      notYet(
        canvas,
        RRect.fromLTRBR(wide + Space.one, 0, size.width, size.height, round),
        color: hues.mute.hue,
      );
    }
    canvas.drawRRect(
      of.isOpen ? place.deflate(2) : place,
      of.isOpen
          ? (Paint()
              ..color = of.hue.hue
              ..style = PaintingStyle.stroke
              ..strokeWidth = 4)
          : (Paint()..shader = of.hue.run().createShader(place.outerRect)),
    );
  }
}

/// The money of a plan from nought: hatched down to the least there will be, with a stroke at what is left in the end.
/// [reach] is what all that stand under each other share. It grows the way the page is read.
class CashDip extends StatelessWidget {
  const CashDip({super.key, required this.lowest, required this.net, required this.reach});

  final double lowest;
  final double net;
  final (double, double) reach;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: const Size(double.infinity, Space.five),
      painter: _CashDip(this, context),
    ),
  );
}

class _CashDip extends Painted {
  _CashDip(this.of, super.context) : isRight = Directionality.of(context) == TextDirection.rtl;

  final CashDip of;
  final bool isRight;

  @override
  List<Object?> get drawn => [of.lowest, of.net, of.reach, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    final (low, high) = of.reach;
    if (high <= low) return;
    const round = Radius.circular(Corner.mark);
    double x(double value) {
      final at = 2 + (value - low) / (high - low) * (size.width - 4);

      return isRight ? size.width - at : at;
    }

    RRect part(double from, double to, double inset) => RRect.fromLTRBR(
      math.min(x(from), x(to)),
      inset,
      math.max(x(from), x(to)),
      size.height - inset,
      round,
    );
    canvas.drawRRect(
      RRect.fromLTRBR(0, size.height / 2 - 1, size.width, size.height / 2 + 1, round),
      Paint()..color = hues.track,
    );
    if (of.lowest < 0) notYet(canvas, part(of.lowest, 0, 5), color: hues.coral.hue);
    if (of.net > 0) notYet(canvas, part(0, of.net, 5), color: hues.teal.hue);
    void stroke(double at, Color color, double inset) => canvas.drawRRect(
      RRect.fromLTRBR(x(at) - 1.5, inset, x(at) + 1.5, size.height - inset, round),
      Paint()..color = color,
    );
    stroke(0, shades.text3, 3);
    stroke(of.net, shades.text, 0);
  }
}

/// A column for each month, from left to right in both languages: violet for what comes in, coral for what goes out,
/// hatched where nobody has more than an assumption.
class MonthLane extends StatelessWidget {
  const MonthLane(
    this.amounts, {
    super.key,
    required this.months,
    required this.most,
    required this.isIn,
    required this.isAssumed,
  });

  /// By the number of their month. Nought is the start itself.
  final Map<int, double> amounts;
  final int months;

  /// The largest amount of all lanes that are held against each other.
  final double most;
  final bool isIn;
  final bool isAssumed;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: const Size(double.infinity, Space.six),
      painter: _MonthLane(this, context),
    ),
  );
}

class _MonthLane extends Painted {
  _MonthLane(this.of, super.context);

  final MonthLane of;

  @override
  List<Object?> get drawn => [of.amounts.toString(), of.months, of.most, of.isIn, of.isAssumed];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = size.width / (of.months + 1);
    final gap = math.min(2.0, wide / 4);
    canvas.drawRect(
      Rect.fromLTRB(0, size.height - 1, size.width, size.height),
      Paint()..color = hues.track,
    );
    if (of.most <= 0) return;
    final hue = of.isIn ? hues.violet.hue : hues.coral.hue;
    for (final MapEntry(key: month, value: amount) in of.amounts.entries) {
      if (amount == 0 || month > of.months) continue;
      final high = math.max(3.0, amount.abs() / of.most * size.height);
      final column = RRect.fromLTRBAndCorners(
        month * wide,
        size.height - high,
        (month + 1) * wide - gap,
        size.height,
        topLeft: const Radius.circular(2),
        topRight: const Radius.circular(2),
      );
      of.isAssumed
          ? notYet(canvas, column, color: hue)
          : canvas.drawRRect(column, Paint()..color = hue);
    }
  }
}
