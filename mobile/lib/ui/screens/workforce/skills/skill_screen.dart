/// One skill: whether it can be used here, what it does and needs, who has it, what became of its last uses, and
/// how its versions were looked at.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';
import '../studio/step_asks.dart' show ownWords, saysOf;
import '../studio/studio_parts.dart' show WhoRow, linesCard, wayTo;
import '../workforce_page.dart';
import 'skill_acts.dart';
import 'skill_parts.dart';
import '../memory/memory_words.dart' show anywhere;

class SkillScreen extends StatefulWidget {
  const SkillScreen({super.key, required this.auth, required this.filters, required this.skill});

  final AuthController auth;
  final FiltersController filters;

  /// Its key in the library.
  final String skill;

  @override
  State<SkillScreen> createState() => _SkillScreenState();
}

class _SkillScreenState extends State<SkillScreen> {
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _to(BuildContext context, String link) =>
      wayTo(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.skill',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final strings = Strings.of(context);
      final library = SkillsRepository(subject.desk);
      final office = subject.desk.office!;

      return [
        RecordSection(
          missing: skillSay(strings, 'page.notThere'),
          load: () async {
            final skill = await library.skill(widget.skill);
            final name = ownWords(strings, skill);
            if (mounted && name != _name) setState(() => _name = name);

            return skill;
          },
          builder: (context, skill) => _here(context, strings, skill, office),
        ),
        // The same for every office. Without it the page still says how the skill stands here.
        RecordSection(
          load: () => library.inTheLibrary(widget.skill),
          missing: skillSay(strings, 'page.notThere'),
          builder: (context, known) {
            final may = listOfActs(known);

            return SaysItsActs(
              _foot,
              acts: [
                if (may.contains('review') &&
                    known['on'] != true &&
                    mapOf(known['check'])['passed'] == true)
                  putOnAct(strings, library, [known]),
                // One that is off already is not turned off. What waits can be: it then waits for nobody.
                if (may.contains('turn_off') && known['why'] != 'skill_is_off')
                  turnOffAct(strings, library, known),
              ],
              child: linesCard(skillSay(strings, 'versions.title'), [
                SkillVersions(known),
              ], subtitle: skillSay(strings, 'versions.note')),
            );
          },
        ),
      ];
    },
  );

  Widget _here(BuildContext context, Strings strings, Json skill, int office) {
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, key, args);
    final uses = mapOf(skill['uses']);
    final (count, of) = ((uses['count'] as num? ?? 0).toInt(), uses['of']);
    final days = {'days': uses['days']};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (ownWords(strings, skill, 'purpose') case final purpose?) ProseText(purpose),
        linesCard(word('here.title'), [
          SkillStands(
            skill,
            tap: (key) => _to(context, '/workforce/skills/$key?office=$office'),
            open: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
          ),
        ]),
        linesCard(word('terms.title'), [SkillTerms(skill)], subtitle: word('terms.note')),
        RowsCard(
          title: word('holders.title'),
          note: word('holders.how'),
          empty: word('holders.none'),
          rows: [
            for (final one in rowsOf(skill['holders']))
              WhoRow(
                {...one, 'id': one['deployment'], 'being': 'ai'},
                onTap: _to(context, '/workforce/employees/${one['deployment']}?office=$office'),
                beneath: one['is_older'] == true
                    ? ProseText(
                        word('holders.older', {'n': one['version'], 'now': skill['version']}),
                        style: TextStyle(color: PremierColors.of(context).warning),
                      )
                    : null,
              ),
          ],
        ),
        RowsCard(
          title: word('uses.title'),
          note: count == 0 ? null : strings.plural('workforce.skills.uses.count.$of', count, days),
          empty: word('uses.none.$of', days),
          most: 8,
          rows: [for (final one in rowsOf(uses['recent'])) _use(context, strings, one)],
        ),
      ],
    );
  }

  Widget _use(BuildContext context, Strings strings, Json one) {
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'uses.$key', args);
    final took = one['took_ms'] as num?;

    return RowTile(
      title: momentOf(context, one['used_at']),
      lines: [
        '${word('who')}: ${isolated(ownWords(strings, one['employee']) ?? word('byThemselves'))}',
        '${word('took')}: ${took == null ? word('notKnown') : word('seconds', {'n': (took / 1000).toStringAsFixed(took < 10000 ? 1 : 0)})}',
      ],
      children: [
        StateMark(StateOf.use, one['state']),
        if (saysOf(strings, one['said']) case final why?) QuietLine(why),
      ],
    );
  }
}
