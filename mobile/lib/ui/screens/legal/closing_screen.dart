/// The closing of every set of books the reader may see: the next filing that waits on one of them,
/// what each still needs, and who signed the rest.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'closing_people_screen.dart';
import 'closing_period_screen.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
import 'form_asks.dart' show sheetOf;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show RecordRow, WaysOn;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

/// Signed periods shown before somebody asks for the rest.
const _recent = 12;

class ClosingScreen extends StatefulWidget {
  const ClosingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ClosingScreen> createState() => _ClosingScreenState();
}

class _ClosingScreenState extends State<ClosingScreen> {
  final _periods = GlobalKey<_PeriodsState>();

  late final Desk _desk = Desk(auth: widget.auth, filters: widget.filters, entity: const {});

  /// What the list last said about whose books this reader prepares.
  Json _theirs = const {};

  Future<Json> _read() async {
    final answer = await _desk.closing.periods();
    if (mounted) setState(() => _theirs = mapOf(answer['meta']));

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayOpen = booksToOpen(strings, _desk, _theirs).isNotEmpty;

    return LegalPage(
      module: LegalModule.closing,
      title: strings('legal.closing.title'),
      auth: widget.auth,
      filters: widget.filters,
      floatingAction: mayOpen
          ? FloatingActionButton.extended(
              onPressed: () => _periods.currentState?.open(),
              icon: const Icon(Icons.add_rounded),
              label: Text(strings('legal.closing.open.title')),
            )
          : null,
      regions: (context, _) => [
        AsyncSection<Json>(
          load: _read,
          panel: true,
          rows: 5,
          builder: (context, answer) => _Periods(key: _periods, desk: _desk, answer: answer),
        ),
        WaysOn([
          (
            title: strings('legal.closing.people.title'),
            figure: null,
            signal: Signal.none,
            page: () => ClosingPeopleScreen(auth: widget.auth, filters: widget.filters),
          ),
        ]),
        // The last line stays clear of the button that floats over the page.
        if (mayOpen) const SizedBox(height: 50),
      ],
    );
  }
}

class _Periods extends StatefulWidget {
  const _Periods({super.key, required this.desk, required this.answer});

  final Desk desk;
  final Json answer;

  @override
  State<_Periods> createState() => _PeriodsState();
}

class _PeriodsState extends State<_Periods> with Acts {
  Future<void> _read(Object? id) async {
    await openPage<void>(context, ClosingPeriodScreen(desk: widget.desk, id: idOf(id)));
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> open() async {
    Object? made;
    final asked = await act(() async {
      made = await sheetOf(context, widget.desk.closing.catalogue, (answer) {
        final strings = Strings.of(context);

        return openPeriodSheet(
          strings,
          widget.desk,
          booksToOpen(strings, widget.desk, mapOf(widget.answer['meta'])),
          mapOf(answer['data']),
        );
      });
    });
    if (!mounted) return;
    if (!asked) return sayDone(context, refusals.first);
    if (made case {'id': final Object id}) await _read(id);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final periods = rowsOf(mapOf(widget.answer['data'])['periods']);
    final meta = mapOf(widget.answer['meta']);
    final disclaimer = mapOf(meta['disclaimer']);
    final unfinished = [
      for (final row in periods)
        if (row['status'] != 'approved') row,
    ]..sort(bySoonest);
    final signed = [
      for (final row in periods)
        if (row['status'] == 'approved') row,
    ];
    final several =
        {for (final row in periods) row['company_id'] ?? ownBooksOf(row['legal_entity_id'])}
            .length >
        1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (periods.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.closing.standing'),
              body: strings('legal.closing.none'),
            ),
          )
        else ...[
          _lead(context, strings, unfinished),
          if (unfinished.isNotEmpty)
            Panel(
              title: strings('legal.closing.unfinished'),
              rows: [for (final row in unfinished) _unfinished(context, strings, row, several)],
            ),
          if (signed.isNotEmpty)
            FirstFew(
              count: signed.length,
              most: _recent,
              builder: (context, shown, more) => Panel(
                title: strings('legal.closing.approved'),
                rows: [
                  for (final row in signed.take(shown)) _signed(context, strings, row, several),
                  ...more,
                ],
              ),
            ),
          if ((meta['total'] as num? ?? 0) > periods.length)
            ProseText(
              strings('legal.closing.older', {'n': formatsOf(context).count(periods.length)}),
              style: small,
            ),
        ],
        ProseText(inLanguage(strings, disclaimer['en'], disclaimer['ar']) ?? '', style: small),
      ],
    );
  }

  /// The filing whose books are not closed yet and that is due first.
  Widget _lead(BuildContext context, Strings strings, List<Json> unfinished) {
    if (unfinished.isEmpty) {
      return LeadFigure(
        label: strings('legal.closing.standing'),
        statement: strings('legal.closing.allApproved'),
      );
    }

    final next = unfinished.where((row) => row['next_filing'] != null).firstOrNull;
    if (next == null) {
      return LeadFigure(
        label: strings('legal.closing.unfinishedCount'),
        metric: counted(unfinished.length),
        kind: MetricKind.count,
      );
    }

    final formats = formatsOf(context);
    final filing = mapOf(next['next_filing']);
    final due = '${filing['due_on']}';
    final behind = [
      for (final row in unfinished)
        if (mapOf(row['next_filing'])['obligation_id'] == filing['obligation_id'])
          isolated(periodName(strings, row)),
    ];

    return LeadFigure(
      label: strings('legal.closing.nextFiling'),
      day: isolated(formats.date(due)),
      answer: [SaidText(daysAway(strings, due))],
      scope: [
        Fact(
          strings('legal.closing.filed'),
          isolated(inLanguage(strings, filing['title'], filing['title_ar']) ?? ''),
        ),
        Fact(
          strings('legal.closing.company'),
          isolated(inLanguage(strings, next['company'], next['company_ar']) ?? ''),
        ),
        Fact(strings('legal.closing.drawnFrom'), formats.list(behind)),
      ],
    );
  }

  /// Whose it is, which time it is being closed, and what waits for somebody's decision.
  List<String> _about(BuildContext context, Strings strings, Json row, bool several) {
    final version = (row['version'] as num?) ?? 1;
    final waiting = mapOrNull(row['waiting']);

    return [
      if (several) isolated(inLanguage(strings, row['company'], row['company_ar']) ?? ''),
      if (version > 1)
        strings('legal.closing.versions.one', {'n': isolated(formatsOf(context).count(version))}),
      if (waiting != null) strings('legal.closing.waits.${waiting['stage']}'),
    ];
  }

  Widget _unfinished(BuildContext context, Strings strings, Json row, bool several) {
    final filing = mapOrNull(row['next_filing']);
    final next = strings('legal.closing.filing');

    return RecordRow(
      title: periodName(strings, row),
      end: StateChip(
        inLanguage(strings, row['status_label'], row['status_label_ar']) ?? '',
        stageSignal(row['status']),
      ),
      lines: [
        ..._about(context, strings, row, several),
        stillOpen(strings, row['open_work']) ?? strings('legal.closing.nothingLeft'),
        filing == null
            ? '$next: ${strings('legal.closing.noFiling')}'
            : '${isolated(inLanguage(strings, filing['title'], filing['title_ar']) ?? next)}: '
                  '${isolated(formatsOf(context).date('${filing['due_on']}'))}',
      ],
      onTap: () => _read(row['id']),
    );
  }

  Widget _signed(BuildContext context, Strings strings, Json row, bool several) {
    final approved = mapOf(row['approved']);

    return RecordRow(
      title: periodName(strings, row),
      end: Text(
        isolated(formatsOf(context).date('${approved['at'] ?? ''}')),
        style: Theme.of(context).textTheme.bodyMedium,
      ),
      lines: [
        ..._about(context, strings, row, several),
        // One name, or the two that a year takes.
        if (approved['by'] case final by?)
          '${strings('legal.closing.approvedBy')}: ${someOf(strings, [by, ?approved['with']])}',
      ],
      onTap: () => _read(row['id']),
    );
  }
}
