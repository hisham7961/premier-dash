/// How a closing period is put into words and signals. The rules are the web's (`lib/closing.js`),
/// so that both clients say the same of the same period.
library;

import '../core/formats.dart';
import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'json.dart';
import 'papers.dart';

/// Where a period stands in its life. The word beside it says the same.
Signal stageSignal(Object? status) => switch (status) {
  'in_progress' || 'in_review' => Signal.info,
  'approved' => Signal.positive,
  'reopened' => Signal.warning,
  _ => Signal.none,
};

/// How ready it is to be signed.
Signal readinessSignal(Object? state) => switch (state) {
  'blocked' => Signal.warning,
  'approval_recorded' => Signal.positive,
  'approval_invalidated' => Signal.danger,
  _ => Signal.none,
};

/// Everything asked and signed on one period, the latest first.
List<Json> chainOf(Json readiness) => rowsOf(mapOf(readiness['approval'])['chain']);

/// The signature a later change undid: the final approval where one was given, else the review. One
/// taken back undid itself.
Json? undoneBy(Json readiness) {
  final given = [
    for (final row in chainOf(readiness))
      if (row['status'] == 'approved' && row['taken_back'] == null) row,
  ];

  return given.where((row) => '${row['operation']}'.endsWith('approve')).firstOrNull ??
      given.firstOrNull;
}

/// A review and an approval cover the figures of the period. Agreeing to open it again covers none.
bool coversTheFigures(Json row) => !'${row['about']}'.endsWith('reopen');

/// The last signature somebody took back, for as long as nobody was asked again after it.
Json? takenBackLast(Json readiness) {
  final chain = chainOf(readiness);
  final at = chain.indexWhere((row) => row['taken_back'] != null && coversTheFigures(row));
  if (at < 0) return null;
  final since = chain.take(at).where((row) => row['status'] != 'superseded');

  // The other of two names stands beside it and says nothing new.
  return since.every((row) => row['beside'] == chain[at]['id']) ? chain[at] : null;
}

/// Names a line can hold, and how many there are besides.
const _onALine = 3;

String someOf(Strings strings, Iterable<Object?> names) {
  final all = [for (final name in names) named(name)];
  final formats = Formats(strings.locale.languageCode);
  final shown = formats.list(all.take(_onALine).toList());

  return all.length > _onALine
      ? strings('legal.closing.turn.andMore', {
          'names': shown,
          'n': formats.count(all.length - _onALine),
        })
      : shown;
}

/// The name of where it stands. A change can undo a review before anybody approves the close.
String standingName(Json readiness) {
  final state = '${readiness['state']}';

  return state == 'approval_invalidated' &&
          '${undoneBy(readiness)?['operation']}'.endsWith('review')
      ? 'review_invalidated'
      : state;
}

String periodName(Strings strings, Json one) =>
    inLanguage(strings, one['name'], one['name_ar']) ?? '${one['label'] ?? ''}';

/// Whether this reader could still review or approve the period. Doing some of the work on it ends
/// that, and is said first.
bool wouldGiveUp(Json one) =>
    rowsOf(one['steps']).any((part) => part['step'] != 'prepare' && part['why_not'] == null);

/// Reasons a close is held that the page already shows as rows of their own: a step, a question, one of
/// an adviser.
const _rows = {
  'checklist_item_outstanding',
  'missing_data_unanswered',
  'adviser_request_unanswered',
};

/// What holds the close and is nobody's step: the calendar, and the books themselves.
List<Json> heldByTheBooks(Json readiness) => [
  for (final hold in rowsOf(readiness['holding_the_close']))
    if (!_rows.contains(hold['reason'])) hold,
];

/// What holds the close, may be accepted as missing for a time, and has not been asked about. Empty for
/// somebody who may not ask.
List<Json> mayGoWithout(Json one) {
  final readiness = mapOf(one['readiness']);
  final asked = {
    for (final row in rowsOf(readiness['exceptions']))
      if (row['state'] == 'asked') (row['about'], row['subject']),
  };

  return [
    if (mapOf(one['may'])['ask_exception'] == true)
      for (final hold in rowsOf(readiness['holding_the_close']))
        if (hold['may_be_accepted'] == true && !asked.contains((hold['reason'], hold['subject'])))
          hold,
  ];
}

/// What is still to be done on one period: "3 steps and 1 answer missing". Null when nothing is.
String? stillOpen(Strings strings, Object? work) {
  final open = mapOf(work);
  int count(String key) => (open[key] as num?)?.toInt() ?? 0;
  final said = [
    if (count('steps') > 0) strings.plural('legal.closing.steps', count('steps')),
    if (count('missing') > 0) strings.plural('legal.closing.answers', count('missing')),
  ];

  return said.isEmpty ? null : Formats(strings.locale.languageCode).list(said);
}

/// A period not finished comes before one whose filing is further away, and an older one before a
/// newer.
int bySoonest(Json a, Json b) {
  String due(Json row) => '${mapOf(row['next_filing'])['due_on'] ?? '9999-12-31'}';
  final first = due(a).compareTo(due(b));

  return first != 0 ? first : '${a['period_start']}'.compareTo('${b['period_start']}');
}

/// The stage somebody may be asked for next, or null.
String? stageToAsk(Json one) => [
  'review',
  'approval',
].where((stage) => mapOf(one['may'])['request_$stage'] == true).firstOrNull;

/// A period is asked about once nothing holds it. Until then the page says what does.
bool nothingHolds(Json one) => listOf(mapOf(one['readiness'])['holding_the_close']).isEmpty;
