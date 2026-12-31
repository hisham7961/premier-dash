/// The Reports Centre — مركز التقارير.
///
/// A catalogue of declared reports and one of them open. An analytical report is a question
/// for the same engine the dashboard uses, so the same figure cannot differ between the two
/// screens; a record report is a table of columns the server declared, with the ones this
/// reader may not see dropped from the header as well as from the rows.
///
/// A report whose source records were never imported is still listed, marked, and says why
/// when opened — the alternative is a report that silently returns nothing, which reads as
/// "no business this period".
///
/// Until one is chosen the page is the catalogue: the way to find one, and the shelves. Once one is open its paper leads,
/// what it is asked for stands in the one line over it, and what can be done with it is at the thumb.
///
/// A setup can be kept and a report can be asked to arrive on its own. Both store
/// configuration the server validates against the catalogue, never a query and never an
/// answer, and both re-resolve the report's permission every time they run.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../core/money.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart';
import '../../models/duties.dart' show saidOf;
import '../../models/json.dart';
import '../../models/papers.dart' show Json, inLanguage, rowsOf, together;
import '../../models/reports.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/analysis.dart';
import '../widgets/choice_menu.dart';
import '../widgets/file_needs.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart' show MoneyText, ProseText, ScreenTitle, isolated;
import '../widgets/report_tables.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'legal/legal_links.dart';
import 'record_detail_screens.dart';

/// The cadences that name a day of the month: the quarter's first month, and January.
const _onADayOfTheMonth = ['monthly', 'quarterly', 'annual'];

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key, required this.auth, required this.filters, this.opening});

  final AuthController auth;
  final FiltersController filters;

  /// A report to open on arrival, when the reader came here from somewhere that named one.
  final String? opening;

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  /// Whether a report can be sent out on a schedule by this reader.
  bool get _mayDeliver => widget.auth.user?.closedPart('reports', 'schedules') == null;

  ReportInfo? _report;
  ReportAnswer? _answer;
  ApiException? _error;
  bool _running = false;

  /// The saved setup being read, if any. It stays open until a plain report is picked, so
  /// paging and re-sorting inside one keep going through the saved endpoint — which checks
  /// the report's permission again on every call.
  int? _openedSaved;

  String? _grouping;
  String? _grain;
  String? _sort;
  String? _direction;
  String _view = 'table';
  int _page = 1;
  int _perPage = 25;

  String? _exporting;

  /// Record rows gathered so far. A phone pages by adding to the list rather than by
  /// replacing it, so "load more" keeps what the reader has already scrolled past.
  final List<Map<String, dynamic>> _rows = [];

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_onFilters);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_onFilters);
    super.dispose();
  }

  void _onFilters() {
    if (_report != null) {
      _page = 1;
      _run();
    }
  }

  /// The setup on screen, as the server stores one. Not the page number: a page is where
  /// the reader got to, not what they asked for.
  Map<String, dynamic> get _definition {
    final filters = widget.filters;
    final grain = _grain ?? _answer?.grain;
    final custom =
        filters.preset == 'custom' && filters.customStart != null && filters.customEnd != null;

    return {
      'report': _report!.id,
      if (_grouping != null) 'dimensions': [_grouping!],
      'grain': ?grain,
      if (_report!.respondsToTax) 'tax': filters.tax,
      if (_sort != null) ...{'sort': _sort, 'direction': _direction ?? 'desc'},
      'per_page': _perPage,
      'visualisation': _view,
      'range': filters.preset,
      if (custom) ...{
        'start': Formats.apiDate(filters.customStart!),
        'end': Formats.apiDate(filters.customEnd!),
      },
    };
  }

  Map<String, dynamic> get _query => {
    ...widget.filters.analyticsQuery,
    'page': _page,
    'per_page': _perPage,
    if (_sort != null) ...{'sort': _sort, 'direction': _direction ?? 'desc'},
    if (_grouping != null) 'dimensions': [_grouping],
    if (_grain != null) 'grain': _grain,
  };

  /// Puts a stored setup back on the screen, period included, so the filter above the
  /// report agrees with the figures under it.
  void _adopt(Map<String, dynamic> definition, ReportInfo entry) {
    _report = entry;
    _page = 1;
    _grouping = ((definition['dimensions'] as List?) ?? const []).firstOrNull?.toString();
    _grain = definition['grain'] as String?;
    _sort = definition['sort'] as String?;
    _direction = definition['direction'] as String?;
    _perPage = definition['per_page'] as int? ?? 25;
    _view = '${definition['visualisation'] ?? _defaultView(entry)}';

    final tax = definition['tax'] as String?;
    if (tax != null) widget.filters.setTax(tax);

    final range = definition['range'] as String?;
    final start = DateTime.tryParse('${definition['start']}');
    final end = DateTime.tryParse('${definition['end']}');
    if (range == 'custom' && start != null && end != null) {
      widget.filters.setCustom(start, end);
    } else if (range != null && range != 'custom') {
      widget.filters.setPreset(range);
    }
  }

  /// A series opens as the shape it makes; a ranking opens as its figures. A bar chart with
  /// no values on it sends the reader to the axis to estimate what they came to read.
  String _defaultView(ReportInfo entry) => entry.isRecords
      ? 'table'
      : (entry.autoGrain || entry.grain != null ? entry.visualisation : 'table');

  void _open(ReportInfo entry) {
    setState(() {
      _openedSaved = null;
      _report = entry;
      _answer = null;
      _rows.clear();
      _error = null;
      _page = 1;
      _grouping = null;
      _grain = null;
      _sort = null;
      _direction = null;
      // A statement is read whole: its headings and the totals under them belong together.
      _perPage = entry.shape == ReportShape.statement ? 100 : 25;
      _view = _defaultView(entry);
    });
    _run();
  }

  Future<void> _run() async {
    final report = _report;
    if (report == null) return;

    setState(() {
      _running = true;
      _error = null;
    });

    try {
      final saved = _openedSaved;
      final answer = saved == null
          ? await widget.auth.reports.run(report.id, _query)
          : await widget.auth.reports.runSaved(saved, _query);
      if (!mounted) return;
      setState(() {
        if (_page == 1) _rows.clear();
        _rows.addAll(answer.rows);
        _answer = answer;
        _running = false;
      });
    } on ApiException catch (cause) {
      if (!mounted) return;
      setState(() {
        _error = cause;
        _running = false;
        // Figures of the period before would stand under the one just chosen.
        if (_page == 1) {
          _answer = null;
          _rows.clear();
        }
      });
    }
  }

  String _said(ApiException cause) =>
      inLanguage(Strings.of(context), cause.payload['message'], cause.payload['message_ar']) ??
      cause.message;

  /// Opens the document a row came from. Null where there is none, or this reader may not see it.
  VoidCallback? _opens(Json row) {
    final source = mapOf(row['source']);
    if (source['type'] == 'page') {
      return legalLink(
        context,
        source['page'] as String?,
        auth: widget.auth,
        filters: widget.filters,
      );
    }
    if (source['type'] != 'invoice' || !widget.auth.opensPage('invoice')) {
      return null;
    }

    return () => openPage<void>(
      context,
      RecordDetailScreen.invoice(
        auth: widget.auth,
        id: source['id'] as int,
        title: '${row['entry'] ?? row['document'] ?? row['line'] ?? ''}',
        filters: widget.filters,
      ),
    );
  }

  // ---------------------------------------------------------------- the catalogue

  void _pickReport(ReportsCatalogue catalogue) => openSheet<void>(
    context,
    title: Strings.of(context)('reports.pickTitle'),
    half: 0.86,
    builder: (sheet) => _Shelves(
      catalogue,
      chosen: _report?.id,
      onOpen: (entry) {
        Navigator.of(sheet).pop();
        _open(entry);
      },
    ),
  );

  // ---------------------------------------------------------------- saved setups

  Future<void> _openSaved(List<ReportCategory> categories) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final everyReport = [for (final category in categories) ...category.reports];

    await openSheet<void>(
      context,
      title: strings('reports.savedTitle'),
      builder: (sheet) => StatefulBuilder(
        builder: (context, refresh) => FutureBuilder<List<SavedReportSetup>>(
          future: widget.auth.reports.saved(),
          builder: (context, snapshot) {
            if (!snapshot.hasData) return Shape.rows(4);

            final setups = snapshot.data!;
            if (setups.isEmpty) {
              return Blank(
                title: strings('reports.noSaved'),
                body: strings('reports.noSavedBody'),
                sign: Signs.bookmark,
              );
            }

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final setup in setups)
                  Row(
                    children: [
                      Expanded(
                        child: EntryRow(
                          name: setup.name,
                          about: formats.facts([
                            everyReport
                                    .where((r) => r.id == setup.report)
                                    .map((r) => r.name(arabic))
                                    .firstOrNull ??
                                setup.report,
                            if (!setup.mine && setup.author != null)
                              strings('reports.sharedBy', {'name': setup.author}),
                            if (setup.lastRunAt != null)
                              strings('reports.lastRun', {
                                'when': formats.dateTime(setup.lastRunAt),
                              }),
                          ]),
                          goesOn: true,
                          onTap: () {
                            final entry = everyReport
                                .where((r) => r.id == setup.report)
                                .firstOrNull;
                            if (entry == null) return;
                            Navigator.of(context).pop();
                            setState(() {
                              _adopt(setup.definition, entry);
                              _openedSaved = setup.id;
                              _answer = null;
                              _rows.clear();
                            });
                            _run();
                          },
                        ),
                      ),
                      if (setup.mine)
                        RoundAct(
                          Signs.trash,
                          says: strings('app.delete'),
                          ink: context.shades.critical,
                          onPressed: () async {
                            await widget.auth.reports.removeSaved(setup.id);
                            refresh(() {});
                          },
                        ),
                    ],
                  ),
              ],
            );
          },
        ),
      ),
    );
  }

  Future<void> _save() async {
    final strings = Strings.of(context);
    final kept = await openSheet<({String name, String note, bool isShared})>(
      context,
      title: strings('reports.saveTitle'),
      about: strings('reports.saveNote'),
      fits: true,
      builder: (sheet) => _KeepForm(name: _report?.name(strings.isArabic) ?? ''),
    );
    if (kept == null || !mounted) return;

    try {
      await widget.auth.reports.save(
        name: kept.name,
        description: kept.note.isEmpty ? null : kept.note,
        shared: kept.isShared,
        definition: _definition,
      );
      if (!mounted) return;
      _say(strings('reports.savedOk'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(_said(cause));
    }
  }

  // ---------------------------------------------------------------- deliveries

  Future<void> _openSchedules() async {
    final strings = Strings.of(context);

    await openSheet<void>(
      context,
      title: strings('reports.deliveriesTitle'),
      builder: (sheet) => StatefulBuilder(
        builder: (context, refresh) => FutureBuilder<List<ReportScheduleRow>>(
          future: widget.auth.reports.schedules(),
          builder: (context, snapshot) {
            if (!snapshot.hasData) return Shape.rows(4);

            final rows = snapshot.data!;
            if (rows.isEmpty) {
              return Blank(
                title: strings('reports.noDeliveries'),
                body: strings('reports.noDeliveriesBody'),
                sign: Signs.send,
              );
            }

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final row in rows)
                  _Delivery(
                    row,
                    onToggle: () async {
                      await widget.auth.reports.schedule(
                        id: row.id,
                        name: row.name,
                        format: row.format,
                        cadence: row.cadence,
                        hour: row.hour,
                        weekday: row.weekday,
                        dayOfMonth: row.dayOfMonth,
                        enabled: !row.enabled,
                        definition: row.definition,
                      );
                      refresh(() {});
                    },
                    onRemove: () async {
                      await widget.auth.reports.removeSchedule(row.id);
                      refresh(() {});
                    },
                  ),
              ],
            );
          },
        ),
      ),
    );
  }

  Future<void> _schedule() async {
    final strings = Strings.of(context);
    final report = _report;
    if (report == null) return;

    final set = await openSheet<_Rhythm>(
      context,
      title: strings('reports.scheduleTitle'),
      about: strings('reports.scheduleNote', {'report': report.name(strings.isArabic)}),
      half: 0.86,
      builder: (sheet) => _DeliverForm(report),
    );
    if (set == null || !mounted) return;

    try {
      await widget.auth.reports.schedule(
        name: set.name,
        format: set.format,
        cadence: set.cadence,
        hour: set.hour,
        weekday: set.cadence == 'weekly' ? set.weekday : null,
        dayOfMonth: _onADayOfTheMonth.contains(set.cadence) ? set.day : null,
        definition: _definition,
      );
      if (!mounted) return;
      _say(strings('reports.scheduleSaved'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(_said(cause));
    }
  }

  // ---------------------------------------------------------------- export

  Future<void> _export(String format) async {
    final strings = Strings.of(context);
    setState(() => _exporting = format);

    try {
      final filters = widget.filters;
      await widget.auth.exports.run(
        report: _report!.id,
        format: format,
        range: filters.preset,
        from: filters.customStart == null ? null : Formats.apiDate(filters.customStart!),
        to: filters.customEnd == null ? null : Formats.apiDate(filters.customEnd!),
        currency: filters.currency,
      );
      if (!mounted) return;
      _say(strings('reports.exportQueued'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(_said(cause));
    } finally {
      if (mounted) setState(() => _exporting = null);
    }
  }

  void _say(String message) => toast(context, message);

  /// In which file it is taken. With one there is nothing to choose.
  Future<void> _takeFile(ReportAnswer answer) async {
    if (answer.formats.length == 1) return _export(answer.formats.single);
    final format = await openSheet<String>(
      context,
      title: Strings.of(context)('reports.export'),
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in answer.formats)
            ChoiceRow(
              one.toUpperCase(),
              isChosen: false,
              onTap: () => Navigator.of(sheet).pop(one),
            ),
        ],
      ),
    );
    if (format != null && mounted) await _export(format);
  }

  Future<void> _choose({
    required String title,
    required String value,
    required List<(String, String)> options,
    required ValueChanged<String> onChosen,
  }) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: title,
      value: value,
      choices: [for (final (id, name) in options) (id, name, null)],
    );
    if (chosen != null && mounted) onChosen(chosen);
  }

  // ---------------------------------------------------------------- the screen

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final report = _report;

    return CenterLight(
      HouseCenter.sales,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('reports.title')),
          actions: [
            // Asked about the report that is open, not about the page. A report with no data behind it here is not worth
            // asking about.
            if (report != null && _answer?.available != false)
              AskAboutButton(
                key: ValueKey(report.id),
                auth: widget.auth,
                filters: widget.filters,
                compact: true,
                subject: AskSubject(
                  kind: AskSubject.report,
                  id: report.id,
                  label: report.name(strings.isArabic),
                ),
              ),
            FilterButton(filters: widget.filters),
          ],
        ),
        body: AsyncView<ReportsCatalogue>(
          skeleton: const PageShape(),
          load: () async {
            final catalogue = await widget.auth.reports.catalogue(widget.filters.analyticsQuery);
            final opening = widget.opening;
            if (opening != null && _report == null) {
              final entry = [for (final c in catalogue.categories) ...c.reports]
                  .where((r) => r.id == opening)
                  .firstOrNull;
              if (entry != null) {
                WidgetsBinding.instance.addPostFrameCallback((_) => _open(entry));
              }
            }
            return catalogue;
          },
          builder: (context, catalogue, state) =>
              report == null ? _catalogue(context, catalogue) : _paper(context, catalogue, report),
        ),
      ),
    );
  }

  /// Nothing is open yet: the shelves are the page.
  Widget _catalogue(BuildContext context, ReportsCatalogue catalogue) {
    final strings = Strings.of(context);

    return PageBody(
      hasSides: true,
      pieces: [
        _Shelves(
          catalogue,
          onOpen: _open,
          isPage: true,
          beside: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Tile(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    EntryRow(
                      name: strings('reports.savedTitle'),
                      lead: const Icon(Signs.bookmark, size: 20),
                      goesOn: true,
                      onTap: () => _openSaved(catalogue.categories),
                    ),
                    if (_mayDeliver)
                      EntryRow(
                        name: strings('reports.deliveriesTitle'),
                        lead: const Icon(Signs.send, size: 20),
                        goesOn: true,
                        onTap: _openSchedules,
                      ),
                  ],
                ),
              ),
              if (!_mayDeliver)
                ClosedSection(auth: widget.auth, page: 'reports', part: 'schedules'),
            ],
          ),
        ),
      ],
    );
  }

  Widget _paper(BuildContext context, ReportsCatalogue catalogue, ReportInfo report) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final answer = _answer;
    final isAnswered = answer != null && answer.available;
    final mayTake = report.fileNeeds == null && (widget.auth.user?.can('reports.export') ?? false);
    final grain = _grain ?? answer?.grain ?? '';
    final views = (answer?.grain != null || report.autoGrain)
        ? const ['table', 'line', 'area']
        : const ['table', 'bar', 'donut'];
    final own = report.dimensions
        .map((one) => strings.or('dimension.$one', one))
        .join(arabic ? '، ' : ', ');

    return PageBody(
      hasSides: true,
      scope: ScopeLine([
        ScopePick(
          label: strings('reports.catalogue'),
          value: report.name(arabic),
          onTap: () => _pickReport(catalogue),
        ),
        // Only the swaps this report declares. The server drops anything else, so offering more would be a promise the
        // answer does not keep.
        if (report.optionalDimensions.isNotEmpty)
          ScopePick(
            label: strings('reports.grouping'),
            value: _grouping == null ? own : strings.or('dimension.$_grouping', _grouping!),
            onTap: () => _choose(
              title: strings('reports.grouping'),
              value: _grouping ?? '',
              options: [
                ('', own),
                for (final one in report.optionalDimensions)
                  (one, strings.or('dimension.$one', one)),
              ],
              onChosen: (value) {
                setState(() {
                  _grouping = value.isEmpty ? null : value;
                  _page = 1;
                });
                _run();
              },
            ),
          ),
        if (report.takesGrain)
          ScopePick(
            label: strings('reports.bucket'),
            value: grain.isEmpty ? '—' : strings.or('grain.$grain', grain),
            onTap: () => _choose(
              title: strings('reports.bucket'),
              value: grain,
              options: [
                for (final one in const ['day', 'week', 'month', 'quarter', 'year'])
                  (one, strings.or('grain.$one', one)),
              ],
              onChosen: (value) {
                setState(() {
                  _grain = value;
                  _page = 1;
                });
                _run();
              },
            ),
          ),
        if (!report.isRecords)
          ScopePick(
            label: strings('reports.viewLabel'),
            value: strings('explorer.view.$_view'),
            onTap: () => _choose(
              title: strings('reports.viewLabel'),
              value: _view,
              options: [for (final one in views) (one, strings('explorer.view.$one'))],
              onChosen: (value) => setState(() => _view = value),
            ),
          ),
      ]),
      cautions: [
        // Which of the figures the tax switch cannot move. A gross revenue stood beside a net margin with nothing to say
        // they were on different sides of tax: it is a caution about reading the row, not a note about how it was built.
        if (answer?.staysNet(arabic) case final said?) Caution(title: said),
        // A column this reader's role does not open, named rather than silently absent. Empty for anyone holding the
        // permission, so the owner sees nothing new.
        if (answer != null)
          for (final said in answer.withheldSaid(strings, arabic))
            Caution(title: said, news: News.calm, sign: Signs.lock),
      ],
      doings: [
        if (mayTake && isAnswered && answer.formats.isNotEmpty)
          Doing(
            strings('reports.export'),
            Signs.download,
            _exporting == null ? () => _takeFile(answer) : null,
            isUnderWay: _exporting != null,
          ),
        Doing(
          strings('reports.saveSetup'),
          Signs.bookmarkAdd,
          answer?.available == false ? null : _save,
        ),
        if (_mayDeliver && report.fileNeeds == null)
          Doing(
            strings('reports.deliver'),
            Signs.clock,
            answer?.available == false ? null : _schedule,
          ),
        Doing(
          strings('reports.savedTitle'),
          Signs.bookmark,
          () => _openSaved(catalogue.categories),
        ),
        if (_mayDeliver) Doing(strings('reports.deliveriesTitle'), Signs.send, _openSchedules),
      ],
      pieces: [
        Sides([
          if (answer != null && !answer.available)
            // A report its sources cannot answer shows the reason and nothing else: an empty table under it would say
            // the same thing a second time, as a zero.
            Tile(
              child: Blank(
                title: strings('reports.unavailableHere'),
                body: answer.why(arabic) ?? strings('reports.unavailable'),
                sign: Signs.info,
              ),
            )
          else if (_running && _page == 1)
            const LeadShape()
          else ...[
            if (answer != null) ..._answered(answer, strings),
            if (_error case final cause?)
              Tile(
                child: Blank(
                  title: _said(cause),
                  sign: Signs.alert,
                  room: Room.row,
                  act: Again(strings('app.retry'), onPressed: _run),
                ),
              ),
          ],
          if (answer != null) Aside(_how(context, report, answer)),
          if (!_mayDeliver)
            Aside(ClosedSection(auth: widget.auth, page: 'reports', part: 'schedules')),
        ]),
      ],
    );
  }

  /// What came back. A question that is counted leads with its figure; a paper leads by itself.
  List<Widget> _answered(ReportAnswer answer, Strings strings) {
    if (answer.analysis case final analysis? when !answer.isRecords) {
      final leads = AnalysisLead.isFor(analysis);
      // Drawn over its days in the leading tile, it is read by its days under it.
      final isDrawn = leads && AnalysisBlock.isCourse(analysis, _view);

      return [
        if (leads) AnalysisLead(result: analysis),
        Tile(
          child: AnalysisBlock(
            result: analysis,
            view: isDrawn ? 'table' : _view,
            first: 12,
            showTotals: !leads,
          ),
        ),
      ];
    }
    if (!answer.isRecords) return const [];
    if (_rows.isEmpty) {
      return [Tile(child: Blank(title: strings('reports.noRows')))];
    }
    final shape = shapeOf(answer.columns);

    return [
      switch (shape) {
        ReportShape.statement => StatementView(columns: answer.columns, rows: _rows, opens: _opens),
        ReportShape.ledger => LedgerView(columns: answer.columns, rows: _rows, opens: _opens),
        ReportShape.records => _RecordList(
          answer: answer,
          rows: _rows,
          oneCompany: widget.filters.companyIds.length == 1,
          opens: _opens,
        ),
      },
      if (shape != ReportShape.statement || _rows.length < answer.total)
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: ProseText(
            strings('reports.showingOf', {'shown': '${_rows.length}', 'total': '${answer.total}'}),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ),
      if (answer.currentPage < answer.lastPage)
        Act(
          strings(_running ? 'app.loading' : 'app.more'),
          isWide: true,
          isUnderWay: _running,
          onPressed: _running
              ? null
              : () {
                  setState(() => _page = answer.currentPage + 1);
                  _run();
                },
        ),
    ];
  }

  /// What the report measures and how, when it was run, and why it cannot be taken in a file where it cannot.
  Widget _how(BuildContext context, ReportInfo report, ReportAnswer answer) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final notes = [
      ?report.about(arabic),
      for (final said in answer.remarks) '${said[arabic ? 'ar' : 'en']}',
      ?answer.how(arabic),
      ...answer.caveats(arabic),
    ];

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FoldRow(
            // The rows above carry how their own figures were counted, under that name.
            name: answer.generatedAt == null
                ? strings('statistics.howCounted')
                : strings('reports.generated', {'at': formats.dateTime(answer.generatedAt)}),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [for (final note in notes) ProseText(note, style: context.type.bodySmall)],
            ),
          ),
          if (report.fileNeeds != null) FileNeeds(report.fileNeeds),
        ],
      ),
    );
  }
}

/// Every report there is, on the shelf it belongs to, and a way to find one by its words.
class _Shelves extends StatefulWidget {
  const _Shelves(
    this.catalogue, {
    required this.onOpen,
    this.chosen,
    this.beside,
    this.isPage = false,
  });

  final ReportsCatalogue catalogue;
  final ValueChanged<ReportInfo> onOpen;

  /// The one that is open.
  final String? chosen;

  /// What is no report and stands with them: what was kept, and what arrives by itself.
  final Widget? beside;

  /// It is the page itself and no sheet over one.
  final bool isPage;

  @override
  State<_Shelves> createState() => _ShelvesState();
}

class _ShelvesState extends State<_Shelves> {
  final _words = TextEditingController();

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  bool _has(String text) => text.toLowerCase().contains(_words.text.trim().toLowerCase());

  bool _isFound(ReportInfo one) =>
      _words.text.trim().isEmpty ||
      _has(one.label) ||
      _has(one.labelAr) ||
      _has(one.about(true) ?? '') ||
      _has(one.about(false) ?? '');

  Widget _row(BuildContext context, ReportInfo entry, String? about) => EntryRow(
    name: entry.name(Strings.of(context).isArabic),
    about: about,
    lead: entry.id == widget.chosen
        ? Icon(Signs.check, size: 18, color: context.shades.good)
        : null,
    onTap: () => widget.onOpen(entry),
  );

  Widget _closedShelves(
    BuildContext context,
    List<({ReportCategory category, List<Json> closed, List<ReportInfo> reports})> standing,
  ) {
    final arabic = Strings.of(context).isArabic;

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in standing)
            FoldRow(
              key: ValueKey(one.category.name(false)),
              name: one.category.name(arabic),
              figureText:
                  '${[for (final entry in one.reports) entry.id, for (final group in one.closed) ...rowsOf(group['reports'])].length}',
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (one.category.said(arabic) case final said?)
                    ProseText(said, style: context.type.bodySmall),
                  _shelf(context, one.reports, one.closed),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _shelf(BuildContext context, List<ReportInfo> reports, List<Json> closed) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ShortList([
          for (final entry in reports)
            if (entry.available) _row(context, entry, entry.about(arabic)),
        ], first: 40),
        // Those that cannot be answered here, together by what they lack, which is said once for all of them.
        for (final why in {
          for (final entry in reports)
            if (!entry.available) entry.why(arabic) ?? '',
        })
          FoldRow(
            name: strings('reports.unavailable'),
            about: together(strings, [
              for (final entry in reports)
                if (!entry.available && (entry.why(arabic) ?? '') == why) entry.name(arabic),
            ]),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (why.isNotEmpty) ProseText(why, style: context.type.bodySmall),
                for (final entry in reports)
                  if (!entry.available && (entry.why(arabic) ?? '') == why)
                    _row(context, entry, null),
              ],
            ),
          ),
        // Those that need another permission stand on the shelf they belong to, with what opens them said once.
        for (final group in closed)
          FoldRow(
            name: strings('reports.notOpen'),
            about: together(strings, [
              for (final entry in rowsOf(group['reports']))
                '${arabic ? entry['label_ar'] : entry['label']}',
            ]),
            within: (context) =>
                ProseText(saidOf(strings, group['needs']) ?? '', style: context.type.bodySmall),
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final isLooking = _words.text.trim().isNotEmpty;
    final find = FindField(
      says: strings('app.search'),
      controller: _words,
      ground: widget.isPage ? Ground.raised(context) : null,
      onChanged: (_) => setState(() {}),
    );
    final standing = [
      for (final category in widget.catalogue.categories)
        if ((
              reports: category.reports.where(_isFound).toList(),
              closed: isLooking ? const <Json>[] : category.closed,
            )
            case final own when own.reports.isNotEmpty || own.closed.isNotEmpty)
          (category: category, reports: own.reports, closed: own.closed),
    ];
    final shelves = [
      for (final one in standing)
        Tile(
          title: one.category.name(arabic),
          about: one.category.said(arabic),
          padding: widget.isPage ? Tile.room : const EdgeInsets.symmetric(vertical: Space.three),
          rank: widget.isPage ? Rank.usual : Rank.quiet,
          child: _shelf(context, one.reports, one.closed),
        ),
    ];
    // Beside each other where the window has two columns, on one piece on a phone.
    final isWide = widget.isPage && MediaQuery.sizeOf(context).width >= Sides.window;
    final halves = isWide && standing.length > 3
        ? [
            standing.take((standing.length / 2).ceil()).toList(),
            standing.skip((standing.length / 2).ceil()).toList(),
          ]
        : [standing];
    final none = Blank(title: strings('definitions.noMatch'), sign: Signs.search, room: Room.row);

    if (!widget.isPage) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [find, if (shelves.isEmpty) none, ...shelves],
      );
    }

    return Sides([
      Tile(
        rank: Rank.lead,
        title: strings('reports.pickTitle'),
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              FindField(
                says: strings('app.search'),
                controller: _words,
                ground: Ground.raised(context),
                onChanged: (_) => setState(() {}),
              ),
              ProseText(
                strings('reports.pickBody'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            ],
          ),
        ),
      ),
      if (widget.beside case final beside? when !isLooking) Aside(beside),
      if (shelves.isEmpty) Tile(child: none),
      // At rest every shelf is in sight with what stands on it, and opens where it is. What is looked for by
      // its words lies open.
      if (!isLooking && standing.isNotEmpty)
        for (final (at, half) in halves.indexed)
          if (at == 0) _closedShelves(context, half) else Aside(_closedShelves(context, half))
      else
        for (final (at, one) in shelves.indexed) at.isEven ? one : Aside(one),
    ]);
  }
}

/// A record report on a phone: a row for each, with the figure it is about at its end and the rest of what it says
/// under its name. It is no table scrolled sideways.
class _RecordList extends StatelessWidget {
  const _RecordList({
    required this.answer,
    required this.rows,
    required this.oneCompany,
    required this.opens,
  });

  final ReportAnswer answer;
  final List<Json> rows;

  /// One company is chosen. A column naming it would say the same words on every row.
  final bool oneCompany;
  final VoidCallback? Function(Json row) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);

    // One column names the row. Which four are said with it is decided by what they are, not where they fall: see
    // `HandsetColumns`.
    final columns = HandsetColumns.of([
      for (final column in answer.columns)
        if (!oneCompany || column.id != 'company') column,
    ]);
    final lead = columns.lead;
    final figure =
        columns.shown.where((one) => one.type == 'money').firstOrNull ??
        columns.shown.where((one) => one.isNumeric).firstOrNull;
    // A state is a word with a sign of its own, and there is one place for it.
    final state = columns.shown.where((one) => one.type == 'status').firstOrNull;

    String? currencyOf(ReportColumn column, Json row) => columns.showsCurrencyFor(column)
        ? null
        : (column.currencyFrom == null ? null : row[column.currencyFrom]?.toString()) ??
              answer.currency;
    String said(ReportColumn column, Json row) {
      final value = cellOf(row, column.id, arabic);
      if (value == null) return '—';

      return switch (column.type) {
        'date' => formats.date('$value'),
        'status' => strings.or('status.${column.statusSet}.$value', '$value'),
        'money' => isolated(
          '${formats.money(Decimal.tryParse('$value'), decimals: decimalsOf([value], fallback: 0))}'
                  ' ${currencyOf(column, row) ?? ''}'
              .trim(),
        ),
        _ when column.isNumeric => isolated(
          formats.money(Decimal.tryParse('$value'), decimals: decimalsOf([value], fallback: 0)),
        ),
        _ => isolated('$value'),
      };
    }

    // Words stand in a row without the name of their column. All rows have the names in common: said once over them.
    bool isWords(ReportColumn column) => column.type == 'text' || column.type == 'dimension';
    final names = formats.facts([
      if (lead != null) lead.name(arabic),
      for (final column in columns.shown)
        if (column != figure && (column == state || isWords(column))) column.name(arabic),
    ]);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            DefaultTextStyle.merge(
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  Expanded(flex: 2, child: Text(names)),
                  if (figure != null)
                    Expanded(child: Text(figure.name(arabic), textAlign: TextAlign.end)),
                ],
              ),
            ),
            for (final row in rows)
              EntryRow(
                name: switch (lead) {
                  null => '—',
                  _ when lead.type == 'text' => '${cellOf(row, lead.id, arabic) ?? '—'}',
                  _ => said(lead, row),
                },
                about: formats.facts([
                  for (final column in columns.shown)
                    if (column != figure && column != state)
                      // What a total does not add up is not missing from it.
                      if (row['level'] != 'total' || row[column.id] != null)
                        isWords(column)
                            ? said(column, row)
                            : '${column.name(arabic)} ${said(column, row)}',
                ]),
                state: state == null || row[state.id] == null
                    ? null
                    : NewsMark(said(state, row), news: News.calm),
                figure: figure == null || (row['level'] == 'total' && row[figure.id] == null)
                    ? null
                    : MoneyText(
                        cellOf(row, figure.id, arabic),
                        currency: figure.type == 'money' ? currencyOf(figure, row) : null,
                        decimals: decimalsOf([row[figure.id]], fallback: 0),
                        style: EntryRow.figureStyle(context),
                      ),
                goesOn: opens(row) != null,
                onTap: opens(row),
              ),
          ],
        ),
      ),
    );
  }
}

/// The name a setup is kept under, what it is for, and whether colleagues may open it.
class _KeepForm extends StatefulWidget {
  const _KeepForm({required this.name});

  final String name;

  @override
  State<_KeepForm> createState() => _KeepFormState();
}

class _KeepFormState extends State<_KeepForm> {
  late final _name = TextEditingController(text: widget.name);
  final _note = TextEditingController();
  bool _isShared = false;

  @override
  void dispose() {
    _name.dispose();
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        NamedField(
          strings('reports.saveName'),
          child: TextField(
            controller: _name,
            maxLength: 120,
            decoration: const InputDecoration(counterText: ''),
            onChanged: (_) => setState(() {}),
          ),
        ),
        NamedField(
          strings('reports.saveDescription'),
          isAsked: false,
          child: TextField(
            controller: _note,
            maxLength: 500,
            maxLines: 2,
            decoration: const InputDecoration(counterText: ''),
          ),
        ),
        SwitchListTile(
          value: _isShared,
          contentPadding: EdgeInsets.zero,
          title: Text(strings('reports.shareIt')),
          subtitle: Text(strings('reports.shareNote'), style: context.type.bodySmall),
          onChanged: (value) => setState(() => _isShared = value),
        ),
        Act(
          strings('app.save'),
          kind: ActKind.main,
          isWide: true,
          onPressed: _name.text.trim().isEmpty
              ? null
              : () => Navigator.of(context)
                    .pop((name: _name.text.trim(), note: _note.text.trim(), isShared: _isShared)),
        ),
      ],
    );
  }
}

typedef _Rhythm = ({String name, String format, String cadence, int hour, int weekday, int day});

/// How a report arrives by itself: in which file, how often, on which day and at what hour.
class _DeliverForm extends StatefulWidget {
  const _DeliverForm(this.report);

  final ReportInfo report;

  @override
  State<_DeliverForm> createState() => _DeliverFormState();
}

class _DeliverFormState extends State<_DeliverForm> {
  TextEditingController? _name;

  // PDF unless the report cannot produce one: a delivered file is read rather than reopened in a spreadsheet, and only
  // the PDF carries the period, the currency and the methodology on the page with the figures.
  late String _format = widget.report.formats.contains('pdf')
      ? 'pdf'
      : (widget.report.formats.firstOrNull ?? 'pdf');
  String _cadence = 'monthly';
  int _hour = 7;
  int _weekday = 0;
  int _day = 1;

  @override
  void dispose() {
    _name?.dispose();
    super.dispose();
  }

  Future<void> _pick(
    String title,
    String value,
    List<(String, String)> options,
    ValueChanged<String> onChosen,
  ) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: title,
      value: value,
      choices: [for (final (id, name) in options) (id, name, null)],
    );
    if (chosen != null && mounted) setState(() => onChosen(chosen));
  }

  static String _at(int hour) => '\u2066${hour.toString().padLeft(2, '0')}:00\u2069';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = _name ??= TextEditingController(text: widget.report.name(strings.isArabic));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        NamedField(
          strings('reports.saveName'),
          child: TextField(
            controller: name,
            maxLength: 120,
            decoration: const InputDecoration(counterText: ''),
            onChanged: (_) => setState(() {}),
          ),
        ),
        if (widget.report.formats.length > 1)
          NamedField(
            strings('reports.format'),
            child: Segments<String>(
              isWide: true,
              choices: [for (final one in widget.report.formats) (one, one.toUpperCase())],
              chosen: _format,
              onChoose: (value) => setState(() => _format = value),
            ),
          ),
        NamedPicks([
          NamedPick(
            label: strings('reports.cadenceLabel'),
            value: strings('reports.cadence.$_cadence'),
            onTap: () => _pick(strings('reports.cadenceLabel'), _cadence, [
              for (final one in const ['daily', 'weekly', ..._onADayOfTheMonth])
                (one, strings('reports.cadence.$one')),
            ], (value) => _cadence = value),
          ),
          if (_cadence == 'weekly')
            NamedPick(
              label: strings('reports.weekdayLabel'),
              value: strings('weekday.$_weekday'),
              onTap: () => _pick(strings('reports.weekdayLabel'), '$_weekday', [
                for (var one = 0; one < 7; one++) ('$one', strings('weekday.$one')),
              ], (value) => _weekday = int.parse(value)),
            ),
          // Capped at the 28th, because a schedule set for the 31st would skip February in silence and read as a
          // schedule that broke.
          if (_onADayOfTheMonth.contains(_cadence))
            NamedPick(
              label: strings('reports.dayLabel'),
              value: '$_day',
              onTap: () => _pick(strings('reports.dayLabel'), '$_day', [
                for (final one in const [1, 5, 10, 15, 20, 25, 28]) ('$one', '$one'),
              ], (value) => _day = int.parse(value)),
            ),
          NamedPick(
            label: strings('reports.hourLabel'),
            value: _at(_hour),
            onTap: () => _pick(strings('reports.hourLabel'), '$_hour', [
              for (final one in const [0, 6, 7, 8, 12, 18, 21]) ('$one', _at(one)),
            ], (value) => _hour = int.parse(value)),
          ),
        ]),
        ProseText(strings('reports.scheduleTimezone'), style: context.type.bodySmall),
        Act(
          strings('app.save'),
          kind: ActKind.main,
          isWide: true,
          onPressed: name.text.trim().isEmpty
              ? null
              : () => Navigator.of(context).pop((
                  name: name.text.trim(),
                  format: _format,
                  cadence: _cadence,
                  hour: _hour,
                  weekday: _weekday,
                  day: _day,
                )),
        ),
      ],
    );
  }
}

/// One report that arrives by itself: how often, and how the last time went.
class _Delivery extends StatelessWidget {
  const _Delivery(this.row, {required this.onToggle, required this.onRemove});

  final ReportScheduleRow row;
  final Future<void> Function() onToggle;
  final Future<void> Function() onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final at = '${row.hour.toString().padLeft(2, '0')}:00';
    final when = switch (row.cadence) {
      'daily' => strings('reports.cadenceDaily', {'at': at}),
      'weekly' => strings('reports.cadenceWeekly', {
        'day': strings('weekday.${row.weekday ?? 0}'),
        'at': at,
      }),
      'quarterly' => strings('reports.cadenceQuarterly', {
        'day': '${row.dayOfMonth ?? 1}',
        'at': at,
      }),
      'annual' => strings('reports.cadenceAnnual', {'day': '${row.dayOfMonth ?? 1}', 'at': at}),
      _ => strings('reports.cadenceMonthly', {'day': '${row.dayOfMonth ?? 1}', 'at': at}),
    };
    // A delivery that was passed over says why: a report that stopped arriving without a word reads as one that broke.
    final said = [
      if (row.lastLateSince != null)
        strings('reports.deliveryLate', {'date': isolated(formats.date(row.lastLateSince))}),
      ?inLanguage(strings, row.lastReason, row.lastReasonAr),
    ];

    return Row(
      children: [
        Expanded(
          child: EntryRow(
            name: row.name,
            about: formats.facts([row.format.toUpperCase(), when]),
            beneath: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                if (row.lastStatus == null)
                  ProseText(strings('reports.deliveryPending'), style: context.type.bodySmall)
                else
                  Wrap(
                    spacing: Space.two,
                    children: [
                      NewsMark(
                        strings.or('reports.delivery.${row.lastStatus}', row.lastStatus!),
                        news: switch (row.lastStatus) {
                          'delivered' => News.good,
                          'skipped' => News.watch,
                          'running' => News.calm,
                          _ => News.critical,
                        },
                        isQuiet: true,
                      ),
                      if (row.lastRunAt != null)
                        Text(formats.dateTime(row.lastRunAt), style: context.type.bodySmall),
                    ],
                  ),
                for (final one in said) ProseText(one, style: context.type.bodySmall),
              ],
            ),
          ),
        ),
        RoundAct(
          row.enabled ? Signs.pause : Signs.play,
          says: strings(row.enabled ? 'reports.pause' : 'reports.resume'),
          onPressed: onToggle,
        ),
        RoundAct(
          Signs.trash,
          says: strings('app.delete'),
          ink: context.shades.critical,
          onPressed: onRemove,
        ),
      ],
    );
  }
}
