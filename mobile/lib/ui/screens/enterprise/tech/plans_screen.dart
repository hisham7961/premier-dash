/// How far each project is of what was agreed: all of them on one ground, each filled as high as its plan is shown to be
/// done, those without a plan as plots beside them. The plan that waits for a second person grips in, and under both the
/// plans stand as they were written.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/technology_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show rowsAsk;
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'skyline.dart';
import 'tech_parts.dart';

class PlansScreen extends StatelessWidget {
  const PlansScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.project_plans',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final its = TechnologyRepository(subject.desk);
      final entity = subject.companies.single['id'];

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          panel: true,
          load: its.plans,
          builder: (context, told) => _Plans(
            rowsOf(told['data']),
            mapOf(told['meta']),
            its: its,
            approvals: approvalsLink(context, entity, auth: auth, filters: filters),
            open: (one) => enterpriseLink(
              context,
              '/enterprise/technology/plans/${one['id']}?entity=$entity',
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}

class _Plans extends StatelessWidget {
  const _Plans(
    this.plans,
    this.meta, {
    required this.its,
    required this.approvals,
    required this.open,
  });

  final List<Json> plans;
  final Json meta;
  final TechnologyRepository its;
  final VoidCallback? approvals;
  final VoidCallback? Function(Json plan) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => techWord(strings, key);
    final projects = rowsOf(meta['projects']);
    final mayWrite = meta['may_propose'] == true && projects.isNotEmpty;
    final [waits, holds, over] = [
      for (final group in const ['proposed', 'holds', 'over'])
        [
          for (final one in plans)
            if (standingOf(one) == group) one,
        ],
    ];

    if (plans.isEmpty) {
      return LeadWords(
        t('none'),
        name: t('howFar'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t('noneMeans')),
            if (mayWrite) ActBar(first: _write(strings, its, meta), isStep: true),
            if (projects.isNotEmpty)
              Builder(
                builder: (context) =>
                    Street([for (final one in projects) _plot(context, one, mayWrite)]),
              ),
          ],
        ),
      );
    }

    Widget lead(Cuts? grip) => _lead(context, holds, waits, mayWrite, grip);
    // The one on lime is not said again.
    final listed = [...waits.take(waits.isEmpty ? 0 : waits.length - 1), ...holds];

    return Sides.led([
      if (waits.isEmpty)
        lead(null)
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => _waiting(context, waits, grip))
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [lead(null), _waiting(context, waits, null)],
        ),
      if (listed.isEmpty && over.isEmpty)
        mayWrite
            ? ActBar(others: [_write(strings, its, meta)], firm: false)
            : const SizedBox.shrink()
      else
        RowPanel(
          title: t('asWritten'),
          foot: mayWrite ? ActBar(others: [_write(strings, its, meta)], firm: false) : null,
          children: [
            for (final one in listed) _row(context, one),
            if (over.isNotEmpty)
              FoldRow(
                name: t('endedOnes'),
                figureText: '${over.length}',
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final one in over) _row(context, one)],
                ),
              ),
          ],
        ),
    ]);
  }

  /// Why nothing is known of how far it is, in the words of the server.
  static String? _untold(Strings strings, Object? progress) {
    final far = Metric.from(progress);

    return strings.isArabic ? far.detailAr ?? far.detail : far.detail;
  }

  static String _projectOf(Json one) => '${mapOf(one['project'])['name'] ?? one['name']}';

  /// The plans that hold, those that wait for a project which has none yet, and the projects without any.
  Widget _lead(
    BuildContext context,
    List<Json> holds,
    List<Json> waits,
    bool mayWrite,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    String t(String key) => techWord(strings, key);
    Object? idOf(Json one) => mapOf(one['project'])['id'];
    final held = {for (final one in holds) idOf(one)};
    final asked = [
      for (final one in waits)
        if (!held.contains(idOf(one))) one,
    ];
    final planned = {...held, for (final one in asked) idOf(one)};
    final without = [
      for (final one in rowsOf(meta['projects']))
        if (!planned.contains(one['value'])) one,
    ];
    final fars = [for (final one in holds) Metric.from(one['progress'])];
    final shares = [for (final far in fars) sharesOf(far)];
    String said(Json one, String far) =>
        [isolated(_projectOf(one)), far, isolated('${one['name']}')].join('. ');

    return Tile(
      title: t('howFar'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (holds.isEmpty) ProseText(t('noneInForce'), style: context.type.bodyMedium),
            Street([
              for (final (at, one) in holds.indexed)
                Site(
                  _projectOf(one),
                  says: said(
                    one,
                    shares[at].$2 == null ? t('isUntold') : farAs(fars[at], strings: strings),
                  ),
                  far: fars[at],
                  open: open(one),
                ),
              for (final one in asked)
                Site(
                  _projectOf(one),
                  says: said(one, saidTitle(strings, one['state'])),
                  waits: saidTitle(strings, one['state']),
                  open: open(one),
                ),
              for (final one in without) _plot(context, one, mayWrite),
            ]),
            FloorKey([
              if (shares.any((one) => (one.$1 ?? 0) > 0)) (FloorLook.shown, t('stepWords.shown')),
              if (shares.any((one) => one.$2 == null || one.$2! > one.$1!))
                (FloorLook.untold, t('stepWords.untold')),
              if (shares.any((one) => one.$2 != null && one.$2! < 1))
                (FloorLook.open, t('stepWords.not')),
            ]),
            if (without.isNotEmpty)
              AboveGrip(
                grip,
                child: Text(
                  '${t('withoutPlan')}: ${without.length}. ${t('withoutPlanMeans')}',
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// A project without a plan. Whoever may write one presses it.
  Site _plot(BuildContext context, Json project, bool mayWrite) {
    final strings = Strings.of(context);
    final name = saidTitle(strings, project);

    return Site(
      name,
      says: mayWrite
          ? '${techWord(strings, 'write')}: ${isolated(name)}'
          : '${isolated(name)}. ${techWord(strings, 'withoutPlan')}',
      hasPlan: false,
      open: mayWrite
          ? () => _write(strings, its, meta, project: project['value']).form!(context)
          : null,
    );
  }

  /// The one that was proposed first, with what a second person has to know of it.
  Widget _waiting(BuildContext context, List<Json> waits, Cuts? grip) {
    final strings = Strings.of(context);
    final first = waits.last;
    final way = approvals;

    return Tile(
      rank: way == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(saidTitle(strings, first['state']))),
            NameText('${first['name']}', style: FigureSize.head.words(context)),
            Text(_projectOf(first), style: context.type.titleSmall),
            ProseText(isolated('${first['why']}'), style: context.type.bodyMedium),
            Text(signedBy(context, first).join('\n'), style: context.type.bodySmall),
            if (way != null)
              Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: way),
            if (open(first) case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(techWord(strings, 'openPlan'), onPressed: open),
              ),
          ],
        ),
      ),
    );
  }

  /// A plan as it was written: why, by whom, and since when it holds.
  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => techWord(strings, key, args);
    final detail = _untold(strings, one['progress']);
    final days = [
      if ((one['version'] as num? ?? 1) > 1) t('version', {'n': isolated('${one['version']}')}),
      if (one['since'] != null) t('sinceDay', {'day': dayIn(context, one['since'])}),
      if (one['until'] != null) t('untilDay', {'day': dayIn(context, one['until'])}),
    ].join(strings.isArabic ? '، ' : ', ');

    return FoldRow(
      name: '${one['name']}',
      about: _projectOf(one),
      state: standingOf(one) == 'holds' ? null : NewsMark(saidTitle(strings, one['state'])),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(isolated('${one['why']}'), style: context.type.bodyMedium),
          if (detail != null && detail.isNotEmpty)
            ProseText(detail, style: context.type.bodyMedium),
          Text(
            [if (days.isNotEmpty) days, ...signedBy(context, one)].join('\n'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
          if (open(one) case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('openPlan'), onPressed: open),
            ),
        ],
      ),
    );
  }
}

final _shows = RegExp(r'^(change|run|release|feature)[\s:]+(\S.*)$', caseSensitive: false);

/// `release v2.0` as the server keeps it. What names no kind goes as it was typed, and the server says so.
String shownAsKept(String typed) => switch (_shows.firstMatch(typed.trim())) {
  final match? => '${match[1]!.toLowerCase()}:${match[2]!.trim()}',
  _ => typed,
};

/// It opens with the [project] it was pressed at.
PageAct _write(Strings strings, TechnologyRepository its, Json meta, {Object? project}) {
  String t(String key) => techWord(strings, key);

  return askAct(
    t('write'),
    title: t('writeTitle'),
    body: t('writeMeans'),
    action: t('propose'),
    held: project == null ? const {} : {'project': '$project'},
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'project',
            t('project'),
            choicesIn(strings, meta['projects']),
            required: true,
          ),
          FormAsk.words('name', t('planName'), required: true),
          rowsAsk(
            'items',
            t('items'),
            add: t('addItem'),
            required: true,
            of: (_) => [
              FormAsk.words('code', t('code'), hint: t('codeHint'), required: true),
              FormAsk.words('title', t('item'), required: true),
              FormAsk.choice(
                'needs',
                t('needs'),
                choicesIn(strings, meta['needs']),
                required: true,
              ),
              FormAsk.words('weight', t('weight'), hint: t('weightHint'), number: true),
              wordsAsk('shown_by', t('shownBy'), hint: t('shownHint')),
            ],
            row: (answers) => {
              for (final key in const ['code', 'title', 'needs', 'weight'])
                if ('${answers[key] ?? ''}'.trim() case final said when said.isNotEmpty) key: said,
              'shown_by': [
                for (final one in answers['shown_by'] as List? ?? const []) shownAsKept('$one'),
              ],
            },
            said: (row) => '${row['code']} ${row['title']}',
          ),
          noteAsk('why', t('why'), hint: t('whyHint')),
        ],
    send: (answers) => its.proposePlan({
      'project': int.parse('${answers['project']}'),
      'name': '${answers['name']}'.trim(),
      'items': answers['items'],
      'why': '${answers['why']}'.trim(),
    }),
    done: t('asked'),
  );
}
