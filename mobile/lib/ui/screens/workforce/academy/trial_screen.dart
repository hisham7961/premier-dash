/// One test in the invented company: what came of it, what was not right with what was expected and what came, and
/// what could not be tried. What was not run neither passed nor failed. While it runs, the server says no more than
/// that it does, and so does this page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/said_mark.dart' show SaidMark;
import '../parts/who.dart';
import '../people/employee_screen.dart' show LinkOrWords;
import '../workforce_page.dart';
import 'academy_words.dart';

class TrialScreen extends StatelessWidget {
  const TrialScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.trial',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      RecordSection(
        missing: academySay(Strings.of(context), 'trial.gone'),
        load: () => AcademyRepository(office.desk).trial(id),
        builder: _parts,
      ),
    ],
  );

  Widget _parts(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'trial.$key', args);
    final counts = mapOf(one['counts']);
    final (wrong, notRun, right) = (
      _those(one, 'wrong'),
      _those(one, 'not_run'),
      _those(one, 'right'),
    );
    final isOn = isUnderWay(one);
    final toEmployee = anywhere(
      context,
      '/workforce/academy/employees/${mapOf(one['employee'])['id']}',
      auth: auth,
      filters: filters,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        WhileUnderWay(isOn: isOn),
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              WhoLine(one['employee'], onTap: toEmployee),
              QuietLine(
                word('subtitle', {
                  'n': mapOf(one['version'])['number'],
                  'who': isolated(ownWords(strings, mapOrNull(one['asked_by'])) ?? ''),
                  'when': momentOf(context, one['asked_at']),
                }),
              ),
              // The advice it was begun by, and the way back to it.
              if (mapOrNull(one['advice']) case final advice?)
                LinkOrWords(
                  strings('workforce.parts.events.advised', {
                    'advice': wordOf(strings, advice['kind']) ?? '',
                  }),
                  onTap: anywhere(context, advice['to'] as String?, auth: auth, filters: filters),
                ),
              if (isOn || one['is_whole'] != true)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: markFor(strings, 'verdict', one['verdict']),
                ),
              if (isOn) ...[
                ProseText(word('runningBody')),
                QuietLine(strings('workforce.phone.academy.leave')),
              ] else if (one['is_whole'] == true)
                HoldsNow(
                  may: rowsOf(one['covers']),
                  not: rowsOf(one['skills_not_covered']),
                  verdict: one['verdict'],
                  says: [
                    ?wordOf(strings, one['why']),
                    if (listOf(one['covers']).isNotEmpty &&
                        listOf(one['skills_not_covered']).isNotEmpty)
                      word('notPassed'),
                  ],
                )
              else ...[
                ProseText(word('chosen')),
                if (wordOf(strings, one['why']) case final why?) QuietLine(why),
              ],
              if (one['holds_until'] case final Object day when !isOn)
                one['ran_out'] == true
                    ? WarnLine(word('ranOut', {'day': dayOf(context, day)}))
                    : QuietLine(word('until', {'day': dayOf(context, day)})),
              if (!isOn)
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  children: [
                    for (final (key, count, signal, icon) in const [
                      ('right', 'right', Signal.positive, Signs.check),
                      ('wrong', 'wrong', Signal.danger, Signs.close),
                      ('notRun', 'not_run', Signal.none, Signs.help),
                    ])
                      SaidMark(
                        '${word(key)}: ${countIn(counts[count])}',
                        // None of them is no state of anything.
                        countIn(counts[count]) == 0 ? Signal.none : signal,
                        icon,
                      ),
                  ],
                ),
              QuietLine(word('invented')),
              if (toEmployee != null) LinkLine(word('toEmployee'), toEmployee),
            ],
          ),
        ),
        if (!isOn && wrong.isNotEmpty)
          RowsCard(
            title: word('wrongOnes'),
            rows: [for (final answer in wrong) _Answer(answer, isOpen: true)],
          ),
        if (!isOn && notRun.isNotEmpty)
          RowsCard(
            title: word('notRunOnes'),
            note: word('notRunNote'),
            rows: [for (final answer in notRun) _Answer(answer)],
          ),
        if (!isOn && right.isNotEmpty)
          RowsCard(
            title: academyMany(strings, 'trial.rightOnes', right.length),
            rows: [for (final answer in right) _Answer(answer)],
            most: 5,
          ),
      ],
    );
  }

  static List<Json> _those(Json one, String state) => [
    for (final answer in rowsOf(one['answers']))
      if (mapOf(answer['state'])['key'] == state) answer,
  ];
}

/// One exercise of the test, with what was looked at behind it.
class _Answer extends StatelessWidget {
  const _Answer(this.one, {this.isOpen = false});

  final Json one;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'trial.$key');
    final theme = Theme.of(context).textTheme;
    final points = rowsOf(one['points']);
    final inOrder = [
      ...points.where((point) => point['right'] != true),
      ...points.where((point) => point['right'] == true),
    ];

    return Folded(
      title: written(wordOf(strings, one['title']) ?? ''),
      subtitle: QuietLine(
        together(strings, [
          namedWord(strings, one['skill']),
          wordOf(strings, one['kind']),
          wordOf(strings, one['state']),
        ]),
      ),
      open: isOpen,
      children: [
        if (wordOf(strings, one['why']) case final why?) QuietLine(why),
        if (inOrder.isEmpty) QuietLine(word('noPoints')),
        for (final point in inOrder)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    ProseText(wordOf(strings, point['what']) ?? '', style: theme.titleSmall),
                    point['right'] == true
                        ? SaidMark(word('isRight'), Signal.positive, Signs.check)
                        : SaidMark(word('isWrong'), Signal.danger, Signs.close),
                  ],
                ),
                FactRow(
                  word('expected'),
                  value: standsThere(strings, point['expected'], point['expected_said']),
                ),
                FactRow(
                  word('got'),
                  value: standsThere(strings, point['got'], point['got_said']) ?? word('nothing'),
                ),
              ],
            ),
          ),
        const SizedBox(height: 8),
        Text(word('reckoning'), style: theme.titleSmall),
        ProseText(written(wordOf(strings, one['reckoning']) ?? ''), style: theme.bodyMedium),
        const SizedBox(height: 10),
      ],
    );
  }
}
