/// Signing something that has to be reviewed and then approved: asking for it, giving it, sending it
/// back, and what was signed so far.
///
/// A closing period and a government filing are signed in the same way, each in its own words, which
/// are under `<words>.` in the string tables. What only a closing has, two approvers and taking a
/// signature back, is in `closing_acts.dart`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, daysUntil;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';

/// How far off a day is, in words, and whether it wants attention.
Said daysAway(Strings strings, String day, {int soon = 14}) => switch (daysUntil(day)) {
  0 => (text: strings('legal.frame.dueToday'), tone: Urgency.warning),
  final left when left < 0 => (
    text: strings.plural('legal.frame.dueAgo', -left),
    tone: Urgency.danger,
  ),
  final left => (
    text: strings.plural('legal.frame.dueIn', left),
    tone: left <= soon ? Urgency.warning : null,
  ),
};

/// What a signature is given with: in what capacity, and what goes on the record beside it.
List<FormAsk> signatureAsks(Strings strings, String words) => [
  FormAsk.words(
    'qualification',
    strings('$words.standing'),
    hint: strings('$words.standingHint'),
    required: true,
  ),
  FormAsk.words('note', strings('$words.note'), lines: 2),
];

/// The answers to it, without a box that was left empty.
Json signatureOf(Json answers) => {
  for (final name in ['qualification', 'note'])
    if ('${answers[name] ?? ''}'.trim().isNotEmpty) name: '${answers[name]}'.trim(),
};

/// The forms of a review and of a final approval.
class SigningActs {
  const SigningActs(this.strings, this.words, {required this.ask, required this.decide});

  final Strings strings;

  /// `legal.closing.signing` or `legal.filing.signing`.
  final String words;
  final Future<Object?> Function(String stage) ask;
  final Future<Object?> Function(String stage, Json body) decide;

  String _said(String key) => strings('$words.$key');

  /// "Ask for a review", "Approve the period": what is done, and to which of the two stages.
  String _act(String act, String stage) =>
      _said('$act${stage == 'review' ? 'Review' : 'Approval'}');

  RecordAct asking(String stage) => RecordAct.asking(
    _act('ask', stage),
    () => FormSheet(
      title: _act('ask', stage),
      action: _act('ask', stage),
      body: _said('${stage}Asked'),
      send: (_) => ask(stage),
    ),
    primary: true,
  );

  /// Signs what was seen, and nothing it has become since: [digest] names it.
  RecordAct signing(String stage, String digest) => RecordAct.asking(
    _act('do', stage),
    () => FormSheet(
      title: _act('do', stage),
      action: _act('do', stage),
      body: _said('${stage}Body'),
      asks: (_) => signatureAsks(strings, words),
      send: (answers) =>
          decide(stage, {'decision': 'approve', 'seen_digest': digest, ...signatureOf(answers)}),
    ),
    primary: true,
  );

  RecordAct sendingBack(String stage, String digest) => RecordAct.asking(
    _said('sendBack'),
    () => FormSheet(
      title: _said('sendBack'),
      action: _said('sendBack'),
      body: _said('sendBackBody'),
      asks: (_) => [FormAsk.words('note', _said('whyBack'), required: true, lines: 3)],
      send: (answers) => decide(stage, {
        'decision': 'refuse',
        'seen_digest': digest,
        'note': '${answers['note']}'.trim(),
      }),
    ),
  );
}

/// One thing that was asked of somebody and what they answered.
class SignatureRow extends StatelessWidget {
  const SignatureRow(
    this.row, {
    super.key,
    required this.name,
    required this.words,
    this.stands,
    this.acts = const [],
  });

  final Json row;

  /// Which signature it is: a review, the final approval.
  final String name;
  final String words;

  /// Whether it covers what is signed as it is now. Null where that is not asked of it.
  final bool? stands;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key, [Json? args]) => strings('$words.$key', args);
    Json by(String who, String when) => {
      'name': named(row[who]),
      'date': isolated(formats.dateTime('${row[when]}')),
    };
    final status = '${row['status']}';
    // It was given, and no longer counts.
    final undone = mapOrNull(row['taken_back']);
    final isGiven = status == 'approved' && undone == null;
    // That it covers what stood here before is the news of a signature. Who signed it is said under it.
    final isEarlier = isGiven && stands == false;
    final note = '${row['note'] ?? ''}'.trim();

    return EntryRow(
      name: name,
      state: NewsMark(
        isEarlier ? said('earlier') : said(undone == null ? 'status.$status' : 'status.taken_back'),
        news: switch (status) {
          _ when undone != null || isEarlier => News.calm,
          'pending' => News.watch,
          'approved' => News.good,
          'rejected' => News.critical,
          _ => News.calm,
        },
      ),
      about: [
        if (isGiven && stands == true) said('now'),
        if (row['decided_at'] != null && row['decided_by'] != null)
          said('by.$status', by('decided_by', 'decided_at')),
        if (row['qualification'] case final standing?) said('as', {'standing': named(standing)}),
        if (undone != null)
          said('takenBack', {
            'name': named(undone['by']),
            'date': isolated(formats.dateTime('${undone['at']}')),
            'reason': written('${undone['why'] ?? ''}'),
          }),
        said('asked', by('requested_by', 'requested_at')),
      ].join('\n'),
      beneath: note.isEmpty && acts.nonNulls.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (note.isNotEmpty) QuoteText(note),
                if (acts.nonNulls.isNotEmpty) ActRow(acts),
              ],
            ),
    );
  }
}
