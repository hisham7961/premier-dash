/// What the pages of the skills tell of one: from what it takes to what it gives, on which terms, and in which versions
/// somebody looked at it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../academy/academy_words.dart' show Quiet;
import '../parts/moments.dart';
import '../studio/step_asks.dart' show listed, ownWords, saysOf;
import 'skill_drawings.dart';

/// A sentence of `workforce.skills`.
String skillSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.skills.$key', args);

/// What it takes, running into it, and what comes of it: its figures and tables, and what it leaves behind.
class SkillWay extends StatelessWidget {
  const SkillWay(this.skill, {super.key});

  final Json skill;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => skillSay(strings, 'terms.$key');
    final gives = mapOf(skill['gives']);
    final (figures, tables) = (gives['figures'], gives['tables']);
    // Null is what the data has, whatever that is. An empty list is none of them.
    List<String> given(Object? all, String any) =>
        all == null ? [word('any.$any')] : [for (final one in rowsOf(all)) ?ownWords(strings, one)];

    return TakesAndGives(
      takesName: word('takes'),
      givesName: word('gives'),
      takes: [
        for (final one in rowsOf(skill['takes']))
          (
            // The thread is whole for what is always there; the word says it to whoever reads.
            name: one['required'] == true
                ? skillSay(strings, 'terms.always', {'what': ownWords(strings, one)})
                : ownWords(strings, one) ?? '',
            always: one['required'] == true,
          ),
      ],
      gives: [
        if (figures == null && tables == null)
          word('any.both')
        else ...[
          ...given(figures, 'figures'),
          ...given(tables, 'tables'),
        ],
        if (skill['effect'] != 'none') skillSay(strings, 'leaves.${skill['effect']}'),
      ],
    );
  }
}

/// On which terms it works: what it reads and costs, who looks at the result, which rights it asks for.
class SkillTerms extends StatelessWidget {
  const SkillTerms(this.skill, {super.key});

  final Json skill;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => skillSay(strings, 'terms.$key');
    final rights = listed(context, skill['rights']);
    final more = listed(context, skill['more_with']);
    final needs = [for (final one in rowsOf(skill['needs'])) ?saysOf(strings, one['said'])]
        .join(strings.isArabic ? '، ' : ', ');
    final (worksFor, suits) = (
      listed(context, skill['works_for']),
      listed(context, skill['suits']),
    );

    return Pairs([
      for (final (what, key) in const [
        ('data', 'data'),
        ('reach', 'reach'),
        ('costs', 'cost'),
        ('looks', 'review'),
      ])
        (word(what), skillSay(strings, '$what.${skill[key]}')),
      if (skill['effect'] == 'none') (word('leaves'), skillSay(strings, 'leaves.none')),
      (word('rights'), rights.isEmpty ? word('noRight') : rights),
      if (more.isNotEmpty) (word('more'), more),
      if (needs.isNotEmpty) (word('needs'), needs),
      if (worksFor.isNotEmpty) (word('worksFor'), worksFor),
      if (suits.isNotEmpty) (word('suits'), suits),
    ]);
  }
}

/// Whether it holds to its contract, what was tested, and each version that somebody looked at.
class SkillVersions extends StatelessWidget {
  const SkillVersions(this.skill, {super.key});

  /// `GET center/skills/{key}`.
  final Json skill;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        skillSay(strings, 'versions.$key', args);
    final check = mapOf(skill['check']);
    final versions = rowsOf(skill['versions']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (check['passed'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: NewsMark(word('passed'), news: News.good),
          )
        else ...[
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: NewsMark(word('found'), news: News.critical),
          ),
          for (final one in rowsOf(check['found']))
            ProseText(saysOf(strings, one) ?? '', style: context.type.titleSmall),
        ],
        Quiet(
          word('tested', {
            'tests': [for (final one in listOf(skill['tests'])) word('tests.$one')]
                .join(strings.isArabic ? '، ' : ', '),
          }),
        ),
        if (versions.isEmpty)
          Quiet(word('none'))
        else
          TimeLine([for (final one in versions) _version(context, strings, one)]),
      ],
    );
  }

  static String? _lines(List<String> said) => said.isEmpty ? null : said.join('\n');

  Happening _version(BuildContext context, Strings strings, Json one) {
    String word(String key, [Map<String, Object?>? args]) =>
        skillSay(strings, 'versions.$key', args);
    Map<String, Object?> at(String key) => {'when': momentOf(context, one[key])};
    final off = one['off_because'];
    final looked = one['reviewed_at'] != null
        ? one['reviewed_by'] == null
              ? word('reviewedAt', at('reviewed_at'))
              : word('reviewedBy', {'who': isolated('${one['reviewed_by']}'), ...at('reviewed_at')})
        : one['checked_at'] != null
        ? word(skill['needs_a_review'] == true ? 'checkedOnly' : 'checked', at('checked_at'))
        : null;
    final said = '${off ?? one['note'] ?? ''}';

    return Happening(
      word('version', {'n': one['version']}),
      word(one['on'] == true ? 'on' : 'notOn'),
      about: _lines([
        ?looked,
        if (off != null) word('offBecause'),
        if (said.isNotEmpty) strings.isArabic ? '«${isolated(said)}»' : '“${isolated(said)}”',
      ]),
      isNotYet: one['on'] != true,
      saysSo: true,
    );
  }
}
