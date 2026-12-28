/// Everything an employee may do, act by act, with what it sees and costs, and what no employee ever does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart';
import '../parts/states.dart';
import '../skills/skill_words.dart' show standingOf;
import '../workforce_page.dart';
import 'step_asks.dart';
import 'studio_parts.dart';
import '../parts/ways_out.dart';
import '../memory/memory_words.dart' show anywhere;

class PreviewScreen extends StatelessWidget {
  const PreviewScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.version,
  });

  final AuthController auth;
  final FiltersController filters;
  final int version;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.preview',
    auth: auth,
    filters: filters,
    regions: (context, subject) => [
      RecordSection(
        load: () => StudioRepository(subject.desk).preview(version),
        missing: studioSay(Strings.of(context), 'build.notThere'),
        builder: (context, told) => _Preview(
          told,
          tap: (link) => anywhere(context, link, auth: auth, filters: filters),
        ),
      ),
    ],
  );
}

class _Preview extends StatelessWidget {
  const _Preview(this.told, {required this.tap});

  final VoidCallback? Function(String? link) tap;

  final Json told;

  static const _when = ['asked', 'on_schedule', 'by_itself'];

  static bool _isRefused(Json act) => _when.every((key) => mapOf(act[key])['allowed'] != true);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'preview.$key', args);
    final acts = rowsOf(told['does']);
    final (does, refused) = (
      [...acts.where((one) => !_isRefused(one))],
      [...acts.where(_isRefused)],
    );
    final skills = rowsOf(told['skills']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        linesCard(word('of', {'name': isolated(ownWords(strings, told['employee']) ?? '')}), [
          SaysPart(told['says']),
        ], subtitle: word('subtitle', {'n': mapOf(told['version'])['number']})),
        RowsCard(
          title: word('acts'),
          note: word('actsNote'),
          empty: word('nothing'),
          rows: [for (final one in does) _act(context, one)],
          foot: [
            if (refused.isNotEmpty)
              Folded(
                title: strings.plural('workforce.studio.preview.refused', refused.length),
                flush: true,
                children: [
                  for (final one in refused)
                    RowTile(
                      title: ownWords(strings, one) ?? '',
                      lines: [saysOf(strings, one['asked'])],
                    ),
                ],
              ),
          ],
        ),
        linesCard(word('never'), [
          for (final one in rowsOf(told['never']))
            MarkedLine(Signs.ban, ownWords(strings, one) ?? ''),
        ], subtitle: word('neverNote')),
        RowsCard(
          title: word('skills'),
          empty: word('noSkills'),
          rows: [
            for (final one in skills)
              RowTile(
                title: ownWords(strings, one) ?? '',
                lines: [ownWords(strings, one, 'purpose')],
                children: [
                  StateMark(
                    StateOf.skill,
                    standingOf(one),
                    why: {'text': one['said'], 'text_ar': one['said_ar']},
                  ),
                  if (rowsOf(one['ways']).isNotEmpty)
                    WaysOut(one['ways'], tap: tap, onlyTheWay: true),
                  if (listOf(one['beyond']).isNotEmpty)
                    ProseText(
                      word('beyond', {'rights': listed(context, one['beyond'])}),
                      style: TextStyle(color: PremierColors.of(context).warning),
                    ),
                ],
              ),
          ],
        ),
        _facts(context, strings),
      ],
    );
  }

  /// The three occasions under one another, each with its answer: a table of them does not fit a phone.
  /// Occasions with the same answer share a line.
  Widget _act(BuildContext context, Json act) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    String word(String key) => studioSay(strings, 'preview.$key');
    final answers = <(String, String?), List<String>>{};
    for (final when in _when) {
      final answer = mapOf(act[when]);
      final says = switch (answer) {
        {'allowed': true, 'needs_approval': true} => 'approval',
        {'allowed': true} => 'yes',
        _ => 'no',
      };
      (answers[(says, says == 'no' ? saysOf(strings, answer) : null)] ??= []).add(
        word('when.$when'),
      );
    }

    return RowTile(
      title: ownWords(strings, act) ?? '',
      children: [
        for (final MapEntry(key: (says, why), value: occasions) in answers.entries)
          MarkedLine(
            switch (says) {
              'approval' => Signs.stamp,
              'yes' => Signs.check,
              _ => Signs.close,
            },
            '${occasions.join(strings.isArabic ? '، ' : ', ')}: '
            '${word('answers.$says')}${why == null ? '' : '. $why'}',
            color: switch (says) {
              'approval' => colors.warning,
              'yes' => colors.positive,
              _ => colors.muted,
            },
          ),
      ],
    );
  }

  Widget _facts(BuildContext context, Strings strings) {
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'preview.$key', args);
    final (sees, costs) = (mapOf(told['sees']), mapOf(told['costs']));
    final budget = mapOf(costs['budget']);
    final notYours = [
      for (final one in rowsOf(sees['permissions']))
        if (one['you_hold'] == false) one,
    ];

    return linesCard(word('sees'), [
      FactRow(word('level'), value: levelTold(strings, mapOf(told['level'])['level'])),
      for (final what in const ['companies', 'brands', 'sources', 'permissions'])
        ?factOr(word(what), listed(context, sees[what])),
      if (notYours.isNotEmpty) QuietLine(word('notYours', {'rights': listed(context, notYours)})),
      FactRow(
        word('budget'),
        value: [
          for (final span in const ['month', 'day', 'run'])
            if (budget[span] case final Object amount)
              studioSay(strings, 'told.budget.$span', {
                'value': isolated('$amount ${budget['currency']}'),
              }),
          if (const ['month', 'day', 'run'].every((span) => budget[span] == null))
            studioSay(strings, 'told.budget.none'),
        ].join('\n'),
      ),
      if (costs['shown'] == false) QuietLine(word('costsHidden')),
      ?factOr(word('model'), ownWords(strings, costs['model'])),
      for (final MapEntry(:key, :value) in mapOf(costs['limits']).entries)
        if (value != null)
          FactRow(
            strings.or('workforce.studio.preview.limits.$key', key),
            value: countOf(context, value),
          ),
    ]);
  }
}
