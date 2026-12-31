/// The questions that can be put at once, and the way each of them runs down into the place where one writes: a
/// thread in the hue of its matter, which joins those of the questions over it. The same streams as on the web
/// (`components/assistant/QuestionStreams.vue`), laid down the edge of the page from which it is read.
library;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';

/// The hue of what each question about a company is about. One that is not named here is chalk.
Color _matterOf(BuildContext context, String intent) => switch (intent) {
  'standing' => context.hues.teal.hue,
  'due' => context.hues.sky.hue,
  'missing' => context.hues.amber.hue,
  'risks' => context.hues.coral.hue,
  _ => context.shades.text2,
};

/// The questions under each other. [onAsk] puts one of them; without it they are read and cannot be pressed, and what
/// would run stands still.
class StreamedQuestions extends StatelessWidget {
  const StreamedQuestions(this.questions, {super.key, required this.onAsk, this.grip});

  final List<({String intent, String words})> questions;
  final ValueChanged<String>? onAsk;
  final Cuts? grip;

  static const double _edge = 64;

  /// How far the threads run on under the last question.
  static const double _foot = 28;

  @override
  Widget build(BuildContext context) {
    final hues = [for (final one in questions) _matterOf(context, one.intent)];
    Widget threads(int upTo, {bool leaves = false}) => ExcludeSemantics(
      child: CustomPaint(
        painter: _Threads(
          hues: hues.take(upTo).toList(),
          into: context.hues.lime.hue,
          leaves: leaves,
          isStill: onAsk == null,
          isRight: Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in questions.indexed)
          Stack(
            children: [
              PositionedDirectional(
                start: 0,
                top: 0,
                bottom: 0,
                width: _edge,
                child: threads(at + 1),
              ),
              Padding(
                padding: const EdgeInsetsDirectional.only(start: _edge),
                child: _Question(one.words, onTap: onAsk == null ? null : () => onAsk!(one.intent)),
              ),
            ],
          ),
        AboveGrip(
          grip,
          child: SizedBox(
            width: _edge,
            height: grip?.bottomEnd == null
                ? _foot
                : grip!.bottomEnd!.height.clamp(_foot, double.infinity),
            child: threads(questions.length, leaves: true),
          ),
        ),
      ],
    );
  }
}

class _Question extends StatelessWidget {
  const _Question(this.words, {required this.onTap});

  final String words;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final isOpen = onTap != null;

    return Semantics(
      button: isOpen,
      child: Material(
        type: MaterialType.transparency,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 48),
            child: Padding(
              padding: const EdgeInsetsDirectional.symmetric(
                horizontal: Space.two,
                vertical: Space.two,
              ),
              child: Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    child: Text(
                      words,
                      style: isOpen
                          ? context.type.titleMedium
                          : context.type.titleSmall?.copyWith(color: context.shades.text2),
                    ),
                  ),
                  if (isOpen) Icon(Signs.onward, size: 20, color: context.shades.text2),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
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
