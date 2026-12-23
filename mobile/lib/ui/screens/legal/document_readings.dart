/// What was read off a paper, for a person to agree with: its values and the passages worth reading.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'document_acts.dart';
import 'paper_pieces.dart';
import 'document_part.dart';

class PaperReadings extends PaperPart {
  PaperReadings(super.page) : super.of();

  static const _tones = {'proposed': Urgency.warning};

  Widget _chip(String label, Object? state) => StatusChip(
    label,
    tone: state == 'confirmed'
        ? PremierColors.of(context).positive
        : toneColor(context, _tones[state]),
  );

  /// What was read off it, each beside the words it was read from, for a person to settle one at a
  /// time and with its own hash: what is confirmed is what was on screen when the button was pressed.
  Widget values(List<Json> values) {
    // Which reading a value came from and how sure it was. What is the same for every row is said
    // once above them, and a row says only what sets it apart.
    final about = <String? Function(Json)>[
      (row) => row['extraction_version'] == null
          ? null
          : w('values.reading', {'n': row['extraction_version']}),
      (row) => switch (num.tryParse('${row['confidence']}')) {
        final sure? => w('values.certainty', {'percent': '${(sure * 100).round()}%'}),
        null => null,
      },
    ];
    final shared = [
      for (final say in about)
        if (values.map(say).toSet().length == 1) say,
    ];

    return Panel(
      title: w('values.title'),
      note: [
        w('values.subtitle'),
        for (final say in shared) ?say(values.first),
        if (values.any((row) => row['quote_withheld'] == true)) w('quoteWithheld'),
      ].join(' '),
      rows: [
        for (final row in values)
          () {
            // Nobody settles a value they were not shown, and one withheld came without its hash.
            final open = row['state'] == 'proposed' && desk.mayFile && row['value_sha256'] != null;
            final said = valueText(strings, mapOrNull(row['value']));
            final path = 'values/${row['id']}';

            return ReadRow(
              name: w('valueKind.${row['kind']}'),
              passage: row,
              value: said ?? saidOf(strings, row['withheld_because']) ?? w('values.withheld'),
              quiet: said == null,
              marks: [if (!open) _chip(w('values.state.${row['state']}'), row['state'])],
              lines: [
                for (final say in about)
                  if (!shared.contains(say)) ?say(row),
                if (row['rejection_reason'] != null && row['quote_withheld'] != true)
                  named(row['rejection_reason']),
                if (row['decided_at'] != null) decided(row['decided_by'], row['decided_at']),
              ],
              acts: [
                if (open) ...[
                  RecordAct(
                    w('values.confirm'),
                    () => onPaper('$path/confirmation', {'value_sha256': row['value_sha256']}),
                  ),
                  RecordAct.asking(
                    w('values.correct'),
                    () => correctSheet(strings, desk, paper, row),
                    quiet: true,
                  ),
                  RecordAct.asking(
                    w('values.reject'),
                    () => reasonSheet(
                      strings,
                      title: w('values.rejectTitle'),
                      body: w('values.rejectBody'),
                      action: w('values.reject'),
                      label: w('values.rejectReason'),
                      required: false,
                      send: (reason) => onPaper('$path/rejection', {
                        'value_sha256': row['value_sha256'],
                        'reason': reason.isEmpty ? null : reason,
                      }),
                    ),
                    quiet: true,
                  ),
                ],
              ],
            );
          }(),
      ],
    );
  }

  /// The passages of a contract worth reading, for somebody to agree with. What was looked for and
  /// not found is said in one line: an absent clause is a gap in a search and not a finding about
  /// the contract, so it asks nothing of anybody.
  Widget clauses(List<Json> clauses) {
    final found = clauses.where((clause) => clause['found'] == true).toList();
    final absent = [
      for (final clause in clauses)
        if (clause['found'] != true) words.clause(strings, clause['clause']),
    ];

    return Panel(
      title: w('clauses.title'),
      note: found.isEmpty || gone
          ? null
          : [
              w('clauses.subtitle'),
              if (found.any((clause) => clause['quote_withheld'] == true)) w('quoteWithheld'),
            ].join(' '),
      rows: [
        for (final clause in found) _clause(clause),
        if (absent.isNotEmpty)
          PanelRow(
            children: [
              ProseText(
                w('clauses.absent', {'list': formatsOf(context).list(absent)}),
                style: textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }

  Widget _clause(Json clause) {
    final state = clause['review_state'];
    final days = (clause['stated_days'] as num?)?.toInt();
    final path = 'clauses/${clause['id']}';
    final note = clause['review_note'];
    // Nobody settles a passage that went with its file.
    final mayReview = desk.mayFile && !gone;

    return ReadRow(
      name: words.clause(strings, clause['clause']),
      passage: clause,
      marks: [
        if (clause['risky'] == true)
          StatusChip(w('clauses.risky'), tone: PremierColors.of(context).warning),
        if (state != 'proposed' || !desk.mayFile) _chip(w('clauses.$state'), state),
      ],
      lines: [
        if (clause['stated_on'] != null)
          w('clauses.statedOn', {'date': dayOf(clause['stated_on'])}),
        if (days != null) strings.plural('legal.document.clauses.statedDays', days),
        if (note != null && clause['quote_withheld'] != true) '$note',
        if (clause['reviewed_at'] != null) decided(clause['reviewed_by'], clause['reviewed_at']),
        if (clause['legal_obligation_id'] != null)
          w('clauses.dutyDone', {'date': dayOf(clause['obligation_due_on'])}),
      ],
      acts: [
        if (clause['legal_obligation_id'] == null) ...[
          if (mayReview && state != 'confirmed')
            RecordAct(w('clauses.agree'), () => onPaper('$path/review', {'confirmed': true})),
          if (desk.mayOblige && state == 'confirmed')
            RecordAct.asking(
              w('clauses.duty'),
              () => daySheet(
                strings,
                title: w('clauses.duty'),
                body: w('clauses.dutyBody'),
                label: w('dueOn'),
                day: clause['stated_on'],
                send: (day) => onPaper('$path/obligation', {'due_on': day}),
              ),
            ),
          if (mayReview && state != 'rejected')
            RecordAct(
              w('clauses.disagree'),
              () => onPaper('$path/review', {'confirmed': false}),
              quiet: true,
            ),
        ],
      ],
    );
  }
}
