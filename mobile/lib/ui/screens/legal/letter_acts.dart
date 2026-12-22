/// What a person does about a letter from a sheet: records it, records what happened to it with what
/// shows it, settles what it asks for and by when, finds what has to go with the answer, and gives
/// somebody the work.
library;

import '../../../data/file_source.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'letter_words.dart';
import 'paper_pieces.dart';
import 'paper_words.dart';

// ─── What shows that something happened ───

const _ways = ['file', 'document', 'reference'];

/// The questions that together show an event: a file, a paper already here, or a receipt by its
/// number with who issued it and when.
List<FormAsk> proofAsks(
  Strings strings,
  Desk desk,
  PaperWords words,
  Json answers, {
  List<String> ways = _ways,
}) => [
  FormAsk.choice('proof', strings('legal.letter.proof.title'), [
    for (final way in ways) (way, strings('legal.letter.proof.way.$way'), null),
  ], required: true),
  ...switch (answers['proof']) {
    'document' => [paperAsk(strings, desk, words, name: 'proof_document')],
    'reference' => [
      FormAsk.words('proof_reference', strings('legal.letter.proof.reference'), required: true),
      FormAsk.words('proof_party', strings('legal.letter.proof.party'), required: true),
      FormAsk.day('proof_received_on', strings('legal.letter.proof.on'), required: true),
    ],
    _ => [fileAsk(strings, words, name: 'proof_file')],
  },
];

/// The proof as the server takes it. A file is filed first and then named by its number.
Future<Json> provenBy(Desk desk, Json answers, {Json about = const {}}) async =>
    switch (answers['proof']) {
      'document' => {'proof_document_id': idOf(mapOf(answers['proof_document'])['id'])},
      'reference' => {
        for (final name in const ['proof_reference', 'proof_party', 'proof_received_on'])
          name: '${answers[name]}'.trim(),
      },
      _ => {
        'proof_document_id': await desk.papers.filed(answers['proof_file'] as ChosenFile, about),
      },
    };

// ─── A letter and what is recorded about it ───

FormAsk _authorityAsk(Strings strings, LetterWords words) => FormAsk.choice(
  'authority_id',
  strings('legal.letter.form.authority'),
  PaperWords.named(strings, words.papers.authorities),
);

List<FormAsk> _subjectAsks(Strings strings) => [
  FormAsk.words('subject_ar', strings('legal.letter.form.subjectAr')),
  FormAsk.words(
    'subject',
    strings('legal.letter.form.subjectEn'),
    hint: strings('legal.letter.form.subjectHint'),
  ),
];

List<FormAsk> _amountAsks(Strings strings) => [
  FormAsk.words('stated_amount', strings('legal.letter.form.amount'), number: true),
  FormAsk.words('stated_currency', strings('legal.letter.form.currency')),
];

String _written(Json answers, String name) => '${answers[name] ?? ''}'.trim();

/// One language is enough for a subject, so it is missing only where both are.
String? _wrongSubject(Strings strings, String name, Json answers) =>
    name == 'subject_ar' &&
        _written(answers, 'subject').isEmpty &&
        _written(answers, 'subject_ar').isEmpty
    ? strings('legal.letter.form.needSubject')
    : null;

/// Recording a letter: one an authority sent, or one of ours that answers none.
///
/// One that arrived needs something that shows it did: the letter itself, or a delivery receipt
/// where nobody has a copy. The paper is filed first and the letter names it, and what it asks for
/// and by when is then read from it.
FormSheet recordLetterSheet(Strings strings, Desk desk, LetterWords words) {
  bool arrived(Json answers) => answers['direction'] != 'outgoing';

  return FormSheet(
    title: strings('legal.letter.record'),
    body: strings('legal.letter.form.body'),
    action: strings('legal.letter.form.save'),
    doing: strings('legal.document.upload.saving'),
    held: const {'direction': 'incoming', 'proof': 'file'},
    asks: (answers) => [
      ...proofAsks(
        strings,
        desk,
        words.papers,
        answers,
        ways: arrived(answers) ? _ways : const ['file', 'document'],
      ),
      FormAsk.choice(
        'direction',
        strings('legal.letter.direction.label'),
        words.directions(strings),
        required: true,
      ),
      FormAsk.choice(
        'classification',
        strings('legal.letter.kind'),
        words.kinds(strings),
        required: true,
      ),
      _authorityAsk(strings, words),
      if (arrived(answers)) FormAsk.day('received_on', strings('legal.letter.form.received')),
      ..._subjectAsks(strings),
      FormAsk.yes('more', strings('legal.letter.form.more')),
      if (answers['more'] == true) ...[
        FormAsk.words('authority_reference', strings('legal.letter.form.number')),
        FormAsk.day('issued_on', strings('legal.letter.form.issued')),
        ..._amountAsks(strings),
      ],
    ],
    settle: (name, answers) {
      if (!arrived(answers) && answers['proof'] == 'reference') answers['proof'] = 'file';
    },
    wrong: (name, answers) => switch (name) {
      // One of ours may be opened before there is a paper of it.
      'proof_file' when arrived(answers) || answers['proof_file'] != null => wrongFile(
        strings,
        words.papers,
        answers['proof_file'],
      ),
      _ => _wrongSubject(strings, name, answers),
    },
    send: (answers) async {
      final letter = <String, dynamic>{
        for (final name in const [
          'direction',
          'classification',
          'authority_id',
          'received_on',
          'subject',
          'subject_ar',
          'authority_reference',
          'issued_on',
          'stated_amount',
          'stated_currency',
        ])
          if (_written(answers, name).isNotEmpty) name: _written(answers, name),
      };
      if (!arrived(answers)) letter.remove('received_on');
      final authority = words.papers.authority(letter['authority_id']);
      if (authority != null) letter['jurisdiction_id'] = authority['jurisdiction_id'];

      final hasPaper = answers['proof'] != 'file' || answers['proof_file'] != null;
      final proof = hasPaper
          ? await provenBy(
              desk,
              answers,
              about: {
                'classification': 'government_correspondence',
                'title': letter['subject'] ?? letter['subject_ar'],
                'title_ar': letter['subject_ar'] ?? letter['subject'],
                'authority_id': letter['authority_id'],
                'jurisdiction_id': letter['jurisdiction_id'],
                'issued_on': letter['issued_on'],
              },
            )
          : const <String, dynamic>{};

      // The letter's own paper is the letter, and a receipt is what shows that it came.
      final paper = proof['proof_document_id'];

      return desk.papers.recordLetter({
        ...letter,
        if (paper != null) 'legal_document_id': paper else ...proof,
      });
    },
  );
}

/// Changing what is recorded about a letter. Only what was changed is sent, and a box that was
/// emptied says there is none.
FormSheet letterDetailsSheet(Strings strings, Desk desk, LetterWords words, Json letter) {
  final incoming = !isOurs(letter);
  final amount = mapOrNull(letter['stated_amount']);
  // A reader the amount is withheld from is not asked for it: an empty box would clear it.
  final tellsAmount = incoming && letter['stated_amount_withheld'] != true;
  final before = <String, dynamic>{
    for (final name in [
      'classification',
      'authority_id',
      'subject',
      'subject_ar',
      'authority_reference',
      if (incoming) ...['issued_on', 'received_on'],
    ])
      name: letter[name] == null ? null : '${letter[name]}',
    if (tellsAmount) ...{
      'stated_amount': amount?['amount'],
      'stated_currency': amount?['currency'],
    },
  };

  return FormSheet(
    title: strings('legal.letter.form.edit'),
    action: strings('app.save'),
    held: before,
    asks: (_) => [
      ..._subjectAsks(strings),
      FormAsk.choice(
        'classification',
        strings('legal.letter.kind'),
        words.kinds(strings),
        required: true,
      ),
      _authorityAsk(strings, words),
      FormAsk.words('authority_reference', strings('legal.letter.form.number')),
      if (incoming) ...[
        FormAsk.day('issued_on', strings('legal.letter.form.issued')),
        FormAsk.day('received_on', strings('legal.letter.form.received')),
      ],
      if (tellsAmount) ..._amountAsks(strings),
    ],
    wrong: (name, answers) => _wrongSubject(strings, name, answers),
    send: (answers) async {
      final changes = changedFields(before, answers);
      if (changes.isEmpty) return true;
      final authority = words.papers.authority(changes['authority_id']);

      return desk.papers.amendLetter(idOf(letter['id']), {
        ...changes,
        if (authority != null) 'jurisdiction_id': authority['jurisdiction_id'],
      });
    },
  );
}

// ─── What happened to it ───

/// Recording that something happened to a letter: received, refused, accepted, closed. [sending] is
/// recording that a person sent ours by other means, against the approval of these exact words.
FormSheet moveSheet(
  Strings strings,
  Desk desk,
  LetterWords words,
  Json letter, {
  bool sending = false,
}) {
  final events = sending ? const ['sent'] : eventsOf(letter);
  String means(Object? to) => strings(switch (to) {
    'sent' => 'legal.letter.send.body',
    'closed' => 'legal.letter.move.closeBody',
    'withdrawn' => 'legal.letter.move.withdrawBody',
    _ => 'legal.letter.move.needsProof',
  });

  return FormSheet(
    title: strings(
      sending
          ? 'legal.letter.send.record'
          : events.length == 1
          ? 'legal.letter.move.to.${events.single}'
          : 'legal.letter.move.title',
    ),
    body: events.length == 1 ? means(events.single) : null,
    action: strings('legal.letter.move.save'),
    held: {'to': events.first, 'proof': 'file'},
    asks: (answers) => [
      if (events.length > 1)
        FormAsk.choice(
          'to',
          strings('legal.letter.move.what'),
          [for (final to in events) (to, strings('legal.letter.move.to.$to'), null)],
          required: true,
          hint: means(answers['to']),
        ),
      if (words.takesProof(answers['to'])) ...proofAsks(strings, desk, words.papers, answers),
      FormAsk.words('note', strings('legal.letter.move.note'), lines: 2),
    ],
    wrong: (name, answers) =>
        name == 'proof_file' ? wrongFile(strings, words.papers, answers['proof_file']) : null,
    send: (answers) async => desk.papers.onLetter(idOf(letter['id']), 'state', {
      'to': answers['to'],
      if (sending) 'approval_id': mapOf(letter['approval'])['id'],
      if (words.takesProof(answers['to']))
        ...await provenBy(
          desk,
          answers,
          about: {
            'jurisdiction_id': letter['jurisdiction_id'],
            'authority_id': letter['authority_id'],
          },
        ),
      if (_written(answers, 'note').isNotEmpty) 'note': _written(answers, 'note'),
    }),
  );
}

FormSheet askApprovalSheet(Strings strings, Desk desk, Json letter) => FormSheet(
  title: strings('legal.letter.approval.ask'),
  body: strings('legal.letter.approval.askBody'),
  action: strings('legal.letter.approval.ask'),
  asks: (_) => [FormAsk.words('note', strings('legal.letter.approval.note'), lines: 2)],
  send: (answers) => desk.papers.onLetter(idOf(letter['id']), 'approval-request', {
    if (_written(answers, 'note').isNotEmpty) 'note': _written(answers, 'note'),
  }),
);

FormSheet reviseSheet(Strings strings, Desk desk, Json letter) => FormSheet(
  title: strings('legal.letter.reply.revise'),
  body: strings('legal.letter.reply.reviseBody'),
  action: strings('legal.letter.reply.revise'),
  send: (_) => desk.papers.onLetter(idOf(letter['id']), 'revision'),
);

// ─── What it asks for, and by when ───

/// Settles one thing read off a letter, against exactly what was on screen when it was settled.
Future<Json> review(Desk desk, Json letter, String field, [Json answer = const {}]) =>
    desk.papers.onLetter(idOf(letter['id']), 'extraction-review', {
      'field': field,
      'saw_value': letter[field],
      ...answer,
    });

FormSheet answerDaySheet(Strings strings, Desk desk, Json letter) {
  final on = mapOf(letter['deadline'])['on'];

  return FormSheet(
    title: strings(on == null ? 'legal.letter.deadline.set' : 'legal.letter.deadline.change'),
    action: strings('app.save'),
    held: {'day': on},
    head: [
      for (final passage in rowsOf(mapOf(letter['paper'])['deadlines']))
        if (passage['quote'] case final String quote)
          QuoteText(quote, place: placeOf(strings, passage)),
    ],
    asks: (_) => [FormAsk.day('day', strings('legal.letter.deadline.day'), required: true)],
    send: (answers) => review(desk, letter, 'response_due_at', {'value': answers['day']}),
  );
}

FormSheet demandSheet(Strings strings, Desk desk, Json letter) => FormSheet(
  title: strings(
    letter['requested_action'] == null ? 'legal.letter.demand.note' : 'legal.letter.demand.edit',
  ),
  action: strings('app.save'),
  held: {'value': letter['requested_action']},
  asks: (_) => [
    FormAsk.words('value', strings('legal.letter.demand.words'), required: true, lines: 4),
  ],
  send: (answers) =>
      review(desk, letter, 'requested_action', {'value': _written(answers, 'value')}),
);

// ─── What has to go with the answer ───

FormSheet addItemSheet(Strings strings, Desk desk, Json letter) {
  final passages = [
    for (final demand in rowsOf(mapOf(letter['paper'])['demands']))
      if (demand['quote'] != null)
        ('${demand['id']}', '${demand['quote']}', placeOf(strings, demand)),
  ];

  return FormSheet(
    title: strings('legal.letter.checklist.add'),
    action: strings('app.save'),
    held: const {'is_required': true},
    asks: (_) => [
      FormAsk.words('title_ar', strings('legal.document.field.titleAr')),
      FormAsk.words(
        'title',
        strings('legal.document.field.titleEn'),
        hint: strings('legal.letter.form.subjectHint'),
      ),
      if (passages.isNotEmpty)
        FormAsk.choice('finding_id', strings('legal.letter.checklist.passage'), passages),
      FormAsk.yes('is_required', strings('legal.letter.checklist.required')),
    ],
    wrong: (name, answers) =>
        name == 'title_ar' &&
            _written(answers, 'title').isEmpty &&
            _written(answers, 'title_ar').isEmpty
        ? strings('legal.frame.needed')
        : null,
    send: (answers) {
      final (en, ar) = (_written(answers, 'title'), _written(answers, 'title_ar'));

      return desk.papers.onLetter(idOf(letter['id']), 'requirements', {
        // Written in one language, it is called that in both until somebody writes the other.
        'title': en.isEmpty ? ar : en,
        if (ar.isNotEmpty) 'title_ar': ar,
        'is_required': answers['is_required'] == true,
        if (answers['finding_id'] != null) 'finding_id': int.parse('${answers['finding_id']}'),
      });
    },
  );
}

FormSheet chooseItemSheet(Strings strings, Desk desk, LetterWords words, Json letter, Json item) =>
    FormSheet(
      title: strings('legal.letter.checklist.choose'),
      body: inLanguage(strings, item['title'], item['title_ar']),
      action: strings('app.save'),
      held: {'document': mapOrNull(item['document']), 'note': item['note']},
      asks: (_) => [
        paperAsk(strings, desk, words.papers),
        FormAsk.words('note', strings('legal.letter.checklist.why')),
      ],
      send: (answers) => desk.papers.decideRequirement(idOf(letter['id']), idOf(item['id']), {
        'state': 'satisfied',
        'legal_document_id': idOf(mapOf(answers['document'])['id']),
        'note': _written(answers, 'note').isEmpty ? null : _written(answers, 'note'),
      }),
    );

// ─── Work somebody was given ───

/// Giving somebody work because of a letter. [people] are those who may be given it.
FormSheet giveTaskSheet(Strings strings, Desk desk, Json letter, List<Json> people) => FormSheet(
  title: strings('legal.letter.tasks.add'),
  action: strings('legal.letter.tasks.save'),
  asks: (_) => [
    FormAsk.words('title', strings('legal.letter.tasks.name'), required: true),
    FormAsk.choice('assign_to', strings('legal.letter.tasks.who'), [
      for (final person in people) ('${person['id']}', named(person['name']), null),
    ], hint: people.isEmpty ? strings('legal.letter.tasks.nobody') : null),
    FormAsk.day('target_on', strings('legal.letter.tasks.target')),
    FormAsk.words('detail', strings('legal.letter.tasks.detail'), lines: 3),
  ],
  send: (answers) => desk.papers.onLetter(idOf(letter['id']), 'tasks', {
    'title': _written(answers, 'title'),
    if (_written(answers, 'detail').isNotEmpty) 'detail': _written(answers, 'detail'),
    if (answers['target_on'] != null) 'target_on': answers['target_on'],
    if (answers['assign_to'] != null) 'assign_to': int.parse('${answers['assign_to']}'),
  }),
);

/// Work on a letter is finished by saying what was done, or by the paper that shows it.
FormSheet finishTaskSheet(Strings strings, Desk desk, LetterWords words, Json letter, Json task) =>
    FormSheet(
      title: strings('legal.letter.tasks.finish'),
      body: strings('legal.letter.tasks.finishBody'),
      action: strings('legal.letter.tasks.finish'),
      asks: (answers) => [
        FormAsk.words('note', strings('legal.letter.tasks.finishNote'), lines: 2),
        FormAsk.yes('shown', strings('legal.letter.tasks.finishPaper')),
        if (answers['shown'] == true) paperAsk(strings, desk, words.papers),
      ],
      wrong: (name, answers) =>
          name == 'note' && _written(answers, 'note').isEmpty && answers['shown'] != true
          ? strings('legal.frame.needed')
          : null,
      send: (answers) => desk.papers.settleTask(idOf(letter['id']), idOf(task['id']), {
        'state': 'done',
        if (_written(answers, 'note').isNotEmpty) 'completion_note': _written(answers, 'note'),
        if (answers['shown'] == true)
          'completion_document_id': idOf(mapOf(answers['document'])['id']),
      }),
    );
