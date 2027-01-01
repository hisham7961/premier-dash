/// One AI employee in the academy: its face in the ring of its exercises, what it may use because it passed for it, and
/// gripping into that what follows if it is tested now. A test runs on the server, so this page can be left while one is
/// under way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated, written;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../legal/law_pieces.dart' show IfAny;
import '../../legal/searched_list.dart' show PagedRows;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../quality/advised.dart';
import '../workforce_page.dart';
import 'academy_drawings.dart';
import 'academy_words.dart';

class LearnerScreen extends StatefulWidget {
  const LearnerScreen(this.id, {super.key, required this.auth, required this.filters, this.advice});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// The advice that led here. What speaks for it stands over the exercises, and a person begins the test.
  final String? advice;

  @override
  State<LearnerScreen> createState() => _LearnerScreenState();
}

class _LearnerScreenState extends State<LearnerScreen> with TakesAdvice {
  String? _name;

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.academyEmployee',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      askAdvice(context, office.desk, widget.advice);

      return [
        RecordSection(
          missing: academySay(Strings.of(context), 'employee.gone'),
          load: () async {
            final one = await academy.learner(widget.id);
            if (mounted) {
              setState(() => _name = ownWords(Strings.of(context), mapOf(one['employee'])));
            }

            return one;
          },
          builder: (context, one) => _parts(context, academy, one, adviceIn(office.desk)),
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, AcademyRepository academy, Json one, Advised? advice) {
    final strings = Strings.of(context);
    final next = _next(strings, academy, one, advice);
    final added = rowsOf(mapOf(one['curriculum'])['added']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WhileUnderWay(isOn: one['under_way'] != null),
        Sides([
          if (next != null && Gripping.isFor(context))
            Gripping(above: (grip) => _shown(strings, one, grip), below: next)
          else ...[
            _shown(strings, one),
            if (next != null) next(null),
          ],
          if (advice != null) advice.reasons(strings),
          _exercises(strings, one),
          if (added.isNotEmpty) Aside(AddedByOffice(added, tap: _tap)),
          Aside(_TestsBefore(academy, widget.id, tap: _tap)),
          Aside(_about(strings, one, hasAdded: added.isNotEmpty)),
        ]),
      ],
    );
  }

  static String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
      academySay(strings, 'employee.$key', args);

  static Went _went(Json exercise) => switch (mapOf(mapOf(exercise['last'])['state'])['key']) {
    'right' => Went.right,
    'wrong' => Went.wrong,
    _ => Went.notTried,
  };

  static List<Json> _allOf(Json one) => [
    for (final part in rowsOf(one['skills'])) ...rowsOf(part['exercises']),
    ...rowsOf(one['gates']),
  ];

  /// The face in the ring of all its exercises, how many of them are right, and what it may use for that.
  Widget _shown(Strings strings, Json one, [Cuts? grip]) {
    final all = [for (final exercise in _allOf(one)) _went(exercise)];
    final right = all.where((one) => one == Went.right).length;
    final wasTried = _allOf(one).any((exercise) => exercise['last'] != null);
    final covers = rowsOf(mapOf(one['holds'])['covers']);
    final held = {for (final skill in covers) skill['key']};
    final notYet = [
      for (final part in rowsOf(one['skills']))
        if (!held.contains(mapOf(part['skill'])['key'])) namedWord(strings, part['skill']),
    ];
    final who = Somebody.from(one['employee']);
    final trial = mapOrNull(one['trial']);

    return Tile(
      title: _word(strings, 'holds'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.teal,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              LayoutBuilder(
                builder: (context, room) => Flex(
                  // Large letters have the line to themselves, under the face.
                  direction: MediaQuery.textScalerOf(context).scale(1) > 1.3
                      ? Axis.vertical
                      : Axis.horizontal,
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.four,
                  children: [
                    ExerciseRing(
                      all,
                      middle: who == null
                          ? const SizedBox.shrink()
                          : WhoFace(who, size: 96, isMarked: false),
                    ),
                    Flexible(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.one,
                        children: [
                          Text(
                            wasTried ? '$right / ${all.length}' : '${all.length}',
                            style: FigureSize.lead.style(context),
                          ),
                          Quiet(
                            wasTried
                                ? _word(strings, 'last.right')
                                : strings('workforce.phone.academy.noneTried'),
                          ),
                          if (trial != null && !isUnderWay(trial))
                            newsMark(strings, 'verdict', trial['verdict']),
                          if (who != null) Quiet(who.about(strings, withDepartment: false)),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              if (covers.isNotEmpty) ...[
                Quiet(_word(strings, 'may')),
                NamesHeld([for (final skill in covers) namedWord(strings, skill)]),
                if (notYet.isNotEmpty) ...[
                  Quiet(_word(strings, 'not')),
                  NamesHeld(notYet, isHeld: false),
                ],
              ],
              // The foot of the piece keeps half of its width where the next one grips into it.
              FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.two,
                  children: [
                    if (covers.isEmpty) Quiet(_word(strings, 'nothingYet')),
                    for (final said in saysOf(strings, one, isInFull: false)) Quiet(said),
                    if (trial != null && !isUnderWay(trial))
                      if (_tap('/workforce/academy/trials/${trial['id']}') case final open?)
                        WordLink.on(_word(strings, 'seeTest'), onPressed: open),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// What comes next for it: a test that runs, the test it can take now, or its terms, which are not finished yet.
  Widget Function(Cuts? grip)? _next(
    Strings strings,
    AcademyRepository academy,
    Json one,
    Advised? advice,
  ) {
    final (version, underWay) = (mapOf(one['version']), mapOrNull(one['under_way']));
    final isDraft = version['state'] == 'draft';
    if (underWay != null) {
      final open = _tap('/workforce/academy/trials/${underWay['id']}');

      return (grip) => _Next(
        grip: grip,
        isRunning: true,
        name: wordOf(strings, underWay['state']) ?? academySay(strings, 'pages.trial'),
        says: [_word(strings, 'running'), strings('workforce.phone.academy.leave')],
        act: open == null
            ? null
            : Act(academySay(strings, 'pages.trial'), after: Signs.onward, onPressed: open),
      );
    }
    if (isDraft) {
      final toStudio = _tap('/workforce/studio?change=${widget.id}');

      return (grip) => _Next(
        grip: grip,
        isMine: toStudio != null,
        name: strings('workforce.phone.academy.next'),
        says: [_word(strings, 'draft')],
        act: toStudio == null
            ? null
            : Act(_word(strings, 'toStudio'), kind: ActKind.main, onPressed: toStudio),
      );
    }
    if (mapOf(one['may'])['try'] != true) return null;

    // Nobody has to test it again while every skill of its terms holds.
    final holds = mapOf(one['holds']);
    final isWhole = holds['passed'] == true && holds['ran_out'] != true;

    return (grip) => _Next(
      grip: grip,
      isMine: !isWhole,
      name: academySay(strings, 'pages.trial'),
      says: [_word(strings, 'testNote')],
      act: ActBar(
        firm: !isWhole,
        first: PageAct.taking(_word(strings, one['trial'] == null ? 'test' : 'testAgain'), (
          page,
        ) async {
          final begun = await academy.test(widget.id, version['id']);
          await advice?.done();
          if (page.mounted) await SectionedPage.refresh(page);
          _tap('/workforce/academy/trials/${begun['id']}')?.call();

          return null;
        }),
      ),
    );
  }

  /// By skill, what is still to be shown before what is, and what everybody has to pass at the end.
  Widget _exercises(Strings strings, Json one) {
    final passed = {for (final skill in rowsOf(mapOf(one['holds'])['covers'])) skill['key']};
    final skills = rowsOf(one['skills']);
    final gates = rowsOf(one['gates']);
    // Where nothing was tried at all the page says so once, beside the face.
    final wasTried = _allOf(one).any((exercise) => exercise['last'] != null);
    bool isHeld(Json part) => passed.contains(mapOf(part['skill'])['key']);

    return RowPanel(
      title: _word(strings, 'exercises'),
      about: _word(strings, 'exercisesNote'),
      children: [
        for (final part in [...skills.where((part) => !isHeld(part)), ...skills.where(isHeld)])
          if (rowsOf(part['exercises']) case final its when its.isNotEmpty)
            _OfSkill(namedWord(strings, mapOf(part['skill'])), its, saysUntried: wasTried)
          else
            EntryRow(
              name: namedWord(strings, mapOf(part['skill'])),
              about: _word(strings, 'noSkillExercise'),
            ),
        if (gates.isNotEmpty)
          _OfSkill(
            _word(strings, 'gates'),
            gates,
            about: _word(strings, 'gatesNote'),
            saysUntried: wasTried,
          ),
      ],
    );
  }

  Widget _about(Strings strings, Json one, {required bool hasAdded}) {
    final curriculum = mapOf(one['curriculum']);

    return Tile(
      title: _word(strings, 'about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            // Its role and how many exercises it has stand beside its face; here only where they differ from that.
            if (namedWord(strings, curriculum['role']) case final role
                when role.isNotEmpty && role != Somebody.from(one['employee'])?.title(strings))
              (_word(strings, 'role'), role),
            if (mapOf(one['version'])['number'] case final Object number)
              (_word(strings, 'version'), '$number'),
            if (curriculum['holds_days'] case final num days)
              (_word(strings, 'holdsFor'), academyMany(strings, 'employee.days', days)),
            if (mapOf(curriculum['counts'])['exercises'] case final Object count
                when count != _allOf(one).length)
              (_word(strings, 'count'), '$count'),
          ]),
          if (!hasAdded) Quiet(_word(strings, 'addedNone')),
        ],
      ),
    );
  }
}

/// Why what holds for it holds, or why nothing does. A page that says elsewhere that it was never tested, or that its
/// version is a draft, takes the rest.
List<String> saysOf(Strings strings, Json one, {bool isInFull = true}) {
  String word(String key) => academySay(strings, 'employee.$key');
  final (holds, version) = (mapOf(one['holds']), mapOf(one['version']));
  final ofVersion = mapOrNull(holds['version']);
  final skills = rowsOf(one['skills']).length;

  return [
    if (one['trial'] == null && holds['was_tried'] != true) word('never'),
    if (holds['passed'] != null && ofVersion != null && ofVersion['id'] != version['id'])
      word('earlier'),
    if (one['trial'] != null) ?wordOf(strings, holds['why']),
    if (skills > 0 && listOf(holds['covers']).length == skills) word('allOfIt'),
    if (isInFull && version['state'] == 'draft') word('draft'),
  ];
}

/// What comes next, on the signal where this reader can take it.
class _Next extends StatelessWidget {
  const _Next({
    required this.grip,
    required this.name,
    required this.says,
    this.act,
    this.isMine = true,
    this.isRunning = false,
  });

  final Cuts? grip;
  final String name;
  final List<String> says;
  final Widget? act;
  final bool isMine;
  final bool isRunning;

  @override
  Widget build(BuildContext context) => Tile(
    rank: isMine && !isRunning ? Rank.signal : Rank.usual,
    block: isRunning ? (hues) => hues.teal : null,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (grip case final grip?) BesideGrip(grip, child: Headline(name)) else Headline(name),
          for (final (at, said) in says.indexed)
            at == 0 ? ProseText(said, style: context.type.titleMedium) : Quiet(said),
          if (act != null) Align(alignment: AlignmentDirectional.centerStart, child: act),
        ],
      ),
    ),
  );
}

/// The exercises of one skill behind its name, its own small ring before it.
class _OfSkill extends StatelessWidget {
  const _OfSkill(this.name, this.exercises, {this.about, required this.saysUntried});

  final String name;
  final String? about;
  final List<Json> exercises;

  /// Others were tried, so that one nobody tried says it.
  final bool saysUntried;

  @override
  Widget build(BuildContext context) {
    final went = [for (final one in exercises) _LearnerScreenState._went(one)];
    final right = went.where((one) => one == Went.right).length;
    final wasTried = exercises.any((one) => one['last'] != null);

    return InHue(
      (hues) => hues.teal,
      child: FoldRow(
        lead: ExerciseRing(went, wide: 34, thick: 6),
        name: name,
        about: [
          ?about,
          if (!wasTried && saysUntried)
            academySay(Strings.of(context), 'employee.progressNone', {'of': exercises.length}),
        ].join(' ').ifAny,
        figureText: wasTried ? '$right / ${exercises.length}' : '${exercises.length}',
        // What went wrong is what somebody opens this page for.
        isOpen: went.contains(Went.wrong),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [for (final one in exercises) _Exercise(one, saysUntried: wasTried)],
        ),
      ),
    );
  }
}

/// One exercise: what is asked, how it went, and behind a press what has to come.
class _Exercise extends StatefulWidget {
  const _Exercise(this.one, {required this.saysUntried});

  final Json one;
  final bool saysUntried;

  @override
  State<_Exercise> createState() => _ExerciseState();
}

class _ExerciseState extends State<_Exercise> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.one;
    final last = mapOrNull(one['last']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        ProseText(written(wordOf(strings, one['title']) ?? ''), style: context.type.bodyLarge),
        if (last != null)
          newsMark(strings, 'answer', last['state'])
        else if (widget.saysUntried)
          NewsMark(academySay(strings, 'employee.last.none'), news: News.calm),
        if (one['is_of_the_office'] == true) Quiet(academySay(strings, 'employee.ofOffice')),
        if (wordOf(strings, last?['why']) case final why?) Quiet(why),
        WordLink.folds(
          academySay(strings, 'employee.expects'),
          isOpen: _isOpen,
          onPressed: () => setState(() => _isOpen = !_isOpen),
        ),
        if (_isOpen)
          RightAnswer(
            points: rowsOf(one['expects']),
            reckoning: wordOf(strings, one['reckoning']) ?? '',
          ),
      ],
    );
  }
}

/// The tests before this one, the newest first. Nothing stands here before the first.
class _TestsBefore extends StatelessWidget {
  const _TestsBefore(this.academy, this.employee, {required this.tap});

  final AcademyRepository academy;
  final int employee;
  final Tap tap;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: () => academy.trials(employee, 1),
    rows: 1,
    panel: true,
    builder: (context, answer) => rowsOf(answer['data']).isEmpty
        ? const SizedBox.shrink()
        : PagedRows(
            first: answer,
            page: (page) => academy.trials(employee, page),
            line: (_) => const SizedBox.shrink(),
            row: (row) => TrialRow(row, onTap: tap('/workforce/academy/trials/${row['id']}')),
            together: (rows) => RowPanel(
              title: academySay(Strings.of(context), 'employee.tests'),
              children: [
                for (final row in rows)
                  TrialRow(row, onTap: tap('/workforce/academy/trials/${row['id']}')),
              ],
            ),
          ),
  );
}

/// One test in a list: when it was, who asked for it, and what came of it where that is news.
class TrialRow extends StatelessWidget {
  const TrialRow(this.trial, {super.key, this.onTap});

  final Json trial;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return EntryRow(
      name: momentOf(context, trial['asked_at']),
      about: together(strings, [
        academySay(strings, 'version', {'n': mapOf(trial['version'])['number']}),
        if (ownWords(strings, mapOrNull(trial['asked_by'])) case final who?) isolated(who),
        if (trial['is_whole'] != true && !isUnderWay(trial)) academySay(strings, 'trial.chosen'),
        ?wordOf(strings, trial['why']),
      ]),
      state: newsMark(strings, 'verdict', trial['verdict']),
      goesOn: onTap != null,
      onTap: onTap,
    );
  }
}
