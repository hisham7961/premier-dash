/// Whom and what a page is shown for, on one line over it: each choice a pill in its own words.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'more.dart';
import 'page/bento.dart' show Sides;
import 'segments.dart' show Choice;
import 'signs.dart';
import 'tile.dart';

/// One choice: what it is set to, and a press to change it. [label] says what the choice is about, to
/// whoever hears the page or holds a finger on it.
class ScopePick extends StatelessWidget {
  const ScopePick({
    super.key,
    required this.label,
    required this.value,
    required this.onTap,
    this.onClear,
    this.sign,
    this.isBare = false,
  });

  final String label;
  final String value;

  /// Null where there is nothing else to choose.
  final VoidCallback? onTap;

  /// Null where there is nothing to take back.
  final VoidCallback? onClear;
  final IconData? sign;

  /// The icon alone, for what is no choice of whom the page is about.
  final bool isBare;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final clear = onClear;
    final isSet = clear != null;
    final ink = isSet ? shades.onBone : shades.text;

    final words = Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (sign != null) Icon(sign, size: 18, color: isSet ? ink : shades.text2),
        if (!isBare) ...[
          if (sign != null) const SizedBox(width: Space.two),
          Flexible(
            child: Text(
              value,
              style: context.type.labelLarge?.copyWith(
                fontSize: TypeStep.one,
                height: 1.35,
                color: ink,
              ),
            ),
          ),
          if (onTap != null) ...[
            const SizedBox(width: 6),
            Icon(Signs.down, size: 16, color: isSet ? ink : shades.text2),
          ],
        ],
      ],
    );

    return Material(
      color: isSet ? shades.bone : Ground.raised(context),
      borderRadius: BorderRadius.circular(24),
      clipBehavior: Clip.antiAlias,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Flexible(
            child: Semantics(
              container: true,
              button: onTap != null,
              // An icon alone is named by its tooltip, as every other button of that kind is.
              label: isBare
                  ? null
                  : value == label || value.startsWith('$label:')
                  ? value // It shows its own name already: nobody hears it twice.
                  : '$label: $value',
              onTap: onTap,
              child: Tooltip(
                message: label,
                excludeFromSemantics: !isBare,
                child: InkWell(
                  onTap: onTap,
                  excludeFromSemantics: true,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
                    child: ExcludeSemantics(
                      child: Padding(
                        padding: isBare
                            ? const EdgeInsets.all(15)
                            : EdgeInsetsDirectional.fromSTEB(14, 5, isSet ? 4 : 14, 5),
                        child: words,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          if (clear != null)
            IconButton(
              onPressed: clear,
              constraints: const BoxConstraints.tightFor(width: 48, height: 48),
              icon: Icon(Signs.close, size: 16, color: ink),
              tooltip: Strings.of(context)('legal.view.everything'),
            ),
        ],
      ),
    );
  }
}

/// The choices of a page beside each other. Two stand whole, one under the other where they have no room; the line of
/// more runs on under the finger where they are wider than the page; what narrows it now stands first, so that it and
/// its way back are in sight. [notes] say under it what a choice does not. A [Choice] that is on stands first the same
/// way.
class ScopeLine extends StatelessWidget {
  const ScopeLine(this.picks, {super.key, this.notes = const []});

  final List<Widget> picks;
  final List<String> notes;

  @override
  Widget build(BuildContext context) {
    if (picks.isEmpty && notes.isEmpty) return const SizedBox.shrink();
    bool isSet(Widget pick) => switch (pick) {
      ScopePick(:final onClear) => onClear != null,
      Choice(:final isOn) => isOn,
      _ => false,
    };
    // A choice stands as high here as the pick beside it.
    Widget told(Widget pick) => pick is Choice
        ? ChipTheme(
            data: ChipTheme.of(context)
                .copyWith(padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: 14)),
            child: pick,
          )
        : pick;
    final line = [...picks.where(isSet), ...picks.where((pick) => !isSet(pick))];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (picks.isNotEmpty)
          LayoutBuilder(
            // Where a page has two columns there is height for a second line, and a column's edge is no edge of
            // the window: all of them stand in sight. Two of them never need more than a second line.
            builder: (context, room) =>
                picks.length < 3 || MediaQuery.sizeOf(context).width >= Sides.window
                ? Wrap(
                    spacing: 6,
                    runSpacing: 6,
                    children: [
                      for (final pick in line)
                        ConstrainedBox(
                          constraints: BoxConstraints(maxWidth: room.maxWidth),
                          child: told(pick),
                        ),
                    ],
                  )
                : MoreAside(
                    child: SingleChildScrollView(
                      // Another choice brings the line back to its beginning.
                      key: ValueKey(Object.hashAll([for (final pick in picks) isSet(pick)])),
                      scrollDirection: Axis.horizontal,
                      clipBehavior: Clip.none,
                      child: Row(
                        spacing: 6,
                        children: [
                          for (final pick in line)
                            // A long name goes on two lines, and leaves the next choice in sight. What is chosen of
                            // several stands first and whole, however large its letters are.
                            ConstrainedBox(
                              constraints: BoxConstraints(
                                maxWidth: picks.length == 1 || pick is Choice && pick.isOn
                                    ? room.maxWidth
                                    : room.maxWidth * 0.66,
                              ),
                              child: told(pick),
                            ),
                        ],
                      ),
                    ),
                  ),
          ),
        for (final note in notes)
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(6, Space.two, 6, 0),
            child: Text(
              note,
              style: context.type.bodySmall?.copyWith(
                fontSize: TypeStep.zero,
                color: context.shades.text2,
              ),
            ),
          ),
      ],
    );
  }
}

/// One thing that can be chosen, with its name over what is chosen now.
class NamedPick extends StatelessWidget {
  const NamedPick({super.key, required this.label, required this.value, required this.onTap});

  final String label;
  final String value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;

    return Semantics(
      button: onTap != null,
      label: '$label: $value',
      excludeSemantics: true,
      onTap: onTap,
      child: Material(
        color: Ground.raised(context),
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Container(
            constraints: const BoxConstraints(minHeight: 52),
            padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
            child: Row(
              spacing: Space.one,
              children: [
                Expanded(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        label,
                        style: context.type.bodySmall?.copyWith(
                          fontSize: TypeStep.zero,
                          color: shades.text2,
                        ),
                      ),
                      Text(value, style: context.type.labelLarge?.copyWith(fontSize: TypeStep.one)),
                    ],
                  ),
                ),
                if (onTap != null) Icon(Signs.down, size: 16, color: shades.text2),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// All the choices of one piece, every one in sight by its name: two beside each other, and four where there is room.
class NamedPicks extends StatelessWidget {
  const NamedPicks(this.picks, {super.key});

  final List<NamedPick> picks;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final beside = room.maxWidth >= 620 ? 4 : 2;

      return Column(
        spacing: 6,
        children: [
          for (var at = 0; at < picks.length; at += beside)
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 6,
                children: [
                  for (var one = at; one < at + beside; one++)
                    Expanded(child: one < picks.length ? picks[one] : const SizedBox.shrink()),
                ],
              ),
            ),
        ],
      );
    },
  );
}
