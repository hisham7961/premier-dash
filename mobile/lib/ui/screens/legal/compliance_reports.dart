/// What the registers hold, asked as a report, and what legal work costs.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/exports.dart';
import '../../../models/forecast.dart' show ForecastCandidate;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart' show amidLine;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../widgets/figures.dart';
import '../../widgets/file_needs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_budget.dart';
import 'compliance_form.dart';
import 'compliance_pieces.dart';
import 'given_report.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart' show HeldTogether, RecordAct;

/// A report built from what is on file: which question, narrowed how, in which columns. The same
/// choices make the file, so nobody opens a spreadsheet that says more or less than the page did.
class ReportsPanel extends StatefulWidget {
  const ReportsPanel(this.desk, {super.key, this.only, this.begins, this.isGiven = false});

  final ComplianceDesk desk;

  /// Only this report, without the choice of another.
  final String? only;

  /// The report it begins with, where the reader may ask for it.
  final String? begins;

  /// It was given to an adviser from outside, who reads it and takes it along.
  final bool isGiven;

  @override
  State<ReportsPanel> createState() => _ReportsPanelState();
}

class _ReportsPanelState extends State<ReportsPanel> {
  final _answer = GlobalKey<AsyncSectionState<Json>>();

  /// An adviser begins with the one their page was opened for, and otherwise with the first that was
  /// given to them.
  late String _dataset =
      widget.only ??
      switch (widget.desk.auth.user?.givenReports) {
        null => widget.begins ?? 'requirements',
        final given when given.contains(widget.begins) => widget.begins!,
        final given => given.firstOrNull ?? 'requirements',
      };

  /// `{module, status, jurisdiction_id, documents, from, to, columns}`, as the server is asked, and
  /// the `others` this entity is asked about together with.
  Json _narrowed = const {};
  int _most = _step;

  /// The file a worker is writing, or the last one it wrote or could not.
  ExportRecord? _waited;

  static const _step = 25;

  /// Whether anybody still waits for it here. It goes on being written either way.
  bool _watch(ExportRecord file) {
    if (mounted) setState(() => _waited = file);

    return mounted;
  }

  void _ask(VoidCallback change) {
    setState(change);
    _answer.currentState?.refresh();
  }

  Json get _question => {
    'columns': listOf(_narrowed['columns']),
    'module': _narrowed['module'],
    'status': _narrowed['status'],
    'jurisdiction_id': _narrowed['jurisdiction_id'],
    'documents': _narrowed['documents'],
    'from': _narrowed['from'],
    'to': _narrowed['to'],
    // Left out altogether where nobody added another: an empty list would name no entity at all.
    if (listOf(_narrowed['others']) case final others when others.isNotEmpty)
      'entities': [widget.desk.repository.entityId, for (final one in others) idOf(one)],
  };

  /// What can be asked, and what it can be narrowed by. The areas are pages of the business, and an
  /// adviser from outside is given no list of them.
  Future<Json> _catalogue() async {
    final repository = widget.desk.repository;
    final outside = widget.desk.auth.fromOutside;
    final [reports, places] = await Future.wait([repository.reports(), repository.jurisdictions()]);

    return {
      ...mapOf(reports['data']),
      'formats': mapOf(reports['meta'])['formats'],
      'documents': mapOf(reports['meta'])['documents'],
      'others': mapOf(reports['meta'])['entities'],
      'may_package': mapOf(reports['meta'])['may_package'],
      'package_needs': mapOf(reports['meta'])['package_needs'],
      'places': places['data'],
      'areas': outside ? const <Json>[] : await repository.openAreas(),
    };
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: _catalogue,
    rows: 4,
    panel: widget.isGiven,
    builder: (context, known) {
      final strings = Strings.of(context);
      final kept = rowsOf(known['saved']);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          AsyncSection<Json>(
            key: _answer,
            load: () => widget.desk.repository.report(_dataset, _question, most: _most),
            rows: 5,
            builder: (context, answer) => widget.isGiven
                ? _givenReport(context, known, answer)
                : _report(context, known, answer),
            panel: widget.isGiven,
          ),
          if (widget.only == null && kept.isNotEmpty)
            RowsCard(
              title: strings('legal.compliance.report.saved'),
              rows: [for (final one in kept) _kept(context, one)],
            ),
          if (_dataset == 'evidence' &&
              (known['may_package'] == true || known['package_needs'] != null))
            RowsCard(
              title: strings('legal.compliance.report.package'),
              note: strings('legal.compliance.report.packageNote'),
              head: [
                if (_waited case final file? when file.format == 'zip') _WaitedFile(file),
                if (known['may_package'] != true)
                  FileNeeds(known['package_needs'])
                else
                  ActBar(
                    others: [
                      PageAct.taking(strings('legal.compliance.report.packageTake'), (
                        context,
                      ) async {
                        final file = await widget.desk.repository.takeEvidencePackage(
                          watch: _watch,
                        );
                        if (file != null && context.mounted) {
                          await widget.desk.share(context, file.path, file.name);
                        }

                        return null;
                      }),
                    ],
                  ),
              ],
            ),
        ],
      );
    },
  );

  /// A question somebody kept, never its answer: opened again it reads what is on file that day.
  Widget _kept(BuildContext context, Json one) {
    final strings = Strings.of(context);

    return RowTile(
      title: isolated('${one['name']}'),
      lines: [
        if (one['saved_by'] case final String by) isolated(by),
        if (countOf(one['entities_left_out']) case final closed when closed > 0)
          strings.plural('legal.compliance.report.leftOut', closed),
      ],
      onTap: () => _ask(() {
        final filters = {...mapOf(one['filters'])};
        final entities = listOf(filters.remove('entities'));
        _dataset = '${one['dataset']}';
        _narrowed = {
          ...filters,
          'columns': listOf(one['columns']),
          'others': [
            for (final entity in entities)
              if (idOf(entity) != widget.desk.repository.entityId) '$entity',
          ],
        };
        _most = _step;
      }),
      children: [
        if (widget.desk.mayWrite)
          ActBar(
            others: [
              PageAct(strings('legal.compliance.remove'), (_) async {
                await widget.desk.repository.forgetReport(idOf(one['id']));

                return strings('legal.compliance.report.forgotten');
              }),
            ],
          ),
      ],
    );
  }

  /// As an adviser reads it: which report, what it came to, and the file of it in reach.
  Widget _givenReport(BuildContext context, Json known, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final reports = rowsOf(known['reports']);
    final report = reports.where((one) => one['key'] == data['dataset']).firstOrNull ?? const {};
    final lines = GivenLines(rowsOf(data['columns']), listOf(data['rows']));
    final total = countOf(meta['total']);
    final usual = lines.usual(context);
    final formats = _formats(known);
    final others = _others(strings);
    final waited = switch (_waited) {
      final file? when file.format != 'zip' => _WaitedFile(file),
      _ => null,
    };

    Widget lead(Cuts? grip) => GivenLead(
      name: reports.length > 1 ? null : said(strings, report),
      house: said(strings, widget.desk.entity, 'name'),
      about: said(strings, report, 'about'),
      picks: [
        if (reports.length > 1)
          ScopePick(
            label: strings('legal.compliance.report.which'),
            value: said(strings, report),
            onTap: () => _which(context, reports),
          ),
        _narrows(context, known, report),
      ],
      total: total,
      lines: lines,
      isToRead: formats.isEmpty,
      grip: grip,
    );

    return Sides([
      if (formats.isEmpty)
        lead(null)
      else
        HeldTogether(
          above: lead,
          below: (grip) => TakeAlong(
            [
              for (final (at, format) in formats.indexed)
                RecordAct(
                  strings('legal.compliance.report.take', {'format': format.toUpperCase()}),
                  () async {
                    await _take(this.context, format);

                    return null;
                  },
                  primary: at == 0,
                  quiet: at > 0,
                ),
            ],
            waited: waited,
            grip: grip,
          ),
        ),
      Aside(
        RowPanel(
          foot: others.isEmpty ? null : ActBar(others: others),
          children: [
            if (lines.rows.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: ProseText(strings('legal.compliance.report.none')),
              ),
            for (final row in lines.rows) GivenLine(lines, row, usual: usual),
            ...restOf(
              context,
              shown: lines.rows.length,
              total: total,
              onMore: () => _ask(() => _most += _step),
            ),
            SmallWords([
              if (usual.isNotEmpty)
                strings('legal.adviser.assign.unless', {
                  'what': together(strings, [for (final one in usual.values) amidLine(one)]),
                }),
              ..._leftOut(strings, meta),
            ]),
          ],
        ),
      ),
    ]);
  }

  /// What the list does not hold, and why: with lines missing it is not to be read as all of them.
  List<String> _leftOut(Strings strings, Json meta) => [
    for (final why in const ['undated', 'withheld'])
      if (countOf(meta[why]) case final count when count > 0)
        strings.plural('legal.compliance.report.$why', count),
  ];

  /// What the question is narrowed to, and the way to change it or to take all of it back.
  ScopePick _narrows(BuildContext context, Json known, Json report) {
    final strings = Strings.of(context);

    return ScopePick(
      label: strings('filters.title'),
      value: _summary(strings, known, report) ?? strings('filters.title'),
      sign: Signs.tune,
      onTap: () => _narrow(context, known, report),
      onClear: _narrowed.values.every((one) => one == null || (one is List && one.isEmpty))
          ? null
          : () => _ask(() => _narrowed = const {}),
    );
  }

  Widget _report(BuildContext context, Json known, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final reports = rowsOf(known['reports']);
    // Of the answer on screen, which for a moment is still the one before.
    final report = reports.where((one) => one['key'] == data['dataset']).firstOrNull ?? const {};
    final columns = rowsOf(data['columns']);
    final total = countOf(meta['total']);
    final leftOut = _leftOut(strings, meta);

    final acts = _acts(strings, known);
    final lines = listOf(data['rows']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        PartLead(
          title: said(strings, report),
          answer: LeadWord(
            total == 0
                ? formatsOf(context).count(total)
                : strings.plural('legal.compliance.report.lines', total),
          ),
          beneath: [
            SmallWords([said(strings, report, 'about')]),
            if (_waited case final file? when file.format != 'zip') _WaitedFile(file),
            ScopeLine([
              if (widget.only == null)
                ScopePick(
                  label: strings('legal.compliance.report.which'),
                  value: said(strings, report),
                  onTap: () => _which(context, reports),
                ),
              _narrows(context, known, report),
            ]),
            if (acts.isNotEmpty) ActBar(others: acts),
          ],
        ),
        RowPanel(
          children: [
            if (lines.isEmpty)
              ProseText(strings('legal.compliance.report.none'), style: context.type.bodyMedium),
            for (final cells in lines) _ReportRow(columns: columns, cells: listOf(cells)),
            ...restOf(
              context,
              shown: lines.length,
              total: total,
              onMore: () => _ask(() => _most += _step),
            ),
            if (leftOut.isNotEmpty) SmallWords(leftOut),
          ],
        ),
      ],
    );
  }

  /// Another question has other columns and states, and may know no country and no papers.
  Future<void> _which(BuildContext context, List<Json> reports) async {
    final strings = Strings.of(context);
    final dataset = await showChoiceSheet<String>(
      context,
      title: strings('legal.compliance.report.which'),
      value: _dataset,
      choices: [
        for (final one in reports)
          ('${one['key']}', said(strings, one), said(strings, one, 'about')),
      ],
    );
    if (dataset == null || !mounted) return;
    _ask(() {
      _dataset = dataset;
      final next = reports.firstWhere((one) => one['key'] == _dataset);
      _narrowed = {
        for (final kept in ['module', 'from', 'to', 'others', ..._ofItsOwn(next)])
          kept: _narrowed[kept],
      };
      _most = _step;
    });
  }

  /// What only some reports can be narrowed by.
  List<String> _ofItsOwn(Json report) => [
    if (rowsOf(report['columns']).any((column) => column['key'] == 'jurisdiction'))
      'jurisdiction_id',
    if (report['counts_documents'] == true) 'documents',
  ];

  /// What the question was narrowed to, in one line, or null for the whole of it.
  String? _summary(Strings strings, Json known, Json report) {
    String named(Object? list, String key, Object? value, [String name = 'label']) =>
        said(strings, rowsOf(list).where((one) => '${one[key]}' == '$value').firstOrNull, name);

    final columns = listOf(_narrowed['columns']);
    final words = together(strings, [
      if (_narrowed['module'] case final area?) named(known['areas'], 'key', area),
      if (_narrowed['status'] case final status?) named(report['statuses'], 'value', status),
      if (_narrowed['jurisdiction_id'] case final place?)
        named(known['places'], 'id', place, 'name'),
      if (_narrowed['documents'] case final papers?) named(known['documents'], 'value', papers),
      ?_period(strings),
      for (final other in listOf(_narrowed['others']))
        isolated(named(known['others'], 'id', other)),
      if (columns.isNotEmpty)
        strings('legal.compliance.report.columns', {
          'shown': columns.length,
          'of': listOf(report['columns']).length,
        }),
    ]);

    return words.isEmpty ? null : words;
  }

  /// The days asked about, or null for all of them.
  String? _period(Strings strings) {
    final formats = Formats(strings.locale.languageCode);
    final (from, to) = (_narrowed['from'] as String?, _narrowed['to'] as String?);
    String edge(String key, String day) =>
        '${strings('legal.compliance.report.$key')} ${formats.date(day)}';

    return switch ((from, to)) {
      (final from?, null) => edge('from', from),
      (null, final to?) => edge('to', to),
      _ => formats.range(from, to),
    };
  }

  Future<void> _narrow(BuildContext context, Json known, Json report) async {
    final strings = Strings.of(context);
    final columns = rowsOf(report['columns']);
    final all = [for (final column in columns) '${column['key']}'];
    String word(String key) => strings('legal.compliance.report.$key');

    final chosen = await showSheet<Json>(
      context,
      QuestionSheet(
        title: said(strings, report),
        repository: widget.desk.repository,
        action: strings('filters.apply'),
        questions: [
          if (rowsOf(known['areas']) case final areas when areas.isNotEmpty)
            Question(
              'module',
              'choice',
              word('module'),
              options: [
                for (final area in areas) {...area, 'value': area['key']},
              ],
            ),
          Question('status', 'choice', word('status'), options: rowsOf(report['statuses'])),
          if (_ofItsOwn(report).contains('jurisdiction_id'))
            Question('jurisdiction_id', 'jurisdiction', strings('legal.compliance.form.country')),
          if (_ofItsOwn(report).contains('documents'))
            Question('documents', 'choice', word('documents'), options: rowsOf(known['documents'])),
          Question('from', 'date', word('from'), help: said(strings, report, 'period')),
          Question('to', 'date', word('to')),
          if (rowsOf(known['others']) case final others when others.isNotEmpty)
            Question(
              'others',
              'choices',
              word('others'),
              options: [
                for (final one in others) {...one, 'value': '${one['id']}'},
              ],
            ),
          Question(
            'columns',
            'choices',
            word('chooseColumns'),
            options: [
              for (final column in columns) {...column, 'value': column['key']},
            ],
          ),
        ],
        held: starting({
          ..._narrowed,
          'columns': listOf(_narrowed['columns']).isEmpty ? all : _narrowed['columns'],
        }),
        // Nothing is written down: the choices are what the page asks next.
        save: (sent) async {
          final (from, to) = (sent['from'] as String?, sent['to'] as String?);
          if (from != null && to != null && to.compareTo(from) < 0) {
            final why = word('backwards');
            throw ApiException(
              status: 422,
              code: 'backwards',
              message: why,
              errors: {
                'to': [why],
              },
            );
          }

          return sent;
        },
      ),
    );
    if (chosen == null || !mounted) return;

    final shown = listOf(chosen['columns']);
    _ask(() {
      _narrowed = {
        ...chosen,
        // In the order the report has them, and none for all of them.
        'columns': shown.isEmpty || shown.length == all.length
            ? const <String>[]
            : [
                for (final key in all)
                  if (shown.contains(key)) key,
              ],
      };
      _most = _step;
    });
  }

  /// The forms in which this reader may take the report along.
  List<String> _formats(Json known) => [
    if (widget.desk.can('reports.export') &&
        (widget.desk.auth.user?.mayTakeReport(_dataset) ?? false))
      for (final format in listOf(known['formats'])) '$format',
  ];

  Future<void> _take(BuildContext context, String format) async {
    final file = await widget.desk.repository.takeReport(
      _dataset,
      format,
      _question,
      watch: _watch,
    );
    if (file != null && context.mounted) {
      await widget.desk.share(context, file.path, file.name);
    }
  }

  List<PageAct> _acts(Strings strings, Json known) => [
    for (final format in _formats(known))
      PageAct.taking(strings('legal.compliance.report.take', {'format': format.toUpperCase()}), (
        context,
      ) async {
        await _take(context, format);

        return null;
      }),
    ..._others(strings),
  ];

  List<PageAct> _others(Strings strings) => [
    if (widget.only == null && widget.desk.mayWrite)
      PageAct.asking(
        strings('legal.compliance.report.keep'),
        (context) => widget.desk.ask(
          context,
          title: strings('legal.compliance.report.keep'),
          note: strings('legal.compliance.report.keepNote'),
          questions: [
            Question('name', 'text', strings('legal.compliance.report.name'), required: true),
          ],
          save: (sent) =>
              widget.desk.repository.keepReport({..._question, 'dataset': _dataset, ...sent}),
        ),
      ),
  ];
}

/// How a file stands that a worker is writing: waiting, being written, ready, or stopped and why.
class _WaitedFile extends StatelessWidget {
  const _WaitedFile(this.file);

  final ExportRecord file;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final said = [
      strings('exports.waited.${file.status}'),
      if (file.isRunning && (file.progressRows ?? 0) > 0)
        strings('exports.progressRows', {
          'n': Formats(strings.locale.languageCode).count(file.progressRows),
        }),
      if (!file.isRunning) ?file.errorSaid(strings.isArabic),
      if (file.isRunning) strings('exports.waited.stay'),
    ];

    return Semantics(
      liveRegion: true,
      child: Text(
        said.join(' '),
        style: theme.textTheme.bodyMedium?.copyWith(
          color: file.hasFailed ? theme.colorScheme.error : null,
        ),
      ),
    );
  }
}

/// One line of a report: what it is about and where it stands, and every other column folded away.
class _ReportRow extends StatelessWidget {
  const _ReportRow({required this.columns, required this.cells});

  final List<Json> columns;
  final List<Object?> cells;

  /// What a line is called, where the first column is not what tells it from the next.
  static const _names = {'title', 'label', 'document'};

  /// What is worth reading of a line before it is opened, likeliest first.
  static const _telling = [
    'entity',
    'due_on',
    'event',
    'result',
    'status',
    'standing',
    'supports',
    'supports_a',
    'kind',
    'module',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final facts = {
      for (final (index, column) in columns.indexed)
        if (wordsOfCell(context, column, index < cells.length ? cells[index] : null)
            case final words when words.isNotEmpty)
          '${column['key']}': (said(strings, column), words),
    };
    final name = [
      ..._names,
      ...facts.keys,
    ].where((key) => key != 'entity' && facts.containsKey(key)).firstOrNull;
    final told = [
      for (final key in _telling)
        if (key != name) ?facts[key]?.$2,
    ];

    return FoldRow(
      name: facts[name]?.$2 ?? strings('legal.compliance.form.notRecorded'),
      about: together(strings, told.take(3).toList()).ifAny,
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: Pairs([
          for (final MapEntry(:key, value: (label, words)) in facts.entries)
            if (key != name) (label, words),
        ]),
      ),
    );
  }
}

/// What legal work cost, what is owed for it, and what the recorded months say about the next ones.
///
/// Spent, owed and forecast are three different kinds of figure. They stand beside one another and
/// are added to nothing.
class CostPanel extends StatefulWidget {
  const CostPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  State<CostPanel> createState() => _CostPanelState();
}

class _CostPanelState extends State<CostPanel> {
  final _entries = GlobalKey<AsyncSectionState<Json>>();
  int _most = 25;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      AsyncSection<Json>(load: widget.desk.repository.costs, panel: true, builder: _figures),
      if (widget.desk.can('targets.view') && widget.desk.can('finance.view_expenses'))
        CostBudget(widget.desk),
      AsyncSection<Json>(
        key: _entries,
        load: () => widget.desk.repository.costEntries(most: _most),
        rows: 4,
        builder: _list,
      ),
    ],
  );

  Widget _figures(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.cost.$key', args);

    if (data['currency'] == null) {
      return StateBlock(
        state: LoadState.empty,
        title: word('noCurrency'),
        body: said(strings, meta, 'reason'),
      );
    }

    final forecast = Metric.from(data['forecast']);
    final considered = rowsOf(forecast.meta['methods_considered']).map(ForecastCandidate.from);
    bool used(ForecastCandidate one) => one.method == forecast.meta['method'];
    final tried = [...considered.where(used), ...considered.where((one) => !used(one))];

    final incurred = Metric.from(data['incurred']);
    final owed = Metric.from(data['committed']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => PartLead(
            title: word('incurred'),
            grip: grip,
            answer: Figure(incurred, size: FigureSize.lead),
            beneath: [
              SmallWords([
                incurred.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
                word('apart'),
              ]),
            ],
            foot: word('since', {
              'date': formatsOf(context).date('${mapOf(data['window'])['from']}'),
            }),
          ),
          // Owed is to be watched; spent and owed are never added. Where it is not known it is a row and no piece.
          below: !owed.isAvailable
              ? null
              : (grip) => Tile(
                  block: (hues) => hues.amber,
                  grip: grip,
                  child: Builder(
                    builder: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.three,
                      children: [
                        BesideGrip(grip, child: Headline(word('committed'))),
                        Figure(owed, size: FigureSize.high),
                      ],
                    ),
                  ),
                ),
        ),
        RowPanel(
          children: [
            if (!owed.isAvailable)
              EntryRow(
                name: word('committed'),
                figure: Figure(owed),
                about: owed
                    .refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))
                    ?.ifAny,
              ),
            EntryRow(
              name: word('forecast', {'months': meta['horizon_months']}),
              figure: Figure(forecast),
              about: [
                for (final note in figureNotes([('', forecast)], strings, basis: true)) note.text,
              ].join('\n').ifAny,
            ),
            if (tried.isNotEmpty)
              FoldRow(
                name: strings('outlook.considered'),
                about: strings('outlook.consideredNote'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    FigureRow(
                      start: Text(strings('outlook.method'), style: context.type.bodySmall),
                      end: Text(strings('outlook.mae'), style: context.type.bodySmall),
                    ),
                    for (final one in tried) _method(context, one, forecast),
                  ],
                ),
              ),
          ],
        ),
      ],
    );
  }

  /// One method tried: how wrong it was on months it had not seen, or why it could not be tried.
  Widget _method(BuildContext context, ForecastCandidate one, Metric forecast) {
    final strings = Strings.of(context);
    final wrongBy = one.accuracy?.mae;

    return EntryRow(
      name: one.name(strings.isArabic),
      figure: wrongBy == null
          ? null
          : MoneyText(
              wrongBy,
              currency: forecast.currency,
              decimals: forecast.decimals,
              style: context.type.titleSmall,
            ),
      about: [
        if (one.method == forecast.meta['method']) strings('legal.compliance.cost.methodUsed'),
        if (wrongBy == null)
          one.accuracy?.reasonText(strings.isArabic) ?? strings('outlook.notScored'),
      ].join('\n').ifAny,
    );
  }

  Widget _list(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final meta = mapOf(answer['meta']);
    final rows = rowsOf(answer['data']);

    // What is still to be paid stands before what was, each under its own word.
    final states = <String, List<Json>>{};
    for (final row in rows) {
      (states['${row['state']}'] ??= []).add(row);
    }
    final foot = restOf(
      context,
      shown: rows.length,
      total: countOf(meta['total']),
      onMore: () {
        setState(() => _most += 50);
        _entries.currentState?.refresh();
      },
    );

    return RowPanel(
      title: strings('legal.compliance.cost.entries'),
      beside: !desk.mayWrite
          ? null
          : addsTo(
              strings('legal.compliance.addTo'),
              () => desk.ask(
                context,
                title: strings('legal.compliance.cost.add'),
                questions: costQuestions(strings, meta),
                save: (sent) => desk.repository.addCost(costPayload(sent)),
              ),
            ),
      foot: foot.isEmpty
          ? null
          : Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: foot),
      children: [
        if (rows.isEmpty) Blank(title: strings('legal.compliance.cost.none'), room: Room.row),
        for (final MapEntry(key: state, value: group) in [
          ...states.entries.where((one) => one.key != 'incurred'),
          ...states.entries.where((one) => one.key == 'incurred'),
        ])
          FoldRow(
            name: wordFor(strings, meta['states'], state),
            figureText: formatsOf(context).count(group.length),
            isOpen: true,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final row in group) _entry(context, row, meta)],
            ),
          ),
      ],
    );
  }

  Widget _entry(BuildContext context, Json row, Json meta) {
    final strings = Strings.of(context);
    final desk = widget.desk;
    final entry = idOf(row['id']);
    final dispute = mapOrNull(row['legal_case']);
    final fined = mapOrNull(row['fine_of']);

    final kind = wordFor(strings, meta['categories'], row['category']);
    final day = formatsOf(context).date('${row['on_date']}');
    final figure = MoneyText(
      row['amount'],
      currency: row['currency'] as String?,
      style: context.type.titleSmall,
    );
    final words = together(strings, [
      said(strings, row, 'description'),
      said(strings, row['obligation'], 'title'),
      if (dispute != null)
        dispute['withheld'] == true
            ? strings('legal.compliance.cost.caseWithheld')
            : said(strings, dispute, 'title'),
      if (fined != null)
        fined['withheld'] == true
            ? strings('legal.compliance.cost.fineWithheld')
            : strings('legal.compliance.cost.fineOf', {'risk': said(strings, fined, 'title')}),
      row['reference'],
      day,
    ]);
    if (!desk.mayWrite) return EntryRow(name: kind, figure: figure, about: words);

    // An amount to be corrected or taken out names itself in the sheet that does it.
    final about = together(strings, [kind, isolated(day)]);

    return FoldRow(
      name: kind,
      figure: figure,
      about: words,
      within: (context) => actsOf(
        firm: false,
        first: PageAct.asking(
          strings('legal.compliance.revise'),
          (context) => desk.ask(
            context,
            title: strings('legal.compliance.cost.revise'),
            about: about,
            questions: costQuestions(strings, meta),
            held: costHeld(row),
            save: (sent) => desk.repository.reviseCost(entry, costPayload(sent)),
          ),
        ),
        others: [
          PageAct.asking(
            strings('legal.compliance.remove'),
            (context) => desk.ask(
              context,
              title: strings('legal.compliance.cost.remove'),
              about: about,
              note: strings('legal.compliance.cost.removeNote'),
              action: strings('legal.compliance.cost.remove'),
              danger: true,
              questions: const [],
              save: (_) => desk.repository.removeCost(entry),
            ),
          ),
        ],
      ),
    );
  }
}
