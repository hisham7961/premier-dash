/// How few carry how much: the many of them in a band above, what they bring in a band below, and each group
/// opening from its part of the one into its part of the other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../light.dart';
import 'drawing.dart';

/// One group: how many are in it, as a share of all of them, and what they bring, as a share of the whole.
class Carrier {
  const Carrier(this.name, {required this.of, required this.brings, this.many, this.much});

  final String name;

  /// From 0 to 1.
  final double of;
  final double brings;

  /// As they are written in the two bands.
  final String? many;
  final String? much;
}

class Carry extends StatelessWidget {
  const Carry(this.groups, {super.key, required this.says, this.high = 168});

  /// The one that brings the most first. It is the bright one.
  final List<Carrier> groups;
  final String says;
  final double high;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: says,
    child: SizedBox(
      height: high,
      width: double.infinity,
      child: Once(builder: (context, done) => CustomPaint(painter: _Carry(context, groups, done))),
    ),
  );
}

class _Carry extends Painted {
  _Carry(super.context, this.groups, this.done)
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<Carrier> groups;
  final double done;
  final bool isRight;

  @override
  List<Object?> get drawn => [
    for (final one in groups) ...[one.of, one.brings, one.many, one.much],
    done,
    isRight,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    const band = 44.0;
    const gap = 3.0;
    final ways = [own, hues.sky, hues.mute];
    var (above, below) = (0.0, 0.0);
    final total = groups.fold(0.0, (sum, one) => sum + one.of);
    final whole = groups.fold(0.0, (sum, one) => sum + one.brings);
    if (total <= 0 || whole <= 0) return;

    Rect part(double from, double share, double top) {
      final left = from * size.width + gap / 2;
      final wide = (share * size.width - gap).clamp(2.0, size.width);

      return Rect.fromLTWH(isRight ? size.width - left - wide : left, top, wide, band);
    }

    for (final (at, one) in groups.indexed) {
      final hue = ways[at.clamp(0, ways.length - 1)];
      final head = part(above, one.of / total, 0);
      // It opens from its own width into what it brings.
      final share = one.of / total + (one.brings / whole - one.of / total) * done;
      final start = above + (below - above) * done;
      final foot = part(start, share, size.height - band);
      above += one.of / total;
      below += one.brings / whole;

      canvas.drawPath(
        Path()
          ..moveTo(head.left, head.bottom - 10)
          ..lineTo(head.right, head.bottom - 10)
          ..cubicTo(
            head.right,
            size.height / 2,
            foot.right,
            size.height / 2,
            foot.right,
            foot.top + 10,
          )
          ..lineTo(foot.left, foot.top + 10)
          ..cubicTo(
            foot.left,
            size.height / 2,
            head.left,
            size.height / 2,
            head.left,
            head.bottom - 10,
          )
          ..close(),
        Paint()..color = hue.hue.withValues(alpha: at == 0 ? 0.42 : 0.2),
      );
      for (final (area, says) in [(head, one.many), (foot, one.much)]) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(area, const Radius.circular(Corner.inner)),
          Paint()
            ..shader = LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [hue.from, hue.to],
            ).createShader(area),
        );
        if (says != null && widthOf(says) + 14 < area.width) {
          words(
            canvas,
            says,
            Offset(area.center.dx, area.center.dy - line / 2),
            color: hue.on,
            isStrong: true,
          );
        }
      }
    }
  }
}
