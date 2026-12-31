/// What a person does about a case from a sheet: opens it, corrects the draft, says what happened
/// next, ties it to a risk or to the decision it contests, and marks its privileged papers.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'form_asks.dart';
import 'paper_pieces.dart';
import 'risk_acts.dart';

const caseTypes = ['violation', 'dispute', 'claim', 'objection', 'appeal', 'proceeding'];

/// These contest something, and have to say what.
const _contesting = ['objection', 'appeal'];
const forums = ['authority', 'court', 'arbitration', 'between_the_parties'];
const sides = ['brought_by_us', 'brought_against_us'];
const caseStages = [
  'draft',
  'lodged',
  'under_review',
  'pleadings',
  'hearing_set',
  'awaiting_decision',
  'decided',
  'settled',
  'withdrawn',
  'lapsed',
];
const _over = ['decided', 'settled', 'withdrawn', 'lapsed'];

/// Nobody files these. They are found, or they arise.
const _neverFiled = ['violation', 'dispute'];

const _lines = 3;

CasesRepository casesOf(Desk desk) => CasesRepository(desk.auth.api, desk.listed);

/// The next step against a decision: an objection to what an authority found, an appeal from
/// anything later.
String contestOf(Json one) => one['type'] == 'violation' ? 'objection' : 'appeal';

/// A case or a risk by its title, or that its title is withheld.
String caseName(Strings strings, Json row) => switch (titleOf(strings, row)) {
  null => strings('legal.risk.titleWithheld'),
  final title => written(title),
};

String caseKind(Strings strings, Json one) => strings('legal.risk.caseType.${one['type']}');

/// Which side we are on, and against whom where that is known.
String sideOf(Strings strings, Json one) => one['counterparty'] == null
    ? strings('legal.risk.casePosture.${one['posture']}')
    : strings('legal.case.sideWith.${one['posture']}', {'name': named(one['counterparty'])});

/// Where it is heard: by its name, by the authority on file, or by the kind of place it is.
String heardBy(Strings strings, Json one) => switch (one['forum_name']) {
  null =>
    inLanguage(strings, one['authority'], one['authority_ar']) ??
        strings('legal.risk.caseForumKind.${one['forum']}'),
  final name => isolated('$name'),
};

/// A stage in its own words. The colour only tells a case that is running from one that is not.
class StageChip extends StatelessWidget {
  const StageChip(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) => StatusChip(
    Strings.of(context)('legal.risk.caseStage.${one['stage']}'),
    tone: one['is_closed'] == true || one['stage'] == 'draft'
        ? null
        : toneColor(context, Urgency.info),
  );
}

/// What the form of a case offers: the places and the people, and what a case can contest.
typedef CaseChoices = ({List<Json> places, List<Json> people, List<Json> cases, List<Json> risks});

Future<CaseChoices> caseChoices(Desk desk) async {
  final [places, people, cases, risks] = await Future.wait([
    placesOnFile(desk.auth.api),
    desk.holders('risk_corrective_action'),
    casesOf(desk).list(const {}).then((answer) => rowsOf(answer['data'])),
    risksOf(desk).list(const {}).then((answer) => rowsOf(answer['data'])),
  ]);

  return (places: places, people: people, cases: cases, risks: risks);
}

List<Choice> _contestedCases(Strings strings, List<Json> cases, {Object? except}) => [
  for (final one in cases)
    if (one['id'] != except) ('case:${one['id']}', caseName(strings, one), caseKind(strings, one)),
];

/// What is seldom put right in a case, or what few people can say at once: it stands behind one line with what it is set to.
List<AskFold> caseFolds(Strings strings) => [
  (
    name: strings('legal.risk.form.inFull'),
    asks: const {
      'description',
      'description_ar',
      'title',
      'title_ar',
    }.difference({strings.isArabic ? 'title_ar' : 'title'}),
  ),
  (
    name: strings('legal.case.form.where'),
    asks: const {'forum', 'forum_name', 'authority_id', 'jurisdiction_id', 'reference', 'filed_on'},
  ),
];

/// The words of a case, its title in the language of the reader first.
List<FormAsk> caseWords(Strings strings) => [
  ...bothAsks(strings, 'title', strings('legal.case.form.title'), required: true),
  ...bothAsks(
    strings,
    'description',
    strings('legal.case.form.about'),
    required: true,
    lines: _lines,
  ),
];

/// Opens a case as a draft, or corrects the [draft]. [known] is what a new one is already known to
/// be, such as an objection to the decision on screen, whose name is [about] then.
FormSheet caseSheet(
  Strings strings,
  Desk desk,
  CaseChoices choices, {
  Json? draft,
  Json known = const {},
  String? title,
  String? about,
}) {
  final one = draft ?? known;
  const words = [
    'title',
    'title_ar',
    'description',
    'description_ar',
    'type',
    'posture',
    'forum',
    'forum_name',
    'counterparty',
    'reference',
    'action_deadline',
  ];
  const numbers = ['jurisdiction_id', 'responsible_user_id'];
  final held = {
    for (final name in words) name: ?one[name],
    for (final name in numbers)
      if (one[name] != null) name: '${one[name]}',
    if (one['contests_case_id'] != null) 'contests': 'case:${one['contests_case_id']}',
  };

  /// Only what the questions on show were answered with.
  Json body(Json answers) {
    final contests = _contesting.contains(answers['type'])
        ? '${answers['contests'] ?? ''}'.split(':')
        : const <String>[];
    final named = answers['forum'] != 'between_the_parties';

    return {
      ...saidOf(answers, [
        for (final name in words)
          if (name != 'forum_name' || named) name,
      ]),
      ...numbersOf(answers, numbers),
      if (contests case [final kind, final id]) 'contests_${kind}_id': int.tryParse(id),
    };
  }

  final when = [
    FormAsk.day(
      'action_deadline',
      strings('legal.case.form.deadline'),
      hint: strings('legal.case.form.deadlineHint'),
    ),
    FormAsk.choice(
      'responsible_user_id',
      strings('legal.risk.form.responsible'),
      peopleChoices(choices.people),
    ),
  ];

  return FormSheet(
    title: title ?? strings(draft == null ? 'legal.case.open' : 'legal.case.form.revise'),
    about: draft == null ? about : caseName(strings, draft),
    follows: strings('legal.case.form.intro'),
    folds: caseFolds(strings),
    action: strings(draft == null ? 'legal.case.form.save' : 'app.save'),
    held: held,
    asks: (answers) => [
      FormAsk.choice(
        'type',
        strings('legal.case.form.kind'),
        worded(caseTypes, (one) => strings('legal.risk.caseType.$one')),
        required: true,
      ),
      FormAsk.choice(
        'posture',
        strings('legal.case.side'),
        worded(sides, (one) => strings('legal.risk.casePosture.$one')),
        required: true,
      ),
      FormAsk.words('counterparty', strings('legal.case.form.counterparty')),
      if (_contesting.contains(answers['type']))
        FormAsk.choice(
          'contests',
          strings('legal.case.form.contests'),
          [
            ..._contestedCases(strings, choices.cases, except: draft?['id']),
            // A draft's link to a penalty is kept as it is: only which case it contests can be
            // corrected.
            if (draft == null)
              for (final risk in choices.risks)
                ('risk:${risk['id']}', caseName(strings, risk), strings('legal.case.penaltyStep')),
          ],
          hint: strings('legal.case.form.contestsHint'),
          required: true,
        ),
      // Of a draft the words are there; of a new case they are asked for before the day and the person.
      ...caseWords(strings).take(draft == null ? 4 : 1),
      if (draft != null) ...when,
      if (draft != null) ...caseWords(strings).skip(1),
      FormAsk.choice(
        'forum',
        strings('legal.case.form.forum'),
        worded(forums, (one) => strings('legal.risk.caseForumKind.$one')),
        required: true,
      ),
      if (answers['forum'] != null && answers['forum'] != 'between_the_parties')
        FormAsk.words('forum_name', strings('legal.case.form.forumName'), required: true),
      FormAsk.words('reference', strings('legal.case.reference')),
      FormAsk.choice(
        'jurisdiction_id',
        strings('legal.risk.place'),
        placeChoices(strings, choices.places),
      ),
      if (draft == null) ...when,
    ],
    send: (answers) async {
      final said = body(answers);
      if (draft == null) return casesOf(desk).open(said);

      await casesOf(desk).revise(idOf(draft['id']), {
        // An emptied box is an answer: it says there is none.
        for (final name in body(held).keys)
          if (!name.startsWith('contests_')) name: null,
        // Nor does it go on contesting what an objection did, once it is something else.
        if (_contesting.contains(draft['type']) && !_contesting.contains(answers['type']))
          'contests_case_id': null,
        ...said,
      });

      return true;
    },
  );
}

/// What happened next in a case: the stage it has reached, and what has to be on record with it. A
/// day already on record is not asked for again.
FormSheet moveCaseSheet(Strings strings, Desk desk, Json one) {
  bool filing(Object? stage) =>
      one['filed_on'] == null &&
      !_neverFiled.contains(one['type']) &&
      const {'lodged', 'decided'}.contains(stage);

  return FormSheet(
    title: strings('legal.case.move.title'),
    about: caseName(strings, one),
    follows: strings('legal.case.move.body'),
    action: strings('legal.case.move.save'),
    held: {
      for (final name in const ['reference', 'hearing_on', 'action_deadline']) name: ?one[name],
    },
    asks: (answers) {
      final stage = answers['stage'];

      return [
        FormAsk.choice(
          'stage',
          strings('legal.case.move.stage'),
          worded(listOf(one['may_move_to']), (stage) => strings('legal.risk.caseStage.$stage')),
          required: true,
        ),
        if (filing(stage)) ...[
          FormAsk.day('filed_on', strings('legal.case.move.filedOn'), required: true),
          FormAsk.words('reference', strings('legal.case.reference')),
        ],
        if (stage == 'hearing_set')
          FormAsk.day('hearing_on', strings('legal.case.move.hearingOn'), required: true),
        if (stage == 'decided') ...[
          FormAsk.day('decision_on', strings('legal.case.move.decidedOn'), required: true),
          FormAsk.words('decision_document', strings('legal.case.move.document')),
          ...bothAsks(
            strings,
            'decision_summary',
            strings('legal.case.move.summary'),
            required: true,
            lines: _lines,
          ),
        ],
        if (stage != null && !_over.contains(stage))
          FormAsk.day(
            'action_deadline',
            strings('legal.case.move.deadline'),
            hint: strings('legal.case.move.deadlineHint'),
          ),
      ];
    },
    send: (answers) async {
      final stage = answers['stage'];

      await casesOf(desk).move(idOf(one['id']), {
        ...saidOf(answers, [
          'stage',
          if (filing(stage)) ...['filed_on', 'reference'],
          if (stage == 'hearing_set') 'hearing_on',
          if (stage == 'decided') ...[
            'decision_on',
            'decision_document',
            'decision_summary',
            'decision_summary_ar',
          ],
          if (!_over.contains(stage)) 'action_deadline',
        ]),
        // A deadline that was taken away is an answer: there is none any more.
        if (!_over.contains(stage) &&
            one['action_deadline'] != null &&
            answers['action_deadline'] == null)
          'action_deadline': null,
      });

      return true;
    },
  );
}

FormSheet tieRiskSheet(Strings strings, Desk desk, Json one, List<Json> risks) => FormSheet(
  title: strings('legal.case.link.title'),
  about: caseName(strings, one),
  action: strings('legal.case.link.save'),
  asks: (_) => [
    FormAsk.choice('legal_risk_id', strings('legal.case.link.risk'), [
      for (final risk in risks) ('${risk['id']}', caseName(strings, risk), null),
    ], required: true),
    FormAsk.choice(
      'link',
      strings('legal.case.link.how'),
      worded(const [
        'concerns',
        'contests_penalty',
        'arose_from',
      ], (one) => strings('legal.risk.caseRiskLink.$one')),
      required: true,
    ),
    FormAsk.words('note', strings('legal.case.link.note'), lines: _lines),
  ],
  send: (answers) async {
    await casesOf(desk).tieRisk(idOf(one['id']), {
      ...numbersOf(answers, const ['legal_risk_id']),
      ...saidOf(answers, const ['link', 'note']),
    });

    return true;
  },
);

FormSheet contestSheet(Strings strings, Desk desk, Json one, List<Json> cases) => FormSheet(
  title: strings('legal.case.contest.title'),
  about: caseName(strings, one),
  action: strings('legal.case.contest.save'),
  asks: (_) => [
    FormAsk.choice(
      'contested',
      strings('legal.case.form.contests'),
      _contestedCases(strings, cases, except: one['id']),
      required: true,
    ),
  ],
  send: (answers) async {
    await casesOf(desk)
        .contest(idOf(one['id']), int.parse('${answers['contested']}'.split(':').last));

    return true;
  },
);

// ─── Privileged papers ───

FormSheet markPaperSheet(Strings strings, Desk desk, Json one, List<Json> papers) => FormSheet(
  title: strings('legal.case.papers.mark'),
  about: caseName(strings, one),
  body: strings('legal.case.papers.markBody'),
  action: strings('legal.case.papers.marking'),
  asks: (_) => [
    FormAsk.choice('document', strings('legal.case.papers.choose'), [
      for (final paper in papers) ('${paper['id']}', caseName(strings, paper), null),
    ], required: true),
    FormAsk.words('reason', strings('legal.case.papers.reason'), required: true, lines: _lines),
  ],
  send: (answers) => casesOf(desk).markPaper(int.parse('${answers['document']}'), {
    'reason': '${answers['reason']}'.trim(),
    'legal_case_id': idOf(one['id']),
  }),
);

FormSheet liftPaperSheet(Strings strings, Desk desk, Json paper) => FormSheet(
  title: strings('legal.case.papers.liftTitle'),
  about: caseName(strings, paper),
  body: strings('legal.case.papers.liftBody'),
  action: strings('legal.case.papers.lift'),
  asks: (_) => [
    FormAsk.words('reason', strings('legal.case.papers.liftReason'), required: true, lines: _lines),
  ],
  send: (answers) async {
    await casesOf(desk).liftPaper(idOf(paper['id']), {'reason': '${answers['reason']}'.trim()});

    return true;
  },
);
