/// The front page of a compliance workspace: what has already fallen due, what applies here, and
/// what the business is asked for, by who asks.
///
/// Controls and digital technology are this one page over two lists of areas, and the server says
/// which areas those are.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_lists.dart';
import 'compliance_pieces.dart';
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
    regions: (context, subject) {
      final desk = ComplianceDesk(
        auth: auth,
        filters: filters,
        workspace: workspace,
        entity: subject.entity,
      );

      return [
        AsyncSection<Json>(
          load: () => desk.repository.due(workspace: workspace.name, withinDays: _within),
          panel: true,
          builder: (context, answer) => _due(context, desk, answer),
        ),
        AsyncSection<Json>(
          load: () => desk.repository.areas(workspace.name),
          rows: 5,
          builder: (context, answer) => _areas(context, desk, answer),
        ),
      ];
    },
  );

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
      spacing: 14,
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
          ],
        ),
        if (items.isNotEmpty) DueCard(desk, items),
      ],
    );
  }

  Widget _areas(BuildContext context, ComplianceDesk desk, Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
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
      spacing: 14,
      children: [
        if (duties.isNotEmpty) _AppliesCard(desk, duties),
        AsyncSection<Json>(
          load: () => desk.repository.requirements(workspace: workspace.name),
          builder: (context, answer) => RequirementsCard(
            desk,
            rowsOf(answer['data']),
            words: mapOf(mapOf(answer['meta'])['words']),
            nothing: whyNothingAsked(duties, planned: desk.planned),
            // Several areas on one page, so each requirement says which it is in.
            named: true,
          ),
        ),
        if (tools.isNotEmpty)
          RowsCard(
            title: strings('legal.compliance.tools'),
            rows: [
              for (final tool in tools)
                tool['permitted'] == true
                    ? RowTile(
                        title: said(strings, tool),
                        lines: [said(strings, tool, 'about')],
                        onTap: () => openArea(context, desk, tool),
                      )
                    : RowTile(
                        title: said(strings, tool),
                        lines: [strings('legal.compliance.closed')],
                        quiet: true,
                      ),
            ],
          ),
        ExplainNotes([
          said(strings, meta, 'applicability_note'),
          said(strings, meta, 'absence_note'),
        ], title: strings('legal.compliance.howToRead')),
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
