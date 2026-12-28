/// Whom and what a page is shown for, on one line over it: each choice a pill in its own words.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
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
      color: isSet
          ? shades.bone
          : Ground.isUnder(context)
          ? shades.up
          : shades.tile,
      borderRadius: BorderRadius.circular(22),
      clipBehavior: Clip.antiAlias,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Flexible(
            child: Semantics(
              container: true,
              button: onTap != null,
              // An icon alone is named by its tooltip, as every other button of that kind is.
              label: isBare ? null : '$label: $value',
              onTap: onTap,
              child: Tooltip(
                message: label,
                excludeFromSemantics: !isBare,
                child: InkWell(
                  onTap: onTap,
                  excludeFromSemantics: true,
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 44, minWidth: 44),
                    child: ExcludeSemantics(
                      child: Padding(
                        padding: isBare
                            ? const EdgeInsets.all(13)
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
              constraints: const BoxConstraints.tightFor(width: 40, height: 44),
              icon: Icon(Signs.close, size: 16, color: ink),
              tooltip: Strings.of(context)('legal.view.everything'),
            ),
        ],
      ),
    );
  }
}

/// The choices of a page beside each other. The line runs on under the finger where they are wider than
/// the page; [notes] say under it what a choice does not.
class ScopeLine extends StatelessWidget {
  const ScopeLine(this.picks, {super.key, this.notes = const []});

  final List<Widget> picks;
  final List<String> notes;

  @override
  Widget build(BuildContext context) {
    if (picks.isEmpty && notes.isEmpty) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (picks.isNotEmpty)
          LayoutBuilder(
            builder: (context, room) => SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              clipBehavior: Clip.none,
              child: Row(
                spacing: 6,
                children: [
                  for (final pick in picks)
                    // A long name goes on two lines, and leaves the next choice in sight.
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: picks.length == 1 ? room.maxWidth : room.maxWidth * 0.66,
                      ),
                      child: pick,
                    ),
                ],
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
