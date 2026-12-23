/// What may be done to one filing, each as the form it opens.
library;

import 'dart:math' show max;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart' show ApiException;
import '../../../core/formats.dart';
import '../../../data/file_source.dart' show ChosenFile;
import '../../../data/filings_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/filings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/legal_scope.dart' show ownBooks;
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show today;
import 'filing_pieces.dart';
import 'form_asks.dart' show bothAsks, sheetOf;
import 'paper_pieces.dart';
import 'signing_pieces.dart';

extension Filings on Desk {
  FilingsRepository get filings => FilingsRepository(auth.api);
}

/// A sentence among the questions, where there is nothing to answer. [holds] keeps the form from
/// being sent while it is true.
FormAsk _says(String name, String words, {bool holds = false}) => FormAsk.own(
  name,
  '',
  (_, _, error) => Builder(
    builder: (context) => ProseText(
      words,
      style: Theme.of(context).textTheme.bodyMedium
          ?.copyWith(color: error == null ? null : PremierColors.of(context).negative),
    ),
  ),
  required: holds,
);

String? _filled(Object? answer) {
  final words = '${answer ?? ''}'.trim();

  return words.isEmpty ? null : words;
}

Json? _find(List<Json> rows, Object? id) =>
    rows.where((row) => '${row['id']}' == '$id').firstOrNull;

/// Opening a filing: what is owed, who takes it, from which books and on which form. Each choice
/// narrows the next, and one that leaves nothing to choose is not asked for.
Widget openFilingSheet(Strings strings, Formats formats, Desk desk, Json options) {
  String said(String key, [Json? args]) => strings('legal.filing.open.$key', args);
  // The books an entity keeps by itself have no number, so the form chooses them by the one of nobody.
  final books = [
    for (final book in rowsOf(options['books'])) {...book, 'id': book['id'] ?? ownBooks},
  ];
  // What is owed and has not been opened for every one of the books.
  final owed = [
    for (final duty in rowsOf(options['obligations']))
      if (listOf(duty['filings']).length < max(1, books.length)) duty,
  ];

  if (books.isEmpty || owed.isEmpty) {
    final others = [for (final name in listOf(options['books_not_shown'])) isolated('$name')];

    return NothingToChoose(
      title: said('title'),
      why: books.isNotEmpty
          ? said('nothing')
          : others.isEmpty
          ? strings(
              (options['books_closed'] as num? ?? 0) > 0
                  ? 'legal.frame.closedBooks'
                  : 'legal.filing.open.noBooks',
            )
          : said('chooseBooks', {'names': formats.list(others)}),
    );
  }

  Json? duty(Json answers) => _find(owed, answers['duty']);
  List<Json> takers(Json answers) => rowsOf(duty(answers)?['authorities']);
  List<Json> forms(Json answers) => rowsOf(_find(takers(answers), answers['authority'])?['forms']);
  List<Json> left(Json answers) {
    final taken = {
      for (final filing in rowsOf(duty(answers)?['filings'])) filing['company_id'] ?? ownBooks,
    };

    return [
      for (final book in books)
        if (!taken.contains(book['id'])) book,
    ];
  }

  String? only(List<Json> rows) => rows.length == 1 ? '${rows.single['id']}' : null;
  void follow(String name, Json answers) {
    if (name == 'duty') {
      answers
        ..['authority'] = only(takers(answers))
        ..['book'] = only(left(answers))
        ..['from'] = null
        ..['to'] = null;
    }
    if (name == 'duty' || name == 'authority') answers['form'] = only(forms(answers));
  }

  String called(Json row, [String key = 'title']) =>
      isolated(inLanguage(strings, row[key], row['${key}_ar']) ?? '');
  List<(String, String, String?)> choices(List<Json> rows, String Function(Json row) name) => [
    for (final row in rows) ('${row['id']}', name(row), null),
  ];
  final held = <String, dynamic>{'duty': only(owed)};
  follow('duty', held);

  return FormSheet(
    title: said('title'),
    action: said('action'),
    held: held,
    settle: follow,
    asks: (answers) {
      final chosen = duty(answers);

      return [
        FormAsk.choice('duty', said('duty'), [
          for (final row in owed)
            (
              '${row['id']}',
              called(row),
              together(strings, [
                inLanguage(strings, row['period'], row['period_ar']) ??
                    inLanguage(strings, row['jurisdiction'], row['jurisdiction_ar']) ??
                    '',
                if (row['due_on'] != null)
                  said('due', {'date': isolated(formats.date('${row['due_on']}'))}),
              ]),
            ),
        ], required: true),
        if (chosen != null) ...[
          if (takers(answers).isEmpty)
            _says('authority', said('noAuthority'), holds: true)
          else if (takers(answers).length > 1)
            FormAsk.choice(
              'authority',
              strings('legal.filing.authority'),
              choices(takers(answers), (row) => called(row, 'name')),
              required: true,
            ),
          if (left(answers).length > 1)
            FormAsk.choice(
              'book',
              said('books'),
              choices(left(answers), (row) => called(row, 'name')),
              required: true,
            ),
          if (forms(answers).length > 1)
            FormAsk.choice(
              'form',
              strings('legal.filing.form'),
              choices(forms(answers), (row) => versionName(strings, row)),
              hint: said('noForm'),
            )
          else if (answers['authority'] != null && forms(answers).isEmpty)
            _says('form', said('noFormYet')),
          if (chosen['period_from'] == null) ...[
            FormAsk.day('from', said('from'), required: true),
            FormAsk.day('to', said('to'), required: true),
          ],
        ],
      ];
    },
    send: (answers) => desk.filings.open({
      'legal_obligation_id': int.parse('${answers['duty']}'),
      'authority_id': int.parse('${answers['authority']}'),
      'company_id': switch (int.parse('${answers['book']}')) {
        ownBooks => null,
        final company => company,
      },
      if (answers['form'] != null) 'form_definition_id': int.parse('${answers['form']}'),
      if (duty(answers)?['period_from'] == null) ...{
        'period_from': answers['from'],
        'period_to': answers['to'],
      },
    }),
  );
}

/// The acts on [one], a filing as last read.
class FilingActs {
  FilingActs(this.context, Desk desk, this.one)
    : strings = Strings.of(context),
      formats = formatsOf(context),
      // A filing opened from an address names its entity itself.
      desk = desk.entity['id'] == one['legal_entity_id']
          ? desk
          : Desk(auth: desk.auth, filters: desk.filters, entity: {'id': one['legal_entity_id']});

  final BuildContext context;
  final Strings strings;
  final Formats formats;
  final Desk desk;
  final Json one;

  int get _id => idOf(one['id']);
  FilingsRepository get _api => desk.filings;
  Json get _may => mapOf(one['may']);
  String _said(String key, [Json? args]) => strings('legal.filing.$key', args);

  SigningActs get signing => SigningActs(
    strings,
    'legal.filing.signing',
    ask: (stage) => _api.ask(_id, stage),
    decide: (stage, body) => _api.decide(_id, stage, body),
  );

  /// The one thing this filing waits for from this reader, or null.
  RecordAct? get next {
    final waiting = mapOf(one['waiting']);

    return switch (nextOf(one)) {
      FilingStep.decide => signing.signing(stageOf(waiting['operation']), '${waiting['digest']}'),
      FilingStep.outcome => recordAnswer(primary: true),
      FilingStep.approval => signing.asking('approval'),
      FilingStep.review => signing.asking('review'),
      FilingStep.fill => fill(primary: true),
      FilingStep.make => makeDocument(primary: true),
      FilingStep.handIn => handIn(primary: true),
      null => null,
    };
  }

  RecordAct? get sendBack {
    final waiting = mapOf(one['waiting']);

    return nextOf(one) == FilingStep.decide
        ? signing.sendingBack(stageOf(waiting['operation']), '${waiting['digest']}')
        : null;
  }

  // ─── What it says ───

  RecordAct fill({bool primary = false}) {
    final lines = answersOf(one);
    bool figure(Json line) => line['type'] == 'money' || line['type'] == 'number';

    return RecordAct.asking(
      _said('lines.fill'),
      () => FormSheet(
        title: _said('lines.fill'),
        action: strings('app.save'),
        body: _said('lines.fillBody'),
        held: {for (final line in lines) '${line['key']}': line['value']},
        asks: (_) => [
          for (final line in lines)
            switch ('${inLanguage(strings, line['label'], line['label_ar'])}') {
              final label when line['type'] == 'date' => FormAsk.day(
                '${line['key']}',
                label,
                required: line['required'] == true,
              ),
              final label => FormAsk.words(
                '${line['key']}',
                label,
                hint: line['currency'] as String?,
                number: figure(line),
                lines: figure(line) ? 1 : 2,
                required: line['required'] == true,
              ),
            },
        ],
        send: (answers) => _api.answer(_id, {
          for (final line in lines)
            '${line['key']}': switch (_filled(answers[line['key']])) {
              final words? when figure(line) => figureTyped(words),
              final words => words,
            },
        }),
      ),
      primary: primary,
    );
  }

  RecordAct get chooseForm => RecordAct(
    _said('lines.chooseForm'),
    () => sheetOf(context, () => _api.options(idOf(one['legal_entity_id'])), (options) {
      final duty = _find(rowsOf(options['obligations']), one['legal_obligation_id']);
      final forms = rowsOf(_find(rowsOf(duty?['authorities']), one['authority_id'])?['forms']);

      return forms.isEmpty
          ? NothingToChoose(title: _said('lines.chooseForm'), why: _said('lines.noForms'))
          : FormSheet(
              title: _said('lines.chooseForm'),
              action: strings('app.save'),
              body: _said('lines.chooseFormBody'),
              held: {if (one['form_definition_id'] case final held?) 'form': '$held'},
              asks: (_) => [
                FormAsk.choice('form', _said('form'), [
                  for (final form in forms) ('${form['id']}', versionName(strings, form), null),
                ], hint: _said('noForm')),
              ],
              send: (answers) => _api.chooseForm(_id, int.tryParse('${answers['form']}')),
            );
    }),
  );

  // ─── Its documents ───

  RecordAct makeDocument({bool primary = false}) {
    final offered = listOf(_may['formats']);
    final inTaxonomy = listOf(_may['taxonomy_formats']);
    final formats = [
      for (final key in const ['pdf', 'xlsx', 'csv', 'xml', 'json', 'xbrl', 'ixbrl'])
        if (offered.contains(key)) key,
    ];
    // The authority's own, approved for this form and period. Each says what kind of file it is.
    final layouts = rowsOf(_may['layouts']);
    const ownLayout = 'layout';
    final end = '${one['period_to']}';

    return RecordAct(
      _said('documents.make'),
      () => sheetOf(
        context,
        () async =>
            inTaxonomy.isEmpty ? const <Json>[] : await _api.taxonomies(idOf(one['authority_id'])),
        (all) {
          final versions = [
            for (final row in all)
              if (row['status'] == 'approved' &&
                  '${row['effective_from']}'.compareTo(end) <= 0 &&
                  (row['effective_to'] == null || '${row['effective_to']}'.compareTo(end) >= 0))
                row,
          ];

          return FormSheet(
            title: _said('documents.make'),
            action: _said('documents.make'),
            body: _said('documents.makeBody'),
            held: {
              'format': 'pdf',
              if (versions.length == 1) 'taxonomy': '${versions.single['id']}',
              if (layouts.length == 1) 'layout': '${layouts.single['id']}',
            },
            asks: (answers) => [
              FormAsk.choice('format', _said('documents.format'), [
                for (final key in formats) (key, formatName(key), null),
                if (layouts.isNotEmpty) (ownLayout, _said('documents.ownLayout'), null),
              ], required: true),
              if (answers['format'] == ownLayout) ...[
                FormAsk.choice('layout', _said('documents.layout'), [
                  for (final row in layouts)
                    (
                      '${row['id']}',
                      _said('documents.inLayout', {
                        'layout': isolated(
                          inLanguage(strings, row['title'], row['title_ar']) ?? '${row['id']}',
                        ),
                        'format': isolated(formatName(row['format'])),
                      }),
                      null,
                    ),
                ], required: true),
                _says('noRoom', _said('documents.inLayoutNote')),
              ],
              if (inTaxonomy.contains(answers['format']))
                versions.isEmpty
                    ? _says('taxonomy', _said('documents.noTaxonomy'), holds: true)
                    : FormAsk.choice('taxonomy', _said('documents.taxonomy'), [
                        for (final row in versions)
                          ('${row['id']}', versionName(strings, row), null),
                      ], required: true),
            ],
            send: (answers) => _api.makeDocument(
              _id,
              answers['format'] == ownLayout
                  ? {'layout_id': int.parse('${answers['layout']}')}
                  : {
                      'format': answers['format'],
                      if (inTaxonomy.contains(answers['format']))
                        'taxonomy_id': int.parse('${answers['taxonomy']}'),
                    },
            ),
          );
        },
      ),
      primary: primary,
    );
  }

  // ─── The authority ───

  /// A form that can carry the authority's own paper: one already on the entity's file, or one
  /// added now, which goes on that file like any other document and stays there. [wanted] says from
  /// the answers whether the form asks for one, and whether it can do without. [without] is what
  /// somebody who names no paper has to say in its place, or null where nothing has to be said.
  RecordAct _withPaper(
    String act,
    String paper, {
    String? body,
    Json held = const {},
    List<FormAsk> Function(Json answers)? asks,
    ({bool asked, bool needed}) Function(Json answers)? wanted,
    FormAsk? Function(Json answers)? without,
    required Future<Object?> Function(Json answers, int? paper) send,
    bool primary = false,
  }) {
    final mayAdd = desk.mayFile;
    ({bool asked, bool needed}) wants(Json answers) =>
        wanted?.call(answers) ?? (asked: true, needed: false);

    return RecordAct(
      act,
      () => sheetOf(context, _papers, (known) {
        // Added, and then not used because what it was for was refused: it is not added twice.
        int? added;

        return FormSheet(
          title: act,
          action: act,
          body: body,
          held: held,
          settle: (name, answers) {
            if (name != 'file') return;
            added = null;
            final called = (answers['file'] as ChosenFile?)?.name.replaceFirst(
              RegExp(r'\.[^.]+$'),
              '',
            );
            answers
              ..['title'] = called
              ..['title_ar'] = called;
          },
          asks: (answers) {
            final (:asked, :needed) = wants(answers);
            final chosen = answers['paper'] != null;
            final adding = answers['file'] != null;

            return [
              ...?asks?.call(answers),
              if (asked) ...[
                if (known.papers.isNotEmpty && !adding)
                  FormAsk.choice(
                    'paper',
                    paper,
                    [
                      for (final row in known.papers)
                        (
                          '${row['id']}',
                          isolated(inLanguage(strings, row['title'], row['title_ar']) ?? ''),
                          null,
                        ),
                    ],
                    hint: _said(mayAdd ? 'paper.noneOrAdd' : 'paper.noneChosen'),
                    required: needed && !mayAdd,
                  ),
                if (mayAdd && !chosen) ...[
                  FormAsk.file(
                    'file',
                    known.papers.isEmpty || adding ? paper : strings('legal.document.upload.file'),
                    known.kinds,
                    required: needed,
                  ),
                  if (adding) ...bothAsks(strings, 'title', _said('paper.called'), required: true),
                ],
                if (!mayAdd && known.papers.isEmpty)
                  _says('paper', _said('paper.mayNotAdd'), holds: needed),
              ],
              if (!chosen && !adding) ?without?.call(answers),
            ];
          },
          send: (answers) async {
            final asked = wants(answers).asked;
            final file = answers['file'] as ChosenFile?;
            if (asked && file != null) {
              added ??= await desk.papers.filed(file, {
                'classification': 'government_correspondence',
                'title': answers['title'],
                'title_ar': answers['title_ar'],
              });
            }

            return send(answers, !asked ? null : added ?? int.tryParse('${answers['paper']}'));
          },
        );
      }),
      primary: primary,
    );
  }

  /// What came from an authority and is on the entity's file, and the kinds of file it takes.
  Future<({List<Json> papers, List<String> kinds})> _papers() async {
    final [answer as Json, words as Json] = await Future.wait<Object>([
      desk.papers.documents(const {'classification': 'government_correspondence'}, perPage: 100),
      desk.papers.documentWords(),
    ]);

    return (
      papers: [
        for (final row in rowsOf(answer['data']))
          if (row['title'] != null && row['withheld'] != true) row,
      ],
      kinds: [for (final kind in listOf(words['accepted_extensions'])) '$kind'],
    );
  }

  RecordAct handIn({bool primary = false}) {
    final approved = [
      for (final row in rowsOf(one['documents']))
        if (row['is_approved'] == true) row,
    ];

    return _withPaper(
      _said('authorityPart.handIn'),
      _said('paper.receipt'),
      body: _said('authorityPart.handInBody'),
      held: {
        'submitted_at': today,
        if (approved.length > 1) 'document_id': '${approved.first['id']}',
      },
      asks: (_) => [
        if (approved.length > 1)
          FormAsk.choice('document_id', _said('authorityPart.which'), [
            for (final row in approved) ('${row['id']}', documentName(strings, row), null),
          ], required: true),
        FormAsk.day('submitted_at', _said('authorityPart.when'), required: true),
        FormAsk.words(
          'submission_reference',
          _said('reference'),
          hint: _said('authorityPart.referenceHint'),
        ),
        FormAsk.words('note', _said('signing.note'), lines: 2),
      ],
      // Somebody's word and nothing else, so they say in as many words that they have nothing else.
      without: (answers) => _filled(answers['submission_reference']) == null
          ? FormAsk.yes('neither', _said('authorityPart.haveNeither'), required: true)
          : null,
      send: (answers, paper) => _api.handIn(_id, {
        'submitted_at': answers['submitted_at'],
        'document_id': ?int.tryParse('${answers['document_id']}'),
        'submission_reference': ?_filled(answers['submission_reference']),
        'note': ?_filled(answers['note']),
        'receipt_document_id': ?paper,
        if (paper == null && _filled(answers['submission_reference']) == null)
          'nothing_to_show': answers['neither'] == true,
      }),
      primary: primary,
    );
  }

  RecordAct addReceipt(Json submission) => _withPaper(
    _said('authorityPart.addReceipt'),
    _said('paper.receipt'),
    wanted: (_) => (asked: true, needed: true),
    send: (_, paper) => _api.addReceipt(idOf(submission['id']), paper!),
  );

  /// Asking the authority's own system what became of one that was sent from here. That it was asked
  /// is written on the filing whatever came of it, so the filing is read again either way. Where the
  /// filing then says itself why the answer was not taken, that is not said a second time.
  RecordAct askAbout(Json submission) => RecordAct(_said('authorityPart.asking.ask'), () async {
    final page = RecordPage.of(context);

    try {
      return await _api.askAbout(idOf(submission['id']));
    } on ApiException catch (refusal) {
      if (!page.mounted) rethrow;
      await page.again();

      final now = _find(rowsOf(page.record?['submissions']), submission['id']);
      final told = now == null ? const <String>[] : notTakenBecause(strings, now);
      if (refusalsOf(strings, refusal).every(told.contains)) return null;

      rethrow;
    }
  });

  /// What the authority answered, to the last filing it has not answered or to [submission]. Where
  /// its system answered and this platform could take that for no decision, whoever read it says what
  /// it means.
  RecordAct recordAnswer({Json? submission, bool primary = false}) {
    final about =
        submission ??
        rowsOf(one['submissions']).where((row) => row['outcome'] == null).firstOrNull ??
        const {};
    final read = answerToRead(about) != null;
    String said(String key) => _said('authorityPart.outcome.$key');
    bool onPaper(Json answers) => answers['source'] == 'authority_evidence';

    return _withPaper(
      said('record'),
      _said('paper.answer'),
      body: said('body'),
      held: {'outcome_on': today, 'source': read ? 'its_system' : 'authority_evidence'},
      asks: (answers) => [
        FormAsk.choice('outcome', said('label'), [
          for (final value in const ['accepted', 'rejected']) (value, said(value), null),
        ], required: true),
        FormAsk.day('outcome_on', said('on'), required: true),
        if (answers['outcome'] == 'rejected')
          FormAsk.words('outcome_reason', said('reason'), required: true, lines: 3),
        FormAsk.choice('source', said('source'), [
          for (final value in [if (read) 'its_system', 'authority_evidence', 'manual_entry'])
            (value, said('from.$value'), null),
        ], required: true),
      ],
      wanted: (answers) => (asked: onPaper(answers), needed: onPaper(answers)),
      send: (answers, paper) => _api.recordOutcome(idOf(about['id']), {
        'outcome': answers['outcome'],
        'outcome_on': answers['outcome_on'],
        'source': answers['source'] == 'its_system' ? 'authority_evidence' : answers['source'],
        if (answers['outcome'] == 'rejected') 'outcome_reason': _filled(answers['outcome_reason']),
        'document_id': ?paper,
      }),
      primary: primary,
    );
  }

  RecordAct get askToSend => RecordAct(_said('sending.ask'), () => _api.askToSend(_id));

  RecordAct get sendFromHere => RecordAct.asking(
    _said('sending.send'),
    () => FormSheet(
      title: _said('sending.send'),
      action: _said('sending.send'),
      body: _said('sending.ready'),
      send: (_) => _api.send(_id),
    ),
  );

  RecordAct get amend => RecordAct.asking(
    _said('versions.amend'),
    () => FormSheet(
      title: _said('versions.amend'),
      action: _said('versions.amend'),
      body: _said('versions.amendBody'),
      asks: (_) => [FormAsk.words('reason', _said('versions.why'), required: true, lines: 3)],
      send: (answers) => _api.amend(_id, '${answers['reason']}'.trim()),
    ),
  );
}
