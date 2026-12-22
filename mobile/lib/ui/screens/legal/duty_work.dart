/// Who has a duty in hand, whom somebody asked to step in, and the status a person asked for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/duties_repository.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'paper_pieces.dart';
import 'duty_part.dart';

class DutyWork extends DutyPart {
  DutyWork(super.page) : super.of();

  /// None of this changes the status. A person saying that a return was handed in is not the
  /// receipt.
  Widget work() {
    final calls = rowsOf(duty['escalations']);
    final steps = [
      for (final step in listOf(duty['next_steps']))
        // Giving it to somebody is an act of its own.
        if (step != 'assigned') '$step',
    ];

    return Panel(
      title: w('work.title'),
      rows: [
        PanelRow(
          children: [
            Fact(
              w('heldBy'),
              duty['owner'] == null ? w('nobody') : isolated('${duty['owner']}'),
              quiet: duty['owner'] == null,
            ),
            for (final task in rowsOf(duty['assignees']))
              Fact(
                isolated('${task['title']}'),
                isolated('${task['name']}'),
                note: task['target_on'] == null ? null : dayOf(task['target_on']),
              ),
            if (duty['closure_reason'] != null)
              Fact(w('stages.closed'), isolated('${duty['closure_reason']}')),
          ],
        ),
        for (final call in calls) _call(call),
      ],
      foot: mayWork
          ? ActRow([
              RecordAct.asking(
                w('work.give'),
                () => _toSomebody('owner_id', w('work.give'), 'assign', needed: false),
              ),
              if (steps.isNotEmpty)
                RecordAct.asking(
                  w('work.move'),
                  () => askWhy(
                    title: w('work.move'),
                    body: w('work.moveBody'),
                    action: strings('app.save'),
                    needed: false,
                    before: [
                      FormAsk.choice('lifecycle_state', w('work.stage'), [
                        for (final step in steps) (step, w('stages.$step'), null),
                      ], required: true),
                    ],
                    send: (body) => onDuty('progress', body),
                  ),
                ),
              RecordAct.asking(
                w('work.stepIn'),
                () => _toSomebody(
                  'raised_to',
                  w('work.stepIn'),
                  'escalate',
                  body: w('work.stepInBody'),
                  action: w('work.ask'),
                ),
              ),
              RecordAct.asking(
                w('work.close'),
                () => askWhy(
                  title: w('work.close'),
                  body: w('work.closeBody'),
                  danger: true,
                  send: (body) => onDuty('close', body),
                ),
                quiet: true,
              ),
            ])
          : null,
    );
  }

  Widget _call(Json call) {
    final date = dayOf(call['raised_at']);
    final mine = call['answered_at'] == null && call['raised_to_id'] == desk.auth.user?.id;

    return PanelRow(
      children: [
        ProseText(
          call['raised_by'] == null
              ? w('work.askedByItself', {'to': named(call['raised_to']), 'date': date})
              : w('work.asked', {
                  'from': named(call['raised_by']),
                  'to': named(call['raised_to']),
                  'date': date,
                }),
          style: textTheme.bodyMedium?.copyWith(color: colors.text),
        ),
        if (call['reason'] != null) Text(isolated('${call['reason']}'), style: textTheme.bodySmall),
        if (call['answered_at'] != null)
          quiet(
            w('work.answered', {
              'name': named(call['answered_by']),
              'date': dayOf(call['answered_at']),
            }),
          ),
        if (mine)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: ActRow([
              RecordAct.asking(
                w('work.answer'),
                () => askWhy(
                  title: w('work.answer'),
                  body: w('work.answerBody'),
                  needed: false,
                  send: (body) => onDuty('escalations/${call['id']}/answer', body),
                ),
                primary: true,
              ),
            ]),
          ),
      ],
    );
  }

  /// The people it can go to are only those who may open it, so the server is asked first.
  Widget _toSomebody(
    String name,
    String title,
    String act, {
    String? body,
    String? action,
    bool needed = true,
  }) => LoadedSheet<List<Json>>(
    load: () => DutiesRepository(desk.auth.api).people(id),
    builder: (_, people) => askWhy(
      title: title,
      body: body,
      action: action,
      needed: needed,
      before: [
        FormAsk.choice(name, w('work.to'), [
          for (final person in people) ('${person['id']}', isolated('${person['name']}'), null),
        ], required: true),
      ],
      send: (answers) => onDuty(act, {...answers, name: int.parse('${answers[name]}')}),
    ),
  );

  /// It needs a reason and somebody's approval, it can never say that a duty was met, and it falls
  /// away by itself when the worked-out status changes.
  Widget judgement() {
    final rows = rowsOf(duty['overrides']);
    final live = rows.any((row) => const {'awaiting', 'in_force'}.contains(row['state']));

    return Panel(
      title: w('judgement.title'),
      note: rows.isEmpty ? w('judgement.none') : null,
      rows: [for (final row in rows) _judged(row)],
      foot: mayWork && !live && duty['applicability'] != 'no'
          ? ActRow([
              RecordAct.asking(
                w('judgement.ask'),
                () => FormSheet(
                  title: w('judgement.ask'),
                  body: w('judgement.askBody'),
                  action: w('judgement.send'),
                  asks: (_) => [
                    FormAsk.choice('judged_as', w('judgement.shouldRead'), [
                      for (final code in listOf(meta['override_may_say']))
                        if (code != status['status'])
                          ('$code', strings('legal.status.$code'), null),
                    ], required: true),
                    FormAsk.words(
                      'override_reason',
                      w('judgement.why'),
                      hint: w('judgement.whyHint'),
                      required: true,
                      lines: 3,
                    ),
                    FormAsk.day('until', w('judgement.until'), hint: w('judgement.untilHint')),
                  ],
                  send: (answers) => onDuty('overrides', {
                    for (final MapEntry(:key, :value) in answers.entries) key: ?value,
                  }),
                ),
              ),
            ])
          : null,
    );
  }

  Widget _judged(Json row) {
    String word(Object? code) => strings('legal.status.$code');

    RecordAct decide(String act, {bool primary = false}) => RecordAct.asking(
      w('judgement.$act'),
      () => askWhy(
        title: w('judgement.$act'),
        body: act == 'approve' ? w('judgement.approveBody', {'status': word(row['status'])}) : null,
        needed: act != 'approve',
        send: (body) => onDuty('overrides/${row['id']}/$act', body),
      ),
      primary: primary,
    );

    final acts = switch (row['state']) {
      'awaiting' => [
        if (mayApprove) decide('approve', primary: true),
        if (desk.mayOblige) decide('reject'),
      ],
      'in_force' => [if (desk.mayOblige) decide('end')],
      _ => const <RecordAct>[],
    };

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(
            w('judgement.instead', {
              'status': word(row['status']),
              'before': word(row['overridden_from']),
            }),
            style: textTheme.titleMedium,
          ),
          end: StatusChip(
            w('judgement.state.${row['state']}'),
            tone: switch (row['state']) {
              'awaiting' => colors.info,
              'in_force' => colors.warning,
              _ => null,
            },
          ),
        ),
        Text(isolated('${row['reason'] ?? ''}'), style: textTheme.bodyMedium),
        quiet(
          together(strings, [
            w('judgement.askedBy', {
              'name': named(row['requested_by']),
              'date': dayOf(row['requested_at']),
            }),
            if (row['decided_by'] != null)
              w('evidence.decidedBy', {
                'name': named(row['decided_by']),
                'date': dayOf(row['decided_at']),
              }),
          ]),
        ),
        if (row['until'] != null && acts.isNotEmpty)
          quiet(w('judgedUntil', {'date': dayOf(row['until'])})),
        if (row['ended_because'] != null) quiet(w('judgement.ended.${row['ended_because']}')),
        if (acts.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 6), child: ActRow(acts)),
      ],
    );
  }
}
