/// The register of a centre: one line, then its records.
///
/// Treasury, legal and strategy keep their long lists here, and they are registers in the sense
/// `docs/design/pages/phone-finance.md` settled for finance: a register opens with **one line** —
/// whatever has to be known before the rows are read, the picks that narrow it, and what is shown of how
/// many — and then its rows. Nothing else stands between the head of the page and the first record,
/// because a reader came for the records. The line stands in the loading and the empty state as well: the
/// reader who narrowed a register down to nothing is the one who most needs the press that widens it.
///
/// And the few parts a page can be divided into.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart' show mapOf;
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart' show LookOf;
import '../../../../theme/tokens.dart' show Space;
import '../../../kit/mark.dart' show News;
import '../../../kit/tile.dart' show Headline, Rank, Tile;
import '../../../kit/page/frame.dart' show Section;
import '../../../kit/page/lead.dart' show LeadShape;
import '../../../kit/page/register.dart' show FindPick, RegisterLine;
import '../../../kit/said.dart' show Blank, Caution, Shape;
import '../../../kit/scope.dart' show ScopePick;
import '../../../kit/segments.dart' show Segments;
import '../../../kit/sheet.dart' show Choices, openSheet;
import '../../../kit/signs.dart';
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart' show ProseText;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/searched_list.dart';
import 'narrowing.dart';
import 'words.dart' show PartsBelow;

export '../../legal/searched_list.dart' show Opening;

/// The words a link searches for. The addresses of the web call them `words`, the lists of this app `q`.
String? wordsOfLink(Map<String, String> start) => switch (start['q'] ?? start['words']) {
  null || '' => null,
  final words => words,
};

/// How many picks stand on the line; where there are more, all of them stand behind its sign as well. Three and the search fit
/// across the narrowest handset still sold while the line scrolls; past that the first record is a swipe
/// away from a reader who narrows nothing.
const int _picksOnTheLine = 3;

class CenterList extends StatefulWidget {
  const CenterList({
    super.key,
    required this.title,
    this.called,
    required this.ask,
    required this.row,
    required this.none,
    this.search,
    this.filters = const [],
    this.start = const {},
    this.isNarrowed = false,
    this.opening,
    this.head,
    this.together,
    this.leads,
    this.leadsOverNone = false,
    this.notes,
    this.counted,
    this.act,
    this.firstStep,
    this.firstRank = Rank.lead,
    this.isLed = false,
    this.scope = const [],
    this.stays,
    this.of,
  });

  /// What the question hangs on that the page itself is told, as [AsyncSection.of]. What the rows are narrowed by stays.
  final Object? of;

  /// What the page offers beside its rows, for where they did not come or none is so narrow: whatever leads the rows says
  /// it otherwise. Told whether an answer is missing.
  final Widget? Function({required bool isMissing})? stays;

  /// The picks of the page itself, before what narrows its rows: which of several lists this one is.
  final List<Widget> scope;

  /// What the register is of. Said to whoever hears the page, and the fall-back name of its count.
  final String title;

  /// What an answer that did not come was about, on a page that asks several questions and names this list by nothing.
  final String? called;

  /// One page of it, given what it is narrowed to by name. What is not narrowed is not in there.
  final Future<Json> Function(Map<String, String> filters, int page) ask;
  final Widget Function(Json row) row;

  /// Said where there are none. Whether something is left out decides what that means.
  final String Function(Map<String, String> filters, {required bool isNarrowed}) none;

  /// What the box for words is called. Null where the list cannot be searched.
  final String? search;

  /// What it can be narrowed by, each a choice or a day.
  final List<FormAsk> filters;

  /// What a link narrowed it to.
  final Map<String, String> start;

  /// The page itself is narrowed, by the filters over it.
  final bool isNarrowed;

  /// What it opens with where that leaves something out. Null for a list that opens whole.
  final Opening? opening;

  /// What stands over the rows and is about those that are here.
  final Widget Function(List<Json> rows, Map<String, String> filters)? head;

  /// Draws all that are here at once, as [PagedRows.together] does.
  final Widget? Function(List<Json> rows, Map<String, String> filters)? together;

  /// Draws a register that one piece leads: what the server says of all of it first, the rows after. The page lays the
  /// one line where its rows begin, and tells it how many stand over it already, and
  /// whether how many there are is still to be said. A drawing that leads may narrow it.
  final Widget Function(
    BuildContext context,
    List<Json> rows,
    ({
      Json meta,
      Map<String, String> filters,
      Widget Function({int above, bool isCounted}) line,
      void Function(Map<String, String> filters) narrow,
    })
    about,
  )?
  leads;

  /// What [leads] draws is of all there is and not of the rows alone, so that it stands over a list narrowed to nothing too.
  final bool leadsOverNone;

  /// What has to be known before the rows are read, folded into the one line the register opens with: the
  /// server's own sentences about what is counted and what is left out. They stood under the rows, where
  /// a reader who had scrolled past them had already drawn their conclusion.
  final List<String> Function(Json answer)? notes;

  /// What is counted, in this register's own words and in the plural of the server's total: "545
  /// movements". Without it the line says the plain count, which gives the how many but not the of what.
  /// Null where what leads the page has said the figure already.
  final String? Function(BuildContext context, int total)? counted;

  /// Beside what the line says folded: the one press that answers it, where the page has one — the way
  /// back to all the records of a register a link opened on one of them.
  final Widget? act;

  /// The next act of a register nothing was ever written in, or null where the page has it elsewhere. Where this is
  /// given such a register has no line: it says large that there is nothing, what it will count, and this act. What
  /// narrows a list over no rows at all has nothing to answer.
  final Widget? Function(BuildContext context)? firstStep;

  /// How its one piece stands before the first record: black where the register is the page, usual where another piece leads.
  final Rank firstRank;

  /// Another piece leads the page and says itself that nothing was written yet. The register is not there until something is.
  final bool isLed;

  @override
  State<CenterList> createState() => _CenterListState();
}

class _CenterListState extends State<CenterList> {
  late Map<String, String> _filters = {
    for (final ask in widget.filters)
      // A link can name something that is no choice of this list.
      if (widget.start[ask.name] case final value? when _isChoice(ask, value)) ask.name: value,
    if (widget.search != null) 'q': ?wordsOfLink(widget.start),
  };

  static bool _isChoice(FormAsk ask, String value) => ask.isChoice
      ? ask.choices.any((one) => one.$1 == value)
      : RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(value);

  /// What one filter is set to, in words: one of its choices, or a day. A choice nobody has named is told
  /// as such and never by the key it travels under.
  String _said(FormAsk ask, String value) {
    final name = ask.isChoice
        ? ask.choices.where((one) => one.$1 == value).firstOrNull?.$2
        : formatsOf(context).date(value);

    return name ?? '…';
  }

  /// What came last. Whether anything was ever written is asked of it anew each time, for a page may learn later what it follows.
  Json? _last;

  bool get _isNothing => _last != null && _isUnwritten(_last!);

  /// Nothing came yet though it was asked for: the piece that says so has the name, and no heading stands over nothing.
  bool _isMissing = false;
  bool get _saysItself => _isMissing && _last == null && _filters.isEmpty && widget.scope.isEmpty;

  @override
  void didUpdateWidget(CenterList oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.of == widget.of) return;
    _last = null;
    _isMissing = false;
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  /// What the list was narrowed to when an answer came last, and when one did not.
  String? _came;
  String? _failed;

  Future<Json> _first() async {
    final asked = '$_filters';
    try {
      final answer = await _asked();
      if (mounted) {
        setState(() {
          _came = asked;
          _failed = null;
        });
      }

      return answer;
    } catch (_) {
      if (mounted) {
        setState(() {
          _isMissing = true;
          _failed = asked;
        });
      }
      rethrow;
    }
  }

  /// Under an answer that is not there. Rows that came before stay where they are, and what leads them with them.
  Widget? _stays() => switch ('$_filters') {
    final now when now == _failed && now != _came => widget.stays?.call(isMissing: true),
    final now when now == _came && _filters.isNotEmpty && rowsOf(_last?['data']).isEmpty =>
      widget.stays?.call(isMissing: false),
    _ => null,
  };

  Future<Json> _asked() async {
    final came = await widget.ask(_filters, 1);
    final opening = widget.opening;
    final answer = opening == null || !opening.stands(_filters)
        ? came
        : await withWhatIsHidden(
            came,
            () => opening.whole?.call(_filters) ?? widget.ask(opening.widened(_filters), 1),
          );
    if (mounted) setState(() => _last = answer);

    return answer;
  }

  /// Nothing was ever written: nobody narrowed it, the page is whole, and its opening leaves nothing out.
  bool _isUnwritten(Json answer) {
    final opening = widget.opening;
    final isAsOpened =
        (opening?.stands(_filters) ?? true) && _filters.keys.every((name) => name == opening?.name);

    return widget.firstStep != null &&
        !widget.isNarrowed &&
        isAsOpened &&
        rowsOf(answer['data']).isEmpty &&
        hiddenIn(answer) == 0;
  }

  /// A register before its first record, in one piece.
  Widget _unwritten(BuildContext context, Json answer) {
    final notes = widget.notes?.call(answer) ?? const <String>[];

    return Tile(
      title: widget.title.isEmpty ? null : widget.title,
      rank: widget.firstRank,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            ProseText(widget.none(_filters, isNarrowed: false), style: context.type.titleLarge),
            if (notes.isNotEmpty) ProseText(notes.join('\n'), style: context.type.bodySmall),
            ?widget.firstStep!(context),
          ],
        ),
      ),
    );
  }

  /// A question the server answers by itself where nobody did: unanswered it says what the register opens with, for it
  /// does not show everything then.
  FormAsk _asOpened(FormAsk ask) => switch (widget.opening) {
    final opening? when opening.name == ask.name && opening.value == null && ask.isChoice =>
      FormAsk.choice(
        ask.name,
        ask.label,
        ask.choices,
        hint: ask.hint ?? opening.said,
        required: ask.required,
        emptyMeans: ask.emptyMeans,
      ),
    _ => ask,
  };

  /// What narrows it, all in one sheet with the answers in sight.
  Future<void> _more(List<FormAsk> asks) async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: asks.length == 1 ? asks.single.label : strings('filters.title'),
        action: strings('filters.apply'),
        held: {
          for (final MapEntry(key: name, :value) in _filters.entries)
            if (asks.any((ask) => ask.name == name)) name: value,
        },
        send: (answers) async => answers,
        asks: (_) => askedInSight(strings, [for (final ask in asks) _asOpened(ask)]),
      ),
    );
    if (answers != null && mounted) {
      _narrow({
        ..._filters,
        for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}',
      });
    }
  }

  /// One choice in a sheet of its own, with the way out of it at its head: the pick asks one question and
  /// the sheet asks that question, instead of opening the whole form to change one thing.
  /// More choices than this are searched and not scrolled through.
  static const _seenWhole = 14;

  Future<void> _choose(FormAsk ask) async {
    if (!ask.isChoice) return _more([ask]);
    final strings = Strings.of(context);
    final now = _filters[ask.name];

    // All countries of the world are found by a word, and the one that holds now stands first among them.
    if (ask.choices.length > _seenWhole) {
      final chosen = await showChoiceSheet<String>(
        context,
        title: ask.label,
        value: now ?? '',
        choices: [
          ('', unnarrowed(strings, _asOpened(ask)), null),
          ...ask.choices.where((one) => one.$1 == now),
          ...ask.choices.where((one) => one.$1 != now),
        ],
      );
      if (chosen != null && mounted) _narrow({..._filters, ask.name: chosen});
      return;
    }

    await openSheet<void>(
      context,
      title: ask.label,
      fits: ask.choices.length < 8,
      builder: (sheet) => Choices<String>(
        choices: [
          ('', unnarrowed(strings, _asOpened(ask)), null),
          for (final (value, name, about) in ask.choices) (value, name, about),
        ],
        chosen: _filters[ask.name] ?? '',
        onChoose: (value) {
          Navigator.of(sheet).pop();
          _narrow({..._filters, ask.name: value});
        },
      ),
    );
  }

  /// Whom and what the register is shown for: the search, then the sign that opens all its questions where
  /// they are more than the line holds, then the filters. The sign stands before them and not after, where
  /// it lay beyond the edge of a phone and nobody knew that there was more to ask. What is set carries the
  /// press that takes it back, and says what it is set to.
  List<Widget> _picks(BuildContext context) {
    final strings = Strings.of(context);
    final asks = widget.filters;

    // What the register is actually narrowed by stands on the line by its own name, however many there
    // are: a reader who cannot see which field holds "Gulf region" cannot see what they are looking at.
    // The rest of the fields fill the line up to three; all of them are behind the sign.
    final set = [
      for (final ask in asks)
        if (_filters[ask.name] != null) ask,
    ];
    final free = [
      for (final ask in asks)
        if (_filters[ask.name] == null) ask,
    ];
    final room = (_picksOnTheLine - set.length).clamp(0, _picksOnTheLine);
    final onTheLine = [...set, ...free.take(free.length > room + 1 ? room : free.length)];

    return [
      ...widget.scope,
      if (widget.search case final says?)
        FindPick(
          term: _filters['q'] ?? '',
          says: says,
          onFind: (words) => _narrow({..._filters, 'q': words}),
        ),
      if (asks.length > onTheLine.length)
        ScopePick(
          label: strings('filters.title'),
          value: strings('list.narrow'),
          sign: Signs.tune,
          isBare: true,
          onTap: () => _more(asks),
        ),
      for (final ask in onTheLine)
        ScopePick(
          label: ask.label,
          // A field nobody has set stands under its own name: two pills both reading "All" say which
          // of them is which to nobody. Once it is set the name is its tooltip and what a screen reader
          // hears, and the pill gives its room to the answer.
          value: switch (_filters[ask.name]) {
            final value? => _said(ask, value),
            null => ask.label,
          },
          onClear: _filters[ask.name] == null ? null : () => _narrow({..._filters, ask.name: ''}),
          onTap: () => _choose(ask),
        ),
    ];
  }

  /// What has to be known before the rows are read: the server's own sentences about what this register
  /// counts and what it leaves out, folded into the line as one press. They stood as a grey paragraph
  /// under the rows, where a reader who had scrolled past them had already drawn their conclusion.
  List<Caution> _cautions(BuildContext context, Json answer) {
    final said = widget.notes?.call(answer) ?? const <String>[];

    return [
      if (said.isNotEmpty)
        Caution(
          title: Strings.of(context)('list.scopeTitle'),
          body: said.join('\n'),
          news: News.calm,
          sign: Signs.filter,
        ),
    ];
  }

  /// The one line, for whatever the register has to show just now. Each pick carries the press that takes
  /// its own narrowing back, so the button that stood in the head of the sheet and said "show all" is a
  /// row of the screen this register no longer spends.
  Widget _line(
    BuildContext context,
    List<Json> rows,
    int total,
    List<Caution> cautions, {
    int above = 0,
    bool isCounted = true,
  }) => RegisterLine(
    shown: rows.length - above,
    total: total - above,
    counts: !isCounted || (total - above <= 0 && rows.length <= above)
        ? null
        : above > 0
        ? Strings.of(context).plural('search.more', total - above)
        : widget.counted == null
        ? Strings.of(context).plural('list.count', total)
        : widget.counted!(context, total),
    picks: _picks(context),
    cautions: cautions,
    act: widget.act,
  );

  /// Whether its name, its line and its rows are one panel. A register whose rows are drawn by the page itself stands over
  /// panels of the page's own.
  bool get _isOnePiece => widget.leads == null && widget.together == null && widget.head == null;

  /// The head of that panel. Its name, its picks and its count begin where the rows under them do.
  Widget _headOf(BuildContext context, Widget line) => Padding(
    padding: const EdgeInsets.fromLTRB(Space.four, 18, Space.four, 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (widget.title.isNotEmpty) Headline(widget.title, style: context.type.titleMedium),
        line,
      ],
    ),
  );

  /// That panel before its rows are there: what comes in their place stands under what narrows it.
  Widget _without(List<Widget> rows) => RowGround([
    Builder(builder: (context) => _headOf(context, _line(context, const [], 0, const []))),
    ...rows,
  ]);

  @override
  Widget build(BuildContext context) => Section(
    widget.title,
    // A register that is the whole of its page does not say the page's name a second time over its rows.
    // Before its first record the name stands in the piece that says so, and not on the ground over it.
    isNamed: widget.title.isNotEmpty && !_isOnePiece && !_isNothing && !_saysItself,
    _withWhatStays(
      AsyncSection<Json>(
        // Named by what is asked for: an answer to another question is never drawn under this one.
        key: ValueKey('$_filters'),
        of: widget.of,
        load: _first,
        rows: 4,
        // In the shape of what is coming, under the line that is already there: a register being read is
        // still a register whose reader can widen it.
        shape: _isOnePiece
            ? _without([Shape.rows(6)])
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: widget.leads == null ? 0 : Space.two,
                children: [
                  if (widget.leads != null) const LeadShape(),
                  _line(context, const [], 0, const []),
                  Shape.rows(6),
                ],
              ),
        // What can be done with the register is not lost with its rows: the press stands over the words that they did not come,
        // where the page does not hand it over for that by itself.
        over:
            _filters.isEmpty && widget.scope.isEmpty && (widget.act == null || widget.stays != null)
            ? null
            : (context) => _isOnePiece
                  ? Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: _without(const [SizedBox(height: Space.two)]),
                    )
                  : _line(context, const [], 0, const []),
        // The name stands in the piece, and where there is none, in what is said of it.
        called:
            widget.called ??
            (widget.title.isNotEmpty &&
                    (_saysItself || _isOnePiece && _filters.isEmpty && widget.scope.isEmpty)
                ? widget.title
                : null),
        builder: (context, answer) => PagedRows(
          first: answer,
          page: (page) => widget.ask(_filters, page),
          row: widget.row,
          isOnePiece: _isOnePiece && !_isUnwritten(answer),
          line: (rows) {
            if (_isUnwritten(answer) ||
                (widget.leads != null && (rows.isNotEmpty || widget.leadsOverNone))) {
              return const SizedBox.shrink();
            }
            final line = Builder(
              builder: (context) =>
                  _line(context, rows, _totalOf(answer, rows), _cautions(context, answer)),
            );

            return _isOnePiece ? _headOf(context, line) : line;
          },
          head: widget.head == null ? null : (rows) => widget.head!(rows, _filters),
          together: switch (widget.leads) {
            _? => (rows) => _led(context, answer, rows),
            null => widget.together == null ? null : (rows) => widget.together!(rows, _filters),
          },
          empty: switch (widget.opening) {
            final opening? when hiddenIn(answer) > 0 => HiddenByOpening(
              hiddenIn(answer),
              opensWith: opening.said,
              onAll: opening.lead ?? () => _narrow(opening.widened(_filters)),
            ),
            _ when _isUnwritten(answer) =>
              widget.isLed ? const SizedBox.shrink() : _unwritten(context, answer),
            // A register that holds nothing and a register narrowed to nothing are two facts, and the
            // sentence says which; the sign says it before the sentence is read.
            _ => PartsBelow(spacing: Space.two, [
              if (widget.leads != null && widget.leadsOverNone) _led(context, answer, const []),
              Blank(
                title: widget.none(_filters, isNarrowed: _filters.isNotEmpty || widget.isNarrowed),
                sign: _filters.isEmpty && !widget.isNarrowed ? Signs.inbox : Signs.search,
              ),
            ]),
          },
        ),
      ),
    ),
  );

  Widget _withWhatStays(Widget list) => widget.stays == null
      ? list
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [list, ?_stays()],
        );

  Widget _led(BuildContext context, Json answer, List<Json> rows) => widget.leads!(context, rows, (
    meta: mapOf(answer['meta']),
    filters: _filters,
    line: ({above = 0, isCounted = true}) => _line(
      context,
      rows,
      _totalOf(answer, rows),
      _cautions(context, answer),
      above: above,
      isCounted: isCounted,
    ),
    narrow: (filters) => _narrow({..._filters, ...filters}),
  ));

  /// How many the server says there are. An answer with no count of its own is as long as what came.
  static int _totalOf(Json answer, List<Json> rows) =>
      (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? rows.length;
}

/// The parts of a page that has more than one, the one in view marked.
class CenterTabs extends StatelessWidget {
  const CenterTabs({super.key, required this.tabs, required this.value, required this.onChanged});

  /// What each is known by and what it is called.
  final List<(String, String)> tabs;
  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) =>
      Segments<String>(isWide: true, choices: tabs, chosen: value, onChoose: onChanged);
}
