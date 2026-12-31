/// Where one project stands, as the piece that leads its page: its state in the largest words, how far it has come on
/// its way, what it waits for, and what was decided. It is on lime where the next word is the reader's, and otherwise
/// in the hue of where it stands.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../closed_office.dart' show listOfActs;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import 'plan_words.dart';
import 'projects_way.dart';

class WhereItStands extends StatelessWidget {
  const WhereItStands(
    this.project, {
    super.key,
    required this.isTheirs,
    required this.tap,
    this.grip,
  });

  final Json project;

  /// The reader has the word it waits for.
  final bool isTheirs;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: isTheirs ? Rank.signal : Rank.usual,
    block: isTheirs ? null : (hues) => hueOfProject(hues, project['state']),
    title: chiefSay(Strings.of(context), 'project.stands'),
    grip: grip,
    child: Builder(builder: _stands),
  );

  Widget _stands(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'project.$key', args);
    final may = listOfActs(project);
    final state = project['state'];
    final lies = mapOrNull(project['lies_with']);
    // Whoever may give the word has the button for it, and is not told that somebody else is waited for.
    final waits = lies != null
        ? t(lies['kind'] == 'approval' ? 'liesApproval' : 'liesBoard')
        : (state == 'proposed' && may.contains('accept')) ||
              (state == 'planning' && may.contains('change'))
        ? null
        : strings.or('workforce.chief.project.waits.$state', '');
    // What a yes to the plan may cost is read where the yes is given.
    final cost = may.contains('accept') || may.contains('ask_for_yes')
        ? saidOf(strings, mapOf(project['proposed'])['cost'])
        : null;
    final body = context.type.bodyMedium;
    final since = SinceWhen(since: project['state_at']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        NameText(isolated('${project['title'] ?? ''}'), style: context.type.titleMedium),
        Row(
          spacing: Space.two,
          children: [
            ExcludeSemantics(child: UprightIcon(stateLook(StateOf.project, state).$2, size: 28)),
            Expanded(
              child: Text(
                stateWord(strings, StateOf.project, state),
                style: FigureSize.high.words(context),
              ),
            ),
          ],
        ),
        if (openStates.contains(state)) ProjectWay(project, isOnBlock: true),
        Text(
          together(strings, [
            stepsOfProject(strings, project),
            if (withoutOfProject(strings, project) case final without?) amidLine(without),
          ]),
          style: context.type.titleSmall,
        ),
        if (sentenceOf(strings, project['why']) case final why?) ProseText(why, style: body),
        if (waits != null && waits.isNotEmpty) ProseText(waits, style: body),
        if (tap(lies?['to'] as String?) case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(
              t(lies!['kind'] == 'approval' ? 'toApproval' : 'toBoard'),
              onPressed: open,
            ),
          ),
        if (project['note'] case final String note when note.isNotEmpty)
          ProseText(isolated(note), style: body),
        if (cost != null) _Said(chiefSay(strings, 'terms.cost'), cost),
        for (final key in const ['verdict', 'outcome'])
          if (mapOrNull(project[key]) case final said?)
            _Said(
              t(key),
              saidOf(strings, said) ?? '',
              note: said['note'] as String?,
              by: t('by', {
                'name': nameOrNobody(strings, said['by']),
                'when': momentOf(context, said['at']),
              }),
            ),
        if (grip case final cut?) AboveGrip(cut, child: since) else since,
      ],
    );
  }
}

/// What was said at the end, with who said it: its name small over the words themselves.
class _Said extends StatelessWidget {
  const _Said(this.name, this.words, {this.note, this.by});

  final String name;
  final String words;
  final String? note;
  final String? by;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 2,
    children: [
      Text(name, style: context.type.bodySmall),
      ProseText(words, style: context.type.titleSmall),
      if (note case final said? when said.isNotEmpty)
        ProseText(isolated(said), style: context.type.bodyMedium),
      if (by case final said?) Text(said, style: context.type.bodySmall),
    ],
  );
}
