/// What each form of the compliance pages asks for, and how an answer travels: the web's
/// `lib/complianceForms.js`, so that both clients ask the same questions in the same words.
///
/// A register's own fields are declared by the server and only joined here to the ones every entry
/// has. The rest are short lists, and their options come from the closed lists the server sends.
library;

import '../core/api_client.dart';
import '../core/formats.dart';
import '../l10n/strings.dart';
import 'compliance.dart';
import 'json.dart';
import 'sources.dart' show plainNumber;

/// What was answered so far, by the key of the question.
typedef Answers = Map<String, Object?>;

/// One thing a form asks for.
class Question {
  const Question(
    this.key,
    this.type,
    this.label, {
    this.help,
    this.required = false,
    this.completes = false,
    this.isAsked = false,
    this.options = const [],
    this.recordKind,
    this.area,
    this.when,
    this.lines = 3,
    this.permission,
  });

  /// A field as its register declares it.
  factory Question.declared(Strings strings, Json field) => Question(
    '${field['key']}',
    '${field['type']}',
    said(strings, field),
    help: said(strings, field, 'help'),
    required: field['required'] == true,
    completes: field['completes'] == true,
    options: rowsOf(field['options']),
    recordKind: field['record_kind'] as String?,
  );

  final String key;

  /// The server's word for what it holds: text, note, number, date, moment, yes_no, choice,
  /// choices, words, amount, url, place, places, jurisdiction, jurisdictions, record, records,
  /// person, document, documents, control, duty, risk, area, steps. Of this client's own: entry,
  /// requirement, workflow.
  final String type;
  final String label;
  final String? help;
  final bool required;

  /// An entry can be saved without it and is then called incomplete.
  final bool completes;

  /// It may stay open and still stands in sight, for most answer it.
  final bool isAsked;

  /// `[{value, label, label_ar}]`, for one that carries its own.
  final List<Json> options;

  /// Which register it chooses from.
  final String? recordKind;

  /// The area whose entries or requirements it chooses from.
  final String? area;

  /// Leaves the question out until another answer asks for it.
  final bool Function(Answers answers)? when;
  final int lines;

  /// What somebody needs for their answer to be taken. Whoever lacks it is not asked.
  final String? permission;
}

/// What a form starts from, or a line of an entry: `{key, value, withheld}`.
List<Json> starting(Json values) => [
  for (final MapEntry(:key, :value) in values.entries) {'key': key, 'value': value},
];

// ─── From an entry to a form, and from a form to a request ───

const _several = {'choices', 'places', 'records', 'jurisdictions', 'documents', 'words'};

/// Chosen by the id of a row, which a list holds as text and the server wants as a number.
const _byId = {
  'person',
  'document',
  'jurisdiction',
  'control',
  'duty',
  'risk',
  'record',
  'entry',
  'requirement',
  'workflow',
  'records',
  'jurisdictions',
  'documents',
};

Object? _toForm(String type, Object? value) {
  if (type == 'steps') return rowsOf(value);
  if (value == null) return _several.contains(type) ? const <String>[] : '';

  String keyOf(Object? one) => '${one is Map ? one['code'] ?? one['id'] : one}';

  return switch (type) {
    'yes_no' => value == true ? 'yes' : 'no',
    'moment' => _momentToType('$value'),
    'amount' => value,
    _ when value is List => [for (final one in value) keyOf(one)],
    _ => keyOf(value),
  };
}

/// The form's starting answers. A value that was withheld from this reader is left out, so that
/// saving the form cannot write the mask over it.
Answers formValues(List<Question> questions, [List<Json> held = const []]) {
  final known = {for (final line in held) line['key']: line};

  return {
    for (final question in questions)
      if (known[question.key]?['withheld'] != true)
        question.key: _toForm(question.type, known[question.key]?['value']),
  };
}

/// A figure as the server reads it, or as it was typed where a comma could mean either thing:
/// `100,5` is a hundred and a half to one person and a thousand and five without its comma. The
/// server refuses that one, and nobody has to find a tenfold amount later.
String figureTyped(Object? typed) => plainNumber(typed);

/// A whole number as it is counted, nothing for an empty box, and anything else as it was typed: the server refuses
/// that one, and nobody reads that something was kept which was left out.
Object? wholeTyped(Object? typed) {
  final figure = figureTyped('${typed ?? ''}'.trim());

  return figure.isEmpty ? null : int.tryParse(figure) ?? figure;
}

/// The offset the business keeps all year, as an instant is written.
String get _offset => '+${Formats.businessOffset.inHours.toString().padLeft(2, '0')}:00';

String _momentToType(String value) {
  final there = Formats.toBusiness(DateTime.parse(value)).toIso8601String();

  return there.substring(0, 16);
}

Object? _toSend(Question question, Object? answer) {
  if (answer is List) {
    return _byId.contains(question.type) ? [for (final one in answer) int.parse('$one')] : answer;
  }
  if (question.type == 'amount') {
    final written = mapOf(answer);
    final amount = figureTyped(written['amount']);

    return amount.isEmpty ? null : {'amount': amount, 'currency': '${written['currency'] ?? ''}'};
  }

  final typed = '${answer ?? ''}'.trim();
  if (typed.isEmpty) return null;

  return switch (question.type) {
    'yes_no' => typed == 'yes',
    'moment' => '$typed:00$_offset',
    'number' => wholeTyped(typed),
    final type when _byId.contains(type) => int.parse(typed),
    _ => typed,
  };
}

/// The questions somebody has to answer now, given what was answered so far.
List<Question> asksNow(List<Question> questions, Answers answers) => [
  for (final question in questions)
    if (answers.containsKey(question.key) && (question.when?.call(answers) ?? true)) question,
];

/// Required questions left open, so a form can say so without asking the server.
Set<String> leftEmpty(List<Question> questions, Answers answers) => {
  for (final question in asksNow(questions, answers))
    if (question.required)
      if (_toSend(question, answers[question.key]) case null || []) question.key,
};

/// What the server is sent: every question the form asked, with null for one that was emptied.
Json formPayload(List<Question> questions, Answers answers) => {
  for (final question in asksNow(questions, answers))
    question.key: _toSend(question, answers[question.key]),
};

/// The sentences of a refusal that are about a question of this form, to stand beside it.
Map<String, String> besideQuestions(Strings strings, ApiException? cause, Set<String> keys) {
  final sentences = <String, String>{};
  void place(Object? field, String sentence) {
    final name = '${field ?? ''}'.replaceFirst(RegExp(r'^fields\.'), '').split('.').first;
    if (keys.contains(name)) sentences.putIfAbsent(name, () => sentence);
  }

  for (final one in rowsOf(cause?.payload['details'])) {
    place(one['field'], '${one[strings.isArabic ? 'ar' : 'en'] ?? ''}');
  }
  for (final MapEntry(key: field, value: lines) in (cause?.errors ?? const {}).entries) {
    if (lines.isNotEmpty) place(field, lines.first);
  }

  return sentences;
}

// ─── Entries ───

/// Keys an entry keeps beside its register's own fields.
const _ofEveryEntry = {
  'label',
  'label_ar',
  'parent_record_id',
  'owner_user_id',
  'jurisdiction_id',
  'retain_until',
  'legal_document_id',
  'citation',
};

/// What one register asks: what every entry has, around what this register declares.
///
/// [under] is the register an entry of this one belongs to, where somebody still has to say to
/// which of its entries: a duty is added to a contract, and an app to an account.
List<Question> entryQuestions(Strings strings, Json kind, {Json? under}) {
  String word(String key) => strings('legal.compliance.form.$key');
  final fields = [for (final field in rowsOf(kind['fields'])) Question.declared(strings, field)];

  return [
    if (under != null)
      Question(
        'parent_record_id',
        'record',
        said(strings, under),
        required: true,
        recordKind: '${under['key']}',
      ),
    // An entry about a person has no title of its own, so nobody writes a name into one.
    if (kind['names_people'] != true) ...[
      Question('label', 'text', word('nameEn'), required: true),
      Question('label_ar', 'text', word('nameAr')),
    ],
    if (!fields.any((field) => field.type == 'jurisdictions'))
      Question(
        'jurisdiction_id',
        'jurisdiction',
        word('country'),
        required: kind['in_one_country'] == true,
      ),
    ...fields,
    Question('owner_user_id', 'person', word('owner')),
    Question('legal_document_id', 'document', word('document')),
    // The words of a paper are for whoever may read the names in them, and so is writing them down.
    if (kind['extractable'] == true)
      Question(
        'citation',
        'note',
        word('citation'),
        lines: 2,
        permission: 'legal.view_sensitive_parties',
      ),
    if (kind['holds_personal_data'] == true)
      Question(
        'retain_until',
        'date',
        word('retainUntil'),
        help: word('retainUntilHelp'),
        required: true,
      ),
  ];
}

/// An entry as the answers its form starts from.
List<Json> entryHeld(Json record) => [
  ...starting({
    'label': record['label'],
    'label_ar': record['label_ar'] == record['label'] ? null : record['label_ar'],
    'jurisdiction_id': mapOf(record['jurisdiction'])['id'],
    'owner_user_id': mapOf(record['owner'])['id'],
    'legal_document_id': mapOf(record['document'])['id'],
    'retain_until': record['retain_until'],
  }),
  {'key': 'citation', 'value': record['citation'], 'withheld': record['citation_withheld'] == true},
  ...rowsOf(record['fields']),
];

/// The two halves of an entry, apart again: what every entry has, and `fields` for the register's.
Json entryPayload(Json sent) => {
  for (final MapEntry(:key, :value) in sent.entries)
    if (_ofEveryEntry.contains(key)) key: value,
  'fields': {
    for (final MapEntry(:key, :value) in sent.entries)
      if (!_ofEveryEntry.contains(key)) key: value,
  },
};

// ─── Requirements ───

/// The register a policy of the business's own is kept in, by version.
const _policy = 'published_policy';

/// A requirement somebody writes down. A duty of law is not among the choices: the approved rules
/// are asked for those, so that nobody can type one in.
List<Question> requirementQuestions(Strings strings, Json words) {
  String word(String key) => strings('legal.compliance.requirement.$key');
  bool Function(Answers) asked(String source) =>
      (answers) => answers['source_class'] == source;

  return [
    Question(
      'source_class',
      'choice',
      word('whoAsks'),
      required: true,
      options: [
        for (final one in rowsOf(words['source_classes']))
          if (one['value'] != 'statute') one,
      ],
    ),
    Question('title', 'text', word('titleEn'), required: true),
    Question('title_ar', 'text', word('titleAr')),

    Question('counterparty', 'text', word('counterparty'), required: true, when: asked('contract')),
    Question(
      'agreement_document_id',
      'document',
      word('agreement'),
      required: true,
      when: asked('contract'),
    ),
    Question('clause', 'text', word('clause'), when: asked('contract')),

    Question(
      'platform',
      'choice',
      word('platform'),
      required: true,
      options: rowsOf(words['platforms']),
      when: asked('platform_rule'),
    ),
    Question('document_title', 'text', word('documentTitle'), when: asked('platform_rule')),
    Question(
      'document_reference',
      'text',
      word('documentReference'),
      help: word('documentReferenceHelp'),
      required: true,
      when: asked('platform_rule'),
    ),
    Question(
      'document_retrieved_on',
      'date',
      word('documentRetrievedOn'),
      required: true,
      when: asked('platform_rule'),
    ),
    Question(
      'document_version',
      'text',
      word('documentVersion'),
      help: word('documentVersionHelp'),
      when: asked('platform_rule'),
    ),
    Question('document_dated_on', 'date', word('documentDatedOn'), when: asked('platform_rule')),

    Question('issuer', 'text', word('issuer'), required: true, when: asked('guidance')),

    Question(
      'approved_by_name',
      'text',
      word('approvedBy'),
      required: true,
      when: asked('internal_policy'),
    ),
    Question(
      'approved_on',
      'date',
      word('approvedOn'),
      required: true,
      when: asked('internal_policy'),
    ),
    Question(
      'policy_record_id',
      'record',
      word('policyOnFile'),
      recordKind: _policy,
      when: asked('internal_policy'),
    ),

    Question('detail', 'note', word('detail')),
    Question('jurisdiction_id', 'jurisdiction', strings('legal.compliance.form.country')),
    Question('owner_user_id', 'person', strings('legal.compliance.form.owner')),
    Question('due_on', 'date', word('dueOn')),
    Question('next_review_on', 'date', word('nextReviewOn')),
  ];
}

/// What may be changed afterwards. A duty of law keeps what the rule decided.
List<Question> requirementEdits(Strings strings, Json requirement) {
  String word(String key) => strings('legal.compliance.requirement.$key');

  return [
    if (requirement['origin'] != 'derived') ...[
      Question('title', 'text', word('titleEn'), required: true),
      Question('title_ar', 'text', word('titleAr')),
    ],
    Question('detail', 'note', word('detail')),
    Question('owner_user_id', 'person', strings('legal.compliance.form.owner')),
    if (requirement['due_is_set_by_law'] != true) Question('due_on', 'date', word('dueOn')),
    Question('next_review_on', 'date', word('nextReviewOn')),
  ];
}

List<Json> requirementHeld(Json requirement) => starting({
  'title': requirement['title'],
  'title_ar': requirement['title_ar'] == requirement['title'] ? null : requirement['title_ar'],
  'detail': requirement['detail'],
  'owner_user_id': mapOf(requirement['owner'])['id'],
  'due_on': requirement['due_on'],
  'next_review_on': requirement['next_review_on'],
});

/// Whether it is met, judged on a date and from documents. A requirement that rests on a policy of
/// ours is judged against one version of it, so somebody says which.
List<Question> assessmentQuestions(Strings strings, Json words, {bool restsOnPolicy = false}) {
  String word(String key) => strings('legal.compliance.requirement.$key');

  return [
    Question(
      'outcome',
      'choice',
      word('outcome'),
      required: true,
      options: [
        for (final one in rowsOf(words['statuses']))
          if (one['value'] == 'met' || one['value'] == 'not_met') one,
      ],
    ),
    Question('assessed_on', 'date', word('assessedOn'), required: true),
    if (restsOnPolicy)
      Question(
        'policy_record_id',
        'record',
        word('policyRead'),
        recordKind: _policy,
        required: true,
      ),
    Question(
      'note',
      'note',
      word('assessmentNote'),
      help: word('assessmentNoteHelp'),
      required: true,
    ),
    Question(
      'document_ids',
      'documents',
      word('assessmentDocuments'),
      help: word('assessmentDocumentsHelp'),
    ),
    Question('next_review_on', 'date', word('nextReviewOn')),
  ];
}

/// Something stops this requirement from being met or judged, in words.
List<Question> blockingQuestions(Strings strings) => [
  Question(
    'status_reason',
    'note',
    strings('legal.compliance.requirement.blockedBecause'),
    required: true,
  ),
];

List<Question> controlLinkQuestions(Strings strings) => [
  Question('control', 'control', strings('legal.compliance.requirement.control'), required: true),
];

List<Question> applicabilityQuestions(Strings strings) => [
  Question(
    'applicability_reason',
    'note',
    strings('legal.compliance.requirement.doesNotApplyBecause'),
    required: true,
  ),
];

// ─── Evidence, reviews and decisions, alike for entries and requirements ───

List<Question> evidenceQuestions(Strings strings) => [
  Question(
    'legal_document_id',
    'document',
    strings('legal.compliance.evidence.document'),
    required: true,
  ),
  Question('note', 'text', strings('legal.compliance.evidence.note')),
];

/// An [area] can ask for more than the centre does, and only whoever may open it is offered.
List<Question> reviewQuestions(Strings strings, String? area) => [
  Question(
    'assigned_to',
    'person',
    strings('legal.compliance.review.who'),
    required: true,
    area: area,
  ),
  Question('target_on', 'date', strings('legal.compliance.review.by')),
  Question('detail', 'note', strings('legal.compliance.review.what')),
];

List<Question> decisionQuestions(Strings strings) => [
  Question('note', 'note', strings('legal.compliance.decision.note')),
];

// ─── Notices ───

List<Question> noticeQuestions(Strings strings) => [
  Question(
    'language',
    'choice',
    strings('legal.compliance.notice.language'),
    required: true,
    options: const [
      {'value': 'ar', 'label': 'العربية'},
      {'value': 'en', 'label': 'English'},
    ],
  ),
  Question('recipient', 'text', strings('legal.compliance.notice.recipient'), required: true),
  Question('body', 'note', strings('legal.compliance.notice.body'), required: true, lines: 8),
];

List<Json> noticeHeld(Json notice) => starting({
  'language': notice['language'],
  'recipient': notice['recipient'],
  'body': notice['body'],
});

List<Question> handoverQuestions(Strings strings, Json words) {
  String word(String key) => strings('legal.compliance.notice.$key');

  return [
    Question('given_at', 'moment', word('givenAt'), required: true),
    Question('given_by_name', 'text', word('givenBy'), required: true),
    Question(
      'given_how',
      'choice',
      word('givenHow'),
      required: true,
      options: rowsOf(words['means']),
    ),
    Question('given_reference', 'text', word('givenReference')),
    Question('proof_document_id', 'document', word('proof')),
  ];
}

List<Question> withdrawalQuestions(Strings strings) => [
  Question(
    'withdrawn_because',
    'note',
    strings('legal.compliance.notice.withdrawnBecause'),
    required: true,
  ),
];

// ─── Controls, their tests and what a test found wrong ───

List<Question> controlQuestions(Strings strings, Json words, {bool revising = false}) {
  String word(String key) => strings('legal.compliance.control.$key');

  return [
    if (!revising) Question('control_key', 'text', word('reference'), required: true),
    Question('title', 'text', word('titleEn'), required: true),
    Question('title_ar', 'text', word('titleAr')),
    Question('objective', 'note', word('objective')),
    Question('required_evidence', 'words', word('requiredEvidence')),
    Question('legal_obligation_id', 'duty', word('duty')),
    Question('legal_risk_id', 'risk', word('risk')),
    Question('test_frequency', 'choice', word('frequency'), options: rowsOf(words['frequencies'])),
    Question('owner_user_id', 'person', strings('legal.compliance.form.owner')),
  ];
}

List<Json> controlHeld(Json control) => [
  ...starting({
    'title': control['title'],
    'title_ar': control['title_ar'] == control['title'] ? null : control['title_ar'],
    'objective': control['objective'],
    'required_evidence': listOf(control['required_evidence']),
    'legal_obligation_id': mapOf(control['obligation'])['id'],
    'test_frequency': control['test_frequency'],
    'owner_user_id': mapOf(control['owner'])['id'],
  }),
  {
    'key': 'legal_risk_id',
    'value': mapOf(control['risk'])['id'],
    'withheld': mapOf(control['risk'])['withheld'] == true,
  },
];

List<Question> controlTestQuestions(Strings strings, Json words) {
  String word(String key) => strings('legal.compliance.control.$key');

  return [
    Question('result', 'choice', word('result'), required: true, options: rowsOf(words['results'])),
    Question(
      'severity',
      'choice',
      word('severity'),
      required: true,
      options: rowsOf(words['severities']),
      when: (answers) => answers['result'] == 'ineffective',
    ),
    Question('period_start', 'date', word('periodStart'), required: true),
    Question('period_end', 'date', word('periodEnd'), required: true),
    Question('examined', 'words', word('examined')),
    Question('document_ids', 'documents', word('examinedDocuments')),
    Question('note', 'note', word('note')),
  ];
}

List<Question> remedyQuestions(Strings strings) => [
  Question('remediation_plan', 'note', strings('legal.compliance.control.plan'), required: true),
  Question('owner_user_id', 'person', strings('legal.compliance.form.owner')),
  Question('target_date', 'date', strings('legal.compliance.control.target'), required: true),
];

List<Json> remedyHeld(Json exception) => starting({
  'remediation_plan': exception['remediation_plan'],
  'owner_user_id': mapOf(exception['owner'])['id'],
  'target_date': exception['target_date'],
});

List<Question> closureQuestions(Strings strings) => [
  Question(
    'remediation_document_id',
    'document',
    strings('legal.compliance.control.proof'),
    required: true,
  ),
];

// ─── Workflows and their steps ───

List<Question> workflowQuestions(Strings strings, Json words) {
  String word(String key) => strings('legal.compliance.workflow.$key');

  return [
    Question('title', 'text', word('titleEn'), required: true),
    Question('title_ar', 'text', word('titleAr')),
    Question('module_key', 'area', word('module'), required: true),
    Question('recurrence', 'choice', word('recurrence'), options: rowsOf(words['recurrences'])),
    Question(
      'starts_on',
      'date',
      word('startsOn'),
      when: (answers) => '${answers['recurrence']}'.isNotEmpty,
    ),
    Question('owner_user_id', 'person', strings('legal.compliance.form.owner')),
    Question('steps', 'steps', word('steps'), required: true),
  ];
}

/// One step of it, written on a sheet of its own.
List<Question> workflowStepQuestions(Strings strings) {
  String word(String key) => strings('legal.compliance.workflow.$key');

  return [
    Question('title', 'text', word('stepInEnglish'), required: true),
    Question('title_ar', 'text', word('stepInArabic')),
    Question('owner_user_id', 'person', word('stepOwner'), help: word('stepOwnerEmpty')),
    Question('due_offset_days', 'number', word('dueAfter'), isAsked: true),
    Question('evidence_wanted', 'text', word('evidenceWanted')),
    Question('needs_approval', 'yes_no', word('needsApproval')),
  ];
}

List<Json> workflowHeld(Json workflow) => starting({
  'title': workflow['title'],
  'title_ar': workflow['title_ar'] == workflow['title'] ? null : workflow['title_ar'],
  'module_key': workflow['module'],
  'recurrence': workflow['recurrence'],
  'starts_on': workflow['starts_on'],
  'owner_user_id': mapOf(workflow['owner'])['id'],
  'steps': [
    for (final step in rowsOf(workflow['steps']))
      {
        ...step,
        'title_ar': step['title_ar'] == step['title'] ? null : step['title_ar'],
        'owner_user_id': mapOf(step['owner'])['id'],
      },
  ],
});

/// What a step says, as the server keeps it.
Json workflowPayload(Json sent) => {
  ...sent,
  'steps': [
    for (final step in rowsOf(sent['steps']))
      {
        'title': step['title'],
        'title_ar': step['title_ar'],
        'due_offset_days': step['due_offset_days'],
        'evidence_wanted': step['evidence_wanted'],
        'needs_approval': step['needs_approval'] == true,
        // Nobody named: the step is done by whoever is responsible for the whole workflow.
        'owner_user_id': ?step['owner_user_id'],
      },
  ],
};

/// What a run of steps can be about, one thing at most.
const _subjects = ['legal_obligation_id', 'compliance_record_id', 'compliance_requirement_id'];

Question _countedFrom(Strings strings) => Question(
  'started_on',
  'date',
  strings('legal.compliance.workflow.countedFrom'),
  help: strings('legal.compliance.workflow.fromToday'),
);

/// What this time through is for, and the day its steps are counted from. Once one thing is chosen
/// the other two are not asked for.
///
/// [area] is the one the workflow belongs to: its entries and its requirements are offered.
List<Question> startQuestions(Strings strings, String? area) {
  String word(String key) => strings('legal.compliance.workflow.$key');
  Question about(String key, String type, {String? help}) => Question(
    key,
    type,
    word(type),
    help: help,
    area: area,
    when: (answers) =>
        _subjects.every((other) => other == key || '${answers[other] ?? ''}'.isEmpty),
  );

  return [
    about('legal_obligation_id', 'duty'),
    about('compliance_record_id', 'entry', help: word('entryHelp')),
    about('compliance_requirement_id', 'requirement'),
    _countedFrom(strings),
  ];
}

/// Which steps are begun about the entry or the requirement that is on the page.
List<Question> beginQuestions(Strings strings) => [
  Question(
    'workflow',
    'workflow',
    strings('legal.compliance.workflow.which'),
    help: strings('legal.compliance.workflow.whichHelp'),
    required: true,
  ),
  _countedFrom(strings),
];

List<Question> stepQuestions(Strings strings) => [
  Question('note', 'note', strings('legal.compliance.workflow.note')),
];

List<Question> stopQuestions(Strings strings) => [
  Question(
    'stopped_because',
    'note',
    strings('legal.compliance.workflow.stoppedBecause'),
    required: true,
  ),
];

// ─── Names compared with lists ───

List<Question> screeningQuestions(Strings strings, Json words) => [
  Question(
    'subject_kind',
    'choice',
    strings('legal.compliance.screening.kind'),
    required: true,
    options: rowsOf(words['subject_kinds']),
  ),
  Question('subject_label', 'text', strings('legal.compliance.screening.name'), required: true),
];

/// How bad a confirmed party is and how likely, which a person says and nobody works out.
List<Question> riskQuestions(Strings strings, Json words, {bool Function(Answers answers)? when}) =>
    [
      for (final (key, codes) in [
        ('severity', words['severities']),
        ('likelihood', words['likelihoods']),
      ])
        Question(
          key,
          'choice',
          strings('legal.officer.suggestions.$key'),
          help: when == null ? null : strings('legal.compliance.screening.forTheRisk'),
          required: true,
          when: when,
          options: [
            for (final code in listOf(codes))
              {'value': '$code', 'label': strings('legal.risk.$key.$code')},
          ],
        ),
    ];

/// [opensRisk]: whoever decides may record risks, and none is open about this party yet.
List<Question> matchQuestions(Strings strings, Json words, {bool opensRisk = false}) => [
  Question(
    'adjudication',
    'choice',
    strings('legal.compliance.screening.decision'),
    required: true,
    options: [
      for (final one in rowsOf(words['adjudications']))
        if (one['value'] != 'pending') one,
    ],
  ),
  if (opensRisk)
    ...riskQuestions(strings, words, when: (answers) => answers['adjudication'] == 'confirmed'),
  Question('reason', 'note', strings('legal.compliance.screening.reason'), required: true),
];

List<Question> liftQuestions(Strings strings) => [
  Question('reason', 'note', strings('legal.compliance.screening.liftWhy'), required: true),
];

// ─── What legal work costs ───

List<Question> costQuestions(Strings strings, Json words) {
  String word(String key) => strings('legal.compliance.cost.$key');

  return [
    Question(
      'category',
      'choice',
      word('category'),
      required: true,
      options: rowsOf(words['categories']),
    ),
    Question('state', 'choice', word('state'), required: true, options: rowsOf(words['states'])),
    Question('amount', 'amount', word('amount'), required: true),
    Question('on_date', 'date', word('onDate'), required: true),
    Question('reference', 'text', word('reference')),
    Question('description', 'note', word('descriptionEn'), lines: 2),
    Question('description_ar', 'note', word('descriptionAr'), lines: 2),
  ];
}

List<Json> costHeld(Json entry) => starting({
  'category': entry['category'],
  'state': entry['state'],
  'amount': {'amount': entry['amount'], 'currency': entry['currency']},
  'on_date': entry['on_date'],
  'reference': entry['reference'],
  'description': entry['description'],
  'description_ar': entry['description_ar'],
});

/// The amount and its currency are two columns there and one thing to a person.
Json costPayload(Json sent) => {
  for (final MapEntry(:key, :value) in sent.entries)
    if (key != 'amount') key: value,
  'amount': mapOf(sent['amount'])['amount'],
  'currency': mapOf(sent['amount'])['currency'],
};

// ─── The budget for them ───

/// A share of it that leaves time to act, where nobody chose one.
const _warnedAt = 80;

Question budgetAmount(Strings strings, String called) =>
    Question('amount', 'amount', strings('legal.compliance.cost.budget.$called'), required: true);

/// [cadence] is `monthly` where the amount is for each month and not for the year.
List<Question> budgetQuestions(Strings strings, {String? cadence}) {
  String word(String key) => strings('legal.compliance.cost.budget.$key');

  return [
    budgetAmount(strings, cadence == 'monthly' ? 'amountMonthly' : 'amount'),
    Question('alert_at_percent', 'number', word('alert'), help: word('alertHint'), required: true),
    Question('note', 'note', word('note'), lines: 2),
  ];
}

/// [set] is what is written down already.
List<Json> budgetHeld(Json? set, Object? currency) => starting({
  'amount': {'amount': set?['amount'] ?? '', 'currency': set?['currency'] ?? currency},
  'alert_at_percent': set?['alert_at_percent'] ?? _warnedAt,
  'note': set?['note'],
});

Json budgetPayload(Json sent) => {
  for (final MapEntry(:key, :value) in sent.entries)
    if (key != 'amount') key: value,
  'amount': mapOf(sent['amount'])['amount'],
  'currency_code': mapOf(sent['amount'])['currency'],
};
