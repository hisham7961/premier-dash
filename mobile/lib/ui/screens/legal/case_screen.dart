/// One case: the day it has to be answered, where it stands, and the whole matter it is a step of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart';
import 'case_correction.dart';
import 'case_papers.dart';
import 'compliance_pieces.dart' show RecordName;
import 'duty_pieces.dart' show linkerOf;
import 'fine_pieces.dart';
import 'form_asks.dart';
import 'one_case.dart';
import 'paper_pieces.dart';
import 'record_trail.dart';
import 'risk_acts.dart';
import 'risk_screen.dart';
import 'searched_list.dart' show bothOf;
import 'tax_pieces.dart' show settled;

class CaseScreen extends StatelessWidget {
  const CaseScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  /// The case, what is said about all of it, and what was done to it: an act on a case adds to its
  /// history.
  Future<Json> _load() async {
    final (read, trail) = await bothOf(casesOf(desk).read(id), casesOf(desk).history(id));

    return {...mapOf(read['data']), 'trail': trail};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.case.title'),
      load: _load,
      words: () async => const {},
      notFound: (title: strings('legal.case.notHere'), body: strings('legal.case.notHereBody')),
      open: (other) => CaseScreen(desk: desk, id: other),
      hasSides: true,
      regions: (context, one, _) => _parts(context, strings, one),
    );
  }

  List<Widget> _parts(BuildContext context, Strings strings, Json one) {
    final next = _next(context, strings, one);
    final isDecided = one['stage'] == 'decided';
    // A decision somebody has already contested waits for nothing: the way to contest it again stays with the matter.
    final isAsked = !isDecided || rowsOf(mapOf(one['chain'])['contested_by']).isEmpty;
    Widget step(Cuts? grip) => CaseStep(
      next!,
      title: strings(isDecided ? 'legal.case.contest.next' : 'legal.case.move.next'),
      says: isDecided ? null : strings('legal.case.move.body'),
      grip: grip,
    );
    final leads = gripped(
      context,
      above: (grip) => CaseLead(one, grip: grip),
      below: next != null && isAsked ? step : null,
    );

    return [
      _name(context, strings, one),
      Sides([
        Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: Space.two, children: leads),
        if (CaseFine.isCalledFor(desk, one)) CaseFine(desk: desk, one: one),
        WholeMatter(
          one,
          onOpen: (other) => _way(context, other),
          acts: [
            if (next != null && !isAsked) _contestDecision(context, strings, one, isMain: false),
            if (desk.mayOblige) ..._ties(context, strings, one),
          ],
        ),
        Aside(_facts(context, strings, one)),
        if (desk.auth.user?.can('legal.view_privileged') ?? false)
          Aside(CasePapers(desk: desk, one: one)),
        Aside(
          RowPanel(
            children: [
              FoldRow(
                name: strings('legal.frame.history'),
                within: (context) => RecordTrail(
                  rowsOf(one['trail']),
                  link: linkerOf(context, desk),
                  words: (field, value) => switch (field) {
                    'type' => strings('legal.risk.caseType.$value'),
                    'stage' => strings('legal.risk.caseStage.$value'),
                    'link' => strings('legal.risk.caseRiskLink.$value'),
                    _ => null,
                  },
                ),
              ),
            ],
          ),
        ),
      ]),
    ];
  }

  /// What happened next while it runs, and an objection or an appeal once it is decided.
  RecordAct? _next(BuildContext context, Strings strings, Json one) {
    if (!desk.mayOblige) return null;
    if (one['stage'] == 'decided') return _contestDecision(context, strings, one);

    return listOf(one['may_move_to']).isEmpty
        ? null
        : RecordAct.asking(
            strings('legal.case.move.title'),
            () => moveCaseSheet(strings, desk, one),
            primary: true,
          );
  }

  /// What is known of an objection to this decision before anybody types a word.
  RecordAct _contestDecision(
    BuildContext context,
    Strings strings,
    Json one, {
    bool isMain = true,
  }) {
    final kind = contestOf(one);
    final title = strings('legal.case.contestDecision.$kind');

    return RecordAct(
      title,
      () => sheetOf(
        context,
        () => caseChoices(desk),
        (choices) => caseSheet(
          strings,
          desk,
          choices,
          title: title,
          about: caseName(strings, one),
          known: {
            'type': kind,
            'posture': 'brought_by_us',
            'contests_case_id': one['id'],
            'counterparty': one['counterparty'],
            'jurisdiction_id': one['jurisdiction_id'],
            if (kind == 'objection') 'forum': one['forum'],
          },
        ),
      ),
      primary: isMain,
    );
  }

  Widget _name(BuildContext context, Strings strings, Json one) {
    final isMasked = one['masked'] == true;

    return RecordName(
      titleOf(strings, one) ?? strings('legal.risk.titleWithheld'),
      about: [
        together(strings, [caseKind(strings, one), amidLine(sideOf(strings, one))]),
        named(desk.entityName(strings)),
        if (one['is_proposal'] == true) strings('legal.risk.proposed'),
        if (isMasked) strings('legal.risk.partiesWithheld'),
      ],
      beneath: isMasked ? null : inLanguage(strings, one['description'], one['description_ar']),
    );
  }

  /// Where it is heard and by which numbers it is known, with what puts right what is wrong in it.
  Widget _facts(BuildContext context, Strings strings, Json one) {
    final formats = formatsOf(context);
    String on(Object? day) => isolated(formats.date('$day'));
    final place = inLanguage(strings, one['jurisdiction'], one['jurisdiction_ar']);

    return Tile(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (strings('legal.case.heardBy'), together(strings, [heardBy(strings, one), place])),
            (
              strings('legal.risk.responsibleLabel'),
              one['responsible'] == null
                  ? strings('legal.risk.unassigned')
                  : named(one['responsible']),
            ),
            if (one['reference'] case final reference?)
              (strings('legal.case.reference'), isolated('$reference')),
            if (one['decision_document'] case final document?)
              (strings('legal.case.document'), isolated('$document')),
            if (one['filed_on'] case final filed?) (strings('legal.case.filed'), on(filed)),
            // Of a case that is open the hearing stands with the day that leads.
            if (one['hearing_on'] case final hearing? when one['is_closed'] == true)
              (strings('legal.case.hearing'), on(hearing)),
          ]),
          if (desk.mayOblige && one['stage'] == 'draft')
            ActRow([
              RecordAct(
                strings('legal.case.form.revise'),
                () => sheetOf(
                  context,
                  () => caseChoices(desk),
                  (choices) => caseSheet(strings, desk, choices, draft: one),
                ),
                quiet: true,
              ),
            ])
          // Whatever ended stays as it ended.
          else if (desk.mayOblige && listOf(one['may_move_to']).isNotEmpty)
            ActRow([
              RecordAct.asking(
                strings('legal.case.correct.title'),
                () => CaseCorrection(desk: desk, one: one),
                quiet: true,
              ),
            ], done: (answer) => settled(context, answer)),
        ],
      ),
    );
  }

  VoidCallback? _way(BuildContext context, Json step) {
    final isCase = step['step'] == 'case';

    return desk.intoRecord(isCase ? 'legal.case' : 'legal.risk', step['id'], () async {
      final other = idOf(step['id']);
      await openPage<void>(
        context,
        isCase ? CaseScreen(desk: desk, id: other) : RiskScreen(desk: desk, id: other),
      );
      if (context.mounted) await RecordPage.of(context).again();
    });
  }

  /// What ties it to the rest of the matter.
  List<RecordAct> _ties(BuildContext context, Strings strings, Json one) => [
    RecordAct(
      strings('legal.case.link.title'),
      () => sheetOf(
        context,
        () => risksOf(desk).list(const {}),
        (read) => tieRiskSheet(strings, desk, one, rowsOf(read['data'])),
      ),
    ),
    if (one['is_closed'] != true && one['contests_case_id'] == null && one['type'] != 'violation')
      RecordAct(
        strings('legal.case.contest.title'),
        () => sheetOf(
          context,
          () => casesOf(desk).list(const {}),
          (read) => contestSheet(strings, desk, one, rowsOf(read['data'])),
        ),
      ),
  ];
}
