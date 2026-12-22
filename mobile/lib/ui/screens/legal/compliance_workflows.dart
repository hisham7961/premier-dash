/// Work that is done the same way every time: its steps, who is on which one now, and what is late.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_evidence.dart';
import 'compliance_form.dart';
import 'compliance_pieces.dart';

class WorkflowsPanel extends StatelessWidget {
  const WorkflowsPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: desk.repository.workflows,
    rows: 4,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final words = mapOf(mapOf(answer['meta'])['words']);

      return RowsCard(
        title: strings('legal.compliance.workflow.title'),
        action: desk.mayWrite
            ? (
                strings('legal.compliance.addTo'),
                () => desk.ask(
                  context,
                  title: strings('legal.compliance.workflow.add'),
                  questions: workflowQuestions(strings, words),
                  save: (sent) => desk.repository.addWorkflow(workflowPayload(sent)),
                ),
              )
            : null,
        empty: strings('legal.compliance.workflow.none'),
        rows: [
          for (final workflow in rowsOf(answer['data']))
            _Workflow(desk, workflow, words, key: ValueKey(workflow['id'])),
        ],
      );
    },
  );
}

/// What one time through is for, or that the reader may not open the area it is in.
String _isFor(Strings strings, Formats formats, Json about) => about['withheld'] == true
    ? strings('legal.compliance.workflow.isForHidden')
    : strings('legal.compliance.workflow.isFor', {
        'what': forPeriod(strings, formats, said(strings, about, 'title'), about),
      });

/// One way of working, and the times it is under way.
class _Workflow extends StatelessWidget {
  const _Workflow(this.desk, this.workflow, this.words, {super.key});

  final ComplianceDesk desk;
  final Json workflow;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);
    final running = countOf(workflow['running']);
    final runs = rowsOf(workflow['runs']);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.workflow.$key', args);

    return Folded(
      title: isolated(said(strings, workflow, 'title')),
      open: running > 0,
      subtitle: Padding(
        padding: const EdgeInsets.only(top: 5),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 5,
          children: [
            Text(
              together(strings, [
                workflow['recurrence'] == null
                    ? word('whenStarted')
                    : wordFor(strings, words['recurrences'], workflow['recurrence']),
                mapOf(workflow['owner'])['name'],
              ]),
              style: text.bodySmall,
            ),
            if (running > 0)
              StateChip(strings.plural('legal.compliance.workflow.running', running), Signal.info),
          ],
        ),
      ),
      children: [
        if (workflow['purpose'] case final String purpose)
          ProseText(isolated(purpose), style: text.bodySmall),
        if (runs.isEmpty)
          for (final step in rowsOf(workflow['steps']))
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 2,
                children: [
                  ProseText(
                    '${formats.count(countOf(step['position']))}. '
                    '${isolated(said(strings, step, 'title'))}',
                    style: text.bodyMedium?.copyWith(color: colors.text),
                  ),
                  ProseText(stepTerms(strings, step), style: text.bodySmall),
                ],
              ),
            ),
        for (final run in runs) _run(context, run),
        if (desk.mayWrite) ...[
          const SizedBox(height: 8),
          ActBar(
            desk,
            others: [
              PageAct.asking(
                word('start'),
                (context) => desk.ask(
                  context,
                  title: said(strings, workflow, 'title'),
                  action: word('start'),
                  questions: startQuestions(strings),
                  save: (sent) => desk.repository.startRun(idOf(workflow['id']), sent),
                  done: (_) => word('started'),
                ),
              ),
              PageAct.asking(
                strings('legal.compliance.revise'),
                (context) => desk.ask(
                  context,
                  title: said(strings, workflow, 'title'),
                  note: running > 0 ? word('runsKeepTheirSteps') : null,
                  questions: workflowQuestions(strings, words),
                  held: workflowHeld(workflow),
                  save: (sent) =>
                      desk.repository.reviseWorkflow(idOf(workflow['id']), workflowPayload(sent)),
                ),
              ),
            ],
          ),
        ],
      ],
    );
  }

  Widget _run(BuildContext context, Json run) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final now = mapOrNull(run['now']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          if (mapOrNull(run['about']) case final about?)
            ProseText(
              _isFor(strings, formats, about),
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(color: PremierColors.of(context).text),
            ),
          LinkLine(
            strings('legal.compliance.workflow.startedOn', {
              'date': formats.date('${run['started_on']}'),
            }),
            () => desk.open(
              context,
              ComplianceRunScreen(
                desk: desk,
                id: idOf(run['id']),
                title: said(strings, workflow, 'title'),
              ),
            ),
          ),
          Wrap(
            spacing: 8,
            runSpacing: 5,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateChip(
                wordFor(strings, words['run_states'], run['state']),
                signalOf(run['state']),
              ),
              ProseText(
                strings('legal.compliance.workflow.doneOf', {
                  'done': formats.count(countOf(run['done'])),
                  'of': formats.count(countOf(run['of'])),
                }),
                style: small,
              ),
            ],
          ),
          if (now != null) ...[
            ProseText(
              strings('legal.compliance.workflow.nowAt', {
                'step': isolated(said(strings, now, 'title')),
              }),
              style: small,
            ),
            if (now['due_on'] case final String on)
              DateDue(on, what: strings('legal.compliance.date.due_on')),
          ],
        ],
      ),
    );
  }
}

/// One time through a workflow, step by step.
///
/// The step whose turn it is carries the buttons. A step that needs approval waits for somebody
/// else to read what was done, and one that needs a document is not done without it.
class ComplianceRunScreen extends StatelessWidget {
  const ComplianceRunScreen({super.key, required this.desk, required this.id, required this.title});

  final ComplianceDesk desk;
  final int id;

  /// The workflow's name.
  final String title;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ComplianceRecordPage(
      title: strings('legal.compliance.workflow.title'),
      load: () => desk.repository.workflowRun(id),
      notHere: strings('legal.compliance.workflow.notHere'),
      regions: (context, answer) {
        final run = mapOf(answer['data']);
        final words = mapOf(mapOf(answer['meta'])['words']);
        final formats = formatsOf(context);

        return [
          PageHead(
            title: title,
            lines: [
              if (mapOrNull(run['about']) case final about?) _isFor(strings, formats, about),
              strings('legal.compliance.workflow.startedOn', {
                'date': formats.date('${run['started_on']}'),
              }),
              desk.entityName(strings),
            ],
          ),
          SectionCard(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 10,
              children: [
                StateChip(
                  wordFor(strings, words['run_states'], run['state']),
                  signalOf(run['state']),
                ),
                if (run['stopped_because'] case final String why)
                  ProseText(isolated(why), style: Theme.of(context).textTheme.bodyMedium),
                if (desk.mayWrite && run['state'] == 'running')
                  ActBar(
                    desk,
                    others: [
                      PageAct.asking(
                        strings('legal.compliance.workflow.stop'),
                        (context) => desk.ask(
                          context,
                          title: strings('legal.compliance.workflow.stop'),
                          action: strings('legal.compliance.workflow.stop'),
                          danger: true,
                          questions: stopQuestions(strings),
                          save: (sent) => desk.repository.stopRun(id, sent),
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ),
          RowsCard(
            title: strings('legal.compliance.workflow.steps'),
            rows: [for (final step in rowsOf(run['steps'])) _step(context, step, words)],
          ),
        ];
      },
    );
  }

  Widget _step(BuildContext context, Json step, Json words) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final evidence = rowsOf(step['evidence']);
    final wanted = step['evidence_wanted'];
    final state = '${step['state']}';
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.workflow.$key', args);

    return RowTile(
      title:
          '${formats.count(countOf(step['position']))}. ${isolated(said(strings, step, 'title'))}',
      quiet: state == 'waiting',
      chips: [
        StateChip(
          wordFor(strings, words['step_states'], state),
          state == 'current' ? Signal.info : signalOf(state),
        ),
      ],
      lines: [
        if (step['detail'] case final String detail) isolated(detail),
        if (wanted != null && evidence.isEmpty) word('wants', {'what': isolated('$wanted')}),
      ],
      children: [
        if (step['due_on'] case final String on when state != 'done')
          DateDue(on, what: strings('legal.compliance.date.due_on')),
        if (evidence.isNotEmpty) EvidenceRows(desk, evidence),
        if (step['carried_out_at'] case final String at)
          Text(together(strings, [step['carried_out_by'], formats.dateTime(at)]), style: small),
        if (step['note'] case final String note) ProseText(isolated(note), style: small),
        if (state == 'awaiting_approval') WhereDecided(desk),
        if (desk.mayWrite && state == 'current')
          ActBar(
            desk,
            first: PageAct.asking(
              word('markDone'),
              (context) => desk.ask(
                context,
                title: said(strings, step, 'title'),
                note: step['needs_approval'] == true ? word('goesToApproval') : null,
                action: word('markDone'),
                questions: stepQuestions(strings),
                save: (sent) => desk.repository.completeStep(idOf(step['id']), sent),
              ),
            ),
            others: [
              PageAct.asking(
                strings('legal.compliance.evidence.add'),
                (context) => desk.ask(
                  context,
                  title: strings('legal.compliance.evidence.add'),
                  note: wanted == null ? null : isolated('$wanted'),
                  questions: evidenceQuestions(strings),
                  save: (sent) =>
                      desk.repository.attach('compliance-workflows/run-steps/${step['id']}', sent),
                ),
              ),
            ],
          ),
        if (desk.mayWrite && state == 'awaiting_approval')
          ActBar(
            desk,
            others: [
              PageAct(word('afterApproval'), (_) async {
                await desk.repository.completeStep(idOf(step['id']), const {});

                return null;
              }),
            ],
          ),
      ],
    );
  }
}
