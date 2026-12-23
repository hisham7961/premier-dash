/// Two rules somebody thinks are one duty. They are counted once only after a second person agreed, and
/// that they are worded alike decides nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show AskSheet;
import 'law_pieces.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart' show SourceRights;

class RulePairs extends StatelessWidget {
  const RulePairs({
    super.key,
    required this.desk,
    required this.subject,
    required this.rules,
    required this.done,
  });

  final Desk desk;
  final int subject;

  /// The rules of the version on show, of which two can be said to be one.
  final List<Json> rules;
  final Future<void> Function(Object answer) done;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: Strings.of(context)('legal.law.pairs'),
    load: () => desk.rules.pairs(subject),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final found = rowsOf(answer['data']);
      final mayRaise = desk.keepsSources && rules.length > 1;
      if (found.isEmpty && !mayRaise) return const SizedBox.shrink();

      return Panel(
        title: strings('legal.law.pairs'),
        note: strings('legal.law.pairsNote'),
        rows: [for (final pair in found) _pair(context, strings, pair)],
        foot: mayRaise ? ActRow([_raise(strings)], done: done) : null,
      );
    },
  );

  RecordAct _raise(Strings strings) {
    final choices = [
      for (final rule in rules)
        ('${rule['rule_id']}', titleIn(strings, rule) ?? '', null as String?),
    ];

    return RecordAct.asking(
      strings('legal.law.raisePair'),
      () => AskSheet(
        title: strings('legal.law.raisePair'),
        body: strings('legal.law.raisePairBody'),
        action: strings('legal.law.raisePair'),
        asks: (answers) => [
          FormAsk.choice(
            'canonical_rule_id',
            strings('legal.law.keepOne'),
            choices,
            required: true,
          ),
          FormAsk.choice('candidate_rule_id', strings('legal.law.otherOne'), [
            for (final one in choices)
              if (one.$1 != answers['canonical_rule_id']) one,
          ], required: true),
          FormAsk.words(
            'obligation_identity',
            strings('legal.law.identity'),
            hint: strings('legal.law.identityHint'),
            required: true,
          ),
          FormAsk.words('basis', strings('legal.law.pairBasis'), required: true, lines: 3),
        ],
        settle: (_, answers) {
          if (answers['candidate_rule_id'] == answers['canonical_rule_id']) {
            answers.remove('candidate_rule_id');
          }
        },
        send: (body) => desk.rules
            .raisePair(subject, {
              ...body,
              for (final key in ['canonical_rule_id', 'candidate_rule_id']) key: idOf(body[key]),
            })
            .then((_) => true),
      ),
      quiet: true,
    );
  }

  /// One answer to a pair, given with a note.
  RecordAct _answer(
    Strings strings,
    Json pair,
    String act,
    String words, {
    String? body,
    String note = 'legal.change.why',
    bool needed = false,
    bool quiet = true,
    Json more = const {},
  }) => RecordAct.asking(
    words,
    () => AskSheet(
      title: words,
      body: body,
      action: words,
      asks: (_) => [FormAsk.words('note', strings(note), required: needed, lines: 3)],
      send: (said) => desk.rules
          .decidePair(subject, idOf(pair['id']), act, {...said, ...more})
          .then((_) => true),
    ),
    quiet: quiet,
  );

  Widget _pair(BuildContext context, Strings strings, Json pair) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final approval = mapOrNull(pair['approval']);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            strings('legal.law.pairOf', {
              'one': named(titleIn(strings, mapOf(pair['canonical_rule']))),
              'other': named(titleIn(strings, mapOf(pair['candidate_rule']))),
            }),
            style: theme.textTheme.bodyLarge,
          ),
          end: StatusChip(
            strings('legal.law.pair_${pair['status']}'),
            tone: switch (pair['status']) {
              'approved' => colors.positive,
              'pending' => colors.warning,
              _ => null,
            },
          ),
        ),
        if (pair['basis'] case final String basis) QuoteText(basis),
        ProseText(
          inTurn([
            pair['raised_by'] == null
                ? strings('legal.law.raisedByModel')
                : strings('legal.law.raisedBy', {'name': named(pair['raised_by'])}),
            if (pair['decided_by'] != null)
              strings('legal.law.byOn', {
                'name': named(pair['decided_by']),
                'date': isolated(formatsOf(context).dateTime('${pair['decided_at'] ?? ''}')),
              }),
          ]),
          style: theme.textTheme.bodySmall,
        ),
        if (pair['decision_note'] case final String note)
          ProseText(isolated(note), style: theme.textTheme.bodySmall),
        if (pair['status'] == 'pending')
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: approval,
            may: desk.decidesOnTexts,
            ask: RecordAct(
              strings('legal.shared.askApproval'),
              () => desk.rules.decidePair(subject, idOf(pair['id']), 'decision').then((_) => true),
            ),
            carryOut: _answer(
              strings,
              pair,
              'approve',
              strings('legal.law.mergeThem'),
              body: strings('legal.law.mergeBody'),
              note: 'legal.change.comment',
              quiet: false,
              more: {'approval_id': approval?['id']},
            ),
            others: [
              if (desk.decidesOnTexts)
                _answer(strings, pair, 'reject', strings('legal.law.keepApart'), needed: true),
              if (desk.keepsSources)
                _answer(strings, pair, 'withdraw', strings('legal.law.takeBack')),
            ],
            done: done,
          ),
      ],
    );
  }
}
