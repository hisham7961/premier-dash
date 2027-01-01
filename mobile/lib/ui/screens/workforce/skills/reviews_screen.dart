/// What waits for somebody to read it, one skill after another: each is a book that is coloured in once it was read to its
/// end, and what was read is put on together.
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
import '../parts/states.dart';
import '../../legal/compliance_pieces.dart';
import '../academy/academy_words.dart' show Quiet;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../studio/step_asks.dart' show ownWords, saysOf;
import '../workforce_page.dart';
import 'skill_acts.dart';
import 'skill_drawings.dart';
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
  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.skillReviews',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final library = SkillsRepository(subject.desk);

      return [
        AsyncSection<List<Json>>(
          load: library.toReview,
          shape: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [const LeadShape(hasDrawing: false), Shape.rows(4)],
          ),
          builder: (context, skills) => skills.isEmpty
              ? Tile(
                  rank: Rank.lead,
                  child: Blank(
                    title: skillSay(Strings.of(context), 'review.none'),
                    body: skillSay(Strings.of(context), 'review.subtitle'),
                    sign: Signs.check,
                  ),
                )
              : _Reviews(skills, library: library),
        ),
      ];
    },
  );
}

class _Reviews extends StatefulWidget {
  const _Reviews(this.skills, {required this.library});

  final List<Json> skills;
  final SkillsRepository library;

  @override
  State<_Reviews> createState() => _ReviewsState();
}

class _ReviewsState extends State<_Reviews> {
  /// What was read and ticked, by its key and version: another version that came meanwhile was not read.
  final _read = <String, Json>{};

  /// The one that lies open, where the reader chose it.
  String? _open;

  static String _called(Json skill) => '${skill['key']}@${skill['version']}';

  void _tick(Json skill, Json? read) {
    setState(() {
      read == null ? _read.remove(_called(skill)) : _read[_called(skill)] = read;
      // The next one that was not read lies open then; the last one stays.
      if (read != null) _open = null;
    });
    if (read == null) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      Scrollable.ensureVisible(
        context,
        duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : Time.slow,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final skills = widget.skills;
    // What waits is read before what somebody turned off.
    final inOrder = [
      ...skills.where((one) => standingOf(one) != 'off'),
      ...skills.where((one) => standingOf(one) == 'off'),
    ];
    final ticked = [for (final one in inOrder) ?_read[_called(one)]];
    final open =
        inOrder.where((one) => _called(one) == _open).firstOrNull ??
        inOrder.where((one) => !_read.containsKey(_called(one))).firstOrNull ??
        inOrder.last;
    final others = [
      for (final one in inOrder)
        if (!identical(one, open)) one,
    ];
    Widget lead(Cuts? grip) =>
        _Waiting(inOrder, isRead: (one) => _read.containsKey(_called(one)), open: open, grip: grip);
    Widget reading(Cuts? grip) => _Reading(
      open,
      key: ValueKey(_called(open)),
      grip: grip,
      library: widget.library,
      isTicked: _read.containsKey(_called(open)),
      onTicked: (read) => _tick(open, read),
    );

    return Sides([
      LedPair(
        above: lead,
        below: (grip) =>
            ticked.isEmpty ? reading(grip) : _PutOn(ticked, grip: grip, library: widget.library),
      ),
      if (ticked.isNotEmpty) reading(null),
      if (others.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('workforce.phone.skills.others'),
            children: [
              for (final one in others)
                EntryRow(
                  name: ownWords(strings, one) ?? '',
                  about: ownWords(strings, one, 'purpose'),
                  beneath: _read.containsKey(_called(one))
                      ? NewsMark(skillSay(strings, 'review.tick'), news: News.good)
                      : standingOf(one) == 'waiting'
                      ? null
                      : skillMark(strings, standingOf(one)),
                  goesOn: true,
                  onTap: () => setState(() => _open = _called(one)),
                ),
            ],
          ),
        ),
    ]);
  }
}

/// How many were read of those that wait, each of them as a book.
class _Waiting extends StatelessWidget {
  const _Waiting(this.skills, {required this.isRead, required this.open, this.grip});

  final List<Json> skills;
  final bool Function(Json one) isRead;

  /// The one that lies open.
  final Json open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final read = skills.where(isRead).length;
    final isAnyWaiting = skills.any((one) => standingOf(one) != 'off');

    return Tile(
      title: isAnyWaiting
          ? skillSay(strings, 'review.waiting')
          : stateWord(strings, StateOf.skill, 'off'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              BookShelf(
                [
                  for (final one in skills)
                    (
                      stands: isRead(one)
                          ? BookStands.read
                          : identical(one, open)
                          ? BookStands.held
                          : BookStands.free,
                      tall: identical(one, open) ? 1 : 0.7,
                    ),
                ],
                high: 92,
                most: 62,
              ),
              InFoot(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('$read', style: FigureSize.lead.style(context)),
                    Quiet(strings('workforce.phone.skills.readOf', {'n': skills.length})),
                    if (!isAnyWaiting) Quiet(skillSay(strings, 'review.none')),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What was read, and the press that puts all of it on.
class _PutOn extends StatelessWidget {
  const _PutOn(this.read, {required this.library, this.grip});

  final List<Json> read;
  final SkillsRepository library;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(strings.plural('workforce.skills.review.chosen', read.length));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              Text(
                [for (final one in read) ownWords(strings, one)]
                    .join(strings.isArabic ? '، ' : ', '),
                style: context.type.titleLarge,
              ),
              ActBar(first: putOnAct(strings, library, read)),
            ],
          );
        },
      ),
    );
  }
}

/// One skill in full: what it takes and gives, its terms and what was tested, and at the end of it the tick.
class _Reading extends StatelessWidget {
  const _Reading(
    this.skill, {
    super.key,
    required this.library,
    required this.isTicked,
    required this.onTicked,
    this.grip,
  });

  final Json skill;
  final SkillsRepository library;
  final bool isTicked;

  /// Told the skill as it was read, or null where the tick was taken away.
  final ValueChanged<Json?> onTicked;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => skillSay(strings, 'review.$key');
    final why = skill['why'] == 'waits_for_review' ? null : saysOf(strings, skill['said']);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(ownWords(strings, skill) ?? '');

          return InHue(
            (hues) => hues.sky,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                if (grip == null) name else BesideGrip(grip, child: name),
                ProseText(
                  ownWords(strings, skill, 'purpose') ?? '',
                  style: context.type.titleLarge,
                ),
                if (standingOf(skill) != 'waiting' || why != null)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      skillMark(strings, standingOf(skill)),
                      if (why != null) ProseText(why, style: context.type.titleSmall),
                    ],
                  ),
                AsyncSection<Json>(
                  load: () => library.inTheLibrary('${skill['key']}'),
                  rows: 4,
                  builder: (context, known) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.five,
                    children: [
                      SkillWay(known),
                      SkillTerms(known),
                      SkillVersions(known),
                      // What was read is what is ticked. Another version that came meanwhile is told by the list.
                      if (known['version'] == skill['version'] &&
                          !listOfActs(known).contains('review'))
                        Quiet(word('notYours'))
                      else if (known['version'] == skill['version'] &&
                          mapOf(known['check'])['passed'] == true)
                        Act(
                          word('tick'),
                          sign: isTicked ? Signs.checked : Signs.check,
                          kind: isTicked ? ActKind.usual : ActKind.bone,
                          onPressed: () => onTicked(isTicked ? null : known),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
