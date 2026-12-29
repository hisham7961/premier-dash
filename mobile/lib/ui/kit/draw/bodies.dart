/// Bodies that lie together, each as large as what it stands for: whom most of it comes from, before any row is read.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../theme/app_theme.dart';
import '../light.dart';
import '../touch.dart';
import 'drawing.dart';

/// One of them.
class Body {
  const Body(this.name, this.value, {this.onOpen, this.hue});

  final String name;

  /// More than nought. What is unknown or nothing has no body and is not drawn.
  final Decimal value;
  final VoidCallback? onOpen;
  final HueStep Function(Spectrum hues)? hue;
}

/// The areas are to each other as the values are. A press tells one by its name and figure, a second one opens it.
class Bodies extends StatefulWidget {
  const Bodies(
    this.each, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.high = 190,
  });

  final List<Body> each;
  final String says;
  final Measure measure;
  final double high;

  @override
  State<Bodies> createState() => _BodiesState();
}

class _BodiesState extends State<Bodies> {
  int _chosen = 0;

  @override
  void didUpdateWidget(Bodies old) {
    super.didUpdateWidget(old);
    if (!identical(old.each, widget.each) && old.each.length != widget.each.length) _chosen = 0;
  }

  @override
  Widget build(BuildContext context) {
    final each = widget.each;
    if (each.isEmpty) return const SizedBox.shrink();
    final at = _chosen.clamp(0, each.length - 1);

    return Drawing(
      says: widget.says,
      rows: [for (final one in each) (one.name, widget.measure.write(one.value))],
      readout: Readout(each[at].name, widget.measure.digits(each[at].value)),
      child: LayoutBuilder(
        builder: (context, room) {
          final laid = _lay([
            for (final one in each) math.sqrt(double.parse('${one.value}')),
          ], Size(room.maxWidth, widget.high));

          return GestureDetector(
            behavior: HitTestBehavior.opaque,
            excludeFromSemantics: true,
            onTapUp: (press) {
              for (final (index, (centre, radius)) in laid.indexed) {
                // Never less than a finger can meet.
                if ((press.localPosition - centre).distance > math.max(radius, 14)) continue;
                Feel.choose();
                if (index == at && each[index].onOpen != null) {
                  each[index].onOpen!();
                } else {
                  setState(() => _chosen = index);
                }

                return;
              }
            },
            child: SizedBox(
              height: widget.high,
              width: double.infinity,
              child: Once(
                builder: (context, done) =>
                    CustomPaint(painter: _Bodies(context, each, laid, widget.measure, at, done)),
              ),
            ),
          );
        },
      ),
    );
  }

  /// Each laid against two of those that lie already, as near to the middle as it goes, then all of them made as large
  /// as the room allows. The same values always lie the same.
  static List<(Offset, double)> _lay(List<double> radii, Size room) {
    if (radii.isEmpty) return const [];
    final most = radii.reduce(math.max);
    final each = [for (final one in radii) math.max(one, most * 0.12)];
    final gap = most * 0.05;
    final flat = room.width / room.height;
    final laid = <(Offset, double)>[];
    double far(Offset at) => at.dx * at.dx / (flat * flat) + at.dy * at.dy;
    bool isFree(Offset at, double r) =>
        laid.every((one) => (one.$1 - at).distance >= one.$2 + r + gap - 1e-6);
    for (final r in each) {
      if (laid.isEmpty) {
        laid.add((Offset.zero, r));
        continue;
      }
      if (laid.length == 1) {
        laid.add((Offset(laid.first.$2 + r + gap, 0), r));
        continue;
      }
      Offset? best;
      for (var a = 0; a < laid.length; a++) {
        for (var b = a + 1; b < laid.length; b++) {
          final (from, to) = (laid[a].$1, laid[b].$1);
          final (ra, rb) = (laid[a].$2 + r + gap, laid[b].$2 + r + gap);
          final d = (to - from).distance;
          if (d > ra + rb || d < (ra - rb).abs() || d == 0) continue;
          final along = (ra * ra - rb * rb + d * d) / (2 * d);
          final up = math.sqrt(math.max(0, ra * ra - along * along));
          final way = (to - from) / d;
          for (final side in const [-1, 1]) {
            final at = from + way * along + Offset(-way.dy, way.dx) * (up * side);
            if (!isFree(at, r)) continue;
            if (best == null || far(at) < far(best)) best = at;
          }
        }
      }
      laid.add((
        best ?? Offset(laid.map((one) => one.$1.dx + one.$2).reduce(math.max) + r + gap, 0),
        r,
      ));
    }
    var box = Rect.fromCircle(center: laid.first.$1, radius: laid.first.$2);
    for (final (at, r) in laid) {
      box = box.expandToInclude(Rect.fromCircle(center: at, radius: r));
    }
    final scale = math.min(room.width / box.width, room.height / box.height);

    return [
      for (final (at, r) in laid) (room.center(Offset.zero) + (at - box.center) * scale, r * scale),
    ];
  }
}

class _Bodies extends Painted {
  _Bodies(super.context, this.each, this.laid, this.measure, this.chosen, this.done);

  final List<Body> each;
  final List<(Offset, double)> laid;
  final Measure measure;
  final int chosen;
  final double done;

  @override
  List<Object?> get drawn => [...each, ...laid, chosen, done];

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in each.indexed)
      (
        Rect.fromCircle(center: laid[index].$1, radius: laid[index].$2),
        '${one.name}: ${measure.write(one.value)}',
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    for (final (index, one) in each.indexed) {
      final (centre, whole) = laid[index];
      final radius = whole * done;
      if (radius <= 0) continue;
      final hue = one.hue?.call(hues) ?? own;
      final area = Rect.fromCircle(center: centre, radius: radius);
      final isChosen = index == chosen;
      canvas.drawCircle(
        centre,
        radius,
        Paint()
          ..shader = RadialGradient(
            center: const Alignment(-0.35, -0.45),
            radius: 1.15,
            colors: isChosen ? [hues.lime.lit, hues.lime.from] : [hue.lit, hue.from, hue.to],
            stops: isChosen ? const [0, 1] : const [0, 0.34, 1],
          ).createShader(area),
      );
      if (radius < 18) continue;
      final brief = measure.brief(one.value);
      // Whole or not at all: a figure is never cut.
      if (widthOf(brief) * 1.1 <= radius * 1.8) {
        words(
          canvas,
          brief,
          centre + Offset(0, -line / 2),
          color: isChosen ? hues.lime.on : hue.on,
          isStrong: true,
        );
      }
    }
  }
}
