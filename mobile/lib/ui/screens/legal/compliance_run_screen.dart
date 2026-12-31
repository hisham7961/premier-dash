/// One time through a workflow, step by step.
///
/// The step whose turn it is grips into the way and carries the acts. A step that needs approval waits for somebody else to
/// read what was done, and one that needs a document is not done without it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_evidence.dart';
import 'compliance_pieces.dart';
import 'compliance_workflows.dart' show isFor;
import 'law_pieces.dart';
import 'legal_links.dart';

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
        final steps = rowsOf(run['steps']);
        final now = steps
            .where((step) => step['state'] == 'current' || step['state'] == 'awaiting_approval')
            .firstOrNull;

        return [
          PageHead(title: title, lines: [desk.entityName(strings)]),
          if (now != null && Gripping.isFor(context))
            Gripping(
              above: (grip) => _way(context, run, steps, words, grip),
              below: (grip) => _Now(desk, now, words, grip: grip),
            )
          else ...[
            _way(context, run, steps, words, null),
            if (now != null) _Now(desk, now, words),
          ],
          if ([
                for (final step in steps)
                  if (step != now) step,
              ]
              case final others when others.isNotEmpty)
            RowPanel(
              title: strings('legal.compliance.workflow.steps'),
              children: [for (final step in others) _Step(desk, step, words)],
            ),
          if (desk.mayWrite && run['state'] == 'running')
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: ActBar(isFolded: true, others: [_stop(strings)]),
            ),
        ];
      },
    );
  }

  /// How far it got, what it is for and since when.
  Widget _way(BuildContext context, Json run, List<Json> steps, Json words, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final about = mapOrNull(run['about']);
    final open = about == null
        ? null
        : legalLink(context, about['link'] as String?, auth: desk.auth, filters: desk.filters);
    final done = steps.where((step) => step['state'] == 'done').length;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Semantics(
              label: strings('legal.compliance.workflow.doneOf', {
                'done': formats.count(done),
                'of': formats.count(steps.length),
              }),
              excludeSemantics: true,
              child: Wrap(
                spacing: Space.three,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  Digits(Decimal.tryParse('$done'), style: FigureSize.lead.style(context)),
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Text(
                      strings('legal.compliance.workflow.ofAll', {
                        'of': formats.count(steps.length),
                      }),
                      style: context.type.titleLarge?.copyWith(color: context.shades.text2),
                    ),
                  ),
                ],
              ),
            ),
            ExcludeSemantics(
              child: InHue(
                (hues) => hues.teal,
                child: WayMarks([
                  for (final step in steps)
                    switch (step['state']) {
                      'done' => 'done',
                      'current' || 'awaiting_approval' => 'now',
                      _ => 'open',
                    },
                ]),
              ),
            ),
            if (about != null)
              EntryRow(name: isFor(strings, formats, about), goesOn: open != null, onTap: open),
            if (run['state'] != 'running')
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: NewsMark(
                  wordFor(strings, words['run_states'], run['state']),
                  news: newsOf(run['state']),
                ),
              ),
            if (run['stopped_because'] case final String why)
              ProseText(isolated(why), style: context.type.bodyMedium),
            FractionallySizedBox(
              widthFactor: grip == null ? 1 : 0.46,
              alignment: AlignmentDirectional.centerStart,
              child: ProseText(
                strings('legal.compliance.workflow.startedOn', {
                  'date': isolated(formats.date('${run['started_on']}')),
                }),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  PageAct _stop(Strings strings) => PageAct.asking(
    strings('legal.compliance.workflow.stop'),
    (context) => desk.ask(
      context,
      title: strings('legal.compliance.workflow.stop'),
      about: isolated(title),
      action: strings('legal.compliance.workflow.stop'),
      danger: true,
      questions: stopQuestions(strings),
      save: (sent) => desk.repository.stopRun(id, sent),
    ),
  );
}

String _wants(Strings strings, Json step) =>
    strings('legal.compliance.workflow.wants', {'what': isolated('${step['evidence_wanted']}')});

String _responsible(Strings strings, Json step) => strings('legal.compliance.ownedBy', {
  'name': switch (mapOf(step['owner'])['name']) {
    final name? => isolated('$name'),
    null => strings('legal.compliance.nobody'),
  },
});

/// The step whose turn it is, with its day and what is to be done about it. One that was done and waits for a second
/// person has the hue of people, and names where that is decided.
class _Now extends StatelessWidget {
  const _Now(this.desk, this.step, this.words, {this.grip});

  final ComplianceDesk desk;
  final Json step;
  final Json words;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final waits = step['state'] == 'awaiting_approval';
    final evidence = rowsOf(step['evidence']);
    final due = step['due_on'] as String?;

    return Tile(
      rank: desk.mayWrite && !waits ? Rank.signal : Rank.usual,
      block: waits ? (hues) => hues.orchid : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                wordFor(strings, words['step_states'], step['state']),
                about: due == null ? null : farOff(strings, daysUntil(due)),
              ),
            ),
            ProseText(isolated(said(strings, step, 'title')), style: context.type.titleLarge),
            ProseText(
              [
                _responsible(strings, step),
                if (due != null)
                  '${strings('legal.compliance.date.due_on')} '
                      '${isolated(formatsOf(context).date(due))}',
                if (step['detail'] case final String detail) isolated(detail),
                if (step['evidence_wanted'] != null && evidence.isEmpty) _wants(strings, step),
              ].join('\n'),
              style: context.type.bodyMedium,
            ),
            if (evidence.isNotEmpty) EvidenceRows(desk, evidence),
            if (waits) ...[
              ?_carriedOut(context, step),
              WhereDecided(desk, then: desk.mayWrite ? _carryOn(strings) : null),
            ] else if (desk.mayWrite)
              ActBar(first: _done(strings), others: [_attach(strings)]),
          ],
        ),
      ),
    );
  }

  PageAct _done(Strings strings) => PageAct.asking(
    strings('legal.compliance.workflow.markDone'),
    (context) => desk.ask(
      context,
      title: said(strings, step, 'title'),
      note: step['needs_approval'] == true
          ? strings('legal.compliance.workflow.goesToApproval')
          : null,
      action: strings('legal.compliance.workflow.markDone'),
      questions: stepQuestions(strings),
      save: (sent) => desk.repository.completeStep(idOf(step['id']), sent),
    ),
  );

  PageAct _attach(Strings strings) => PageAct.asking(
    strings('legal.compliance.evidence.add'),
    (context) => desk.ask(
      context,
      title: strings('legal.compliance.evidence.add'),
      note: step['evidence_wanted'] == null ? null : isolated('${step['evidence_wanted']}'),
      questions: evidenceQuestions(strings),
      save: (sent) => desk.repository.attach('compliance-workflows/run-steps/${step['id']}', sent),
    ),
  );

  PageAct _carryOn(Strings strings) =>
      PageAct(strings('legal.compliance.workflow.afterApproval'), (_) async {
        await desk.repository.completeStep(idOf(step['id']), const {});

        return null;
      });
}

/// Who did it, when, and what they wrote of it.
Widget? _carriedOut(BuildContext context, Json step) {
  final at = step['carried_out_at'] as String?;
  final note = step['note'] as String?;
  if (at == null && note == null) return null;

  return Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      if (note != null) ProseText(isolated(note), style: context.type.bodyMedium),
      if (at != null)
        ProseText(
          together(Strings.of(context), [
            if (step['carried_out_by'] case final Object by) isolated('$by'),
            isolated(formatsOf(context).dateTime(at)),
          ]),
          style: context.type.bodySmall,
        ),
    ],
  );
}

/// A step that is not on: done, and opening on who did it and what proves it, or still to come.
class _Step extends StatelessWidget {
  const _Step(this.desk, this.step, this.words);

  final ComplianceDesk desk;
  final Json step;
  final Json words;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final state = '${step['state']}';
    final isDone = state == 'done';
    final evidence = rowsOf(step['evidence']);
    final name =
        '${formats.count(countOf(step['position']))}. ${isolated(said(strings, step, 'title'))}';
    final lead = RoadMark((hues) => isDone ? hues.teal : hues.mute, isDecided: isDone);

    if (isDone) {
      return FoldRow(
        lead: lead,
        name: name,
        about: [
          wordFor(strings, words['step_states'], state),
          if (step['carried_out_at'] ?? step['done_at'] case final String at)
            isolated(formats.date(at)),
        ].where((words) => words.isNotEmpty).join(strings.isArabic ? '، ' : ', '),
        within: (context) => Padding(
          padding: const EdgeInsets.only(bottom: Space.three),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              if (step['detail'] case final String detail)
                ProseText(isolated(detail), style: context.type.bodyMedium),
              ?_carriedOut(context, step),
              if (evidence.isNotEmpty)
                EvidenceRows(desk, evidence)
              else if (step['evidence_wanted'] != null)
                ProseText(_wants(strings, step), style: context.type.bodySmall),
            ],
          ),
        ),
      );
    }

    return EntryRow(
      lead: lead,
      name: name,
      about: [
        if (step['owner'] != null) _responsible(strings, step),
        if (step['due_on'] case final String on)
          '${strings('legal.compliance.date.due_on')} ${isolated(formats.date(on))}',
        if (step['detail'] case final String detail) isolated(detail),
        if (step['evidence_wanted'] != null && evidence.isEmpty) _wants(strings, step),
      ].join('\n').ifAny,
      // Those still to come are the usual ones.
      state: state == 'waiting'
          ? null
          : NewsMark(wordFor(strings, words['step_states'], state), news: newsOf(state)),
    );
  }
}
