/// The front page of a compliance workspace: what has already fallen due, what applies here, and
/// what the business is asked for, by who asks.
///
/// Controls and digital technology are this one page over two lists of areas, and the server says
/// which areas those are.
///
/// Over every company the reader may open it is what is asked of each of them, and the way to their
/// registers. What falls due and which areas apply are worked out for one company at a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
import 'each_company.dart';
import 'legal_modules.dart';
import 'legal_page.dart';

class ComplianceScreen extends StatelessWidget {
  const ComplianceScreen({
    super.key,
    required this.workspace,
    required this.auth,
    required this.filters,
  });

  /// [LegalModule.controls] or [LegalModule.technology].
  final LegalModule workspace;
  final AuthController auth;
  final FiltersController filters;

  /// How far ahead the dates are read.
  static const _within = 90;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: workspace,
    title: Strings.of(context)('legal.modules.${workspace.name}'),
    auth: auth,
    filters: filters,
    entity: true,
    several: true,
    follows: const {ViewPart.place, ViewPart.activity, ViewPart.form},
    regions: (context, subject) {
      final view = subject.view;
      if (subject.every) {
        final desk = ComplianceDesk.ofEvery(auth: auth, filters: filters, workspace: workspace);

        return [
          RequirementsOfEvery(desk, workspace: workspace.name, view: view),
          AsyncSection<Json>(
            load: () => desk.repository.areas(workspace.name),
            rows: 5,
            builder: (context, answer) => _registers(context, desk, answer),
          ),
        ];
      }

      final desk = ComplianceDesk(
        auth: auth,
        filters: filters,
        workspace: workspace,
        entity: subject.entity,
      );

      return [
        AsyncSection<Json>(
          load: () =>
              desk.repository.due(workspace: workspace.name, withinDays: _within, view: view),
          panel: true,
          builder: (context, answer) => _due(context, desk, answer),
        ),
        AsyncSection<Json>(
          load: () => desk.repository.areas(workspace.name),
          rows: 5,
          builder: (context, answer) => _areas(context, desk, answer, view),
        ),
      ];
    },
  );

  /// The areas that keep registers, each opened over every company.
  Widget _registers(BuildContext context, ComplianceDesk desk, Json answer) {
    final strings = Strings.of(context);
    final duties = [
      for (final area in rowsOf(mapOf(answer['data'])['modules']))
        if (!isTool(area)) area,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (duties.isNotEmpty) _links(context, desk, 'legal.compliance.registers', duties),
        ProseText(
          strings('legal.compliance.oneByOne'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        _notes(strings, answer),
      ],
    );
  }

  /// Areas by name, each with what it is about, or that its reader may not open it.
  Widget _links(BuildContext context, ComplianceDesk desk, String title, List<Json> areas) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings(title),
      rows: [
        for (final area in areas)
          area['permitted'] == true
              ? RowTile(
                  title: said(strings, area),
                  lines: [said(strings, area, 'about')],
                  onTap: () => openArea(context, desk, area),
                )
              : RowTile(
                  title: said(strings, area),
                  lines: [strings('legal.compliance.closed')],
                  quiet: true,
                ),
      ],
    );
  }

  Widget _notes(Strings strings, Json answer) => ExplainNotes([
    said(strings, answer['meta'], 'applicability_note'),
    said(strings, answer['meta'], 'absence_note'),
  ], title: strings('legal.compliance.howToRead'));

  Widget _due(BuildContext context, ComplianceDesk desk, Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final overdue = countOf(meta['overdue']);
    final items = rowsOf(answer['data']);
    final small = Theme.of(context).textTheme.bodySmall;

    ProseText line(String key, int n) =>
        ProseText(strings.plural('legal.compliance.due.$key', n, {'days': _within}), style: small);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.compliance.due.passed'),
          metric: Metric(state: MetricState.ok, raw: '$overdue'),
          kind: MetricKind.count,
          scope: [
            line('coming', countOf(meta['count']) - overdue),
            for (final (key, fact) in const [
              ('notConfirmed', 'not_confirmed'),
              ('withheld', 'withheld'),
            ])
              if (countOf(meta[fact]) case final n when n > 0) line(key, n),
            if (items.isEmpty)
              for (final note in namesNone(context, meta)) ProseText(note, style: small),
          ],
        ),
        if (items.isNotEmpty) DueCard(desk, items, meta: meta),
      ],
    );
  }

  Widget _areas(BuildContext context, ComplianceDesk desk, Json answer, Map<String, String> view) {
    final strings = Strings.of(context);
    final areas = rowsOf(mapOf(answer['data'])['modules']);
    final duties = [
      for (final area in areas)
        if (!isTool(area)) area,
    ];
    final tools = [
      for (final area in areas)
        if (isTool(area)) area,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (duties.isNotEmpty) _AppliesCard(desk, duties),
        if (view.isNotEmpty)
          ProseText(
            strings('legal.compliance.wholeCompany'),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        AsyncSection<Json>(
          load: () => desk.repository.requirements(workspace: workspace.name, view: view),
          builder: (context, answer) => RequirementsCard(
            desk,
            rowsOf(answer['data']),
            words: mapOf(mapOf(answer['meta'])['words']),
            empty: nothingAsked(strings, whyNothingAsked(duties, planned: desk.planned), view),
            notes: namesNone(context, mapOf(answer['meta'])),
            // Several areas on one page, so each requirement says which it is in.
            named: true,
          ),
        ),
        if (tools.isNotEmpty) _links(context, desk, 'legal.compliance.tools', tools),
        _notes(strings, answer),
      ],
    );
  }
}

/// Which duties reach this entity, and what in each of them needs somebody.
///
/// They stand together by the answer, so the answer and a reason several of them share are said
/// once. "Not known" is said as such: nobody having looked at customs is not the business having no
/// customs to deal with.
class _AppliesCard extends StatelessWidget {
  const _AppliesCard(this.desk, this.areas);

  final ComplianceDesk desk;
  final List<Json> areas;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String why(Json area) => said(strings, area['applicability'], 'basis');

    final open = [
      for (final area in areas)
        if (area['permitted'] == true) area,
    ];
    final closed = [
      for (final area in areas)
        if (area['permitted'] != true) said(strings, area),
    ];

    Widget head(Widget chip, [Iterable<String> reasons = const []]) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 6,
        children: [
          chip,
          for (final reason in reasons) ProseText(reason, style: small),
        ],
      ),
    );

    final rows = <Widget>[];
    for (final state in const ['applicable', 'unknown', 'not_applicable']) {
      final here = [
        for (final area in open)
          if (applicabilityOf(area) == state) area,
      ];
      if (here.isEmpty) continue;

      final shared = sharedReasons(here, why);
      rows
        ..add(
          head(
            StateChip(
              strings(appliesKey(state, planned: desk.planned)),
              signalOf(state == 'unknown' ? 'undecided' : state),
            ),
            shared,
          ),
        )
        ..addAll([
          for (final area in here)
            RowTile(
              title: said(strings, area),
              chips: [
                for (final (signal, key, n) in attentionOf(area))
                  StateChip(strings.plural('legal.compliance.attention.$key', n), signal),
              ],
              lines: [if (!shared.contains(why(area))) why(area)],
              onTap: () => openArea(context, desk, area),
            ),
        ]);
    }
    if (closed.isNotEmpty) {
      rows.add(
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
          child: ProseText(
            '${together(strings, closed)}. ${strings('legal.compliance.closed')}',
            style: small,
          ),
        ),
      );
    }

    return RowsCard(title: strings('legal.compliance.duties'), rows: rows);
  }
}
