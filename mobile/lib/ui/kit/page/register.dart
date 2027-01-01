/// What a register opens with and ends with.
///
/// A register is a long list of records the server holds and the phone reads a page at a time. It opens with
/// **one line** ([RegisterLine]): how many of how many stand there, and the picks that narrow it — whom, which
/// days, which view, and the rest behind one of them. Nothing else stands between the head of the page and the
/// first record: a reader came for the records.
///
/// It ends with [MoreRows]: the next page in the shape of the rows it will be, what went wrong where it did, and
/// the press that asks again. While the reader is deep inside it, [ToTop] stands under the thumb and takes them
/// back to the first row.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../act.dart';
import '../field.dart';
import '../said.dart';
import '../scope.dart';
import '../sheet.dart';
import '../signs.dart';
import '../tile.dart' show Ground;
import '../touch.dart';

/// The one line a register opens with: what is shown of how many, then the picks that narrow it.
///
/// The count is the server's own total, named in the words of what is counted, so that "1,179" at the top of a
/// screen is never a bare number. [shown] is how many rows have been read so far, so a reader who has pulled
/// four pages knows both where they are and how far it goes.
class RegisterLine extends StatefulWidget {
  const RegisterLine({
    super.key,
    required this.shown,
    required this.total,
    this.counts,
    this.picks = const [],
    this.cautions = const [],
    this.act,
  });

  /// How many rows stand in the sheet below.
  final int shown;

  /// How many the server says there are.
  final int total;

  /// What is counted, in the reader's language and already in the plural of [total]: "1,179 invoices". Null
  /// while the first page is still on its way: a register that has not been answered yet knows of no records,
  /// and "no records" is not what a reader waiting for them should be told.
  final String? counts;

  /// Whom and what the register is shown for. The last of them opens the rest.
  final List<Widget> picks;

  /// What has to be known before the rows are read: the server's own sentence about what this register leaves
  /// out, how old it is, what it may not show. One line, however many there are.
  final List<Caution> cautions;

  /// The one press that belongs to these rows. It stands beside the cautions where there are any, and without them by
  /// itself.
  final Widget? act;

  @override
  State<RegisterLine> createState() => _RegisterLineState();
}

class _RegisterLineState extends State<RegisterLine> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final RegisterLine(:shown, :total, :counts, :picks, :cautions, :act) = widget;
    final said = counts == null
        ? null
        : shown >= total
        ? counts
        : strings('list.shownOf', {'shown': '$shown', 'total': counts});
    // What forbids to rely on the rows is said over them, and what can be put right keeps its button. Everything
    // else that is to be known stands behind one word at the end of the count.
    final isOver = act != null || cautions.any((one) => one.isGrave);
    final small = context.type.bodySmall?.copyWith(
      fontSize: TypeStep.zero,
      color: context.shades.text3,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isOver && cautions.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            // In a piece it is a line of that piece, and begins where the picks and the rows do.
            child: StateLine(cautions, act: act, isInPiece: Ground.isUnder(context)),
          )
        else if (act != null)
          // With nothing to be known beside it the press stands all the same: also while the rows are awaited.
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: IntrinsicWidth(child: act),
            ),
          ),
        if (picks.isNotEmpty) ScopeLine(picks),
        if (said == null && (isOver || cautions.isEmpty))
          const SizedBox(height: Space.two)
        else
          Padding(
            // Within a piece the count begins where its name and its rows do.
            padding: EdgeInsets.symmetric(horizontal: Ground.isUnder(context) ? 0 : 6)
                .copyWith(top: picks.isEmpty ? 0 : Space.one, bottom: Space.one),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 32),
              child: Row(
                children: [
                  if (said case final sentence?)
                    Flexible(
                      child: Semantics(
                        liveRegion: true,
                        child: Text(
                          // "4 of 545 movements", and never 4 at the end of one line with "of" at the start of
                          // the next, or 545 parted from what it counts.
                          Strings.bound(sentence),
                          style: small,
                        ),
                      ),
                    ),
                  if (!isOver && cautions.isNotEmpty) ...[
                    if (said != null) const SizedBox(width: Space.three),
                    Expanded(child: _toKnow(context, cautions, small, isAlone: said == null)),
                  ],
                ],
              ),
            ),
          ),
        if (_isOpen && !isOver && cautions.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: Space.two),
            child: StateLine(cautions, inFull: true, isInPiece: Ground.isUnder(context)),
          ),
      ],
    );
  }

  /// The few words behind which stands what has to be known of the rows, at the end of the count, or at the beginning of
  /// the line where no count stands in it. Whoever hears the page is told all of it.
  Widget _toKnow(
    BuildContext context,
    List<Caution> cautions,
    TextStyle? small, {
    required bool isAlone,
  }) => Align(
    alignment: isAlone ? AlignmentDirectional.centerStart : AlignmentDirectional.centerEnd,
    child: Semantics(
      button: true,
      expanded: _isOpen,
      label: cautions.map((one) => ['${one.title}.', one.body, ...one.points].join(' ')).join(' '),
      excludeSemantics: true,
      onTap: () => setState(() => _isOpen = !_isOpen),
      child: InkWell(
        onTap: () => setState(() => _isOpen = !_isOpen),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            spacing: 6,
            children: [
              Icon(
                cautions.first.sign ?? cautions.first.news.sign,
                size: 15,
                color: cautions.first.news.of(context.shades),
              ),
              Flexible(
                child: Text(
                  // Each by its short name, and whole: on a second line rather than cut.
                  cautions.map((one) => one.title).toSet().join(' · '),
                  style: small?.copyWith(color: context.shades.text2),
                ),
              ),
              Icon(_isOpen ? Signs.up : Signs.down, size: 14, color: context.shades.text3),
            ],
          ),
        ),
      ),
    ),
  );
}

/// Searching a register from its one line.
///
/// The pick says what is being looked for, or offers to look; the field itself is in a sheet with the keyboard
/// already up. A field standing on the page costs a row of a phone's screen for every reader, and most of them
/// are not typing; the term, once set, is in sight on the line with the press that takes it back, which a field
/// scrolled off the top of a list is not.
class FindPick extends StatelessWidget {
  const FindPick({super.key, required this.term, required this.says, required this.onFind});

  /// What is being looked for now. Empty where nothing is.
  final String term;

  /// What can be looked for, which names the pick and is the hint of its field.
  final String says;

  /// The term, or the empty string where the reader took it back.
  final ValueChanged<String> onFind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ScopePick(
      label: says,
      value: term.isEmpty ? strings('app.search') : term,
      sign: Signs.search,
      onClear: term.isEmpty ? null : () => onFind(''),
      onTap: () => openSheet<void>(
        context,
        // What can be looked for stands in the field.
        title: strings('app.search'),
        fits: true,
        builder: (_) => _FindSheet(says: says, onFind: onFind),
      ),
    );
  }
}

/// The field of a search in its sheet, sent by the keyboard or by the press under it.
class _FindSheet extends StatefulWidget {
  const _FindSheet({required this.says, required this.onFind});

  final String says;
  final ValueChanged<String> onFind;

  @override
  State<_FindSheet> createState() => _FindSheetState();
}

class _FindSheetState extends State<_FindSheet> {
  final _written = TextEditingController();

  @override
  void dispose() {
    _written.dispose();
    super.dispose();
  }

  void _find() {
    final words = _written.text.trim();
    Navigator.of(context).pop();
    widget.onFind(words);
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: Space.three),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: Space.three,
      children: [
        FindField(
          says: widget.says,
          controller: _written,
          autofocus: true,
          onSubmitted: (_) => _find(),
        ),
        FilledButton(onPressed: _find, child: Text(Strings.of(context)('app.search'))),
      ],
    ),
  );
}

/// The last row of a register: the press that brings the next rows, for whoever does not scroll to them; the next page on
/// its way, drawn as the rows it will be; what went wrong, with the press that asks again; or nothing, where that was the end.
class MoreRows extends StatelessWidget {
  const MoreRows({
    super.key,
    required this.isReading,
    this.says,
    this.onAgain,
    this.onMore,
    this.isEnd = false,
  });

  /// The next page is on its way.
  final bool isReading;

  /// Why the next page did not come. Null where nothing went wrong.
  final String? says;

  /// Null where asking again would not help: a page this reader may not read.
  final VoidCallback? onAgain;

  /// Brings the next page at once. It comes by itself as the reader nears the last row, and whoever hears the page or goes
  /// through it by keys has nothing to near.
  final VoidCallback? onMore;

  /// Every row there is stands above.
  final bool isEnd;

  @override
  Widget build(BuildContext context) {
    if (says case final sentence?) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.three),
        child: Column(
          children: [
            Text(
              sentence,
              textAlign: TextAlign.center,
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
            if (onAgain != null)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Again(Strings.of(context)('app.retry'), onPressed: onAgain),
              ),
          ],
        ),
      );
    }

    if (isReading) {
      // In the shape of what comes, and still: a register reads its next page while the reader is looking at
      // the rows above it, and a turning wheel at the foot of a list is the one thing that moves on the screen.
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: Space.two),
        child: Column(
          children: [
            Shape(height: 34),
            SizedBox(height: Space.three),
            Shape(height: 34),
          ],
        ),
      );
    }

    if (onMore != null && !isEnd) {
      return Align(
        alignment: AlignmentDirectional.centerStart,
        child: WordLink(Strings.of(context)('app.more'), onPressed: onMore),
      );
    }

    return SizedBox(height: isEnd ? Space.two : 0);
  }
}

/// Back to the first row. It comes up once the reader is well inside a long register and goes again at the top,
/// so that a short list never carries it.
class ToTop extends StatelessWidget {
  const ToTop({super.key, required this.isShown, required this.onPressed});

  final bool isShown;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final still = MediaQuery.disableAnimationsOf(context);

    return IgnorePointer(
      ignoring: !isShown,
      child: AnimatedSlide(
        offset: isShown ? Offset.zero : const Offset(0, 0.6),
        duration: still ? Duration.zero : Time.quick,
        curve: spring,
        child: AnimatedOpacity(
          opacity: isShown ? 1 : 0,
          duration: still ? Duration.zero : Time.quick,
          child: RoundAct(
            Signs.up,
            says: Strings.of(context)('list.toTop'),
            onPressed: () {
              Feel.choose();
              onPressed();
            },
          ),
        ),
      ),
    );
  }
}
