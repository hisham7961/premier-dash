/// A list a reader finds something in: the figures that open part of it, the search, the filters it
/// is narrowed by, and its rows, page after page.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

/// Two answers a page cannot be drawn without, asked for at once.
Future<(A, B)> bothOf<A, B>(Future<A> first, Future<B> second) async {
  final [a as A, b as B] = await Future.wait<Object?>([first, second]);

  return (a, b);
}

/// What a list leaves out and has to say so: rows nobody searched, rows with no words to look
/// through, and rows of a company since lost.
/// [named] is where its words are, `legal.document` or `legal.letter`.
List<String> leftOut(Strings strings, String named, Json meta) => [
  for (final (count, words) in [
    ((meta['not_searched_count'] as num?)?.toInt() ?? 0, 'notSearched'),
    ((meta['without_words_count'] as num?)?.toInt() ?? 0, 'withoutWords'),
    ((meta['withheld_count'] as num?)?.toInt() ?? 0, 'withheldCount'),
  ])
    if (count > 0) strings.plural('$named.$words', count),
];

/// Scrolls to a list once it has been drawn: the one a figure opens starts further down the page
/// than the figure.
void bringIntoView(GlobalKey key) => WidgetsBinding.instance.addPostFrameCallback((_) {
  final list = key.currentContext;
  if (list == null || !list.mounted) return;
  Scrollable.ensureVisible(
    list,
    duration: MediaQuery.disableAnimationsOf(list)
        ? Duration.zero
        : const Duration(milliseconds: 220),
  );
});

/// A figure over the list, and the view it opens.
typedef ViewCount = ({String view, Object? count, Urgency? tone});

/// How many a view holds, or none.
int countIn(Object? count) => (count as num?)?.toInt() ?? 0;

/// The parts of a list on the piece that leads it, all of them in sight, each with its count: a press shows
/// exactly the rows it counted. One that holds nothing leads nowhere and is not offered.
class ViewPresses extends StatelessWidget {
  const ViewPresses(this.views, {super.key, required this.named, required this.onShow});

  final List<ViewCount> views;
  final String Function(String view) named;
  final ValueChanged<String> onShow;

  @override
  Widget build(BuildContext context) {
    final holding = views.where((one) => countIn(one.count) > 0).toList();
    if (holding.isEmpty) return const SizedBox.shrink();

    return Wrap(
      spacing: Space.two,
      runSpacing: Space.two,
      children: [
        for (final one in holding)
          Semantics(
            button: true,
            child: Material(
              color: Ground.raised(context),
              borderRadius: BorderRadius.circular(Corner.pill),
              clipBehavior: Clip.antiAlias,
              child: InkWell(
                onTap: () => onShow(one.view),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(
                      horizontal: Space.four,
                      vertical: Space.two,
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.two,
                      children: [
                        if (one.tone case final tone?)
                          HueMark((hues) => tone == Urgency.danger ? hues.coral : hues.amber),
                        Flexible(child: Text(named(one.view), style: context.type.bodyMedium)),
                        Text(
                          formatsOf(context).count(countIn(one.count)),
                          style: context.type.titleSmall,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }
}

class SearchedList extends StatefulWidget {
  const SearchedList({
    super.key,
    required this.named,
    required this.first,
    required this.ask,
    required this.views,
    required this.viewName,
    required this.lead,
    required this.filters,
    required this.said,
    required this.row,
    required this.notes,
    this.together = const {},
    this.parts = const [],
  });

  /// Where its words are: `legal.document` or `legal.letter`.
  final String named;

  /// The first page of all of it, as it was answered.
  final Json first;
  final Future<Json> Function(Map<String, String> filters, int page) ask;

  /// What each figure asks for, by the name of its view. The server counts the same rows.
  final Map<String, Map<String, String>> views;
  final String Function(String view) viewName;

  /// Over the register: what the server says of all of it. A figure there shows its own rows.
  final List<Widget> Function(BuildContext context, ValueChanged<String> show) lead;

  /// Its parts with their counts, in the head of the register, where the piece that leads has no room for them.
  final List<ViewCount> parts;

  /// What it can be narrowed by besides words, as a sheet asks for it.
  final List<FormAsk> filters;

  /// What one filter is set to, in words. Null for one that is never named on its own.
  final String? Function(String name, String value) said;

  /// The filter that has to go when another one does.
  final Map<String, String> together;

  /// One row, among all that stand there: what every one of them agrees on is left to [notes].
  final Widget Function(Json row, List<Json> among) row;
  final List<String> Function(Json meta, List<Json> rows) notes;

  @override
  State<SearchedList> createState() => _SearchedListState();
}

class _SearchedListState extends State<SearchedList> {
  final _list = GlobalKey();
  Map<String, String> _filters = const {};

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  void _show(String view) {
    _narrow(widget.views[view]!);
    bringIntoView(_list);
  }

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        // The kind and whom it is from are what a paper is looked for by. The rest opens, and stands open once chosen.
        mayWait: {for (final ask in widget.filters.skip(3)) ask.name},
        waitsUnder: strings('legal.frame.moreFilters'),
        send: (answers) async => answers,
        asks: (_) => widget.filters,
      ),
    );
    if (answers != null && mounted) {
      _narrow({
        // What is looked for stands in a pick of its own, and the sheet does not take it away.
        'q': _filters['q'] ?? '',
        for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}',
      });
    }
  }

  /// What the list is narrowed by, in words, beyond what its title says already.
  Map<String, String> _said(String? view) => {
    for (final MapEntry(key: name, :value) in _filters.entries)
      if (widget.views[view]?.containsKey(name) != true) name: ?widget.said(name, value),
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final view = viewOf(widget.views, _filters);
    final picks = [
      FindPick(
        term: _filters['q'] ?? '',
        says: strings('${widget.named}.searchHint'),
        onFind: (words) => _narrow({..._filters, 'q': words}),
      ),
      for (final MapEntry(key: name, value: words) in _said(view).entries)
        ScopePick(
          label: words,
          value: words,
          onTap: _more,
          onClear: () => _narrow({..._filters, name: '', ?widget.together[name]: ''}),
        ),
      ScopePick(
        label: strings('filters.title'),
        value: strings('filters.title'),
        sign: Signs.tune,
        onTap: _more,
      ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...widget.lead(context, _show),
        RowPanel(
          key: _list,
          title: view != null
              ? widget.viewName(view)
              : strings('${widget.named}.${_filters.isEmpty ? 'all' : 'found'}'),
          beside: _filters.isEmpty
              ? null
              : WordLink(strings('${widget.named}.showAll'), onPressed: () => _narrow(const {})),
          children: [
            const SizedBox(height: Space.three),
            if (widget.parts.any((one) => countIn(one.count) > 0)) ...[
              ViewPresses(widget.parts, named: widget.viewName, onShow: _show),
              const SizedBox(height: Space.three),
            ],
            // The choices stand whatever becomes of the rows: whoever narrowed them to nothing widens them here.
            ScopeLine(picks),
            AsyncSection<Json>(
              key: ValueKey(_filters.toString()),
              initial: _filters.isEmpty ? widget.first : null,
              load: () => widget.ask(_filters, 1),
              rows: 4,
              builder: (context, answer) => PagedRows(
                first: answer,
                page: (page) => widget.ask(_filters, page),
                line: (rows) => RegisterLine(
                  shown: rows.length,
                  total: countIn(mapOf(answer['meta'])['total']),
                  counts: rows.isEmpty
                      ? null
                      : strings.plural('list.count', countIn(mapOf(answer['meta'])['total'])),
                ),
                row: (_) => const SizedBox.shrink(),
                together: (rows) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final row in rows) widget.row(row, rows)],
                ),
                notes: (rows) => widget.notes(mapOf(answer['meta']), rows),
                empty: Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.four),
                  child: StateBlock(
                    state: LoadState.empty,
                    title: strings('${widget.named}.noMatchTitle'),
                    body: strings('${widget.named}.noMatchBody'),
                  ),
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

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
  static const _pill = OutlineInputBorder(
    borderRadius: BorderRadius.all(Radius.circular(Corner.pill)),
    borderSide: BorderSide.none,
  );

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
        // What can be looked for stands in the pill, and what may be written there beneath it.
        hintText: widget.label,
        helperText: widget.hint.isEmpty ? null : widget.hint,
        prefixIcon: const Icon(Signs.search, size: 20),
        fillColor: Ground.raised(context),
        border: _pill,
        enabledBorder: _pill,
        focusedBorder: _pill.copyWith(
          borderSide: BorderSide(color: context.shades.signalInk, width: 2),
        ),
        contentPadding: const EdgeInsets.symmetric(vertical: Space.three, horizontal: Space.four),
        suffixIcon: written.text.isEmpty
            ? null
            : IconButton(
                icon: const Icon(Signs.close, size: 18),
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
    spacing: Space.two,
    runSpacing: Space.one,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      // Once something is chosen the choices say what the button is for, and take the room of its word.
      if (said.isEmpty)
        OutlinedButton.icon(
          onPressed: onMore,
          icon: const Icon(Signs.tune, size: 18),
          label: Text(Strings.of(context)('filters.title')),
        )
      else
        RoundAct(Signs.tune, says: Strings.of(context)('filters.title'), onPressed: onMore),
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

/// A list with nothing to search it by: its title, its rows page after page, and what it means that
/// there are none.
class PagedList extends StatelessWidget {
  const PagedList({
    super.key,
    required this.title,
    required this.first,
    required this.page,
    required this.row,
    required this.none,
    this.notes = const [],
  });

  final String title;

  /// The first page as it was answered: `data` and `meta`.
  final Json first;
  final Future<Json> Function(int page) page;
  final Widget Function(Json row) row;
  final String none;

  /// What has to be said under its rows.
  final List<String> notes;

  @override
  Widget build(BuildContext context) => FoundList(
    title: title,
    all: '',
    onAll: null,
    child: PagedRows(
      first: first,
      page: page,
      row: row,
      notes: (_) => notes,
      empty: ProseText(none, style: Theme.of(context).textTheme.bodyMedium),
    ),
  );
}

/// What a list that opens narrowed opens with, and how the rest is asked for. The web says the same in the
/// same words: such a list never says that there is nothing while its own opening hides something.
class Opening {
  /// It opens on [value] of its own filter [name], or on none where the server narrows it by itself. The
  /// rest comes with [all] of that filter, or without it.
  const Opening(this.name, {this.value, this.all, required this.said}) : whole = null, lead = null;

  /// What it opens with stands beside the list, as a tab does.
  const Opening.beside({required this.said, required this.whole, required this.lead})
    : name = '',
      value = null,
      all = null;

  /// What it opens with, as its own filter calls it.
  final String said;
  final String name;
  final String? value;
  final String? all;
  final Future<Json> Function(Map<String, String> filters)? whole;
  final VoidCallback? lead;

  bool stands(Map<String, String> filters) => whole != null || filters[name] == value;

  Map<String, String> widened(Map<String, String> filters) => {...filters}
    ..remove(name)
    ..addAll({name: ?all});
}

/// An answer that says in `meta.hidden` how many there are without what the list opens with, where it
/// found nothing. Where that cannot be asked the list has failed, and does not say that there is nothing.
Future<Json> withWhatIsHidden(Json answer, Future<Json> Function() whole) async {
  if (rowsOf(answer['data']).isNotEmpty) return answer;
  final all = await whole();
  final rows = rowsOf(all['data']);
  final total = mapOf(all['meta'])['total'];

  return {
    ...answer,
    'meta': {
      ...mapOf(answer['meta']),
      'hidden': rows.isNotEmpty && total is num ? total.toInt() : rows.length,
    },
  };
}

/// How many the opening of a list hides, or none.
int hiddenIn(Json answer) => (mapOf(answer['meta'])['hidden'] as num?)?.toInt() ?? 0;

/// A list that opens narrowed found nothing, and its opening hides something: how many, and the way there.
class HiddenByOpening extends StatelessWidget {
  const HiddenByOpening(this.hidden, {super.key, required this.opensWith, required this.onAll});

  final int hidden;
  final String opensWith;
  final VoidCallback onAll;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    final said = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 6,
      children: [
        ProseText(
          strings.plural('legal.view.hidden', hidden, {'opens': opensWith}),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        WordLink(strings('legal.view.showHidden'), onPressed: onAll),
      ],
    );

    // A piece of its own where it stands on the page: no sentence lies on the bare ground between two others.
    return Ground.isUnder(context)
        ? Padding(padding: const EdgeInsets.fromLTRB(18, Space.two, 18, 18), child: said)
        : Tile(child: said);
  }
}

/// A register as one piece: its name with its count, the round button that narrows it beside them, what it is narrowed by
/// under them, the rows, and at the foot the ways on. It is what `frame` of [PagedRows] draws.
class RegisterTile extends StatelessWidget {
  const RegisterTile({
    super.key,
    required this.counts,
    required this.shown,
    required this.total,
    required this.onNarrow,
    required this.list,
    this.picks = const [],
    this.foot,
  });

  /// "Duties: 22", in the words of [total].
  final String counts;
  final int shown;
  final int total;
  final VoidCallback onNarrow;
  final Widget list;
  final List<Widget> picks;
  final Widget? foot;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: shown >= total
          ? counts
          : strings('list.shownOf', {'shown': '$shown', 'total': counts}),
      beside: RoundAct(Signs.tune, says: strings('filters.title'), onPressed: onNarrow),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (picks.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: picks,
              ),
            ),
          list,
          if (foot case final foot?)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: foot,
            ),
        ],
      ),
    );
  }
}

/// The panel rows stand in that bring their own room with them: one ground, its corners kept by the first and the last.
class RowGround extends StatelessWidget {
  const RowGround(this.children, {super.key});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Ground(
    child: Container(
      decoration: BoxDecoration(
        color: context.shades.tile,
        borderRadius: BorderRadius.circular(Corner.tile),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: children),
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
    this.head,
    this.together,
    this.notes,
    this.empty,
    this.line,
    this.frame,
    this.isOnePiece = false,
  });

  /// The first page as it was answered: `data` and `meta`.
  final Json first;
  final Future<Json> Function(int page) page;
  final Widget Function(Json row) row;

  /// What stands over the rows and is about those that are here, given all of them.
  final Widget Function(List<Json> rows)? head;

  /// Draws all that are here at once, where they are read side by side or under headings. Null from it
  /// means one after another.
  final Widget? Function(List<Json> rows)? together;

  /// What has to be said about these rows, given all of them. An answer with no rows needs it the
  /// most: finding nothing among papers nobody could look through is not finding that it is in none.
  final List<String> Function(List<Json> rows)? notes;

  /// In place of the rows, where there are none. Null where whoever holds this list has said so.
  final Widget? empty;

  /// The one line a register opens with, over every state of it, given the rows that stand there now. A
  /// register that is given one draws its rows in a sheet of its own and ends with [MoreRows]; one that
  /// is not is still inside the card of the page that has not been rebuilt, and keeps the press.
  final Widget Function(List<Json> rows)? line;

  /// In place of [line]: the piece that holds the register, with its name, its count and what narrows it at the head and
  /// the ways on at the foot. It is given the rows that stand there now, and the list itself to put between the two.
  final Widget Function(List<Json> rows, Widget list)? frame;

  /// [line] stands at the head of the panel its rows are in, and [empty] in the same panel: nothing of the register lies
  /// on the ground of the page.
  final bool isOnePiece;

  @override
  State<PagedRows> createState() => PagedRowsState();
}

class PagedRowsState extends State<PagedRows> with Acts {
  late List<Json> _rows = rowsOf(widget.first['data']);
  late int _page = _of('current_page');

  /// The enclosing page's own scroll. A register inside a page does not scroll by itself, so the page is
  /// what says when the reader has come down to the last row.
  ScrollPosition? _scroll;

  /// Whether somebody has gone on past the first page, or is on the way. What reads the list again of
  /// its own accord leaves it alone then: it would take these rows away.
  bool get isReadOn => busy || _page > _of('current_page');

  int _of(String name) => (mapOf(widget.first['meta'])[name] as num?)?.toInt() ?? 1;

  bool get _hasMore => _page < _of('last_page');

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (widget.line == null && widget.frame == null) return;
    final position = Scrollable.maybeOf(context)?.position;
    if (identical(position, _scroll)) return;
    _scroll?.removeListener(_onScroll);
    _scroll = position;
    _scroll?.addListener(_onScroll);
  }

  @override
  void dispose() {
    _scroll?.removeListener(_onScroll);
    super.dispose();
  }

  /// In a window so tall that the whole page stands in it there is nothing to scroll, and the next rows would never
  /// come: there they come by themselves, until the window is full.
  void _fill() => WidgetsBinding.instance.addPostFrameCallback((_) {
    final at = _scroll;
    if (!mounted || at == null || !at.hasContentDimensions || at.maxScrollExtent > 0) return;
    if (busy || refused != null || !_hasMore) return;
    _more();
  });

  /// The next page comes while the reader is looking at the rows above it, rather than when they find a
  /// button at the foot. A reader who has not moved has not reached the end of anything, so nothing is
  /// asked for before they do. The press at the foot brings it as well, for whoever does not scroll.
  void _onScroll() {
    final at = _scroll;
    if (at == null || !at.hasPixels || at.pixels <= 0) return;
    if (at.extentAfter > 400 || busy || refused != null || !_hasMore) return;
    _more();
  }

  @override
  void didUpdateWidget(PagedRows oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (identical(oldWidget.first, widget.first)) return;
    _rows = rowsOf(widget.first['data']);
    _page = _of('current_page');
  }

  Future<void> _more() => act(() async {
    final first = widget.first;
    final next = await widget.page(_page + 1);
    // The list was read again meanwhile: these rows follow on one that is no longer here.
    if (!mounted || !identical(first, widget.first)) return;
    setState(() {
      _page += 1;
      _rows = [..._rows, ...rowsOf(next['data'])];
    });
  });

  /// The last row of a register: the press that brings the next page, that page in the shape of the rows it
  /// will be, what went wrong with the press that asks again, or the end. Nothing is gained by asking again
  /// for a page this account may not read.
  Widget _tail(BuildContext context) {
    final failure = refused;

    return MoreRows(
      isReading: busy && _rows.isNotEmpty,
      isEnd: !_hasMore,
      says: failure == null
          ? null
          : Strings.of(context)(
              failure.isForbidden
                  ? 'state.forbidden'
                  : failure.isOffline
                  ? 'state.offline'
                  : 'state.error',
            ),
      onAgain: failure == null || failure.isForbidden || busy ? null : _more,
      onMore: busy || _rows.isEmpty ? null : _more,
    );
  }

  @override
  Widget build(BuildContext context) {
    if (_hasMore) _fill();
    final drawn = _rows.isEmpty ? null : widget.together?.call(_rows);
    final notes = widget.notes?.call(_rows) ?? const <String>[];

    // A register with a line of its own carries its rows in one panel: one ground, the corners kept by the
    // first row and the last, and nothing drawn between them. What tells one record from the next is the
    // room it stands in and the column its figure shares with the figures above and below it — the rule
    // across the row is the ledger's paper, which the Control Room does not use.
    if (widget.line != null || widget.frame != null) {
      final list = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!widget.isOnePiece) ?widget.line?.call(_rows),
          if (widget.empty case final said? when _rows.isEmpty && !widget.isOnePiece) said,
          if (_rows.isNotEmpty) ?widget.head?.call(_rows),
          if (drawn != null)
            drawn
          else if (widget.frame != null)
            for (final row in _rows) widget.row(row)
          else if (_rows.isNotEmpty || widget.isOnePiece)
            RowGround([
              if (widget.isOnePiece) ?widget.line?.call(_rows),
              if (widget.empty case final said? when _rows.isEmpty && widget.isOnePiece) said,
              for (final row in _rows) widget.row(row),
            ]),
          // What went wrong with the next page is said by the last row, with the press that asks again,
          // rather than by a note of its own above it.
          _tail(context),
          if (notes.isNotEmpty)
            Padding(
              padding: EdgeInsetsDirectional.symmetric(horizontal: widget.frame == null ? 6 : 0)
                  .copyWith(top: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  for (final note in notes)
                    ProseText(note, style: Theme.of(context).textTheme.bodySmall),
                ],
              ),
            ),
        ],
      );

      return widget.frame?.call(_rows, list) ?? list;
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.empty case final said? when _rows.isEmpty)
          Padding(padding: pageRoom(context), child: said),
        if (_rows.isNotEmpty) ?widget.head?.call(_rows),
        if (drawn case final together?)
          together
        else
          for (final row in _rows) ...[const SizedBox(height: Space.one), widget.row(row)],
        if (_hasMore) ...[
          const SizedBox(height: Space.one),
          TextButton(
            onPressed: busy ? null : _more,
            style: TextButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            child: Text(Strings.of(context)('app.more')),
          ),
        ],
        if (refusals.isNotEmpty)
          Padding(padding: const EdgeInsets.fromLTRB(16, 4, 16, 14), child: RefusalNote(refusals)),
        if (notes.isNotEmpty) ...[
          const SizedBox(height: Space.one),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                for (final note in notes)
                  ProseText(note, style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ),
        ],
      ],
    );
  }
}
