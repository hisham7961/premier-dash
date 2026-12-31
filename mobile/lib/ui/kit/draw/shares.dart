/// Who holds how much of one whole, and the part of it nobody recorded.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import 'drawing.dart';

/// The shares of one whole as one deep band: the largest in the full colour of its matter and each after it fainter, the part
/// nobody accounts for hatched, since a band that ended at what is known would read as the whole. Where more is held than
/// there is, all of it is coral.
class ShareBand extends StatelessWidget {
  const ShareBand(this.held, {super.key, this.unknown = 0, this.isWrong = false, this.high = 72});

  /// The shares by their size, on whatever scale [unknown] is on.
  final List<num> held;
  final num unknown;
  final bool isWrong;
  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Shares(context, held, unknown, isWrong: isWrong),
      size: Size(double.infinity, high),
    ),
  );
}

class _Shares extends Painted {
  _Shares(super.context, this.held, this.unknown, {required this.isWrong})
    : isRight = Directionality.of(context) == TextDirection.rtl;

  final List<num> held;
  final num unknown;
  final bool isWrong;
  final bool isRight;

  @override
  List<Object?> get drawn => [...held, unknown, isWrong, isRight];

  @override
  void paint(Canvas canvas, Size size) {
    const gap = 4.0;
    final all = held.fold<num>(unknown, (sum, one) => sum + one);
    if (all <= 0) return;
    final parts = [...held.map((one) => (one, true)), if (unknown > 0) (unknown, false)];
    final room = size.width - gap * (parts.length - 1);
    final ink = isWrong ? hues.coral.hue : own.hue;

    var from = 0.0;
    for (final (at, (share, isKnown)) in parts.indexed) {
      final wide = math.max(4.0, room * share / all);
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(isRight ? size.width - from - wide : from, 0, wide, size.height),
        Radius.circular(math.min(Corner.inner, wide / 3)),
      );
      if (isKnown) {
        canvas.drawRRect(
          area,
          Paint()..color = ink.withValues(alpha: math.max(0.35, 1 - at * 0.28)),
        );
      } else {
        notYet(canvas, area);
      }
      from += wide + gap;
    }
  }
}
