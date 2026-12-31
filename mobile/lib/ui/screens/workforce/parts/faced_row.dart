/// A row that begins with the face of whoever it is about, and what nearly every row of a list says, taken out of the
/// rows and said once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart' show amidLine;
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import 'who.dart';

/// The face, what it is, how it stands where that is news, and what is known of it on quiet lines. The lines of a list
/// begin under one another whether somebody has the thing or nobody does.
class FacedRow extends StatelessWidget {
  const FacedRow({
    super.key,
    required this.name,
    this.who,
    this.sign = Signs.layers,
    this.states = const [],
    this.lines = const [],
    this.children = const [],
    this.end,
    this.goesOn = false,
    this.isQuiet = false,
    this.onTap,
  });

  final String name;
  final Somebody? who;

  /// Stands in the place of the face where nobody has it. Without either the row begins with its name, as where every
  /// row of a list would bear the same.
  final IconData? sign;

  /// How it stands, only where the list has not said it for all.
  final List<Widget> states;
  final List<String?> lines;

  /// Under everything: steps, acts.
  final List<Widget> children;

  /// At the end of the row: a second way out of it.
  final Widget? end;

  /// Shows that a press opens something, where not every row of the page does.
  final bool goesOn;

  /// It is over, and read after the others.
  final bool isQuiet;
  final VoidCallback? onTap;

  static const double _face = 38;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = this.who;

    final row = RowTouch(
      onTap: onTap,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          if (who != null || sign != null)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: who == null
                  ? SignMark(sign!)
                  : Semantics(
                      label: who.being(strings),
                      child: WhoFace(who, size: _face, isMarked: false),
                    ),
            ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              spacing: 3,
              children: [
                NameText(
                  name,
                  style: context.type.titleSmall?.copyWith(
                    color: isQuiet ? context.shades.text2 : null,
                  ),
                ),
                if (states.isNotEmpty)
                  Wrap(
                    spacing: Space.three,
                    runSpacing: 2,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: states,
                  ),
                for (final line in lines.nonNulls)
                  if (line.isNotEmpty)
                    Text(
                      strings.isArabic ? isolateFiguresInProse(line) : line,
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                ...children,
              ],
            ),
          ),
          ?end,
          if (goesOn)
            Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: Icon(Signs.onward, size: 18, color: context.shades.text3),
            ),
        ],
      ),
    );

    // A row that only leads on is heard as one button, called by all it says. One with acts of its own keeps them apart.
    return onTap == null || end != null || children.isNotEmpty
        ? row
        : MergeSemantics(child: Semantics(button: true, child: row));
  }
}

/// What more than half of [all] say, where there are three or more of them. It is said once, and a row that says something
/// else says so itself.
T? usualOf<T extends Object>(Iterable<T?> all) {
  final times = <T, int>{};
  for (final one in all.nonNulls) {
    times[one] = (times[one] ?? 0) + 1;
  }
  final most = times.entries.fold<MapEntry<T, int>?>(
    null,
    (best, one) => best == null || one.value > best.value ? one : best,
  );

  return most != null && most.value > 2 && most.value * 2 > all.length ? most.key : null;
}

/// What holds of every row that says nothing else, under the list.
class UsualLine extends StatelessWidget {
  const UsualLine(this.said, {super.key});

  final List<String?> said;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final words = [
      for (final one in said.nonNulls)
        if (one.isNotEmpty) amidLine(one),
    ];
    if (words.isEmpty) return const SizedBox.shrink();

    return Text(
      '${strings('workforce.ops.list.mostAre')} ${words.join(strings.isArabic ? '، ' : ', ')}',
      style: context.type.bodySmall?.copyWith(color: context.shades.text3),
    );
  }
}
