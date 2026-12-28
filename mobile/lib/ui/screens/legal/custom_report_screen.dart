/// One report put together here, worked out again for whoever opens it: the days, what it is made
/// of, its rows, and the file.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/file_needs.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew;
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'form_asks.dart' show sheetOf;
import 'form_asks.dart' show Choice, pickAsk, picked;
import 'market_pieces.dart' show NothingYet, Rights, quantityOf;
import 'paper_pieces.dart';

/// Rows shown before somebody asks for the rest.
const _shown = 20;

class CustomReportScreen extends StatelessWidget {
  const CustomReportScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  /// The report, and under `answer` what it came to.
  Future<Json> _run() async {
    final answer = await desk.filings.runReport(id);

    return {...mapOf(mapOf(answer['meta'])['report']), 'answer': answer};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? args]) => strings('legal.filing.reports.$key', args);

    return RecordPage<Json>(
      title: strings('legal.filing.tabs.reports'),
      load: _run,
      words: () async => const {},
      notFound: (title: said('notHere'), body: said('notHereBody')),
      open: (other) => CustomReportScreen(desk: desk, id: other),
      next: (context, report, _) =>
          report['may_be_run'] == true &&
              desk.auth.may('reports.export') &&
              report['file_needs'] == null &&
              listOf(mapOf(mapOf(report['answer'])['data'])['rows']).isNotEmpty
          ? RecordAct(
              said('take', {'format': formatName(report['format'])}),
              () => _take(context, report),
              primary: true,
            )
          : null,
      regions: (context, report, _) => [
        RecordHead(
          title: '${report['name']}',
          lines: [if (report['description'] case final about?) written('$about')],
        ),
        if (report['may_be_run'] == true) ...[
          _About(report, desk: desk),
          _Rows(report),
          FileNeeds(report['file_needs']),
        ] else
          Panel(
            title: said('stopped'),
            rows: [
              for (final problem in rowsOf(report['problems']))
                NothingYet(inLanguage(strings, problem['message'], problem['message_ar']) ?? ''),
            ],
          ),
        if (report['mine'] == true || _hasSchema(report))
          ActRow([
            if (_hasSchema(report)) _schema(context, report),
            if (report['mine'] == true) ...[_change(context, report), _remove(context, report)],
          ]),
      ],
    );
  }

  static bool _hasSchema(Json report) =>
      report['may_be_run'] == true && isForAProgram(report['format']);

  /// What the file looks like, for whoever writes the program that reads it.
  RecordAct _schema(BuildContext context, Json report) {
    final format = '${report['format']}';

    return RecordAct(
      Strings.of(context)('legal.filing.reports.schema'),
      () => shareFile(
        context,
        desk,
        '/legal/custom-reports/$id/schema/$format',
        '${report['name']}.${format == 'xml' ? 'xsd' : 'schema.json'}',
      ),
      quiet: true,
    );
  }

  Future<Object?> _take(BuildContext context, Json report) async {
    final made = await desk.filings.exportReport(id);
    if (!context.mounted) return null;

    return shareFile(
      context,
      desk,
      '${made['download_url']}',
      '${report['name']}.${report['format']}',
    );
  }

  RecordAct _change(BuildContext context, Json report) =>
      customReportAct(context, desk, report: report);

  RecordAct _remove(BuildContext context, Json report) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.filing.reports.$key');

    return RecordAct(said('remove'), () async {
      final gone = await showSheet<Object>(
        context,
        FormSheet(
          title: said('remove'),
          action: said('remove'),
          body: said('removeBody'),
          danger: true,
          send: (_) => desk.filings.discardReport(id),
        ),
      );
      if (gone != null && context.mounted) Navigator.of(context).pop();

      return null;
    }, quiet: true);
  }
}

/// Over which days, of what and by whom.
class _About extends StatelessWidget {
  const _About(this.report, {required this.desk});

  final Json report;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final days = mapOf(mapOf(mapOf(report['answer'])['meta'])['period']);
    final filters = desk.filters;
    String said(String key) => strings('legal.filing.reports.$key');

    return LeadFigure(
      label: strings('legal.filing.period'),
      statement: formats.range('${days['from']}', '${days['to']}'),
      scope: [
        Fact(said('what'), madeOf(strings, formats, report)),
        Fact(
          said('companies'),
          formats.list([
            for (final company in filters.available)
              if (filters.companyIds.isEmpty || filters.companyIds.contains(company.id))
                isolated(company.displayName),
          ]),
        ),
        Fact(
          said('author'),
          named(report['author']),
          note: said(report['shared'] == true ? 'shared' : 'onlyYou'),
        ),
        if (isForAProgram(report['format']))
          Fact(said('form.format'), formatName(report['format']), note: said('schemaFor')),
      ],
    );
  }
}

/// A figure as the server wrote it. Anything else in its place is the reason there is none.
final _figure = RegExp(r'^-?\d+(\.\d+)?$');

/// What it says, a row under the other: what the row is about, then each figure by its name.
class _Rows extends StatelessWidget {
  const _Rows(this.report);

  final Json report;

  static String _printed(Formats formats, Json column, Object? value, Json meta, Object? grain) {
    final words = '${value ?? ''}';
    if (words.isEmpty) return '—';
    if (column['type'] == 'date') return isolated(formats.date(words));
    if (!_figure.hasMatch(words)) return isolated(words);

    return switch (column['type']) {
      'money' => isolated('${exactly(formats, words)} ${meta['currency']}'),
      'percent' => isolated('${quantityOf(formats, words)}%'),
      'count' || 'quantity' || 'decimal' => isolated(quantityOf(formats, words)),
      _ => isolated(words),
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final answer = mapOf(report['answer']);
    final meta = mapOf(answer['meta']);
    final columns = rowsOf(mapOf(answer['data'])['columns']);
    final rows = listOf(mapOf(answer['data'])['rows']);
    final behind = listOf(mapOf(answer['data'])['figures']);
    final total = (meta['total'] as num?)?.toInt() ?? rows.length;
    // No row because nobody could say is not no row because nothing was recorded.
    final unanswered = mapOf(meta['unanswered']);
    String said(String key, [Json? args]) => strings('legal.filing.reports.$key', args);

    /// A cell is what the file says, and the figure behind it says whether it was measured.
    Widget cell(int row, int at, TextStyle? style) {
      final figure = Metric.from(listOf(behind.elementAtOrNull(row)).elementAtOrNull(at));
      final value = figure.isAvailable ? figure.raw : listOf(rows[row]).elementAtOrNull(at);
      final text = Text(_printed(formats, columns[at], value, meta, report['grain']), style: style);

      return figure.isEstimate
          ? Wrap(
              spacing: 8,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [text, StatusChip(strings('metric.estimate'))],
            )
          : text;
    }

    final figures = const {'money', 'percent', 'count', 'quantity', 'decimal'};
    // Without a split there is one row, and its first column is a figure like the others.
    final headed = columns.isNotEmpty && !figures.contains(columns.first['type']);

    return FirstFew(
      count: rows.length,
      most: _shown,
      builder: (context, shown, more) => Panel(
        title: said('rows'),
        note: [
          if (total > rows.length)
            said('firstRows', {
              'shown': isolated(formats.count(rows.length)),
              'all': isolated(formats.count(total)),
            }),
          said('draft'),
          for (final sentence in listOf(meta['notes'])) '$sentence',
        ].join(' '),
        rows: [
          if (rows.isEmpty)
            NothingYet(inLanguage(strings, unanswered['en'], unanswered['ar']) ?? said('noRows')),
          for (var row = 0; row < rows.length && row < shown; row++)
            PanelRow(
              children: [
                if (headed)
                  cell(row, 0, theme.textTheme.titleMedium?.copyWith(fontSize: TypeStep.two)),
                for (var at = headed ? 1 : 0; at < columns.length; at++)
                  FigureRow(
                    start: Text('${columns[at]['label']}', style: theme.textTheme.bodySmall),
                    end: cell(
                      row,
                      at,
                      theme.textTheme.bodyMedium?.copyWith(
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ),
              ],
            ),
          ...more,
        ],
      ),
    );
  }
}

// ─── Putting one together ───

/// The subjects an authority asks about stand first.
const _first = ['tax', 'finance', 'profit', 'sales'];

/// The form that puts a report together, opened on [report] or on a new one, with what there is to
/// choose from. A figure is split only by what is recorded with it, so what can be chosen second
/// follows from what was chosen first.
RecordAct customReportAct(BuildContext context, Desk desk, {Json? report}) {
  final strings = Strings.of(context);

  return RecordAct(
    strings('legal.filing.reports.${report == null ? 'make' : 'change'}'),
    () => sheetOf(
      context,
      () => Future.wait<Object>([desk.filings.figures(), desk.filings.groupings()]),
      (lists) => _customReportSheet(
        strings,
        desk,
        report,
        figures: lists[0] as List<Json>,
        dimensions: lists[1] as Json,
      ),
    ),
  );
}

FormSheet _customReportSheet(
  Strings strings,
  Desk desk,
  Json? report, {
  required List<Json> figures,
  required Json dimensions,
}) {
  String said(String key) => strings('legal.filing.reports.form.$key');
  String label(Json row) => inLanguage(strings, row['label'], row['label_ar']) ?? '${row['id']}';
  List<Json> held(String key) => [
    for (final row in rowsOf(report?[key]))
      if (row['key'] != null) row,
  ];
  int rank(Json row) => switch (_first.indexOf('${row['group']}')) {
    -1 => _first.length,
    final at => at,
  };

  /// What the report already holds and is no longer offered can still be kept.
  List<Choice> withHeld(List<Choice> offered, List<Json> before) => [
    ...offered,
    for (final row in before)
      if (!offered.any((one) => one.$1 == '${row['key']}')) ('${row['key']}', label(row), null),
  ];

  final choices = withHeld([
    for (final row in [...figures]..sort((a, b) => rank(a).compareTo(rank(b))))
      ('${row['id']}', label(row), strings.or('metricGroup.${row['group']}', '')),
  ], held('figures'));
  List<Json> chosen(Json answers) => [
    for (final row in figures)
      if (picked(answers['figures']).contains('${row['id']}')) row,
  ];
  List<Choice> splits(Json answers) {
    final some = chosen(answers);
    final fit = <Choice>[
      for (final row in rowsOf(dimensions['data']))
        if (row['available'] == true &&
            some.every((figure) => listOf(figure['dimensions']).contains(row['id'])))
          ('${row['id']}', label(row), null),
    ];

    return some.isEmpty ? withHeld(fit, held('grouping')) : fit;
  }

  // What stands on one day, such as a stock balance, is not split into months.
  bool overTime(Json answers) =>
      chosen(answers).isNotEmpty &&
      chosen(answers).every((figure) => figure['aggregation'] != 'semi_additive');
  // One this reader's role does not open cannot be offered, and so is not kept.
  final loses = [
    ...rowsOf(report?['figures']),
    ...rowsOf(report?['grouping']),
  ].any((row) => row['withheld'] == true);
  final grains = rowsOf(mapOf(dimensions['meta'])['grains']);
  final title = strings('legal.filing.reports.${report == null ? 'make' : 'change'}');

  return FormSheet(
    title: title,
    action: said('save'),
    body: loses ? said('loses') : null,
    held: {
      'name': report?['name'],
      'description': report?['description'],
      if (held('figures').isNotEmpty)
        'figures': [for (final row in held('figures')) '${row['key']}'],
      if (held('grouping').isNotEmpty)
        'grouping': [for (final row in held('grouping')) '${row['key']}'],
      'grain': report?['grain'],
      'range': report?['range'] ?? 'last_quarter',
      'start': report?['start'],
      'end': report?['end'],
      'format': report?['format'] ?? 'pdf',
      'shared': report?['shared'] == true,
    },
    settle: (name, answers) {
      if (name != 'figures') return;
      // A split the figures no longer have in common goes with the figure that ruled it out.
      final fit = {for (final (value, _, _) in splits(answers)) value};
      final kept = [
        for (final one in picked(answers['grouping']))
          if (fit.contains(one)) one,
      ];
      answers['grouping'] = kept.isEmpty ? null : kept;
      if (!overTime(answers)) answers['grain'] = null;
    },
    asks: (answers) => [
      FormAsk.words('name', said('name'), required: true),
      FormAsk.words('description', said('description'), lines: 2),
      pickAsk('figures', said('figures'), choices, required: true, hint: said('figuresHint')),
      if (chosen(answers).isNotEmpty && splits(answers).isNotEmpty)
        pickAsk('grouping', said('grouping'), splits(answers), hint: said('groupingHint')),
      if (overTime(answers))
        FormAsk.choice('grain', said('grain'), [
          for (final row in grains)
            ('${row['id']}', inLanguage(strings, row['en'], row['ar']) ?? '', null),
        ], hint: said('noGrain')),
      FormAsk.choice('range', strings('legal.filing.period'), [
        for (final range in {...reportPeriods, ?report?['range'] as String?, 'custom'})
          (range, range == 'custom' ? said('days') : strings('range.$range'), null),
      ], required: true),
      if (answers['range'] == 'custom') ...[
        FormAsk.day('start', said('from'), required: true),
        FormAsk.day('end', said('to'), required: true),
      ],
      FormAsk.choice(
        'format',
        said('format'),
        const [
          ('pdf', 'PDF', null),
          ('xlsx', 'Excel', null),
          ('csv', 'CSV', null),
          ('xml', 'XML', null),
          ('json', 'JSON', null),
        ],
        required: true,
        hint: isForAProgram(answers['format']) ? said('forAProgram') : null,
      ),
      FormAsk.yes('shared', said('shared')),
    ],
    send: (answers) {
      final custom = answers['range'] == 'custom';
      final body = <String, dynamic>{
        'name': '${answers['name']}'.trim(),
        'description': '${answers['description'] ?? ''}'.trim(),
        'figures': picked(answers['figures']),
        'grouping': picked(answers['grouping']),
        'grain': overTime(answers) ? answers['grain'] : null,
        'range': answers['range'],
        'start': custom ? answers['start'] : null,
        'end': custom ? answers['end'] : null,
        'format': answers['format'],
        'shared': answers['shared'] == true,
      };

      return report == null
          ? desk.filings.makeReport(body)
          : desk.filings.changeReport(idOf(report['id']), body).then((_) => true);
    },
  );
}
