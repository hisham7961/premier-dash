/// What is made out of the own books of a company that is not on Odoo, over days a reader chooses: its
/// statements, and what the checks find in its books.
///
/// Both are made of its entries each time they are opened. Neither is a close: nobody signed it, and it
/// changes with the next entry. The web's `StatementsSection.vue` and `OwnChecks.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, countOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/reports.dart' show ReportColumn;
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/report_tables.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show AuditStanding;
import 'books_in_hand.dart' show bookStanding;
import 'closing_finding_screen.dart' show OwnFindingScreen, checkRows;
import 'company_pieces.dart';
import 'company_words.dart' show todayHere;
import 'market_pieces.dart' show NothingYet, StandingLead;
import 'paper_pieces.dart';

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
  });

  /// What is asked for besides the days, which stay as they are while it changes.
  final Object about;
  final Future<Json> Function(_Days days) ask;

  /// What stands over the answer, around the boxes the days are chosen in.
  final Widget Function(List<Widget> boxes) frame;
  final Widget Function(BuildContext context, Json answer) builder;

  /// What is read stands at the end of one day, so there is no first one to choose.
  final bool atTheEnd;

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
      frame: (boxes) => Panel(
        title: said('title'),
        note: said('body'),
        rows: [
          if (_kinds.isNotEmpty)
            PanelRow(
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 12,
                  children: [
                    ChoiceMenu<String>(
                      label: said('which'),
                      value: _which,
                      choices: [
                        for (final kind in _kinds)
                          ('${kind['key']}', inLanguage(strings, kind['en'], kind['ar']) ?? ''),
                      ],
                      onChanged: (which) => setState(() => _which = which ?? _which),
                    ),
                    ...boxes,
                  ],
                ),
              ],
            ),
        ],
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
      return Card(
        child: NothingYet(
          why == null ? strings('legal.books.statements.none') : _why(strings, why),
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
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StandingChip(bookStanding(strings, standing)),
                ),
                ProseText(inLanguage(strings, standing['en'], standing['ar']) ?? ''),
              ],
            ),
          ),
        StatementView(
          columns: [for (final column in rowsOf(it['columns'])) ReportColumn.from(column)],
          // It names the company in one language, and the page is read in the other as well.
          rows: [
            for (final row in rows) {...row, 'company': widget.desk.name(strings)},
          ],
          // A line adds up entries of several months, and those are opened by month above.
          opens: (_) => null,
        ),
        if (widget.desk.mayTakeBooks)
          ActRow([
            for (final format in const ['xlsx', 'csv'])
              RecordAct(
                strings('legal.books.statements.exportAs', {
                  'format': strings('legal.audit.file.$format'),
                }),
                () => _take(format, it),
                quiet: true,
              ),
          ]),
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
    frame: (boxes) =>
        Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 12, children: boxes),
    builder: _made,
  );

  /// How it stands. Finding nothing is no answer about a month that is not known to be complete.
  static (String, Signal) _standing(Strings strings, Json it, int found) {
    String said(String key) => strings('legal.books.checks.$key');
    if (countOf(it['lines']) == 0) return (said('nothingBooked'), Signal.none);
    if (found > 0) return (strings.plural('legal.books.checks.found', found), Signal.warning);

    return it['clean'] == true
        ? (said('clean'), Signal.positive)
        : (said('notWhole'), Signal.warning);
  }

  Widget _made(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final it = mapOf(answer['data']);
    if (mapOrNull(it['why_not']) case final why?) {
      return Card(child: NothingYet(_why(strings, why)));
    }

    final findings = rowsOf(it['findings']);
    final missing = mapOf(
      it['months_missing'] ??
          (countOf(it['lines']) > 0 && it['clean'] != true ? it['completeness'] : null),
    );
    final (standing, signal) = _standing(
      strings,
      it,
      findings.where((row) => row['status'] != 'clean').length,
    );
    String said(String key) => strings('legal.books.checks.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: standing,
          signal: signal,
          why: inLanguage(strings, missing['en'], missing['ar']),
          answer: [LinkText(said('open'), onTap: onBooks)],
          facts: [
            Fact(said('over'), formatsOf(context).range('${it['from']}', '${it['to']}') ?? ''),
            Fact(said('read'), strings.plural('legal.books.lines', countOf(it['lines']))),
          ],
        ),
        const AuditStanding(),
        Panel(
          title: strings('legal.closing.checks.title'),
          rows: checkRows(
            context,
            findings: findings,
            notMade: rowsOf(it['not_checked']),
            pageOf: OwnFindingScreen.new,
            open: (page) => openPage<void>(context, page),
          ),
        ),
      ],
    );
  }
}
