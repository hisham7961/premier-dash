/// How a filing is put into words. A colour only ever repeats the word beside it.
library;

import '../l10n/strings.dart';
import 'compliance.dart' show Signal;
import 'json.dart';
import 'papers.dart';

const reviewAct = 'legal.filing.review';
const approvalAct = 'legal.filing.approve';
const sendingAct = 'legal.filing.submit_external';

/// The two stages of signing, as the addresses name them.
String stageOf(Object? operation) => operation == approvalAct ? 'approval' : 'review';

/// Where a filing stands in the register.
Signal statusSignal(Object? status) => switch (status) {
  'in_review' || 'approved' || 'submitted' => Signal.info,
  'accepted' => Signal.positive,
  'rejected' => Signal.danger,
  _ => Signal.none,
};

/// The way of a filing from the first figure to what the authority said, in order.
const filingWay = ['prepare', 'review', 'approve', 'hand_in', 'answer'];

/// Where a step of that way stands. [now] is the one that is not taken yet, [bad] the answer that turned it down.
enum StepAt { done, now, open, bad }

/// How many steps are behind it, by its status in the register or by the word of its own page ([standingOf]).
const _behind = {
  'draft': 0,
  'in_review': 1,
  'approved': 3,
  'submitted': 4,
  'accepted': 5,
  'rejected': 4,
  'notReady': 0,
  'invalidated': 0,
  'ready': 1,
  'askedReview': 1,
  'reviewedHeld': 2,
  'reviewed': 2,
  'askedApproval': 2,
};

/// The five steps of a filing that stands at [standing], or none of them taken where there is no filing yet.
List<StepAt> stepsOf(String? standing) {
  final behind = _behind[standing];

  return [
    for (final (n, _) in filingWay.indexed)
      if (behind == null || n > behind)
        StepAt.open
      else if (n < behind)
        StepAt.done
      else
        standing == 'rejected' ? StepAt.bad : StepAt.now,
  ];
}

/// A format by the name people call it. They are names, and the same in both languages.
String formatName(Object? format) => format == 'ixbrl' ? 'iXBRL' : '$format'.toUpperCase();

/// Read by a program, which is told what the file looks like by its schema.
bool isForAProgram(Object? format) => format == 'xml' || format == 'json';

/// The last signature of a stage that still covers the document the filing has now.
Json? signedBy(Json one, String operation) =>
    rowsOf(one['requests'])
        .where((row) => row['operation'] == operation && row['stands'] == true)
        .firstOrNull;

/// Whether the authority has it.
bool isFiled(Json one) => mapOf(one['readiness'])['state'] == 'handed_in';

/// What the authority's system answered about one that was handed to it, where this platform could
/// not take it for a decision and nobody has recorded what it says.
Json? answerToRead(Json? submission) => mapOrNull(mapOf(submission?['asking'])['heard']);

/// Where one filing stands, as one word for its page.
///
/// The register's status is not enough: a filing in review may be waiting for a signature, may have
/// it, or may have changed underneath it.
String standingOf(Json one) {
  final readiness = mapOf(one['readiness']);
  final next = listOf(readiness['may_ask']);
  final waiting = mapOrNull(one['waiting']);

  if (isFiled(one)) return '${one['status']}';
  if (waiting != null) {
    return stageOf(waiting['operation']) == 'review' ? 'askedReview' : 'askedApproval';
  }
  if (readiness['state'] == 'ready_to_submit') return 'approved';
  if (one['status'] == 'approved') return 'invalidated';
  if (next.contains(approvalAct)) return 'reviewed';
  if (next.contains(reviewAct)) return 'ready';

  return signedBy(one, reviewAct) == null ? 'notReady' : 'reviewedHeld';
}

Signal standingSignal(String standing) => switch (standing) {
  'approved' || 'accepted' => Signal.positive,
  'invalidated' || 'rejected' => Signal.danger,
  'notReady' || 'reviewedHeld' => Signal.warning,
  _ => Signal.none,
};

/// The fields a person fills in: those the form asks for, and those of its figures that a company's own
/// books do not say and its papers do.
List<Json> answersOf(Json one) => [
  for (final line in rowsOf(one['lines']))
    if (line['source'] == 'answer' || line['may_be_typed'] == true) line,
];

/// Nobody has filled it in yet. A figure from a paper says why it is missing, and is then not merely
/// unanswered.
bool _waits(Json line) =>
    line['may_be_typed'] == true ? line['state'] != 'filled' : line['state'] == 'unanswered';

bool _met(Json one, String key) =>
    rowsOf(mapOf(one['readiness'])['checks'])
        .where((check) => check['key'] == key)
        .firstOrNull?['met'] ==
    true;

enum FilingStep { decide, outcome, approval, review, fill, make, handIn }

/// The next thing this reader may do about a filing, or null. The page offers it once, at its foot;
/// the part of the page it belongs to offers it only while something else comes first.
FilingStep? nextOf(Json one) {
  final may = mapOf(one['may']);

  if (mapOf(one['waiting'])['may_decide'] == true) return FilingStep.decide;
  if (may['record_outcome'] == true) return FilingStep.outcome;
  if (may['request_approval'] == true) return FilingStep.approval;
  if (may['request_review'] == true) return FilingStep.review;
  if (may['change'] == true && answersOf(one).any(_waits)) return FilingStep.fill;
  if (may['make_document'] == true && _met(one, 'fields') && !_met(one, 'document')) {
    return FilingStep.make;
  }

  // One that is approved can be handed in, and one that moved since it was may already have been.
  return may['record_submission'] == true ? FilingStep.handIn : null;
}

/// The lines of a form under the headings it gives them, in its order.
List<({String? title, List<Json> lines})> bySection(Strings strings, List<Json> lines) {
  final parts = <({String? title, List<Json> lines})>[];

  for (final line in lines) {
    final title = inLanguage(strings, line['section'], line['section_ar']);
    if (parts.isEmpty || parts.last.title != title) parts.add((title: title, lines: []));
    parts.last.lines.add(line);
  }

  return parts;
}

/// The day the duty was due, which was the day of the original. An amendment of it has none of its
/// own and is not late by it.
String? dueOf(Json row) => row['version'] == 1 ? row['due_on'] as String? : null;

/// The periods a report put together here can cover: calendar ones, an authority asks for no other.
const reportPeriods = [
  'last_month',
  'last_quarter',
  'last_year',
  'this_month',
  'this_quarter',
  'this_year',
];
