/// What a person does with a contract that is being written, and the sheets it is done from.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'choosing.dart';
import 'contract_beginning.dart';
import 'contract_pieces.dart';
import 'contract_writing.dart';
import 'document_acts.dart';
import 'paper_pieces.dart';
import 'paper_words.dart' show PaperWords;

/// The request as it was put to whoever decides it, to read or to decide.
Widget approvalOfContract(OpenContract open, Json approval) => ApprovalSheet(
  auth: open.desk.auth,
  filters: open.desk.filters,
  desk: open.desk,
  id: idOf(approval['id']),
);

/// The one thing to do about it next, or null where it waits for somebody else.
RecordAct? nextOf(BuildContext context, OpenContract open) {
  final strings = Strings.of(context);
  String w(String key) => strings('legal.contractText.$key');

  return switch (contractStep(open.text)) {
    ContractStep.decide => RecordAct.asking(
      strings('legal.letter.approval.decide'),
      () => approvalOfContract(open, mapOf(open.text['approval'])),
      primary: true,
    ),
    ContractStep.fill => RecordAct.asking(
      w('fill.do'),
      () => _fillSheet(strings, open),
      primary: true,
    ),
    ContractStep.write => RecordAct(w('write'), () => writeContract(context, open), primary: true),
    ContractStep.ask => RecordAct.asking(
      strings('legal.letter.approval.ask'),
      () => _askSheet(strings, open),
      primary: true,
    ),
    ContractStep.signed => RecordAct.asking(
      w('end.signed'),
      () => _signedSheet(strings, open),
      primary: true,
    ),
    ContractStep.draft => RecordAct.asking(
      w('begin.draft'),
      () => draftSheet(strings, open.desk, template: open.id),
      primary: true,
    ),
    null => null,
  };
}

/// Changing its words, where that is not the next thing already.
RecordAct? changing(BuildContext context, OpenContract open) =>
    !open.mayWrite || contractStep(open.text) == ContractStep.write
    ? null
    : RecordAct(
        Strings.of(context)('legal.contractText.write'),
        () => writeContract(context, open),
      );

/// What else can be done about it, beside the next thing and its words.
List<RecordAct> actsOn(BuildContext context, OpenContract open) {
  final strings = Strings.of(context);
  if (!open.mayWrite) return const [];

  return [
    if (open.text['may_make_its_paper'] == true)
      RecordAct(strings('legal.contractText.makePaper'), () => open.act('paper')),
    RecordAct.asking(
      strings('legal.contractText.end.aside'),
      () => _asideSheet(strings, open),
      quiet: true,
    ),
  ];
}

/// A field for each open place, with what is on record for it by now. One in both languages is asked
/// for in both. What is on record is taken where its field is left empty, and the hint says so.
Widget _fillSheet(Strings strings, OpenContract open) {
  final text = open.text;
  String? known(Json place) {
    final one = rowsOf(text['on_record']).where((row) => row['name'] == place['name']).firstOrNull;
    final value = inLanguage(strings, one?['value'], one?['value_ar']);

    return value == null
        ? inLanguage(
            strings,
            mapOf(one?['withheld_because'])['en'],
            mapOf(one?['withheld_because'])['ar'],
          )
        : strings('legal.contractText.fill.known', {
            'value': named(value),
            'from': nameOf(strings, one?['from']) ?? '',
          });
  }

  return FormSheet(
    title: strings('legal.contractText.fill.do'),
    body: strings('legal.contractText.fill.body'),
    action: strings('legal.contractText.fill.do'),
    asks: (_) => [
      for (final (at, place) in rowsOf(mapOf(text['open'])['places']).indexed)
        if (listOf(place['languages']).length > 1)
          ...inBoth(strings, 'p$at', placeName(strings, place), hint: known(place))
        else
          FormAsk.words('p$at', placeName(strings, place), hint: known(place)),
    ],
    send: (answers) =>
        open.act('places', {...open.asItStands, 'places': typedPlaces(text, answers)}),
  );
}

Widget _askSheet(Strings strings, OpenContract open) => FormSheet(
  title: strings('legal.letter.approval.ask'),
  body: strings('legal.contractText.approval.askBody'),
  action: strings('legal.letter.approval.ask'),
  asks: (_) => [FormAsk.words('note', strings('legal.letter.approval.note'), lines: 3)],
  send: (answers) => open.act('approval-request', {
    if ('${answers['note'] ?? ''}'.trim() case final note when note.isNotEmpty) 'note': note,
  }),
);

/// The signed contract has to be on file before it can be named here.
Widget _signedSheet(Strings strings, OpenContract open) => ReadySheet<PaperWords>(
  load: () => PaperWords.of(open.desk),
  builder: (context, words) => FormSheet(
    title: strings('legal.contractText.end.signed'),
    body: strings('legal.contractText.end.signedBody'),
    action: strings('legal.contractText.end.signed'),
    asks: (_) => [
      paperAsk(
        strings,
        open.desk,
        words,
        label: strings('legal.contractText.end.paper'),
        hint: strings('legal.contractText.end.paperHint'),
        among: const {'classification': 'contract'},
      ),
    ],
    send: (answers) => open.act('ending', {'document_id': idOf(mapOf(answers['document'])['id'])}),
  ),
);

Widget _asideSheet(Strings strings, OpenContract open) => reasonSheet(
  strings,
  title: strings('legal.contractText.end.aside'),
  body: strings('legal.contractText.end.${open.isDraft ? 'asideDraft' : 'asideTemplate'}'),
  label: strings('legal.contractText.end.why'),
  send: (reason) => open.act('ending', {'because': reason}),
);

/// Asks a model to word one clause. What it is told and what it is not is said before anything is
/// sent to it.
Widget modelSheet(Strings strings, OpenContract open, Json clause) => FormSheet(
  title: strings('legal.contractText.model.ask'),
  body: strings('legal.contractText.model.told'),
  action: strings('legal.contractText.model.do'),
  asks: (_) => [
    FormAsk.words(
      'says',
      strings('legal.contractText.model.says'),
      hint: strings('legal.contractText.model.saysHint'),
      required: true,
      lines: 3,
    ),
  ],
  send: (answers) => open.act('wording', {
    ...open.asItStands,
    'clause': clause['key'],
    'says': '${answers['says']}'.trim(),
  }),
);
