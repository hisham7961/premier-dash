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
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show yesNoAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/questions.dart' show askInSteps;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'academy_words.dart';
import 'exercise_form.dart';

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
      String word(String key) => academySay(strings, 'remarks.$key');
      final about = office.stillFor(_about);

      return [
        QuietLine(word('subtitle')),
        if (about.isNotEmpty)
          LinkLine(
            strings('workforce.phone.academy.all'),
            () => setState(() => _about = const {}),
            below: QuietLine(strings('workforce.phone.academy.onlySome')),
          ),
        AsyncSection<Json>(
          load: academy.choices,
          rows: 6,
          panel: true,
          builder: (context, choices) => CenterList(
            key: ValueKey(about.length),
            title: academySay(strings, 'pages.feedback'),
            start: {'state': ?widget.start['state']},
            filters: [
              FormAsk.choice(
                'state',
                strings('workforce.academy.state'),
                choicesOf(strings, choices['feedback_states']),
              ),
            ],
            isNarrowed: office.isNarrowed || about.isNotEmpty,
            notes: (answer) => [
              if (mapOf(mapOf(answer['meta'])['may'])['teach'] == false) word('mine'),
            ],
            ask: (narrowed, page) => academy.remarks({...about, ...narrowed}, page),
            none: (_, {required isNarrowed}) =>
                isNarrowed ? academySay(strings, 'nothingFits') : word('none'),
            row: (row) => _RemarkRow(
              row,
              tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
              act: mapOf(row['may'])['review'] == true
                  ? _answer(strings, academy, row, choices)
                  : null,
            ),
          ),
        ),
      ];
    },
  );

  /// One remark is answered on one sheet. Only an exercise needs the books beside it, and goes on in steps.
  PageAct _answer(Strings strings, AcademyRepository academy, Json one, Json choices) {
    String word(String key) => academySay(strings, 'remarks.act.$key');

    return PageAct.asking(academySay(strings, 'remarks.answer'), (page) async {
      final becomes = await askedIn<String>(
        page,
        'remark ${one['id']}',
        title: word('title'),
        body: word('body'),
        action: word('send'),
        held: {'text': one['right_answer']},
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
          yesNoAsk(strings, 'accepts', word('accepts'), required: true),
          if (answers['accepts'] == true)
            FormAsk.choice('becomes', word('becomes'), [
              for (final choice in choicesOf(strings, choices['became']))
                if (choice.$1 != 'terms' || one['employee'] != null) choice,
            ], required: true),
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
          if (answers['accepts'] != null &&
              (answers['accepts'] == false || answers['becomes'] != 'exercise'))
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
    });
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

class _RemarkRow extends StatelessWidget {
  const _RemarkRow(this.one, {required this.tap, this.act});

  final Json one;
  final Tap tap;

  /// Answering it, for whoever may.
  final PageAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'remarks.$key', args);
    String told(String key, String who, String at) => word(key, {
      'who': isolated(ownWords(strings, mapOrNull(one[who])) ?? ''),
      'when': momentOf(context, one[at]),
    });
    final isKept = one['is_kept'] == true;
    final theme = Theme.of(context).textTheme;
    final ways = [
      for (final (key, id, to) in [
        ('result', isKept ? null : one['result_id'], '/workforce/results/'),
        ('toMemory', one['knowledge_id'], '/workforce/memory/'),
        ('toVersion', one['new_version_id'], '/workforce/studio/versions/'),
      ])
        if (id != null)
          if (tap('$to$id') case final open?) (word(key), open),
      if (one['exercise_id'] != null)
        if (tap('/workforce/academy/exercises') case final open?) (word('toExercise'), open),
    ];

    return RowTile(
      title: isKept
          ? word('closed')
          : isolated(
              '${mapOf(one['order'])['title'] ?? academySay(strings, 'lessons.act.noTitle', {'n': one['result_id']})}',
            ),
      chips: [markFor(strings, 'said', one['verdict']), markFor(strings, 'feedback', one['state'])],
      children: [
        if (one['reason'] case final String reason)
          ProseText(written(reason), style: theme.bodyMedium),
        if (one['right_answer'] case final String right) ...[
          Text(word('right'), style: theme.bodySmall),
          ProseText(written(right), style: theme.bodyMedium),
        ],
        if (one['step'] != null) QuietLine(word('step')),
        QuietLine(told('saidBy', 'said_by', 'said_at')),
        if (one['employee'] != null) WhoLine(one['employee'], size: 28),
        if (wordOf(strings, one['became']) case final became?)
          ProseText('${word('became')}: $became', style: theme.bodyMedium),
        if (one['review_note'] case final String note)
          ProseText(written(note), style: theme.bodyMedium),
        if (one['reviewed_at'] != null) QuietLine(told('answeredBy', 'reviewed_by', 'reviewed_at')),
        for (final (label, open) in ways) LinkLine(label, open),
        if (act != null) ActBar(first: act),
      ],
    );
  }
}
