/// Every paper of one legal entity: how many want something, and the list to find one in.
///
/// Each figure opens exactly the papers it counted, so nobody has to work out which filters it was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'document_rows.dart';
import 'document_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

typedef _Shelf = ({Json first, PaperWords words});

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

  Future<_Shelf> _shelf(Desk desk) async {
    final [first as Json, words as PaperWords] = await Future.wait<Object>([
      desk.papers.documents(const {}),
      PaperWords.of(desk),
    ]);

    return (first: first, words: words);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.documents,
      title: strings('legal.document.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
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
          AsyncSection<_Shelf>(
            load: () => _shelf(desk),
            panel: true,
            rows: 4,
            builder: (context, shelf) => _Register(key: _register, desk: desk, shelf: shelf),
          ),
        ];
      },
    );
  }
}

class _Register extends StatefulWidget {
  const _Register({super.key, required this.desk, required this.shelf});

  final Desk desk;
  final _Shelf shelf;

  @override
  State<_Register> createState() => _RegisterState();
}

class _RegisterState extends State<_Register> {
  final _list = GlobalKey();
  Map<String, String> _filters = const {};

  PaperWords get _words => widget.shelf.words;

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(key: name, :value) in filters.entries)
        if (value.isNotEmpty) name: value,
    },
  );

  /// The list a figure opens starts further down the page than the figure.
  void _show(Map<String, String> filters) {
    _narrow(filters);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final list = _list.currentContext;
      if (list == null || !list.mounted) return;
      Scrollable.ensureVisible(
        list,
        duration: MediaQuery.disableAnimationsOf(list)
            ? Duration.zero
            : const Duration(milliseconds: 220),
      );
    });
  }

  Future<void> _open(int id) async {
    await openPage<void>(context, DocumentScreen(desk: widget.desk, id: id));
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> add() async {
    final paper = await showSheet<Json>(
      context,
      addPaperSheet(Strings.of(context), widget.desk, _words),
    );
    if (paper != null && mounted) await _open(idOf(paper['id']));
  }

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('classification', strings('legal.document.kind'), _words.kinds(strings)),
          FormAsk.choice(
            'authority_id',
            strings('legal.document.authority'),
            PaperWords.named(strings, _words.authorities),
          ),
          FormAsk.choice('state', strings('legal.document.status'), [
            for (final state in _words.listed('states'))
              (state, strings('legal.document.state.$state'), null),
          ]),
          FormAsk.day('issued_from', strings('legal.document.issuedFrom')),
          FormAsk.day('issued_to', strings('legal.document.issuedTo')),
          FormAsk.day('expires_from', strings('legal.document.endsFrom')),
          FormAsk.day('expires_to', strings('legal.document.endsTo')),
        ],
      ),
    );
    if (answers != null) {
      _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
    }
  }

  String _viewName(Strings strings, String view) =>
      strings('legal.document.view.$view', {'n': _words.horizon});

  /// What the list is narrowed by, in words, beyond what its title says already.
  Map<String, String> _said(Strings strings, String? view) {
    final formats = formatsOf(context);
    String? words(String name, String value) => switch (name) {
      'classification' => _words.kind(strings, value),
      'authority_id' => nameOf(strings, _words.authority(value)),
      'state' => strings('legal.document.state.$value'),
      'issued_from' => '${strings('legal.document.issuedFrom')} ${formats.date(value)}',
      'issued_to' => '${strings('legal.document.issuedTo')} ${formats.date(value)}',
      'expires_from' => '${strings('legal.document.endsFrom')} ${formats.date(value)}',
      'expires_to' => '${strings('legal.document.endsTo')} ${formats.date(value)}',
      'expiry' => _viewName(strings, value),
      'awaiting_review' => _viewName(strings, 'to_check'),
      'held' => _viewName(strings, 'on_hold'),
      _ => null,
    };

    return {
      for (final MapEntry(key: name, :value) in _filters.entries)
        if (_views[view]?.containsKey(name) != true) name: ?words(name, value),
    };
  }

  List<String> _notes(Strings strings, Json meta, List<Json> rows) {
    final silent = (meta['not_searched_count'] as num?)?.toInt() ?? 0;
    final withheld = (meta['withheld_count'] as num?)?.toInt() ?? 0;
    final unscanned = rows.where((row) => row['scan_state'] == 'not_scanned').length;

    return [
      if (meta['parties_visible'] == false && rows.any((row) => row['masked'] == true))
        strings('legal.document.namesWithheldWhy'),
      if (silent > 0) strings.plural('legal.document.notSearched', silent),
      if (withheld > 0) strings.plural('legal.document.withheldCount', withheld),
      if (unscanned > 0) strings.plural('legal.document.notScanned', unscanned),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final first = widget.shelf.first;
    final summary = mapOf(mapOf(first['meta'])['summary']);
    final papers = widget.desk.papers;
    final view = viewOf(_views, _filters);

    Figure figure(String name, String count, {Color? tone}) {
      final metric = counted(summary[count]);

      return Figure(
        _viewName(strings, name),
        metric,
        kind: MetricKind.count,
        tone: tone,
        onTap: metric.decimal?.isZero ?? true ? null : () => _show(_views[name]!),
      );
    }

    if (summary['total'] == 0) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.document.emptyTitle'),
          body: strings('legal.document.emptyBody'),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FigureStrip(
          figures: [
            figure('to_check', 'awaiting_review', tone: colors.warning),
            figure('lapsed', 'lapsed', tone: colors.negative),
            figure('lapsing', 'lapsing', tone: colors.warning),
            figure('current', 'current'),
            figure('on_hold', 'on_hold'),
          ],
        ),
        const SizedBox(height: 16),
        SearchField(
          label: strings('legal.document.search'),
          hint: strings('legal.document.searchHint'),
          value: _filters['q'] ?? '',
          onChanged: (words) => _narrow({..._filters, 'q': words}),
        ),
        const SizedBox(height: 10),
        NarrowedBy(
          said: _said(strings, view),
          onMore: _more,
          onDrop: (name) => _narrow({
            ..._filters,
            name: '',
            // Asked for together with it by the figure, and never named on its own.
            if (name == 'expiry') 'authoritative_expiry': '',
          }),
        ),
        const SizedBox(height: 14),
        FoundList(
          key: _list,
          title: view != null
              ? _viewName(strings, view)
              : strings(_filters.isEmpty ? 'legal.document.all' : 'legal.document.found'),
          onAll: _filters.isEmpty ? null : () => _narrow(const {}),
          all: strings('legal.document.showAll'),
          child: AsyncSection<Json>(
            key: ValueKey(_filters.toString()),
            initial: _filters.isEmpty ? first : null,
            load: () => papers.documents(_filters),
            rows: 4,
            builder: (context, answer) => listOf(answer['data']).isEmpty
                ? Padding(
                    padding: const EdgeInsets.fromLTRB(16, 20, 16, 28),
                    child: StateBlock(
                      state: LoadState.empty,
                      title: strings('legal.document.noMatchTitle'),
                      body: strings('legal.document.noMatchBody'),
                    ),
                  )
                : PagedRows(
                    first: answer,
                    page: (page) => papers.documents(_filters, page: page),
                    row: (row) => PaperRow(
                      row,
                      words: _words,
                      onTap: row['withheld'] == true ? null : () => _open(idOf(row['id'])),
                    ),
                    notes: (rows) => _notes(strings, mapOf(answer['meta']), rows),
                  ),
          ),
        ),
        // The last row stays clear of the button that floats over the page.
        const SizedBox(height: 64),
      ],
    );
  }
}
