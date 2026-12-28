/// What a skill does and needs, how it stands in an office, and what was found out about its versions.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';
import '../studio/step_asks.dart' show listed, ownWords, saysOf;
import '../studio/studio_parts.dart' show MarkedLine, factOr;
import 'skill_words.dart';
import '../parts/ways_out.dart';

/// A sentence of `workforce.skills`.
String skillSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.skills.$key', args);

/// How a skill stands here for this reader, what is missing, and what does part of it meanwhile.
class SkillStands extends StatelessWidget {
  const SkillStands(this.skill, {super.key, required this.tap, required this.open});

  final Json skill;

  /// The way to another skill by its key.
  final VoidCallback? Function(String key) tap;

  /// The way to where something that is missing is given.
  final VoidCallback? Function(String? link) open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'here.$key', args);
    final state = standingOf(skill);
    final heading = Theme.of(context).textTheme.titleSmall;
    final missing = rowsOf(skill['missing']);
    final instead = rowsOf(skill['use_instead']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        StateMark(StateOf.skill, state),
        if (state == 'ready')
          ProseText(word('ready'))
        else ...[
          if (saysOf(strings, skill['said']) case final why? when missing.isEmpty) ProseText(why),
          if (missing.isNotEmpty) Text(word('missing'), style: heading),
          for (final one in missing)
            MarkedLine(
              Signs.alert,
              saysOf(strings, one['said']) ?? '',
              color: PremierColors.of(context).warning,
            ),
          if (missing.isNotEmpty) WaysOut(missing, tap: open, onlyTheWay: true),
          if (listOf(skill['lacks']).isNotEmpty)
            ProseText(word('lacks', {'rights': listed(context, skill['lacks'])})),
          Text(word('instead'), style: heading),
          if (instead.isEmpty) ProseText(word('nothingInstead')),
          for (final one in instead)
            LinkOrName(isolated(ownWords(strings, one) ?? ''), tap('${one['key']}')),
        ],
      ],
    );
  }
}

/// A name that leads somewhere, or only the name where the page is not the reader's.
class LinkOrName extends StatelessWidget {
  const LinkOrName(this.words, this.onTap, {super.key});

  final String words;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => switch (onTap) {
    final go? => LinkLine(words, go),
    null => ProseText(words),
  };
}

/// What it takes, gives, reads, costs and asks for.
class SkillTerms extends StatelessWidget {
  const SkillTerms(this.skill, {super.key});

  final Json skill;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'terms.$key', args);
    final gives = mapOf(skill['gives']);
    // Null is what the data has, whatever that is. An empty list is none of them.
    String given(String what) =>
        gives[what] == null ? word('any.$what') : listed(context, gives[what]);
    String join(Iterable<String> all) => [
      for (final one in all)
        if (one.isNotEmpty) one,
    ].join(strings.isArabic ? '، ' : ', ');
    final rights = listed(context, skill['rights']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FactRow(word('leaves'), value: skillSay(strings, 'leaves.${skill['effect']}')),
        ?factOr(
          word('gives'),
          gives['figures'] == null && gives['tables'] == null
              ? word('any.both')
              : join([given('figures'), given('tables')]),
        ),
        ?factOr(
          word('takes'),
          join([
            for (final one in rowsOf(skill['takes']))
              one['required'] == true
                  ? word('always', {'what': ownWords(strings, one)})
                  : ownWords(strings, one) ?? '',
          ]),
        ),
        for (final (what, key) in const [
          ('data', 'data'),
          ('reach', 'reach'),
          ('costs', 'cost'),
          ('looks', 'review'),
        ])
          FactRow(word(what), value: skillSay(strings, '$what.${skill[key]}')),
        FactRow(word('rights'), value: rights.isEmpty ? word('noRight') : rights),
        ?factOr(word('more'), listed(context, skill['more_with'])),
        ?factOr(
          word('needs'),
          join([for (final one in rowsOf(skill['needs'])) saysOf(strings, one['said']) ?? '']),
        ),
        ?factOr(word('worksFor'), listed(context, skill['works_for'])),
        ?factOr(word('suits'), listed(context, skill['suits'])),
      ],
    );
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
    final colors = PremierColors.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        skillSay(strings, 'versions.$key', args);
    final check = mapOf(skill['check']);
    final versions = rowsOf(skill['versions']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (check['passed'] == true)
          MarkedLine(Signs.check, word('passed'), color: colors.positive)
        else ...[
          Text(
            word('found'),
            style: Theme.of(context).textTheme.titleSmall?.copyWith(color: colors.negative),
          ),
          for (final one in rowsOf(check['found']))
            MarkedLine(Signs.close, saysOf(strings, one) ?? '', color: colors.negative),
        ],
        ProseText(
          word('tested', {
            'tests': [for (final one in listOf(skill['tests'])) word('tests.$one')]
                .join(strings.isArabic ? '، ' : ', '),
          }),
        ),
        if (versions.isEmpty) ProseText(word('none')),
        for (final one in versions) _version(context, strings, one),
      ],
    );
  }

  Widget _version(BuildContext context, Strings strings, Json one) {
    final theme = Theme.of(context).textTheme;
    String word(String key, [Map<String, Object?>? args]) =>
        skillSay(strings, 'versions.$key', args);
    Map<String, Object?> at(String key) => {'when': momentOf(context, one[key])};
    final off = one['off_because'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        Text(
          '${word('version', {'n': one['version']})}: ${word(one['on'] == true ? 'on' : 'notOn')}',
          style: theme.titleSmall,
        ),
        if (one['reviewed_at'] != null)
          ProseText(
            one['reviewed_by'] == null
                ? word('reviewedAt', at('reviewed_at'))
                : word('reviewedBy', {
                    'who': isolated('${one['reviewed_by']}'),
                    ...at('reviewed_at'),
                  }),
          )
        else if (one['checked_at'] != null)
          ProseText(
            word(skill['needs_a_review'] == true ? 'checkedOnly' : 'checked', at('checked_at')),
          ),
        if (off != null) ProseText(word('offBecause')),
        if ((off ?? one['note']) case final String said when said.isNotEmpty) QuoteText(said),
      ],
    );
  }
}
