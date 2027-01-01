/// Every paper of one legal entity, or of every one the reader may open: how many want something,
/// and the list to find one in.
///
/// Each figure opens exactly the papers it counted, so nobody has to work out which filters it was.
/// Over several companies each has figures of its own, and one search looks through them all.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'contract_beginning.dart';
import 'contract_text_screen.dart';
import 'contract_texts_screen.dart';
import 'document_acts.dart';
import 'document_rows.dart';
import 'document_screen.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'main_button.dart';
import 'market_pieces.dart' show openAndReturn;
import 'paper_pieces.dart';
import 'paper_words.dart';
import 'searched_list.dart';

/// What each figure asks for. The server counts the same papers.
const _views = <String, Map<String, String>>{
  'to_check': {'state': 'active', 'awaiting_review': '1'},
  'lapsed': {'state': 'active', 'expiry': 'lapsed', 'authoritative_expiry': '1'},
  'lapsing': {'state': 'active', 'expiry': 'lapsing', 'authoritative_expiry': '1'},
  'current': {'state': 'active'},
  'on_hold': {'held': '1'},
};

/// What each of those views comes to, by the name the server counts it under.
const _counts = <(String, String, Urgency?)>[
  ('to_check', 'awaiting_review', Urgency.warning),
  ('lapsed', 'lapsed', Urgency.danger),
  ('lapsing', 'lapsing', Urgency.warning),
  ('current', 'current', null),
  ('on_hold', 'on_hold', null),
];

class DocumentsScreen extends StatefulWidget {
  const DocumentsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<DocumentsScreen> createState() => _DocumentsScreenState();
}

class _DocumentsScreenState extends State<DocumentsScreen> {
  final _register = GlobalKey<_RegisterState>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.documents,
      title: strings('legal.document.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      several: true,
      follows: const {ViewPart.place, ViewPart.form},
      mainAct: widget.auth.user?.can('legal.manage_documents') ?? false
          ? MainButton(strings('legal.document.add'), () => _register.currentState?.add)
          : null,
      regions: (context, subject) {
        final desk = deskOf(subject, widget.auth, widget.filters);

        return [
          AsyncSection<(Json, PaperWords)>(
            load: () => bothOf(desk.papers.documents(subject.view), PaperWords.of(desk)),
            panel: true,
            rows: 4,
            builder: (context, read) => _Register(
              key: _register,
              desk: desk,
              view: subject.view,
              first: read.$1,
              words: read.$2,
            ),
          ),
          // Contracts are written by whoever works here. No engagement opens their drafts.
          if (!desk.fromOutside) _BeingWritten(desk),
          // The last row stays clear of the button that floats over the page.
          if (desk.mayFile) const SizedBox(height: 50),
        ];
      },
    );
  }
}

/// The way to the contracts nobody has signed yet, and to writing one. They are not on file, so they
/// stand apart from what is.
class _BeingWritten extends StatelessWidget {
  const _BeingWritten(this.desk);

  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    void show(Widget page) => openAndReturn(context, page);

    // What is written belongs to one company, so nothing is begun while every one is read.
    final begins = desk.mayFile && !desk.every;

    return RowPanel(
      foot: begins
          ? ActRow([
              RecordAct(strings('legal.contractText.begin.draft'), () async {
                final made = await showSheet<Json>(context, draftSheet(strings, desk));
                if (made != null && context.mounted) {
                  show(ContractTextScreen(desk: desk, id: idOf(made['id'])));
                }

                return null;
              }),
            ], done: (_) async {})
          : null,
      children: [
        EntryRow(
          name: strings('legal.contractText.title'),
          goesOn: true,
          onTap: () => show(ContractTextsScreen(auth: desk.auth, filters: desk.filters)),
        ),
      ],
    );
  }
}

class _Register extends StatefulWidget {
  const _Register({
    super.key,
    required this.desk,
    required this.view,
    required this.first,
    required this.words,
  });

  final Desk desk;
  final Map<String, String> view;
  final Json first;
  final PaperWords words;

  @override
  State<_Register> createState() => _RegisterState();
}

class _RegisterState extends State<_Register> {
  Future<void> _open(Json paper) async {
    await widget.desk.openUnder(
      context,
      paper,
      (desk) => DocumentScreen(desk: desk, id: idOf(paper['id'])),
      title: Strings.of(context)('legal.document.title'),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> add() async {
    final paper = await showSheet<Json>(
      context,
      addPaperSheet(Strings.of(context), widget.desk, widget.words),
    );
    if (paper != null && mounted) await _open(paper);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final words = widget.words;
    final meta = mapOf(widget.first['meta']);
    final summary = mapOf(meta['summary']);
    final every = widget.desk.every;

    if (every ? !anyHas(meta) : summary['total'] == 0) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: widget.view.isEmpty
            ? StateBlock(
                state: LoadState.empty,
                title: widget.desk.fromOutside ? null : strings('legal.document.emptyTitle'),
                body: strings(
                  widget.desk.fromOutside
                      ? 'legal.portal.assigned.none'
                      : 'legal.document.emptyBody',
                ),
              )
            : StateBlock(state: LoadState.empty, body: strings('legal.view.nothing')),
      );
    }

    String view(String name) => strings('legal.document.view.$name', {'n': words.horizon});
    String since(String key, String day) =>
        '${strings('legal.document.$key')} ${formats.date(day)}';

    return SearchedList(
      named: 'legal.document',
      first: widget.first,
      ask: (filters, page) =>
          widget.desk.papers.documents({...widget.view, ...filters}, page: page),
      views: _views,
      viewName: view,
      lead: (context, show) => every
          ? [
              EachCompany(
                meta,
                desk: widget.desk,
                figures: [
                  for (final (name, count, tone) in _counts)
                    (label: view(name), count: (counts) => counts[count], tone: tone),
                ],
                without: strings('legal.document.without'),
                drawn: (counts) => _InUse(counts, view: view),
              ),
            ]
          : _lead(context, summary, view, show),
      filters: [
        FormAsk.choice('classification', strings('legal.document.kind'), words.kinds(strings)),
        FormAsk.choice(
          'authority_id',
          strings('legal.document.authority'),
          PaperWords.named(strings, words.authorities),
        ),
        FormAsk.choice('state', strings('legal.document.status'), [
          for (final state in words.listed('states'))
            (state, strings('legal.document.state.$state'), null),
        ]),
        FormAsk.day('issued_from', strings('legal.document.issuedFrom')),
        FormAsk.day('issued_to', strings('legal.document.issuedTo')),
        FormAsk.day('expires_from', strings('legal.document.endsFrom')),
        FormAsk.day('expires_to', strings('legal.document.endsTo')),
      ],
      // What only a figure asks for is named as the figure is.
      said: (name, value) => switch (name) {
        'classification' => words.kind(strings, value),
        'authority_id' => nameOf(strings, words.authority(value)),
        'state' => strings('legal.document.state.$value'),
        'issued_from' => since('issuedFrom', value),
        'issued_to' => since('issuedTo', value),
        'expires_from' => since('endsFrom', value),
        'expires_to' => since('endsTo', value),
        'expiry' => view(value),
        'awaiting_review' => view('to_check'),
        'held' => view('on_hold'),
        _ => null,
      },
      together: const {'expiry': 'authoritative_expiry'},
      row: (row, among) => PaperRow(
        row,
        usual: usualOf(strings, words, among),
        words: words,
        company: widget.desk.whose(strings, row),
        onTap: row['withheld'] == true ? null : () => _open(row),
      ),
      notes: (meta, rows) {
        final unscanned = rows.where((row) => row['scan_state'] == 'not_scanned').length;
        final waiting = rows.where((row) => row['scan_state'] == 'waiting').length;

        return [
          if (usualOf(strings, words, rows) case final said when said.isNotEmpty)
            strings('legal.document.allOfThem', {'what': together(strings, said)}),
          if (meta['parties_visible'] == false && rows.any((row) => row['masked'] == true))
            strings('legal.document.namesWithheldWhy'),
          ...leftOut(strings, 'legal.document', meta),
          if (unscanned > 0) strings.plural('legal.document.notScanned', unscanned),
          if (waiting > 0) strings.plural('legal.document.scanWaits', waiting),
        ];
      },
    );
  }

  /// How many papers are in use, a dot each, and what they want besides; and gripping into it what comes first: how many
  /// somebody has to check, or how many have ended.
  List<Widget> _lead(
    BuildContext context,
    Json summary,
    String Function(String) view,
    ValueChanged<String> show,
  ) {
    ViewCount figure(String name) {
      final (_, count, tone) = _counts.firstWhere((one) => one.$1 == name);

      return (view: name, count: summary[count], tone: tone);
    }

    final toCheck = countIn(summary['awaiting_review']);
    // One matter grips into the piece that leads. What it says is in none of the presses.
    final beneath = toCheck > 0
        ? 'to_check'
        : ['lapsed', 'lapsing'].where((name) => countIn(figure(name).count) > 0).firstOrNull;

    Widget above([Cuts? grip]) => Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (countIn(summary['current']) > 0) ...[
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(view('current'), onPressed: () => show('current')),
              ),
              Text(
                formatsOf(context).count(countIn(summary['current'])),
                style: FigureSize.lead.style(context),
              ),
              _InUse(summary, view: view),
            ] else
              Text(view('current'), style: context.type.titleSmall),
            if ([
              'lapsed',
              'lapsing',
              'on_hold',
            ].any((name) => name != beneath && countIn(figure(name).count) > 0))
              ViewPresses(
                [
                  for (final name in const ['lapsed', 'lapsing', 'on_hold'])
                    if (name != beneath) figure(name),
                ],
                named: view,
                onShow: show,
              ),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );

    Widget below([Cuts? grip]) => Tile(
      rank: beneath == 'to_check' && widget.desk.mayFile ? Rank.signal : Rank.usual,
      block: switch (beneath) {
        'lapsed' => (hues) => hues.coral,
        'lapsing' => (hues) => hues.amber,
        _ => null,
      },
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(view(beneath!))),
            Row(
              children: [
                Expanded(
                  child: Text(
                    formatsOf(context).count(countIn(figure(beneath).count)),
                    style: FigureSize.lead.style(context),
                  ),
                ),
                Act(
                  Strings.of(context)('legal.document.showThese'),
                  // Lime is for a step this reader can take.
                  kind: beneath == 'to_check' && !widget.desk.mayFile
                      ? ActKind.usual
                      : ActKind.main,
                  onPressed: () => show(beneath),
                ),
              ],
            ),
          ],
        ),
      ),
    );

    return beneath == null
        ? [above()]
        : Gripping.isFor(context)
        ? [Gripping(above: above, below: below)]
        : [above(), below()];
  }
}

/// The papers in use, a dot each: those somebody still has to check, in the colour of what waits for a reader (amber is
/// for one that ends soon), and those that stand as they are.
class _InUse extends StatelessWidget {
  const _InUse(this.counts, {required this.view});

  final Json counts;
  final String Function(String view) view;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (all, open) = (countIn(counts['current']), countIn(counts['awaiting_review']));

    return CountDots(
      [
        (view('to_check'), open, (hues) => hues.lime),
        (view('current'), all - open, (hues) => hues.teal),
      ],
      says: together(strings, [
        '${view('current')}: ${formatsOf(context).count(all)}',
        '${view('to_check')}: ${formatsOf(context).count(open)}',
      ]),
    );
  }
}
