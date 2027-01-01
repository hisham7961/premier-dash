/// What lies one press deeper, on the same page: a row that opens in its place, and a list that begins with its first
/// few. Three lines behind a row are no page of their own.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'act.dart';
import 'mark.dart';
import 'page/known.dart' show Unfold;
import 'rows.dart';
import 'signs.dart';

/// A row of a register that holds what is known of it under itself. Pressed, it opens there; what it holds is built
/// only then.
class FoldRow extends StatefulWidget {
  const FoldRow({
    super.key,
    required this.name,
    this.about,
    this.state,
    this.figure,
    this.figureText,
    this.under,
    this.lead,
    this.beneath,
    required this.within,
    this.isOpen = false,
    this.isBeneathKept = true,
    this.isAboutKept = true,
  });

  final String name;
  final String? about;
  final NewsMark? state;
  final Widget? figure;
  final String? figureText;
  final String? under;
  final Widget? lead;

  /// Over the whole line, open or not: a bar.
  final Widget? beneath;

  /// False where what opens says the same as the bar and the figure at length, and takes their place.
  final bool isBeneathKept;

  /// False where what opens says at length what [about] says in short: a form that opens has its answers in its boxes.
  final bool isAboutKept;

  /// What opens under it.
  final WidgetBuilder within;

  /// It stands open from the start, where it is the one the reader came for.
  final bool isOpen;

  @override
  State<FoldRow> createState() => _FoldRowState();
}

class _FoldRowState extends State<FoldRow> {
  late bool _isOpen = widget.isOpen;

  @override
  Widget build(BuildContext context) {
    final isTold = _isOpen && !widget.isBeneathKept;

    return Unfold(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Semantics(
            expanded: _isOpen,
            child: EntryRow(
              name: widget.name,
              about: _isOpen && !widget.isAboutKept ? null : widget.about,
              state: widget.state,
              figure: isTold ? null : widget.figure,
              figureText: isTold ? null : widget.figureText,
              under: widget.under,
              lead: widget.lead,
              beneath: isTold ? null : widget.beneath,
              way: _isOpen ? Signs.up : Signs.down,
              onTap: () => setState(() => _isOpen = !_isOpen),
            ),
          ),
          if (_isOpen)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.four),
              child: FiguresTogether(child: Builder(builder: widget.within)),
            ),
        ],
      ),
    );
  }
}

/// The first few of many, and one press for all of them.
class ShortList extends StatefulWidget {
  const ShortList(this.rows, {super.key, this.first = 5, this.says});

  final List<Widget> rows;

  /// How many stand there. One more than that is shown and not hidden behind a press.
  final int first;

  /// What the press says. All of them with their count, unless it is said otherwise.
  final String? says;

  @override
  State<ShortList> createState() => _ShortListState();
}

class _ShortListState extends State<ShortList> {
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final isLong = widget.rows.length > widget.first + 1;
    final all = _isWhole || !isLong;

    return Unfold(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          ...all ? widget.rows : widget.rows.take(widget.first),
          if (!all)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                widget.says ?? Strings.of(context)('statistics.showAll', {'n': widget.rows.length}),
                onPressed: () => setState(() => _isWhole = true),
              ),
            )
          else if (isLong)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                Strings.of(context)('legal.compliance.showFewer'),
                onPressed: () => setState(() => _isWhole = false),
              ),
            ),
        ],
      ),
    );
  }
}
