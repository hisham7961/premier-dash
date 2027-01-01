/// The performance of one AI employee: the measure that speaks for it with the others beside it, side by side with
/// another version or a colleague of the same role where that is asked, the work behind it, what cannot be said yet,
/// what reviews found, month by month, and how each measure is counted.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid, lengthSaid;
import '../ops/ops_parts.dart' show tapFrom;
import '../workforce_page.dart';
import 'measured_work.dart';
import 'measures_drawn.dart';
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

  Future<void> _ask(
    String label,
    String chosen,
    List<(String, String)> choices,
    Map<String, String?> Function(String one) asks,
  ) async {
    final one = await showChoiceSheet<String>(
      context,
      title: label,
      value: chosen,
      choices: [for (final (value, name) in choices) (value, name, null)],
    );
    if (one != null) _set(asks(one));
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.performance.item',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) => [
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
    final ofVersion = [
      ('', t('everyVersion')),
      for (final one in versions) ('${one['id']}', versionName(one['number'])),
    ];
    final other =
        _asked['with'] ??
        switch (_asked['with_version']) {
          final version? => 'v$version',
          null => '',
        };
    String named(List<(String, String)> choices, String chosen) =>
        (choices.where((one) => one.$1 == chosen).firstOrNull ?? choices.first).$2;
    final version = _asked['version'] ?? '';
    final beside = mapOrNull(now['beside']);
    final tap = tapFrom(context, office, auth: widget.auth, filters: widget.filters);
    final findings = rowsOf(now['findings']);
    final months = rowsOf(now['months']);
    final untold = _untold(strings, rowsOf(now['measures']));
    final nothing = [
      if (findings.isEmpty) t('noneFound'),
      if (months.isEmpty)
        '${t('noMonths')}${leftOutSaid(strings, listOf(now['months_left_out']).length, 'employee.monthsLeftOut')}',
      if (versions.isEmpty) t('noVersions'),
    ];

    Widget lead(Cuts? grip) =>
        MeasuresLead(now, grip: grip, toEmployee: tap('/workforce/employees/${widget.deployment}'));
    Widget work(Cuts? grip) => _Work(now, grip: grip);
    // Who asked for two beside each other reads them first.
    Widget next(Cuts? grip) => beside == null
        ? work(grip)
        : LaidBeside(
            beside,
            grip: grip,
            names: (
              now['version'] == null
                  ? isolated(namedIn(strings, who))
                  : versionName(now['version']),
              others.where((one) => one.$1 == other).firstOrNull?.$2 ??
                  isolated(namedIn(strings, mapOf(beside['who']))),
            ),
          );
    final rest = <Widget>[
      if (beside != null) work(null),
      if (untold.isNotEmpty)
        RowPanel(
          key: _besideKey,
          title: qualitySay(strings, 'performance.notYet'),
          children: [for (final (why, names) in untold) EntryRow(name: names, about: why)],
        ),
      if (findings.isNotEmpty)
        RowPanel(
          title: t('found'),
          about: usualReason(strings, findings),
          foot: switch (tap('/workforce/quality/reviews?made_by=d${widget.deployment}')) {
            final open? => Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('allReviews'), onPressed: open),
            ),
            _ => null,
          },
          children: [
            ShortList([
              for (final one in findings)
                ReviewRow(one, auth: widget.auth, filters: widget.filters),
            ]),
          ],
        ),
      if (months.isNotEmpty) _Months(months, leftOut: listOf(now['months_left_out']).length),
      if (versions.length > 1) _Versions(versions, named: versionName),
      _HowCounted(rowsOf(now['measures']), nothing: nothing),
    ];
    final hasBeside = rest.any((one) => one is _Versions || one.key == _besideKey);
    // How each is counted stands under the work where nothing else does.
    bool isAside(Widget one) =>
        one is _Work ||
        one is _Versions ||
        one.key == _besideKey ||
        (one is _HowCounted && !hasBeside);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ScopeLine([
          DaysPick(_asked['days'], onChanged: (days) => _set({'days': days})),
          ScopePick(
            label: t('whichVersion'),
            value: named(ofVersion, version),
            onTap: () => _ask(t('whichVersion'), version, ofVersion, (one) => {'version': one}),
          ),
          ScopePick(
            label: t('beside'),
            value: '${t('beside')}: ${named(others, other)}',
            onTap: () => _ask(
              t('beside'),
              other,
              others,
              (one) => {
                'with': one.startsWith('v') ? null : one,
                'with_version': one.startsWith('v') ? one.substring(1) : null,
              },
            ),
          ),
        ]),
        if (isWide)
          Sides([
            lead(null),
            Aside(next(null)),
            for (final one in rest) isAside(one) ? Aside(one) : one,
          ])
        else ...[
          if (Gripping.isFor(context))
            Gripping(above: lead, below: next)
          else ...[
            lead(null),
            next(null),
          ],
          ...rest,
        ],
      ],
    );
  }
}

/// What cannot be said yet stands in the narrower column of a wide window.
const _besideKey = ValueKey('notYet');

/// What could not be counted, by the reason for it: the reason once, and the measures it is true of.
List<(String, String)> _untold(Strings strings, List<Json> measures) {
  final groups = <String, List<String>>{};
  for (final one in measures) {
    if (fullOf(one) != null) continue;
    final why =
        saidIn(strings, one['why']) ??
        saidIn(strings, one['state']) ??
        strings('strategy.parts.notKnown');
    (groups[why] ??= []).add(namedIn(strings, one));
  }

  return [for (final MapEntry(:key, :value) in groups.entries) (key, together(strings, value))];
}

/// Each version with how many results it gave, on one scale.
class _Versions extends StatelessWidget {
  const _Versions(this.versions, {required this.named});

  final List<Json> versions;
  final String Function(Object? number) named;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: qualitySay(strings, 'employee.versions'),
      about: qualitySay(strings, 'employee.results'),
      children: [
        ShortList([
          for (final one in versions)
            EntryRow(
              name: named(one['number']),
              about: strings.or(
                'workforce.quality.versionStates.${one['state']}',
                strings('strategy.parts.notKnown'),
              ),
              figureText: countOf(context, one['results']),
            ),
        ], first: 6),
      ],
    );
  }
}

/// How each measure is counted, how sure it is, its goal and what it was counted from. It is looked up and not
/// watched, so it is folded; what is not there at all is named under it.
class _HowCounted extends StatelessWidget {
  const _HowCounted(this.measures, {required this.nothing});

  final List<Json> measures;
  final List<String> nothing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hasGoals = measures.any((one) => one['target'] != null);

    return RowPanel(
      foot: nothing.isEmpty
          ? null
          : Text(
              nothing.join(' '),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
      children: [
        FoldRow(
          key: const ValueKey('how'),
          name: qualitySay(strings, 'employee.how'),
          about: qualitySay(strings, 'performance.how'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (!hasGoals)
                Text(
                  '${qualitySay(strings, 'measures.goal')}: ${qualitySay(strings, 'measures.noGoal')}',
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              for (final one in measures) MeasureTold(one, hasGoals: hasGoals),
            ],
          ),
        ),
      ],
    );
  }
}

/// One measure in full: what it comes to, how it is counted, its goal, out of how much, and how sure it is where that
/// is not the usual.
class MeasureTold extends StatelessWidget {
  const MeasureTold(this.measure, {super.key, this.hasGoals = true});

  final Json measure;

  /// False where no measure of the list has a goal, and that is said once over them.
  final bool hasGoals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        qualitySay(strings, 'measures.$key', args);
    final extra = mapOf(measure['extra']);
    final said = measuredSaid(context, measure);
    final target = measure['target'];
    final state = mapOf(measure['state'])['code'];
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final goal = together(strings, [
      if (target != null)
        t(isUnwanted(measure) ? 'atMost' : 'atLeast', {'goal': goalSaid(context, target)})
      else if (hasGoals)
        t('noGoal'),
      if (measure['reaches'] case final bool reaches) t(reaches ? 'reached' : 'short'),
    ]);
    final from = together(strings, [
      if (measure['share'] != null) countsSaid(context, measure),
      if (state == 'sampled')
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
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Expanded(child: Text(namedIn(strings, measure), style: context.type.titleSmall)),
            Text(
              said ?? strings('strategy.parts.notKnown'),
              style: said == null ? quiet : context.type.titleSmall,
            ),
          ],
        ),
        if (howIn(strings, measure) case final how?) Text(how, style: context.type.bodySmall),
        // Too few for a share is said once, over all of them.
        if (mapOrNull(measure['why'])?['code'] != 'too_few_to_say')
          if (saidIn(strings, measure['why']) case final why?) Text(why, style: quiet),
        if (goal.isNotEmpty) Text('${t('goal')}: $goal', style: quiet),
        if (from.isNotEmpty) Text('${t('from')}: $from', style: quiet),
        if (state != 'verified') markedIn(strings, 'measure', measure['state']),
      ],
    );
  }
}

/// One measure month by month: the months that were counted in the same way as columns, and all of them under it with
/// what each was counted from.
class _Months extends StatefulWidget {
  const _Months(this.months, {required this.leftOut});

  final List<Json> months;
  final int leftOut;

  @override
  State<_Months> createState() => _MonthsState();
}

class _MonthsState extends State<_Months> {
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'months.$key', args);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final how =
        '${qualitySay(strings, 'employee.monthsHow')}'
        '${leftOutSaid(strings, widget.leftOut, 'employee.monthsLeftOut')}';
    final every = [for (final month in widget.months) ...rowsOf(month['measures'])];
    final all = {for (final one in every) '${one['key']}': one};
    if (all.isEmpty) {
      return Tile(
        title: qualitySay(strings, 'employee.months'),
        child: Text('${qualitySay(strings, 'employee.noMonths')} $how', style: quiet),
      );
    }
    final key = all.containsKey(_chosen)
        ? _chosen!
        : '${every.where((one) => one['share'] != null).firstOrNull?['key'] ?? all.keys.first}';
    final rows = [
      for (final month in widget.months)
        for (final one in rowsOf(month['measures']))
          if (one['key'] == key) (month: month, measure: one),
    ];
    // Months counted in another way stand in the list and not among the columns.
    final alike = [
      for (final row in rows)
        if (row.month['method_version'] == rows.last.month['method_version']) row,
    ];
    String monthName(Json month) => formatsOf(context).bucket('${month['from']}', 'month');
    final shares = [for (final row in alike) row.measure['share']].nonNulls;
    final name = namedIn(strings, all[key]!);

    return Tile(
      title: qualitySay(strings, 'employee.months'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ScopeLine([
            ScopePick(
              label: t('which'),
              value: name,
              onTap: () async {
                final one = await showChoiceSheet<String>(
                  context,
                  title: t('which'),
                  value: key,
                  choices: [
                    for (final MapEntry(:key, :value) in all.entries)
                      (key, namedIn(strings, value), null),
                  ],
                );
                if (one != null) setState(() => _chosen = one);
              },
            ),
          ]),
          if (shares.length > 1) ...[
            InHue(
              (hues) => hues.sky,
              child: Builder(
                builder: (context) => Columns(
                  plotsOf(strings, [
                    for (final row in alike)
                      {'bucket': row.month['from'], 'value': row.measure['share']},
                  ], grain: 'month'),
                  says: name,
                  measure: Measure(
                    unit: '%',
                    decimals: shares.every((one) => (double.tryParse('$one') ?? 0) % 1 == 0)
                        ? 0
                        : 1,
                  ),
                ),
              ),
            ),
            for (final (index, row) in alike.indexed)
              if (index > 0 && row.month['version'] != alike[index - 1].month['version'])
                if (row.month['version'] != null)
                  Text(
                    t('versionFrom', {
                      'n': countOf(context, row.month['version']),
                      'month': monthName(row.month),
                    }),
                    style: quiet,
                  ),
            if (alike.length < rows.length) Text(t('otherMethod'), style: quiet),
          ] else
            Text(t('noLine'), style: quiet),
          ShortList([
            for (final row in rows.reversed)
              EntryRow(
                name: monthName(row.month),
                about: together(strings, [
                  '${t('version')} ${countOf(context, row.month['version'])}',
                  countsSaid(context, row.measure),
                  if (mapOf(row.measure['state'])['code'] != 'verified')
                    amidLine(saidIn(strings, row.measure['state'])),
                ]),
                figureText:
                    shareSaid(context, row.measure['share']) ?? strings('strategy.parts.notKnown'),
              ),
          ], first: 3),
          Text(how, style: quiet),
        ],
      ),
    );
  }
}

/// The work behind the measures: results, what stands open, how long a run takes, models, and what it cost.
/// What is only a part of the cost is said to be at least that.
class _Work extends StatelessWidget {
  const _Work(this.now, {this.grip});

  final Json now;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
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
        final versions = rowsOf(now['versions']);
        final head = Headline(t('work'));
        // What there is nothing of is named in one line.
        final none = [
          if (models.isEmpty) t('noModel'),
          if (cost != null && spent.isEmpty && unknown == 0) t('costNothing'),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            Text(switch (now['results']) {
              final int many => strings.plural('workforce.quality.rules.results', many),
              _ => '${t('results')}: ${amidLine(countOf(context, now['results']))}',
            }, style: FigureSize.high.style(context)),
            Pairs([
              (t('open'), loadSaid(strings, mapOf(now['load']))),
              if (now['median_seconds'] case final num seconds)
                (t('median'), lengthSaid(strings, seconds))
              else
                (t('median'), strings('strategy.parts.notKnown')),
              if (versions.length == 1)
                (
                  t('version', {'n': countOf(context, versions.single['number'])}),
                  strings.or(
                    'workforce.quality.versionStates.${versions.single['state']}',
                    strings('strategy.parts.notKnown'),
                  ),
                ),
              if (models.isNotEmpty) (t('models'), formatsOf(context).list(models)),
              if (cost != null && spent.isNotEmpty)
                (
                  t('cost'),
                  [
                    for (final amount in spent)
                      unknown > 0 ? t('costAtLeast', {'amount': amount}) : amount,
                  ].join('. '),
                )
              else if (unknown > 0)
                (t('cost'), strings('strategy.parts.notKnown')),
            ]),
            if (unknown > 0)
              Text(
                strings.plural('workforce.quality.employee.costUnknown', unknown),
                style: context.type.bodySmall,
              ),
            if (none.isNotEmpty)
              Text(
                together(strings, [
                  for (final (at, one) in none.indexed) at == 0 ? one : amidLine(one),
                ]),
                style: context.type.bodySmall,
              ),
          ],
        );
      },
    ),
  );
}
