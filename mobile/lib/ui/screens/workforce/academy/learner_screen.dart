/// One AI employee in the academy: what it may do because it passed for it, what it has to know, how each exercise
/// went, and its earlier tests. A test runs on the server, so this page can be left while one is under way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList;
import '../../strategy/parts/record.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/said_mark.dart' show SaidMark;
import '../parts/who.dart';
import '../quality/advised.dart';
import '../studio/studio_parts.dart' show factOr, linesCard;
import '../workforce_page.dart';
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
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.academyEmployee',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      askAdvice(context, office.desk, widget.advice);

      return [
        if (adviceIn(office.desk) case final told?) told.reasons(Strings.of(context)),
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
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'employee.$key', args);
    final (version, trial, underWay) = (
      mapOf(one['version']),
      mapOrNull(one['trial']),
      mapOrNull(one['under_way']),
    );
    final isDraft = version['state'] == 'draft';
    final curriculum = mapOf(one['curriculum']);
    final skills = rowsOf(one['skills']);
    final toStudio = isDraft ? _tap('/workforce/studio?change=${widget.id}') : null;

    return SaysItsActs(
      _foot,
      acts: [
        if (mapOf(one['may'])['try'] == true && !isDraft && underWay == null)
          PageAct.taking(word(trial == null ? 'test' : 'testAgain'), (page) async {
            final begun = await academy.test(widget.id, version['id']);
            await advice?.done();
            if (page.mounted) await SectionedPage.refresh(page);
            _tap('/workforce/academy/trials/${begun['id']}')?.call();

            return null;
          }),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          WhileUnderWay(isOn: underWay != null),
          if (underWay != null)
            NoteBox(
              tone: Urgency.info,
              title: wordOf(strings, underWay['state']),
              lines: [word('running'), strings('workforce.phone.academy.leave')],
              action: switch (_tap('/workforce/academy/trials/${underWay['id']}')) {
                final open? => LinkLine(academySay(strings, 'pages.trial'), open),
                null => null,
              },
            ),
          linesCard(word('holds'), [
            WhoLine(one['employee']),
            HoldsOf(one, says: saysOf(strings, one)),
            if (trial != null)
              if (_tap('/workforce/academy/trials/${trial['id']}') case final open?)
                LinkLine(word('seeTest'), open),
            if (toStudio != null) LinkLine(word('toStudio'), toStudio),
          ]),
          RowsCard(
            title: word('exercises'),
            note: word('exercisesNote'),
            rows: [
              for (final part in skills)
                _ofSkill(strings, mapOf(part['skill']), rowsOf(part['exercises'])),
            ],
          ),
          if (rowsOf(one['gates']) case final gates when gates.isNotEmpty)
            RowsCard(
              title: word('gates'),
              note: word('gatesNote'),
              rows: [_group(strings, null, gates)],
            ),
          AddedByOffice(rowsOf(curriculum['added']), tap: _tap),
          SectionCard(
            title: word('about'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ?factOr(word('role'), namedWord(strings, curriculum['role'])),
                ?factOr(word('version'), '${version['number'] ?? ''}'),
                if (curriculum['holds_days'] case final num days)
                  ?factOr(word('holdsFor'), academyMany(strings, 'employee.days', days)),
                ?factOr(word('count'), '${mapOf(curriculum['counts'])['exercises'] ?? ''}'),
              ],
            ),
          ),
          CenterList(
            title: word('tests'),
            ask: (_, page) => academy.trials(widget.id, page),
            none: (_, {required isNarrowed}) => word('testsNone'),
            row: (row) => TrialRow(row, onTap: _tap('/workforce/academy/trials/${row['id']}')),
          ),
        ],
      ),
    );
  }

  Widget _ofSkill(Strings strings, Json skill, List<Json> exercises) => exercises.isEmpty
      ? RowTile(
          title: namedWord(strings, skill),
          lines: [academySay(strings, 'employee.noSkillExercise')],
        )
      : _group(strings, namedWord(strings, skill), exercises);

  /// With its name where it stands beside others, and how far it is.
  Widget _group(Strings strings, String? title, List<Json> exercises) {
    final right = exercises.where((one) => _went(one) == 'right').length;
    final wasTried = exercises.any((one) => one['last'] != null);

    final progress = academySay(strings, 'employee.${wasTried ? 'progress' : 'progressNone'}', {
      'right': right,
      'of': exercises.length,
    });

    return Folded(
      title: title ?? progress,
      subtitle: title == null ? null : QuietLine(progress),
      // What went wrong is what somebody opens this page for.
      open: exercises.any((one) => _went(one) == 'wrong'),
      children: [for (final one in exercises) _ExerciseLine(one)],
    );
  }

  static Object? _went(Json one) => mapOf(mapOf(one['last'])['state'])['key'];
}

/// Why what holds for it holds, or why nothing does.
List<String> saysOf(Strings strings, Json one) {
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
    if (version['state'] == 'draft') word('draft'),
  ];
}

class _ExerciseLine extends StatelessWidget {
  const _ExerciseLine(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'employee.$key');
    final last = mapOrNull(one['last']);

    return Padding(
      padding: const EdgeInsetsDirectional.only(top: 8, bottom: 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          ProseText(written(wordOf(strings, one['title']) ?? '')),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              if (last == null)
                SaidMark(word('last.none'), Signal.none, Signs.help)
              else
                markFor(strings, 'answer', last['state']),
              if (one['is_of_the_office'] == true) StateChip(word('ofOffice'), Signal.none),
            ],
          ),
          if (wordOf(strings, last?['why']) case final why?) QuietLine(why),
          RightAnswer(
            title: word('expects'),
            points: rowsOf(one['expects']),
            reckoning: wordOf(strings, one['reckoning']) ?? '',
          ),
        ],
      ),
    );
  }
}

/// One test in a list: what came of it, who asked for it and when.
class TrialRow extends StatelessWidget {
  const TrialRow(this.trial, {super.key, this.onTap});

  final Json trial;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowTile(
      title: academySay(strings, 'trial.subtitle', {
        'n': mapOf(trial['version'])['number'],
        'who': isolated(ownWords(strings, mapOrNull(trial['asked_by'])) ?? ''),
        'when': momentOf(context, trial['asked_at']),
      }),
      chips: [markFor(strings, 'verdict', trial['verdict'])],
      lines: [
        if (trial['is_whole'] != true && !isUnderWay(trial)) academySay(strings, 'trial.chosen'),
        wordOf(strings, trial['why']),
      ],
      onTap: onTap,
    );
  }
}
