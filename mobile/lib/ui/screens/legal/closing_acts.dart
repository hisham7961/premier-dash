/// What may be done to one closing period, each as the form it opens.
library;

import 'package:material_ui/material_ui.dart' show BuildContext;

import '../../../data/closing_repository.dart';
import '../../../data/file_source.dart' show ChosenFile;
import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'case_acts.dart' show sheetOf;
import 'choosing.dart' show yesNoAsk;
import 'common_asks.dart' show today;
import 'form_asks.dart' show bothAsks;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

extension Closings on Desk {
  ClosingRepository get closing => ClosingRepository(auth.api);
}

/// What was written, without the boxes that were left empty.
Json _written(Json answers, List<String> names) => {
  for (final name in names)
    if ('${answers[name] ?? ''}'.trim().isNotEmpty) name: '${answers[name]}'.trim(),
};

/// A period is opened in one company's books, by its length and any day inside it.
FormSheet openPeriodSheet(Strings strings, Desk desk, Json catalogue) {
  final books = [
    for (final company in desk.filters.available)
      if (desk.filters.companyIds.isEmpty || desk.filters.companyIds.contains(company.id)) company,
  ];
  String said(String key) => strings('legal.closing.open.$key');

  return FormSheet(
    title: said('title'),
    action: said('action'),
    held: {
      if (books.length == 1) 'company_id': '${books.single.id}',
      'scope': 'month',
      'as_of': _lastMonth(),
    },
    asks: (_) => [
      if (books.length > 1)
        FormAsk.choice('company_id', strings('legal.closing.company'), [
          for (final company in books) ('${company.id}', company.displayName, null),
        ], required: true),
      FormAsk.choice('scope', said('scope'), [
        for (final row in rowsOf(catalogue['scopes']))
          ('${row['scope']}', inLanguage(strings, row['label'], row['label_ar']) ?? '', null),
      ], required: true),
      FormAsk.day('as_of', said('day'), hint: said('dayHint'), required: true),
    ],
    send: (answers) => desk.closing.open({
      'company_id': int.tryParse('${answers['company_id']}'),
      'scope': answers['scope'],
      'as_of': answers['as_of'],
    }),
  );
}

/// The first day of the month that has just ended, which is the one most often closed.
String _lastMonth() {
  final now = DateTime.parse('${today}T00:00:00Z');

  return isoDay(DateTime.utc(now.year, now.month - 1));
}

/// The acts on [one], a period as last read.
class ClosingActs {
  ClosingActs(this.context, this.desk, this.one) : strings = Strings.of(context);

  final BuildContext context;
  final Strings strings;
  final Desk desk;
  final Json one;

  int get _id => idOf(one['id']);
  ClosingRepository get _api => desk.closing;
  Json get _may => mapOf(one['may']);
  Json? get _waiting => mapOrNull(one['waiting']);

  SigningActs get signing => SigningActs(
    strings,
    'legal.closing.signing',
    ask: (stage) => _api.ask(_id, stage),
    decide: (stage, body) => _api.decide(_id, stage, body),
  );

  // ─── Signing ───

  /// The one thing this period waits for from this reader, or null.
  RecordAct? get next {
    if (_waiting case final request? when request['may_decide'] == true) {
      return request['overtaken'] == true
          ? null
          : signing.signing('${request['stage']}', '${request['digest']}');
    }

    return switch (stageToAsk(one)) {
      final stage? when nothingHolds(one) => signing.asking(stage),
      _ => null,
    };
  }

  /// What else may be done about how it stands.
  List<RecordAct> get others => [
    if (_waiting case final request? when request['may_decide'] == true)
      signing.sendingBack('${request['stage']}', '${request['digest']}')
    else if (_may['reopen'] == true)
      reopen,
  ];

  RecordAct get reopen {
    String said(String key) => strings('legal.closing.signing.$key');

    return RecordAct.asking(
      said('reopen'),
      () => FormSheet(
        title: said('reopen'),
        action: said('reopen'),
        body: said('reopenBody'),
        danger: true,
        asks: (_) => [FormAsk.words('reason', said('whyReopen'), required: true, lines: 3)],
        send: (answers) => _api.reopen(_id, '${answers['reason']}'.trim()),
      ),
    );
  }

  /// Offers the people who may review it, by name.
  RecordAct get nameReviewer {
    final named = mapOrNull(mapOf(mapOf(one['readiness'])['approval'])['reviewer']);
    String said(String key) => strings('legal.closing.signing.$key');

    return RecordAct(
      said(named == null ? 'nameOne' : 'change'),
      () => sheetOf(
        context,
        () => _api.reviewers(_id),
        (people) => FormSheet(
          title: said('nameOne'),
          action: said('nameOne'),
          held: {if (named != null) 'reviewer': '${named['id']}'},
          asks: (_) => [
            FormAsk.choice('reviewer', said('reviewer'), [
              for (final person in people)
                (
                  '${person['id']}',
                  '${person['name']}',
                  person['name'] == person['sign_in'] ? null : '${person['sign_in']}',
                ),
            ], hint: said('nobodyNote')),
          ],
          send: (answers) => _api.nameReviewer(_id, int.tryParse('${answers['reviewer']}')),
        ),
      ),
    );
  }

  // ─── The work ───

  /// The form a step is marked as done on.
  FormSheet complete(Json step) {
    String said(String key) => strings('legal.closing.work.$key');

    return FormSheet(
      title: inLanguage(strings, step['label'], step['label_ar']) ?? '',
      action: said('markDone'),
      body: inLanguage(strings, step['evidence'], step['evidence_ar']),
      asks: (_) => [
        FormAsk.words('evidence_reference', said('reference'), hint: said('referenceHint')),
        FormAsk.words('note', said('note'), lines: 2),
      ],
      send: (answers) => _api.complete(
        _id,
        '${step['key']}',
        _written(answers, const ['evidence_reference', 'note']),
      ),
    );
  }

  FormSheet undo(Json step) => FormSheet(
    title: strings('legal.closing.work.undoTitle'),
    action: strings('legal.closing.work.undo'),
    body: strings('legal.closing.work.undoBody'),
    send: (_) => _api.undo(_id, '${step['key']}'),
  );

  RecordAct get askFor {
    String said(String key) => strings('legal.closing.missing.$key');

    return RecordAct.asking(
      said('ask'),
      () => FormSheet(
        title: said('ask'),
        action: said('action'),
        held: const {'without': false},
        asks: (_) => [
          ...bothAsks(strings, 'subject', said('subject'), required: true),
          ...bothAsks(strings, 'affects', said('affects'), required: true),
          FormAsk.words('requested_from', said('from')),
          FormAsk.day('due_on', said('due')),
          yesNoAsk(strings, 'without', said('blocking'), required: true),
        ],
        send: (answers) => _api.askFor(_id, {
          ..._written(answers, const [
            'subject',
            'subject_ar',
            'affects',
            'affects_ar',
            'requested_from',
            'due_on',
          ]),
          // Asked the way a person decides it: whether the period can do without the answer.
          'blocking': answers['without'] != true,
        }),
      ),
    );
  }

  List<RecordAct> settle(Json question) {
    String said(String key) => strings('legal.closing.missing.$key');
    final title = inLanguage(strings, question['subject'], question['subject_ar']) ?? '';
    RecordAct act(String status, String label, String asked, {String? body, bool quiet = false}) =>
        RecordAct.asking(
          label,
          () => FormSheet(
            title: title,
            action: label,
            body: body,
            asks: (_) => [FormAsk.words('answer', asked, required: status == 'answered', lines: 3)],
            send: (answers) => _api.settle(idOf(question['id']), {
              'status': status,
              ..._written(answers, const ['answer']),
            }),
          ),
          quiet: quiet,
        );

    return [
      act('answered', said('answer'), said('answerLabel')),
      act('withdrawn', said('withdraw'), said('why'), body: said('withdrawBody'), quiet: true),
    ];
  }

  // ─── What the checks found ───

  RecordAct explain(Json finding) {
    String said(String key) => strings('legal.closing.checks.$key');
    final given = mapOrNull(finding['explanation']);

    return RecordAct.asking(
      said(given == null ? 'explain' : 'changeIt'),
      () => FormSheet(
        title: said('explainTitle'),
        action: said('explain'),
        body: said('explainBody'),
        held: {'explanation': (given ?? mapOf(finding['explained_before']))['explanation']},
        asks: (_) => [FormAsk.words('explanation', said('explanation'), required: true, lines: 4)],
        send: (answers) => _api.explain(_id, '${finding['key']}', {
          'finding_digest': finding['finding_digest'],
          'explanation': '${answers['explanation']}'.trim(),
        }),
      ),
    );
  }

  RecordAct withdraw(Json finding) {
    String said(String key) => strings('legal.closing.checks.$key');

    return RecordAct.asking(
      said('withdraw'),
      () => FormSheet(
        title: said('withdrawTitle'),
        action: said('withdraw'),
        body: said('withdrawBody'),
        send: (_) => _api.withdrawExplanation(_id, '${finding['key']}'),
      ),
      quiet: true,
    );
  }

  // ─── The documents ───

  /// The steps a document can be for, by what they are called.
  List<Json> get _steps => rowsOf(mapOf(mapOf(one['readiness'])['checklist'])['items']);

  String stepName(Object? key) {
    if (key == null) return strings('legal.closing.documents.anyStep');
    final step = _steps.where((row) => row['key'] == key).firstOrNull;

    return inLanguage(strings, step?['label'], step?['label_ar']) ?? '$key';
  }

  /// Asks for a file, of the kinds the server says it takes, and which step it is for.
  RecordAct get attach {
    String said(String key) => strings('legal.closing.documents.$key');

    return RecordAct(
      said('attach'),
      () => sheetOf(
        context,
        _api.catalogue,
        (answer) => FormSheet(
          title: said('attach'),
          action: said('attach'),
          held: const {'step': ''},
          asks: (_) => [
            FormAsk.file('file', strings('legal.document.upload.file'), [
              for (final kind in listOf(mapOf(answer['meta'])['accepted_extensions'])) '$kind',
            ], required: true),
            FormAsk.choice('step', said('step'), [
              ('', said('anyStep'), null),
              for (final step in _steps) ('${step['key']}', stepName(step['key']), null),
            ]),
          ],
          send: (answers) =>
              _api.attach(_id, answers['file'] as ChosenFile, answers['step'] as String?),
        ),
      ),
    );
  }

  RecordAct remove(Json document) {
    String said(String key) => strings('legal.closing.documents.$key');

    return RecordAct.asking(
      said('remove'),
      () => FormSheet(
        title: said('removeTitle'),
        action: said('remove'),
        body: said('removeBody'),
        danger: true,
        send: (_) => _api.detach(idOf(document['id'])),
      ),
      quiet: true,
    );
  }
}
