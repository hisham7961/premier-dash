/// Beginning to write a contract, wherever it is asked for: the page of drafts, the documents, the
/// entry of a contract, or a template that is in use.
///
/// A draft begins from a template somebody approved. Where there is none yet the sheet asks for that
/// first, and says why.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bothOf;

/// A template for any kind of contract is offered for every one.
const _any = 'other';

List<Choice> _choices(Strings strings, Object? rows, [List<Object?>? keys]) => [
  for (final row in rowsOf(rows))
    if (keys == null || keys.contains(row['key']))
      ('${row['key']}', nameOf(strings, row) ?? '${row['key']}', null),
];

/// Either language will do for a name.
const _named = [
  {'title', 'title_ar'},
];

/// Answers with the template as it stands once it was begun.
Widget templateSheet(Strings strings, Desk desk) => ReadySheet<Json>(
  load: desk.papers.contractWords,
  builder: (context, words) =>
      _forTemplate(strings, desk, words, strings('legal.contractText.begin.templateBody')),
);

/// Answers with the draft as it stands once it was begun, or with a template where there was none to
/// begin from. [record] is the contract's number in the register, [template] that of one in use.
/// [about] names the contract it is begun from.
Widget draftSheet(Strings strings, Desk desk, {int? record, int? template, String? about}) =>
    ReadySheet<(Json, Json)>(
      load: () => bothOf(
        desk.papers.contractWords(),
        desk.papers.contractTexts(const {'kind': 'draft'}, perPage: 1),
      ),
      builder: (context, known) {
        final (words, answer) = known;
        final begin = mapOf(mapOf(answer['meta'])['begin']);

        if (mapOrNull(begin['no_draft_because']) case final why?) {
          return NothingToAsk(
            title: strings('legal.contractText.begin.draft'),
            why: labelOf(strings, why, ''),
          );
        }

        return rowsOf(begin['templates']).isEmpty
            ? _forTemplate(strings, desk, words, strings('legal.contractText.begin.templateFirst'))
            : _forDraft(
                strings,
                desk,
                words,
                begin,
                record: record,
                template: template,
                about: about,
              );
      },
    );

Widget _forTemplate(Strings strings, Desk desk, Json words, String body) {
  String w(String key) => strings('legal.contractText.begin.$key');

  return AskSheet(
    title: w('template'),
    action: w('templateDo'),
    body: body,
    held: const {'headings': true},
    oneOf: _named,
    asks: (_) => [
      FormAsk.choice(
        'contract_type',
        w('type'),
        _choices(strings, words['types']),
        hint: w('typeHint'),
        required: true,
      ),
      FormAsk.choice(
        'language',
        w('language'),
        _choices(strings, words['languages']),
        required: true,
      ),
      ...inBoth(strings, 'title', w('name')),
      FormAsk.yes('headings', w('headings'), hint: w('headingsHint')),
    ],
    send: (body) {
      final usual = headingsOf(words, body['contract_type'], body['language']);

      return desk.papers.beginContract({
        for (final MapEntry(key: name, :value) in body.entries)
          if (name != 'headings') name: value,
        'kind': 'template',
        // A text has at least one clause. The first one is empty but for a heading somebody changes.
        'clauses': body['headings'] == true ? usual : usual.take(1).toList(),
      });
    },
  );
}

Widget _forDraft(
  Strings strings,
  Desk desk,
  Json words,
  Json begin, {
  required int? record,
  required int? template,
  String? about,
}) {
  String w(String key) => strings('legal.contractText.begin.$key');

  final contracts = rowsOf(begin['contracts']);
  // One that is being written already is gone on with, and not begun again.
  final free = [
    for (final one in contracts)
      if (one['draft_id'] == null) one,
  ];
  final templates = rowsOf(begin['templates']);

  List<Json> fitting(Object? contract) {
    final kind = contracts.where((one) => '${one['id']}' == '$contract').firstOrNull;

    return [
      for (final one in templates)
        if (kind == null || [_any, kind['contract_type']].contains(one['contract_type'])) one,
    ];
  }

  List<dynamic> languages(Json answers) => listOf(
    templates
        .where((one) => '${one['id']}' == '${answers['template_id']}')
        .firstOrNull?['languages'],
  );

  return AskSheet(
    about: about,
    title: w('draft'),
    action: w('draftDo'),
    body: w('draftBody'),
    // Unanswered, the draft is written as the template is and called as its contract or its template.
    mayWait: const {'language', 'title', 'title_ar'},
    held: {
      'record_id': '${record ?? ''}',
      'template_id': template == null ? null : '$template',
      'language': '',
    },
    asks: (answers) {
      final offered = fitting(answers['record_id']);
      final written = languages(answers);

      return [
        if (free.isNotEmpty)
          FormAsk.choice('record_id', w('record'), [
            ('', w('noRecord'), null),
            for (final one in free) ('${one['id']}', named(titleOf(strings, one)), null),
          ], hint: w('recordHint')),
        FormAsk.choice(
          'template_id',
          w('from'),
          [for (final one in offered) ('${one['id']}', named(titleOf(strings, one)), null)],
          hint: offered.isEmpty ? w('noneFits') : null,
          required: true,
        ),
        if (written.length > 1)
          FormAsk.choice('language', w('language'), [
            ('', w('asTemplate'), null),
            ..._choices(strings, words['languages'], written),
          ]),
        ...inBoth(strings, 'title', w('name'), hint: w('nameHint')),
      ];
    },
    settle: (name, answers) {
      // Emptied, each of the two says what it says while nobody chose.
      answers['record_id'] ??= '';
      answers['language'] ??= '';
      if (!fitting(answers['record_id'])
          .any((one) => '${one['id']}' == '${answers['template_id']}')) {
        answers['template_id'] = null;
      }
      if (!languages(answers).contains(answers['language'])) answers['language'] = '';
    },
    send: (body) => desk.papers.beginContract({
      for (final MapEntry(key: name, :value) in body.entries)
        if (value != null) name: name.endsWith('_id') ? int.parse('$value') : value,
      'kind': 'draft',
    }),
  );
}
