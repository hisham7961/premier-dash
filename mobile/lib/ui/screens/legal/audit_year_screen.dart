/// The same checks over every year back to the beginning, and what became of each.
///
/// A year the books do not reach is in the list with the others, because leaving it out would let
/// the first year held pass for the first year there was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'audit_check_screen.dart';
import 'audit_pieces.dart';

/// The last time anybody looked back over one company's books, year by year.
class AuditYears extends StatefulWidget {
  const AuditYears({super.key, required this.books, required this.history, required this.mayRun});

  final AuditBooks books;

  /// `{run, formed_on, may}`, with no run where nobody has.
  final Map<String, dynamic> history;
  final bool mayRun;

  @override
  State<AuditYears> createState() => _AuditYearsState();
}

class _AuditYearsState extends State<AuditYears> with Acts {
  Future<void> _lookBack() async {
    final begun = await showAct(
      context,
      _LookBackSheet(books: widget.books, formedOn: widget.history['formed_on'] as String?),
    );
    if (begun && mounted) await SectionedPage.refresh(context);
  }

  Future<void> _stop(AuditRow run) async {
    if (!await act(() => widget.books.calls.stopRun(countOf(run['id']))) || !mounted) return;

    sayDone(context, Strings.of(context)('legal.audit.stopped'));
    await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final run = mapOrNull(widget.history['run']);
    final going = run?['state'] == 'open';
    final stretches = rowsOf(run?['stretches']);

    return Following(
      going: going,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          if (going)
            RunProgress.of(
              context,
              run!,
              action: widget.mayRun ? strings('legal.audit.stop') : null,
              onStop: busy ? null : () => _stop(run),
            ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          AuditLead(
            label: strings('legal.audit.years.lead'),
            count: stretches.where((year) => Outcomes(rowsOf(year['checks'])).made > 0).length,
            statement: run == null ? strings('legal.audit.years.never') : null,
            said: run == null ? strings('legal.audit.years.neverBody') : null,
            days: run == null ? null : formats.range('${run['from']}', '${run['to']}'),
            lines: [
              if (run != null) ...[
                strings('legal.audit.years.begins.${run['starts_at']}'),
                run['earliest_record'] == null
                    ? strings('legal.audit.years.noRecord')
                    : strings('legal.audit.years.earliest', {
                        'date': formats.date('${run['earliest_record']}'),
                      }),
                going
                    ? strings('legal.audit.years.goingOn')
                    : strings(
                        'legal.audit.years.${run['state'] == 'complete' ? 'lookedAt' : 'stoppedAt'}',
                        {'when': formats.dateTime('${run['finished_at']}')},
                      ),
              ],
            ],
            actions: [
              if (widget.mayRun && !going)
                AuditButton(
                  strings('legal.audit.years.lookBack'),
                  primary: run == null,
                  onPressed: _lookBack,
                ),
            ],
          ),
          const AuditStanding(),
          if (run != null)
            AuditList(
              title: strings('legal.audit.years.table'),
              note: strings('legal.audit.years.tableNote', {
                'total': formats.count(listOf(stretches.firstOrNull?['checks']).length),
              }),
              rows: [
                for (final year in stretches)
                  _Year(
                    year: year,
                    onTap: () => openPage<void>(
                      context,
                      AuditYearScreen(
                        books: widget.books,
                        year: '${year['from']}'.split('-').first,
                        history: widget.history,
                      ),
                    ),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

class _Year extends StatelessWidget {
  const _Year({required this.year, required this.onTap});

  final AuditRow year;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final outcomes = Outcomes(rowsOf(year['checks']));

    return AuditRowTile(
      title: stretchLabel(formats, year),
      onTap: onTap,
      children: [
        for (final (key, checks) in [
          ('found', outcomes.found),
          ('clean', outcomes.clean),
          ('nothingOfTheKind', outcomes.nothingOfTheKind),
          ('notMade', outcomes.notMade),
          ('notReached', outcomes.notReached),
        ])
          if (checks.isNotEmpty)
            Counted(strings('legal.audit.col.$key'), formats.count(checks.length)),
      ],
    );
  }
}

/// What every check said about one past year of a company's books.
class AuditYearScreen extends StatelessWidget {
  const AuditYearScreen({super.key, required this.books, required this.year, this.history});

  final AuditBooks books;
  final String year;

  /// The answer the year was chosen from, where there is one.
  final Map<String, dynamic>? history;

  @override
  Widget build(BuildContext context) => AuditPage(
    title: Strings.of(context)('legal.audit.title'),
    child: AsyncSection<Map<String, dynamic>>(
      rows: 6,
      initial: history,
      load: () => books.calls.lookedBack(companyId: books.companyId!),
      builder: _said,
    ),
  );

  Widget _said(BuildContext context, Map<String, dynamic> history) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final theme = Theme.of(context);
    final run = mapOrNull(history['run']);
    final stretch = rowsOf(run?['stretches'])
        .where((stretch) => '${stretch['from']}'.startsWith(year))
        .firstOrNull;

    if (run == null || stretch == null) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.audit.years.notHere'),
          body: strings('legal.audit.years.notHereBody'),
        ),
      );
    }

    final checks = rowsOf(stretch['checks']);

    return Following(
      going: run['state'] == 'open',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ProseText(stretchLabel(formats, stretch), style: theme.textTheme.headlineSmall),
              const SizedBox(height: 2),
              Text(
                isolated('${mapOf(run['company'])['name'] ?? ''}'),
                style: theme.textTheme.bodyMedium,
              ),
              ProseText(
                strings('legal.audit.made', {
                  'done': formats.count(Outcomes(checks).made),
                  'total': formats.count(checks.length),
                }),
                style: theme.textTheme.bodyMedium,
              ),
            ],
          ),
          if (run['state'] == 'open') RunProgress.of(context, run),
          const AuditStanding(),
          AuditOutcomes(
            checks: checks,
            withheld: rowsOf(run['withheld']),
            mayClassify: mapOf(history['may'])['classify'] == true,
            onOpen: (check) => openPage<void>(
              context,
              AuditCheckScreen(books: books, check: '${check['check']}', year: year),
            ),
          ),
        ],
      ),
    );
  }
}

/// From which day to look back over a company's books.
class _LookBackSheet extends StatefulWidget {
  const _LookBackSheet({required this.books, required this.formedOn});

  final AuditBooks books;

  /// The entity's own formation date, where one is recorded.
  final String? formedOn;

  @override
  State<_LookBackSheet> createState() => _LookBackSheetState();
}

class _LookBackSheetState extends State<_LookBackSheet> with Acts {
  String? _from;

  Future<void> _begin() async {
    final begun = await act(
      () => widget.books.calls.startRun(
        companyId: widget.books.companyId!,
        span: 'history',
        from: _from,
      ),
    );
    if (begun && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.years.lookBackTitle'),
      body: strings('legal.audit.years.lookBackBody'),
      action: strings('legal.audit.years.lookBack'),
      busy: busy,
      refusals: refusals,
      onDone: _begin,
      children: [
        DayField(
          label: strings('legal.audit.years.from'),
          value: _from,
          hint: widget.formedOn == null
              ? strings('legal.audit.years.fromEarliest')
              : strings('legal.audit.years.fromFormation', {
                  'date': formatsOf(context).date(widget.formedOn),
                }),
          onChanged: (day) => setState(() => _from = day),
        ),
      ],
    );
  }
}
