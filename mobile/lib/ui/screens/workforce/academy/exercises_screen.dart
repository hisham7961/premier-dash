/// The exercises this office set itself, and what its employees have to know: which exercises and papers belong
/// together, and for whom. The books every exercise is worked out from stand here as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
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
  final _foot = FootActs();
  bool _maySet = false;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  Future<Json> _heard(Future<Json> asked) async {
    final answer = await asked;
    final may = mapOf(mapOf(answer['meta'])['may'])['teach'] == true;
    if (mounted && may != _maySet) setState(() => _maySet = may);

    return answer;
  }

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
    foot: FootBar(_foot),
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      final strings = Strings.of(context);
      String word(String key) => academySay(strings, 'exercises.$key');

      return [
        SaysItsActs(
          _foot,
          acts: [
            if (_maySet) ...[
              PageAct.asking(word('add'), (page) async {
                final skill = await askSkill(page, academy, word('add'));
                if (skill == null || !page.mounted) return;
                await askInSteps(
                  page,
                  ExerciseForm(skill, auth: widget.auth, filters: widget.filters),
                );
              }),
              _write(word('addCurriculum'), _curriculumForm()),
            ],
          ],
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              QuietLine(word('subtitle')),
              CenterList(
                title: academySay(strings, 'pages.exercises'),
                isNarrowed: office.isNarrowed,
                notes: (_) => [word('ownNote')],
                ask: (_, page) => _heard(academy.exercises(page)),
                none: (_, {required isNarrowed}) => word('none'),
                row: (row) => _ExerciseRow(
                  row,
                  acts: _acts(strings, academy, 'exercises', row, _exerciseForm),
                ),
              ),
              CenterList(
                title: word('curricula'),
                isNarrowed: office.isNarrowed,
                notes: (_) => [word('curriculaNote')],
                ask: (_, page) => _heard(academy.curricula(page)),
                none: (_, {required isNarrowed}) => word('curriculaNone'),
                row: (row) => _CurriculumRow(
                  row,
                  tap: _tap,
                  acts: _acts(strings, academy, 'curricula', row, _curriculumForm),
                ),
              ),
              PracticeBooks(academy),
            ],
          ),
        ),
      ];
    },
  );
}

class _ExerciseRow extends StatelessWidget {
  const _ExerciseRow(this.one, {required this.acts});

  final Json one;
  final List<PageAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'exercises.$key');

    return RowTile(
      title: isolated('${one['title']}'),
      chips: [markFor(strings, 'state', one['state'])],
      lines: [
        ...aboutOwn(strings, one, [namedWord(strings, one['skill']), wordOf(strings, one['kind'])]),
        if (one['feedback_id'] != null) word('fromRemark'),
        if (mapOf(one['state'])['key'] == 'draft') word('draftWaits'),
      ],
      quiet: one['ended_at'] != null,
      acts: acts,
      children: [
        RightAnswer(
          title: word('expects'),
          asked: rowsOf(one['asked']),
          points: rowsOf(one['expects']),
          reckoning: '${one['reckoning'] ?? ''}',
        ),
      ],
    );
  }
}

class _CurriculumRow extends StatelessWidget {
  const _CurriculumRow(this.one, {required this.acts, required this.tap});

  final Json one;
  final List<PageAct> acts;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'exercises.$key');
    String called(Json its) => switch (its['title']) {
      final String title => isolated(title),
      final both => isolated(wordOf(strings, both) ?? ''),
    };
    String? those(String key, String of) => switch (rowsOf(one[of])) {
      [] => null,
      final rows => '${word(key)}: ${together(strings, [for (final its in rows) called(its)])}',
    };

    return RowTile(
      title: called(one),
      chips: [markFor(strings, 'state', one['state'])],
      lines: [
        ...aboutOwn(strings, one),
        for (final point in rowsOf(one['knows'])) '• ${isolated(wordOf(strings, point) ?? '')}',
        those('itsExercises', 'exercises'),
        those('first', 'comes_first'),
        if (one['papers_closed_to_you'] case final num closed when closed > 0)
          academyMany(strings, 'exercises.papersClosed', closed),
        if (one['holds_days'] case final num days) academyMany(strings, 'exercises.holds', days),
        if (mapOf(one['state'])['key'] == 'draft') word('draftWaits'),
      ],
      quiet: one['ended_at'] != null,
      acts: acts,
      children: [
        for (final paper in rowsOf(one['materials']))
          if (tap('/workforce/academy/materials/${paper['id']}') case final open?)
            LinkLine(isolated('${paper['title']}'), open),
      ],
    );
  }
}
