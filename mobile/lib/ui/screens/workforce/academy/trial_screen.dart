/// One test in the invented company: each exercise as it went, what was not right with what was expected and what came,
/// and what the employee may use for it. What was not run neither passed nor failed. While it runs, the server says no
/// more than that it does, and so does this page.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart';
import '../parts/few_rows.dart';
import '../parts/moments.dart';
import '../parts/who.dart';
import '../people/employee_screen.dart' show LinkOrWords;
import '../workforce_page.dart';
import 'academy_drawings.dart';
import 'academy_words.dart';
import 'led_list.dart' show InFoot, LedPair;

class TrialScreen extends StatelessWidget {
  const TrialScreen(this.id, {super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.trial',
    auth: auth,
    filters: filters,
    regions: (context, office) => [
      RecordSection(
        missing: academySay(Strings.of(context), 'trial.gone'),
        load: () => AcademyRepository(office.desk).trial(id),
        builder: _parts,
      ),
    ],
  );

  Widget _parts(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'trial.$key');
    final isOn = isUnderWay(one);
    final (wrong, notRun, right) = (
      _those(one, 'wrong'),
      _those(one, 'not_run'),
      _those(one, 'right'),
    );
    final toEmployee = anywhere(
      context,
      '/workforce/academy/employees/${mapOf(one['employee'])['id']}',
      auth: auth,
      filters: filters,
    );
    Widget lead(Cuts? grip) => _Went(one, grip: grip, toEmployee: toEmployee);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        WhileUnderWay(isOn: isOn),
        Sides([
          if (isOn)
            LedPair(
              above: lead,
              below: (grip) => _Running(grip: grip),
            )
          else if (wrong.isNotEmpty)
            LedPair(
              above: lead,
              below: (grip) => _Wrong(wrong.first, grip: grip),
            )
          else
            LedPair(
              above: lead,
              below: (grip) => _Lets(one, grip: grip),
            ),
          if (!isOn && wrong.length > 1)
            Aside(
              RowPanel(
                title: word('wrongOnes'),
                children: [for (final answer in wrong.skip(1)) _Answer(answer, isOpen: true)],
              ),
            ),
          if (!isOn && wrong.isNotEmpty) Aside(_Lets(one)),
          if (!isOn && notRun.isNotEmpty)
            Aside(
              RowPanel(
                title: word('notRunOnes'),
                about: word('notRunNote'),
                children: [for (final answer in notRun) _Answer(answer)],
              ),
            ),
          if (!isOn && right.isNotEmpty)
            Aside(
              PanelOfFew(
                title: word('rightTitle'),
                rows: [for (final answer in right) _Answer(answer)],
              ),
            ),
          Aside(_about(context, one, toEmployee)),
        ]),
      ],
    );
  }

  Widget _about(BuildContext context, Json one, VoidCallback? toEmployee) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'trial.$key');

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Quiet(
            academySay(strings, 'trial.subtitle', {
              'n': mapOf(one['version'])['number'],
              'who': isolated(ownWords(strings, mapOrNull(one['asked_by'])) ?? ''),
              'when': momentOf(context, one['asked_at']),
            }),
          ),
          // The advice it was begun by, and the way back to it.
          if (mapOrNull(one['advice']) case final advice?)
            LinkOrWords(
              strings('workforce.parts.events.advised', {
                'advice': wordOf(strings, advice['kind']) ?? '',
              }),
              onTap: anywhere(context, advice['to'] as String?, auth: auth, filters: filters),
            ),
          Quiet(word('invented')),
          if (toEmployee != null) WayOn(word('toEmployee'), toEmployee),
        ],
      ),
    );
  }

  static List<Json> _those(Json one, String state) => [
    for (final answer in rowsOf(one['answers']))
      if (mapOf(answer['state'])['key'] == state) answer,
  ];
}

Went _wentOf(Json answer) => switch (mapOf(answer['state'])['key']) {
  'right' => Went.right,
  'wrong' => Went.wrong,
  _ => Went.notTried,
};

/// Whom it tested, how many of the exercises were right, and all of them side by side.
class _Went extends StatefulWidget {
  const _Went(this.one, {required this.toEmployee, this.grip});

  final Json one;
  final VoidCallback? toEmployee;
  final Cuts? grip;

  @override
  State<_Went> createState() => _WentState();
}

class _WentState extends State<_Went> {
  int? _held;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.one;
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'trial.$key', args);
    final isOn = isUnderWay(one);
    final counts = mapOf(one['counts']);
    final answers = isOn ? const <Json>[] : rowsOf(one['answers']);
    final (right, wrong, notRun) = (
      countIn(counts['right']),
      countIn(counts['wrong']),
      countIn(counts['not_run']),
    );
    final who = Somebody.from(one['employee']);
    final firstWrong = answers.indexWhere((answer) => _wentOf(answer) == Went.wrong);
    final at = _held ?? (firstWrong < 0 ? 0 : firstWrong);
    int points(Json answer, {required bool areRight}) =>
        rowsOf(answer['points']).where((point) => (point['right'] == true) == areRight).length;

    return Tile(
      rank: Rank.lead,
      grip: widget.grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.teal,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              WhoLine(one['employee'], onTap: widget.toEmployee, size: 44),
              if (isOn)
                Text(
                  wordOf(strings, one['verdict']) ?? word('running'),
                  style: context.type.headlineMedium,
                )
              else
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '$right',
                      semanticsLabel: '${word('right')}: $right',
                      style: FigureSize.lead.style(context),
                    ),
                    Quiet(word('ofAll', {'n': right + wrong + notRun})),
                    if (wrong > 0 || notRun > 0)
                      Quiet(
                        together(strings, [
                          if (wrong > 0) '${word('wrong')}: $wrong',
                          if (notRun > 0) '${word('notRun')}: $notRun',
                        ]),
                      ),
                    newsMark(strings, 'verdict', one['verdict']),
                    if (one['ran_out'] == true && one['holds_until'] != null)
                      WarnLine(word('ranOut', {'day': dayOf(context, one['holds_until'])})),
                  ],
                ),
              if (answers.isNotEmpty)
                WentStrip(
                  [
                    for (final answer in answers)
                      (
                        went: _wentOf(answer),
                        right: points(answer, areRight: true),
                        wrong: points(answer, areRight: false),
                      ),
                  ],
                  chosen: at,
                  onChoose: (at) => setState(() => _held = at),
                ),
              if (answers.isNotEmpty)
                InFoot(
                  widget.grip,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        written(wordOf(strings, answers[at]['title']) ?? ''),
                        style: context.type.titleSmall,
                      ),
                      newsMark(strings, 'answer', answers[at]['state']),
                    ],
                  ),
                )
              else if (who != null && widget.grip != null)
                const SizedBox(height: 52),
            ],
          ),
        ),
      ),
    );
  }
}

/// It works on the exercises now, and nobody has to wait here for it.
class _Running extends StatelessWidget {
  const _Running({this.grip});

  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(academySay(strings, 'trial.runsNow'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              ProseText(academySay(strings, 'trial.runningBody'), style: context.type.titleMedium),
              Quiet(strings('workforce.phone.academy.leave')),
            ],
          );
        },
      ),
    );
  }
}

/// What it may use for this test and what stays closed to it, and how long that holds.
class _Lets extends StatelessWidget {
  const _Lets(this.one, {this.grip});

  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'trial.$key', args);
    final (may, not) = (rowsOf(one['covers']), rowsOf(one['skills_not_covered']));
    final isWhole = one['is_whole'] == true;
    final why = wordOf(strings, one['why']);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(word(isWhole ? 'lets' : 'everyThing'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              if (!isWhole)
                ProseText(word('chosen'), style: context.type.titleMedium)
              else ...[
                if (may.isEmpty)
                  ProseText(
                    academySay(strings, 'employee.nothingYet'),
                    style: context.type.titleMedium,
                  )
                else
                  InHue(
                    (hues) => hues.teal,
                    child: NamesHeld([for (final skill in may) namedWord(strings, skill)]),
                  ),
                if (not.isNotEmpty) ...[
                  Quiet(word('stillOpen')),
                  NamesHeld([for (final skill in not) namedWord(strings, skill)], isHeld: false),
                ],
              ],
              if (why != null) Quiet(why),
              if (isWhole && may.isNotEmpty && not.isNotEmpty) Quiet(word('notPassed')),
              // That it ran out stands under the result itself.
              if (one['holds_until'] case final Object day when one['ran_out'] != true)
                Quiet(word('until', {'day': dayOf(context, day)})),
            ],
          );
        },
      ),
    );
  }
}

/// The first exercise that was not right, with what was expected beside what came.
class _Wrong extends StatelessWidget {
  const _Wrong(this.answer, {this.grip});

  final Json answer;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      block: (hues) => hues.coral,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(academySay(strings, 'trial.wrongOnes'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              Text(written(wordOf(strings, answer['title']) ?? ''), style: context.type.titleLarge),
              Quiet(
                together(strings, [
                  if (answer['skill'] != null) namedWord(strings, answer['skill']),
                  wordOf(strings, answer['kind']),
                ]),
              ),
              _Looked(answer),
            ],
          );
        },
      ),
    );
  }
}

/// One exercise of the test, with what was looked at behind it.
class _Answer extends StatelessWidget {
  const _Answer(this.one, {this.isOpen = false});

  final Json one;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final points = rowsOf(one['points']);

    return FoldRow(
      name: written(wordOf(strings, one['title']) ?? ''),
      about: together(strings, [
        if (one['skill'] != null) namedWord(strings, one['skill']),
        wordOf(strings, one['kind']),
      ]),
      figureText: points.isEmpty
          ? null
          : '${points.where((point) => point['right'] == true).length} / ${points.length}',
      isOpen: isOpen,
      within: (context) => _Looked(one),
    );
  }
}

/// Why it went so, each thing that was compared with what was expected and what came, the wrong ones first, and how the
/// right answer is worked out.
class _Looked extends StatelessWidget {
  const _Looked(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'trial.$key');
    final points = rowsOf(one['points']);
    final wrong = [
      for (final point in points)
        if (point['right'] != true) point,
    ];
    final right = [
      for (final point in points)
        if (point['right'] == true) point,
    ];
    String expected(Json point) =>
        standsThere(strings, point['expected'], point['expected_said']) ?? word('nothing');
    String got(Json point) =>
        standsThere(strings, point['got'], point['got_said']) ?? word('nothing');
    final reckoning = wordOf(strings, one['reckoning']) ?? '';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (wordOf(strings, one['why']) case final why?)
          ProseText(why, style: context.type.titleMedium),
        if (points.isEmpty) Quiet(word('noPoints')),
        for (final point in wrong)
          _Beside(wordOf(strings, point['what']) ?? '', expected: expected(point), got: got(point)),
        // What came as it was expected is said once.
        if (right.isNotEmpty) ...[
          // Beside something that was wrong it has to be said which of them were not.
          if (wrong.isNotEmpty) NewsMark(word('isRight'), news: News.good),
          Pairs([
            for (final point in right)
              (
                wordOf(strings, point['what']) ?? '',
                expected(point) == got(point)
                    ? got(point)
                    : '${word('expected')}: ${expected(point)}\n${word('got')}: ${got(point)}',
              ),
          ]),
        ],
        if (reckoning.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Quiet(word('reckoning')),
              ProseText(written(reckoning), style: context.type.bodyMedium),
            ],
          ),
      ],
    );
  }
}

/// One thing that was compared and did not hold: what was expected, and beside it what came.
class _Beside extends StatelessWidget {
  const _Beside(this.what, {required this.expected, required this.got});

  final String what;
  final String expected;
  final String got;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Widget side(String key, String said, IconData sign) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Quiet(academySay(strings, 'trial.$key')),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            Padding(padding: const EdgeInsets.only(top: 4), child: Icon(sign, size: 16)),
            Flexible(child: ProseText(said, style: context.type.titleMedium)),
          ],
        ),
      ],
    );

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Divider(height: 1, color: context.shades.text.withValues(alpha: 0.24)),
          const SizedBox(height: Space.one),
          Text(what, style: context.type.titleSmall),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Expanded(child: side('expected', expected, Signs.check)),
              Expanded(child: side('got', got, Signs.close)),
            ],
          ),
        ],
      ),
    );
  }
}
