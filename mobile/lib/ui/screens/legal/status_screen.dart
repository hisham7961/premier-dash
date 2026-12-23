/// For one legal entity: what is met, on what evidence and how fresh that is, and what nobody knows.
///
/// What is confirmed wrong stands above every figure and every filter. The share under it counts only
/// the duties accepted evidence shows were met, out of all those that apply.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'add_duty.dart';
import 'duty_pieces.dart';
import 'duty_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';

class StatusScreen extends StatefulWidget {
  const StatusScreen({super.key, required this.auth, required this.filters, this.only = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// The part of the list a link was about.
  final Map<String, String> only;

  @override
  State<StatusScreen> createState() => _StatusScreenState();
}

class _StatusScreenState extends State<StatusScreen> {
  final _report = GlobalKey<_ReportState>();

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.status,
    title: Strings.of(context)('legal.duty.title'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    follows: const {ViewPart.place, ViewPart.activity},
    floatingAction: addDutyButton(context, widget.auth, () => _report.currentState?.add()),
    regions: (context, subject) => [
      AsyncSection<Json>(
        rows: 5,
        panel: true,
        load: () => DutiesRepository(widget.auth.api).report(subject.entityId, subject.view),
        builder: (context, answer) => _Report(
          key: _report,
          desk: Desk(auth: widget.auth, filters: widget.filters, entity: subject.entity),
          view: subject.view,
          answer: answer,
          only: widget.only,
        ),
      ),
    ],
  );
}

class _Report extends StatefulWidget {
  const _Report({
    super.key,
    required this.desk,
    required this.view,
    required this.answer,
    required this.only,
  });

  final Desk desk;
  final Map<String, String> view;
  final Map<String, String> only;

  /// All of it, with no duty left out. What is true of the entity stays on screen while the list
  /// under it is narrowed.
  final Json answer;

  @override
  State<_Report> createState() => _ReportState();
}

class _ReportState extends State<_Report> {
  final _list = GlobalKey();
  late Map<String, String> _filters = widget.only;

  Desk get _desk => widget.desk;
  Json get _data => mapOf(widget.answer['data']);
  DutiesRepository get _duties => DutiesRepository(_desk.auth.api);
  int get _soon => (mapOf(widget.answer['meta'])['due_soon_days'] as num?)?.toInt() ?? 30;

  String _due(Strings strings, String day) => switch (day) {
    'overdue' => strings('legal.duty.pastItsDay'),
    'nothing_recorded' => strings('legal.duty.earlier.filter'),
    _ => strings('legal.duty.withinDays', {'days': formatsOf(context).count(_soon)}),
  };

  Future<void> add() => addDuty(context, _desk);

  Future<void> _open(int id) async {
    await openPage<void>(context, DutyScreen(desk: _desk, id: id));
    if (mounted) await SectionedPage.refresh(context);
  }

  void _narrow(Map<String, String> filters) => setState(
    () => _filters = {
      for (final MapEntry(:key, :value) in filters.entries)
        if (value.isNotEmpty) key: value,
    },
  );

  /// The list a figure opens starts elsewhere on the page than the figure.
  void _show(Map<String, String> only) {
    _narrow(only);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final list = _list.currentContext;
      if (list != null && list.mounted) Scrollable.ensureVisible(list);
    });
  }

  Future<void> _more(Strings strings) async {
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _filters,
        send: (answers) async => answers,
        asks: (_) => [
          FormAsk.choice('status', strings('legal.duty.statusLabel'), [
            for (final status in dutyStatuses) (status, strings('legal.status.$status'), null),
          ]),
          FormAsk.choice('topic', strings('legal.duty.subject'), [
            for (final topic in listOf(_data['topics']))
              ('$topic', strings('legal.topic.$topic'), null),
          ]),
          FormAsk.choice('due', strings('legal.duty.due'), [
            for (final day in const ['overdue', 'soon', 'nothing_recorded'])
              (day, _due(strings, day), null),
          ]),
        ],
      ),
    );
    if (answers != null && mounted) {
      _narrow({for (final MapEntry(:key, :value) in answers.entries) key: '${value ?? ''}'});
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final counts = mapOf(_data['counts']);
    final missing = rowsOf(mapOf(_data['missing'])['items']);
    final uncovered = mapOf(_data['uncovered']);
    final meta = mapOf(widget.answer['meta']);
    final score = Metric.from(_data['score']);
    final link = linkerOf(context, _desk);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        ConfirmedFindings(mapOf(_data['confirmed_critical']), link: link),
        if (counts['total'] == 0)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: widget.view.isEmpty
                ? StateBlock(
                    state: LoadState.unknown,
                    title: strings('legal.duty.nothingYet'),
                    body: strings('legal.duty.nothingYetBody'),
                  )
                : StateBlock(state: LoadState.empty, body: strings('legal.view.nothing')),
          )
        else ...[
          _share(context, strings, score, counts, uncovered),
          FigureStrip(
            figures: [
              for (final status in dutyStatuses)
                if (!const {'compliant', 'not_applicable'}.contains(status))
                  Figure(
                    strings('legal.status.$status'),
                    counted(counts[status]),
                    kind: MetricKind.count,
                    tone: statusTone(context, status),
                    onTap: (counts[status] as num? ?? 0) == 0
                        ? null
                        : () => _show({'status': status}),
                  ),
            ],
          ),
          _duties_(strings),
        ],
        if (mapOrNull(_data['earlier']) case final earlier?)
          _Earlier(earlier, onShow: () => _show({'due': 'nothing_recorded'})),
        if (missing.isNotEmpty)
          MissingPieces(
            missing,
            title: strings('legal.duty.missing'),
            note: strings('legal.duty.missingIntro'),
            link: link,
          ),
        if (rowsOf(uncovered['jurisdictions']) case final places when places.isNotEmpty)
          UncoveredSubjects(places, note: saidOf(strings, uncovered['note'])),
        if (!_desk.fromOutside) _Everyone(desk: _desk),
        ExplainNotes([
          saidOf(strings, mapOf(mapOf(score.meta['method'])['how_this_was_measured'])),
          saidOf(strings, meta['boundary']),
          for (final step in listOf(meta['steps'])) saidOf(strings, step),
        ]),
      ],
    );
  }

  /// The share shown to be met, and what it leaves out.
  Widget _share(BuildContext context, Strings strings, Metric score, Json counts, Json uncovered) {
    int of(String key) => (counts[key] as num?)?.toInt() ?? 0;
    // What nothing is recorded about since an earlier period is in neither part of the share.
    final measured = of('applicable') - of('nothing_recorded');
    final noRule = (uncovered['subjects_uncovered'] as num?)?.toInt() ?? 0;
    final formats = formatsOf(context);

    return LeadFigure(
      label: strings('legal.duty.met'),
      metric: score,
      kind: MetricKind.percent,
      scope: [
        for (final line in [
          if (measured > 0)
            strings.plural('legal.duty.metOf', measured, {
              'met': isolated(formats.count(of('compliant'))),
            }),
          if (of('not_applicable') > 0)
            strings.plural('legal.duty.doesNotApply', of('not_applicable')),
          if (noRule > 0) strings.plural('legal.duty.noRuleFor', noRule),
          strings('legal.duty.judgedOn', {'date': formats.date('${_data['today']}')}),
        ])
          ProseText(line, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }

  Widget _duties_(Strings strings) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 10,
    children: [
      NarrowedBy(
        said: {
          if (_filters['status'] case final status?) 'status': strings('legal.status.$status'),
          if (_filters['topic'] case final topic?) 'topic': strings('legal.topic.$topic'),
          if (_filters['due'] case final day?) 'due': _due(strings, day),
        },
        onMore: () => _more(strings),
        onDrop: (name) => _narrow({..._filters, name: ''}),
      ),
      FoundList(
        key: _list,
        title: strings('legal.duty.list'),
        all: strings('legal.duty.anyStatus'),
        onAll: _filters.isEmpty ? null : () => _narrow(const {}),
        child: AsyncSection<Json>(
          key: ValueKey('$_filters'),
          initial: _filters.isEmpty ? widget.answer : null,
          load: () => _duties.report(_desk.entityId, {...widget.view, ..._filters}),
          builder: (context, answer) => _rows(context, strings, mapOf(answer['data'])),
        ),
      ),
    ],
  );

  Widget _rows(BuildContext context, Strings strings, Json data) {
    final rows = rowsOf(data['rows']);
    final total = (data['total'] as num?)?.toInt() ?? rows.length;
    if (rows.isEmpty) {
      // What earlier periods asked for is left out of the list until somebody asks for it.
      final others =
          _filters.isEmpty && (mapOf(data['counts'])['nothing_recorded'] as num? ?? 0) > 0;

      return Padding(
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 28),
        child: StateBlock(
          state: LoadState.empty,
          body: strings(others ? 'legal.duty.earlier.nothingElse' : 'legal.duty.noneMatch'),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final row in rows) ...[
          const Divider(),
          _DutyRow(row, today: '${data['today']}', onTap: () => _open(idOf(row['id']))),
        ],
        if (total > rows.length) ...[
          const Divider(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
            child: ProseText(
              strings('legal.duty.firstOnly', {'shown': rows.length, 'total': total}),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        ],
      ],
    );
  }
}

/// How far back somebody looked for what earlier periods asked for, and what came of it.
///
/// Nothing recorded is neither done nor missed, and what nobody can tell of then is counted beside it.
class _Earlier extends StatelessWidget {
  const _Earlier(this.earlier, {required this.onShow});

  final Json earlier;
  final VoidCallback onShow;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final gaps = rowsOf(earlier['gaps']);
    int of(String key) => (earlier[key] as num?)?.toInt() ?? 0;
    final untold = of('nothing_recorded');
    final couldNotTell = of('could_not_tell');

    return SectionCard(
      title: strings('legal.duty.earlier.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          ProseText(switch (earlier['state']) {
            'looked' => strings('legal.duty.earlier.looked', {
              'on': isolated(formats.date(earlier['looked_at'] as String?)),
              'from': isolated(formats.date(earlier['from'] as String?)),
            }),
            'failed' => strings('legal.duty.earlier.failed'),
            _ => strings('legal.duty.earlier.notYet'),
          }, style: text.bodySmall),
          if (untold > 0) ...[
            ProseText(
              strings.plural('legal.duty.earlier.recorded', untold),
              style: text.titleSmall,
            ),
            ProseText(strings('legal.duty.earlier.means'), style: text.bodyMedium),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton(onPressed: onShow, child: Text(strings('legal.duty.earlier.show'))),
            ),
          ] else if (earlier['state'] == 'looked')
            ProseText(strings('legal.duty.earlier.none'), style: text.bodyMedium),
          if (gaps.isNotEmpty) ...[
            ProseText(
              couldNotTell > 0
                  ? strings.plural('legal.duty.earlier.couldNotTell', couldNotTell)
                  : strings('legal.duty.earlier.notLookedAt'),
              style: text.titleSmall,
            ),
            for (final gap in gaps) ProseText(saidOf(strings, gap) ?? '', style: text.bodyMedium),
          ],
        ],
      ),
    );
  }
}

/// One duty of the list: what it is, how it stands and why, by when, and what it rests on.
class _DutyRow extends StatelessWidget {
  const _DutyRow(this.row, {required this.today, required this.onTap});

  final Json row;
  final String today;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final late = isLate(row, today);
    final asked = mapOf(row['override']);
    final awaiting = (row['evidence_awaiting'] as num?)?.toInt() ?? 0;

    return PanelRow(
      onTap: onTap,
      children: [
        Text(isolated(saidOf(strings, row['title']) ?? ''), style: theme.textTheme.titleMedium),
        ProseText(
          placeAndPeriod(strings, nameOf(strings, row['jurisdiction']), row['period_key']),
          style: small,
        ),
        Wrap(
          spacing: 10,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            StatusWord(row['status']),
            if (row['due_on'] case final String due)
              LabelledDay(strings('legal.duty.due'), due, tone: late ? Urgency.danger : null)
            else
              Text(strings('legal.duty.noDate'), style: theme.textTheme.bodyMedium),
            if (late) SaidText((text: strings('legal.duty.passed'), tone: Urgency.danger)),
          ],
        ),
        if (reasonOf(strings, row) case final why?) ProseText(why, style: small),
        ..._restsOn(context, strings, small),
        if (awaiting > 0) ProseText(strings.plural('legal.duty.awaiting', awaiting), style: small),
        if (asked['state'] == 'awaiting')
          ProseText(
            strings('legal.duty.aRequest', {'status': strings('legal.status.${asked['status']}')}),
            style: small,
          ),
      ],
    );
  }

  /// What it rests on today, and what became of that where it no longer holds or soon will not.
  /// Nothing is drawn where nothing was accepted: the reason beside the status says that already.
  List<Widget> _restsOn(BuildContext context, Strings strings, TextStyle? small) {
    final piece = mapOrNull(row['rests_on']);
    if (piece == null) return const [];

    final on = piece['occurred_on'];
    final standing = mapOf(piece['standing']);
    final freshness = mapOf(piece['freshness']);
    final ends = standing['code'] != 'stands'
        ? saidOf(strings, standing)
        : (freshness['running_out'] == true ? lastsFor(strings, freshness) : null);

    return [
      ProseText(
        strings('legal.duty.restsOnThis', {
          'evidence': together(strings, [
            strings('legal.duty.evidenceKind.${piece['kind']}'),
            if (on is String) isolated(formatsOf(context).date(on)),
          ]),
        }),
        style: small,
      ),
      if (ends != null) SaidText((text: ends, tone: Urgency.warning)),
    ];
  }
}

/// Every entity in reach, what is confirmed wrong first. Not drawn where there is only one.
class _Everyone extends StatelessWidget {
  const _Everyone({required this.desk});

  final Desk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 2,
    load: () => DutiesRepository(desk.auth.api).entities(),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final theme = Theme.of(context);
      final colors = PremierColors.of(context);

      int count(Json row, String key) =>
          (key == 'confirmed' ? row[key] : mapOf(row['counts'])[key]) as int? ?? 0;
      final rows = rowsOf(mapOf(answer['data'])['entities'])
        ..sort((a, b) {
          for (final key in const ['confirmed', 'at_risk', 'unknown']) {
            final by = count(b, key).compareTo(count(a, key));
            if (by != 0) return by;
          }

          return 0;
        });
      if (rows.length < 2) return const SizedBox.shrink();

      return Panel(
        title: strings('legal.duty.entities'),
        rows: [
          for (final row in rows)
            PanelRow(
              onTap: idOf(row['id']) == desk.entityId
                  ? null
                  : () => desk.filters.legal.chooseEntity(idOf(row['id'])),
              children: [
                Text(isolated(nameOf(strings, row) ?? ''), style: theme.textTheme.titleMedium),
                if (row['planned'] == true)
                  Text(strings('legal.duty.planned'), style: theme.textTheme.bodySmall),
                // Nothing was worked out for it, and a row of zeros would say that it owes nothing.
                if (count(row, 'total') == 0)
                  Text(
                    strings('legal.duty.nothingYet'),
                    style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                  )
                else ...[
                  Wrap(
                    spacing: 14,
                    runSpacing: 2,
                    children: [
                      for (final (key, label) in const [
                        ('confirmed', 'legal.duty.breaches'),
                        ('at_risk', 'legal.status.at_risk'),
                        ('unknown', 'legal.status.unknown'),
                      ])
                        Counted(
                          strings(label),
                          formatsOf(context).count(count(row, key)),
                          tone: key == 'confirmed' && count(row, key) > 0 ? Urgency.danger : null,
                        ),
                    ],
                  ),
                  Wrap(
                    spacing: 6,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        strings('legal.duty.share'),
                        style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted),
                      ),
                      MetricText(Metric.from(row['score']), kind: MetricKind.percent, strong: true),
                    ],
                  ),
                ],
              ],
            ),
        ],
      );
    },
  );
}
