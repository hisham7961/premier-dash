/// One check: what it found in a company's books, what to do about it, how it looks, and the same
/// question asked about other days.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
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
    final theme = Theme.of(context);
    final meta = mapOf(answer['meta']);
    final about = mapOf(meta['check']);
    final company = mapOf(meta['company']);
    final these = books.of(countOf(company['id']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(wordsOf(strings, about, 'title') ?? '', style: theme.textTheme.headlineSmall),
            const SizedBox(height: 2),
            Text(isolated('${company['name'] ?? ''}'), style: theme.textTheme.bodyMedium),
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: [
                SeverityChip(about['severity']),
                StatusChip(strings('legal.audit.confidence.${about['confidence']}')),
              ],
            ),
            const SizedBox(height: 14),
            Text(strings('legal.audit.check.toDo'), style: theme.textTheme.labelLarge),
            const SizedBox(height: 2),
            ProseText(
              wordsOf(strings, about, 'remediation') ?? '',
              style: theme.textTheme.bodyLarge,
            ),
          ],
        ),
        const AuditStanding(),
        _Found(books: these, check: check, year: year, first: answer, onChanged: onChanged),
        _AskAgain(books: these, check: check),
        AuditNotes([
          AuditNote(
            title: strings('legal.audit.check.how'),
            children: paragraphs(context, [
              wordsOf(strings, about, 'method'),
              wordsOf(strings, meta, 'not_an_audit_opinion'),
              wordsOf(strings, meta, 'source_is_read_only'),
            ]),
          ),
        ]),
      ],
    );
  }
}

const _states = ['open', 'explained', 'gone'];

/// What the check found, one state of it at a time.
class _Found extends StatefulWidget {
  const _Found({
    required this.books,
    required this.check,
    required this.year,
    required this.first,
    required this.onChanged,
  });

  final AuditBooks books;
  final String check;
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
    final theme = Theme.of(context);

    return AuditList(
      title: strings('legal.audit.found'),
      head: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ChoiceMenu<String>(
            value: _state,
            label: strings('legal.audit.col.state'),
            choices: [for (final state in _states) (state, strings('legal.audit.state.$state'))],
            onChanged: (state) => _narrow(() => _state = state ?? _state),
          ),
          if (_year case final only?) ...[
            const SizedBox(height: 8),
            FigureRow(
              start: ProseText(
                strings('legal.audit.check.year', {'year': only}),
                style: theme.textTheme.bodyMedium,
              ),
              end: TextButton(
                onPressed: () => _narrow(() => _year = null),
                child: Text(strings('legal.audit.check.everyYear')),
              ),
            ),
          ],
        ],
      ),
      body: AsyncSection<Map<String, dynamic>>(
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
    );
  }

  static bool _foundAfter(AuditRow row, String year) =>
      '${listOf(row['affected_periods']).lastOrNull ?? ''}'.compareTo('$year-12') > 0;

  Widget _rows(BuildContext context, Map<String, dynamic> answer) {
    final strings = Strings.of(context);
    final rows = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final said = noteOfAll(strings, formatsOf(context), rows);
    final lookedAt = mapOrNull(meta['looked_at']);

    final list = AuditRows(empty: strings('legal.audit.check.empty.$_state'), [
      if (said != null)
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: ProseText(
            strings('legal.audit.each', {'said': said}),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        ),
      // An account stands under every year it was found in, and its amount is that of the latest.
      if (_year case final only? when rows.any((row) => _foundAfter(row, only)))
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: ProseText(
            strings('legal.audit.check.foundLater'),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        ),
      for (final row in rows)
        _Finding(
          books: widget.books,
          row: row,
          saidAbove: said != null,
          onChanged: () {
            SectionedPage.refresh(this.context);
            widget.onChanged?.call();
          },
        ),
      if (countOf(meta['page']) < countOf(meta['last_page']))
        _More(shown: rows.length, total: countOf(meta['total']), onMore: () => _pages += 1),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        list,
        // A year nobody looked back to is said on the list of years.
        if (lookedAt != null || _year == null) ...[const Divider(), _LastRun(lookedAt)],
      ],
    );
  }
}

/// What the last run said of the check beside what it found: how much it looked at, what of that it
/// did not judge, or why it could not look. An empty list above is read by this.
class _LastRun extends StatelessWidget {
  const _LastRun(this.said);

  /// Null where no run has asked it.
  final AuditRow? said;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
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

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(strings('legal.audit.check.last'), style: theme.textTheme.labelLarge),
          if (said != null)
            ProseText(
              strings('legal.audit.check.lastOver', {
                'when': formats.date('${said['finished_at']}'),
                'days': stretchLabel(formats, said),
              }),
              style: theme.textTheme.bodySmall,
            ),
          if (words != null) ...[
            const SizedBox(height: 4),
            ProseText(words, style: theme.textTheme.bodyLarge),
          ],
          if (notes.isNotEmpty) ...[
            const SizedBox(height: 10),
            LeftOut(strings('legal.audit.check.leftOut'), notes),
          ],
        ],
      ),
    );
  }
}

/// One finding in the list, told from the others by the record it names: what was found there, and
/// what it comes to. A finding about no record is told by what was found.
class _Finding extends StatelessWidget {
  const _Finding({
    required this.books,
    required this.row,
    required this.saidAbove,
    required this.onChanged,
  });

  final AuditBooks books;
  final AuditRow row;

  /// What was found stands over the list, because every row of it says the same.
  final bool saidAbove;
  final VoidCallback onChanged;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final name = recordName(formats, row);
    final note = wordsOf(strings, row, 'note');

    return AuditRowTile(
      title: name == null ? note ?? '—' : isolated(name),
      onTap: () => openPage<void>(
        context,
        AuditFindingScreen(books: books, id: countOf(row['id']), onChanged: onChanged),
      ),
      children: [
        if (name != null && note != null && !saidAbove)
          ProseText(note, style: theme.textTheme.bodyMedium),
        if (row['date'] != null && row['kind'] != 'month')
          Text(formats.date('${row['date']}'), style: theme.textTheme.bodySmall),
        if (row['amount'] != null)
          MoneyText(
            row['amount'],
            currency: row['currency'] as String?,
            decimals: moneyDecimals([row['currency_decimals']]),
            style: theme.textTheme.titleSmall,
          ),
        if (row['new'] == true)
          StatusChip(strings('legal.audit.state.new'), tone: PremierColors.of(context).brand),
      ],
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

    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(16, 6, 8, 6),
      child: FigureRow(
        start: ProseText(
          '${formats.count(widget.shown)} ${strings('app.of')} ${formats.count(widget.total)}',
          style: Theme.of(context).textTheme.bodySmall,
        ),
        end: TextButton(
          onPressed: busy ? null : () => act(_more),
          child: Text(strings('app.more')),
        ),
      ),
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

    return AuditList(
      title: strings('legal.audit.check.another'),
      head: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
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
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: AuditButton(strings('legal.audit.check.look'), onPressed: busy ? null : _look),
          ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
        ],
      ),
      rows: [if (answer != null) ..._said(context, strings, answer)],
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
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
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
          padding: const EdgeInsets.fromLTRB(16, 6, 16, 10),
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
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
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

    Widget value(AuditRow row, AuditRow column, TextStyle? style) => FactValue(
      value: row[column['key']],
      kind: '${column['kind']}',
      currency: table['currency'] as String?,
      decimals: table['currency_decimals'],
      style: style,
    );

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(wordsOf(strings, table, 'title') ?? '', style: theme.textTheme.titleMedium),
          for (final row in rowsOf(table['rows'])) ...[
            const SizedBox(height: 12),
            value(row, name, theme.textTheme.labelLarge),
            const SizedBox(height: 2),
            for (final column in figures)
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
          ],
        ],
      ),
    );
  }
}
