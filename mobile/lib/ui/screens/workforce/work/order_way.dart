/// How far one piece of work is, as beads on a line: a bead a step in the order they are done, full where it is behind,
/// ringed where it stands now, and in its colour where it went wrong. Only what the server counts is drawn.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show ProseText;
import '../parts/amounts.dart' show StepsDone;
import '../parts/states.dart';

class StepBeads extends StatelessWidget {
  const StepBeads({
    super.key,
    required this.steps,
    required this.done,
    required this.known,
    required this.isRunning,
  });

  final bool isRunning;

  /// `steps` of the last attempt. None where nobody planned any.
  final List<Json> steps;
  final int? done;
  final int? known;

  /// So many beads are still told apart on a line or two.
  static const _most = 40;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final states = steps.isNotEmpty
        ? [for (final step in steps) '${step['state']}']
        : [for (var n = 0; n < (known ?? 0); n++) n < (done ?? 0) ? 'done' : 'waiting'];
    final now = steps
        .where(
          (step) => const {
            Signal.info,
            Signal.danger,
            Signal.warning,
          }.contains(stateLook(StateOf.step, step['state']).$1),
        )
        .firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (states.isNotEmpty && states.length <= _most)
          ExcludeSemantics(
            child: LayoutBuilder(
              builder: (context, room) {
                final bead = states.length <= 8 ? 26.0 : 16.0;
                final string = states.length < 2
                    ? 0.0
                    : ((room.maxWidth - states.length * bead) / (states.length - 1)).clamp(
                        4.0,
                        34.0,
                      );

                return Wrap(
                  runSpacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    for (final (at, state) in states.indexed)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (at > 0)
                            Container(
                              width: string,
                              height: 3,
                              color: stateLook(StateOf.step, state).$1 == Signal.none
                                  ? context.shades.edge
                                  : context.hues.teal.hue,
                            ),
                          _Bead(state, size: bead),
                        ],
                      ),
                  ],
                );
              },
            ),
          ),
        if (now != null)
          if (inLanguage(strings, now['title'], now['title_ar']) case final title?)
            ProseText(title, style: context.type.titleSmall),
        if (isRunning || known != null) StepsDone(done: done, known: known),
      ],
    );
  }
}

class _Bead extends StatelessWidget {
  const _Bead(this.state, {required this.size});

  final String state;
  final double size;

  @override
  Widget build(BuildContext context) {
    final (fill, sign) = switch (stateLook(StateOf.step, state).$1) {
      Signal.positive => (context.hues.teal, Signs.check),
      Signal.danger => (context.hues.coral, Signs.close),
      Signal.warning => (context.hues.amber, stateLook(StateOf.step, state).$2),
      _ => (null, null),
    };
    final isNow = stateLook(StateOf.step, state).$1 == Signal.info;

    if (fill == null) {
      return CustomPaint(
        size: Size.square(size),
        painter: _Ring(
          isNow ? context.hues.teal.hue : context.shades.edge,
          isNow ? size * 0.26 : 2,
        ),
      );
    }

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(shape: BoxShape.circle, color: fill.hue),
      child: size < 20 ? null : Icon(sign, size: size * 0.6, color: fill.on),
    );
  }
}

/// A step that is not behind yet: a ring, and a thick one where it is under way.
class _Ring extends CustomPainter {
  const _Ring(this.color, this.width);

  final Color color;
  final double width;

  @override
  void paint(Canvas canvas, Size size) => canvas.drawCircle(
    size.center(Offset.zero),
    (size.width - width) / 2,
    Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = width,
  );

  @override
  bool shouldRepaint(_Ring old) => old.color != color || old.width != width;
}
