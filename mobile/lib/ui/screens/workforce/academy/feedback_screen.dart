/// What people say of results: what waits for an answer, and what came of each remark. Whoever does not teach sees
/// their own. The result a remark is about stays as it was.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/questions.dart' show askInSteps;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_words.dart';
import 'exercise_form.dart';
import 'led_list.dart';

class FeedbackScreen extends StatefulWidget {
  const FeedbackScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrows them to: `state`, `order` and `deployment_id`.
  final Map<String, String> start;

  @override
  State<FeedbackScreen> createState() => _FeedbackScreenState();
}

class _FeedbackScreenState extends State<FeedbackScreen> {
  /// What the reader did not choose here, but came with.
  late Map<String, String> _about = {
    for (final name in const ['order', 'deployment_id']) name: ?widget.start[name],
  };

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.feedback',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      final strings = Strings.of(context);
      final about = office.stillFor(_about);

      return [
        LedList(
          key: ValueKey(about.length),
          academy: academy,
          states: 'feedback_states',
          start: widget.start['state'],
          isNarrowed: office.isNarrowed || about.isNotEmpty,
          none: academySay(strings, 'remarks.none'),
          ask: (narrowed, page) => academy.remarks({...about, ...narrowed}, page),
          cautions: (meta) => [
            if (about.isNotEmpty)
              Caution(
                title: strings('workforce.phone.academy.onlySome'),
                news: News.calm,
                sign: Signs.filter,
              ),
            if (mapOf(meta['may'])['teach'] == false)
              Caution(title: academySay(strings, 'remarks.mine'), news: News.calm, sign: Signs.eye),
          ],
          act: about.isEmpty
              ? null
              : WordLink(
                  strings('workforce.phone.academy.all'),
                  onPressed: () => setState(() => _about = const {}),
                ),
          draw: (context, rows, told) => _drawn(context, academy, rows, told.choices, told.line),
        ),
      ];
    },
  );

  Widget _drawn(
    BuildContext context,
    AcademyRepository academy,
    List<Json> rows,
    Json choices,
    Widget Function(int above) line,
  ) {
    final strings = Strings.of(context);
    bool waits(Json one) => mapOf(one['may'])['review'] == true;
    // The one that waits for this reader leads: one with words before one that is a word of praise alone.
    final first =
        rows.where((one) => waits(one) && one['reason'] != null).firstOrNull ??
        rows.where(waits).firstOrNull ??
        rows.first;
    Tap tap(BuildContext context) =>
        (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters);

    return Sides([
      LedPair(
        above: (grip) => _Said(first, tap: tap(context), grip: grip),
        below: (grip) => waits(first)
            ? _IsItRight(
                grip: grip,
                onAnswer: (page, {required accepts}) =>
                    _answer(page, academy, first, choices, accepts: accepts),
              )
            : _CameOfIt(first, tap: tap(context), grip: grip),
      ),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            line(1),
            if (rows.length > 1)
              RowPanel(
                children: [
                  for (final one in rows)
                    if (one['id'] != first['id'])
                      _RemarkRow(
                        one,
                        tap: tap(context),
                        act: waits(one)
                            ? PageAct.asking(
                                academySay(strings, 'remarks.answer'),
                                (page) => _answer(page, academy, one, choices),
                              )
                            : null,
                      ),
                ],
              ),
          ],
        ),
      ),
    ]);
  }

  /// One remark is answered on one sheet. Only an exercise needs the books beside it, and goes on in steps.
  /// [accepts] is what was answered on the page already.
  Future<void> _answer(
    BuildContext page,
    AcademyRepository academy,
    Json one,
    Json choices, {
    bool? accepts,
  }) async {
    final strings = Strings.of(page);
    String word(String key) => academySay(strings, 'remarks.act.$key');

    final becomes = await askedIn<String>(
      page,
      'remark ${one['id']}',
      title: word('title'),
      // The sheet covers the remark it is about, so its first words stand over what follows from it.
      body: [
        if (one['reason'] case final String said) '«${isolated(_begins(said))}»',
        word('body'),
      ].join('\n'),
      action: word('send'),
      held: {'accepts': accepts, 'text': one['right_answer']},
      boxes: const {
        'say_the_right_answer': 'text',
        'reads_like_an_order': 'text',
        'a_figure_is_read': 'text',
        'holds_a_secret': 'text',
        'too_long': 'text',
        'nobody_to_change': 'becomes',
        'say_which_terms': 'also',
        'also': 'also',
      },
      asks: (answers) => [
        FormAsk.own(
          'accepts',
          word('accepts'),
          required: true,
          (value, onChanged, error) => _Asked(
            word('accepts'),
            error: error,
            means: switch (value) {
              true => word('yesMeans'),
              false => word('noMeans'),
              _ => null,
            },
            child: Segments<bool?>(
              isWide: true,
              choices: [(true, strings('app.yes')), (false, strings('app.no'))],
              chosen: value as bool?,
              onChoose: onChanged,
            ),
          ),
        ),
        if (answers['accepts'] == true)
          FormAsk.own(
            'becomes',
            word('becomes'),
            required: true,
            (value, onChanged, error) => _Asked(
              word('becomes'),
              error: error,
              child: Choices<String>(
                choices: [
                  for (final choice in choicesOf(strings, choices['became']))
                    if (choice.$1 != 'terms' || one['employee'] != null) choice,
                ],
                chosen: value as String?,
                onChoose: onChanged,
              ),
            ),
          ),
        if (answers['accepts'] == true)
          switch (answers['becomes']) {
            'correction' => noteAsk('text', word('text'), hint: word('textHint')),
            'terms' => noteAsk('also', word('also'), hint: word('alsoHint')),
            'exercise' => FormAsk.own(
              'next',
              word('exercise'),
              (_, _, _) => QuietLine(word('exercise')),
            ),
            _ => null,
          },
        if (answers['accepts'] == false ||
            (answers['becomes'] != null && answers['becomes'] != 'exercise'))
          noteAsk('note', word('note'), required: false),
      ].nonNulls.toList(),
      send: (answers) async {
        final accepts = answers['accepts'] == true;
        final becomes = accepts ? '${answers['becomes']}' : 'nothing';
        if (becomes == 'exercise') return becomes;
        await academy.review(one, {
          'accepts': accepts,
          if (accepts) 'becomes': becomes,
          if (becomes == 'correction') 'text': answers['text'],
          if (becomes == 'terms') 'terms': {'also': answers['also']},
          'note': ?answers['note'],
        });

        return becomes;
      },
    );
    if (becomes == null || !page.mounted) return;
    if (becomes != 'exercise') return settledOn(page, word('done'));

    final skill = await askSkill(page, academy, academySay(strings, 'exercises.add'));
    if (skill == null || !page.mounted) return;
    await askInSteps(
      page,
      ExerciseForm(
        skill,
        auth: widget.auth,
        filters: widget.filters,
        fromRemark: _answersWith(one),
      ),
    );
  }

  /// Answers the remark with an exercise. Where somebody wrote meanwhile the form says so, and the second press goes
  /// with the remark as it stands by then.
  static Future<void> Function(AcademyRepository, Json) _answersWith(Json one) {
    var seen = one;

    return (academy, exercise) async {
      try {
        await academy.review(seen, {'accepts': true, 'becomes': 'exercise', 'exercise': exercise});
      } on ApiException catch (cause) {
        if (cause.status == 409) {
          final now = await academy.saidOf(idOf(mapOf(one['order'])['id']));
          seen = now.where((row) => row['id'] == one['id']).firstOrNull ?? seen;
        }
        rethrow;
      }
    };
  }
}

/// A question of the sheet with all its answers in sight, and what the chosen one means.
class _Asked extends StatelessWidget {
  const _Asked(this.question, {required this.child, this.means, this.error});

  final String question;
  final Widget child;
  final String? means;
  final String? error;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Text(question, style: context.type.titleSmall),
      child,
      if (means case final means?) Quiet(means),
      if (error case final error?)
        Text(
          error,
          style: context.type.bodySmall?.copyWith(color: Theme.of(context).colorScheme.error),
        ),
    ],
  );
}

String _toldBy(BuildContext context, Json one, String key, String who, String at) {
  final strings = Strings.of(context);

  return academySay(strings, 'remarks.$key', {
    'who': isolated(ownWords(strings, mapOrNull(one[who])) ?? ''),
    'when': momentOf(context, one[at]),
  });
}

/// The beginning of what somebody said, up to a whole word.
String _begins(String said) {
  final line = said.trim().replaceAll(RegExp(r'\s+'), ' ');
  if (line.length <= 90) return line;
  final cut = line.lastIndexOf(' ', 90);

  return '${line.substring(0, cut > 40 ? cut : 90)}…';
}

String _workOf(Strings strings, Json one) => isolated(
  '${mapOf(one['order'])['title'] ?? academySay(strings, 'lessons.act.noTitle', {'n': one['result_id']})}',
);

/// What somebody said, in their own words, and of whose result: the words large, the face they are about, and at the
/// foot whose words they are.
class _Said extends StatelessWidget {
  const _Said(this.one, {required this.tap, this.grip});

  final Json one;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'remarks.$key');
    final isKept = one['is_kept'] == true;
    final who = Somebody.from(one['employee']);
    final by = Somebody.from(one['said_by']);
    final said = one['reason'] as String?;

    return Tile(
      title: word('said'),
      beside: said == null
          ? null
          : Builder(builder: (context) => newsMark(strings, 'said', one['verdict'])),
      block: (hues) => hues.orchid,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: Text(
                said ?? wordOf(strings, one['verdict']) ?? '',
                textDirection: said == null ? null : directionOf(said),
                textAlign: readersEdge(context),
                style: context.type.headlineMedium,
              ),
            ),
            if (one['right_answer'] case final String right)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Quiet(word('right')),
                  ProseText(written(right), style: context.type.bodyLarge),
                ],
              ),
            if (isKept)
              Quiet(word('closed'))
            else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  if (who != null) WhoFace(who, size: 56, isMarked: false),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (who != null)
                          Text(isolated(who.name(strings)), style: context.type.titleMedium),
                        if (who?.title(strings) case final title?) Quiet(isolated(title)),
                        Quiet(_workOf(strings, one)),
                        if (one['step'] != null) Quiet(word('step')),
                        if (one['result_id'] != null)
                          if (tap('/workforce/results/${one['result_id']}') case final open?)
                            WayOn(word('result'), open),
                      ],
                    ),
                  ),
                ],
              ),
            InFoot(
              grip,
              child: Row(
                spacing: Space.two,
                children: [
                  if (by != null) WhoFace(by, size: 32),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (by != null)
                          Text(isolated(by.name(strings)), style: context.type.titleSmall),
                        Quiet(momentOf(context, one['said_at'])),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// What waits for whoever teaches: whether it is right, with what follows from either answer under it.
class _IsItRight extends StatelessWidget {
  const _IsItRight({required this.onAnswer, this.grip});

  final Future<void> Function(BuildContext page, {required bool accepts}) onAnswer;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'remarks.act.$key');

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(word('accepts'));
          final answers = [
            for (final (accepts, label, means) in [
              (true, strings('app.yes'), word('yesMeans')),
              (false, strings('app.no'), word('noMeans')),
            ])
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Act(
                    label,
                    isWide: true,
                    kind: accepts ? ActKind.main : ActKind.usual,
                    onPressed: () => onAnswer(context, accepts: accepts),
                  ),
                  Quiet(means),
                ],
              ),
          ];

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              if (MediaQuery.textScalerOf(context).scale(1) > 1.3)
                ...answers
              else
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [for (final one in answers) Expanded(child: one)],
                ),
            ],
          );
        },
      ),
    );
  }
}

/// What came of a remark: what it became, the word that went back, and the way to what was made of it.
class _CameOfIt extends StatelessWidget {
  const _CameOfIt(this.one, {required this.tap, this.grip});

  final Json one;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(
            academySay(strings, 'remarks.became'),
            beside: newsMark(strings, 'feedback', one['state']),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              ..._cameOf(context, one, tap),
            ],
          );
        },
      ),
    );
  }
}

/// The same for a piece and for a row: what it became leads, then the word of whoever answered, then the ways on.
List<Widget> _cameOf(BuildContext context, Json one, Tap tap) {
  final strings = Strings.of(context);
  String word(String key) => academySay(strings, 'remarks.$key');

  return [
    if (mapOf(one['state'])['key'] == 'open' && mapOf(one['may'])['review'] != true)
      Quiet(academySay(strings, 'say.doneNext')),
    if (wordOf(strings, one['became']) case final became?)
      ProseText(became, style: context.type.titleMedium),
    if (one['review_note'] case final String note)
      ProseText(written(note), style: context.type.bodyLarge),
    if (one['reviewed_at'] != null)
      Quiet(_toldBy(context, one, 'answeredBy', 'reviewed_by', 'reviewed_at')),
    for (final (key, to) in [
      if (one['knowledge_id'] != null) ('toMemory', '/workforce/memory/${one['knowledge_id']}'),
      if (one['new_version_id'] != null)
        ('toVersion', '/workforce/studio/versions/${one['new_version_id']}'),
      if (one['exercise_id'] != null) ('toExercise', '/workforce/academy/exercises'),
    ])
      if (tap(to) case final open?) WayOn(word(key), open),
  ];
}

/// One of the others by its own words, with the face it is about; what came of it lies under it.
class _RemarkRow extends StatelessWidget {
  const _RemarkRow(this.one, {required this.tap, this.act});

  final Json one;
  final Tap tap;

  /// Answering it, for whoever may.
  final PageAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'remarks.$key');
    final isKept = one['is_kept'] == true;
    final isOpen = mapOf(one['state'])['key'] == 'open';
    final who = Somebody.from(one['employee']);
    final said = one['reason'] as String?;
    final verdict = wordOf(strings, one['verdict']);

    return FoldRow(
      name: said == null ? verdict ?? '' : isolated(said),
      about: together(strings, [
        if (said != null) verdict,
        if (isKept) word('closed') else if (who != null) isolated(who.name(strings)),
        if (!isOpen) wordOf(strings, one['became']) ?? wordOf(strings, one['state']),
      ]),
      lead: who == null ? null : WhoFace(who, size: 40, isMarked: false),
      state: isOpen ? newsMark(strings, 'feedback', one['state']) : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (one['right_answer'] case final String right) ...[
            Quiet(word('right')),
            ProseText(written(right), style: context.type.bodyLarge),
          ],
          if (!isKept)
            if (who?.title(strings) case final title?) Quiet(isolated(title)),
          if (!isKept) Quiet(_workOf(strings, one)),
          if (one['step'] != null) Quiet(word('step')),
          Quiet(_toldBy(context, one, 'saidBy', 'said_by', 'said_at')),
          if (!isKept && one['result_id'] != null)
            if (tap('/workforce/results/${one['result_id']}') case final open?)
              WayOn(word('result'), open),
          if (!isOpen) ...[
            Row(
              spacing: Space.three,
              children: [
                Expanded(child: Text(word('became'), style: context.type.titleSmall)),
                newsMark(strings, 'feedback', one['state']),
              ],
            ),
          ],
          ..._cameOf(context, one, tap),
          if (act case final act?) ActBar(firm: false, first: act),
        ],
      ),
    );
  }
}
