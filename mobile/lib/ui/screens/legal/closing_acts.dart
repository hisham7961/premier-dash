/// What may be done to one closing period, each as the form it opens.
library;

import 'package:material_ui/material_ui.dart' show BuildContext;

import '../../../core/formats.dart';
import '../../../data/closing_repository.dart';
import '../../../data/file_source.dart' show ChosenFile;
import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart' show isolated, written;
import 'act_sheet.dart';
import 'choosing.dart' show yesNoAsk;
import 'common_asks.dart' show today;
import 'form_asks.dart' show bothAsks, sheetOf;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

extension Closings on Desk {
  ClosingRepository get closing => ClosingRepository(auth.api);
}

const _signing = 'legal.closing.signing';

/// What each waiting decision is called when it is signed, and what signing it says.
const _signedAs = {
  'review': ('doReview', 'reviewBody'),
  'approval': ('doApproval', 'approvalBody'),
  'second_approval': ('doSecond', 'approvalBody'),
  'reopening': ('doReopening', 'reopeningBody'),
  'second_reopening': ('doReopening', 'reopeningBody'),
};

/// What follows when a signature is taken back, by what it was put to.
const _takenBack = {
  'legal.closing_period.review': '$_signing.takeBackReview',
  'legal.closing_period.approve': '$_signing.takeBackApproval',
  'legal.closing_period.reopen': '$_signing.takeBackReopening',
  'legal.closing_exception.accept': 'legal.closing.exceptions.takeBackBody',
};

/// What was written, without the boxes that were left empty.
Json _written(Json answers, List<String> names) => {
  for (final name in names)
    if ('${answers[name] ?? ''}'.trim().isNotEmpty) name: '${answers[name]}'.trim(),
};

/// A set of books a period can be opened in, and how the request names it.
typedef BooksToClose = ({String key, String name, Json of});

/// The books being looked at that this reader prepares, [meta] being what came with the list of periods.
/// A permission for one company opens no period in another. A company that is not on Odoo is none of
/// those chosen at the top, so its books are always among them.
List<BooksToClose> booksToOpen(Strings strings, Desk desk, Json meta) => [
  for (final company in desk.filters.available)
    if (listOf(meta['may_open_for']).contains(company.id) &&
        (desk.filters.companyIds.isEmpty || desk.filters.companyIds.contains(company.id)))
      (key: '${company.id}', name: company.displayName, of: {'company_id': company.id}),
  for (final entity in rowsOf(meta['may_open_own_books_of']))
    (
      key: ownBooksOf(entity['id']),
      name: nameOf(strings, entity) ?? '',
      of: {'legal_entity_id': entity['id']},
    ),
];

/// What tells an entity's own books from a company's, which are told by their number.
String ownBooksOf(Object? entity) => 'own $entity';

/// A period is opened in one of these [books], by its length and any day inside it.
FormSheet openPeriodSheet(Strings strings, Desk desk, List<BooksToClose> books, Json catalogue) {
  String said(String key) => strings('legal.closing.open.$key');

  return FormSheet(
    title: said('title'),
    action: said('action'),
    body: said('body'),
    held: {
      if (books.length == 1) 'book': books.single.key,
      'scope': 'month',
      'as_of': _lastMonth(),
    },
    asks: (_) => [
      if (books.length > 1)
        FormAsk.choice('book', strings('legal.closing.company'), [
          for (final book in books) (book.key, isolated(book.name), null),
        ], required: true),
      FormAsk.choice('scope', said('scope'), [
        for (final row in rowsOf(catalogue['scopes']))
          ('${row['scope']}', inLanguage(strings, row['label'], row['label_ar']) ?? '', null),
      ], required: true),
      FormAsk.day('as_of', said('day'), hint: said('dayHint'), required: true),
    ],
    send: (answers) => desk.closing.open({
      ...books.firstWhere((book) => book.key == answers['book']).of,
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
  bool get _isYear => one['scope'] == 'year';

  /// The days that are closed in it, by which a window names it.
  String? get _period =>
      Formats(strings.locale.languageCode).range('${one['period_start']}', '${one['period_end']}');
  String _signs(String key) => strings('$_signing.$key');

  // ─── Signing ───

  /// The one thing this period waits for from this reader, or null.
  RecordAct? get next {
    if (_waiting case final request?
        when request['may_decide'] == true && request['overtaken'] != true) {
      return sign(request);
    }

    // One that was overtaken can be asked again as the period stands: that replaces it.
    return switch (stageToAsk(one)) {
      final stage? when nothingHolds(one) => _ask(stage),
      _ => null,
    };
  }

  /// What else may be done about how it stands. Turning a request down signs nothing, so it is open to
  /// somebody whose yes would not count.
  List<RecordAct> get others => [
    if (_waiting case final request?
        when request['may_decide'] == true || request['may_send_back'] == true)
      turnDown(request),
    if (_may['reopen'] == true) reopen,
  ];

  RecordAct _ask(String stage) {
    final name = _signs(stage == 'review' ? 'askReview' : 'askApproval');

    return RecordAct.asking(
      name,
      () => FormSheet(
        title: name,
        action: name,
        body: [
          _signs('${stage}Asked'),
          if (stage == 'approval' && _isYear) _signs('yearAsked'),
        ].join(' '),
        send: (_) => _api.ask(_id, stage),
      ),
      primary: true,
    );
  }

  /// Signs what [request] was asked about, and nothing it has become since.
  RecordAct sign(Json request) {
    final stage = '${request['stage']}';
    final (name, body) = _signedAs[stage]!;
    // What approving does to the books: nothing in Odoo, and in a company's own no more entry is taken.
    final effect = body == 'approvalBody'
        ? _signs(one['company_id'] == null ? 'locksOwn' : 'locksNothing')
        : null;

    return RecordAct.asking(
      _signs(name),
      () => FormSheet(
        title: _signs(name),
        action: _signs(name),
        body: [_signs(stage == 'approval' && _isYear ? 'yearBody' : body), ?effect].join(' '),
        asks: (_) => signatureAsks(strings, _signing),
        send: (answers) => _decide(request, signatureOf(answers), agrees: true),
      ),
      primary: true,
    );
  }

  /// Sends the period back to work, or leaves an approved one as it is.
  RecordAct turnDown(Json request) {
    final reopens = '${request['stage']}'.endsWith('reopening');
    final name = _signs(reopens ? 'refuseReopening' : 'sendBack');

    return RecordAct.asking(
      name,
      () => FormSheet(
        title: name,
        action: name,
        body: _signs(reopens ? 'refuseReopeningBody' : 'sendBackBody'),
        asks: (_) => [
          FormAsk.words(
            'note',
            _signs(reopens ? 'whyRefuse' : 'whyBack'),
            required: true,
            lines: 3,
          ),
        ],
        send: (answers) => _decide(request, _written(answers, const ['note']), agrees: false),
      ),
    );
  }

  /// A review and a first approval are decided on the period. The rest are decided where every request
  /// is.
  Future<bool> _decide(Json request, Json typed, {required bool agrees}) {
    final stage = '${request['stage']}';
    final seen = {'seen_digest': request['digest'], ...typed};

    return stage == 'review' || stage == 'approval'
        ? _api.decide(_id, stage, {'decision': agrees ? 'approve' : 'refuse', ...seen})
        : _api.answer(idOf(request['id']), seen, agrees: agrees);
  }

  /// Takes back the signature with that number. [about] is what it was put to.
  RecordAct takeBack(int signature, Object? about) => RecordAct.asking(
    _signs('takeBack'),
    () => FormSheet(
      title: _signs('takeBack'),
      about: _period,
      action: _signs('takeBack'),
      body: strings(_takenBack['$about']!),
      danger: true,
      asks: (_) => [FormAsk.words('reason', _signs('whyTakeBack'), required: true, lines: 3)],
      send: (answers) => _api.takeBack(signature, '${answers['reason']}'.trim()),
    ),
    quiet: true,
  );

  bool mayTakeBack(Json signature) => listOf(_may['take_back']).contains(signature['id']);

  /// Asks two approvers for it. Until both have agreed the period stays approved.
  RecordAct get reopen => RecordAct.asking(
    _signs('reopen'),
    () => FormSheet(
      title: _signs('reopen'),
      about: _period,
      action: _signs('reopen'),
      body: _signs('reopenBody'),
      danger: true,
      asks: (_) => [FormAsk.words('reason', _signs('whyReopen'), required: true, lines: 3)],
      send: (answers) => _api.reopen(_id, '${answers['reason']}'.trim()),
    ),
  );

  /// Offers the people who may review it, by name.
  RecordAct get nameReviewer {
    final named = mapOrNull(mapOf(mapOf(one['readiness'])['approval'])['reviewer']);

    return RecordAct(
      _signs(named == null ? 'nameOne' : 'change'),
      () => sheetOf(
        context,
        () => _api.reviewers(_id),
        (people) => FormSheet(
          title: _signs('nameOne'),
          action: _signs('nameOne'),
          held: {'reviewer': '${named?['id'] ?? ''}'},
          asks: (_) => [
            FormAsk.choice('reviewer', _signs('reviewer'), [
              ('', _signs('nobodyChoice'), null),
              ...peopleChoices(people),
            ]),
          ],
          send: (answers) => _api.nameReviewer(_id, int.tryParse('${answers['reviewer']}')),
        ),
      ),
    );
  }

  // ─── What it may be closed without ───

  String _without(String key, [Json? args]) => strings('legal.closing.exceptions.$key', args);

  /// Asks for one of [holds] to be accepted as missing until a day.
  RecordAct askException(List<Json> holds) => RecordAct.asking(
    _without('ask'),
    () => FormSheet(
      title: _without('ask'),
      action: _without('action'),
      body: _without('note'),
      held: {if (holds.length == 1) 'hold_digest': '${holds.single['digest']}'},
      asks: (_) => [
        FormAsk.choice('hold_digest', _without('what'), [
          for (final hold in holds)
            (
              '${hold['digest']}',
              inLanguage(strings, hold['detail'], hold['detail_ar']) ?? '',
              null,
            ),
        ], required: true),
        FormAsk.words('because', _without('because'), required: true, lines: 3),
        FormAsk.day('until', _without('until'), hint: _without('untilHint'), required: true),
      ],
      send: (answers) =>
          _api.askException(_id, _written(answers, const ['hold_digest', 'because', 'until'])),
    ),
  );

  /// The answers to one that waits, for whoever may give them.
  List<RecordAct> answers(Json exception) {
    final waiting = mapOf(exception['waiting']);
    final until = isolated(formatsOf(context).date('${exception['until'] ?? ''}'));
    Future<bool> decide(Json typed, {required bool agrees}) => _api.answer(
      idOf(waiting['approval_id']),
      {'seen_digest': waiting['digest'], ...typed},
      agrees: agrees,
    );

    return [
      if (waiting['may_decide'] == true)
        RecordAct.asking(
          _without('accept'),
          () => FormSheet(
            title: _without('accept'),
            action: _without('accept'),
            body: _without('acceptBody', {'until': until}),
            asks: (_) => signatureAsks(strings, _signing),
            send: (answers) => decide(signatureOf(answers), agrees: true),
          ),
        ),
      if (waiting['may_send_back'] == true)
        RecordAct.asking(
          _without('refuse'),
          () => FormSheet(
            title: _without('refuse'),
            action: _without('refuse'),
            body: _without('refuseBody'),
            asks: (_) => [FormAsk.words('note', _without('whyRefuse'), required: true, lines: 3)],
            send: (answers) => decide(_written(answers, const ['note']), agrees: false),
          ),
          quiet: true,
        ),
      if (listOf(exception['may_take_back']).firstOrNull case final signature?)
        takeBack(idOf(signature), 'legal.closing_exception.accept'),
    ];
  }

  // ─── What was approved before ───

  /// Makes the file for an auditor from what was signed as [version], and says that it is there.
  RecordAct packVersion(int version, String name) => RecordAct.asking(
    strings('legal.closing.versions.make'),
    () => FormSheet(
      title: strings('legal.closing.versions.make'),
      action: strings('legal.closing.versions.make'),
      body: strings('legal.closing.versions.makeBody', {'version': name}),
      send: (_) async {
        await _api.makePackage(_id, 'audit_package', version: version);
        if (context.mounted) sayDone(context, strings('legal.closing.packages.ready'));

        return true;
      },
    ),
  );

  // ─── The work ───

  /// The form a step is marked as done on.
  FormSheet complete(Json step) {
    String said(String key) => strings('legal.closing.work.$key');

    return FormSheet(
      title: inLanguage(strings, step['label'], step['label_ar']) ?? '',
      action: said('markDone'),
      body: inLanguage(strings, step['evidence'], step['evidence_ar']),
      // What it takes from whoever presses stands beside the button.
      follows: wouldGiveUp(one) ? said('countsAsPreparing') : null,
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
    about: inLanguage(strings, step['label'], step['label_ar']),
    action: strings('legal.closing.work.undo'),
    follows: strings('legal.closing.work.undoBody'),
    send: (_) => _api.undo(_id, '${step['key']}'),
  );

  /// Offers the colleagues who may be asked, by name. One question is asked of one of them or of
  /// somebody outside.
  RecordAct get askFor {
    String said(String key) => strings('legal.closing.missing.$key');

    return RecordAct(
      said('ask'),
      () => sheetOf(
        context,
        () => _api.peopleToAsk(_id),
        (people) => FormSheet(
          title: said('ask'),
          action: said('action'),
          held: const {'without': false},
          asks: (answers) => [
            ...bothAsks(strings, 'subject', said('subject'), required: true),
            ...bothAsks(strings, 'affects', said('affects'), required: true),
            if (people.isNotEmpty)
              FormAsk.choice(
                'asked_of',
                said('colleague'),
                peopleChoices(people),
                hint: said('colleagueHint'),
              ),
            if (answers['asked_of'] == null)
              FormAsk.words(
                'requested_from',
                said(people.isEmpty ? 'from' : 'orFrom'),
                hint: said('fromHint'),
              ),
            FormAsk.day('due_on', said('due')),
            yesNoAsk(strings, 'without', said('blocking'), required: true),
          ],
          send: (answers) => _api.askFor(_id, {
            ..._written(answers, [
              'subject',
              'subject_ar',
              'affects',
              'affects_ar',
              // A name typed before a colleague was chosen is no longer who is asked.
              if (answers['asked_of'] == null) 'requested_from',
              'due_on',
            ]),
            'asked_of': ?int.tryParse('${answers['asked_of']}'),
            // Asked the way a person decides it: whether the period can do without the answer.
            'blocking': answers['without'] != true,
          }),
        ),
      ),
    );
  }

  /// What this reader may do about one question. Whoever was asked and does not prepare the period
  /// answers for themselves. Everybody else writes down what came.
  List<RecordAct> settle(Json question) {
    String said(String key) => strings('legal.closing.missing.$key');
    final prepares = question['may_withdraw'] == true;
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
      if (question['may_answer'] == true)
        act(
          'answered',
          said(prepares ? 'answer' : 'reply'),
          said('answerLabel'),
          body: wouldGiveUp(one) ? said('countsAsPreparing') : null,
        ),
      if (prepares)
        act('withdrawn', said('withdraw'), said('why'), body: said('withdrawBody'), quiet: true),
    ];
  }

  String _advice(String key, [Json? args]) => strings('legal.closing.advice.$key', args);

  /// What an adviser asked for, or who asked where the words are not for this reader.
  String calledRequest(Json row) => row['title'] == null
      ? _advice('untitled', {'name': named(row['asked_by'])})
      : written('${row['title']}');

  String askedByAdviser(Json row) => strings('legal.adviser.askedBy', {
    'who': named(row['asked_by']),
    'date': isolated(formatsOf(context).date('${row['asked_at'] ?? ''}')),
  });

  /// Makes the period wait for one of [offered], which advisers asked and nobody has answered.
  RecordAct awaitRequest(List<Json> offered) => RecordAct.asking(
    _advice('add'),
    () => FormSheet(
      title: _advice('add'),
      action: _advice('act'),
      body: [
        _advice('addBody'),
        if (wouldGiveUp(one)) strings('legal.closing.work.countsAsPreparing'),
      ].join(' '),
      held: {if (offered.length == 1) 'request': '${offered.single['id']}'},
      asks: (_) => [
        FormAsk.choice('request', _advice('which'), [
          for (final row in offered)
            ('${row['id']}', calledRequest(row), row['title'] == null ? null : askedByAdviser(row)),
        ], required: true),
      ],
      send: (answers) => _api.awaitRequest(_id, int.parse('${answers['request']}')),
    ),
  );

  RecordAct awaitNoLonger(Json row) => RecordAct.asking(
    _advice('untie'),
    () => FormSheet(
      title: calledRequest(row),
      action: _advice('untie'),
      body: _advice('untieBody'),
      send: (_) => _api.awaitNoLonger(_id, idOf(row['id'])),
    ),
    quiet: true,
  );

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
        about: isolated('${document['name']}'),
        action: said('remove'),
        body: said('removeBody'),
        danger: true,
        send: (_) => _api.detach(idOf(document['id'])),
      ),
      quiet: true,
    );
  }
}
