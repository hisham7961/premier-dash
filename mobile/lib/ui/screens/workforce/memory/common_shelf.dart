/// What every office may be told, as books lying on the shelf of their kind: whole where they are in use, an outline
/// where they still wait for a yes, hatched along the edge where their last day is over. A press opens one where it lies.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/moments.dart' show dayOf;
import 'common_words.dart';
import 'memory_words.dart';

class CommonShelf extends StatefulWidget {
  const CommonShelf(
    this.books, {
    super.key,
    required this.title,
    required this.acts,
    this.count,
    this.counts,
    this.says,
    this.missed,
    this.isAlone = true,
    this.grip,
  });

  /// Nothing is read beside the shelf.
  final bool isAlone;

  /// Which books lie here.
  final String title;

  /// Records of the server, in the order it gave them.
  final List<Json> books;
  final CommonActs acts;

  /// How many there are of those listed, and the word for them where the title is not that word.
  final int? count;
  final String? counts;

  /// Where none is in use yet: that sentence.
  final String? says;

  /// An answer that did not come, with the press that asks for it again.
  final Widget? missed;
  final Cuts? grip;

  @override
  State<CommonShelf> createState() => _CommonShelfState();
}

class _CommonShelfState extends State<CommonShelf> {
  /// The one that lies open. Until one is pressed, and where nothing is read beside the shelf: what is over and can be written anew, or the only one there is.
  late Object? _open = !widget.isAlone
      ? null
      : (widget.books.where((one) => one['is_over'] == true && mayDo(one, 'correct')).firstOrNull ??
            (widget.books.length == 1 ? widget.books.single : null))?['id'];

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final kinds = [
          ...publicKinds,
          ...{for (final one in widget.books) '${one['kind']}'}.difference({...publicKinds}),
        ];
        final waits = widget.books.any((one) => one['state'] == 'proposed');
        final isMixed = widget.books.any((one) => one['state'] != 'proposed');

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(widget.grip, child: Headline(widget.title)),
            if (widget.says case final says?)
              ProseText(
                says,
                style: widget.books.isEmpty ? context.type.titleLarge : context.type.bodyLarge,
              ),
            if (widget.count != null || (waits && isMixed) || (waits && widget.says != null))
              Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  if (widget.count case final count?)
                    MergeSemantics(
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.two,
                        crossAxisAlignment: CrossAxisAlignment.baseline,
                        textBaseline: TextBaseline.alphabetic,
                        children: [
                          Digits(Decimal.tryParse('$count'), style: FigureSize.lead.style(context)),
                          Flexible(
                            child: Text(widget.counts ?? '', style: context.type.bodyMedium),
                          ),
                        ],
                      ),
                    ),
                  if (waits && (isMixed || widget.says != null)) const _Outlined(),
                ],
              ),
            ?widget.missed,
            for (final kind in kinds)
              if (widget.books.where((one) => '${one['kind']}' == kind).toList() case final books
                  when books.isNotEmpty || widget.books.isEmpty)
                _Shelf(
                  kind,
                  books,
                  acts: widget.acts,
                  open: _open,
                  onOpen: (id) => setState(() => _open = _open == id ? null : id),
                ),
          ],
        );
      },
    ),
  );
}

/// What an outline on the shelf means.
class _Outlined extends StatelessWidget {
  const _Outlined();

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      Container(
        width: 20,
        height: 12,
        decoration: bead(context, null, corner: Corner.mark, edge: context.shades.text, width: 2),
      ),
      Flexible(
        child: Text(
          commonSay(Strings.of(context), 'states.proposed'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ),
    ],
  );
}

HueStep _hueOf(Spectrum hues, String kind) => switch (kind) {
  'law' => hues.violet,
  'concept' => hues.teal,
  'observation' => hues.azure,
  'template' => hues.orchid,
  _ => hues.mute,
};

/// The books of one kind on their board, with its name on the edge of the board.
class _Shelf extends StatelessWidget {
  const _Shelf(
    this.kind,
    this.books, {
    required this.acts,
    required this.open,
    required this.onOpen,
  });

  final String kind;
  final List<Json> books;
  final CommonActs acts;
  final Object? open;
  final ValueChanged<Object?> onOpen;

  @override
  Widget build(BuildContext context) {
    final hue = _hueOf(context.hues, kind);
    final isBare = books.isEmpty;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in books.indexed)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.one),
            child: _Book(
              one,
              key: ValueKey('book:${one['id']}'),
              hue: hue,
              // None quite as long as the one under it, as books lie.
              length: const [1.0, 0.94, 0.97][at % 3],
              isOpen: one['id'] == open,
              acts: acts,
              onPressed: () => onOpen(one['id']),
            ),
          ),
        ColoredBox(color: isBare ? context.shades.line : hue.hue, child: const SizedBox(height: 3)),
        const SizedBox(height: Space.one),
        Text(
          memoryWord(Strings.of(context), 'kind', kind),
          style: context.type.titleSmall?.copyWith(color: isBare ? context.shades.text2 : null),
        ),
      ],
    );
  }
}

class _Book extends StatelessWidget {
  const _Book(
    this.one, {
    super.key,
    required this.hue,
    required this.length,
    required this.isOpen,
    required this.acts,
    required this.onPressed,
  });

  final Json one;
  final HueStep hue;
  final double length;
  final bool isOpen;
  final CommonActs acts;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final (waits, isOver) = (one['state'] == 'proposed', one['is_over'] == true);
    final isOut = !waits && one['state'] != 'approved';
    final (ground, ink) = isOpen
        ? (shades.bone, shades.onBone)
        : waits
        ? (null, shades.text)
        : isOut
        ? (shades.up, shades.text)
        : (hue.hue, hue.on);
    final small = context.type.bodySmall?.copyWith(color: ink);

    return Unfold(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FractionallySizedBox(
            widthFactor: isOpen ? 1 : length,
            alignment: AlignmentDirectional.centerStart,
            child: Semantics(
              button: true,
              expanded: isOpen,
              child: Material(
                type: MaterialType.transparency,
                child: Ink(
                  decoration: bead(context, ground, corner: Corner.mark, edge: hue.hue, width: 2),
                  child: InkWell(
                    onTap: onPressed,
                    borderRadius: BorderRadius.circular(Corner.mark),
                    child: Stack(
                      children: [
                        PositionedDirectional(
                          top: 0,
                          bottom: 0,
                          end: Space.two,
                          width: isOver ? 12 : 3,
                          child: isOver
                              ? Hatched(color: ink, step: 5)
                              : ColoredBox(
                                  color: (waits && !isOpen ? hue.hue : ink).withValues(alpha: 0.4),
                                ),
                        ),
                        Container(
                          constraints: const BoxConstraints(minHeight: 48),
                          alignment: AlignmentDirectional.centerStart,
                          padding: EdgeInsetsDirectional.fromSTEB(
                            Space.three,
                            Space.two,
                            isOver ? Space.six : Space.five,
                            Space.two,
                          ),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              NameText(
                                commonTitle(strings, one),
                                style: context.type.titleMedium?.copyWith(color: ink),
                              ),
                              if (isOver)
                                ProseText(
                                  commonSay(strings, 'over', {
                                    'day': dayOf(context, one['valid_until']),
                                  }),
                                  style: small,
                                ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
          if (isOpen)
            Padding(
              padding: const EdgeInsetsDirectional.fromSTEB(
                Space.three,
                Space.three,
                Space.three,
                Space.four,
              ),
              child: CommonWords(one, acts: acts),
            ),
        ],
      ),
    );
  }
}
