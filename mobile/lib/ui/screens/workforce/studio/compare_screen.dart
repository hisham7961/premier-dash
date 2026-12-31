/// What a version changes beside another one, which of it has to be tested and approved anew, and what happened to
/// the employee so far.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../academy/academy_words.dart' show Quiet;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/record.dart';
import '../../../widgets/primitives.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../people/history_part.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import '../parts/who.dart' show Somebody;
import 'step_asks.dart';
import 'studio_drawings.dart';
import 'studio_parts.dart';

class CompareScreen extends StatefulWidget {
  const CompareScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.version,
  });

  final AuthController auth;
  final FiltersController filters;
  final int version;

  @override
  State<CompareScreen> createState() => _CompareScreenState();
}

class _CompareScreenState extends State<CompareScreen> {
  /// The number of the other version. Nothing chosen is the one in force, or the one before.
  int? _beside;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.compare',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        RecordSection(
          key: ValueKey(_beside),
          load: () async {
            final told = await studio.compare(widget.version, beside: _beside);

            return {...told, 'all': await studio.versions(idOf(mapOf(told['employee'])['id']))};
          },
          missing: studioSay(strings, 'build.notThere'),
          builder: (context, told) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ..._told(
                context,
                told,
                HistoryPart(
                  desk: subject.desk,
                  deployment: idOf(mapOf(told['employee'])['id']),
                  tap: (link) =>
                      workforceLink(context, link, auth: widget.auth, filters: widget.filters),
                ),
              ),
            ],
          ),
        ),
      ];
    },
  );

  List<Widget> _told(BuildContext context, Json told, Widget history) {
    final strings = Strings.of(context);
    final (version, other) = (mapOf(told['version']), mapOrNull(told['with']));
    final changes = rowsOf(told['changes']);
    final others = [
      for (final one in rowsOf(told['all']))
        if (one['id'] != version['id']) one,
    ];

    return [
      LedPair(
        above: (grip) => _sides(context, told, version, other, others, grip),
        below: (grip) => _whatItAsks(strings, told, other, changes, grip),
      ),
      if (changes.isEmpty)
        history
      else
        Sides([
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                VersionChanges(changes, isFirst: other == null),
                if (other != null) ?_stays(context, changes),
              ],
            ),
          ),
          Aside(history),
        ]),
    ];
  }

  /// The two versions, who wrote and who approved each, and beside which one it is laid.
  Widget _sides(
    BuildContext context,
    Json told,
    Json version,
    Json? other,
    List<Json> others,
    Cuts? grip,
  ) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'compare.$key', args);
    String? by(Json one, String key, String who, String at) => one[who] == null
        ? null
        : word(key, {
            'name': isolated(ownWords(strings, one[who]) ?? ''),
            'when': dayOf(context, one[at]),
          });
    (int, String) side(Json one) =>
        (idOf(one['number']), stateWord(strings, StateOf.version, one['state']));

    return Tile(
      title: word('of', {'name': isolated(ownWords(strings, told['employee']) ?? '')}),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            VersionsMeet(
              who: Somebody.from({...mapOf(told['employee']), 'being': 'ai'})!,
              now: side(version),
              was: other == null ? null : side(other),
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.four,
              children: [
                for (final one in [?other, version])
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        for (final line in [
                          ?by(one, 'madeBy', 'made_by', 'made_at'),
                          ?by(one, 'approvedBy', 'approved_by', 'approved_at'),
                        ])
                          Quiet(line),
                      ],
                    ),
                  ),
              ],
            ),
            InFoot(
              grip,
              child: others.isEmpty
                  ? const SizedBox.shrink()
                  : Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: ScopePick(
                        label: word('beside'),
                        value: _beside == null ? word('usual') : word('version', {'n': _beside}),
                        onTap: () => _choose(others),
                        onClear: _beside == null ? null : () => setState(() => _beside = null),
                      ),
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _choose(List<Json> others) async {
    final strings = Strings.of(context);
    // Nought is the usual one: a sheet that is put away answers nothing.
    final chosen = await openSheet<int>(
      context,
      title: studioSay(strings, 'compare.beside'),
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ChoiceRow(
            studioSay(strings, 'compare.usual'),
            isChosen: _beside == null,
            onTap: () => Navigator.pop(context, 0),
          ),
          for (final one in others)
            ChoiceRow(
              studioSay(strings, 'compare.one', {
                'n': one['number'],
                'state': stateWord(strings, StateOf.version, one['state']),
              }),
              isChosen: _beside == one['number'],
              onTap: () => Navigator.pop(context, idOf(one['number'])),
            ),
        ],
      ),
    );
    if (chosen != null && mounted) setState(() => _beside = chosen == 0 ? null : chosen);
  }

  /// Whether it has to be tested and approved anew, and what makes it so.
  Widget _whatItAsks(Strings strings, Json told, Json? other, List<Json> changes, Cuts? grip) {
    String word(String key) => studioSay(strings, 'compare.$key');
    final isMaterial = other != null && changes.isNotEmpty && told['material'] == true;

    return Builder(
      builder: (context) => Tile(
        grip: grip,
        block: isMaterial ? (hues) => hues.amber : null,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(
                grip,
                child: Headline(
                  word(
                    other == null
                        ? 'first'
                        : changes.isEmpty
                        ? 'same'
                        : isMaterial
                        ? 'material'
                        : 'light',
                  ),
                ),
              ),
              if (other == null) Quiet(word('firstNote')),
              if (isMaterial)
                Text(
                  formatsOf(context).list([
                    for (final one in changes)
                      if (one['material'] == true) ?ownWords(strings, one['what']),
                  ]),
                  style: context.type.bodyLarge,
                ),
            ],
          ),
        ),
      ),
    );
  }

  /// The steps nothing was changed in, in one sentence.
  Widget? _stays(BuildContext context, List<Json> changes) {
    final strings = Strings.of(context);
    final stayed = [
      for (final step in termsOfStep.keys)
        if (step != 'where' && !changes.any((one) => one['step'] == step))
          strings('workforce.parts.changes.steps.$step'),
    ];

    return stayed.isEmpty
        ? null
        : Quiet(studioSay(strings, 'compare.stays', {'parts': formatsOf(context).list(stayed)}));
  }
}
