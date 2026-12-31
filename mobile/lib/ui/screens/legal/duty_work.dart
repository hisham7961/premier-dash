/// Who has a duty in hand and each piece of work on it, whom somebody asked to step in, and the
/// status a person asked for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'duty_part.dart';
import 'duty_pieces.dart';
import 'hand_over.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';

class DutyWork extends DutyPart {
  DutyWork(super.page) : super.of();

  /// Somebody asked this reader to step in, and waits for a word.
  Json? get asksYou => rowsOf(duty['escalations'])
      .where((call) => call['answered_at'] == null && call['raised_to_id'] == desk.auth.user?.id)
      .firstOrNull;

  /// Another status that waits for whoever may approve it.
  Json? get asksApproval => mayApprove
      ? rowsOf(duty['overrides']).where((row) => row['state'] == 'awaiting').firstOrNull
      : null;

  /// None of this changes the status. A person saying that a return was handed in is not the
  /// receipt.
  Widget work() {
    final steps = [
      for (final step in listOf(duty['next_steps']))
        // Giving it to somebody is an act of its own.
        if (step != 'assigned') '$step',
    ];
    final calls = [
      for (final call in rowsOf(duty['escalations']))
        if (call['id'] != asksYou?['id']) call,
    ];

    return FoldRow(
      name: w('work.title'),
      about: together(strings, [
        duty['owner'] == null ? w('nobody') : named(duty['owner']),
        amidLine(w('stages.${duty['lifecycle_state']}')),
      ]),
      isOpen: calls.any((call) => call['answered_at'] == null),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          lines([
            Fact(
              w('heldBy'),
              duty['owner'] == null ? w('nobody') : isolated('${duty['owner']}'),
              quiet: duty['owner'] == null,
            ),
            if (duty['given_by'] != null)
              quiet(
                w('givenBy', {'name': named(duty['given_by']), 'date': dayOf(duty['given_at'])}),
              ),
            Fact(w('stage'), w('stages.${duty['lifecycle_state']}')),
            if (duty['closure_reason'] != null)
              Fact(w('stages.closed'), isolated('${duty['closure_reason']}')),
            if (duty['from_the_officer'] case final trace?)
              OfficerMark(trace, link: linkerOf(context, desk)),
          ]),
          for (final task in rowsOf(duty['assignees'])) _task(task),
          for (final call in calls) called(call),
          if (mayWork)
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: ActRow([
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
              ]),
            ),
        ],
      ),
    );
  }

  /// One piece of the work: who does it and by when, and giving it to somebody.
  Widget _task(Json task) {
    final title = task['title'] as String?;
    final held = task['name'] != null;

    return lines([
      Text(
        title == null ? strings('legal.calendar.withheld') : isolated(title),
        style: textTheme.bodyMedium?.copyWith(color: colors.text),
      ),
      quiet(
        together(strings, [
          held ? named(task['name']) : w('work.unheld'),
          if (task['target_on'] != null) w('work.by', {'date': dayOf(task['target_on'])}),
        ]),
      ),
      if (task['may_hand_on'] == true)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: ActRow([
            RecordAct.asking(
              held ? strings('legal.handOver.act') : w('work.give'),
              () => handOverSheet(
                strings,
                desk.auth,
                task: task['task_id'],
                kind: task['kind'],
                title: title,
                holder: task['assigned_to'],
                entity: duty['legal_entity_id'],
              ),
              quiet: held,
            ),
          ], done: _handed),
        ),
    ]);
  }

  /// Says whose it is now, and reads the duty again.
  Future<void> _handed(Object answer) {
    if (answer is String) sayDone(context, answer);

    return RecordPage.of(context).again();
  }

  Widget called(Json call) {
    final date = dayOf(call['raised_at']);
    final mine = call['answered_at'] == null && call['raised_to_id'] == desk.auth.user?.id;

    return lines([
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
    ]);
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
    load: () => desk.holders('obligation_filing'),
    builder: (_, people) => askWhy(
      title: title,
      body: body,
      action: action,
      needed: needed,
      before: [FormAsk.choice(name, w('work.to'), peopleChoices(people), required: true)],
      send: (answers) => onDuty(act, {...answers, name: int.parse('${answers[name]}')}),
    ),
  );

  /// It needs a reason and somebody's approval, it can never say that a duty was met, and it falls
  /// away by itself when the worked-out status changes.
  /// Null where the only one stands where the page asks for an answer to it.
  Widget? judgement() {
    final rows = rowsOf(duty['overrides']);
    final live = rows.any((row) => const {'awaiting', 'in_force'}.contains(row['state']));

    final others = [
      for (final row in rows)
        if (row['id'] != asksApproval?['id']) row,
    ];
    if (rows.isNotEmpty && others.isEmpty) return null;
    final open = others.where((row) => row['state'] == 'awaiting').firstOrNull;

    return FoldRow(
      name: w('judgement.title'),
      about: rows.isEmpty
          ? w('judgement.none')
          : w('judgement.instead', {
              'status': _word(others.first['status']),
              'before': _word(others.first['overridden_from']),
            }),
      state: open == null ? null : NewsMark(w('judgement.state.awaiting'), sign: Signs.hourglass),
      isOpen: others.any((row) => const {'awaiting', 'in_force'}.contains(row['state'])),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final row in others) judged(row),
          if (mayWork && !live && duty['applicability'] != 'no')
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: ActRow([
                RecordAct.asking(
                  w('judgement.ask'),
                  () => FormSheet(
                    title: w('judgement.ask'),
                    about: itself,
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
              ]),
            ),
        ],
      ),
    );
  }

  String _word(Object? code) => strings('legal.status.$code');

  Widget judged(Json row) {
    RecordAct decide(String act, {bool primary = false}) => RecordAct.asking(
      w('judgement.$act'),
      () => askWhy(
        title: w('judgement.$act'),
        body: act == 'approve'
            ? w('judgement.approveBody', {'status': _word(row['status'])})
            : null,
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

    return lines([
      FigureRow(
        start: ProseText(
          w('judgement.instead', {
            'status': _word(row['status']),
            'before': _word(row['overridden_from']),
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
    ]);
  }
}
