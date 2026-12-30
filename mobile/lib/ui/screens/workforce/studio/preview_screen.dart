/// Everything an employee may do, act by act, with what it sees and costs, and what no employee ever does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../strategy/parts/record.dart';
import '../../strategy/parts/words.dart' show countOf;
import '../parts/amounts.dart' show levelTold;
import '../parts/few_rows.dart';
import '../parts/who.dart' show Somebody, WhoFace;
import '../academy/academy_words.dart' show Quiet;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../parts/states.dart';
import '../skills/skill_words.dart' show standingOf;
import '../workforce_page.dart';
import 'step_asks.dart';
import 'studio_drawings.dart';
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

  /// What needs an approval each time does happen, once somebody gave it.
  static Reached _reached(Object? answer) => switch (mapOf(answer)) {
    {'needs_approval': true} => Reached.afterApproval,
    {'allowed': true} => Reached.yes,
    _ => Reached.no,
  };

  static bool _isRefused(Json act) => _when.every((key) => _reached(act[key]) == Reached.no);

  static String _says(Strings strings, Reached reached) => studioSay(
    strings,
    'preview.answers.${switch (reached) {
      Reached.yes => 'yes',
      Reached.afterApproval => 'approval',
      Reached.no => 'no',
    }}',
  );

  /// One act with its answer on each occasion, and why where it does not simply happen.
  Widget _act(BuildContext context, Json act) {
    final strings = Strings.of(context);

    return EntryRow(
      name: ownWords(strings, act) ?? '',
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final when in _when)
            Quiet(
              [
                '${studioSay(strings, 'preview.when.$when')}: ${_says(strings, _reached(act[when]))}',
                if (_reached(act[when]) != Reached.yes) ?saysOf(strings, act[when]),
              ].join('. '),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'preview.$key');
    final acts = rowsOf(told['does']);
    final (does, refused) = (
      [...acts.where((one) => !_isRefused(one))],
      [...acts.where(_isRefused)],
    );
    final skills = rowsOf(told['skills']);

    return Sides([
      LedPair(above: (grip) => _reach(context, does, grip), below: (grip) => _never(strings, grip)),
      RowPanel(
        children: [
          if (does.isNotEmpty)
            FoldRow(
              name: word('acts'),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final one in does) _act(context, one)],
              ),
            ),
          if (refused.isNotEmpty)
            FoldRow(
              name: strings.plural('workforce.studio.preview.refused', refused.length),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in refused)
                    EntryRow(
                      name: ownWords(strings, one) ?? '',
                      about: saysOf(strings, one['asked']),
                    ),
                ],
              ),
            ),
          FoldRow(
            name: studioSay(strings, 'new.does'),
            within: (context) => SaysPart(told['says']),
          ),
        ],
      ),
      Aside(
        skills.isEmpty
            ? Tile(title: word('skills'), child: Quiet(word('noSkills')))
            : PanelOfFew(
                title: word('skills'),
                rows: [for (final one in skills) _skill(context, one)],
              ),
      ),
      Aside(_sees(context)),
    ]);
  }

  /// The acts gathered by how far they reach: what is the same for all of them is said once.
  Widget _reach(BuildContext context, List<Json> does, Cuts? grip) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'preview.$key', args);
    final groups = <String, ReachRow>{};
    for (final act in does) {
      final on = [for (final when in _when) _reached(act[when])];
      (groups['$on'] ??= (names: [], on: on)).names.add(isolated(ownWords(strings, act) ?? ''));
    }

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Row(
              spacing: Space.three,
              children: [
                WhoFace(
                  Somebody.from({...mapOf(told['employee']), 'being': 'ai'})!,
                  size: 52,
                  isMarked: false,
                ),
                Expanded(
                  child: Headline(
                    word('of', {'name': isolated(ownWords(strings, told['employee']) ?? '')}),
                    about: word('subtitle', {'n': mapOf(told['version'])['number']}),
                  ),
                ),
              ],
            ),
            if (does.isEmpty)
              Quiet(word('nothing'))
            else
              ReachField(
                occasions: [for (final when in _when) word('when.$when')],
                rows: [...groups.values],
                says: (reached) => _says(strings, reached),
              ),
            InFoot(grip, child: Quiet(word('actsNote'))),
          ],
        ),
      ),
    );
  }

  /// What no employee ever does, whoever asks.
  Widget _never(Strings strings, Cuts? grip) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(studioSay(strings, 'preview.never'))),
          Quiet(studioSay(strings, 'preview.neverNote')),
          ProseText(listed(context, told['never'])),
        ],
      ),
    ),
  );

  Widget _skill(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final standing = standingOf(one);
    final (ways, beyond) = (rowsOf(one['ways']), listed(context, one['beyond']));

    return EntryRow(
      name: ownWords(strings, one) ?? '',
      about: ownWords(strings, one, 'purpose'),
      beneath: one['ready'] == true && beyond.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (one['ready'] != true)
                  StateMark(
                    StateOf.skill,
                    standing,
                    why: {'text': one['said'], 'text_ar': one['said_ar']},
                  ),
                if (ways.isNotEmpty) WaysOut(ways, tap: tap, onlyTheWay: true),
                if (beyond.isNotEmpty)
                  Text(
                    studioSay(strings, 'preview.beyond', {'rights': beyond}),
                    style: context.type.bodyMedium?.copyWith(color: context.hues.amber.ink),
                  ),
              ],
            ),
    );
  }

  Widget _sees(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'preview.$key', args);
    final (sees, costs) = (mapOf(told['sees']), mapOf(told['costs']));
    final budget = mapOf(costs['budget']);
    final level = mapOf(told['level'])['level'];
    final notYours = [
      for (final one in rowsOf(sees['permissions']))
        if (one['you_hold'] == false) one,
    ];
    const spans = ['month', 'day', 'run'];
    final limits = [
      for (final MapEntry(:key, :value) in mapOf(costs['limits']).entries)
        if (value != null)
          EntryRow(
            name: strings.or('workforce.studio.preview.limits.$key', key),
            figureText: countOf(context, value),
          ),
    ];

    return RowPanel(
      title: word('sees'),
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: Row(
            spacing: Space.four,
            children: [
              InHue((hues) => hues.sky, child: LevelSteps(idOf(level ?? 0))),
              Expanded(child: Text(levelTold(strings, level), style: context.type.titleMedium)),
            ],
          ),
        ),
        Pairs([
          for (final what in const ['companies', 'brands', 'sources', 'permissions'])
            if (listed(context, sees[what]) case final names when names.isNotEmpty)
              (word(what), names),
          (
            word('budget'),
            [
              for (final span in spans)
                if (budget[span] case final Object amount)
                  studioSay(strings, 'told.budget.$span', {
                    'value': isolated('$amount ${budget['currency']}'),
                  }),
              if (spans.every((span) => budget[span] == null))
                studioSay(strings, 'told.budget.none'),
            ].join('\n'),
          ),
          if (ownWords(strings, costs['model']) case final model?) (word('model'), model),
        ]),
        if (notYours.isNotEmpty) Quiet(word('notYours', {'rights': listed(context, notYours)})),
        if (costs['shown'] == false) Quiet(word('costsHidden')),
        if (limits.isNotEmpty)
          FoldRow(
            name: strings('workforce.phone.studio.limits'),
            within: (context) => Column(children: limits),
          ),
      ],
    );
  }
}
