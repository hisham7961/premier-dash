/// Every paper of one legal entity: how many want something, and the list to find one in.
///
/// Each figure opens exactly the papers it counted, so nobody has to work out which filters it was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'document_rows.dart';
import 'document_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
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
      follows: const {ViewPart.place},
      floatingAction: widget.auth.user?.can('legal.manage_documents') ?? false
          ? FloatingActionButton.extended(
              onPressed: () => _register.currentState?.add(),
              icon: const Icon(Icons.add_rounded),
              label: Text(strings('legal.document.add')),
            )
          : null,
      regions: (context, subject) {
        final desk = Desk(auth: widget.auth, filters: widget.filters, entity: subject.entity);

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
        ];
      },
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
  Future<void> _open(int id) async {
    await openPage<void>(context, DocumentScreen(desk: widget.desk, id: id));
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> add() async {
    final paper = await showSheet<Json>(
      context,
      addPaperSheet(Strings.of(context), widget.desk, widget.words),
    );
    if (paper != null && mounted) await _open(idOf(paper['id']));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final words = widget.words;
    final summary = mapOf(mapOf(widget.first['meta'])['summary']);

    if (summary['total'] == 0) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: widget.view.isEmpty
            ? StateBlock(
                state: LoadState.empty,
                title: strings('legal.document.emptyTitle'),
                body: strings('legal.document.emptyBody'),
              )
            : StateBlock(state: LoadState.empty, body: strings('legal.view.nothing')),
      );
    }

    String view(String name) => strings('legal.document.view.$name', {'n': words.horizon});
    String since(String key, String day) =>
        '${strings('legal.document.$key')} ${formats.date(day)}';

    return Padding(
      // The last row stays clear of the button that floats over the page.
      padding: const EdgeInsets.only(bottom: 64),
      child: SearchedList(
        named: 'legal.document',
        first: widget.first,
        ask: (filters, page) =>
            widget.desk.papers.documents({...widget.view, ...filters}, page: page),
        views: _views,
        viewName: view,
        figures: [
          (view: 'to_check', count: summary['awaiting_review'], tone: Urgency.warning),
          (view: 'lapsed', count: summary['lapsed'], tone: Urgency.danger),
          (view: 'lapsing', count: summary['lapsing'], tone: Urgency.warning),
          (view: 'current', count: summary['current'], tone: null),
          (view: 'on_hold', count: summary['on_hold'], tone: null),
        ],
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
        row: (row) => PaperRow(
          row,
          words: words,
          onTap: row['withheld'] == true ? null : () => _open(idOf(row['id'])),
        ),
        notes: (meta, rows) {
          final unscanned = rows.where((row) => row['scan_state'] == 'not_scanned').length;
          final waiting = rows.where((row) => row['scan_state'] == 'waiting').length;

          return [
            if (meta['parties_visible'] == false && rows.any((row) => row['masked'] == true))
              strings('legal.document.namesWithheldWhy'),
            ...leftOut(strings, 'legal.document', meta),
            if (unscanned > 0) strings.plural('legal.document.notScanned', unscanned),
            if (waiting > 0) strings.plural('legal.document.scanWaits', waiting),
          ];
        },
      ),
    );
  }
}
