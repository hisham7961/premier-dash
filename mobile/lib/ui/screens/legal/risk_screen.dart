/// One risk: what it could cost and by when it must be answered, what an authority decided about it,
/// the evidence it rests on, what is being done, and whether it is over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'case_acts.dart';
import 'case_screen.dart';
import 'duty_pieces.dart' show MissingPieces, linkerOf;
import 'fine_acts.dart';
import 'fine_pieces.dart';
import 'one_risk.dart';
import 'paper_pieces.dart';
import 'record_trail.dart';
import 'risk_acts.dart';
import 'risk_evidence.dart';
import 'risk_rule.dart';
import 'risk_words.dart';
import 'tax_pieces.dart' show settled;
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
      hasSides: true,
      regions: (context, risk, people) => _parts(context, strings, OneRisk(desk, risk, people)),
    );
  }

  List<Widget> _parts(BuildContext context, Strings strings, OneRisk one) {
    final risk = one.risk;
    final waits = one.waits;

    return [
      Sides([
        RiskLead(one),
        if (decisionsOn(one.fine).isNotEmpty)
          RiskFine(
            desk: desk,
            risk: risk,
            cases: one.heardIn(strings),
            isAsked: waits == RiskWait.fine,
          ),
        Aside(RiskPlace(one)),
        ?_work(context, strings, one),
        if (rowsOf(risk['cases']) case final cases when cases.isNotEmpty)
          _cases(context, strings, cases),
        RiskEvidence(desk: desk, risk: risk, isAlways: waits != RiskWait.evidence),
        ?_worked(context, strings, one),
        Aside(BrokenRule(desk: desk, risk: risk)),
        if (rowsOf(mapOf(risk['applicability'])['missing']) case final missing
            when missing.isNotEmpty)
          Aside(
            MissingPieces(
              missing,
              title: strings('legal.risk.rule.missing'),
              link: linkerOf(context, desk),
            ),
          ),
        Aside(
          RowPanel(
            children: [
              ?_closing(context, strings, one),
              _standing(context, strings, risk),
              if (mapOrNull(risk['obligation']) case final duty?)
                EntryRow(
                  name: named(inLanguage(strings, duty['title'], duty['title_ar']) ?? duty['id']),
                  about: strings('legal.risk.form.duty'),
                  goesOn: true,
                  onTap: linkerOf(context, desk)(
                    '/legal/status/${duty['id']}?entity=${desk.entityId}',
                  ),
                ),
              FoldRow(
                name: strings('legal.frame.history'),
                within: (context) => RecordTrail(
                  rowsOf(risk['trail']),
                  words: (field, value) => _was(strings, field, value),
                  link: linkerOf(context, desk),
                ),
              ),
            ],
          ),
        ),
      ]),
    ];
  }

  Widget _cases(BuildContext context, Strings strings, List<Json> cases) => RowPanel(
    title: strings('legal.risk.cases'),
    children: [
      for (final one in cases)
        EntryRow(
          name: caseName(strings, one),
          about: [
            together(strings, [
              caseKind(strings, one),
              amidLine(strings('legal.risk.caseStage.${one['stage']}')),
            ]),
            if (one['decision_on'] case final on?) isolated(formatsOf(context).date('$on')),
          ].join('\n'),
          goesOn: true,
          onTap: desk.intoRecord('legal.case', one['id'], () async {
            await openPage<void>(context, CaseScreen(desk: desk, id: idOf(one['id'])));
            if (context.mounted) await RecordPage.of(context).again();
          }),
        ),
    ],
  );

  /// Everything that is being done but the piece that leads: the plan, who has what, and how it is being dealt with.
  Widget? _work(BuildContext context, Strings strings, OneRisk one) {
    final risk = one.risk;
    final leads = one.waits == RiskWait.work ? one.firstTask : null;
    final tasks = [
      for (final task in one.tasks)
        if (task != leads) task,
    ];
    final plan = risk['remediation_plan'];
    if (one.tasks.isNotEmpty && tasks.isEmpty && plan == null && !one.mayWork) return null;
    // They are all about this risk, so why the law gives no day is said once.
    final noDeadline = [
      for (final task in tasks)
        if (task['is_live'] == true) ?noDeadlineOf(strings, task),
    ].firstOrNull;
    // Said once: on the piece that asks for somebody where it leads, and here everywhere else, a closed risk and a reader who can give nothing among them.
    final isNobodys = one.tasks.isEmpty && one.waits != RiskWait.somebody;

    return RowPanel(
      title: strings(plan == null ? 'legal.risk.work.title' : 'legal.risk.form.plan'),
      about: plan == null
          ? (isNobodys ? strings('legal.risk.work.none') : noDeadline)
          : written('$plan'),
      foot: one.mayWork
          ? ActRow([
              if (one.waits != RiskWait.somebody) one.gives(strings),
              RecordAct.asking(
                strings('legal.risk.changeHandling'),
                () => handleRiskSheet(strings, desk, risk),
              ),
            ], done: (answer) => settled(context, answer))
          : null,
      children: [
        for (final task in tasks) ...[
          ...taskTold(context, task),
          if (one.onTask(strings, task).nonNulls.toList() case final acts when acts.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: ActRow(acts, done: (answer) => workDone(context, answer)),
            ),
        ],
        if (plan != null) SmallWords([isNobodys ? strings('legal.risk.work.none') : noDeadline]),
      ],
    );
  }

  /// What was worked out for it, what else it costs, and the two ways to another amount.
  Widget? _worked(BuildContext context, Strings strings, OneRisk one) {
    final worked = rowsOf(one.risk['worked']);
    final other = one.sees ? mapOrNull(one.risk['financial_impact']) : null;
    final acts = [
      if (one.mayEstimate && one.waits != RiskWait.amount) one.estimates(strings),
      if (one.mayFine)
        FineActs(
          context,
          desk,
          about: riskTitle(strings, one.risk),
        ).record(one.risk['id'] as int, cases: one.heardIn(strings)),
    ];
    if (worked.isEmpty && other == null && acts.isEmpty) return null;

    return RowPanel(
      title: strings(worked.isEmpty ? 'legal.risk.penalty' : 'legal.risk.estimate.record'),
      foot: acts.isEmpty ? null : ActRow(acts, done: (answer) => settled(context, answer)),
      children: [
        for (final estimate in worked) _Worked(estimate),
        if (other != null)
          EntryRow(
            name: strings('legal.risk.otherCost'),
            figure: Figure(Metric.from(other['figure'])),
          ),
      ],
    );
  }

  /// Where its closing stands. What the head of the page asks or says of it is not said again.
  Widget? _closing(BuildContext context, Strings strings, OneRisk one) {
    if (one.isClosed || const {RiskWait.answer, RiskWait.close}.contains(one.waits)) return null;
    final steps = closingSteps(desk, one.risk);
    final needed = [
      for (final kind in listOf(one.risk['required_closure_documents']))
        strings('legal.risk.evidenceKind.$kind'),
    ];
    final isMoving = mapOf(one.risk['closure'])['state'] != 'not_asked';

    return FoldRow(
      name: strings('legal.risk.closingWords.title'),
      about: closingSentence(strings, one.risk),
      isOpen: isMoving || (one.firstTask == null && stillMissing(strings, one.risk).isEmpty),
      isBeneathKept: false,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ...closingTold(context, one).skip(1),
          if (needed.isNotEmpty)
            Fact(strings('legal.risk.form.neededToClose'), formatsOf(context).list(needed)),
          if (steps.ask)
            ActRow([
              RecordAct.asking(
                strings('legal.risk.closingWords.ask'),
                () => askToCloseSheet(strings, desk, one.risk),
              ),
            ]),
        ],
      ),
    );
  }

  /// How sure it is that it happened, by whom, and on which paper.
  Widget _standing(BuildContext context, Strings strings, Json risk) {
    final standing = risk['determination'];
    final document = risk['determining_document'];

    return EntryRow(
      name: strings('legal.risk.determination.$standing'),
      about: [
        risk['attested_by'] == null
            ? strings('legal.risk.determinationNote.$standing')
            : strings('legal.risk.confirmedBy', {
                'name': named(risk['attested_by']),
                'date': isolated(formatsOf(context).date('${risk['attested_at'] ?? ''}')),
              }),
        if (document != null) '${strings('legal.risk.confirm.document')}: ${isolated('$document')}',
      ].join('\n'),
    );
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

/// One amount worked out from a rule, and the facts it was worked out from.
class _Worked extends StatelessWidget {
  const _Worked(this.estimate);

  final Json estimate;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rule = mapOf(estimate['rule']);
    final figures = mapOrNull(estimate['figures']);
    int? number(String key) => (figures?[key] as num?)?.toInt();

    return FoldRow(
      name: inLanguage(strings, rule['title'], rule['title_ar']) ?? '',
      about:
          '${strings('legal.risk.estimate.on')}: '
          '${isolated(formats.date('${estimate['recorded_at'] ?? ''}'))}',
      figure: figures == null ? null : Figure(Metric.from(figures['figure'])),
      figureText: figures == null ? strings('legal.risk.withheld') : null,
      within: (context) => SmallWords([
        termsInWords(strings, mapOrNull(estimate['terms'])),
        if (number('days_late') case final late?)
          strings.plural('legal.risk.estimate.daysLate', late, {
            'range': formats.range('${figures!['late_from']}', '${figures['late_until']}'),
          }),
        if (number('times') case final times?)
          strings.plural('legal.risk.estimate.timesOver', times),
        if (figures?['base_figure'] case final base?)
          '${strings('legal.risk.estimate.ofBase')} ${amountIn(strings, base)}',
        if (figures?['reached_the_cap'] == 'yes') strings('legal.risk.estimate.capped'),
      ]),
    );
  }
}
