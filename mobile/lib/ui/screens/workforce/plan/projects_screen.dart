/// The projects of an office: what is open in the order of what comes first and why, and what is over, the latest
/// first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/chief_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/said.dart' show sentenceOf;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../parts/faced_row.dart' show FacedRow;
import '../parts/foot.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'plan_words.dart';
import 'projects_way.dart';

class ProjectsScreen extends StatefulWidget {
  const ProjectsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state` (`over` or one of them), `who` and `q`, as a link named them.
  final Map<String, String> start;

  @override
  State<ProjectsScreen> createState() => _ProjectsScreenState();
}

class _ProjectsScreenState extends State<ProjectsScreen> with ToldOfOne {
  final _foot = FootActs();
  late bool _isOver = widget.start['state'] == 'over' || overStates.contains(widget.start['state']);

  /// How many there are of each state, once that is known.
  Map<String, Json> _counts = const {};
  bool _mayAsk = false;

  @override
  void letGo() {
    _counts = const {};
    _mayAsk = false;
  }

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  int _many(List<String> states) =>
      states.fold(0, (all, state) => all + (_counts[state]?['count'] as num? ?? 0).toInt());

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.projects',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      nowOf(office.desk);
      final strings = Strings.of(context);
      final chief = ChiefRepository(office.desk);
      String t(String key) => chiefSay(strings, 'list.$key');
      VoidCallback? tap(String? link) =>
          anywhere(context, link, auth: widget.auth, filters: widget.filters);
      // That nothing could be read is no nought: how many there are is said once it is known.
      String tab(String key, List<String> states) =>
          _counts.isEmpty ? t(key) : '${t(key)} (${countOf(context, _many(states))})';
      final toAsk = _mayAsk ? tap('/workforce/ask') : null;
      final states = _isOver ? overStates : openStates;

      // Nothing was ever asked for: there is nothing to choose between, and the page asks for the first one itself.
      final isFirst = _counts.isNotEmpty && _many([...openStates, ...overStates]) == 0;

      return [
        SaysItsActs(
          _foot,
          acts: [if (toAsk != null && !isFirst) PageAct.taking(t('ask'), (_) async => toAsk())],
          child: isFirst
              ? const SizedBox.shrink()
              : CenterTabs(
                  tabs: [('open', tab('open', openStates)), ('over', tab('over', overStates))],
                  value: _isOver ? 'over' : 'open',
                  onChanged: (which) => setState(() => _isOver = which == 'over'),
                ),
        ),
        CenterList(
          key: ValueKey(_isOver),
          title: '',
          search: t('find'),
          start: {
            if (states.contains(widget.start['state'])) 'state': widget.start['state']!,
            for (final name in const ['who', 'q']) name: ?office.stillFor(widget.start)[name],
          },
          filters: [
            FormAsk.choice('state', t('state'), [
              // Those there are none of as well: that there are none is an answer.
              for (final state in states)
                (
                  state,
                  switch (_counts[state]) {
                    final one? =>
                      '${saidOf(strings, one) ?? ''} (${countOf(context, one['count'])})',
                    null => strings('workforce.parts.states.project.$state'),
                  },
                  null,
                ),
            ]),
            FormAsk.choice('who', t('which'), [('me', t('mine'), null)]),
          ],
          ask: (narrowed, page) async {
            final answer = await chief.projects({
              ...narrowed,
              'state': narrowed['state'] ?? (_isOver ? 'over' : 'open'),
            }, page);
            final meta = mapOf(answer['meta']);
            if (isStillOf(office.desk)) {
              setState(() {
                _counts = {for (final one in rowsOf(meta['counts'])) '${one['state']}': one};
                _mayAsk = listOf(meta['may']).contains('ask');
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) =>
              isNarrowed || _many([...openStates, ...overStates]) > 0
              ? t('nothing')
              : '${t('none')} ${t('noneSays')}',
          firstStep: !isFirst
              ? null
              : (_) => toAsk == null ? null : Act(t('ask'), kind: ActKind.main, onPressed: toAsk),
          row: (row) => _ProjectRow(row, onTap: tap(row['to'] as String?)),
          leads: (context, rows, about) {
            // In what was looked for the order says nothing, and of what is over none comes first.
            final first = _isOver || about.filters.isNotEmpty ? null : rows.first;
            Widget lead(Cuts? grip) => Tile(
              rank: Rank.lead,
              title: t(_isOver ? 'over' : 'onTheirWay'),
              grip: grip,
              child: Builder(
                builder: (context) {
                  final drawn = ProjectsAlong(
                    _counts,
                    states: states,
                    onState: (state) => about.narrow({'state': state}),
                  );

                  final hasLeftOut = rows.any((one) => withoutOfProject(strings, one) != null);
                  final key = !hasLeftOut || _isOver
                      ? null
                      : Text(
                          strings('workforce.phone.chief.hatched'),
                          style: context.type.bodySmall,
                        );

                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      drawn,
                      if (grip != null)
                        AboveGrip(grip, child: key ?? const SizedBox(height: Space.five))
                      else
                        ?key,
                    ],
                  );
                },
              ),
            );
            final rest = [
              for (final one in rows)
                if (one != first) one,
            ];

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                WhileUnderWay(isOn: rows.any((one) => one['state'] == 'running')),
                if (first == null)
                  lead(null)
                else
                  LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => _First(first, onOpen: tap(first['to'] as String?), grip: grip),
                  ),
                about.line(
                  above: first == null ? 0 : 1,
                  isCounted: rows.length < (about.meta['total'] as num? ?? 0),
                ),
                if (rest.isNotEmpty)
                  RowPanel(
                    children: [
                      for (final one in rest) _ProjectRow(one, onTap: tap(one['to'] as String?)),
                    ],
                  ),
              ],
            );
          },
        ),
      ];
    },
  );
}

/// One project: what it is and whose, its way with its mark on it, where that is and how many of its parts are done, and
/// why it comes before the others.
class _ProjectRow extends StatelessWidget {
  const _ProjectRow(this.project, {required this.onTap});

  final Json project;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOver = overStates.contains(project['state']);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return FacedRow(
      name: isolated('${project['title'] ?? ''}'),
      who: Somebody.from(project['responsible']),
      sign: Signs.people,
      isQuiet: isOver,
      onTap: onTap,
      lines: [
        together(strings, [
          _whose(strings, project),
          ?_due(context, project),
          // An open one says it with why it stands where it does; one that is over has no such reason.
          if (isOver && const {'high', 'urgent'}.contains(project['priority']))
            amidLine(strings('workforce.parts.priority.${project['priority']}')),
        ]),
        if (_because(strings, project).take(2).toList() case final because when because.isNotEmpty)
          _inOne(strings, because),
      ],
      children: [
        if (!isOver)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.one),
            child: ProjectWay(project),
          ),
        if (isOver) StateMark(StateOf.project, project['state'], why: project['why']),
        Text.rich(
          TextSpan(
            children: [
              if (!isOver)
                TextSpan(
                  text: stateWord(strings, StateOf.project, project['state']),
                  style: context.type.labelMedium?.copyWith(color: context.shades.text),
                ),
              TextSpan(
                text:
                    '${isOver
                        ? ''
                        : strings.isArabic
                        ? '، '
                        : ', '}${_howFar(strings, project, isAlone: isOver)}',
              ),
            ],
          ),
          style: small,
        ),
        if (!isOver && sentenceOf(strings, project['why']) != null)
          ProseText(sentenceOf(strings, project['why'])!, style: small),
      ],
    );
  }
}

/// By name alone: that it is a colleague is what the round face says.
String _whose(Strings strings, Json project) => switch (Somebody.from(project['responsible'])) {
  final who? => isolated(who.name(strings)),
  null => nameOrNobody(strings, null),
};

String? _due(BuildContext context, Json project) => project['due_on'] == null
    ? null
    : amidLine(
        chiefSay(Strings.of(context), 'list.due', {
          'day': isolated(formatsOf(context).dayInList(project['due_on'] as String?)),
        }),
      );

String _howFar(Strings strings, Json project, {bool isAlone = false}) => together(strings, [
  isAlone ? stepsOfProject(strings, project) : amidLine(stepsOfProject(strings, project)),
  if (withoutOfProject(strings, project) case final without?) amidLine(without),
]);

/// Why it stands where it does. That its priority is the usual one is no reason worth a line, and that it waits for
/// somebody is where its mark stands.
List<String> _because(Strings strings, Json project) => [
  for (final one in rowsOf(mapOf(project['comes_first'])['because']))
    if (one['key'] != 'waits_for_a_person' &&
        (one['key'] != 'pressed' || const {'high', 'urgent'}.contains(project['priority'])))
      ?saidOf(strings, one),
];

String _inOne(Strings strings, List<String> said) =>
    together(strings, [for (final (at, one) in said.indexed) at == 0 ? one : amidLine(one)]);

/// The one that comes first, in the hue of where it stands: what it waits for, how far it is, why it is here, and the
/// way into it.
class _First extends StatelessWidget {
  const _First(this.project, {required this.onOpen, this.grip});

  final Json project;
  final VoidCallback? onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hueOfProject(hues, project['state']),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => chiefSay(strings, 'list.$key');
        final title = Headline(t('first'));
        final who = Somebody.from(project['responsible']);
        final waits =
            sentenceOf(strings, project['why']) ??
            strings.or('workforce.chief.project.waits.${project['state']}', '');
        final because = _because(strings, project);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                if (who != null) WhoFace(who, size: 44),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      NameText(
                        isolated('${project['title'] ?? ''}'),
                        style: context.type.titleLarge,
                      ),
                      Text(
                        together(strings, [_whose(strings, project), ?_due(context, project)]),
                        style: context.type.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
            ProjectWay(project, isOnBlock: true),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  together(strings, [
                    stateWord(strings, StateOf.project, project['state']),
                    _howFar(strings, project),
                  ]),
                  style: context.type.titleSmall,
                ),
                if (waits.isNotEmpty) ProseText(waits, style: context.type.bodyMedium),
                if (because.isNotEmpty)
                  ProseText(
                    '${t('because')} ${_inOne(strings, because)}',
                    style: context.type.bodyMedium,
                  ),
              ],
            ),
            if (onOpen != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(t('openIt'), kind: ActKind.main, onPressed: onOpen),
              ),
          ],
        );
      },
    ),
  );
}
