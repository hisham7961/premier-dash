/// The performance of one AI employee: its measures with how sure each is, month by month, version by version,
/// what it cost, what reviews found, and side by side with another version or a colleague of the same role.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/metrics.dart' show TrendChart;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid, lengthSaid;
import '../parts/asking.dart' show QuietLine;
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'measured_work.dart' show loadSaid;
import 'performance_screen.dart' show DaysPick;
import 'quality_words.dart';
import 'review_parts.dart';

class PerformanceOfScreen extends StatefulWidget {
  const PerformanceOfScreen(
    this.deployment, {
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final int deployment;
  final AuthController auth;
  final FiltersController filters;

  /// `days`, `version`, `with` and `with_version`, as a link named them.
  final Map<String, String> start;

  @override
  State<PerformanceOfScreen> createState() => _PerformanceOfScreenState();
}

class _PerformanceOfScreenState extends State<PerformanceOfScreen> {
  late Map<String, String> _asked = {
    for (final name in const ['days', 'version', 'with', 'with_version']) name: ?widget.start[name],
  };

  void _set(Map<String, String?> changed) => setState(
    () => _asked = {
      for (final MapEntry(:key, :value) in {..._asked, ...changed}.entries)
        if (value != null && value.isNotEmpty) key: value,
    },
  );

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance.item',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
      DaysPick(_asked['days'], onChanged: (days) => _set({'days': days})),
      RecordSection(
        key: ValueKey('$_asked'),
        missing: qualitySay(Strings.of(context), 'employee.notThere'),
        load: () => QualityRepository(office.desk).performanceOf(widget.deployment, _asked),
        builder: (context, now) => _parts(context, office, now),
      ),
    ],
  );

  Widget _parts(BuildContext context, OfficeSubject office, Json now) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'employee.$key', args);
    final who = mapOf(now['who']);
    final versions = rowsOf(now['versions']);
    String versionName(Object? number) => t('version', {'n': countOf(context, number)});
    // Another version of its own as `v7`, somebody with the same role as `d12`.
    final others = [
      ('', t('nobody')),
      for (final one in versions)
        if ('${one['id']}' != _asked['version']) ('v${one['id']}', versionName(one['number'])),
      for (final one in rowsOf(now['others'])) ('${one['id']}', isolated(namedIn(strings, one))),
    ];
    final other =
        _asked['with'] ??
        switch (_asked['with_version']) {
          final version? => 'v$version',
          null => '',
        };
    final beside = mapOrNull(now['beside']);
    VoidCallback? tap(String link) => workforceLink(
      context,
      '$link${link.contains('?') ? '&' : '?'}office=${office.desk.office}',
      auth: widget.auth,
      filters: widget.filters,
    );
    final findings = rowsOf(now['findings']);
    final toAll = findings.isEmpty
        ? null
        : tap('/workforce/quality/reviews?made_by=d${widget.deployment}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: WhoLine(who, size: 44, onTap: tap('/workforce/employees/${widget.deployment}')),
          ),
        ),
        ChoiceMenu<String>(
          label: t('whichVersion'),
          value: _asked['version'] ?? '',
          choices: [
            ('', t('everyVersion')),
            for (final one in versions) ('${one['id']}', versionName(one['number'])),
          ],
          onChanged: (version) => _set({'version': version}),
        ),
        ChoiceMenu<String>(
          label: t('beside'),
          value: other,
          choices: others,
          onChanged: (one) => _set({
            'with': one != null && one.startsWith('v') ? null : one,
            'with_version': one != null && one.startsWith('v') ? one.substring(1) : null,
          }),
        ),
        if (beside != null)
          _Beside(
            beside,
            names: (
              now['version'] == null
                  ? isolated(namedIn(strings, who))
                  : versionName(now['version']),
              others.where((one) => one.$1 == other).firstOrNull?.$2 ??
                  isolated(namedIn(strings, mapOf(beside['who']))),
            ),
          ),
        RowsCard(
          title: t('measures'),
          note:
              '${daysSaid(context, now['from'], now['until'])}. '
              '${qualitySay(strings, 'performance.how')}'
              '${fewerSaid(strings, rowsOf(now['measures']))}'
              '${leftOutSaid(strings, now['left_out'], 'measures.leftOut')}',
          rows: [for (final one in rowsOf(now['measures'])) MeasureRow(one)],
        ),
        SectionCard(
          title: t('months'),
          subtitle:
              '${t('monthsHow')}'
              '${leftOutSaid(strings, listOf(now['months_left_out']).length, 'employee.monthsLeftOut')}',
          child: rowsOf(now['months']).isEmpty
              ? ProseText(t('noMonths'))
              : _Months(rowsOf(now['months'])),
        ),
        RowsCard(
          title: t('found'),
          empty: t('noneFound'),
          most: 5,
          rows: [
            for (final one in findings) ReviewRow(one, auth: widget.auth, filters: widget.filters),
          ],
          foot: [if (toAll != null) LinkLine(t('allReviews'), toAll)],
        ),
        _Work(now),
        RowsCard(
          title: t('versions'),
          empty: t('noVersions'),
          most: 6,
          rows: [
            for (final one in versions)
              RowTile(
                title: versionName(one['number']),
                lines: [
                  together(strings, [
                    strings.or(
                      'workforce.quality.versionStates.${one['state']}',
                      strings('strategy.parts.notKnown'),
                    ),
                    '${t('results')}: ${isolated(countOf(context, one['results']))}',
                  ]),
                ],
              ),
          ],
        ),
      ],
    );
  }
}

/// One measure in full: what it comes to, its goal, out of how much it was counted, and how sure it is.
class MeasureRow extends StatelessWidget {
  const MeasureRow(this.measure, {super.key});

  final Json measure;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'measures.$key', args);
    final extra = mapOf(measure['extra']);
    final said = measuredSaid(context, measure);
    final target = measure['target'];

    return RowTile(
      title: namedIn(strings, measure),
      figure: Text(
        said ?? strings('strategy.parts.notKnown'),
        style: said == null
            ? Theme.of(context).textTheme.bodySmall
            : Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w500),
      ),
      lines: [howIn(strings, measure)],
      children: [
        saidMark(strings, 'measure', measure['state']),
        if (saidIn(strings, measure['why']) case final why?) QuietLine(why),
        QuietLine(
          '${t('goal')}: ${together(strings, [
            target == null ? t('noGoal') : t(measure['more_is_better'] == true ? 'atLeast' : 'atMost', {'goal': goalSaid(context, target)}),
            if (measure['reaches'] case final bool reaches) t(reaches ? 'reached' : 'short'),
          ])}',
        ),
        if (together(strings, [
              if (measure['share'] != null) countsSaid(context, measure),
              if (mapOf(measure['state'])['code'] == 'sampled')
                t('sample', {
                  'n': countOf(context, measure['sample']),
                  'all': countOf(context, measure['of_all']),
                }),
              if (extra['by_people'] != null)
                t('byWhom', {
                  'people': countOf(context, extra['by_people']),
                  'ai': countOf(context, extra['by_ai']),
                }),
              if (extra['came_to_nought'] case final int many when many > 0)
                strings.plural('workforce.quality.measures.toNought', many),
            ])
            case final from when from.isNotEmpty)
          QuietLine('${t('from')}: $from'),
      ],
    );
  }
}

/// Two side by side, only over the kinds of work both did. Where that says nothing, the reason stands instead.
class _Beside extends StatelessWidget {
  const _Beside(this.beside, {required this.names});

  final Json beside;
  final (String, String) names;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => qualitySay(strings, 'beside.$key');
    final title = qualitySay(strings, 'employee.besideTitle');
    if (beside['comparable'] != true) {
      return SectionCard(
        title: title,
        subtitle: t('not'),
        child: ProseText(saidIn(strings, beside['why']) ?? ''),
      );
    }
    final other = rowsOf(beside['other']);
    Json? twin(Json one) => other.where((its) => its['key'] == one['key']).firstOrNull;
    final rows = [
      for (final one in rowsOf(beside['this']))
        if (measuredSaid(context, one) != null ||
            (twin(one) != null && measuredSaid(context, twin(one)!) != null))
          (one, twin(one)),
    ];

    return RowsCard(
      title: title,
      note: strings.plural('workforce.quality.beside.works', listOf(beside['works']).length),
      empty: t('nothing'),
      rows: [
        for (final (one, its) in rows)
          RowTile(
            title: namedIn(strings, one),
            children: [
              for (final (name, side) in [(names.$1, one), (names.$2, its)])
                FactRow(
                  name,
                  value: switch (side) {
                    final side? when measuredSaid(context, side) != null => together(strings, [
                      measuredSaid(context, side),
                      if (side['share'] != null) countsSaid(context, side),
                    ]),
                    _ => strings('strategy.parts.notKnown'),
                  },
                ),
            ],
          ),
      ],
    );
  }
}

/// One measure month by month: a line of the months that were counted in the same way, and all of them below
/// it with what each was counted from.
class _Months extends StatefulWidget {
  const _Months(this.months);

  final List<Json> months;

  @override
  State<_Months> createState() => _MonthsState();
}

class _MonthsState extends State<_Months> {
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'months.$key', args);
    final every = [for (final month in widget.months) ...rowsOf(month['measures'])];
    final all = {for (final one in every) '${one['key']}': one};
    if (all.isEmpty) return ProseText(qualitySay(strings, 'employee.noMonths'));
    final key = all.containsKey(_chosen)
        ? _chosen!
        : '${every.where((one) => one['share'] != null).firstOrNull?['key'] ?? all.keys.first}';
    final rows = [
      for (final month in widget.months)
        for (final one in rowsOf(month['measures']))
          if (one['key'] == key) (month: month, measure: one),
    ];
    // Months counted in another way stand in the list and not on the line.
    final alike = [
      for (final row in rows)
        if (row.month['method_version'] == rows.last.month['method_version']) row,
    ];
    String monthName(Json month) => formatsOf(context).bucket('${month['from']}', 'month');
    final shares = [for (final row in alike) row.measure['share']].nonNulls;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        ChoiceMenu<String>(
          label: t('which'),
          value: key,
          choices: [
            for (final MapEntry(:key, :value) in all.entries) (key, namedIn(strings, value)),
          ],
          onChanged: (one) => setState(() => _chosen = one),
        ),
        if (shares.length > 1) ...[
          TrendChart(
            points: [
              for (final row in alike) {'bucket': row.month['from'], 'value': row.measure['share']},
            ],
            unit: '%',
            decimals: shares.every((one) => (double.tryParse('$one') ?? 0) % 1 == 0) ? 0 : 1,
            grain: 'month',
          ),
          for (final (index, row) in alike.indexed)
            if (index > 0 && row.month['version'] != alike[index - 1].month['version'])
              if (row.month['version'] != null)
                QuietLine(
                  t('versionFrom', {
                    'n': countOf(context, row.month['version']),
                    'month': monthName(row.month),
                  }),
                ),
          if (alike.length < rows.length) QuietLine(t('otherMethod')),
        ] else
          ProseText(t('noLine')),
        FewRows([
          for (final row in rows.reversed)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  FigureRow(
                    start: Text(monthName(row.month)),
                    end: Text(
                      shareSaid(context, row.measure['share']) ??
                          strings('strategy.parts.notKnown'),
                      style: const TextStyle(fontWeight: FontWeight.w500),
                    ),
                  ),
                  QuietLine(
                    together(strings, [
                      '${t('version')} ${countOf(context, row.month['version'])}',
                      countsSaid(context, row.measure),
                      saidIn(strings, row.measure['state']),
                    ]),
                  ),
                ],
              ),
            ),
        ], most: 4),
      ],
    );
  }
}

/// The work behind the measures: results, what stands open, how long a run takes, models, and what it cost.
/// What is only a part of the cost is said to be at least that.
class _Work extends StatelessWidget {
  const _Work(this.now);

  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'employee.$key', args);
    final cost = mapOrNull(now['cost']);
    final unknown = cost?['unknown'] as int? ?? 0;
    final spent = [
      for (final one in rowsOf(cost?['spent']))
        together(strings, [
          amountSaid(context, one['amount'], one['currency']),
          if (one['per_result'] case final each?)
            t('perResult', {'amount': amountSaid(context, each, one['currency'])}),
        ]),
    ];
    final models = [
      for (final one in rowsOf(now['models']))
        t('modelRuns', {
          'model': isolated('${one['model']}'),
          'n': countOf(context, one['results']),
        }),
    ];

    return SectionCard(
      title: t('work'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          FactRow(t('results'), value: countOf(context, now['results'])),
          FactRow(t('open'), value: loadSaid(strings, mapOf(now['load']))),
          FactRow(
            t('median'),
            value: switch (now['median_seconds']) {
              final num seconds => lengthSaid(strings, seconds),
              _ => strings('strategy.parts.notKnown'),
            },
          ),
          FactRow(
            t('models'),
            value: models.isEmpty ? t('noModel') : formatsOf(context).list(models),
          ),
          if (cost != null) ...[
            FactRow(
              t('cost'),
              value: spent.isEmpty
                  ? unknown > 0
                        ? strings('strategy.parts.notKnown')
                        : t('costNothing')
                  : [
                      for (final amount in spent)
                        unknown > 0 ? t('costAtLeast', {'amount': amount}) : amount,
                    ].join('. '),
            ),
            if (unknown > 0)
              QuietLine(strings.plural('workforce.quality.employee.costUnknown', unknown)),
          ],
        ],
      ),
    );
  }
}
