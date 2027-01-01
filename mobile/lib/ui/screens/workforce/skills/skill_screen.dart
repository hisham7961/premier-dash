/// One skill: from what it takes to what it gives, whether it can be used in this office and what is in the way, who has
/// it, how it was used, and in which versions it was looked at.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/skills_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../academy/academy_words.dart' show countIn, Quiet, WayOn;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/few_rows.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../studio/step_asks.dart' show listed, ownWords, saysOf;
import '../studio/studio_parts.dart' show wayTo;
import '../workforce_page.dart';
import 'skill_acts.dart';
import 'skill_parts.dart';
import 'skill_words.dart';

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
  String? _name;

  VoidCallback? _to(BuildContext context, String link) =>
      wayTo(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.skill',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final library = SkillsRepository(subject.desk);
      final office = subject.desk.office!;

      return [
        RecordSection(
          missing: skillSay(strings, 'page.notThere'),
          load: () async {
            // The same for every office. Without it the page still says how the skill stands here.
            final known = library
                .inTheLibrary(widget.skill)
                .then<Json?>((one) => one, onError: (_) => null);
            final skill = await library.skill(widget.skill);
            final name = ownWords(strings, skill);
            if (mounted && name != _name) setState(() => _name = name);

            return {...skill, 'known': await known};
          },
          builder: (context, skill) => _parts(context, library, skill, office),
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, SkillsRepository library, Json skill, int office) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, key, args);
    final known = mapOrNull(skill['known']);
    final may = known == null ? const <Object?>[] : listOfActs(known).toList();
    final putOn =
        known != null &&
            may.contains('review') &&
            known['on'] != true &&
            mapOf(known['check'])['passed'] == true
        ? putOnAct(strings, library, [known])
        : null;
    // One that is off already is not turned off. What waits can be: it then waits for nobody.
    final turnOff = known != null && may.contains('turn_off') && known['why'] != 'skill_is_off'
        ? turnOffAct(strings, library, known)
        : null;

    return Sides([
      LedPair(
        above: (grip) => _Does(skill, grip: grip),
        below: (grip) => _Here(
          skill,
          grip: grip,
          putOn: putOn,
          turnOff: turnOff,
          tap: (key) => _to(context, '/workforce/skills/$key?office=$office'),
          open: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
        ),
      ),
      Aside(_holders(context, skill, office)),
      if (_wasUsed(skill)) Aside(_uses(context, skill)),
      Aside(Tile(title: word('terms.title'), about: word('terms.note'), child: SkillTerms(skill))),
      if (known == null)
        Aside(
          Tile(
            title: word('versions.title'),
            child: StateBlock(
              state: LoadState.error,
              onRetry: () => SectionedPage.refresh(context),
            ),
          ),
        )
      else
        Aside(
          RowPanel(
            children: [
              FoldRow(
                name: word('versions.title'),
                about: word('versions.note'),
                figureText: '${known['version']}',
                // What breaks its contract is not put away.
                isOpen: mapOf(known['check'])['passed'] != true,
                within: (context) => SkillVersions(known),
              ),
            ],
          ),
        ),
    ]);
  }

  Widget _holders(BuildContext context, Json skill, int office) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        skillSay(strings, 'holders.$key', args);
    final holders = rowsOf(skill['holders']);
    // A skill nobody used has no piece of its own for that: it is said with those who could.
    final unused = _wasUsed(skill) ? null : _unused(strings, skill);
    if (holders.isEmpty) {
      return Tile(
        title: word('title'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [Quiet(word('none')), if (unused != null) Quiet(unused)],
        ),
      );
    }

    return PanelOfFew(
      title: word('title'),
      about: [word('how'), ?unused].join(' '),
      rows: [
        for (final one in holders)
          if (Somebody.from({...one, 'id': one['deployment'], 'being': 'ai'}) case final who?)
            EntryRow(
              lead: WhoFace(who, size: 44, isMarked: false),
              name: isolated(who.name(strings)),
              about: ownWords(strings, one, 'title'),
              beneath: one['is_older'] == true
                  ? NewsMark(
                      word('older', {'n': one['version'], 'now': skill['version']}),
                      news: News.watch,
                    )
                  : null,
              goesOn: true,
              onTap: _to(context, '/workforce/employees/${one['deployment']}?office=$office'),
            ),
      ],
    );
  }

  static bool _wasUsed(Json skill) => countIn(mapOf(skill['uses'])['count']) > 0;

  static String _unused(Strings strings, Json skill) {
    final uses = mapOf(skill['uses']);

    return skillSay(strings, 'uses.none.${uses['of']}', {'days': uses['days']});
  }

  Widget _uses(BuildContext context, Json skill) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'uses.$key', args);
    final uses = mapOf(skill['uses']);
    final (count, of, days) = (
      (uses['count'] as num? ?? 0).toInt(),
      uses['of'],
      {'days': uses['days']},
    );
    return PanelOfFew(
      title: word('title'),
      about: strings.plural('workforce.skills.uses.count.$of', count, days),
      few: 5,
      rows: [
        for (final one in rowsOf(uses['recent']))
          EntryRow(
            name: isolated(ownWords(strings, one['employee']) ?? word('byThemselves')),
            about: momentOf(context, one['used_at']),
            figureText: switch (one['took_ms']) {
              final num took => word('seconds', {
                'n': (took / 1000).toStringAsFixed(took < 10000 ? 1 : 0),
              }),
              _ => word('notKnown'),
            },
            under: word('took'),
            // One that was done is the usual one.
            beneath: one['state'] == 'done' && saysOf(strings, one['said']) == null
                ? null
                : StateMark(StateOf.use, one['state'], why: saysOf(strings, one['said'])),
          ),
      ],
    );
  }
}

/// What the skill is for, and the way from what it takes to what it gives.
class _Does extends StatelessWidget {
  const _Does(this.skill, {this.grip});

  final Json skill;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (ownWords(strings, skill, 'purpose') case final purpose?)
                ProseText(purpose, style: context.type.titleLarge),
              SkillWay(skill),
              InFoot(
                grip,
                child: Align(
                  alignment: AlignmentDirectional.topStart,
                  child: skillMark(strings, standingOf(skill)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Whether it can be used in this office: what is missing and where that is given, what does part of it meanwhile, and
/// the press that puts it on. On the signal where this reader can put it on, on amber where something else is missing.
class _Here extends StatelessWidget {
  const _Here(
    this.skill, {
    required this.tap,
    required this.open,
    this.putOn,
    this.turnOff,
    this.grip,
  });

  final Json skill;
  final PageAct? putOn;
  final PageAct? turnOff;

  /// The way to another skill by its key.
  final VoidCallback? Function(String key) tap;

  /// The way to where something that is missing is given.
  final VoidCallback? Function(String? link) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => skillSay(strings, 'here.$key', args);
    final standing = standingOf(skill);
    final isReady = standing == 'ready';
    final missing = rowsOf(skill['missing']);
    final instead = rowsOf(skill['use_instead']);
    final why = saysOf(strings, skill['said']);
    final acts = [?putOn, ?turnOff];

    return Tile(
      rank: putOn == null ? Rank.usual : Rank.signal,
      block: putOn == null && !isReady ? (hues) => hues.amber : null,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(word('title'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              if (isReady)
                ProseText(word('ready'), style: context.type.titleMedium)
              else ...[
                if (missing.isEmpty && why != null) ProseText(why, style: context.type.titleLarge),
                if (missing.isNotEmpty) ...[
                  Quiet(word('missing')),
                  for (final one in missing)
                    ProseText(saysOf(strings, one['said']) ?? '', style: context.type.titleLarge),
                  WaysOut(missing, tap: open, onlyTheWay: true),
                ],
                if (listOf(skill['lacks']).isNotEmpty)
                  ProseText(
                    word('lacks', {'rights': listed(context, skill['lacks'])}),
                    style: context.type.titleMedium,
                  ),
                if (instead.isEmpty)
                  Quiet(word('nothingInstead'))
                else ...[
                  Quiet(word('instead')),
                  for (final one in instead)
                    if (tap('${one['key']}') case final go?)
                      WayOn(isolated(ownWords(strings, one) ?? ''), go)
                    else
                      ProseText(isolated(ownWords(strings, one) ?? '')),
                ],
              ],
              if (acts.isNotEmpty)
                ActBar(first: acts.first, others: acts.sublist(1), firm: putOn != null),
            ],
          );
        },
      ),
    );
  }
}
