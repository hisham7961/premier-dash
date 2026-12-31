/// The exercises this office set itself, and what its employees have to know: which exercises and papers belong
/// together, and for whom. The books every exercise is worked out from stand here as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show directionOf, isolated, readersEdge;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../legal/searched_list.dart' show PagedRows;
import '../parts/questions.dart' show askInSteps;
import '../workforce_page.dart';
import 'academy_words.dart';
import 'curriculum_form.dart';
import 'exercise_form.dart';
import 'practice_books.dart';
import 'settle_acts.dart';

class ExercisesScreen extends StatefulWidget {
  const ExercisesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ExercisesScreen> createState() => _ExercisesScreenState();
}

class _ExercisesScreenState extends State<ExercisesScreen> {
  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  PageAct _write(String label, Widget form) =>
      PageAct.asking(label, (page) => askInSteps(page, form));

  Widget _exerciseForm({Json? change, Json? replaces}) => ExerciseForm(
    '${mapOf((change ?? replaces)?['skill'])['key']}',
    auth: widget.auth,
    filters: widget.filters,
    change: change,
    replaces: replaces,
  );

  Widget _curriculumForm({Json? change, Json? replaces}) => CurriculumForm(
    auth: widget.auth,
    filters: widget.filters,
    change: change,
    replaces: replaces,
  );

  List<PageAct> _acts(
    Strings strings,
    AcademyRepository academy,
    String where,
    Json one,
    Widget Function({Json? change, Json? replaces}) form,
  ) {
    final may = mapOf(one['may']);
    String word(String key) => academySay(strings, 'exercises.act.$key');

    return [
      if (may['approve'] == true) approveAct(strings, academy, where, one),
      if (may['change'] == true) _write(word('change'), form(change: one)),
      if (may['replace'] == true) _write(word('replace'), form(replaces: one)),
      if (may['end'] == true) endAct(strings, academy, where, one),
    ];
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.exercises',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);

      return [
        AsyncSection<(Json, Json)>(
          rows: 6,
          panel: true,
          load: () => (academy.exercises(1), academy.curricula(1)).wait,
          builder: (context, told) => _parts(context, academy, told.$1, told.$2),
        ),
        PracticeBooks(academy),
      ];
    },
  );

  Widget _parts(BuildContext context, AcademyRepository academy, Json exercises, Json curricula) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'exercises.$key');
    bool maySet(Json answer) => mapOf(mapOf(answer['meta'])['may'])['teach'] == true;
    final first = _leads(rowsOf(exercises['data']));
    final add = maySet(exercises)
        ? ActBar(
            // Where nothing was set yet it is the one step there is.
            firm: first == null,
            first: PageAct.asking(word('add'), (page) async {
              final skill = await askSkill(page, academy, word('add'));
              if (skill == null || !page.mounted) return;
              await askInSteps(
                page,
                ExerciseForm(skill, auth: widget.auth, filters: widget.filters),
              );
            }),
          )
        : null;
    final collect = maySet(curricula)
        ? ActBar(firm: false, first: _write(word('addCurriculum'), _curriculumForm()))
        : null;

    return Sides([
      if (first == null)
        Tile(
          rank: Rank.lead,
          child: Blank(
            title: word('none'),
            body: word('ownNote'),
            act: add == null ? null : IntrinsicWidth(child: add),
          ),
        )
      else
        _InFull(first, acts: _acts(strings, academy, 'exercises', first, _exerciseForm)),
      if (first != null)
        PagedRows(
          first: exercises,
          page: academy.exercises,
          line: (_) => const SizedBox.shrink(),
          row: (_) => const SizedBox.shrink(),
          together: (rows) => _Others(
            [
              for (final row in rows)
                if (row['id'] != first['id']) row,
            ],
            add: add,
            acts: (one) => _acts(strings, academy, 'exercises', one, _exerciseForm),
          ),
        ),
      Aside(
        PagedRows(
          first: curricula,
          page: academy.curricula,
          line: (_) => const SizedBox.shrink(),
          row: (_) => const SizedBox.shrink(),
          empty: Tile(
            title: word('curricula'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Text(word('curriculaNone'), style: context.type.bodyLarge),
                Quiet(word('curriculaNote')),
                ?collect,
              ],
            ),
          ),
          together: (rows) => RowPanel(
            title: word('curricula'),
            foot: collect,
            children: [
              for (final (at, row) in rows.indexed)
                _Curriculum(
                  row,
                  tap: _tap,
                  isOpen: at == 0,
                  acts: _acts(strings, academy, 'curricula', row, _curriculumForm),
                ),
            ],
          ),
        ),
      ),
    ]);
  }

  /// The one that waits for this reader leads, and the first in use where none does.
  static Json? _leads(List<Json> rows) =>
      rows.where((one) => mapOf(one['may'])['approve'] == true).firstOrNull ??
      rows.where((one) => one['ended_at'] == null).firstOrNull ??
      rows.firstOrNull;
}

/// What a line of something of the office agrees on: for whom, which version, and what is to be known of its approval.
List<Widget> _known(Strings strings, Json one, [List<String?> says = const []]) => [
  for (final line in aboutOwn(strings, one, says)) Quiet(line),
];

/// One exercise as somebody checks it: the question, and gripping into it its one right answer with how that was
/// worked out, and the approval under both.
class _InFull extends StatelessWidget {
  const _InFull(this.one, {required this.acts});

  final Json one;
  final List<PageAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final waits = mapOf(one['may'])['approve'] == true;

    Widget asked([Cuts? grip]) => Tile(
      title: academySay(strings, 'pages.exercises'),
      beside: Builder(builder: (context) => newsMark(strings, 'state', one['state'])),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Text(
              '${one['title']}',
              textDirection: directionOf('${one['title']}'),
              textAlign: readersEdge(context),
              style: context.type.headlineMedium,
            ),
            if (rowsOf(one['asked']) case final asked when asked.isNotEmpty)
              Quiet(
                '${academySay(strings, 'exercises.asked')}: ${together(strings, [for (final it in asked) '${wordOf(strings, it['name']) ?? ''} (${standsThere(strings, it['is'], it['said']) ?? ''})'])}',
              ),
            // The foot of the piece keeps half of its width where the next one grips into it.
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [Quiet(namedWord(strings, one['skill'])), Quiet(forWhom(strings, one))],
              ),
            ),
          ],
        ),
      ),
    );

    Widget answer([Cuts? grip]) => Tile(
      rank: waits ? Rank.signal : Rank.usual,
      block: waits ? null : (hues) => hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(academySay(strings, 'exercises.expects'));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              RightAnswer(
                size: FigureSize.high,
                points: rowsOf(one['expects']),
                reckoning: '${one['reckoning'] ?? ''}',
              ),
              if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1)),
              Quiet(_told(strings, one)),
            ],
          );
        },
      ),
    );

    return Gripping.isFor(context)
        ? Gripping(above: asked, below: answer)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [asked(), answer()],
          );
  }
}

/// What is to be known of one before it is relied on, one after another.
String _told(Strings strings, Json one) => [
  if (mapOf(one['state'])['key'] == 'draft') academySay(strings, 'exercises.draftWaits'),
  if (one['by_one_person'] == true) academySay(strings, 'onePerson'),
  if (one['waits_for_another'] == true) academySay(strings, 'anotherApproves'),
  if (one['feedback_id'] != null) academySay(strings, 'exercises.fromRemark'),
  if (one['ended_why'] case final String why)
    why == 'replaced' ? academySay(strings, 'replaced') : isolated(why),
  together(strings, [
    ?wordOf(strings, one['kind']),
    academySay(strings, 'version', {'n': one['version']}),
  ]),
].join(' ');

/// The others, each with its right answer at the end of its line.
class _Others extends StatelessWidget {
  const _Others(this.rows, {required this.acts, this.add});

  final List<Json> rows;
  final List<PageAct> Function(Json one) acts;
  final Widget? add;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (rows.isEmpty) {
      return add == null
          ? const SizedBox.shrink()
          : Tile(
              padding: const EdgeInsets.symmetric(horizontal: Space.five, vertical: Space.three),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [Quiet(academySay(strings, 'exercises.ownNote')), add!],
              ),
            );
    }

    return RowPanel(
      title: strings('workforce.phone.academy.others'),
      about: academySay(strings, 'exercises.ownNote'),
      foot: add,
      children: [
        for (final one in rows)
          FoldRow(
            name: isolated('${one['title']}'),
            about: together(strings, [namedWord(strings, one['skill']), forWhom(strings, one)]),
            state: mapOf(one['state'])['key'] == 'approved'
                ? null
                : newsMark(strings, 'state', one['state']),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                RightAnswer(
                  asked: rowsOf(one['asked']),
                  points: rowsOf(one['expects']),
                  reckoning: '${one['reckoning'] ?? ''}',
                ),
                if (_told(strings, one) case final said when said.isNotEmpty) Quiet(said),
                if (acts(one) case final its when its.isNotEmpty)
                  ActBar(first: its.first, others: its.sublist(1), firm: false),
              ],
            ),
          ),
      ],
    );
  }
}

/// Something somebody has to know, as the points it is made of, with the papers and the exercises that belong to it.
class _Curriculum extends StatelessWidget {
  const _Curriculum(this.one, {required this.acts, required this.tap, required this.isOpen});

  final Json one;
  final List<PageAct> acts;
  final Tap tap;
  final bool isOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'exercises.$key');
    String called(Json its) => switch (its['title']) {
      final String title => isolated(title),
      final both => isolated(wordOf(strings, both) ?? ''),
    };
    final state = mapOf(one['state'])['key'];

    return FoldRow(
      name: called(one),
      about: together(strings, [
        forWhom(strings, one),
        academySay(strings, 'version', {'n': one['version']}),
      ]),
      state: state == 'approved' ? null : newsMark(strings, 'state', one['state']),
      isOpen: isOpen || state == 'draft',
      within: (context) => InHue(
        (hues) => hues.teal,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final point in rowsOf(one['knows'])) Point(isolated(wordOf(strings, point) ?? '')),
            for (final (key, of) in const [('itsExercises', 'exercises'), ('first', 'comes_first')])
              if (rowsOf(one[of]) case final rows when rows.isNotEmpty)
                Quiet('${word(key)}: ${together(strings, [for (final its in rows) called(its)])}'),
            for (final paper in rowsOf(one['materials']))
              if (tap('/workforce/academy/materials/${paper['id']}') case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(isolated('${paper['title']}'), onPressed: open),
                )
              else
                Quiet(isolated('${paper['title']}')),
            if (one['papers_closed_to_you'] case final num closed when closed > 0)
              Quiet(academyMany(strings, 'exercises.papersClosed', closed)),
            if (one['holds_days'] case final num days)
              Quiet(academyMany(strings, 'exercises.holds', days)),
            ..._known(strings, one).skip(1),
            if (state == 'draft') Quiet(word('draftWaits')),
            if (acts.isNotEmpty)
              ActBar(first: acts.first, others: acts.sublist(1), firm: state == 'draft'),
          ],
        ),
      ),
    );
  }
}
