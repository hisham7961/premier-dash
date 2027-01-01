/// How the pages of the center say a thing in a shape beside its word: a light for a state, the lights of a list, how
/// sure something is, and the quiet lines under the name of a row.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText;

class PointLight extends StatelessWidget {
  const PointLight(this.hue, {super.key, this.size = Space.three});

  final HueStep? hue;
  final double size;

  @override
  Widget build(BuildContext context) =>
      Container(width: size, height: size, decoration: bead(context, hue?.hue));
}

/// A sentence that is set large already grows by a quarter at most, so that no address in it breaks and the act under it
/// stays in the window.
class LargeSentence extends StatelessWidget {
  const LargeSentence(this.text, {super.key, this.style});

  final String text;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) =>
      MediaQuery.withClampedTextScaling(maxScaleFactor: 1.25, child: ProseText(text, style: style));
}

/// The lights of a list, one for each of its entries.
Widget lightsOf(List<HueStep?> all) => ExcludeSemantics(
  child: Wrap(
    spacing: Space.one,
    runSpacing: Space.one,
    children: [for (final one in all) PointLight(one)],
  ),
);

/// Quiet lines under the name of a row.
Widget quietly(BuildContext context, Iterable<String?> lines) {
  final style = context.type.bodySmall?.copyWith(color: context.shades.text2);

  return Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [for (final line in lines.nonNulls) ProseText(line, style: style)],
  );
}

/// How sure something is, as three steps: one where little stands behind it, all three where much does. What is not
/// there is an outline, and all three are where nobody can say. The word stands beside them.
class SureSteps extends StatelessWidget {
  const SureSteps(this.level, {super.key});

  /// `high`, `medium`, `low` or `unknown`, as the server sends it.
  final Object? level;

  static int stepsOf(Object? level) => switch (level) {
    'high' => 3,
    'medium' => 2,
    'low' => 1,
    _ => 0,
  };

  @override
  Widget build(BuildContext context) {
    final known = stepsOf(level);

    return ExcludeSemantics(
      child: Row(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.end,
        spacing: Space.one / 2,
        children: [
          for (final (step, high) in const [Space.two, Space.three, Space.four].indexed)
            Container(
              width: Space.one,
              height: high,
              decoration: bead(context, step < known ? context.shades.text : null),
            ),
        ],
      ),
    );
  }
}
