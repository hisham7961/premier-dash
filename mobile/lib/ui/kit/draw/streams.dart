/// What runs from several things beside or under each other into one place: threads in the hue of each of them, down
/// the edge of the page from which it is read. The same streams as on the web
/// (`components/assistant/QuestionStreams.vue`). They say nothing that the words beside them do not, and whoever hears
/// the page is not told of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../theme/app_theme.dart';

/// The part of the streams that lies beside one row. Each row draws its own, so that they meet at any size of the
/// letters: the threads of [hues] run through from top to foot, and those of the last of them come in from the bead
/// before the words of the row. Where the stream [leaves], all of them run out into the hue of the signal. Where nothing
/// can run it [isStill], and the threads are dots.
class Streams extends StatelessWidget {
  const Streams(this.hues, {super.key, this.leaves = false, this.isStill = false});

  final List<Color> hues;
  final bool leaves;
  final bool isStill;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: Size.infinite,
      painter: _Threads(
        hues: hues,
        into: context.hues.lime.hue,
        leaves: leaves,
        isStill: isStill,
        isRight: Directionality.of(context) == TextDirection.rtl,
      ),
    ),
  );
}

/// The threads beside one question: those of the questions over it run through, its own comes in from the bead before
/// its words. At the foot all of them run out into what is written in.
class _Threads extends CustomPainter {
  const _Threads({
    required this.hues,
    required this.into,
    required this.leaves,
    required this.isStill,
    required this.isRight,
  });

  final List<Color> hues;
  final Color into;
  final bool leaves;
  final bool isStill;
  final bool isRight;

  static const double _bead = 5;
  static const int _strands = 3;
  static const double _apart = 2.8;

  /// A thread goes on a little under the next question, so that no seam is seen between them.
  static const double _over = 0.6;

  /// Between one question's threads and the next one's.
  static const double _lane = 9.6;

  @override
  void paint(Canvas canvas, Size size) {
    if (isRight) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final middle = size.height / 2;
    final from = size.width - _bead - Space.two;

    for (final (at, hue) in hues.indexed) {
      final isOwn = !leaves && at == hues.length - 1;
      final pen = Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = isStill ? 1.6 : 1.8
        ..strokeCap = isStill ? StrokeCap.round : StrokeCap.butt
        ..color = hue;
      if (leaves && !isStill) {
        pen.shader = LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [hue, into],
        ).createShader(Offset.zero & size);
      }
      for (var strand = 0; strand < _strands; strand++) {
        final x = at * _lane + strand * _apart + 1;
        final way = Path();
        if (isOwn) {
          way
            ..moveTo(from, middle)
            ..cubicTo(x + (from - x) * 0.35, middle, x, middle, x, size.height)
            ..lineTo(x, size.height + _over);
        } else {
          way
            ..moveTo(x, 0)
            ..lineTo(x, size.height + _over);
        }
        isStill ? _dotted(canvas, way, pen) : canvas.drawPath(way, pen);
      }
      if (isOwn) canvas.drawCircle(Offset(from, middle), _bead, Paint()..color = hue);
    }
  }

  void _dotted(Canvas canvas, Path way, Paint pen) {
    for (final part in way.computeMetrics()) {
      for (var at = 0.0; at < part.length; at += 6) {
        canvas.drawPath(part.extractPath(at, at + 0.2), pen);
      }
    }
  }

  @override
  bool shouldRepaint(_Threads old) =>
      old.isStill != isStill ||
      old.isRight != isRight ||
      old.into != into ||
      old.hues.length != hues.length;
}
