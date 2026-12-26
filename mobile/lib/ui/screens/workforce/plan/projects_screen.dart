/// The projects of an office: what is open in the order of what comes first and why, and what is over, the latest
/// first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/chief_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../parts/work.dart' show priorityChip;
import '../workforce_page.dart';
import 'plan_words.dart';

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

class _ProjectsScreenState extends State<ProjectsScreen> {
  final _foot = FootActs();
  late bool _isOver = widget.start['state'] == 'over' || overStates.contains(widget.start['state']);

  /// How many there are of each state, once that is known.
  Map<String, Json> _counts = const {};
  bool _mayAsk = false;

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
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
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

      return [
        SaysItsActs(
          _foot,
          acts: [if (toAsk != null) PageAct.taking(t('ask'), (_) async => toAsk())],
          child: CenterTabs(
            tabs: [('open', tab('open', openStates)), ('over', tab('over', overStates))],
            value: _isOver ? 'over' : 'open',
            onChanged: (which) => setState(() => _isOver = which == 'over'),
          ),
        ),
        CenterList(
          key: ValueKey(_isOver),
          title: t('title'),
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
            if (mounted) {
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
          head: (rows, _) => WhileUnderWay(isOn: rows.any((one) => one['state'] == 'running')),
          row: (row) => _ProjectRow(row, onTap: tap(row['to'] as String?)),
        ),
      ];
    },
  );
}

/// One project in a line: what it is, where it stands and why, how many of its parts are done, who answers for it,
/// and why it comes before the others.
class _ProjectRow extends StatelessWidget {
  const _ProjectRow(this.project, {required this.onTap});

  final Json project;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'list.$key', args);
    final steps = mapOrNull(project['steps']);
    final without = (steps?['without'] as num? ?? 0).toInt();
    final isPressed = const {'high', 'urgent'}.contains(project['priority']);
    // The two that weigh most. That its priority is the usual one is no reason worth a line.
    final because = [
      for (final one in rowsOf(mapOf(project['comes_first'])['because']))
        if (one['key'] != 'pressed' || isPressed) ?saidOf(strings, one),
    ].take(2).toList();

    return RowTile(
      title: isolated('${project['title'] ?? ''}'),
      onTap: onTap,
      quiet: overStates.contains(project['state']),
      chips: [
        StateMark(StateOf.project, project['state'], why: project['why']),
        ?priorityChip(strings, project['priority']),
      ],
      lines: [
        nameOrNobody(strings, project['responsible']),
        if (project['due_on'] != null) t('due', {'day': dayOf(context, project['due_on'])}),
        if (without > 0) strings.plural('workforce.chief.list.without', without),
        if (because.isNotEmpty) '${t('because')} ${together(strings, because)}',
      ],
      children: [
        if (steps == null)
          QuietLine(t('noPlan'))
        else
          StepsDone(done: (steps['done'] as num?)?.toInt(), known: (steps['all'] as num?)?.toInt()),
      ],
    );
  }
}
