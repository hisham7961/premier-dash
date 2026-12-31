/// What a report put together here says: one of its figures at a time, drawn and by its rows, the file it is taken as,
/// and what it is made of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../widgets/file_needs.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'compliance_pieces.dart' show FirstFew, LeadWord;
import 'filing_pieces.dart' show exactly, madeOf;
import 'market_pieces.dart' show quantityOf;
import 'paper_pieces.dart';

/// Rows shown before somebody asks for the rest.
const _shown = 20;

/// The largest that are drawn beside each other.
const _drawn = 6;

/// A figure as the server wrote it. Anything else in its place is the reason there is none.
final _number = RegExp(r'^-?\d+(\.\d+)?$');

double _size(Decimal value) => double.parse('$value');

const _figures = {'money', 'percent', 'count', 'quantity', 'decimal'};

/// One place of the paper: what the file says there, and whether it was measured.
class PaperCell {
  const PaperCell(this.type, this.words, this.isEstimate);

  final String type;
  final String words;
  final bool isEstimate;

  bool get isKnown => _number.hasMatch(words);
  Decimal? get value => isKnown ? Decimal.tryParse(words) : null;
}

/// The answer of a report by its columns: those that say what a row is about, and those that hold a figure.
class CustomPaper {
  CustomPaper(this.report, this.strings, this.formats)
    : answer = mapOf(report['answer']),
      columns = rowsOf(mapOf(mapOf(report['answer'])['data'])['columns']),
      rows = listOf(mapOf(mapOf(report['answer'])['data'])['rows']);

  final Json report;
  final Strings strings;
  final Formats formats;
  final Json answer;
  final List<Json> columns;
  final List<dynamic> rows;

  Json get meta => mapOf(answer['meta']);
  int get total => (meta['total'] as num?)?.toInt() ?? rows.length;
  bool get isWhole => total <= rows.length;
  String get currency => '${meta['currency'] ?? ''}';
  String get days =>
      formats.range('${mapOf(meta['period'])['from']}', '${mapOf(meta['period'])['to']}') ?? '';

  late final List<int> figures = [
    for (final (at, column) in columns.indexed)
      if (_figures.contains(column['type'])) at,
  ];
  late final List<int> heads = [
    for (var at = 0; at < columns.length; at++)
      if (!figures.contains(at)) at,
  ];

  /// The figure the page opens on: the first amount, or the first figure of all.
  int? get opensOn =>
      figures.where((at) => columns[at]['type'] == 'money').firstOrNull ?? figures.firstOrNull;

  bool get isOverTime => heads.length == 1 && columns[heads.single]['type'] == 'date';

  String label(int at) => '${columns[at]['label']}';

  PaperCell cell(int row, int at) {
    final behind = listOf(mapOf(answer['data'])['figures']);
    final figure = Metric.from(listOf(behind.elementAtOrNull(row)).elementAtOrNull(at));
    final value = figure.isAvailable ? figure.raw : listOf(rows[row]).elementAtOrNull(at);

    return PaperCell('${columns[at]['type']}', '${value ?? ''}', figure.isEstimate);
  }

  /// What a row is about, by its first name, and by the others under it.
  String head(int row, int at) {
    final words = cell(row, at).words;
    if (words.isEmpty) return '—';

    return columns[at]['type'] == 'date' ? formats.bucket(words, '${report['grain']}') : words;
  }

  String nameOf(int row) => formats.list([for (final at in heads) isolated(head(row, at))]);

  /// The figure with its unit, or the reason there is none.
  String said(PaperCell cell) {
    if (cell.words.isEmpty) return '—';
    if (!cell.isKnown) return cell.words;

    return switch (cell.type) {
      'money' => '${exactly(formats, cell.words)} $currency'.trim(),
      'percent' => '${quantityOf(formats, cell.words)}%',
      _ => quantityOf(formats, cell.words),
    };
  }

  bool isAllEstimate(int at) =>
      rows.isNotEmpty &&
      [for (var row = 0; row < rows.length; row++) row]
          .every((row) => cell(row, at).isEstimate || !cell(row, at).isKnown) &&
      [for (var row = 0; row < rows.length; row++) row].any((row) => cell(row, at).isEstimate);

  Measure measure(int at) => switch (columns[at]['type']) {
    'money' => Measure(currency: currency),
    'percent' => const Measure(unit: '%'),
    _ => const Measure(),
  };

  /// The rows by the size of one figure, the largest first; null where one is not known, is below nought, or where the
  /// answer holds only the first of its rows: then nobody can say which is the largest.
  List<int>? bySize(int at) {
    if (!isWhole || rows.length < 2 || isOverTime) return null;
    final values = [for (var row = 0; row < rows.length; row++) cell(row, at).value];
    if (values.any((one) => one == null || one.negative) || values.every((one) => one!.isZero)) {
      return null;
    }

    return [for (var row = 0; row < rows.length; row++) row]
      ..sort((a, b) => _size(values[b]!).compareTo(_size(values[a]!)));
  }
}

/// What the report says, by the figure that is chosen: on the black piece and at the end of every row.
class ReportOnShow extends StatefulWidget {
  const ReportOnShow(this.paper, {super.key, required this.about, this.file, this.schema});

  final CustomPaper paper;
  final Widget about;
  final Widget Function(Cuts? grip)? file;
  final RecordAct? schema;

  @override
  State<ReportOnShow> createState() => _ReportOnShowState();
}

class _ReportOnShowState extends State<ReportOnShow> {
  String? _key;

  CustomPaper get paper => widget.paper;

  int? get _at =>
      paper.figures.where((at) => paper.columns[at]['key'] == _key).firstOrNull ?? paper.opensOn;

  @override
  Widget build(BuildContext context) {
    final strings = paper.strings;
    final at = _at;
    final mayRun = paper.report['may_be_run'] == true;
    final hasRows = mayRun && paper.rows.isNotEmpty && at != null;
    final isAlone = paper.rows.length == 1 && paper.heads.isEmpty;

    return Sides([
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: gripped(
          context,
          above: (grip) => hasRows
              ? _Says(paper, at, grip: grip, onChoose: (key) => setState(() => _key = key))
              : _SaysNothing(paper, grip: grip),
          below: widget.file,
        ),
      ),
      if (hasRows && !isAlone) _Rows(paper, at),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            widget.about,
            if (widget.schema case final schema?)
              Tile(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.two,
                  children: [
                    SmallWords([strings('legal.filing.reports.schemaFor')]),
                    ActRow([schema]),
                  ],
                ),
              ),
          ],
        ),
      ),
      if (mayRun)
        SmallWords([
          for (final sentence in listOf(paper.meta['notes'])) '$sentence',
          strings('legal.filing.reports.draft'),
        ]),
    ]);
  }
}

/// No row, or a report that cannot be run: why, in the place of the figure.
class _SaysNothing extends StatelessWidget {
  const _SaysNothing(this.paper, {this.grip});

  final CustomPaper paper;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = paper.strings;
    final isStopped = paper.report['may_be_run'] != true;
    // No row because nobody could say is not no row because nothing was recorded.
    final unanswered = mapOf(paper.meta['unanswered']);
    final why = isStopped
        ? [
            for (final problem in rowsOf(paper.report['problems']))
              ?inLanguage(strings, problem['message'], problem['message_ar']),
          ]
        : [
            inLanguage(strings, unanswered['en'], unanswered['ar']) ??
                strings('legal.filing.reports.noRows'),
          ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(isStopped ? strings('legal.filing.reports.stopped') : paper.days),
            for (final (at, sentence) in why.indexed)
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: Text(
                  sentence,
                  style: at == 0 ? FigureSize.head.words(context) : context.type.bodyMedium,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One figure over its days or its rows, and all of them where the report has a single row.
class _Says extends StatelessWidget {
  const _Says(this.paper, this.at, {this.grip, required this.onChoose});

  final CustomPaper paper;
  final int at;
  final Cuts? grip;
  final ValueChanged<String> onChoose;

  bool get isDrawnOverTime =>
      paper.isOverTime &&
      paper.rows.length > 1 &&
      [for (var row = 0; row < paper.rows.length; row++) row]
          .any((row) => paper.cell(row, at).isKnown);

  Future<void> _choose(BuildContext context) async {
    final key = await showChoiceSheet<String>(
      context,
      title: paper.strings('legal.filing.reports.form.figures'),
      choices: [
        for (final one in paper.figures) ('${paper.columns[one]['key']}', paper.label(one), null),
      ],
      value: '${paper.columns[at]['key']}',
    );
    if (key != null) onChoose(key);
  }

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = paper.strings;
        final isAlone = paper.rows.length == 1 && paper.heads.isEmpty;
        final hasChoice = paper.figures.length > 1 && !isAlone;
        final isLedByDays = !isAlone && !isDrawnOverTime && paper.bySize(at) == null;
        final days = Text(
          paper.days,
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // Which row is the largest nobody can say here: the days lead, and the rows tell the rest.
            if (isLedByDays) LeadWord(paper.days) else days,
            if (hasChoice)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: ScopePick(
                  label: strings('legal.filing.reports.form.figures'),
                  value: paper.label(at),
                  onTap: () => _choose(context),
                ),
              )
            else
              Headline(paper.label(at)),
            // Over its days the line that is read says it itself.
            if (!isDrawnOverTime &&
                (paper.isAllEstimate(at) || (isAlone && paper.cell(0, at).isEstimate)))
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: EstimateMark(strings('metric.estimate')),
              ),
            if (!isLedByDays) InHue((hues) => hues.violet, child: _drawing(context, isAlone)),
            if (grip != null) AboveGrip(grip),
          ],
        );
      },
    ),
  );

  Widget _drawing(BuildContext context, bool isAlone) {
    if (isAlone) return _alone(context);
    if (isDrawnOverTime) {
      final grain = '${paper.report['grain']}';

      return Columns(
        [
          for (var row = 0; row < paper.rows.length; row++)
            Plot(
              paper.formats.bucketShort(paper.cell(row, paper.heads.single).words, grain),
              paper.cell(row, at).value,
              whole: paper.head(row, paper.heads.single),
              isEstimate: paper.cell(row, at).isEstimate,
            ),
        ],
        says: paper.label(at),
        measure: paper.measure(at),
      );
    }

    final order = paper.bySize(at)!;
    return Bodies(
      [
        for (final row in order.take(_drawn))
          if (!paper.cell(row, at).value!.isZero)
            Body(paper.nameOf(row), paper.cell(row, at).value!),
      ],
      says: paper.label(at),
      measure: paper.measure(at),
    );
  }

  Widget _large(BuildContext context, PaperCell cell) => cell.isKnown
      ? Align(
          alignment: AlignmentDirectional.centerStart,
          child: Digits(
            cell.value,
            currency: cell.type == 'money' ? paper.currency : null,
            unit: cell.type == 'percent' ? '%' : '',
            decimals: cell.words.contains('.') ? cell.words.split('.').last.length : 0,
            style: FigureSize.high.style(context),
            mayFold: true,
          ),
        )
      : Text(paper.said(cell), style: FigureSize.head.words(context));

  /// The only row: its first amount large, the others beneath on its scale where they are money as well.
  Widget _alone(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      _large(context, paper.cell(0, at)),
      if (paper.figures.length > 1)
        Pairs([
          for (final other in paper.figures)
            if (other != at)
              (
                paper.label(other),
                together(paper.strings, [
                  isolated(paper.said(paper.cell(0, other))),
                  if (paper.cell(0, other).isEstimate) amidLine(paper.strings('metric.estimate')),
                ]),
              ),
        ]),
    ],
  );
}

/// Its rows: what each is about, and the figure that is chosen at the end. The others stand under the name, or open
/// under the row where there are more than one of them.
class _Rows extends StatelessWidget {
  const _Rows(this.paper, this.at);

  final CustomPaper paper;
  final int at;

  String _told(int row, int other) {
    final cell = paper.cell(row, other);

    return together(paper.strings, [
      isolated(paper.said(cell)),
      if (cell.isEstimate) amidLine(paper.strings('metric.estimate')),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = paper.strings;
    final formats = paper.formats;
    final others = [
      for (final one in paper.figures)
        if (one != at) one,
    ];

    Widget row(int row) {
      final cell = paper.cell(row, at);
      final name = paper.heads.isEmpty ? paper.label(at) : paper.head(row, paper.heads.first);
      final about = [
        for (final head in paper.heads.skip(1)) isolated(paper.head(row, head)),
        if (!cell.isKnown && cell.words.isNotEmpty) cell.words,
        if (cell.isEstimate && !paper.isAllEstimate(at)) strings('metric.estimate'),
        if (others.length == 1) '${paper.label(others.single)} ${_told(row, others.single)}',
      ].join('\n');
      final figure = isolated(cell.isKnown ? paper.said(cell) : '—');

      return others.length > 1
          ? FoldRow(
              name: name,
              about: about.isEmpty ? null : about,
              figureText: figure,
              within: (context) =>
                  Pairs([for (final other in others) (paper.label(other), _told(row, other))]),
            )
          : EntryRow(name: name, about: about.isEmpty ? null : about, figureText: figure);
    }

    return FirstFew(
      count: paper.rows.length,
      most: _shown,
      builder: (context, shown, more) => RowPanel(
        title: strings('legal.filing.reports.rows'),
        about: [
          paper.label(at),
          if (!paper.isWhole)
            strings('legal.filing.reports.firstRows', {
              'shown': isolated(formats.count(paper.rows.length)),
              'all': isolated(formats.count(paper.total)),
            }),
        ].join('\n'),
        children: [for (var one = 0; one < shown; one++) row(one), ...more],
      ),
    );
  }
}

/// The file this report is made for: taken from here, or why it cannot be.
class ReportFile extends StatelessWidget {
  const ReportFile(this.report, {super.key, this.take, this.schema, this.grip});

  final Json report;
  final RecordAct? take;
  final RecordAct? schema;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: take == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(strings('legal.filing.reports.form.format'), style: context.type.bodySmall),
                  Text(formatName(report['format']), style: FigureSize.high.words(context)),
                ],
              ),
            ),
            FileNeeds(report['file_needs']),
            if (schema != null) SmallWords([strings('legal.filing.reports.schemaFor')]),
            if (take != null || schema != null) ActRow([?take, ?schema]),
          ],
        ),
      ),
    );
  }
}

/// What it is made of, whose figures it holds, who put it together and who may open it.
class AboutReport extends StatelessWidget {
  const AboutReport(
    this.report, {
    super.key,
    required this.desk,
    required this.isFileShown,
    this.acts = const [],
  });

  final Json report;
  final Desk desk;
  final List<RecordAct> acts;

  /// Whether the kind of file stands on a piece of its own.
  final bool isFileShown;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final filters = desk.filters;
    String said(String key) => strings('legal.filing.reports.$key');

    return Tile(
      title: said('one'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (said('what'), madeOf(strings, formats, report)),
            (
              said('companies'),
              formats.list([
                for (final company in filters.available)
                  if (filters.companyIds.isEmpty || filters.companyIds.contains(company.id))
                    isolated(company.displayName),
              ]),
            ),
            (said('author'), named(report['author'])),
            if (!isFileShown) (said('form.format'), formatName(report['format'])),
          ]),
          SmallWords([said(report['shared'] == true ? 'shared' : 'onlyYou')]),
          if (acts.isNotEmpty) ActRow(acts),
        ],
      ),
    );
  }
}
