/// One check: what it found in a company's books, what to do about it, how it looks, and the same
/// question asked about other days.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'area_pieces.dart' show InWindow, gripped;
import 'audit_finding_screen.dart';
import 'audit_pieces.dart';

class AuditCheckScreen extends StatelessWidget {
  const AuditCheckScreen({
    super.key,
    required this.books,
    required this.check,
    this.year,
    this.onChanged,
  });

  final AuditBooks books;
  final String check;

  /// Only what concerns this year. The reader can let go of it.
  final String? year;

  /// Something on the page changed what the page before it says.
  final VoidCallback? onChanged;

  @override
  Widget build(BuildContext context) => AuditRecordPage(
    title: Strings.of(context)('legal.audit.title'),
    kind: 'check',
    panel: true,
    hasSides: true,
    load: () => books.calls.findings(
      companyId: books.companyId,
      check: check,
      state: _states.first,
      year: year,
    ),
    builder: _about,
  );

  Widget _about(BuildContext context, Map<String, dynamic> answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final about = mapOf(meta['check']);
    final company = mapOf(meta['company']);
    final these = books.of(countOf(company['id']));

    final again = _AskAgain(books: these, check: check);
    final isDrawn = _CheckLead.months(formatsOf(context), rowsOf(answer['data']), meta).isNotEmpty;

    // In a window the other period stands under what is to be done where the months make the lead as high as the two.
    return InWindow(
      (isWide) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...gripped(
            context,
            above: (grip) => _CheckLead(
              rows: rowsOf(answer['data']),
              meta: meta,
              about: about,
              company: company,
              year: year,
              grip: grip,
            ),
            below: (grip) => _ToDo(about, grip: grip),
            beneath: [if (isWide && isDrawn) again],
          ),
          Sides([
            _Found(
              books: these,
              check: check,
              severity: '${about['severity']}',
              year: year,
              first: answer,
              onChanged: onChanged,
            ),
            if (!isWide || !isDrawn) Aside(again),
            Aside(
              RowPanel(
                foot: const AuditStanding(),
                children: [
                  FoldRow(
                    name: strings('legal.audit.check.how'),
                    within: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: paragraphs(context, [
                        wordsOf(strings, about, 'method'),
                        wordsOf(strings, meta, 'not_an_audit_opinion'),
                        wordsOf(strings, meta, 'source_is_read_only'),
                      ]),
                    ),
                  ),
                ],
              ),
            ),
          ]),
        ],
      ),
    );
  }
}

/// How many findings of this check stand open, among all it read where that is known.
class _CheckLead extends StatelessWidget {
  const _CheckLead({
    required this.rows,
    required this.meta,
    required this.about,
    required this.company,
    required this.year,
    this.grip,
  });

  final List<AuditRow> rows;
  final AuditRow meta;
  final AuditRow about;
  final AuditRow company;
  final String? year;
  final Cuts? grip;

  /// How many of them lie in each month from the first to the last. Only where every one of them is in hand and has its day.
  static List<Plot> months(Formats formats, List<AuditRow> rows, AuditRow meta) {
    final days = [for (final row in rows) '${row['date'] ?? ''}'];
    if (days.length != countOf(meta['total']) || days.any((day) => day.length < 7)) return const [];
    final counts = <String, int>{};
    for (final day in days) {
      counts.update(day.substring(0, 7), (n) => n + 1, ifAbsent: () => 1);
    }
    final keys = counts.keys.toList()..sort();
    if (keys.length < 2) return const [];
    final plots = <Plot>[];
    var [year, month] = keys.first.split('-').map(int.parse).toList();
    for (var key = keys.first; key.compareTo(keys.last) <= 0;) {
      plots.add(
        Plot('$month', Decimal.tryParse(counts[key] ?? 0), whole: monthLabel(formats, key)),
      );
      (year, month) = month == 12 ? (year + 1, 1) : (year, month + 1);
      key = '$year-${'$month'.padLeft(2, '0')}';
    }

    return plots.length > 24 ? const [] : plots;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final open = countOf(meta['total']);
    final months = _CheckLead.months(formats, rows, meta);

    return Tile(
      title: wordsOf(strings, about, 'title') ?? '',
      about: isolated('${company['name'] ?? ''}'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(formats.count(open), style: FigureSize.lead.style(context)),
                Text(strings('legal.audit.open'), style: context.type.labelLarge),
              ],
            ),
            if (months.length > 1)
              InHue(
                AuditOutcomes.hueOf('${about['severity']}'),
                child: Columns(
                  months,
                  says: strings('legal.audit.check.byMonth'),
                  high: 76,
                  waitsForFinger: true,
                  atRest: ProseText(
                    strings('legal.audit.check.byMonth'),
                    style: context.type.bodySmall,
                  ),
                ),
              ),
            AboveGrip(
              grip,
              child: ProseText(
                [
                  strings('legal.audit.severity.${about['severity']}'),
                  strings('legal.audit.confidence.${about['confidence']}'),
                ].join('\n'),
                style: context.type.bodyMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// What puts right what the check found: a block of its own where it should not wait.
class _ToDo extends StatelessWidget {
  const _ToDo(this.about, {this.grip});

  final AuditRow about;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      block: about['severity'] == 'urgent' ? (hues) => hues.coral : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.audit.check.toDo'))),
            ProseText(wordsOf(strings, about, 'remediation') ?? '', style: context.type.bodyLarge),
          ],
        ),
      ),
    );
  }
}

const _states = ['open', 'explained', 'gone'];

/// What the check found, one state of it at a time.
class _Found extends StatefulWidget {
  const _Found({
    required this.books,
    required this.check,
    required this.severity,
    required this.year,
    required this.first,
    required this.onChanged,
  });

  final AuditBooks books;
  final String check;
  final String severity;
  final String? year;

  /// The open findings, which the page has already asked for.
  final Map<String, dynamic> first;
  final VoidCallback? onChanged;

  @override
  State<_Found> createState() => _FoundState();
}

class _FoundState extends State<_Found> {
  late String? _year = widget.year;
  String _state = _states.first;
  int _pages = 1;

  void _narrow(VoidCallback how) => setState(() {
    how();
    _pages = 1;
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.audit.found'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Semantics(
            container: true,
            label: strings('legal.audit.col.state'),
            child: Segments<String>(
              isWide: true,
              choices: [for (final state in _states) (state, strings('legal.audit.state.$state'))],
              chosen: _state,
              onChoose: (state) => _narrow(() => _state = state),
            ),
          ),
          if (_year case final only?)
            Wrap(
              spacing: Space.four,
              crossAxisAlignment: WrapCrossAlignment.center,
              alignment: WrapAlignment.spaceBetween,
              children: [
                ProseText(
                  strings('legal.audit.check.year', {'year': only}),
                  style: context.type.bodyMedium,
                ),
                WordLink(
                  strings('legal.audit.check.everyYear'),
                  onPressed: () => _narrow(() => _year = null),
                ),
              ],
            ),
          AsyncSection<Map<String, dynamic>>(
            key: ValueKey('$_state/$_year'),
            initial: _state == _states.first && _year == widget.year ? widget.first : null,
            load: () => widget.books.calls.findings(
              companyId: widget.books.companyId,
              check: widget.check,
              state: _state,
              year: _year,
              pages: _pages,
            ),
            builder: _rows,
          ),
        ],
      ),
    );
  }

  static bool _foundAfter(AuditRow row, String year) =>
      '${listOf(row['affected_periods']).lastOrNull ?? ''}'.compareTo('$year-12') > 0;

  Widget _rows(BuildContext context, Map<String, dynamic> answer) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final said = noteOfAll(strings, formatsOf(context), rows);
    final usual = said ?? noteOfMost(strings, formatsOf(context), rows);
    final lookedAt = mapOrNull(meta['looked_at']);

    final quiet = context.type.bodyMedium;
    final amounts = [for (final row in rows) ?_amountOf(row)];
    final currencies = {
      for (final row in rows)
        if (row['amount'] != null) row['currency'],
    };
    final most = currencies.length == 1 && amounts.length > 1 ? amounts.reduce(math.max) : 0.0;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (usual != null)
          ProseText(
            said != null
                ? strings('legal.audit.each', {'said': said})
                : strings('legal.law.mostly', {'what': usual.replaceFirst(RegExp(r'\.$'), '')}),
            style: quiet,
          ),
        // An account stands under every year it was found in, and its amount is that of the latest.
        if (_year case final only? when rows.any((row) => _foundAfter(row, only)))
          ProseText(strings('legal.audit.check.foundLater'), style: quiet),
        if (rows.isEmpty) Blank(title: strings('legal.audit.check.empty.$_state'), room: Room.row),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final row in rows)
              _Finding(
                books: widget.books,
                row: row,
                most: most,
                hue: AuditOutcomes.hueOf(_state == _states.first ? widget.severity : ''),
                saidAbove: usual,
                onChanged: () {
                  SectionedPage.refresh(this.context);
                  widget.onChanged?.call();
                },
              ),
          ],
        ),
        if (countOf(meta['page']) < countOf(meta['last_page']))
          _More(shown: rows.length, total: countOf(meta['total']), onMore: () => _pages += 1),
        // A year nobody looked back to is said on the list of years.
        if (lookedAt != null || _year == null) _LastRun(lookedAt),
      ],
    );
  }
}

double? _amountOf(AuditRow row) => double.tryParse('${row['amount'] ?? ''}')?.abs();

/// What the last run said of the check beside what it found: how much it looked at, what of that it
/// did not judge, or why it could not look. An empty list above is read by this.
class _LastRun extends StatelessWidget {
  const _LastRun(this.said);

  /// Null where no run has asked it.
  final AuditRow? said;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final said = this.said;
    final notes = rowsOf(said?['unjudged']);
    final examined = said?['examined'];
    final words = said == null
        ? strings('legal.audit.check.never')
        : wordsOf(strings, said, 'reason') ??
              (examined == null
                  ? null
                  : '${strings.plural('legal.audit.examined', countOf(examined))}.');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Headline(
          strings('legal.audit.check.last'),
          about: said == null
              ? null
              : strings('legal.audit.check.lastOver', {
                  'when': formats.date('${said['finished_at']}'),
                  'days': stretchLabel(formats, said),
                }),
        ),
        if (words != null) ProseText(words, style: context.type.bodyMedium),
        if (notes.isNotEmpty) LeftOut(strings('legal.audit.check.leftOut'), notes),
      ],
    );
  }
}

/// One finding in the list, told from the others by the record it names: what was found there, and
/// what it comes to. A finding about no record is told by what was found.
class _Finding extends StatelessWidget {
  const _Finding({
    required this.books,
    required this.row,
    required this.most,
    required this.hue,
    required this.saidAbove,
    required this.onChanged,
  });

  final AuditBooks books;
  final AuditRow row;

  /// The largest amount beside it, or nought where they cannot be laid on one scale.
  final double most;
  final HueStep Function(Spectrum hues) hue;

  /// What stands over the list, because every row of it or nearly every one says it.
  final String? saidAbove;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final name = recordName(formats, row);
    final note = wordsOf(strings, row, 'note');

    final amount = _amountOf(row);

    final beside = [
      if (name != null && note != null && note != saidAbove) note,
      if (row['date'] != null && row['kind'] != 'month') isolated(formats.date('${row['date']}')),
    ];

    return EntryRow(
      name: name == null ? note ?? '—' : isolated(name),
      about: beside.isEmpty ? null : beside.join('\n'),
      state: row['new'] == true
          ? NewsMark(strings('legal.audit.state.new'), news: News.watch)
          : null,
      figure: row['amount'] == null
          ? null
          : MoneyText(
              row['amount'],
              currency: row['currency'] as String?,
              decimals: moneyDecimals([row['currency_decimals']]),
              style: FigureSize.row.style(context),
            ),
      beneath: amount == null || most == 0
          ? null
          : InHue(
              hue,
              child: ExcludeSemantics(
                child: Bullet(value: amount, of: most, high: Space.two),
              ),
            ),
      goesOn: true,
      onTap: () => openPage<void>(
        context,
        AuditFindingScreen(books: books, id: countOf(row['id']), onChanged: onChanged),
      ),
    );
  }
}

/// How many are shown, and the next of them.
class _More extends StatefulWidget {
  const _More({required this.shown, required this.total, required this.onMore});

  final int shown;
  final int total;

  /// The list is to reach a page further the next time it is asked for.
  final VoidCallback onMore;

  @override
  State<_More> createState() => _MoreState();
}

class _MoreState extends State<_More> with Acts {
  Future<void> _more() async {
    widget.onMore();
    await askAgain(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Wrap(
          spacing: Space.four,
          runSpacing: Space.two,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Act(strings('app.more'), onPressed: busy ? null : () => act(_more)),
            ProseText(
              '${formats.count(widget.shown)} ${strings('app.of')} ${formats.count(widget.total)}',
              style: context.type.bodySmall,
            ),
          ],
        ),
      ],
    );
  }
}

/// The same check asked now, about days the reader chooses.
///
/// The runs keep what was found and not the figures it was found in. Some checks set two of those
/// side by side month by month, and that is worked out here, when somebody wants to see it.
class _AskAgain extends StatefulWidget {
  const _AskAgain({required this.books, required this.check});

  final AuditBooks books;
  final String check;

  @override
  State<_AskAgain> createState() => _AskAgainState();
}

class _AskAgainState extends State<_AskAgain> with Acts {
  late String? _to = Formats.apiDate(DateTime.now());
  late String? _from = '${_to!.split('-').first}-01-01';
  Map<String, dynamic>? _answer;

  Future<void> _look() async {
    setState(() => _answer = null);

    await act(() async {
      final answer = await widget.books.calls.check(
        widget.check,
        companyId: widget.books.companyId!,
        from: _from!,
        to: _to!,
      );
      if (mounted) setState(() => _answer = mapOf(answer['data']));
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final answer = _answer;

    final days = [
      DayField(
        label: strings('legal.audit.check.from'),
        value: _from,
        required: true,
        to: todayHere(),
        onChanged: (day) => setState(() => _from = day),
      ),
      DayField(
        label: strings('legal.audit.check.to'),
        value: _to,
        required: true,
        to: todayHere(),
        onChanged: (day) => setState(() => _to = day),
      ),
    ];

    return Tile(
      title: strings('legal.audit.check.another'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          // The two ends of one stretch stand beside each other while both can be read.
          if (MediaQuery.textScalerOf(context).scale(1) < 1.2)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.two,
              children: [for (final day in days) Expanded(child: day)],
            )
          else
            ...days,
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(strings('legal.audit.check.look'), onPressed: busy ? null : _look),
          ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          if (answer != null) ..._said(context, strings, answer),
        ],
      ),
    );
  }

  List<Widget> _said(BuildContext context, Strings strings, Map<String, dynamic> answer) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final result = mapOrNull(answer['result']);
    final evidence = rowsOf(result?['evidence']);
    final affected = countOf(result?['affected']);
    final examined = result?['examined'];
    final table = mapOrNull(mapOf(result?['figures'])['table']);
    final shared = noteOfAll(strings, formats, evidence);
    // The months are in the table already, each with its figures.
    final listed = table != null && evidence.every((row) => row['kind'] == 'month')
        ? const <AuditRow>[]
        : evidence;
    final reasons = {
      for (final row in rowsOf(answer['not_checked'])) ?wordsOf(strings, row, 'reason'),
    };

    return [
      Padding(
        padding: EdgeInsets.zero,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 4,
          children: [
            Text(
              formats.range('${answer['from']}', '${answer['to']}') ?? '',
              style: theme.textTheme.labelLarge,
            ),
            if (result != null)
              ProseText(
                [
                  affected > 0
                      ? strings.plural('legal.audit.check.foundHere', affected)
                      : strings('legal.audit.check.nothing'),
                  if (examined != null)
                    '${strings.plural('legal.audit.examined', countOf(examined))}.',
                  if (evidence.length < affected)
                    strings('legal.audit.check.first', {'n': formats.count(evidence.length)}),
                  if (shared != null) strings('legal.audit.each', {'said': shared}),
                ].join(' '),
                style: theme.textTheme.bodyLarge,
              ),
            for (final reason in reasons) ProseText(reason, style: theme.textTheme.bodyLarge),
          ],
        ),
      ),
      if (table != null) FigureTable(table),
      for (final row in listed)
        Padding(
          padding: EdgeInsets.zero,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (recordName(formats, row) case final name?)
                RecordLink(
                  auth: widget.books.auth,
                  filters: widget.books.filters,
                  reference: name,
                  link: mapOrNull(row['link']),
                  companyId: widget.books.companyId!,
                ),
              ProseText(
                [
                  if (shared == null) ?wordsOf(strings, row, 'note'),
                  if (row['date'] != null) isolated(formats.date('${row['date']}')),
                ].join(strings('list.separator')),
                style: theme.textTheme.bodyMedium,
              ),
            ],
          ),
        ),
      if (rowsOf(result?['unjudged']) case final notes when notes.isNotEmpty)
        Padding(
          padding: EdgeInsets.zero,
          child: LeftOut(strings('legal.audit.check.leftOut'), notes),
        ),
    ];
  }
}

/// The figures a check set side by side, a block to each month, as the server labels them.
class FigureTable extends StatelessWidget {
  const FigureTable(this.table, {super.key});

  /// `{title, title_ar, currency, currency_decimals, columns: [{key, label, label_ar, kind}], rows}`
  final Map<String, dynamic> table;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final [name, ...figures] = rowsOf(table['columns']);

    final rows = rowsOf(table['rows']);

    /// The two amounts that are set side by side, on one scale through all months.
    final drawn = [
      for (final column in figures)
        if (column['kind'] == 'money' &&
            rows.every((row) => (double.tryParse('${row[column['key']]}') ?? 0) >= 0))
          column['key'],
    ].take(2).toList();
    final most = [
      for (final row in rows)
        for (final key in drawn) double.tryParse('${row[key]}') ?? 0.0,
    ].fold(0.0, math.max<double>);

    Widget value(AuditRow row, AuditRow column, TextStyle? style) => FactValue(
      value: row[column['key']],
      kind: '${column['kind']}',
      currency: table['currency'] as String?,
      decimals: table['currency_decimals'],
      style: style,
    );

    return Padding(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(wordsOf(strings, table, 'title') ?? '', style: theme.textTheme.titleMedium),
          for (final row in rows) ...[
            const SizedBox(height: 12),
            value(row, name, theme.textTheme.labelLarge),
            const SizedBox(height: 2),
            for (final column in figures) ...[
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 2),
                child: FigureRow(
                  start: Text(
                    wordsOf(strings, column, 'label') ?? '',
                    style: theme.textTheme.bodyMedium,
                  ),
                  end: value(row, column, theme.textTheme.bodyLarge),
                ),
              ),
              if (drawn.length == 2 && most > 0 && drawn.contains(column['key']))
                if (double.tryParse('${row[column['key']]}') case final amount?)
                  InHue(
                    (hues) => column['key'] == drawn.first ? hues.violet : hues.azure,
                    child: ExcludeSemantics(
                      child: Bullet(value: amount, of: most, high: Space.two),
                    ),
                  ),
            ],
          ],
        ],
      ),
    );
  }
}
