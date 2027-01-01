/// One project of the Chief of Staff: where it stands and what its reader may do, what it still has to know, the
/// joined result, the parts with who has each and what waits for what, and how the plan came to be. How far a part
/// is, is told by its piece of work alone. It asks again only while the project is under way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/chief_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../cost/cost_parts.dart' show CostOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart' show doneOrReadAgain;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../people/employee_screen.dart' show LinkOrWords;
import '../quality/quality_words.dart' show saidIn;
import '../quality/result_whole.dart';
import '../talk/message_parts.dart' show MessagesAbout;
import '../work/work_words.dart' show ResultRow, workSay;
import '../workforce_page.dart';
import 'plan_parts.dart';
import 'plan_words.dart';
import 'project_acts.dart';
import 'project_lead.dart';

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
    hasSides: true,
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
              child: _whole(
                context,
                office,
                chief,
                project,
                mapOrNull(told['result']),
                // What came of it can still be put otherwise once it is told, but nothing waits for that.
                isTheirs:
                    letsProjectGoOn.contains(acts.firstOrNull?.$1) &&
                    !(acts.first.$1 == 'outcome' && project['outcome'] != null),
              ),
            );
          },
        ),
      ];
    },
  );

  Widget _whole(
    BuildContext context,
    OfficeSubject office,
    ChiefRepository chief,
    Json project,
    Json? result, {
    required bool isTheirs,
  }) {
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

    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    Widget lead([Cuts? grip]) =>
        WhereItStands(project, isTheirs: isTheirs && question == null, tap: tap, grip: grip);
    // What the lead waits for or is made of grips into it: the question, or who does what.
    final Widget Function([Cuts? grip])? second = question != null
        ? ([grip]) => QuestionHere(
            key: ValueKey('${question['key']}-${question['step']}-${question['field']}'),
            question,
            send: mayChange ? settle : null,
            grip: grip,
          )
        : made == null && plan != null
        ? ([grip]) => PlanSteps(plan, title: t('graph'), tap: tap, grip: grip)
        : null;
    final trail = rowsOf(project['trail']);
    final plans = rowsOf(project['plans']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WhileUnderWay(isOn: project['state'] == 'running'),
        Sides([
          if (second != null && !isWide && Gripping.isFor(context))
            Gripping(above: lead, below: second)
          else ...[
            lead(),
            if (second != null) second(),
          ],
          if (made != null) _result(context, made, result),
          if (rowsOf(project['led_to']) case final led when led.isNotEmpty) _led(context, led),
          if (isToRead && plan == null)
            PlanShown(proposed, tap: tap, title: t('first'), settle: mayChange ? settle : null),
          if (isToRead && plan != null)
            RowPanel(
              children: [
                FoldRow(
                  name: t('another'),
                  about: t('anotherSays', {'n': plan['number']}),
                  within: (_) => PlanShown(proposed, tap: tap, settle: mayChange ? settle : null),
                ),
              ],
            ),
          if (plan != null && (made != null || question != null))
            PlanSteps(plan, title: t('graph'), tap: tap, result: made?['to'] as String?),
          Aside(_about(context, project)),
          if (plans.isNotEmpty || trail.isNotEmpty)
            Aside(
              RowPanel(
                children: [
                  if (plans.isNotEmpty)
                    FoldRow(
                      name: t('versions'),
                      about: together(strings, [
                        t('version', {'n': plans.first['number']}),
                        amidLine(stateWord(strings, StateOf.plan, plans.first['state'])),
                      ]),
                      isAboutKept: false,
                      within: (_) => _versions(context, plans),
                    ),
                  if (trail.isNotEmpty)
                    FoldRow(
                      name: t('trail'),
                      within: (_) => EventLine(trail, most: 6, tap: tap),
                    ),
                ],
              ),
            ),
          MessagesAbout(
            {'kind': 'project', 'id': widget.project, 'name': project['title']},
            office: office,
            auth: widget.auth,
            filters: widget.filters,
          ),
          CostOf(
            'project',
            widget.project,
            office: office,
            auth: widget.auth,
            filters: widget.filters,
          ),
        ]),
      ],
    );
  }

  /// The joined result: what it answers in sight, and what that rests on in its place, one press away.
  Widget _result(BuildContext context, Json made, Json? result) {
    final strings = Strings.of(context);
    String t(String key) => chiefSay(strings, 'project.$key');
    VoidCallback? tap(String? link) => _tap(context, link);
    if (made['is_closed_to_you'] == true) {
      return Tile(title: t('result'), child: ProseText(t('closed')));
    }
    final answer = rowsOf(result?['answer']);

    return RowPanel(
      title: t('result'),
      children: [
        ResultRow(
          answer.isEmpty ? made : {...made, 'first_line': null},
          tap: tap,
          isOwn: true,
          isWithin: true,
        ),
        for (final one in answer)
          if (inLanguage(strings, one['text'], one['text_ar']) case final said?)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: ProseText(said, style: context.type.bodyMedium),
            ),
        if (result != null)
          FoldRow(
            name: strings('workforce.phone.chief.restsOn'),
            about: strings('workforce.phone.chief.restsOnSays'),
            isAboutKept: false,
            within: (_) => ResultInWhole({...result, 'answer': const <Json>[]}, tap: tap),
          ),
      ],
    );
  }

  /// What it led to: the work, the approval or the decision that came of it.
  Widget _led(BuildContext context, List<Json> led) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);

    return RowPanel(
      title: t('led'),
      children: [
        for (final one in led)
          EntryRow(
            name: t(
              switch (one['kind']) {
                'order' => 'led_order',
                'approval' => 'led_approval',
                _ => 'led_board',
              },
              {'n': one['id']},
            ),
            goesOn: true,
            onTap: _tap(context, one['to'] as String?),
          ),
      ],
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

    final request = own(project['request']);

    return Tile(
      title: t('about'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (request != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(t(isTheirs ? 'request' : 'requestOf'), style: context.type.bodySmall),
                  ProseText(request, style: context.type.titleMedium),
                ],
              ),
            Pairs([
              for (final (label, value) in <(String, String?)>[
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
                if (value != null && value.isNotEmpty) (label, value),
              // The hour or the event it began by, and the way there.
              if (mapOrNull(project['came_from']) case final from?)
                (
                  t('from'),
                  LinkOrWords(
                    saidIn(strings, from['names']) ?? t('fromHeard'),
                    onTap: _tap(context, from['to'] as String?),
                  ),
                ),
            ]),
            // Where a plan has parts, the one who follows it stands at the end of them.
            if (rowsOf(latestPlan(project)['steps']).isEmpty && project['chief'] != null)
              WhoLine(
                project['chief'],
                size: 36,
                onTap: _tap(context, Somebody.from(project['chief'])?.to),
              ),
          ],
        ),
      ),
    );
  }

  /// The versions of the plan, the latest first: who made each and why, and who said yes.
  Widget _versions(BuildContext context, List<Json> plans) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);

    return FirstFew(
      count: plans.length,
      most: 4,
      builder: (context, shown, more) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in plans.take(shown))
            EntryRow(
              name: t('version', {'n': one['number']}),
              about: [
                if (one['because'] case final String why when why.isNotEmpty)
                  t('because', {'why': isolated(why)}),
                if (one['accepted_as'] != null)
                  t('acceptedBy.${one['accepted_as']}', {
                    'name': nameOrNobody(strings, one['accepted_by']),
                  })
                else if (Somebody.from(one['by']) case final who?)
                  t('planned', {'name': isolated(who.name(strings))}),
              ].join('\n'),
              beneath: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  StateMark(StateOf.plan, one['state']),
                  SinceWhen(on: one['accepted_at'] ?? one['at']),
                ],
              ),
              goesOn: true,
              onTap: () => openPage<void>(
                context,
                PlanVersionScreen(
                  widget.project,
                  idOf(one['number']),
                  auth: widget.auth,
                  filters: widget.filters,
                ),
              ),
            ),
          ...more,
        ],
      ),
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
          lead: (grip) => _HowItEnded(plan, grip: grip),
          tap: (link) => anywhere(context, link, auth: auth, filters: filters),
        ),
      ),
    ],
  );
}

/// How one version of a plan ended: its state as the largest word, who said so and when, and why it was made.
class _HowItEnded extends StatelessWidget {
  const _HowItEnded(this.plan, {this.grip});

  final Json plan;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: switch (plan['state']) {
      'accepted' => (hues) => hues.teal,
      'refused' => (hues) => hues.coral,
      'proposed' || 'asks' => (hues) => hues.sky,
      _ => null,
    },
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key, Map<String, Object?> args) => chiefSay(strings, 'project.$key', args);
        final said = plan['accepted_as'];
        final by = Somebody.from(plan['by']);
        final quiet = context.type.bodyMedium?.copyWith(color: context.shades.text2);
        final why = plan['because'] as String?;
        final last = by == null
            ? const SizedBox.shrink()
            : Text(t('planned', {'name': isolated(by.name(strings))}), style: quiet);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(
              stateWord(strings, StateOf.plan, plan['state']),
              style: FigureSize.high.words(context),
            ),
            Text(
              together(strings, [
                if (said != null)
                  t('acceptedBy.$said', {'name': nameOrNobody(strings, plan['accepted_by'])}),
                momentOf(context, plan['accepted_at'] ?? plan['at']),
              ]),
              style: quiet,
            ),
            if (why != null && why.isNotEmpty)
              ProseText(t('because', {'why': isolated(why)}), style: context.type.bodyLarge),
            if (grip case final cut?) AboveGrip(cut, child: last) else last,
          ],
        );
      },
    ),
  );
}
