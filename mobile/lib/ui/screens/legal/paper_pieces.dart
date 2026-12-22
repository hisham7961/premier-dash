/// What the pages about papers and letters are made of on a handset: whose they are, the page one
/// record opens on, the acts it takes, and the rows, quotes and facts they are drawn with.
library;

import 'dart:async';
import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api_client.dart';
import '../../../data/papers_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

/// Whose papers a page reads and what its reader may do with them, handed on to the pages opened
/// from it.
class Desk {
  const Desk({required this.auth, required this.filters, required this.entity});

  final AuthController auth;
  final FiltersController filters;

  /// The row of `GET /legal/entities` they belong to.
  final Json entity;

  int get entityId => idOf(entity['id']);
  PapersRepository get papers => PapersRepository(auth.api, entityId);

  String entityName(Strings strings) => legalEntityName(strings, entity);

  bool _can(String permission) => auth.user?.can(permission) ?? false;

  /// File papers, write letters, and settle what was read off either.
  bool get mayFile => _can('legal.manage_documents');

  /// Turn something into a duty or a task.
  bool get mayOblige => _can('legal.manage_obligations');

  /// Decide how long a file is kept, and hold it.
  bool get mayKeep => _can('legal.manage_settings');
}

// ─── One record ───

typedef _Read<W> = ({Json? record, W? words, String? reason});

/// The page of one paper or one letter.
///
/// Every act answers with the record as it then stands, and that answer replaces the one on screen:
/// what was open stays open, and nothing is asked for twice.
class RecordPage<W> extends StatefulWidget {
  const RecordPage({
    super.key,
    required this.title,
    required this.load,
    required this.words,
    required this.regions,
    required this.notFound,
    required this.open,
  });

  /// The name of the list it is from. A record's own name does not fit in a bar and heads the page.
  final String title;
  final Future<Json> Function() load;

  /// The names of the things a record is described with.
  final Future<W> Function() words;
  final List<Widget> Function(BuildContext context, Json record, W words) regions;

  /// Said where there is no such record among this entity's.
  final ({String title, String body}) notFound;

  /// The page of another record of this kind, which some acts answer with.
  final Widget Function(int id) open;

  static RecordPageState of(BuildContext context) =>
      context.findAncestorStateOfType<RecordPageState>()!;

  @override
  State<RecordPage<W>> createState() => RecordPageState<W>();
}

class RecordPageState<W> extends State<RecordPage<W>> {
  final _section = GlobalKey<AsyncSectionState<_Read<W>>>();
  Json? _answered;
  W? _words;

  Future<_Read<W>> _ask() async {
    final answered = _answered;
    _answered = null;
    if (answered != null) return (record: answered, words: _words, reason: null);

    try {
      final [record as Json, words as W] = await Future.wait<Object?>([
        widget.load(),
        widget.words(),
      ]);
      _words = words;

      return (record: record, words: words, reason: null);
    } on ApiException catch (cause) {
      // Whose record it is can be said even where the record cannot be shown.
      final withheld = mapOrNull(cause.payload['data']);
      if (cause.status == 404) return (record: null, words: _words, reason: null);
      if (cause.isForbidden && withheld?['reason'] != null && mounted) {
        final strings = Strings.of(context);

        return (
          record: null,
          words: _words,
          reason: inLanguage(strings, withheld!['reason'], withheld['reason_ar']),
        );
      }
      rethrow;
    }
  }

  Future<void> again() async => _section.currentState?.refresh();

  /// Shows what an act answered with, or opens it where it is another record.
  Future<void> take(Json answer) async {
    final here = _section.currentState?.value?.record;

    if (here != null && answer['id'] != here['id']) {
      await openPage<void>(context, widget.open(idOf(answer['id'])));
      if (mounted) await again();

      return;
    }

    _answered = answer;
    await again();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: ScreenTitle(widget.title)),
    body: SectionedPage(
      child: AsyncSection<_Read<W>>(
        key: _section,
        load: _ask,
        rows: 5,
        builder: (context, read) => switch (read) {
          (:final record?, :final words?, reason: _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: widget.regions(context, record, words),
          ),
          _ => Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: read.reason == null
                ? StateBlock(
                    state: LoadState.empty,
                    title: widget.notFound.title,
                    body: widget.notFound.body,
                  )
                : StateBlock(state: LoadState.forbidden, body: read.reason),
          ),
        },
      ),
    ),
  );
}

/// What a record is called and what it is, over everything else on its page.
class RecordHead extends StatelessWidget {
  const RecordHead({super.key, required this.title, this.lines = const [], this.quiet = false});

  final String title;
  final List<String?> lines;

  /// The name is withheld, and this says so instead.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(2, 2, 2, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 3,
        children: [
          Semantics(
            header: true,
            child: Text(
              isolated(title),
              style: theme.textTheme.headlineSmall?.copyWith(
                color: quiet ? PremierColors.of(context).muted : null,
              ),
            ),
          ),
          for (final line in lines.nonNulls) ProseText(line, style: theme.textTheme.bodyMedium),
        ],
      ),
    );
  }
}

/// Something a person can do about a record: at once, or on a sheet that asks first.
class RecordAct {
  /// [work] answers with the record as it then stands, or with null where nothing on the page
  /// changed.
  const RecordAct(this.label, this.work, {this.primary = false, this.quiet = false}) : sheet = null;
  const RecordAct.asking(this.label, this.sheet, {this.primary = false, this.quiet = false})
    : work = null;

  final String label;
  final Future<Json?> Function()? work;
  final Widget Function()? sheet;

  /// The one thing its page is waiting for.
  final bool primary;

  /// Seldom the answer, beside one that usually is.
  final bool quiet;
}

/// The acts that belong together, side by side while there is room, and why one was refused beneath.
class ActRow extends StatefulWidget {
  const ActRow(this.acts, {super.key, this.fill = false});

  final List<RecordAct?> acts;

  /// The first of them is what the page is for, and runs its whole width.
  final bool fill;

  @override
  State<ActRow> createState() => _ActRowState();
}

class _ActRowState extends State<ActRow> with Acts {
  Future<void> _do(RecordAct chosen) async {
    final page = RecordPage.of(context);
    Object? answer;

    if (chosen.work case final work?) {
      if (!await act(() async => answer = await work())) return;
    } else {
      setState(() => refusals = const []);
      answer = await showSheet<Object>(context, chosen.sheet!());
    }

    if (!mounted) return;
    if (answer case final Json record) {
      await page.take(record);
    } else if (answer == true) {
      await page.again();
    }
  }

  @override
  Widget build(BuildContext context) {
    final acts = widget.acts.nonNulls.toList();
    if (acts.isEmpty) return const SizedBox.shrink();

    Widget button(RecordAct one, {bool wide = false}) {
      final size = Size(wide ? double.infinity : 0, wide ? 48 : 44);
      const padding = EdgeInsets.symmetric(horizontal: 16, vertical: 8);
      final words = Text(one.label, textAlign: TextAlign.center);
      final press = busy ? null : () => _do(one);

      return switch (one) {
        RecordAct(primary: true) => FilledButton(
          style: FilledButton.styleFrom(minimumSize: size, padding: padding),
          onPressed: press,
          child: words,
        ),
        RecordAct(quiet: true) => TextButton(
          style: TextButton.styleFrom(
            minimumSize: size,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
          ),
          onPressed: press,
          child: words,
        ),
        _ => OutlinedButton(
          style: OutlinedButton.styleFrom(minimumSize: size, padding: padding),
          onPressed: press,
          child: words,
        ),
      };
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.fill)
          for (final (index, one) in acts.indexed) ...[
            if (index > 0) const SizedBox(height: 8),
            button(one, wide: true),
          ]
        else
          Wrap(spacing: 8, runSpacing: 8, children: [for (final one in acts) button(one)]),
        if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
      ],
    );
  }
}

/// Fetches a file and hands it to the phone's own sheet, to open or to keep. The copy on this phone
/// goes with the session.
Future<Json?> shareFile(BuildContext context, Desk desk, String path, String name) async {
  final box = context.findRenderObject() as RenderBox?;

  try {
    final file = await desk.auth.downloads.fetch(path, filename: name);
    await SharePlus.instance.share(
      ShareParams(
        files: [XFile(file.path)],
        fileNameOverrides: [name],
        sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
      ),
    );
  } on FileSystemException catch (cause) {
    throw ApiException(status: 500, code: 'client', message: cause.message);
  }

  return null;
}

// ─── What a page is drawn with ───

/// A part of a record under its own name: what belongs together in one card.
class Panel extends StatelessWidget {
  const Panel({super.key, required this.title, this.note, this.rows = const [], this.foot});

  final String title;

  /// Said once, over the rows it is about.
  final String? note;

  /// Each under a line of its own.
  final List<Widget> rows;

  /// What can be done about all of it.
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 3,
              children: [
                Semantics(header: true, child: Text(title, style: theme.textTheme.titleMedium)),
                if (note case final words?) ProseText(words, style: theme.textTheme.bodySmall),
              ],
            ),
          ),
          for (final row in rows) ...[const Divider(), row],
          if (foot case final last?) ...[
            const Divider(),
            Padding(padding: const EdgeInsets.fromLTRB(16, 12, 16, 14), child: last),
          ],
        ],
      ),
    );
  }
}

/// The inside of a panel's row.
class PanelRow extends StatelessWidget {
  const PanelRow({super.key, required this.children, this.onTap});

  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final body = Padding(
      padding: EdgeInsetsDirectional.fromSTEB(16, 12, onTap == null ? 16 : 8, 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: children,
            ),
          ),
          if (onTap != null) ...[
            const SizedBox(width: 6),
            Icon(Icons.chevron_right_rounded, size: 20, color: PremierColors.of(context).subtle),
          ],
        ],
      ),
    );

    return onTap == null
        ? body
        : Semantics(
            button: true,
            child: InkWell(onTap: onTap, child: body),
          );
  }
}

/// What a reader looks for once in a while, each part behind a line that says what it comes to, so
/// that most readers need not open it.
class FoldedParts extends StatelessWidget {
  const FoldedParts(this.parts, {super.key});

  final List<({String title, String? said, List<Widget> children})> parts;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (final (index, part) in parts.indexed) ...[
            if (index > 0) const Divider(),
            ExpansionTile(
              // Not a storage key: whatever scrolls inside would read "open" as how far it had
              // scrolled, and fail.
              key: ValueKey(part.title),
              shape: const Border(),
              collapsedShape: const Border(),
              tilePadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 2),
              childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
              expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
              title: Text(part.title, style: theme.textTheme.titleMedium),
              subtitle: part.said == null
                  ? null
                  : ProseText(part.said!, style: theme.textTheme.bodySmall),
              children: part.children,
            ),
          ],
        ],
      ),
    );
  }
}

/// A label and what it says, on one line while both fit on it.
class Fact extends StatelessWidget {
  const Fact(this.label, this.value, {super.key, this.note, this.quiet = false});

  final String label;
  final String value;
  final String? note;

  /// The answer is that nobody recorded one, or that this reader may not see it.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FigureRow(
            start: Text(label, style: theme.textTheme.bodyMedium),
            end: Text(
              value,
              style: theme.textTheme.bodyLarge?.copyWith(
                color: quiet ? PremierColors.of(context).muted : null,
              ),
            ),
          ),
          if (note case final words?) ProseText(words, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}

/// Words out of a paper, set apart from the page's own and in the direction they were written in,
/// with the place they stand at.
class QuoteText extends StatelessWidget {
  const QuoteText(this.quote, {super.key, this.place});

  final String quote;
  final String? place;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Container(
      margin: const EdgeInsets.only(top: 2),
      padding: const EdgeInsetsDirectional.fromSTEB(12, 2, 0, 2),
      decoration: BoxDecoration(
        border: BorderDirectional(
          start: BorderSide(color: colors.muted.withValues(alpha: 0.4), width: 3),
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          Text(
            quote,
            textDirection: directionOf(quote),
            style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
          ),
          if (place case final words?) ProseText(words, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}

/// One thing read off a paper: what it is, what it says, the words it was read from, and what a
/// person can decide about it.
class ReadRow extends StatelessWidget {
  const ReadRow({
    super.key,
    required this.name,
    required this.passage,
    this.value,
    this.quiet = false,
    this.marks = const [],
    this.lines = const [],
    this.acts = const [],
  });

  final String name;

  /// The row that carries `quote` and where it was found.
  final Json passage;
  final String? value;
  final bool quiet;
  final List<Widget> marks;
  final List<String> lines;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final place = placeOf(strings, passage);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(name, style: theme.textTheme.labelLarge),
          end: Wrap(spacing: 6, runSpacing: 4, children: marks),
        ),
        if (value case final said?)
          ProseText(
            said,
            style: theme.textTheme.titleMedium?.copyWith(
              color: quiet ? PremierColors.of(context).muted : null,
            ),
          ),
        if (passage['quote'] case final String quote)
          QuoteText(quote, place: place)
        else if (place != null)
          ProseText(place, style: theme.textTheme.bodySmall),
        for (final line in lines) ProseText(line, style: theme.textTheme.bodySmall),
        if (acts.nonNulls.isNotEmpty)
          Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
      ],
    );
  }
}

/// A count after the word that says what it counts, small enough to share a line.
class Counted extends StatelessWidget {
  const Counted(this.label, this.figure, {super.key, this.tone});

  final String label;
  final String figure;
  final Urgency? tone;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      text: '$label ',
      children: [
        TextSpan(
          text: isolated(figure),
          style: TextStyle(
            color: toneColor(context, tone) ?? PremierColors.of(context).text,
            fontWeight: FontWeight.w700,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    ),
    style: Theme.of(context).textTheme.bodyMedium,
  );
}

/// A few words whose weight says how much they want attention.
class SaidText extends StatelessWidget {
  const SaidText(this.said, {super.key});

  final Said said;

  @override
  Widget build(BuildContext context) => ProseText(
    said.text,
    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
      color: toneColor(context, said.tone),
      fontWeight: said.tone == null ? null : FontWeight.w600,
    ),
  );
}

// ─── Finding one ───

/// A box that asks once its reader has stopped typing.
class SearchField extends StatefulWidget {
  const SearchField({
    super.key,
    required this.label,
    required this.hint,
    required this.value,
    required this.onChanged,
  });

  final String label;
  final String hint;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  State<SearchField> createState() => _SearchFieldState();
}

class _SearchFieldState extends State<SearchField> {
  late final _words = TextEditingController(text: widget.value);
  Timer? _pause;

  @override
  void didUpdateWidget(SearchField old) {
    super.didUpdateWidget(old);
    // Cleared from elsewhere on the page. What is being typed is never replaced.
    if (widget.value.isEmpty && old.value.isNotEmpty) _words.clear();
  }

  @override
  void dispose() {
    _pause?.cancel();
    _words.dispose();
    super.dispose();
  }

  void _tell(String words) {
    _pause?.cancel();
    widget.onChanged(words.trim());
  }

  @override
  Widget build(BuildContext context) => ValueListenableBuilder(
    valueListenable: _words,
    builder: (context, written, _) => TextField(
      controller: _words,
      textInputAction: TextInputAction.search,
      textDirection: written.text.trim().isEmpty ? null : directionOf(written.text),
      onSubmitted: _tell,
      onChanged: (words) {
        _pause?.cancel();
        _pause = Timer(const Duration(milliseconds: 400), () => _tell(words));
      },
      decoration: InputDecoration(
        labelText: widget.label,
        hintText: widget.hint,
        prefixIcon: const Icon(Icons.search_rounded, size: 20),
        suffixIcon: written.text.isEmpty
            ? null
            : IconButton(
                icon: const Icon(Icons.close_rounded, size: 18),
                tooltip: Strings.of(context)('app.clear'),
                onPressed: () {
                  _words.clear();
                  _tell('');
                },
              ),
      ),
    ),
  );
}

/// What a list is narrowed by, each with a way out of it, and the button to the rest.
class NarrowedBy extends StatelessWidget {
  const NarrowedBy({super.key, required this.said, required this.onDrop, required this.onMore});

  /// By name: what the filter is set to, in words.
  final Map<String, String> said;
  final ValueChanged<String> onDrop;
  final VoidCallback onMore;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 8,
    runSpacing: 6,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      OutlinedButton.icon(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(0, 40),
          padding: const EdgeInsets.symmetric(horizontal: 14),
        ),
        onPressed: onMore,
        icon: const Icon(Icons.tune_rounded, size: 18),
        label: Text(Strings.of(context)('filters.title')),
      ),
      for (final MapEntry(key: name, value: words) in said.entries)
        InputChip(
          label: ProseText(words),
          onDeleted: () => onDrop(name),
          deleteButtonTooltipMessage: Strings.of(context)('app.clear'),
        ),
    ],
  );
}

/// The rows a search found, under what they have in common and with the way back to all of them.
class FoundList extends StatelessWidget {
  const FoundList({
    super.key,
    required this.title,
    required this.all,
    required this.onAll,
    required this.child,
  });

  final String title;
  final String all;

  /// Null while all of them are shown.
  final VoidCallback? onAll;
  final Widget child;

  @override
  Widget build(BuildContext context) => Card(
    clipBehavior: Clip.antiAlias,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 52),
          child: Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(16, 6, 6, 6),
            child: Row(
              children: [
                Expanded(
                  child: Semantics(
                    header: true,
                    child: ProseText(title, style: Theme.of(context).textTheme.titleMedium),
                  ),
                ),
                if (onAll != null) TextButton(onPressed: onAll, child: Text(all)),
              ],
            ),
          ),
        ),
        child,
      ],
    ),
  );
}

/// The rows of a list, and the pages after the first on request.
class PagedRows extends StatefulWidget {
  const PagedRows({
    super.key,
    required this.first,
    required this.page,
    required this.row,
    this.notes,
  });

  /// The first page as it was answered: `data` and `meta`.
  final Json first;
  final Future<Json> Function(int page) page;
  final Widget Function(Json row) row;

  /// What has to be said about these rows, given all of them.
  final List<String> Function(List<Json> rows)? notes;

  @override
  State<PagedRows> createState() => _PagedRowsState();
}

class _PagedRowsState extends State<PagedRows> with Acts {
  late List<Json> _rows = rowsOf(widget.first['data']);
  late int _page = _of('current_page');

  int _of(String name) => (mapOf(widget.first['meta'])[name] as num?)?.toInt() ?? 1;

  @override
  void didUpdateWidget(PagedRows old) {
    super.didUpdateWidget(old);
    if (identical(old.first, widget.first)) return;
    _rows = rowsOf(widget.first['data']);
    _page = _of('current_page');
  }

  Future<void> _more() => act(() async {
    final next = await widget.page(_page + 1);
    if (!mounted) return;
    setState(() {
      _page += 1;
      _rows = [..._rows, ...rowsOf(next['data'])];
    });
  });

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final row in _rows) ...[const Divider(), widget.row(row)],
      if (_page < _of('last_page')) ...[
        const Divider(),
        TextButton(
          onPressed: busy ? null : _more,
          style: TextButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          child: Text(Strings.of(context)('app.more')),
        ),
      ],
      if (refusals.isNotEmpty)
        Padding(padding: const EdgeInsets.fromLTRB(16, 4, 16, 14), child: RefusalNote(refusals)),
      if (widget.notes?.call(_rows) case final said? when said.isNotEmpty) ...[
        const Divider(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              for (final note in said)
                ProseText(note, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
        ),
      ],
    ],
  );
}
