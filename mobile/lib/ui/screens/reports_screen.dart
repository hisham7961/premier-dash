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
import '../../models/papers.dart' show Json, inLanguage, rowsOf;
import '../../models/reports.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../kit/signs.dart';
import '../widgets/analysis.dart';
import '../widgets/choice_menu.dart';
import '../widgets/file_needs.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/report_tables.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'legal/legal_links.dart';
import 'record_detail_screens.dart';
import '../kit/sheet.dart' show openBareSheet;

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

  Future<void> _pickReport(ReportsCatalogue catalogue) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.8,
        maxChildSize: 0.95,
        builder: (context, controller) => ListView(
          controller: controller,
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
          children: [
            Text(strings('reports.catalogue'), style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 14),
            for (final category in catalogue.categories) ...[
              Text(category.name(arabic), style: Theme.of(context).textTheme.labelSmall),
              if (category.said(arabic) case final note?)
                ProseText(note, style: Theme.of(context).textTheme.bodySmall),
              const SizedBox(height: 6),
              for (final entry in category.reports)
                ListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: Text(entry.name(arabic)),
                  subtitle: Text(
                    entry.available
                        ? (entry.about(arabic) ?? '')
                        : (entry.why(arabic) ?? strings('reports.unavailable')),
                    style: TextStyle(
                      fontSize: TypeStep.zero,
                      color: entry.available ? colors.muted : PremierColors.of(context).warning,
                    ),
                  ),
                  trailing: entry.id == _report?.id ? const Icon(Signs.check, size: 18) : null,
                  onTap: () {
                    Navigator.of(context).pop();
                    _open(entry);
                  },
                ),
              // Those that need another permission stand on the shelf they belong to, with what
              // opens them said once beneath.
              for (final group in category.closed) ...[
                for (final entry in rowsOf(group['reports']))
                  ListTile(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      '${arabic ? entry['label_ar'] : entry['label']}',
                      style: TextStyle(color: colors.muted),
                    ),
                    trailing: StatusChip(strings('reports.notOpen')),
                  ),
                ProseText(
                  saidOf(strings, group['needs']) ?? '',
                  style: TextStyle(fontSize: TypeStep.zero, color: colors.muted),
                ),
              ],
              const SizedBox(height: 14),
            ],
          ],
        ),
      ),
    );
  }

  // ---------------------------------------------------------------- saved setups

  Future<void> _openSaved(List<ReportCategory> categories) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final everyReport = [for (final category in categories) ...category.reports];

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        maxChildSize: 0.95,
        builder: (context, controller) => FutureBuilder<List<SavedReportSetup>>(
          future: widget.auth.reports.saved(),
          builder: (context, snapshot) {
            if (!snapshot.hasData) {
              return ListView(
                controller: controller,
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                children: const [PanelSkeleton(panel: false, rows: 4, scrollable: false)],
              );
            }

            final setups = snapshot.data!;
            if (setups.isEmpty) {
              return StateBlock(
                state: LoadState.empty,
                title: strings('reports.noSaved'),
                body: strings('reports.noSavedBody'),
              );
            }

            return StatefulBuilder(
              builder: (context, refresh) => ListView(
                controller: controller,
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                children: [
                  Text(
                    strings('reports.savedTitle'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 10),
                  for (final setup in setups)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(setup.name),
                      subtitle: FactsLine([
                        everyReport
                                .where((r) => r.id == setup.report)
                                .map((r) => r.name(arabic))
                                .firstOrNull ??
                            setup.report,
                        if (!setup.mine && setup.author != null)
                          strings('reports.sharedBy', {'name': setup.author}),
                        if (setup.lastRunAt != null)
                          strings('reports.lastRun', {'when': formats.dateTime(setup.lastRunAt)}),
                      ], style: const TextStyle(fontSize: TypeStep.zero)),
                      trailing: setup.mine
                          ? IconButton(
                              icon: const Icon(Signs.trash, size: 20),
                              tooltip: strings('app.delete'),
                              onPressed: () async {
                                await widget.auth.reports.removeSaved(setup.id);
                                refresh(() {});
                              },
                            )
                          : null,
                      onTap: () {
                        final entry = everyReport.where((r) => r.id == setup.report).firstOrNull;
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
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  Future<void> _save() async {
    final strings = Strings.of(context);
    final name = TextEditingController(text: _report?.name(strings.isArabic) ?? '');
    final note = TextEditingController();
    var shared = false;

    final confirmed = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(sheetContext).viewInsets.bottom + 24),
        child: StatefulBuilder(
          builder: (context, refresh) => Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings('reports.saveTitle'), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 6),
              Text(
                strings('reports.saveNote'),
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: PremierColors.of(context).muted),
              ),
              const SizedBox(height: 16),
              TextField(
                controller: name,
                maxLength: 120,
                decoration: InputDecoration(labelText: strings('reports.saveName')),
              ),
              TextField(
                controller: note,
                maxLength: 500,
                decoration: InputDecoration(labelText: strings('reports.saveDescription')),
              ),
              const SizedBox(height: 6),
              CheckboxListTile(
                value: shared,
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                title: Text(strings('reports.shareIt')),
                subtitle: Text(
                  strings('reports.shareNote'),
                  style: const TextStyle(fontSize: TypeStep.zero),
                ),
                onChanged: (value) => refresh(() => shared = value ?? false),
              ),
              const SizedBox(height: 10),
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  TextButton(
                    onPressed: () => Navigator.of(context).pop(false),
                    child: Text(strings('app.cancel')),
                  ),
                  const SizedBox(width: 8),
                  FilledButton(
                    // The theme makes filled buttons full-width, which beside another
                    // button means infinite width and no layout at all. The label sizes
                    // this one; only the tap target keeps a floor.
                    style: FilledButton.styleFrom(
                      backgroundColor: PremierColors.of(context).brand,
                      minimumSize: const Size(72, 50),
                    ),
                    onPressed: () => Navigator.of(context).pop(true),
                    child: Text(strings('app.save')),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );

    if (confirmed != true || name.text.trim().isEmpty || !mounted) return;

    try {
      await widget.auth.reports.save(
        name: name.text.trim(),
        description: note.text.trim().isEmpty ? null : note.text.trim(),
        shared: shared,
        definition: _definition,
      );
      if (!mounted) return;
      _say(strings('reports.savedOk'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(_said(cause), bad: true);
    }
  }

  // ---------------------------------------------------------------- deliveries

  Future<void> _openSchedules() async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        maxChildSize: 0.95,
        builder: (context, controller) => StatefulBuilder(
          builder: (context, refresh) => FutureBuilder<List<ReportScheduleRow>>(
            future: widget.auth.reports.schedules(),
            builder: (context, snapshot) {
              if (!snapshot.hasData) {
                return ListView(
                  controller: controller,
                  padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                  children: const [PanelSkeleton(panel: false, rows: 4, scrollable: false)],
                );
              }

              final rows = snapshot.data!;

              return ListView(
                controller: controller,
                padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
                children: [
                  Text(
                    strings('reports.deliveriesTitle'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 10),
                  if (rows.isEmpty)
                    StateBlock(
                      state: LoadState.empty,
                      title: strings('reports.noDeliveries'),
                      body: strings('reports.noDeliveriesBody'),
                    ),
                  for (final row in rows)
                    _DeliveryTile(
                      row: row,
                      arabic: arabic,
                      locale: strings.locale.languageCode,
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
      ),
    );
  }

  Future<void> _schedule() async {
    final strings = Strings.of(context);
    final report = _report;
    if (report == null) return;

    final name = TextEditingController(text: report.name(strings.isArabic));
    // PDF unless the report cannot produce one: a delivered file is read rather than
    // reopened in a spreadsheet, and only the PDF carries the period, the currency and the
    // methodology on the page with the figures.
    var format = report.formats.contains('pdf') ? 'pdf' : (report.formats.firstOrNull ?? 'pdf');
    var cadence = 'monthly';
    var hour = 7;
    var weekday = 0;
    var day = 1;

    final confirmed = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: EdgeInsets.fromLTRB(20, 0, 20, MediaQuery.of(sheetContext).viewInsets.bottom + 24),
        child: StatefulBuilder(
          builder: (context, refresh) => SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings('reports.scheduleTitle'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 6),
                Text(
                  strings('reports.scheduleNote', {'report': report.name(strings.isArabic)}),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).muted),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: name,
                  maxLength: 120,
                  decoration: InputDecoration(labelText: strings('reports.saveName')),
                ),
                const SizedBox(height: 10),
                _Chips(
                  label: strings('reports.format'),
                  options: [for (final f in report.formats) (id: f, label: f.toUpperCase())],
                  selected: format,
                  onSelect: (value) => refresh(() => format = value),
                ),
                const SizedBox(height: 12),
                _Chips(
                  label: strings('reports.cadenceLabel'),
                  options: [
                    for (final c in const ['daily', 'weekly', ..._onADayOfTheMonth])
                      (id: c, label: strings('reports.cadence.$c')),
                  ],
                  selected: cadence,
                  onSelect: (value) => refresh(() => cadence = value),
                ),
                if (cadence == 'weekly') ...[
                  const SizedBox(height: 12),
                  _Chips(
                    label: strings('reports.weekdayLabel'),
                    options: [for (var d = 0; d < 7; d++) (id: '$d', label: strings('weekday.$d'))],
                    selected: '$weekday',
                    onSelect: (value) => refresh(() => weekday = int.parse(value)),
                  ),
                ],
                if (_onADayOfTheMonth.contains(cadence)) ...[
                  const SizedBox(height: 12),
                  // Capped at the 28th, because a schedule set for the 31st would skip
                  // February in silence and read as a schedule that broke.
                  _Chips(
                    label: strings('reports.dayLabel'),
                    options: [
                      for (final d in const [1, 5, 10, 15, 20, 25, 28]) (id: '$d', label: '$d'),
                    ],
                    selected: '$day',
                    onSelect: (value) => refresh(() => day = int.parse(value)),
                  ),
                ],
                const SizedBox(height: 12),
                _Chips(
                  label: strings('reports.hourLabel'),
                  options: [
                    for (final h in const [0, 6, 7, 8, 12, 18, 21])
                      (id: '$h', label: '${h.toString().padLeft(2, '0')}:00'),
                  ],
                  selected: '$hour',
                  onSelect: (value) => refresh(() => hour = int.parse(value)),
                ),
                const SizedBox(height: 10),
                Text(
                  strings('reports.scheduleTimezone'),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).muted),
                ),
                const SizedBox(height: 14),
                Row(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [
                    TextButton(
                      onPressed: () => Navigator.of(context).pop(false),
                      child: Text(strings('app.cancel')),
                    ),
                    const SizedBox(width: 8),
                    FilledButton(
                      // Bounded for the same reason as the sheet above.
                      style: FilledButton.styleFrom(
                        backgroundColor: PremierColors.of(context).brand,
                        minimumSize: const Size(72, 50),
                      ),
                      onPressed: () => Navigator.of(context).pop(true),
                      child: Text(strings('app.save')),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );

    if (confirmed != true || name.text.trim().isEmpty || !mounted) return;

    try {
      await widget.auth.reports.schedule(
        name: name.text.trim(),
        format: format,
        cadence: cadence,
        hour: hour,
        weekday: cadence == 'weekly' ? weekday : null,
        dayOfMonth: _onADayOfTheMonth.contains(cadence) ? day : null,
        definition: _definition,
      );
      if (!mounted) return;
      _say(strings('reports.scheduleSaved'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(_said(cause), bad: true);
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
      _say(_said(cause), bad: true);
    } finally {
      if (mounted) setState(() => _exporting = null);
    }
  }

  void _say(String message, {bool bad = false}) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: bad ? PremierColors.of(context).negative : null,
      ),
    );
  }

  // ---------------------------------------------------------------- the screen

  /// A table of rows, each kind of it drawn as it is read.
  List<Widget> _records(ReportAnswer answer, Strings strings) {
    if (_rows.isEmpty) {
      return [StateBlock(state: LoadState.empty, title: strings('reports.noRows'), body: '')];
    }

    return [
      switch (shapeOf(answer.columns)) {
        ReportShape.statement => StatementView(columns: answer.columns, rows: _rows, opens: _opens),
        ReportShape.ledger => LedgerView(columns: answer.columns, rows: _rows, opens: _opens),
        ReportShape.records => _RecordList(
          answer: answer,
          rows: _rows,
          oneCompany: widget.filters.companyIds.length == 1,
          opens: _opens,
        ),
      },
      if (shapeOf(answer.columns) != ReportShape.statement || _rows.length < answer.total) ...[
        const SizedBox(height: 12),
        Text(
          strings('reports.showingOf', {'shown': '${_rows.length}', 'total': '${answer.total}'}),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final formats = Formats(strings.locale.languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('reports.title')),
        actions: [
          IconButton(
            tooltip: strings('reports.deliveriesTitle'),
            icon: const Icon(Signs.send),
            onPressed: _mayDeliver ? _openSchedules : null,
          ),
          FilterButton(filters: widget.filters),
        ],
      ),
      body: AsyncView<ReportsCatalogue>(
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
        builder: (context, catalogue, state) {
          final report = _report;
          final answer = _answer;

          return ListView(
            padding: pageRoom(context),
            children: [
              Row(
                children: [
                  Expanded(
                    child: ChooserRow(
                      label: strings('reports.catalogue'),
                      value: report?.name(arabic) ?? strings('reports.pickTitle'),
                      empty: report == null,
                      onTap: () => _pickReport(catalogue),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.outlined(
                    tooltip: strings('reports.savedTitle'),
                    icon: const Icon(Signs.bookmark, size: 20),
                    onPressed: () => _openSaved(catalogue.categories),
                  ),
                ],
              ),

              if (report == null) ...[
                const SizedBox(height: 40),
                StateBlock(
                  state: LoadState.empty,
                  title: strings('reports.pickTitle'),
                  body: strings('reports.pickBody'),
                ),
              ] else ...[
                if (report.about(arabic) != null) ...[
                  const SizedBox(height: 10),
                  Text(
                    report.about(arabic)!,
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ],

                // Asked about the report that is open, not about the page. A report with no
                // data behind it here is not worth asking about, so the button goes with the
                // availability warning.
                if (answer?.available != false) ...[
                  const SizedBox(height: 10),
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: AskAboutButton(
                      auth: widget.auth,
                      filters: widget.filters,
                      subject: AskSubject(
                        kind: AskSubject.report,
                        id: report.id,
                        label: report.name(arabic),
                      ),
                    ),
                  ),
                ],

                // Only the swaps this report declares. The server drops anything else, so
                // offering more would be a promise the answer does not keep.
                if (report.optionalDimensions.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  _Chips(
                    label: strings('reports.grouping'),
                    options: [
                      (
                        id: '',
                        label: report.dimensions
                            .map((d) => strings.or('dimension.$d', d))
                            .join(arabic ? '، ' : ', '),
                      ),
                      for (final d in report.optionalDimensions)
                        (id: d, label: strings.or('dimension.$d', d)),
                    ],
                    selected: _grouping ?? '',
                    onSelect: (value) {
                      setState(() {
                        _grouping = value.isEmpty ? null : value;
                        _page = 1;
                      });
                      _run();
                    },
                  ),
                ],

                if (report.takesGrain) ...[
                  const SizedBox(height: 12),
                  _Chips(
                    label: strings('reports.bucket'),
                    options: [
                      for (final g in const ['day', 'week', 'month', 'quarter', 'year'])
                        (id: g, label: strings.or('grain.$g', g)),
                    ],
                    selected: _grain ?? answer?.grain ?? '',
                    onSelect: (value) {
                      setState(() {
                        _grain = value;
                        _page = 1;
                      });
                      _run();
                    },
                  ),
                ],

                if (!report.isRecords) ...[
                  const SizedBox(height: 12),
                  _Chips(
                    label: strings('reports.viewLabel'),
                    options: [
                      for (final v
                          in (answer?.grain != null || report.autoGrain)
                              ? const ['table', 'line', 'area']
                              : const ['table', 'bar', 'donut'])
                        (id: v, label: strings('explorer.view.$v')),
                    ],
                    selected: _view,
                    onSelect: (value) => setState(() => _view = value),
                  ),
                ],

                const SizedBox(height: 16),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    OutlinedButton.icon(
                      onPressed: answer?.available == false ? null : _save,
                      icon: const Icon(Signs.bookmarkAdd, size: 18),
                      label: Text(strings('reports.saveSetup')),
                    ),
                    if (_mayDeliver && report.fileNeeds == null)
                      OutlinedButton.icon(
                        onPressed: answer?.available == false ? null : _schedule,
                        icon: const Icon(Signs.clock, size: 18),
                        label: Text(strings('reports.deliver')),
                      ),
                  ],
                ),

                if (!_mayDeliver) ...[
                  const SizedBox(height: 14),
                  ClosedSection(auth: widget.auth, page: 'reports', part: 'schedules'),
                ],

                if (report.fileNeeds != null) ...[
                  const SizedBox(height: 12),
                  FileNeeds(report.fileNeeds),
                ] else if ((widget.auth.user?.can('reports.export') ?? false) &&
                    answer != null &&
                    answer.available) ...[
                  const SizedBox(height: 12),
                  Wrap(
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Padding(
                        padding: const EdgeInsetsDirectional.only(end: 8),
                        child: Text(
                          strings('reports.export'),
                          style: Theme.of(context).textTheme.labelSmall,
                        ),
                      ),
                      for (final format in answer.formats)
                        TextButton(
                          onPressed: _exporting == null ? () => _export(format) : null,
                          child: Text(
                            _exporting == format
                                ? strings('exports.starting')
                                : format.toUpperCase(),
                          ),
                        ),
                    ],
                  ),
                ],

                // A report its sources cannot answer shows the reason and nothing else: an
                // empty table under it would say the same thing a second time, as a zero.
                if (answer != null && !answer.available) ...[
                  const SizedBox(height: 16),
                  SectionCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          strings('reports.unavailableHere'),
                          style: Theme.of(context).textTheme.titleSmall
                              ?.copyWith(color: PremierColors.of(context).warning),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          answer.why(arabic) ?? strings('reports.unavailable'),
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                      ],
                    ),
                  ),
                ] else ...[
                  if (_running && _page == 1) ...[
                    const SizedBox(height: 24),
                    const PanelSkeleton(panel: false, rows: 5, scrollable: false),
                  ] else if (answer != null) ...[
                    const SizedBox(height: 16),
                    if (answer.isRecords)
                      ..._records(answer, strings)
                    else if (answer.analysis != null)
                      SectionCard(
                        child: AnalysisBlock(result: answer.analysis!, view: _view),
                      ),
                  ],
                  if (_error case final cause?) ...[
                    const SizedBox(height: 16),
                    SectionCard(
                      child: Text(
                        _said(cause),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(color: PremierColors.of(context).negative),
                      ),
                    ),
                  ],
                  if (answer != null &&
                      answer.isRecords &&
                      answer.currentPage < answer.lastPage &&
                      !(_running && _page == 1)) ...[
                    const SizedBox(height: 12),
                    Center(
                      child: OutlinedButton(
                        onPressed: _running
                            ? null
                            : () {
                                setState(() => _page = answer.currentPage + 1);
                                _run();
                              },
                        child: Text(strings(_running ? 'app.loading' : 'app.more')),
                      ),
                    ),
                  ],
                ],

                if (answer != null) ...[
                  const SizedBox(height: 14),
                  for (final said in answer.remarks) ...[
                    ProseText(
                      '${said[arabic ? 'ar' : 'en']}',
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                    const SizedBox(height: 6),
                  ],
                  if (answer.how(arabic) != null)
                    Text(
                      answer.how(arabic)!,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  // A column this reader's role does not open, named rather than silently
                  // absent — the same sentence the web prints beside the methodology. Empty
                  // for anyone holding the permission, so the owner sees nothing new.
                  for (final said in answer.withheldSaid(strings, arabic)) ...[
                    const SizedBox(height: 6),
                    Text(
                      said,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                  // Which of the figures in this table the tax switch cannot move. The
                  // exported file has disclosed this since it shipped and the screen that
                  // renders the switch did not, so a gross revenue column sat beside a net
                  // average order value, gross profit and margin percentage with nothing to
                  // say they were on different sides of tax. Drawn in the warning tone
                  // rather than the muted one: it is a caution about reconciling the row,
                  // not a note about how the report was built.
                  if (answer.staysNet(arabic) case final said?) ...[
                    const SizedBox(height: 6),
                    Text(
                      said,
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(color: PremierColors.of(context).warning),
                    ),
                  ],
                  for (final caveat in answer.caveats(arabic)) ...[
                    const SizedBox(height: 6),
                    Text(
                      caveat,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                  if (answer.generatedAt != null) ...[
                    const SizedBox(height: 10),
                    Text(
                      strings('reports.generated', {'at': formats.dateTime(answer.generatedAt)}),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                ],
              ],
            ],
          );
        },
      ),
    );
  }
}

/// A record report on a phone: each row is a card carrying the figures that matter, not a
/// table scrolled sideways.
class _RecordList extends StatelessWidget {
  const _RecordList({
    required this.answer,
    required this.rows,
    required this.oneCompany,
    required this.opens,
  });

  final ReportAnswer answer;
  final List<Json> rows;

  /// One company is chosen. A column naming it would head every card with the same words.
  final bool oneCompany;
  final VoidCallback? Function(Json row) opens;

  @override
  Widget build(BuildContext context) {
    final arabic = Strings.of(context).isArabic;
    final formats = Formats(Strings.of(context).locale.languageCode);
    final theme = Theme.of(context).textTheme;

    // One column names the row; the figures sit under it. Which four go under it is decided by
    // what they are, not where they fall: see `HandsetColumns`.
    final columns = HandsetColumns.of([
      for (final column in answer.columns)
        if (!oneCompany || column.id != 'company') column,
    ]);
    final lead = columns.lead;

    return Column(
      spacing: 8,
      children: [
        for (final row in rows)
          _RecordCard(
            onTap: opens(row),
            children: [
              if (lead != null) _lead(lead, row, arabic, formats, theme.titleSmall),
              const SizedBox(height: 4),
              for (final column in columns.shown)
                // What a total does not add up is not missing from it.
                if (row['level'] != 'total' || row[column.id] != null)
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    spacing: Space.two,
                    children: [
                      if (column.isNumeric)
                        Expanded(child: Text(column.name(arabic), style: theme.bodySmall))
                      else
                        Text(column.name(arabic), style: theme.bodySmall),
                      _Cell(
                        column: column,
                        row: row,
                        currency: answer.currency,
                        formats: formats,
                        arabic: arabic,
                        currencyShownAlready: columns.showsCurrencyFor(column),
                      ),
                    ],
                  ),
            ],
          ),
      ],
    );
  }
}

Widget _lead(ReportColumn lead, Json row, bool arabic, Formats formats, TextStyle? style) {
  final words = lead.type == 'date'
      ? formats.date('${row[lead.id]}')
      : '${cellOf(row, lead.id, arabic) ?? '—'}';

  // In the direction of its own words, at the side of the page the reader starts from.
  return Align(
    alignment: AlignmentDirectional.centerStart,
    child: Text(words, textDirection: directionOf(words), style: style),
  );
}

/// One row of a record report, which opens the document it came from where there is one to open.
class _RecordCard extends StatelessWidget {
  const _RecordCard({required this.children, required this.onTap});

  final List<Widget> children;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final body = Padding(
      padding: EdgeInsetsDirectional.fromSTEB(16, 14, onTap == null ? 16 : 8, 14),
      child: Row(
        spacing: 6,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: children,
            ),
          ),
          if (onTap != null) Icon(Signs.onward, size: 20, color: PremierColors.of(context).subtle),
        ],
      ),
    );

    return Card(
      clipBehavior: Clip.antiAlias,
      child: onTap == null
          ? body
          : Semantics(
              button: true,
              child: InkWell(onTap: onTap, child: body),
            ),
    );
  }
}

/// One cell, drawn as what it is: money with its currency, a date as a date, a status as a
/// chip with the status written out rather than a colour alone.
class _Cell extends StatelessWidget {
  const _Cell({
    required this.column,
    required this.row,
    required this.currency,
    required this.formats,
    required this.arabic,
    this.currencyShownAlready = false,
  });

  final ReportColumn column;
  final Json row;
  final String? currency;
  final Formats formats;
  final bool arabic;

  /// Whether this amount's currency is already on screen as a column of its own.
  final bool currencyShownAlready;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final value = cellOf(row, column.id, arabic);

    if (column.type == 'money') {
      // Where the report declares a currency column of its own and it is on screen, the
      // code is not repeated beside the figure.
      final own = column.currencyFrom == null ? null : row[column.currencyFrom]?.toString();

      return MoneyText(
        value,
        currency: currencyShownAlready ? null : (own ?? currency),
        decimals: decimalsOf([value], fallback: 0),
        style: Theme.of(context).textTheme.bodyMedium,
      );
    }

    if (column.type == 'date') {
      return Text(formats.date('$value'), style: Theme.of(context).textTheme.bodyMedium);
    }

    if (column.type == 'status' && value != null) {
      return StatusChip(strings.or('status.${column.statusSet}.$value', '$value'));
    }

    if (column.isNumeric) {
      return MoneyText(
        value,
        decimals: decimalsOf([value], fallback: 0),
        style: Theme.of(context).textTheme.bodyMedium,
      );
    }

    return Flexible(
      child: Text(
        '${value ?? '—'}',
        textAlign: TextAlign.end,
        textDirection: directionOf('${value ?? ''}'),
        style: Theme.of(context).textTheme.bodyMedium,
      ),
    );
  }
}

class _DeliveryTile extends StatelessWidget {
  const _DeliveryTile({
    required this.row,
    required this.arabic,
    required this.locale,
    required this.onToggle,
    required this.onRemove,
  });

  final ReportScheduleRow row;
  final bool arabic;
  final String locale;
  final Future<void> Function() onToggle;
  final Future<void> Function() onRemove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(locale);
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

    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(row.name),
      subtitle: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          FactsLine([
            row.format.toUpperCase(),
            when,
          ], style: const TextStyle(fontSize: TypeStep.zero)),
          const SizedBox(height: 4),
          if (row.lastStatus == null)
            Text(
              strings('reports.deliveryPending'),
              style: const TextStyle(fontSize: TypeStep.zero),
            )
          else
            Wrap(
              spacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                StatusChip(
                  strings.or('reports.delivery.${row.lastStatus}', row.lastStatus!),
                  tone: switch (row.lastStatus) {
                    'delivered' => PremierColors.of(context).positive,
                    'skipped' => PremierColors.of(context).warning,
                    'running' => PremierColors.of(context).info,
                    _ => PremierColors.of(context).negative,
                  },
                ),
                if (row.lastRunAt != null)
                  Text(
                    formats.dateTime(row.lastRunAt),
                    style: const TextStyle(fontSize: TypeStep.zero),
                  ),
                if (row.lastLateSince != null)
                  Text(
                    strings('reports.deliveryLate', {
                      'date': isolated(formats.date(row.lastLateSince)),
                    }),
                    style: const TextStyle(fontSize: TypeStep.zero),
                  ),
                // A skipped delivery says why: a report that stopped arriving without
                // explanation reads as a report that broke.
                if (inLanguage(strings, row.lastReason, row.lastReasonAr) case final why?)
                  Text(why, style: const TextStyle(fontSize: TypeStep.zero)),
              ],
            ),
        ],
      ),
      isThreeLine: true,
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          IconButton(
            tooltip: row.enabled ? strings('reports.pause') : strings('reports.resume'),
            icon: Icon(row.enabled ? Signs.pause : Signs.play, size: 20),
            onPressed: onToggle,
          ),
          IconButton(
            tooltip: strings('app.delete'),
            icon: const Icon(Signs.trash, size: 20),
            onPressed: onRemove,
          ),
        ],
      ),
    );
  }
}

/// A labelled row of single-choice chips.
class _Chips extends StatelessWidget {
  const _Chips({
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelect,
  });

  final String label;
  final List<({String id, String label})> options;
  final String selected;
  final void Function(String) onSelect;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: Theme.of(context).textTheme.labelSmall),
      const SizedBox(height: 8),
      Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final option in options)
            ChoiceChip(
              label: Text(option.label),
              selected: option.id == selected,
              onSelected: (_) => onSelect(option.id),
            ),
        ],
      ),
    ],
  );
}
