/// What an employee may do: how far by itself, with which skills, and what each piece of its work may take.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show MoneyText, isolated;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart' show levelTold;
import '../parts/states.dart';
import 'employee_parts.dart' show LinkTap;
import 'staff_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    peopleSay(strings, 'employee.$key', args);

/// Its skills on one ground, each the way to its own page. That they are ready is said once for all of them, and one that
/// is not says so itself.
class SkillsPiece extends StatelessWidget {
  const SkillsPiece(this.skills, {super.key, required this.tap, this.grip});

  final List<Json> skills;
  final LinkTap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.teal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final head = Row(
          spacing: Space.three,
          children: [
            Expanded(child: Headline(_t(strings, 'skills'))),
            if (skills.isNotEmpty) Text('${skills.length}', style: FigureSize.head.style(context)),
          ],
        );
        final isAll = skills.every((one) => one['ready'] == true);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (skills.isEmpty || isAll)
              Text(
                _t(strings, skills.isEmpty ? 'noSkills' : 'allReady'),
                style: context.type.bodyMedium,
              ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.one,
              children: [
                for (final skill in skills)
                  Act(
                    [
                      isolated(
                        inLanguage(strings, skill['name'], skill['name_ar']) ?? '${skill['key']}',
                      ),
                      if (skill['ready'] != true) stateWord(strings, StateOf.skill, 'missing'),
                    ].join(strings.isArabic ? '، ' : ', '),
                    sign: skill['ready'] == true ? null : Signs.alert,
                    onPressed: tap('/workforce/skills/${skill['key']}'),
                  ),
              ],
            ),
          ],
        );
      },
    ),
  );
}

/// What a version lets it do. Every word of it is written and approved in the Studio.
class TermsPanel extends StatelessWidget {
  const TermsPanel(this.version, {super.key, required this.title, this.isLed = false});

  final Json version;
  final String title;

  /// How far it may go stands over this already.
  final bool isLed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final terms = mapOf(version['terms']);
    final limits = mapOf(terms['limits']);
    final budget = mapOf(terms['budget']);
    final trial = mapOf(version['trial']);
    final missing = [
      for (final line in rowsOf(version['missing'])) ?inLanguage(strings, line['en'], line['ar']),
    ];
    List<String> told(Object? lines) => [
      for (final line in rowsOf(lines)) ?inLanguage(strings, line['en'], line['ar']),
    ];
    final spans = [
      for (final span in const ['run', 'day', 'month'])
        if (budget[span] != null) span,
    ];

    return RowPanel(
      title: title,
      about: together(strings, [
        strings('workforce.parts.result.version', {'n': countOf(context, version['number'])}),
        if (const {'draft', 'testing', 'in_review', 'approved'}.contains(version['state']))
          stateWord(strings, StateOf.deployment, version['state']),
      ]),
      children: [
        if (missing.isNotEmpty)
          StateLine([
            Caution(
              title: _t(strings, 'missing'),
              body: missing.map((line) => '• $line').join('\n'),
              news: News.watch,
            ),
          ], inFull: true),
        if (!isLed) Text(levelTold(strings, terms['level']), style: context.type.bodyMedium),
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Pairs([
            (
              _t(strings, 'trial.title'),
              _t(
                strings,
                'trial.${switch (trial['passed']) {
                  true => 'passed',
                  false => 'failed',
                  _ => 'none',
                }}',
              ),
            ),
            (_t(strings, 'atOnce'), countOf(context, limits['at_once'])),
            for (final span in spans)
              (
                _t(strings, 'budget.$span'),
                MoneyText(budget[span], currency: budget['currency'] as String?),
              ),
            // No budget named is no money at all, and not one without an end.
            if (spans.isEmpty) (_t(strings, 'budget.title'), _t(strings, 'budget.none')),
          ]),
        ),
        for (final (name, lines) in [
          ('duties', told(terms['duties'])),
          ('goals', told(terms['goals'])),
        ])
          if (lines.isNotEmpty)
            FoldRow(
              name: _t(strings, name),
              figureText: '${lines.length}',
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  for (final line in lines) Text(isolated(line), style: context.type.bodyMedium),
                ],
              ),
            ),
      ],
    );
  }
}
