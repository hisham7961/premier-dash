/// Notices and answers drafted from an entry: the exact text, who approved it, and who gave it to
/// whom.
///
/// Nothing leaves from here. An approval is of these words, so changing one of them asks for a new
/// approval, and what is recorded at the end is that a person handed the text over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart';

class NoticesCard extends StatelessWidget {
  const NoticesCard(this.desk, this.record, this.words, {super.key});

  final ComplianceDesk desk;
  final Json record;

  /// The closed lists and the sentence about delivery that came with the entry.
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final drafts = listOf(mapOf(record['may'])['draft_notice']);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.notice.$key', args);

    return RowsCard(
      title: word('title'),
      note: said(strings, words, 'delivery_note'),
      head: [
        if (desk.mayWrite && drafts.isNotEmpty)
          ActBar(
            desk,
            others: [
              for (final purpose in drafts)
                PageAct.asking(
                  word('draft', {'purpose': wordFor(strings, words['purposes'], purpose)}),
                  (context) => desk.ask(
                    context,
                    title: wordFor(strings, words['purposes'], purpose),
                    note: said(strings, words, 'delivery_note'),
                    action: word('saveDraft'),
                    questions: noticeQuestions(strings),
                    save: (sent) => desk.repository.draftNotice(idOf(record['id']), {
                      'purpose': purpose,
                      ...sent,
                    }),
                  ),
                ),
            ],
          ),
      ],
      empty: word('none'),
      rows: [
        for (final notice in rowsOf(record['notices']))
          _Notice(desk, notice, words, key: ValueKey(notice['id'])),
      ],
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice(this.desk, this.notice, this.words, {super.key});

  final ComplianceDesk desk;
  final Json notice;
  final Json words;

  /// The text in its own language, which is not always the reader's.
  TextDirection get _runs => notice['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final erased = notice['erased_at'] != null;
    final open = !const ['given', 'withdrawn'].contains(notice['state']);

    return RowTile(
      title: said(strings, notice, 'purpose_label'),
      chips: [StateChip(said(strings, notice, 'state_label'), signalOf(notice['state']))],
      children: [
        if (erased || notice['withheld'] == true)
          ProseText(
            strings(erased ? 'legal.compliance.erased' : 'legal.compliance.notice.withheld'),
            style: text.bodySmall,
          )
        else ...[
          ProseText(
            '${strings('legal.compliance.notice.to')} ${isolated('${notice['recipient']}')}',
            style: text.bodySmall,
          ),
          DecoratedBox(
            decoration: BoxDecoration(
              color: colors.text.withValues(alpha: 0.04),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Directionality(
                textDirection: _runs,
                child: Text(
                  '${notice['body']}',
                  style: text.bodyMedium?.copyWith(color: colors.text, height: 1.7),
                ),
              ),
            ),
          ),
        ],
        for (final line in _trail(context)) ProseText(line, style: text.bodySmall),
        if (notice['state'] == 'awaiting_approval') WhereDecided(desk),
        if (desk.mayWrite && open && !erased) _acts(strings),
      ],
    );
  }

  /// What happened to it so far, a sentence for each step.
  List<String> _trail(BuildContext context) {
    final strings = Strings.of(context);
    final approval = mapOf(notice['approval']);
    final proof = mapOrNull(notice['proof']);

    return [
      for (final (key, name, moment, more) in [
        ('drafted', notice['drafted_by'], notice['drafted_at'], const <Object?>[]),
        ('asked', approval['requested_by'], approval['requested_at'], const <Object?>[]),
        (
          notice['state'] == 'refused' ? 'refused' : 'approved',
          approval['decided_by'],
          approval['decided_at'],
          [approval['note']],
        ),
        (
          'given',
          notice['given_by_name'],
          notice['given_at'],
          [
            wordFor(strings, words['means'], notice['given_how']),
            notice['given_reference'],
            if (proof != null)
              proof['withheld'] == true
                  ? strings('legal.compliance.evidence.titleWithheld')
                  : said(strings, proof, 'title'),
          ],
        ),
        ('isWithdrawn', null, notice['withdrawn_at'], [notice['withdrawn_because']]),
      ])
        if (moment != null)
          [
            strings('legal.compliance.notice.$key', {
              'name': name == null ? strings('legal.compliance.nobody') : isolated('$name'),
              'moment': isolated(formatsOf(context).dateTime('$moment')),
            }),
            if (together(strings, more) case final rest when rest.isNotEmpty) rest,
          ].join(strings.isArabic ? '، ' : ', '),
    ];
  }

  Widget _acts(Strings strings) {
    final id = idOf(notice['id']);
    final repository = desk.repository;
    String word(String key) => strings('legal.compliance.notice.$key');

    return ActBar(
      desk,
      first: switch (notice['state']) {
        'approved' => PageAct.asking(
          word('recordGiven'),
          (context) => desk.ask(
            context,
            title: word('recordGiven'),
            note: word('givenNote'),
            questions: handoverQuestions(strings, words),
            save: (sent) => repository.recordHandover(id, sent),
          ),
        ),
        'draft' || 'refused' => PageAct.asking(
          word('askApproval'),
          (context) => desk.ask(
            context,
            title: word('askApproval'),
            note: word('approvalNote'),
            action: word('askApproval'),
            questions: decisionQuestions(strings),
            save: (sent) => repository.askForNoticeApproval(id, sent),
          ),
        ),
        _ => null,
      },
      others: [
        if (notice['withheld'] != true)
          PageAct.asking(
            word('reword'),
            (context) => desk.ask(
              context,
              title: said(strings, notice, 'purpose_label'),
              note: notice['state'] == 'draft' ? null : word('newApproval'),
              action: word('saveDraft'),
              questions: noticeQuestions(strings),
              held: noticeHeld(notice),
              save: (sent) => repository.reviseNotice(id, sent),
            ),
          ),
        PageAct.asking(
          word('withdraw'),
          (context) => desk.ask(
            context,
            title: word('withdraw'),
            action: word('withdraw'),
            danger: true,
            questions: withdrawalQuestions(strings),
            save: (sent) => repository.withdrawNotice(id, sent),
          ),
        ),
      ],
    );
  }
}
