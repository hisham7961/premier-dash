/// Words as they stand on a paper.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart' show ProseText, directionOf;

/// A strip of the paper itself with the words that were read from it, in their own direction: the lines around them are
/// drawn and not written, and its upper corner is turned down. It is a sheet of paper on every ground, by day and by night.
/// [place] says where on the paper it is.
class PaperSlip extends StatelessWidget {
  const PaperSlip(this.words, {super.key, this.place});

  final String words;
  final String? place;

  @override
  Widget build(BuildContext context) {
    final way = directionOf(words);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        CustomPaint(
          painter: _Strip(isRight: way == TextDirection.rtl),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(Space.four, 28, Space.four, 26),
            child: Text(
              isolateFiguresInProse(words),
              textDirection: way,
              style: context.type.bodyLarge?.copyWith(color: Shades.light.text),
            ),
          ),
        ),
        if (place case final where?)
          ProseText(where, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    );
  }
}

class _Strip extends CustomPainter {
  const _Strip({required this.isRight});

  /// The words of the paper run from right to left, and so do its lines.
  final bool isRight;

  @override
  bool shouldRepaint(_Strip old) => old.isRight != isRight;

  @override
  void paint(Canvas canvas, Size size) {
    const round = Radius.circular(Corner.small);
    const fold = 18.0;
    const ghost = 5.0;
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }

    final sheet = Path()
      ..moveTo(0, round.y)
      ..arcToPoint(Offset(round.x, 0), radius: round)
      ..lineTo(size.width - fold, 0)
      ..lineTo(size.width, fold)
      ..lineTo(size.width, size.height - round.y)
      ..arcToPoint(Offset(size.width - round.x, size.height), radius: round)
      ..lineTo(round.x, size.height)
      ..arcToPoint(Offset(0, size.height - round.y), radius: round)
      ..close();
    canvas
      ..drawPath(sheet, Paint()..color = Shades.light.tile)
      // On a white piece the sheet has only this edge to be seen by.
      ..drawPath(
        sheet,
        Paint()
          ..color = Shades.light.edge.withValues(alpha: 0.3)
          ..style = PaintingStyle.stroke,
      );
    canvas.drawPath(
      Path()
        ..moveTo(size.width - fold, 0)
        ..lineTo(size.width - fold, fold)
        ..lineTo(size.width, fold)
        ..close(),
      Paint()..color = Shades.light.edge.withValues(alpha: 0.45),
    );

    final wide = math.max(0.0, size.width - Space.four * 2);
    void line(double top, double share) => canvas.drawRRect(
      RRect.fromLTRBR(
        Space.four,
        top,
        Space.four + wide * share,
        top + ghost,
        const Radius.circular(ghost / 2),
      ),
      Paint()..color = Shades.light.text.withValues(alpha: 0.09),
    );
    line(13, 0.62);
    line(size.height - 18, 0.84);
  }
}
