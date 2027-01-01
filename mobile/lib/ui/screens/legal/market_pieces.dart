/// What the pages about products, activities and borders are drawn with on a handset.
library;

import 'package:flutter/foundation.dart' show mapEquals;
import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show signalColor;
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

extension Rights on AuthController {
  bool may(String permission) => user?.can(permission) ?? false;

  /// Whether a page of the center is theirs by its place in it.
  bool opens(LegalModule page) => opensPage(page.page);
}

/// What a list is added to by: the words on its button, the sheet that asks, and what becomes of
/// the answer. The list is asked for again either way.
typedef Adding = ({
  String label,
  Widget Function() sheet,
  Future<void> Function(Object answer)? then,
});

/// An ordinary page over the one it was opened from: a list one of the center's pages leads to.
///
/// No bar of places stands under it, so what adds to its list has the foot of the page to itself, and the rows go out
/// under it. While there is nothing in the list yet ([NothingRecorded]) that act is what the page waits for.
class PlainPage extends StatefulWidget {
  const PlainPage({
    super.key,
    required this.title,
    required this.regions,
    this.about,
    this.adding,
    this.hasSides = false,
  });

  final String title;
  final List<Widget> Function(BuildContext context) regions;

  /// What the page is for, in the one sentence the web keeps behind its mark. It is heard with the name of the page.
  final String? about;

  /// Null where this reader adds nothing.
  final Adding? adding;

  /// Its pieces stand in two columns where the window has room for them ([Sides], or a [FindList] that says the same).
  final bool hasSides;

  @override
  State<PlainPage> createState() => _PlainPageState();
}

class _PlainPageState extends State<PlainPage> {
  final _page = GlobalKey<SectionedPageState>();
  final _isBare = ValueNotifier(false);

  Future<void> _add(Adding adding) async {
    final answer = await showSheet<Object>(context, adding.sheet());
    if (answer == null || !mounted) return;
    // What was made opens by itself; where it only joins the list, a word says that it is there.
    if (adding.then case final then?) {
      await then(answer);
    } else {
      sayDone(context, Strings.of(context)('app.saved'));
    }
    await _page.currentState?.refresh();
  }

  @override
  void dispose() {
    _isBare.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    // The rows go out under the act, and the page keeps room for it at its end.
    extendBody: true,
    appBar: HeadBar(
      title: Semantics(hint: widget.about, child: ScreenTitle(widget.title)),
    ),
    bottomNavigationBar: switch (widget.adding) {
      final adding? => ValueListenableBuilder(
        valueListenable: _isBare,
        builder: (context, isBare, _) =>
            ThumbBar([Doing(adding.label, Signs.add, () => _add(adding))], isMain: isBare),
      ),
      null => null,
    },
    body: Builder(
      builder: (context) => SectionedPage(
        key: _page,
        padding: pageRoom(
          context,
          below: widget.adding == null ? 28 : Space.two,
          hasSides: widget.hasSides,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: widget.regions(context),
        ),
      ),
    ),
  );
}

/// Stands where a list has nothing at all yet. On a [PlainPage] that is its answer: it stands on the black piece with
/// what the page is for, and the act that adds is on the signal for as long.
class NothingRecorded extends StatefulWidget {
  const NothingRecorded(this.says, {super.key, this.title});

  /// What is not there yet, and what would be the first of it.
  final String says;
  final String? title;

  @override
  State<NothingRecorded> createState() => _NothingRecordedState();
}

class _NothingRecordedState extends State<NothingRecorded> {
  late final _page = context.findAncestorStateOfType<_PlainPageState>();

  void _say({required bool isBare}) => WidgetsBinding.instance.addPostFrameCallback((_) {
    if (_page case final page? when page.mounted) page._isBare.value = isBare;
  });

  @override
  void initState() {
    super.initState();
    _say(isBare: true);
  }

  @override
  void deactivate() {
    _say(isBare: false);
    super.deactivate();
  }

  @override
  Widget build(BuildContext context) => switch (_page) {
    null => StateBlock(state: LoadState.empty, body: widget.says),
    final page => Tile(
      title: widget.title,
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(widget.says, style: context.type.headlineSmall),
            if (page.widget.about case final about?)
              ProseText(
                about,
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
          ],
        ),
      ),
    ),
  };
}

/// How a record stands, in words, and why: the answer its page opens on. The mark beside it says
/// what its colour says.
class StandingLead extends StatelessWidget {
  const StandingLead({
    super.key,
    required this.label,
    required this.standing,
    this.signal = Signal.none,
    this.why,
    this.answer = const [],
    this.notes = const [],
    this.facts = const [],
  });

  final String label;
  final String standing;
  final Signal signal;

  /// The sentence that explains it.
  final String? why;

  /// What follows from it, directly under it.
  final List<Widget> answer;

  /// What a reader has to know before relying on it.
  final List<String> notes;
  final List<Widget> facts;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tone = signalColor(context, signal);

    return SectionCard(
      title: label,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (markOf(signal) case final mark?) ...[
                Padding(
                  padding: const EdgeInsets.only(top: 3),
                  child: Icon(mark, size: 24, color: tone),
                ),
                const SizedBox(width: 9),
              ],
              Expanded(
                child: ProseText(
                  standing,
                  style: theme.textTheme.headlineSmall?.copyWith(color: tone),
                ),
              ),
            ],
          ),
          ...answer,
          if (why case final words? when words.isNotEmpty)
            ProseText(words, style: theme.textTheme.bodyMedium),
          for (final note in notes) ProseText(note, style: theme.textTheme.bodySmall),
          if (facts.isNotEmpty) ...[const Divider(), ...facts],
        ],
      ),
    );
  }
}

IconData? markOf(Signal signal) => switch (signal) {
  Signal.positive => Signs.checkCircle,
  Signal.danger => Signs.alert,
  Signal.warning => Signs.warning,
  Signal.info => Signs.info,
  Signal.none => null,
};

/// Which step of a second person's approval is next: asking for it, waiting for it, or carrying out
/// what was approved. It is decided under Approvals, and an approval by itself changes nothing.
class ApprovalStep extends StatelessWidget {
  const ApprovalStep({
    super.key,
    required this.auth,
    required this.filters,
    required this.approval,
    required this.may,
    required this.ask,
    required this.carryOut,
    this.others = const [],
    this.done,
  });

  final AuthController auth;
  final FiltersController filters;

  /// `{id, status}`, pending or approved, or null when nobody has asked.
  final Json? approval;

  /// This reader may ask for it and carry it out.
  final bool may;
  final RecordAct ask;
  final RecordAct carryOut;

  /// What else can be done about it, beside the step.
  final List<RecordAct?> others;
  final Future<void> Function(Object answer)? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final waiting = approval?['status'] == 'pending';
    final said = switch (approval) {
      null => null,
      final request => strings(waiting ? 'legal.shared.waits' : 'legal.shared.approved', {
        'n': isolated('${request['id']}'),
      }),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (said != null) ProseText(said, style: Theme.of(context).textTheme.bodyMedium),
        if (waiting && !auth.fromOutside)
          LinkText(
            strings('legal.shared.openApprovals'),
            onTap: () async {
              await openPage<void>(context, LegalModule.approvals.screen(auth, filters));
              if (context.mounted) await SectionedPage.refresh(context);
            },
          ),
        ActRow([if (may && !waiting) approval == null ? ask : carryOut, ...others], done: done),
      ],
    );
  }
}

// ─── Lists ───

/// The pages behind this one, each a row that opens it, with the figure somebody goes there for.
class WaysOn extends StatelessWidget {
  const WaysOn(this.ways, {super.key});

  final List<({String title, String? figure, Signal signal, Widget Function() page})> ways;

  @override
  Widget build(BuildContext context) {
    if (ways.isEmpty) return const SizedBox.shrink();
    final theme = Theme.of(context);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (index, way) in ways.indexed) ...[
            if (index > 0) const SizedBox(height: Space.one),
            PanelRow(
              onTap: () => openAndReturn(context, way.page()),
              children: [
                FigureRow(
                  start: Text(way.title, style: theme.textTheme.bodyLarge),
                  end: way.figure == null
                      ? const SizedBox.shrink()
                      : Text(
                          isolated(way.figure!),
                          style: theme.textTheme.bodyLarge?.copyWith(
                            fontWeight: FontWeight.w500,
                            color: signalColor(context, way.signal),
                          ),
                        ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Opens a page over this one, and asks again once it is closed: what was done there may have
/// changed what stands here.
Future<void> openAndReturn(BuildContext context, Widget page) async {
  await openPage<void>(context, page);
  if (context.mounted) await SectionedPage.refresh(context);
}

/// What more than half of the rows of a list say of one thing: it is said once under them, and only the others say theirs
/// (`sameForMost`, or a sentence of its own where all agree). Null where no one thing is, and where a single row says it.
String? usualAmong(Iterable<String> said) {
  final counts = <String, int>{};
  for (final one in said) {
    counts.update(one, (count) => count + 1, ifAbsent: () => 1);
  }

  return said.length < 2
      ? null
      : counts.entries
            .where((one) => one.key.isNotEmpty && one.value * 2 > said.length)
            .firstOrNull
            ?.key;
}

/// A list a reader finds something in: the box to look in, what it can be narrowed by, and its rows,
/// a page at a time.
class FindList extends StatefulWidget {
  const FindList({
    super.key,
    this.title,
    required this.ask,
    required this.row,
    this.rowAmong,
    this.agreed,
    required this.none,
    this.whyNone,
    this.note,
    this.hint,
    this.segments,
    this.filters,
    this.said,
    this.start = const {},
    this.notes,
    this.lead,
    this.hasRows,
    this.choices,
    this.hasSides = false,
    this.isCountLed,
  });

  /// Whether what leads says already how many the list opened with, given what the list says of itself. The count then
  /// waits until somebody narrows the rows, for it is another one from there on.
  final bool Function(Json meta)? isCountLed;

  /// On a page with two columns the rows stand beside what leads. Only for a list with a [lead].
  final bool hasSides;

  /// The same as [segments], for a list whose choices are those the server found something of. Null for none.
  final (String, List<(String, String)>)? Function(Json meta)? choices;

  /// Whether there is anything to list under what leads, given what the list says of itself. Where the lead says why
  /// there is nothing, no empty panel says it once more.
  final bool Function(Json meta)? hasRows;

  /// What the rows the list opened with answer together, over them and unchanged while somebody narrows the rows. A list
  /// that is given one keeps what narrows it with the rows, and its rows have the room of a panel around them.
  final List<Widget> Function(BuildContext context, List<Json> rows, Json meta)? lead;

  /// Null where the bar of the page says it already, and then [note] heads the rows.
  final String? title;

  /// Said once, over the rows it is about.
  final String? note;

  /// What the box looks in. Null where there is nothing to look for by name.
  final String? hint;

  /// The one filter most readers use, in place: its name, and each value with what it is called. An
  /// empty value is the list without it.
  final (String, List<(String, String)>)? segments;

  /// The others, as a sheet asks for them, given what the whole list said of itself.
  final List<FormAsk> Function(Json meta)? filters;

  /// What a filter is set to, in words, given the same. Null for one never named on its own.
  final String? Function(String name, String value, Json meta)? said;

  /// What it opens narrowed by.
  final Map<String, String> start;
  final Future<Json> Function(Json query) ask;
  final Widget Function(Json row, Json meta) row;

  /// The same row, given all that stand there, under a [lead]: what most of them agree on ([usualAmong]) is left to [agreed].
  final Widget Function(Json row, List<Json> among)? rowAmong;

  /// What all rows that stand there agree on, or all but a few, said once under them.
  final String? Function(List<Json> rows)? agreed;

  /// Said where there are no rows, given what was asked for.
  final String Function(Map<String, String> narrowed) none;

  /// Said in its place where the answer gives a reason why there can be none.
  final String? Function(Json meta)? whyNone;

  /// What has to be said about what is shown, given the answer.
  final List<String> Function(Json meta)? notes;

  @override
  State<FindList> createState() => _FindListState();
}

/// What a list is narrowed to, for what leads it: a part of its drawing narrows the rows and brings them into sight.
class ListNarrowing extends InheritedWidget {
  const ListNarrowing({
    super.key,
    required this.narrowed,
    required this.narrow,
    required super.child,
  });

  final Map<String, String> narrowed;

  /// Takes the choices given to those that stand; an empty one takes its choice away.
  final void Function(Map<String, String> to) narrow;

  static ListNarrowing of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<ListNarrowing>()!;

  @override
  bool updateShouldNotify(ListNarrowing before) => narrowed != before.narrowed;
}

class _FindListState extends State<FindList> {
  late Map<String, String> _narrowed = widget.start;
  final _rows = GlobalKey();

  /// What the list said of itself before anybody narrowed it: a list narrowed to one market names
  /// only that one, and the others could not be chosen any more.
  Json _whole = const {};

  void _narrow(Map<String, String> to) => setState(
    () => _narrowed = {
      for (final MapEntry(key: name, :value) in to.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  Future<Json> _ask(int page) => widget.ask({..._narrowed, 'page': page});

  Future<Json> _first() async {
    final whole = _narrowed.length == widget.start.length;
    final answer = await _ask(1);
    if (whole || _whole.isEmpty) _whole = mapOf(answer['meta']);

    return answer;
  }

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: {
          for (final MapEntry(key: name, :value) in _narrowed.entries)
            name: value == '1' ? true : value,
        },
        send: (answers) async => answers,
        asks: (_) => widget.filters!(_whole),
      ),
    );
    if (answers == null || !mounted) return;
    _narrow({
      for (final MapEntry(key: name, :value) in answers.entries)
        name: switch (value) {
          null || false => '',
          true => '1',
          final said => '$said',
        },
    });
  }

  /// The answer first, and under it one panel: its name with how many there are, what narrows it, and the rows.
  Widget _led(BuildContext context) => AsyncSection<Json>(
    load: () => widget.ask({...widget.start, 'page': 1}),
    panel: true,
    rows: 5,
    builder: (context, opened) {
      final meta = mapOf(opened['meta']);
      final isAsOpened = mapEquals(_narrowed, widget.start);
      final lead = widget.lead!(context, rowsOf(opened['data']), meta);
      if (lead.isEmpty && isAsOpened && listOf(opened['data']).isEmpty) {
        return NothingRecorded(widget.none(_narrowed), title: widget.title);
      }

      Widget rows(BuildContext context, Json answer) {
        final meta = mapOf(answer['meta']);
        final total = (meta['total'] as num?)?.toInt() ?? 0;
        final isSaid = isAsOpened && (widget.isCountLed?.call(meta) ?? false);

        final listed = PagedRows(
          key: ValueKey(_narrowed.toString()),
          first: answer,
          page: _ask,
          line: (_) => const SizedBox.shrink(),
          row: (_) => const SizedBox.shrink(),
          together: (rows) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final row in rows) widget.rowAmong?.call(row, rows) ?? widget.row(row, meta),
            ],
          ),
          notes: (rows) => [?widget.agreed?.call(rows), ...?widget.notes?.call(meta)],
          empty: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.four),
            child: ProseText(
              widget.whyNone?.call(meta) ?? widget.none(_narrowed),
              style: context.type.bodyMedium,
            ),
          ),
        );

        return total == 0 || isSaid
            ? listed
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: Space.three),
                    child: ProseText(
                      recorded(Strings.of(context), total),
                      style: context.type.bodySmall,
                    ),
                  ),
                  listed,
                ],
              );
      }

      // With nothing beside it the panel keeps the width of a page.
      final isBeside = widget.hasSides && lead.isNotEmpty;
      Widget beside(Widget panel) => isBeside ? Aside(panel) : panel;
      final pieces = [
        if (lead.isNotEmpty)
          ListNarrowing(
            narrowed: _narrowed,
            narrow: (to) {
              _narrow({..._narrowed, ...to});
              bringIntoView(_rows);
            },
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: lead,
            ),
          ),
        if (widget.hasRows?.call(meta) ?? true)
          beside(
            RowPanel(
              key: _rows,
              title: widget.title,
              beside: widget.hint == null
                  ? null
                  : FindPick(
                      term: _narrowed['search'] ?? '',
                      says: widget.hint!,
                      onFind: (words) => _narrow({..._narrowed, 'search': words}),
                    ),
              children: [
                if (widget.choices?.call(meta) ?? widget.segments case (final name, final values)?)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.three),
                    child: Segments<String>(
                      choices: values,
                      chosen: _narrowed[name] ?? '',
                      onChoose: (chosen) => _narrow({..._narrowed, name: chosen}),
                    ),
                  ),
                if (isAsOpened)
                  rows(context, opened)
                else
                  AsyncSection<Json>(
                    key: ValueKey(_narrowed.toString()),
                    load: () => _ask(1),
                    rows: 4,
                    builder: rows,
                  ),
              ],
            ),
          ),
      ];

      return isBeside
          ? Sides(pieces)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: pieces,
            );
    },
  );

  @override
  Widget build(BuildContext context) {
    if (widget.lead != null) return _led(context);
    final strings = Strings.of(context);
    final small = context.type.bodySmall;

    // The rows keep their own room at the edges, so the piece gives it to what stands over them alone.
    Widget inset(Widget child) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.four),
      child: child,
    );

    final picks = [
      if (widget.hint case final hint?)
        FindPick(
          term: _narrowed['search'] ?? '',
          says: hint,
          onFind: (words) => _narrow({..._narrowed, 'search': words}),
        ),
      if (widget.filters != null) ..._filterPicks(strings),
    ];

    return Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.four),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (widget.title case final title?) inset(Headline(title)),
          if (widget.segments case (final name, final values)?)
            inset(
              Segments<String>(
                choices: values,
                chosen: _narrowed[name] ?? '',
                onChoose: (chosen) => _narrow({..._narrowed, name: chosen}),
              ),
            ),
          // The choices stand whatever becomes of the rows: whoever narrowed them to nothing widens them here.
          if (picks.isNotEmpty) inset(ScopeLine(picks)),
          AsyncSection<Json>(
            key: ValueKey(_narrowed.toString()),
            load: _first,
            rows: 5,
            builder: (context, answer) {
              final meta = mapOf(answer['meta']);
              final empty = listOf(answer['data']).isEmpty;
              final total = (meta['total'] as num?)?.toInt() ?? 0;

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (!empty)
                    inset(
                      ProseText(
                        [
                          widget.title == null
                              ? recorded(strings, total)
                              : strings.plural('list.count', total),
                          ?widget.note,
                        ].join('\n'),
                        style: small,
                      ),
                    ),
                  PagedRows(
                    first: answer,
                    page: _ask,
                    row: (row) => widget.row(row, meta),
                    notes: (_) => widget.notes?.call(meta) ?? const [],
                    empty: ProseText(
                      widget.whyNone?.call(meta) ?? widget.none(_narrowed),
                      style: context.type.bodyMedium,
                    ),
                  ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }

  /// What the rows are narrowed by, and the way to the rest. One question of yes and no is answered in its place, and
  /// asks for no sheet.
  List<Widget> _filterPicks(Strings strings) {
    if (widget.filters!(_whole) case [final one] when one.isSwitch) {
      return [
        Choice(
          one.label,
          isOn: _narrowed[one.name] == '1',
          onChange: (isOn) => _narrow({..._narrowed, one.name: isOn ? '1' : ''}),
        ),
      ];
    }

    return [
      for (final MapEntry(key: name, :value) in _narrowed.entries)
        if (widget.said?.call(name, value, _whole) case final words?)
          ScopePick(
            label: words,
            value: words,
            onTap: _more,
            onClear: () => _narrow({..._narrowed, name: ''}),
          ),
      ScopePick(
        label: strings('filters.title'),
        value: strings('filters.title'),
        sign: Signs.tune,
        onTap: _more,
      ),
    ];
  }
}

/// A row that opens a record: its name, what tells it from the others, and where it stands.
class RecordRow extends StatelessWidget {
  const RecordRow({
    super.key,
    required this.title,
    this.company,
    this.end,
    this.lines = const [],
    this.chips = const [],
    this.children = const [],
    this.onTap,
    this.quiet = false,
  });

  final String title;

  /// Whose it is, in a list of several companies.
  final String? company;

  /// Its figure or its state, at the end of its first line.
  final Widget? end;
  final List<String?> lines;
  final List<Widget> chips;
  final List<Widget> children;
  final VoidCallback? onTap;

  /// There is no name, and this says why.
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final name = ProseText(
      title,
      style: theme.textTheme.titleMedium?.copyWith(
        fontSize: TypeStep.two,
        color: quiet ? PremierColors.of(context).muted : null,
      ),
    );

    return PanelRow(
      onTap: onTap,
      children: [
        if (end case final last?) FigureRow(start: name, end: last) else name,
        if (company case final whose?) WhoseLine(whose),
        for (final line in lines.nonNulls)
          if (line.isNotEmpty) ProseText(line, style: theme.textTheme.bodySmall),
        if (chips.isNotEmpty) Wrap(spacing: 8, runSpacing: 5, children: chips),
        ...children,
      ],
    );
  }
}

// ─── Small words ───

/// Said where a panel has no rows: what would fill it, or what it means that nothing does.
class NothingYet extends StatelessWidget {
  const NothingYet(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      PanelRow(children: [ProseText(words, style: Theme.of(context).textTheme.bodyMedium)]);
}

/// Statements that each stand whole, in one line. What reads on as one sentence is joined by
/// [together].
String inTurn(Iterable<String?> statements) =>
    statements.nonNulls.where((words) => words.isNotEmpty).join('. ');

/// What is on record, and in one line what nobody recorded, so that no row is there only to say so.
List<Widget> onRecord(Strings strings, List<(String, String?)> facts) {
  final missing = [
    for (final (label, value) in facts)
      if (value == null) label,
  ];

  return [
    for (final (label, value) in facts)
      if (value != null) Fact(label, value),
    if (missing.isNotEmpty)
      Fact(strings('legal.shared.notRecorded'), together(strings, missing), quiet: true),
  ];
}

/// How many of something is on record, as the line of a part nobody has opened yet.
String recorded(Strings strings, int count) => count == 0
    ? strings('legal.shared.nothingRecorded')
    : strings.plural('legal.shared.recorded', count);

/// A quantity with the decimals it has and no others.
String quantityOf(Formats formats, Object? raw) {
  final plain = plainDecimal(raw);
  final point = plain?.indexOf('.') ?? -1;

  return formats.decimal(
    Decimal.tryParse(plain),
    places: point < 0 ? 0 : plain!.length - point - 1,
  );
}
