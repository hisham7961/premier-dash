/// Work that is done the same way every time: its steps, who is on which one now, and what is late.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_form.dart';
import 'compliance_pieces.dart';
import 'compliance_run_screen.dart';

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
String isFor(Strings strings, Formats formats, Json about) => about['withheld'] == true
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
                  ProseText(
                    stepTerms(
                      strings,
                      step,
                      who: isolated('${mapOf(step['owner'])['name'] ?? ''}'),
                    ),
                    style: text.bodySmall,
                  ),
                ],
              ),
            ),
        for (final run in runs)
          RunRow(desk, run, workflow: workflow, isNamed: true, key: ValueKey(run['id'])),
        if (desk.mayWrite) ...[
          const SizedBox(height: 8),
          ActBar(
            others: [
              PageAct.asking(
                word('start'),
                (context) => desk.ask(
                  context,
                  title: said(strings, workflow, 'title'),
                  action: word('start'),
                  note: word('startNote'),
                  questions: startQuestions(strings, workflow['module'] as String?),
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
}

/// One time through a workflow in one row: its name, the step whose turn it is with its day, and how far it got. The
/// whole row opens it.
class RunRow extends StatelessWidget {
  const RunRow(this.desk, this.run, {super.key, required this.workflow, this.isNamed = false});

  final ComplianceDesk desk;
  final Json run;

  /// The workflow it goes through: its row on the workflow's own page, or the run itself elsewhere.
  final Json workflow;

  /// The name of the workflow stands over it already, so it is called by what it is for.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = mapOrNull(run['now']);
    final about = mapOrNull(run['about']);
    final (done, of) = (countOf(run['done']), countOf(run['of']));
    final started = strings('legal.compliance.workflow.startedOn', {
      'date': formats.date('${run['started_on']}'),
    });

    return EntryRow(
      name: isNamed
          ? about == null
                ? started
                : isFor(strings, formats, about)
          : isolated(said(strings, workflow, 'title')),
      about: now == null
          ? null
          : [
              strings('legal.compliance.workflow.nowAt', {
                'step': isolated(said(strings, now, 'title')),
              }),
              if (mapOf(now['owner'])['name'] ?? now['owner'] case final String who)
                strings('legal.compliance.ownedBy', {'name': isolated(who)}),
            ].join('\n'),
      // Under way is the usual one.
      state: run['state'] == 'running'
          ? null
          : NewsMark(said(strings, run, 'state_label'), news: newsOf(run['state'])),
      figureText: switch (now?['due_on']) {
        final String on => farOff(strings, daysUntil(on)),
        _ => null,
      },
      beneath: Semantics(
        label: strings('legal.compliance.workflow.doneOf', {
          'done': formats.count(done),
          'of': formats.count(of),
        }),
        child: InHue(
          (hues) => hues.teal,
          child: WayMarks([
            for (var at = 0; at < of; at++)
              at < done
                  ? 'done'
                  : at == done && now != null
                  ? 'now'
                  : 'open',
          ]),
        ),
      ),
      goesOn: true,
      onTap: () => desk.open(
        context,
        ComplianceRunScreen(
          desk: desk,
          id: idOf(run['id']),
          title: said(strings, workflow, 'title'),
        ),
      ),
    );
  }
}

// ─── Steps about one thing ───

/// The steps begun about an entry or a requirement, on its own page.
class RunsAbout extends StatelessWidget {
  const RunsAbout(this.desk, this.runs, {super.key});

  final ComplianceDesk desk;
  final List<Json> runs;

  @override
  Widget build(BuildContext context) => RowPanel(
    title: Strings.of(context)('legal.compliance.workflow.about'),
    children: [for (final run in runs) RunRow(desk, run, workflow: run, key: ValueKey(run['id']))],
  );
}

/// Begins the steps of a workflow about what is on the page. [about] names it to the server.
PageAct beginSteps(ComplianceDesk desk, Strings strings, Json about) => PageAct.asking(
  strings('legal.compliance.workflow.begin'),
  (context) => desk.ask(
    context,
    title: strings('legal.compliance.workflow.begin'),
    action: strings('legal.compliance.workflow.start'),
    questions: beginQuestions(strings),
    save: (sent) {
      final counted = {...sent};

      return desk.repository.startRun(idOf(counted.remove('workflow')), {...counted, ...about});
    },
    done: (_) => strings('legal.compliance.workflow.started'),
  ),
);
