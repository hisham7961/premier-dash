/// What is made out of the own books of a company that is not on Odoo, over days a reader chooses: its
/// statements, and what the checks find in its books.
///
/// Both are made of its entries each time they are opened. Neither is a close: nobody signed it, and it
/// changes with the next entry. The web's `StatementsSection.vue` and `OwnChecks.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart' show ReportColumn;
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/report_tables.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'audit_pieces.dart' show AuditStanding, checkNames;
import 'books_in_hand.dart' show bookStanding;
import 'closing_finding_screen.dart'
    show ClosingCleanChecksScreen, OwnFindingScreen, findingAnswer, findingWorth;
import 'closing_found.dart' show CountInWords;
import 'company_pieces.dart';
import 'company_words.dart' show todayHere;
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';

/// An amount at the places its currency is written with. The books keep more of them: those that hold nothing are left
/// out, and one that holds something stays.
Object? _asWritten(Object? amount, Object? currency) {
  final parts = '${amount ?? ''}'.split('.');
  if (amount == null || Decimal.tryParse('$amount') == null) return amount;

  final places = const {'KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'TND', 'LYD'}.contains(currency) ? 3 : 2;
  final held = (parts.elementAtOrNull(1) ?? '').replaceFirst(RegExp(r'0+$'), '');

  return '${parts.first}.${held.padRight(places, '0')}';
}

typedef _Days = ({String? from, String? to});

String _why(Strings strings, Json missing) {
  final unsaid = strings('metric.unavailable');

  return Metric.from(missing).refusalText(strings.isArabic, strings.or, unsaid) ?? unsaid;
}

/// An answer made over days chosen here: the company's financial year so far, until somebody chooses
/// others.
///
/// Days the server does not take leave the choice standing beside its sentence, so that they can be put
/// right, and nothing is drawn in place of an answer.
class _OverDays extends StatefulWidget {
  const _OverDays({
    required this.about,
    required this.ask,
    required this.frame,
    required this.builder,
    this.atTheEnd = false,
    this.isPicked = false,
  });

  /// What is asked for besides the days, which stay as they are while it changes.
  final Object about;
  final Future<Json> Function(_Days days) ask;

  /// What stands over the answer, around the boxes the days are chosen in.
  final Widget Function(List<Widget> boxes) frame;
  final Widget Function(BuildContext context, Json answer) builder;

  /// What is read stands at the end of one day, so there is no first one to choose.
  final bool atTheEnd;

  /// The days stand as one pick over the answer, and are chosen together in a sheet.
  final bool isPicked;

  @override
  State<_OverDays> createState() => _OverDaysState();
}

class _OverDaysState extends State<_OverDays> {
  _Days _chosen = (from: null, to: null);
  _Days _answered = (from: null, to: null);
  List<String> _refused = const [];

  _Days get _shown => (from: _chosen.from ?? _answered.from, to: _chosen.to ?? _answered.to);

  @override
  void didUpdateWidget(_OverDays old) {
    super.didUpdateWidget(old);
    if (old.about != widget.about) _refused = const [];
  }

  void _choose(_Days days) => setState(() {
    _chosen = days;
    _refused = const [];
  });

  Future<Json> _ask() async {
    try {
      final answer = await widget.ask(_chosen);
      final read = mapOf(answer['data']);
      if (mounted) {
        setState(() => _answered = (from: read['from'] as String?, to: read['to'] as String?));
      }

      return answer;
    } on ApiException catch (cause) {
      if (!cause.isValidation) rethrow;
      if (mounted) setState(() => _refused = refusalsOf(Strings.of(context), cause));

      return const {};
    }
  }

  Widget _box(String label, String? day, ValueChanged<String> choose) => DayField(
    label: Strings.of(context)('legal.books.days.$label'),
    value: day,
    to: DateTime.parse('${todayHere()}T00:00:00Z'),
    required: true,
    onChanged: (day) {
      if (day != null) choose(day);
    },
  );

  @override
  Widget build(BuildContext context) {
    final (:from, :to) = _shown;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        widget.frame([
          if (widget.atTheEnd)
            // A first day that is not on the page is not held against the last one: the server finds it
            // again.
            _box('atTheEnd', to, (day) => _choose((from: null, to: day)))
          else if (widget.isPicked)
            ScopeLine([
              ScopePick(
                label: Strings.of(context)('legal.books.checks.over'),
                value:
                    (from == null || to == null ? null : formatsOf(context).range(from, to)) ??
                    Strings.of(context)('legal.books.checks.over'),
                onTap: () async {
                  final days = await showSheet<_Days>(context, _DaysSheet(_shown));
                  if (days != null && mounted) _choose(days);
                },
              ),
            ])
          else ...[
            _box('from', from, (day) => _choose((from: day, to: to))),
            _box('to', to, (day) => _choose((from: from, to: day))),
          ],
        ]),
        if (_refused.isNotEmpty)
          RefusalNote(_refused)
        else
          AsyncSection<Json>(
            key: ValueKey((widget.about, _chosen)),
            load: _ask,
            rows: 6,
            builder: (context, answer) =>
                answer.isEmpty ? const SizedBox.shrink() : widget.builder(context, answer),
          ),
      ],
    );
  }
}

/// The first and the last of the days, chosen together and then asked for once.
class _DaysSheet extends StatefulWidget {
  const _DaysSheet(this.days);

  final _Days days;

  @override
  State<_DaysSheet> createState() => _DaysSheetState();
}

class _DaysSheetState extends State<_DaysSheet> {
  late _Days _days = widget.days;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    DayField box(String label, String? day, ValueChanged<String?> choose) => DayField(
      label: strings('legal.books.days.$label'),
      value: day,
      to: DateTime.parse('${todayHere()}T00:00:00Z'),
      required: true,
      onChanged: (day) => setState(() => choose(day)),
    );

    return ActSheet(
      title: strings('legal.books.checks.over'),
      action: strings('legal.audit.check.look'),
      busy: false,
      refusals: const [],
      onDone: () => Navigator.of(context).pop(_days),
      children: [
        box('from', _days.from, (day) => _days = (from: day ?? _days.from, to: _days.to)),
        box('to', _days.to, (day) => _days = (from: _days.from, to: day ?? _days.to)),
      ],
    );
  }
}

/// The profit and loss, the balance sheet and the trial balance out of its entries.
///
/// One that would count a month nobody has said anything of is not drawn, and says which months those
/// are.
class StatementsPanel extends StatefulWidget {
  const StatementsPanel(this.desk, {super.key});

  final CompanyDesk desk;

  @override
  State<StatementsPanel> createState() => _StatementsPanelState();
}

class _StatementsPanelState extends State<StatementsPanel> {
  String _which = 'profit_and_loss';

  /// Every statement there is, in the words of the report of the same name. They come with the first
  /// answer.
  List<Json> _kinds = const [];

  Future<Json> _ask(_Days days) async {
    final answer = await widget.desk.record.statement(_which, from: days.from, to: days.to);
    if (mounted) setState(() => _kinds = rowsOf(mapOf(answer['meta'])['statements']));

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.books.statements.$key');

    return _OverDays(
      about: _which,
      ask: _ask,
      atTheEnd: _which == 'balance_sheet',
      isPicked: true,
      frame: (boxes) => Tile(
        title: said('title'),
        about: said('body'),
        child: _kinds.isEmpty
            ? const SizedBox.shrink()
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  ScopeLine([
                    ScopePick(
                      label: said('which'),
                      value: [
                        for (final kind in _kinds)
                          if (kind['key'] == _which)
                            inLanguage(strings, kind['en'], kind['ar']) ?? '',
                      ].join(),
                      onTap: () async {
                        final which = await showChoiceSheet<String>(
                          context,
                          title: said('which'),
                          value: _which,
                          choices: [
                            for (final kind in _kinds)
                              (
                                '${kind['key']}',
                                inLanguage(strings, kind['en'], kind['ar']) ?? '',
                                null,
                              ),
                          ],
                        );
                        if (which != null && mounted) setState(() => _which = which);
                      },
                    ),
                  ]),
                  ...boxes,
                ],
              ),
      ),
      builder: _drawn,
    );
  }

  /// The same days as on the screen. The file says as well how far its months are known to be complete.
  Future<Object?> _take(String format, Json it) async {
    final desk = widget.desk;
    final path = await desk.record.statementFile(_which, {
      'from': it['from'],
      'to': it['to'],
      'format': format,
    });
    if (mounted) await shareDownload(context, desk.auth, path, '$_which-${it['to']}.$format');

    return null;
  }

  Widget _drawn(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final it = mapOf(answer['data']);
    final rows = rowsOf(it['rows']);
    final why = mapOrNull(it['why_not']);

    if (why != null || rows.isEmpty) {
      return Tile(
        child: Blank(
          room: Room.row,
          title: why == null ? strings('legal.books.statements.none') : _why(strings, why),
        ),
      );
    }

    final standing = mapOf(it['completeness']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // Figures out of months nobody approved as complete are never drawn as if they were final.
        if (standing.isNotEmpty && standing['state'] != 'approved')
          StateLine([
            Caution(
              title: bookStanding(strings, standing).label,
              body: inLanguage(strings, standing['en'], standing['ar']) ?? '',
              isGrave: true,
            ),
          ]),
        StatementView(
          columns: [for (final column in rowsOf(it['columns'])) ReportColumn.from(column)],
          // It names the company in one language, and the page is read in the other as well.
          rows: [
            for (final row in rows)
              {
                ...row,
                'company': widget.desk.name(strings),
                for (final column in rowsOf(it['columns']))
                  if (column['type'] == 'money')
                    '${column['id']}': _asWritten(row['${column['id']}'], row['currency']),
              },
          ],
          // A line adds up entries of several months, and those are opened by month above.
          opens: (_) => null,
          foot: widget.desk.mayTakeBooks
              ? ActRow([
                  for (final format in const ['xlsx', 'csv'])
                    RecordAct(
                      strings('legal.books.statements.exportAs', {
                        'format': strings('legal.audit.file.$format'),
                      }),
                      () => _take(format, it),
                      quiet: true,
                    ),
                ])
              : null,
        ),
      ],
    );
  }
}

/// What the checks find in its books. There is no run to wait for: they are made each time.
class OwnChecks extends StatelessWidget {
  const OwnChecks(this.desk, {super.key, required this.onBooks});

  final CompanyDesk desk;

  /// Opens its entries.
  final VoidCallback onBooks;

  @override
  Widget build(BuildContext context) => _OverDays(
    about: desk.id,
    ask: (days) => desk.record.booksChecked(from: days.from, to: days.to),
    isPicked: true,
    frame: (boxes) => boxes.single,
    builder: _made,
  );

  /// How it stands. Finding nothing is no answer about a month that is not known to be complete.
  static String _standing(Strings strings, Json it, int found) {
    String said(String key) => strings('legal.books.checks.$key');
    if (countOf(it['lines']) == 0) return said('nothingBooked');
    if (found > 0) return strings.plural('legal.books.checks.found', found);

    return said(it['clean'] == true ? 'clean' : 'notWhole');
  }

  /// What could not be made, by all that is said of why: the words once, and every check they are true of.
  static List<(String, List<Json>)> _bySame(Strings strings, List<Json> notMade) {
    final groups = <String, List<Json>>{};
    for (final row in notMade) {
      final isNothing = row['nothing_to_check'] == true;
      final words = [
        strings('legal.closing.checks.${isNothing ? 'nothing' : 'notChecked'}'),
        ?inLanguage(strings, row['reason'], row['reason_ar']),
        // One that needs what the business may not keep is said, and nobody has to wait for it.
        if (row['required'] == false && !isNothing) strings('legal.closing.checks.holdsNothing'),
      ].join('\n');
      (groups[words] ??= []).add(row);
    }

    return [for (final one in groups.entries) (one.key, one.value)];
  }

  Widget _made(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final it = mapOf(answer['data']);
    if (mapOrNull(it['why_not']) case final why?) {
      return Tile(
        rank: Rank.lead,
        child: Blank(title: _why(strings, why), sign: Signs.paper),
      );
    }

    final findings = rowsOf(it['findings']);
    final notMade = rowsOf(it['not_checked']);
    final read = countOf(it['lines']);
    final missing = mapOf(
      it['months_missing'] ?? (read > 0 && it['clean'] != true ? it['completeness'] : null),
    );
    final found = findings.where((row) => row['status'] != 'clean').toList();
    final clean = findings.where((row) => row['status'] == 'clean').toList();
    final why = inLanguage(strings, missing['en'], missing['ar']);
    final entries = strings.plural('legal.books.lines', read);
    String said(String key) => strings('legal.books.checks.$key');
    String named(Json row) => inLanguage(strings, row['label'], row['label_ar']) ?? '';
    final names = {...checkNames(strings), CheckIs.notable: strings('legal.audit.col.found')};
    CheckColumn column(Json row, CheckIs how) => CheckColumn(named(row), how, names[how]!);

    Widget lead(Cuts? grip) => Tile(
      title: said('lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (read == 0)
              Text(_standing(strings, it, 0), style: FigureSize.head.words(context))
            else
              CountInWords(_standing(strings, it, found.length)),
            if (why != null) ProseText(why, style: context.type.bodyMedium),
            // Where nothing was read no check has anything to show.
            if (read > 0 && findings.isNotEmpty)
              CheckSkyline(
                [
                  for (final row in found)
                    CheckColumn(
                      named(row),
                      CheckIs.notable,
                      strings.plural('legal.closing.checks.found', countOf(row['affected'])),
                      found: countOf(row['affected']),
                    ),
                  for (final row in findings)
                    if (row['status'] == 'clean') column(row, CheckIs.clean),
                  for (final row in notMade)
                    column(
                      row,
                      row['nothing_to_check'] == true ? CheckIs.nothing : CheckIs.notMade,
                    ),
                ],
                says: entries,
                names: names,
                atRest: ProseText(entries, style: context.type.labelLarge),
              )
            else
              ProseText('${said('read')}: $entries', style: context.type.bodyMedium),
            AboveGrip(
              grip,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(said('open'), onPressed: onBooks),
              ),
            ),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: gripped(
        context,
        above: lead,
        below: (grip) => Tile(
          grip: grip,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              BesideGrip(grip, child: Headline(strings('legal.closing.checks.title'))),
              const SizedBox(height: Space.two),
              for (final row in found)
                EntryRow(
                  name: named(row),
                  about: [
                    ?findingWorth(strings, row),
                    ?findingAnswer(strings, formatsOf(context), row),
                  ].join('\n').ifAny,
                  state: row['explanation'] == null
                      ? NewsMark(
                          strings.plural('legal.closing.checks.found', countOf(row['affected'])),
                          news: News.watch,
                        )
                      : NewsMark(strings('legal.closing.checks.explained'), news: News.calm),
                  goesOn: true,
                  onTap: () => openPage<void>(context, OwnFindingScreen(row)),
                ),
              // Those that wait for the same thing stand together over it, and never among those that found nothing.
              for (final group in _bySame(strings, notMade))
                EntryRow(
                  name: formatsOf(context).list([for (final row in group.$2) named(row)]),
                  about: group.$1,
                ),
              if (clean.isNotEmpty)
                EntryRow(
                  name: strings(
                    'legal.closing.checks.${found.isEmpty && notMade.isEmpty ? 'every' : 'others'}',
                  ),
                  about: [
                    strings('legal.closing.checks.clean'),
                    strings.plural('legal.closing.checks.counted', clean.length),
                  ].join('\n'),
                  goesOn: true,
                  onTap: () => openPage<void>(context, ClosingCleanChecksScreen(checks: clean)),
                ),
              const SizedBox(height: Space.two),
              const AuditStanding(),
            ],
          ),
        ),
      ),
    );
  }
}
