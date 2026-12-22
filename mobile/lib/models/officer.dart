/// What the pages about the legal officer and the acts outside read out of an answer.
///
/// The rules are the web's (`legalOfficer.js` and `legalOutside.js` in `resources/js/lib`).
library;

import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'compliance_forms.dart' show figureTyped;
import 'duties.dart' show saidOf;
import 'json.dart';
import 'papers.dart';

Signal runSignal(Object? state) => switch (state) {
  'running' => Signal.info,
  'finished' => Signal.positive,
  'incomplete' => Signal.warning,
  _ => Signal.danger,
};

Signal stepSignal(Object? state) => switch (state) {
  'running' => Signal.info,
  'done' => Signal.positive,
  'partly' || 'refused' => Signal.warning,
  'failed' => Signal.danger,
  _ => Signal.none,
};

Signal suggestionSignal(Object? state) => switch (state) {
  'proposed' => Signal.info,
  'accepted' => Signal.positive,
  _ => Signal.none,
};

Signal allowedSignal(Object? state) => switch (state) {
  'allowed' => Signal.positive,
  'waiting' => Signal.info,
  'expired' => Signal.warning,
  _ => Signal.none,
};

/// What it does without anybody, as against what always takes a person.
bool isAlone(Json operation) => operation['class'] == 'autonomous';

typedef Undone = ({String step, String what, int count});

/// Everything a run could not do, a line for each: what a step left undone and why it was stopped,
/// then the companies it was not let into.
List<Undone> undoneOf(Strings strings, Json run) => [
  for (final step in rowsOf(run['steps'])) ...[
    for (final one in rowsOf(step['not_done']))
      (
        step: saidOf(strings, step['name']) ?? '',
        what: saidOf(strings, one) ?? '',
        count: idOf(one['count'] ?? 0),
      ),
    if (saidOf(strings, step['why']) case final why?)
      (step: saidOf(strings, step['name']) ?? '', what: why, count: 0),
  ],
  for (final one in rowsOf(run['left_out']))
    (
      step: one['company'] as String? ?? strings('legal.officer.run.hiddenCompany'),
      what: saidOf(strings, one['why']) ?? '',
      count: 0,
    ),
];

/// "Pay: Annual licence fee", or the act alone where nothing on file says what it is about.
String outsideName(Strings strings, Json row) {
  final act = saidOf(strings, row['operation']) ?? '';
  final about = mapOrNull(row['about']);
  final title =
      inLanguage(strings, about?['title'], about?['title_ar']) ?? saidOf(strings, about?['kind']);

  return title == null ? act : strings('legal.outside.named', {'what': act, 'of': named(title)});
}

/// The kinds of record an act can be about. Each is chosen in a box of its own, so that a number
/// never goes out under another kind.
const outsideRecords = ['duty', 'filing', 'letter', 'document', 'record'];

/// The kinds an act can be about, out of the acts the server sends.
List<Json> kindsFor(List<Json> operations, Object? operation) =>
    rowsOf(operations.where((one) => one['key'] == operation).firstOrNull?['can_be_about']);

/// The request the server reads: one record under its own kind, one day whichever box it was given
/// in, and the amount beside its currency.
Json outsideBody(Json filled) {
  final body = {...filled};
  final kind = outsideRecords.where((one) => body.containsKey('${one}_id')).firstOrNull;

  if (kind != null) {
    body['subject_kind'] = kind;
    body['subject_id'] = body.remove('${kind}_id');
  }
  if (body.remove('by') case final day?) body['due_on'] = day;
  if (mapOrNull(body.remove('amount')) case final money?) {
    body['amount'] = figureTyped(money['amount']);
    body['currency'] = '${money['currency'] ?? ''}';
  }

  return body;
}
