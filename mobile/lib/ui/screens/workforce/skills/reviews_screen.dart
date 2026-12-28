/// The skills that are not on: what waits for whoever governs to read it, and what was turned off. One is put on
/// only after it was opened here, in the version that was read.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/states.dart';
import '../studio/step_asks.dart' show ownWords, saysOf;
import '../closed_office.dart' show listOfActs;
import '../workforce_page.dart';
import 'skill_acts.dart';
import 'skill_parts.dart';
import 'skill_words.dart';

class SkillReviewsScreen extends StatefulWidget {
  const SkillReviewsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SkillReviewsScreen> createState() => _SkillReviewsScreenState();
}

class _SkillReviewsScreenState extends State<SkillReviewsScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.skillReviews',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final library = SkillsRepository(subject.desk);

      return [
        QuietLine(skillSay(Strings.of(context), 'review.subtitle')),
        AsyncSection<List<Json>>(
          load: library.toReview,
          rows: 6,
          panel: true,
          builder: (context, skills) => _Reviews(skills, library: library, foot: _foot),
        ),
      ];
    },
  );
}

class _Reviews extends StatefulWidget {
  const _Reviews(this.skills, {required this.library, required this.foot});

  final List<Json> skills;
  final SkillsRepository library;
  final FootActs foot;

  @override
  State<_Reviews> createState() => _ReviewsState();
}

class _ReviewsState extends State<_Reviews> {
  /// What was read and ticked, by its key and version: another version that came meanwhile was not read.
  final _read = <String, Json>{};

  static String _called(Json skill) => '${skill['key']}@${skill['version']}';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => skillSay(strings, 'review.$key');
    final ticked = [for (final one in widget.skills) ?_read[_called(one)]];
    Widget card(String title, bool Function(String state) takes, {String? empty}) => RowsCard(
      title: title,
      empty: empty,
      rows: [
        for (final one in widget.skills)
          if (takes(standingOf(one)))
            _ToReview(
              one,
              key: ValueKey(_called(one)),
              library: widget.library,
              isTicked: _read.containsKey(_called(one)),
              onTicked: (read) => setState(
                () => read == null ? _read.remove(_called(one)) : _read[_called(one)] = read,
              ),
            ),
      ],
    );
    final hasOff = widget.skills.any((one) => standingOf(one) == 'off');

    return SaysItsActs(
      widget.foot,
      acts: [if (ticked.isNotEmpty) putOnAct(strings, widget.library, ticked)],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          card(word('waiting'), (state) => state != 'off', empty: word('none')),
          if (hasOff) card(word('off'), (state) => state == 'off'),
          if (ticked.isNotEmpty)
            QuietLine(strings.plural('workforce.skills.review.chosen', ticked.length)),
        ],
      ),
    );
  }
}

class _ToReview extends StatefulWidget {
  const _ToReview(
    this.skill, {
    super.key,
    required this.library,
    required this.isTicked,
    required this.onTicked,
  });

  final Json skill;
  final SkillsRepository library;
  final bool isTicked;

  /// Told the skill as it was read, or null where the tick was taken away.
  final ValueChanged<Json?> onTicked;

  @override
  State<_ToReview> createState() => _ToReviewState();
}

class _ToReviewState extends State<_ToReview> {
  var _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final skill = widget.skill;
    String word(String key) => skillSay(strings, 'review.$key');

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          Text(ownWords(strings, skill) ?? '', style: Theme.of(context).textTheme.titleMedium),
          ProseText(ownWords(strings, skill, 'purpose') ?? ''),
          StateMark(
            StateOf.skill,
            standingOf(skill),
            why: skill['why'] == 'waits_for_review' ? null : saysOf(strings, skill['said']),
          ),
          Semantics(
            expanded: _isOpen,
            label: '${word(_isOpen ? 'close' : 'read')}: ${ownWords(strings, skill)}',
            excludeSemantics: true,
            button: true,
            onTap: () => setState(() => _isOpen = !_isOpen),
            child: LinkLine(
              word(_isOpen ? 'close' : 'read'),
              () => setState(() => _isOpen = !_isOpen),
            ),
          ),
          if (_isOpen)
            AsyncSection<Json>(
              load: () => widget.library.inTheLibrary('${skill['key']}'),
              rows: 4,
              builder: (context, known) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 12,
                children: [
                  SkillTerms(known),
                  SkillVersions(known),
                  // What was read is what is ticked. Another version that came meanwhile is told by the list.
                  if (known['version'] == skill['version'] && !listOfActs(known).contains('review'))
                    QuietLine(word('notYours'))
                  else if (known['version'] == skill['version'] &&
                      mapOf(known['check'])['passed'] == true)
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      controlAffinity: ListTileControlAffinity.leading,
                      title: Text(word('tick')),
                      value: widget.isTicked,
                      onChanged: (isRead) => widget.onTicked(isRead == true ? known : null),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
