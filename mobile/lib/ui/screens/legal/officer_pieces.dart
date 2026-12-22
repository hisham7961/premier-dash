/// What the pages about the legal officer share: the mark on a record it had a hand in, a record it
/// names, and a list that opens on the one row a link was about.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'paper_pieces.dart';
import 'searched_list.dart' show FoundList;

/// That the legal officer made a record, or moved it on: when, what it was doing, and the run it was
/// in. What it makes is a draft or a suggestion, so how the record stood when it left it is said too.
class OfficerMark extends StatelessWidget {
  const OfficerMark(this.trace, {super.key, required this.link});

  /// `from_the_officer` on a record: null for one it had no part in, and then nothing is drawn.
  final Object? trace;

  /// Opens an address on this phone, or null where the reader may not.
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final mark = mapOrNull(trace);
    if (mark == null) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final part = mapOf(mark['part'])['code'] == 'moved' ? 'moved' : 'made';
    final open = link('${mapOf(mark['run'])['to']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        ProseText(
          strings('legal.officer.mark.$part', {
            'date': isolated(formatsOf(context).date(mark['at'] as String?)),
            'step': named(saidOf(strings, mark['because'])),
          }),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        if (saidOf(strings, mark['stands_as']) case final state?) StatusChip(state),
        if (open != null) LinkText(strings('legal.officer.mark.run'), onTap: open),
      ],
    );
  }
}

/// The rows of a list under their name, or the one of them a link was about, alone until the reader
/// asks for the others.
class LedList extends StatefulWidget {
  const LedList({
    super.key,
    required this.title,
    required this.rows,
    required this.row,
    this.note,
    this.foot = const [],
    this.followed,
  });

  final String title;
  final String? note;
  final List<Json> rows;
  final Widget Function(Json row) row;

  /// What the list leaves out, a line for each.
  final List<String> foot;

  /// The number of the row a link named.
  final int? followed;

  @override
  State<LedList> createState() => _LedListState();
}

class _LedListState extends State<LedList> {
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = _all || widget.followed == null
        ? null
        : widget.rows.where((row) => row['id'] == widget.followed).firstOrNull;

    if (one != null) {
      return FoundList(
        title: widget.title,
        all: strings('legal.inbox.showAll'),
        onAll: () => setState(() => _all = true),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [const Divider(), widget.row(one)],
        ),
      );
    }

    return Panel(
      title: widget.title,
      note: widget.note,
      rows: [for (final row in widget.rows) widget.row(row)],
      foot: widget.foot.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                for (final line in widget.foot)
                  ProseText(line, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
    );
  }
}

/// One thing the officer does by itself, or that always takes a person: what it is and what it comes
/// to, with anything else there is to say about it here.
class OperationLine extends StatelessWidget {
  const OperationLine(
    this.operation, {
    super.key,
    this.state,
    this.note,
    this.signal = Signal.none,
  });

  /// A row of the one list the server holds.
  final Json operation;
  final String? state;
  final String? note;
  final Signal signal;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Text(
            inLanguage(strings, operation['label'], operation['label_ar']) ?? '',
            style: text.titleMedium,
          ),
          if (inLanguage(strings, operation['about'], operation['about_ar']) case final about?)
            ProseText(about, style: text.bodyMedium),
          if (note case final words?) ProseText(words, style: text.bodySmall),
          if (state case final words?)
            Align(alignment: AlignmentDirectional.centerStart, child: StateChip(words, signal)),
        ],
      ),
    );
  }
}

/// What a page says before anybody relies on it.
class FootNote extends StatelessWidget {
  const FootNote(this.words, {super.key});

  final String? words;

  @override
  Widget build(BuildContext context) => words == null
      ? const SizedBox.shrink()
      : ProseText(words!, style: Theme.of(context).textTheme.bodySmall);
}
