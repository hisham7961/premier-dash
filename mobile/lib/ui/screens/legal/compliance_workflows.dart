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
import 'area_pieces.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_form.dart';
import 'compliance_pieces.dart';
import 'compliance_run_screen.dart';

/// The steps that are under way lead: the time through whose day comes first, over its way, and its step whose turn it is
/// grips into it. Every way of working is a line below, which opens on its steps and the other times it is under way.
class WorkflowsPanel extends StatelessWidget {
  const WorkflowsPanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    called: Strings.of(context)('legal.compliance.workflow.title'),
    load: desk.repository.workflows,
    rows: 4,
    panel: true,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final words = mapOf(mapOf(answer['meta'])['words']);
      final rows = rowsOf(answer['data']);
      final running = [
        for (final workflow in rows)
          for (final run in rowsOf(workflow['runs']))
            if (mapOrNull(run['now']) case final now?) (workflow, run, now),
      ]..sort((a, b) => '${a.$3['due_on'] ?? '9'}'.compareTo('${b.$3['due_on'] ?? '9'}'));
      final first = running.firstOrNull;
      final add = desk.mayWrite
          ? addsTo(
              strings('legal.compliance.addTo'),
              () => desk.ask(
                context,
                title: strings('legal.compliance.workflow.add'),
                questions: workflowQuestions(strings, words),
                save: (sent) => desk.repository.addWorkflow(workflowPayload(sent)),
              ),
            )
          : null;
      if (rows.isEmpty) {
        return Tile(
          title: strings('legal.compliance.workflow.title'),
          rank: Rank.lead,
          child: Blank(
            sign: Signs.rules,
            title: strings('legal.compliance.workflow.none'),
            act: add == null ? null : IntrinsicWidth(child: add),
          ),
        );
      }

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (first != null)
            ...gripped(
              context,
              above: (grip) => _way(context, first.$1, first.$2, grip),
              below: (grip) => _now(context, first.$1, first.$2, first.$3, grip),
            ),
          RowPanel(
            title: strings('legal.compliance.workflow.title'),
            beside: add,
            children: [
              for (final workflow in rows)
                _Workflow(
                  desk,
                  workflow,
                  words,
                  leads: first?.$2['id'],
                  isOpen: rows.length == 1,
                  key: ValueKey(workflow['id']),
                ),
            ],
          ),
        ],
      );
    },
  );

  Widget _way(BuildContext context, Json workflow, Json run, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final about = mapOrNull(run['about']);
    final (done, of) = (countOf(run['done']), countOf(run['of']));

    return PartLead(
      title: isolated(said(strings, workflow, 'title')),
      grip: grip,
      answer: LeadCount(
        done,
        of: strings('legal.compliance.workflow.ofAll', {'of': formats.count(of)}),
      ),
      beneath: [
        _marksOf(strings, formats, run, high: 24),
        if (about != null)
          Builder(
            builder: (context) =>
                ProseText(isFor(strings, formats, about), style: context.type.titleSmall),
          ),
      ],
      foot: strings('legal.compliance.workflow.startedOn', {
        'date': formats.date('${run['started_on']}'),
      }),
    );
  }

  Widget _now(BuildContext context, Json workflow, Json run, Json now, Cuts? grip) {
    final strings = Strings.of(context);
    final due = now['due_on'] as String?;

    return Tile(
      rank: desk.mayWrite ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('legal.folder.waits'),
                about: due == null ? null : farOff(strings, daysUntil(due)),
              ),
            ),
            ProseText(
              strings('legal.compliance.workflow.nowAt', {
                'step': isolated(said(strings, now, 'title')),
              }),
              style: context.type.titleLarge,
            ),
            SmallWords([
              strings('legal.compliance.ownedBy', {
                'name': switch (mapOf(now['owner'])['name']) {
                  null => strings('legal.compliance.nobody'),
                  final who => isolated('$who'),
                },
              }),
              if (due != null) formatsOf(context).date(due),
            ]),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('legal.compliance.workflow.showSteps'),
                kind: ActKind.main,
                onPressed: () => _openRun(context, desk, workflow, run),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

Future<void> _openRun(BuildContext context, ComplianceDesk desk, Json workflow, Json run) =>
    desk.open(
      context,
      ComplianceRunScreen(
        desk: desk,
        id: idOf(run['id']),
        title: said(Strings.of(context), workflow, 'title'),
      ),
    );

/// A stretch for each step of one time through: done, on, still to come.
Widget _marksOf(Strings strings, Formats formats, Json run, {double high = 12}) {
  final (done, of) = (countOf(run['done']), countOf(run['of']));

  return Semantics(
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
              : at == done && mapOrNull(run['now']) != null
              ? 'now'
              : 'open',
      ], high: high),
    ),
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
  const _Workflow(
    this.desk,
    this.workflow,
    this.words, {
    super.key,
    this.leads,
    this.isOpen = false,
  });

  /// The time through that leads the page already.
  final Object? leads;
  final bool isOpen;

  final ComplianceDesk desk;
  final Json workflow;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final running = countOf(workflow['running']);
    final runs = [
      for (final run in rowsOf(workflow['runs']))
        if (leads == null || run['id'] != leads) run,
    ];
    String word(String key, [Map<String, Object?>? args]) =>
        strings('legal.compliance.workflow.$key', args);

    return FoldRow(
      name: isolated(said(strings, workflow, 'title')),
      isOpen: isOpen || runs.isNotEmpty,
      about: [
        together(strings, [
          workflow['recurrence'] == null
              ? word('whenStarted')
              : wordFor(strings, words['recurrences'], workflow['recurrence']),
          mapOf(workflow['owner'])['name'],
        ]),
        if (running > 0) strings.plural('legal.compliance.workflow.running', running),
      ].join('\n'),
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.four),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (workflow['purpose'] case final String purpose) SmallWords([isolated(purpose)]),
            for (final step in rowsOf(workflow['steps']))
              EntryRow(
                name:
                    '${formats.count(countOf(step['position']))}. '
                    '${isolated(said(strings, step, 'title'))}',
                about: stepTerms(
                  strings,
                  step,
                  who: switch (mapOf(step['owner'])['name']) {
                    null => null,
                    final name => isolated('$name'),
                  },
                ),
              ),
            for (final run in runs)
              RunRow(desk, run, workflow: workflow, isNamed: true, key: ValueKey(run['id'])),
            if (desk.mayWrite)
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
                      save: (sent) => desk.repository.reviseWorkflow(
                        idOf(workflow['id']),
                        workflowPayload(sent),
                      ),
                    ),
                  ),
                ],
              ),
          ],
        ),
      ),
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
              if (now['due_on'] case final String on)
                '${strings('legal.compliance.date.due_on')} ${isolated(formats.date(on))}',
            ].join('\n'),
      // Under way is the usual one.
      state: run['state'] == 'running'
          ? null
          : NewsMark(said(strings, run, 'state_label'), news: newsOf(run['state'])),
      figureText: switch (now?['due_on']) {
        final String on => farOff(strings, daysUntil(on)),
        _ => null,
      },
      beneath: _marksOf(strings, formats, run),
      goesOn: true,
      onTap: () => _openRun(context, desk, workflow, run),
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
