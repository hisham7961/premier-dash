/// One project of the Chief of Staff: where it stands and what its reader may do, what it still has to know, the
/// joined result, the parts with who has each and what waits for what, and how the plan came to be. How far a part
/// is, is told by its piece of work alone. It asks again only while the project is under way.
library;

import 'package:material_ui/material_ui.dart';

import '../people/employee_screen.dart' show LinkOrWords;
import '../quality/quality_words.dart' show saidIn;
import '../../../../data/workforce/chief_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart';
import '../parts/asking.dart' show QuietLine, doneOrReadAgain;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../quality/result_whole.dart';
import '../work/work_words.dart' show ResultRow, workSay;
import '../talk/message_parts.dart' show MessagesAbout;
import '../workforce_page.dart';
import 'plan_parts.dart';
import 'plan_words.dart';
import 'project_acts.dart';

class ProjectScreen extends StatefulWidget {
  const ProjectScreen(this.project, {super.key, required this.auth, required this.filters});

  final int project;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ProjectScreen> createState() => _ProjectScreenState();
}

class _ProjectScreenState extends State<ProjectScreen> {
  final _foot = FootActs();

  /// What was seen of it last: words that hold however it stands by now go on from there.
  Object? _seen;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(BuildContext context, String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.projects.item',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final chief = ChiefRepository(office.desk);

      return [
        RecordSection(
          missing: chiefSay(Strings.of(context), 'project.notThere'),
          load: () => chief.project(widget.project),
          builder: (context, told) {
            final project = mapOf(told['project']);
            _seen = project['seen'];
            final acts = projectActs(
              Strings.of(context),
              chief,
              OrdersRepository(office.desk),
              project,
              seen: () => _seen,
            );

            return SaysItsActs(
              _foot,
              acts: [for (final (_, act) in acts) act],
              isQuiet: !letsProjectGoOn.contains(acts.firstOrNull?.$1),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 14,
                children: _parts(context, office, chief, project, mapOrNull(told['result'])),
              ),
            );
          },
        ),
      ];
    },
  );

  List<Widget> _parts(
    BuildContext context,
    OfficeSubject office,
    ChiefRepository chief,
    Json project,
    Json? result,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);
    VoidCallback? tap(String? link) => _tap(context, link);
    final mayChange = listOfActs(project).contains('change');
    final (proposed, plan) = (mapOrNull(project['proposed']), mapOrNull(project['plan']));
    final question = mapOrNull(proposed?['question']);
    final made = mapOrNull(project['result']);
    // One that still asks shows its question alone.
    final isToRead =
        proposed != null &&
        (listOf(proposed['steps']).isNotEmpty || listOf(proposed['problems']).isNotEmpty);

    /// Settles something of the plan, over what was settled before.
    Future<void> settle(Json more) async {
      await doneOrReadAgain(
        context,
        () => chief.act(widget.project, 'plans', project['seen'], {
          'known': andKnown(mapOf(mapOf(latestPlan(project)['understood'])['known']), more),
        }),
      );
      if (!context.mounted) return;
      sayDone(context, chiefSay(strings, 'acts.changed'));
      await SectionedPage.refresh(context);
    }

    return [
      WhileUnderWay(isOn: project['state'] == 'running'),
      _now(context, project),
      if (question != null)
        QuestionHere(
          key: ValueKey('${question['key']}-${question['step']}-${question['field']}'),
          question,
          send: mayChange ? settle : null,
        ),
      if (made != null)
        made['is_closed_to_you'] == true
            ? SectionCard(title: t('result'), child: ProseText(t('closed')))
            : RowsCard(
                title: t('result'),
                rows: [
                  ResultRow(made, tap: tap, isOwn: true),
                  if (result != null)
                    Padding(
                      padding: const EdgeInsets.all(16),
                      child: ResultInWhole(result, tap: tap),
                    ),
                ],
              ),
      if (isToRead && plan == null)
        PlanShown(proposed, tap: tap, title: t('first'), settle: mayChange ? settle : null),
      if (isToRead && plan != null)
        Card(
          clipBehavior: Clip.antiAlias,
          child: Folded(
            title: t('another'),
            subtitle: QuietLine(t('anotherSays', {'n': plan['number']})),
            children: [PlanShown(proposed, tap: tap, settle: mayChange ? settle : null)],
          ),
        ),
      if (plan != null)
        PlanSteps(plan, title: t('graph'), tap: tap, result: made?['to'] as String?),
      _about(context, project),
      if (rowsOf(project['led_to']) case final led when led.isNotEmpty)
        SectionCard(
          title: t('led'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              for (final one in led)
                () {
                  final words = t(
                    switch (one['kind']) {
                      'order' => 'led_order',
                      'approval' => 'led_approval',
                      _ => 'led_board',
                    },
                    {'n': one['id']},
                  );
                  final open = tap(one['to'] as String?);

                  return open == null ? ProseText(words) : LinkLine(words, open);
                }(),
            ],
          ),
        ),
      if (rowsOf(project['trail']) case final trail when trail.isNotEmpty)
        RowsCard(
          title: t('trail'),
          rows: [EventLine(trail, most: 6, tap: tap)],
        ),
      _versions(context, project),
      MessagesAbout(
        {'kind': 'project', 'id': widget.project, 'name': project['title']},
        office: office,
        auth: widget.auth,
        filters: widget.filters,
      ),
      CostOf('project', widget.project, office: office, auth: widget.auth, filters: widget.filters),
    ];
  }

  /// Where it stands and why, how many of its parts are done, what it waits for, and what was decided.
  Widget _now(BuildContext context, Json project) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);
    final may = listOfActs(project);
    final state = project['state'];
    final lies = mapOrNull(project['lies_with']);
    final steps = mapOrNull(project['steps']);
    final without = (steps?['without'] as num? ?? 0).toInt();
    final waits = lies != null
        ? t(lies['kind'] == 'approval' ? 'liesApproval' : 'liesBoard')
        // Whoever may give the word has the button for it, and is not told that somebody else is waited for.
        : (state == 'proposed' && may.contains('accept')) ||
              (state == 'planning' && may.contains('change'))
        ? null
        : strings.or('workforce.chief.project.waits.$state', '');

    return SectionCard(
      title: isolated('${project['title'] ?? ''}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateMark(StateOf.project, state, why: project['why']),
          ),
          SinceWhen(since: project['state_at']),
          if (steps != null) ...[
            StepsDone(
              done: (steps['done'] as num?)?.toInt(),
              known: (steps['all'] as num?)?.toInt(),
            ),
            if (without > 0) QuietLine(strings.plural('workforce.chief.list.without', without)),
          ],
          if (waits != null && waits.isNotEmpty)
            ProseText(waits, style: Theme.of(context).textTheme.titleSmall),
          if (_tap(context, lies?['to'] as String?) case final open?)
            LinkLine(t(lies!['kind'] == 'approval' ? 'toApproval' : 'toBoard'), open),
          if (project['note'] case final String note when note.isNotEmpty)
            ProseText(isolated(note)),
          for (final key in const ['verdict', 'outcome'])
            if (mapOrNull(project[key]) case final said?)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  FactRow(t(key), value: saidOf(strings, said) ?? ''),
                  if (said['note'] case final String note when note.isNotEmpty)
                    ProseText(isolated(note)),
                  QuietLine(
                    t('by', {
                      'name': nameOrNobody(strings, said['by']),
                      'when': momentOf(context, said['at']),
                    }),
                  ),
                ],
              ),
          WhoLine(
            project['chief'],
            size: 36,
            onTap: _tap(context, Somebody.from(project['chief'])?.to),
          ),
        ],
      ),
    );
  }

  /// What was asked, in the words of whoever asked, with the days it goes by and who answers for it.
  Widget _about(BuildContext context, Json project) {
    final strings = Strings.of(context);
    String t(String key) => chiefSay(strings, 'project.$key');
    final isTheirs = '${mapOf(project['asked_by'])['id']}' == 'u${widget.auth.user?.id}';
    String? own(Object? words) => words is String && words.isNotEmpty ? isolated(words) : null;
    String? day(Object? on) => on == null ? null : dayOf(context, on);
    String? person(Object? who) =>
        Somebody.from(who) == null ? null : isolated(Somebody.from(who)!.name(strings));

    return SectionCard(
      title: t('about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (label, value) in <(String, String?)>[
            (t(isTheirs ? 'request' : 'requestOf'), own(project['request'])),
            (t('expected'), own(project['expected_outcome'])),
            (t('due'), day(project['due_on'])),
            (t('look'), day(project['look_on'])),
            (t('asked'), person(project['asked_by'])),
            (t('responsible'), person(project['responsible'])),
            (chiefSay(strings, 'understood.decides'), saidOf(strings, project['decides'])),
            (t('priority'), workSay(strings, 'priority.${project['priority'] ?? 'normal'}')),
            (t('risk'), strings.or('workforce.parts.risk.${project['risk']}', '')),
            (t('at'), project['at'] == null ? null : momentOf(context, project['at'])),
          ])
            if (value != null && value.isNotEmpty) FactRow(label, value: value),
          // The hour or the event it began by, and the way there.
          if (mapOrNull(project['came_from']) case final from?)
            FactRow(
              t('from'),
              child: LinkOrWords(
                saidIn(strings, from['names']) ?? t('fromHeard'),
                onTap: _tap(context, from['to'] as String?),
              ),
            ),
        ],
      ),
    );
  }

  /// The versions of the plan, the latest first: who made each and why, and who said yes.
  Widget _versions(BuildContext context, Json project) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);

    return RowsCard(
      title: t('versions'),
      most: 4,
      rows: [
        for (final one in rowsOf(project['plans']))
          RowTile(
            title: t('version', {'n': one['number']}),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                builder: (_) => PlanVersionScreen(
                  widget.project,
                  idOf(one['number']),
                  auth: widget.auth,
                  filters: widget.filters,
                ),
              ),
            ),
            chips: [StateMark(StateOf.plan, one['state'])],
            lines: [
              if (one['because'] case final String why when why.isNotEmpty)
                t('because', {'why': isolated(why)}),
              if (one['accepted_as'] != null)
                t('acceptedBy.${one['accepted_as']}', {
                  'name': nameOrNobody(strings, one['accepted_by']),
                })
              else if (Somebody.from(one['by']) case final who?)
                t('planned', {'name': isolated(who.name(strings))}),
            ],
            children: [SinceWhen(on: one['accepted_at'] ?? one['at'])],
          ),
      ],
    );
  }
}

/// One version of a plan as it was.
class PlanVersionScreen extends StatelessWidget {
  const PlanVersionScreen(
    this.project,
    this.number, {
    super.key,
    required this.auth,
    required this.filters,
  });

  final int project;
  final int number;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.projects.item',
    title: chiefSay(Strings.of(context), 'project.older', {'n': number}),
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      RecordSection(
        missing: chiefSay(Strings.of(context), 'project.failedVersion'),
        load: () => ChiefRepository(office.desk).version(project, number),
        builder: (context, plan) => PlanShown(
          plan,
          tap: (link) => anywhere(context, link, auth: auth, filters: filters),
        ),
      ),
    ],
  );
}
