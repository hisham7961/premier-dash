/// One risk: what it could cost and by when it must be answered, what an authority decided about it,
/// the evidence it rests on, what is being done, and whether it is over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'case_acts.dart';
import 'case_screen.dart';
import 'duty_pieces.dart' show MissingPieces, linkerOf;
import 'fine_acts.dart';
import 'fine_pieces.dart';
import 'form_asks.dart' show Choice;
import 'legal_rates.dart';
import 'paper_pieces.dart';
import 'record_trail.dart';
import 'risk_acts.dart';
import 'risk_evidence.dart';
import 'risk_form.dart';
import 'risk_rule.dart';
import 'risk_words.dart';
import 'tax_pieces.dart' show AmountLine, settled;
import 'work_pieces.dart';

class RiskScreen extends StatelessWidget {
  const RiskScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  RisksRepository get _risks => risksOf(desk);

  /// The risk with what was done to it and what was worked out for it, as one record: an act on a
  /// risk adds to all three.
  Future<Json> _load() async {
    final [risk as Json, trail, worked] = await Future.wait<Object?>([
      _risks.risk(id),
      _risks.history(id),
      _risks.estimates(id),
    ]);

    return {...risk, 'trail': trail, 'worked': worked};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<List<Json>>(
      title: strings('legal.risk.title'),
      load: _load,
      // Who can be given work about it, for whoever may give any.
      words: () async => desk.mayOblige ? await desk.holders('risk_corrective_action') : const [],
      notFound: (title: strings('legal.risk.notHere'), body: strings('legal.risk.notHereBody')),
      open: (other) => RiskScreen(desk: desk, id: other),
      next: (context, risk, _) => _next(strings, risk),
      regions: (context, risk, people) => [
        _head(context, strings, risk),
        _cost(context, strings, risk, people),
        if (decisionsOn(mapOf(risk['fine'])).isNotEmpty)
          RiskFine(desk: desk, risk: risk, cases: _heardIn(strings, risk)),
        if (rowsOf(risk['cases']) case final cases when cases.isNotEmpty)
          _cases(context, strings, cases),
        RiskEvidence(desk: desk, risk: risk),
        BrokenRule(desk: desk, risk: risk),
        if (rowsOf(mapOf(risk['applicability'])['missing']) case final missing
            when missing.isNotEmpty)
          MissingPieces(
            missing,
            title: strings('legal.risk.rule.missing'),
            link: linkerOf(context, desk),
          ),
        _work(context, strings, risk, people),
        _closing(context, strings, risk),
        FoldedParts([
          if (rowsOf(risk['worked']) case final worked when worked.isNotEmpty)
            (
              title: strings('legal.risk.estimate.record'),
              said: null,
              children: [for (final one in worked) _Worked(one)],
            ),
          (
            title: strings('legal.risk.facts'),
            said: strings('legal.risk.independentJudgements'),
            children: _facts(context, strings, risk),
          ),
          (
            title: strings('legal.frame.history'),
            said: null,
            children: [
              RecordTrail(
                rowsOf(risk['trail']),
                words: (field, value) => _was(strings, field, value),
                link: linkerOf(context, desk),
              ),
            ],
          ),
        ]),
      ],
    );
  }

  /// The one thing its reader can do to move it on. Everything else stands beside what it is about.
  RecordAct? _next(Strings strings, Json risk) {
    final steps = closingSteps(desk, risk);

    if (steps.answer) {
      return RecordAct.asking(
        strings('legal.risk.closingWords.agree'),
        () => answerClosingSheet(strings, desk, risk, agree: true),
        primary: true,
      );
    }
    if (steps.close) {
      return RecordAct(strings('legal.risk.closingWords.close'), () async {
        await _risks.close(id, idOf(mapOf(risk['closure'])['approval_id']));

        return true;
      }, primary: true);
    }

    return _confirm(strings, risk, primary: true);
  }

  /// Confirming it needs something on file, and is not offered for what the assistant proposed:
  /// a person records that themselves.
  RecordAct? _confirm(Strings strings, Json risk, {bool primary = false}) =>
      switch (listOf(risk['may_promote_to']).firstOrNull) {
        final String standing
            when desk.mayOblige &&
                risk['is_closed'] != true &&
                risk['is_proposal'] != true &&
                rowsOf(risk['evidence']).isNotEmpty =>
          RecordAct.asking(
            strings('legal.risk.confirm.$standing'),
            () => confirmRiskSheet(strings, desk, risk, standing),
            primary: primary,
          ),
        _ => null,
      };

  Widget _head(BuildContext context, Strings strings, Json risk) {
    final theme = Theme.of(context);
    final said = risk['masked'] == true
        ? null
        : inLanguage(strings, risk['description'], risk['description_ar']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        RecordHead(
          title: titleOf(strings, risk) ?? strings('legal.risk.titleWithheld'),
          quiet: risk['masked'] == true,
          lines: [whereAndWhen(strings, risk), named(desk.entityName(strings))],
        ),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 2), child: RiskMarks(risk)),
        if (said != null || risk['masked'] == true)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 2),
            child: ProseText(
              said ?? strings('legal.risk.partiesWithheld'),
              style: said == null
                  ? theme.textTheme.bodySmall
                  : theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
            ),
          ),
      ],
    );
  }

  /// What it costs and what that rests on, by when it must be answered, and who has it.
  Widget _cost(BuildContext context, Strings strings, Json risk, List<Json> people) {
    final small = Theme.of(context).textTheme.bodySmall;
    final penalty = mapOf(risk['penalty']);
    final fine = mapOf(risk['fine']);
    final sees = risk['exposure_withheld'] == false;
    final priced = penalty['currency'] != null;
    final basis = penalty['basis'];
    final why = switch ((sees, priced)) {
      (false, _) => strings('legal.risk.moneyWithheld'),
      (true, true) => null,
      _ => strings(
        penalty['unavailable_reason'] == 'no_rate_rule_in_force'
            ? 'legal.risk.noRuleStatesIt'
            : 'legal.risk.nobodyRecordedIt',
      ),
    };
    // An amount somebody imposed or agreed is not replaced by one worked out here.
    final mayEstimate =
        desk.mayOblige &&
        sees &&
        risk['is_closed'] != true &&
        !const {'actual', 'confirmed'}.contains(basis);
    // Once there is a decision, the next one is recorded beside it.
    final mayFine = mapOf(fine['may'])['record'] == true && decisionsOn(fine).isEmpty;

    return LeadFigure(
      label: priced && penalty['is_imposed'] == true
          ? strings('legal.risk.penaltyThat', {'basis': strings('legal.risk.penaltyBasis.$basis')})
          : strings('legal.risk.penalty'),
      metric: Metric.from(penalty['figure']),
      statement: sees
          ? (priced ? null : strings('legal.risk.noAmount'))
          : strings('legal.risk.withheld'),
      answer: [
        if (why != null) ProseText(why, style: small),
        if (mayEstimate || mayFine)
          ActRow([
            if (mayEstimate)
              RecordAct.asking(
                strings('legal.risk.estimate.title'),
                () => EstimateSheet(desk: desk, risk: risk, currency: desk.filters.currency ?? ''),
              ),
            if (mayFine) FineActs(context, desk).record(id, cases: _heardIn(strings, risk)),
          ], done: (answer) => settled(context, answer)),
      ],
      scope: [
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 7),
          child: FigureRow(
            start: Text(
              strings('legal.risk.deadline'),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
            end: LegalDeadline(risk, labelled: false),
          ),
        ),
        Fact(
          strings('legal.risk.handling'),
          strings('legal.risk.remediation.${risk['remediation_state']}'),
        ),
        Fact(
          strings('legal.risk.responsibleLabel'),
          risk['responsible'] == null
              ? strings('legal.risk.unassigned')
              : named(risk['responsible']),
          quiet: risk['responsible'] == null,
        ),
        if (fine['left'] != null)
          AmountLine(
            together(strings, [
              strings('legal.risk.fine.left'),
              if (mapOf(fine['standing'])['due_on'] case final due?)
                strings('legal.risk.fine.by', {'on': isolated(formatsOf(context).date('$due'))}),
            ]),
            Metric.from(fine['left']),
          ),
        if (mapOrNull(risk['financial_impact']) case final other?)
          AmountLine(strings('legal.risk.otherCost'), Metric.from(other['figure'])),
        if (desk.mayOblige && risk['is_closed'] != true)
          ActRow([
            RecordAct.asking(
              strings('legal.risk.changeHandling'),
              () => handleRiskSheet(strings, desk, risk),
              quiet: true,
            ),
            RecordAct.asking(
              strings('legal.risk.correct'),
              () => RiskForm(context, desk, people: people).toCorrect(risk),
              quiet: true,
            ),
          ], done: (answer) => settled(context, answer)),
      ],
    );
  }

  /// The cases a fine may have been decided in, each by its title and by where it stands.
  List<Choice> _heardIn(Strings strings, Json risk) => [
    for (final one in rowsOf(risk['cases']))
      (
        '${one['id']}',
        caseName(strings, one),
        '${caseKind(strings, one)}: ${strings('legal.risk.caseStage.${one['stage']}')}',
      ),
  ];

  Widget _cases(BuildContext context, Strings strings, List<Json> cases) {
    final theme = Theme.of(context);

    return Panel(
      title: strings('legal.risk.cases'),
      rows: [
        for (final one in cases)
          PanelRow(
            onTap: desk.intoRecord('legal.case', one['id'], () async {
              await openPage<void>(context, CaseScreen(desk: desk, id: idOf(one['id'])));
              if (context.mounted) await RecordPage.of(context).again();
            }),
            children: [
              Text(
                caseName(strings, one),
                style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
              ),
              Wrap(
                spacing: 8,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(caseKind(strings, one), style: theme.textTheme.bodySmall),
                  StageChip(one),
                ],
              ),
            ],
          ),
      ],
    );
  }

  Widget _work(BuildContext context, Strings strings, Json risk, List<Json> people) {
    final tasks = rowsOf(risk['corrective_actions']);
    final open = desk.mayOblige && risk['is_closed'] != true;
    // They are all about this risk, so why the law gives no day is said once.
    final noDeadline = [
      for (final task in tasks)
        if (task['is_live'] == true) ?noDeadlineOf(strings, task),
    ].firstOrNull;

    return Panel(
      title: strings('legal.risk.work.title'),
      note: tasks.isEmpty ? strings('legal.risk.work.none') : noDeadline,
      rows: [
        for (final task in tasks)
          _Task(
            task,
            acts: [
              if (open && task['is_live'] == true)
                RecordAct.asking(
                  strings('legal.risk.work.change'),
                  () => moveTaskSheet(strings, desk, risk, task),
                  quiet: true,
                ),
              handOn(strings, desk.auth, task['hand_on'], title: task['title'] as String?),
            ],
          ),
      ],
      foot: open
          ? ActRow([
              RecordAct.asking(
                strings('legal.risk.work.add'),
                () => giveTaskSheet(strings, desk, risk, people),
              ),
            ])
          : null,
    );
  }

  Widget _closing(BuildContext context, Strings strings, Json risk) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final closure = mapOf(risk['closure']);
    final steps = closingSteps(desk, risk);
    final missing = risk['is_closed'] == true ? const <String>[] : stillMissing(strings, risk);
    final small = theme.textTheme.bodySmall;

    return Panel(
      title: strings('legal.risk.closingWords.title'),
      rows: [
        PanelRow(
          children: [
            ProseText(closingSentence(strings, risk), style: theme.textTheme.bodyMedium),
            if (closure['note'] case final note?)
              QuoteText('$note')
            else if (closure['note_withheld'] == true)
              ProseText(strings('legal.risk.closingWords.noteWithheld'), style: small),
            if (closure['decision_note'] case final answer?)
              ProseText(
                strings('legal.risk.closingWords.answered', {'note': named(answer)}),
                style: theme.textTheme.bodyMedium,
              ),
            if (closure['moved'] case final moved?)
              ProseText(strings('legal.risk.closingWords.moved.$moved'), style: small),
            if (closure['you_asked'] == true && closure['state'] == 'waiting')
              ProseText(strings('legal.risk.closingWords.yours'), style: small),
            if (closure['you_lowered_it'] == true && desk.mayOblige)
              ProseText(strings('legal.risk.closingWords.youLowered'), style: small),
            if (missing.isNotEmpty)
              ProseText(
                strings('legal.risk.closingWords.missing', {'documents': formats.list(missing)}),
                style: small,
              ),
          ],
        ),
      ],
      foot: steps.ask || steps.answer
          ? ActRow([
              if (steps.answer)
                RecordAct.asking(
                  strings('legal.risk.closingWords.refuse'),
                  () => answerClosingSheet(strings, desk, risk, agree: false),
                ),
              if (steps.ask)
                RecordAct.asking(
                  strings('legal.risk.closingWords.ask'),
                  () => askToCloseSheet(strings, desk, risk),
                ),
            ])
          : null,
    );
  }

  List<Widget> _facts(BuildContext context, Strings strings, Json risk) {
    final formats = Formats(strings.locale.languageCode);
    final standing = risk['determination'];
    final duty = mapOrNull(risk['obligation']);
    final needed = [
      for (final kind in listOf(risk['required_closure_documents']))
        strings('legal.risk.evidenceKind.$kind'),
    ];

    return [
      Fact(strings('legal.risk.severityLabel'), strings('legal.risk.severity.${risk['severity']}')),
      Fact(
        strings('legal.risk.likelihoodLabel'),
        strings('legal.risk.likelihood.${risk['likelihood']}'),
      ),
      if (num.tryParse('${risk['confidence']}') case final sure?)
        Fact(strings('legal.risk.confidenceLabel'), percentOf('${(sure * 100).round()}')),
      Fact(
        strings('legal.risk.standing'),
        strings('legal.risk.determination.$standing'),
        note: risk['attested_by'] == null
            ? strings('legal.risk.determinationNote.$standing')
            : strings('legal.risk.confirmedBy', {
                'name': named(risk['attested_by']),
                'date': isolated(formats.date('${risk['attested_at'] ?? ''}')),
              }),
      ),
      if (risk['determining_document'] case final document?)
        Fact(strings('legal.risk.confirm.document'), isolated('$document')),
      if (duty != null)
        LinkText(
          '${strings('legal.risk.form.duty')}: '
          '${named(inLanguage(strings, duty['title'], duty['title_ar']) ?? duty['id'])}',
          onTap: linkerOf(context, desk)('/legal/status/${duty['id']}?entity=${desk.entityId}'),
        ),
      if (risk['remediation_plan'] case final plan?)
        Fact(strings('legal.risk.form.plan'), written('$plan')),
      if (needed.isNotEmpty) Fact(strings('legal.risk.form.neededToClose'), formats.list(needed)),
    ];
  }

  /// What a line of its history became, in words.
  static String? _was(Strings strings, String field, Object? value) => switch (field) {
    'determination' => strings('legal.risk.determination.$value'),
    'remediation_state' || 'closed_as' || 'close_as' => strings('legal.risk.remediation.$value'),
    'evidence' => strings('legal.risk.evidenceKind.$value'),
    'conditions' => strings('legal.risk.rule.answered.$value'),
    _ => null,
  };
}

/// Something one person has to do about it.
class _Task extends StatelessWidget {
  const _Task(this.task, {required this.acts});

  final Json task;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final state = strings('legal.risk.actionState.${task['state']}');
    final by = task['target_on'];

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            written('${task['title'] ?? strings('legal.risk.withheld')}'),
            style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
          ),
          end: StatusChip(
            task['state'] == 'in_progress' && task['percent'] != null
                ? strings('legal.risk.work.soFar', {
                    'state': state,
                    'percent': percentOf(task['percent']),
                  })
                : state,
            tone: task['state'] == 'blocked' ? toneColor(context, Urgency.warning) : null,
          ),
        ),
        Text(
          together(strings, [
            by == null
                ? strings('legal.risk.work.noDate')
                : strings('legal.risk.work.byDate', {
                    'date': isolated(formatsOf(context).date('$by')),
                  }),
            task['responsible'] == null
                ? strings('legal.risk.nobodyHasIt')
                : named(task['responsible']),
          ]),
          style: theme.textTheme.bodySmall,
        ),
        if (task['is_live'] == true && task['target_misses_the_deadline'] == true)
          SaidText((text: strings('legal.risk.work.afterTheLaw'), tone: Urgency.danger)),
        for (final words in [task['detail'], task['blocked_reason']])
          if (words != null) Text(written('$words'), style: theme.textTheme.bodyMedium),
        ActRow(acts, done: (answer) => workDone(context, answer)),
      ],
    );
  }
}

/// One amount worked out from a rule, and the facts it was worked out from.
class _Worked extends StatelessWidget {
  const _Worked(this.estimate);

  final Json estimate;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    final rule = mapOf(estimate['rule']);
    final figures = mapOrNull(estimate['figures']);
    int? number(String key) => (figures?[key] as num?)?.toInt();

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          FigureRow(
            start: Text(
              inLanguage(strings, rule['title'], rule['title_ar']) ?? '',
              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
            end: figures == null
                ? Text(strings('legal.risk.withheld'), style: small)
                : MetricText(Metric.from(figures['figure']), strong: true),
          ),
          if (termsInWords(strings, mapOrNull(estimate['terms'])) case final terms?)
            ProseText(terms, style: small),
          if (number('days_late') case final late?)
            ProseText(
              strings.plural('legal.risk.estimate.daysLate', late, {
                'range': formats.range('${figures!['late_from']}', '${figures['late_until']}'),
              }),
              style: small,
            ),
          if (number('times') case final times?)
            ProseText(strings.plural('legal.risk.estimate.timesOver', times), style: small),
          if (figures?['base_figure'] case final base?)
            Wrap(
              spacing: 6,
              children: [
                Text(strings('legal.risk.estimate.ofBase'), style: small),
                MetricText(Metric.from(base), style: small),
              ],
            ),
          if (figures?['reached_the_cap'] == 'yes')
            ProseText(strings('legal.risk.estimate.capped'), style: small),
          Text(
            '${strings('legal.risk.estimate.on')}: '
            '${isolated(formats.date('${estimate['recorded_at'] ?? ''}'))}',
            style: small,
          ),
        ],
      ),
    );
  }
}
