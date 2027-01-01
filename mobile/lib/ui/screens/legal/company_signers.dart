/// Who may sign for a company and who acts on its behalf, from the decisions that gave them that.
///
/// It is a record of what was decided. It opens nothing on this platform to anybody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart' show writeAndOpen;
import 'decision_forms.dart' show revocation;
import 'decision_screen.dart';
import 'paper_pieces.dart';

const _marks = <String, Mark>{'in_force': Mark.good, 'not_yet': Mark.info};

/// One authority as a row that opens: who holds it, as what, until when and up to which amount. What it covers lies inside.
RecordRow signerRow(Strings strings, Json one) {
  final over = !isRunning(one);
  final limit = mapOrNull(one['limit']);
  final upTo = amountText(limit?['amount'], limit?['currency']);
  final to = dayIn(strings, one['to']);

  return RecordRow(
    record: one,
    name: one['masked'] == true
        ? strings('legal.record.nameWithheld')
        : '${one['holder'] ?? strings('legal.record.notRecorded')}',
    about: together(strings, [
      strings('legal.decision.gives.${one['kind']}'),
      one['role'] as String?,
      if (upTo != null)
        '${amidLine(strings('legal.decision.limit'))} ${upTo.replaceAll(' ', '\u00a0')}',
      if (to != null && !over) strings('legal.closing.history.until', {'date': to}),
    ]),
    standing: (
      label: nameOf(strings, one['state_name']) ?? '${one['state']}',
      mark: _marks[one['state']] ?? Mark.none,
    ),
    lines: [
      (label: strings('legal.decision.covers'), value: one['scope'] as String?),
      (label: strings('legal.decision.signs'), value: nameOf(strings, one['signs_name'])),
      (label: strings('legal.decision.jointly'), value: one['jointly_with'] as String?),
      (label: strings('legal.decision.limit'), value: upTo),
      (label: strings('legal.decision.form.from'), value: dayIn(strings, one['from'])),
      (label: strings('legal.decision.form.to'), value: to),
      (label: strings('legal.decision.delegator'), value: one['delegator'] as String?),
      // A term that ends one day has not ended for that reason yet.
      if (over && one['ended_because'] != null)
        (label: strings('legal.record.whyOver'), value: textIn(strings, one['ended_because'])),
    ],
  );
}

class SignersPanel extends StatelessWidget {
  const SignersPanel(this.forms, {super.key, required this.onWritten});

  final RecordForms forms;

  /// Asks the page around it again, once a decision was written or taken further.
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final desk = forms.desk;

    return AsyncSection<List<Json>>(
      called: strings('legal.decision.whoSigns'),
      load: desk.record.authorities,
      builder: (context, rows) => RecordPanel(
        title: strings('legal.decision.whoSigns'),
        note: strings('legal.decision.whoSignsBody'),
        rows: [
          for (final one in rows)
            if (isRunning(one)) signerRow(strings, one),
        ],
        earlier: [
          for (final one in rows)
            if (!isRunning(one)) signerRow(strings, one),
        ],
        empty: strings('legal.decision.nobodySigns'),
        onWritten: onWritten,
        // An authority is given and taken back by a decision, so each of these leads to one.
        acts: (row) => [
          if (desk.auth.opensPage('legal.decision'))
            RecordAct(strings('legal.decision.open'), () async {
              await openPage<void>(
                context,
                DecisionScreen(desk: desk, id: idOf(row.record['act_id']), onWritten: onWritten),
              );

              return null;
            }),
          if (desk.mayWrite)
            RecordAct(
              strings('legal.decision.endAuthority'),
              () => writeAndOpen(
                context,
                forms,
                kinds: const [revocation],
                held: {'supersedes_act_id': row.record['act_id']},
              ),
              quiet: true,
            ),
        ],
        foot: desk.mayWrite
            ? RecordAct(
                strings('legal.decision.write'),
                () => writeAndOpen(
                  context,
                  forms,
                  kinds: const ['signatory_authority', 'delegation_of_authority', revocation],
                ),
              )
            : null,
      ),
    );
  }
}
