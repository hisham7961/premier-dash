/// What the reader asked of everybody who works for them, as sentences on one thread that runs out from the reader, and
/// what they said nothing about yet: open ends that a press begins.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/amounts.dart' show CountedDisc;
import '../parts/moments.dart' show momentOf;
import '../parts/who.dart';
import 'memory_words.dart';

String _say(BuildContext context, String key, [Map<String, Object?>? args]) =>
    memorySay(Strings.of(context), 'preferences.$key', args);

/// One wish as it is read: where it holds, whether it goes before the one for every office, and what can be done to it.
typedef Wish = ({
  Json one,
  String text,
  String where,
  bool isFirst,
  PageAct? change,
  PageAct remove,
});

/// How far the thread runs beside the sentences.
const _face = 56.0;

class WishesKept extends StatelessWidget {
  const WishesKept(
    this.wishes, {
    super.key,
    required this.reader,
    required this.room,
    required this.unsaid,
    this.grip,
  });

  final List<Wish> wishes;
  final String reader;

  /// How many are kept, and how many there is room for.
  final (int, int) room;

  /// How many kinds nothing was said of: where there is no wish yet, so many threads end open.
  final int unsaid;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final (kept, most) = room;
        final isFull = kept >= most;
        final says = ProseText(
          isFull
              ? _say(context, 'full', {'most': most})
              : _say(context, 'count', {'n': kept, 'most': most}),
          style: isFull
              ? context.type.titleMedium
              : context.type.bodySmall?.copyWith(color: context.shades.text2),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              spacing: Space.three,
              children: [
                if (Somebody.from({'being': 'human', 'name': reader}) case final who?)
                  WhoFace(who, size: _face),
                Expanded(child: Headline(_say(context, 'keptTo'))),
              ],
            ),
            if (wishes.isEmpty)
              _OnThread(
                isOpen: true,
                isLast: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [
                    Text(_say(context, 'none'), style: context.type.titleLarge),
                    // The sentence has the whole line, and only the places stand beside the corner that is taken out.
                    AboveGrip(
                      grip,
                      child: ExcludeSemantics(
                        child: Wrap(
                          spacing: Space.two,
                          runSpacing: Space.two,
                          children: [
                            for (var n = 0; n < unsaid; n++)
                              CountedDisc(context.hues.orchid.hue, isWhole: false, size: 16),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              )
            else ...[
              for (final (at, wish) in wishes.indexed)
                _OnThread(isLast: at == wishes.length - 1, child: _wish(context, wish)),
              const SizedBox(height: Space.four),
              if (!isFull && most > 0) ...[
                Bullet(
                  value: kept.toDouble(),
                  of: most.toDouble(),
                  color: context.hues.orchid.hue,
                  high: 6,
                ),
                const SizedBox(height: Space.two),
              ],
              if (grip case final cut?) AboveGrip(cut, child: says) else says,
            ],
          ],
        );
      },
    ),
  );

  Widget _wish(BuildContext context, Wish wish) {
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final name = _say(context, 'kinds.${wish.one['kind']}');
    final said = wish.one['said_at'];
    Widget act(PageAct act) => MergeSemantics(
      child: Semantics(
        label: name,
        child: WordLink(act.label, onPressed: () => act.form!(context)),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(name, style: quiet),
        // The words of the reader keep the way of their own script.
        NameText(wish.text, style: context.type.titleLarge),
        ProseText(wish.where, style: quiet),
        if (said != null)
          ProseText(_say(context, 'said', {'when': momentOf(context, said)}), style: quiet),
        if (wish.isFirst) ProseText(_say(context, 'more'), style: quiet),
        Wrap(
          spacing: Space.five,
          children: [if (wish.change case final change?) act(change), act(wish.remove)],
        ),
      ],
    );
  }
}

/// A sentence beside the thread, with its bead where it begins.
class _OnThread extends StatelessWidget {
  const _OnThread({required this.child, this.isLast = false, this.isOpen = false});

  final Widget child;
  final bool isLast;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final hue = context.hues.orchid.hue;
    const bead = 16.0;
    const above = Space.five;

    return Stack(
      children: [
        PositionedDirectional(
          start: _face / 2 - 1,
          top: 0,
          bottom: isLast ? null : 0,
          height: isLast ? above : null,
          width: 2,
          child: ColoredBox(color: hue.withValues(alpha: 0.6)),
        ),
        PositionedDirectional(
          start: (_face - bead) / 2,
          top: above,
          child: CountedDisc(hue, isWhole: !isOpen, size: bead),
        ),
        Padding(
          padding: const EdgeInsetsDirectional.only(start: _face + Space.three, top: above - 2),
          child: child,
        ),
      ],
    );
  }
}

/// What nothing was said about yet, each with what others ask for: a press begins it. Where all was said once, what may
/// be said several times.
class WishesOpen extends StatelessWidget {
  const WishesOpen(this.kinds, {super.key, required this.isUnsaid, required this.onSay, this.grip});

  final List<Object?> kinds;
  final bool isUnsaid;
  final ValueChanged<Object?> onSay;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.orchid,
    grip: grip,
    child: Builder(
      builder: (context) {
        final head = Headline(_say(context, isUnsaid ? 'notSaid' : 'sayMore'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            for (final kind in kinds)
              Semantics(
                button: true,
                child: RowTouch(
                  key: ValueKey('say:$kind'),
                  onTap: () => onSay(kind),
                  child: Row(
                    spacing: Space.three,
                    children: [
                      CountedDisc(context.shades.text, isWhole: false, size: 16),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(_say(context, 'kinds.$kind'), style: context.type.titleMedium),
                            ProseText(
                              _say(context, kind == 'language' ? 'languageHint' : 'hints.$kind'),
                              style: context.type.bodySmall,
                            ),
                          ],
                        ),
                      ),
                      const Icon(Signs.add, size: TypeStep.three),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    ),
  );
}
