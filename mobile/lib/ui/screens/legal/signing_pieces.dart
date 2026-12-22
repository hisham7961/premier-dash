/// Signing something that has to be reviewed and then approved: asking for it, giving it, sending it
/// back, and what was signed so far.
///
/// A closing period and a government filing are signed in the same way, each in its own words, which
/// are under `<words>.` in the string tables.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal, daysUntil;
import '../../../models/papers.dart';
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

/// Shows a form over a record's page, and the record as it then stands.
Future<void> askOver(BuildContext context, Widget sheet) async {
  final answer = await showSheet<Object>(context, sheet);
  if (answer != null && context.mounted) await RecordPage.of(context).again();
}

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
      asks: (_) => [
        FormAsk.words(
          'qualification',
          _said('standing'),
          hint: _said('standingHint'),
          required: true,
        ),
        FormAsk.words('note', _said('note'), lines: 2),
      ],
      send: (answers) => decide(stage, {
        'decision': 'approve',
        'seen_digest': digest,
        for (final name in ['qualification', 'note'])
          if ('${answers[name] ?? ''}'.trim().isNotEmpty) name: '${answers[name]}'.trim(),
      }),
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
  const SignatureRow(this.row, {super.key, required this.name, required this.words, this.stands});

  final Json row;

  /// Which signature it is: a review, the final approval.
  final String name;
  final String words;

  /// Whether it covers what is signed as it is now. Null where that is not asked of it.
  final bool? stands;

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

    return RecordRow(
      title: name,
      end: StateChip(said('status.$status'), switch (status) {
        'pending' => Signal.warning,
        'approved' => Signal.positive,
        'rejected' => Signal.danger,
        _ => Signal.none,
      }),
      lines: [
        said('asked', by('requested_by', 'requested_at')),
        if (row['decided_at'] != null && row['decided_by'] != null)
          said('by.$status', by('decided_by', 'decided_at')),
        if (row['qualification'] case final standing?) said('as', {'standing': named(standing)}),
        if (stands case final now? when status == 'approved') said(now ? 'now' : 'earlier'),
      ],
      children: [
        if (row['note'] case final note? when '$note'.trim().isNotEmpty) QuoteText('$note'),
      ],
    );
  }
}
