/// One case: the day it has to be answered, where it stands, and the whole matter it is a step of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'case_acts.dart';
import 'case_correction.dart';
import 'duty_pieces.dart' show linkerOf;
import 'fine_pieces.dart';
import 'form_asks.dart';
import 'paper_pieces.dart';
import 'record_trail.dart';
import 'risk_acts.dart';
import 'risk_screen.dart';
import 'risk_words.dart';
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
      next: (context, one, _) => _next(context, strings, one),
      regions: (context, one, _) => [
        _head(context, strings, one),
        _lead(context, strings, one),
        if (CaseFine.isCalledFor(desk, one)) CaseFine(desk: desk, one: one),
        _matter(context, strings, one),
        if (desk.auth.user?.can('legal.view_privileged') ?? false) _Papers(desk: desk, one: one),
        FoldedParts([
          (
            title: strings('legal.frame.history'),
            said: null,
            children: [
              RecordTrail(
                rowsOf(one['trail']),
                link: linkerOf(context, desk),
                words: (field, value) => switch (field) {
                  'type' => strings('legal.risk.caseType.$value'),
                  'stage' => strings('legal.risk.caseStage.$value'),
                  'link' => strings('legal.risk.caseRiskLink.$value'),
                  _ => null,
                },
              ),
            ],
          ),
        ]),
      ],
    );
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
  RecordAct _contestDecision(BuildContext context, Strings strings, Json one) {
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
      primary: true,
    );
  }

  Widget _head(BuildContext context, Strings strings, Json one) {
    final theme = Theme.of(context);
    final masked = one['masked'] == true;
    final said = masked
        ? strings('legal.risk.partiesWithheld')
        : inLanguage(strings, one['description'], one['description_ar']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        RecordHead(
          title: titleOf(strings, one) ?? strings('legal.risk.titleWithheld'),
          quiet: masked,
          lines: [caseKind(strings, one), sideOf(strings, one), named(desk.entityName(strings))],
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 2),
          child: Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              if (one['is_proposal'] == true)
                StatusChip(strings('legal.risk.proposed'), tone: PremierColors.of(context).brand),
              StageChip(one),
            ],
          ),
        ),
        if (said != null)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 2),
            child: ProseText(
              said,
              style: masked
                  ? theme.textTheme.bodySmall
                  : theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
            ),
          ),
      ],
    );
  }

  /// While it is open, the day to answer by. Once it is over, how it ended.
  Widget _lead(BuildContext context, Strings strings, Json one) {
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    String on(Object? day) => isolated(formats.date('$day'));

    final (label, day, words) = switch (one) {
      {'is_closed': true, 'stage': 'decided'} => (
        one['decision_on'] == null
            ? strings('legal.case.decided')
            : strings('legal.case.decidedOn', {'date': on(one['decision_on'])}),
        null,
        one['masked'] == true
            ? strings('legal.risk.withheld')
            : inLanguage(strings, one['decision_summary'], one['decision_summary_ar']),
      ),
      {'is_closed': true} => (
        strings('legal.case.ended'),
        null,
        strings('legal.risk.caseStage.${one['stage']}'),
      ),
      {'action_deadline': final Object due} => (strings('legal.case.deadline'), on(due), null),
      _ => (strings('legal.case.deadline'), null, strings('legal.case.noDeadline')),
    };

    return LeadFigure(
      label: label,
      day: day,
      statement: words,
      answer: [
        if (one['is_overdue'] == true)
          SaidText((text: strings('legal.risk.passed'), tone: Urgency.danger))
        else if (one['is_closed'] != true && one['action_deadline'] == null)
          ProseText(strings('legal.case.noDeadlineNote'), style: theme.textTheme.bodySmall),
      ],
      scope: [
        Fact(
          strings('legal.case.heardBy'),
          heardBy(strings, one),
          note: inLanguage(strings, one['jurisdiction'], one['jurisdiction_ar']),
        ),
        if (one['reference'] case final reference?)
          Fact(strings('legal.case.reference'), isolated('$reference')),
        if (one['filed_on'] case final filed?) Fact(strings('legal.case.filed'), on(filed)),
        if (one['hearing_on'] case final hearing?) Fact(strings('legal.case.hearing'), on(hearing)),
        if (one['decision_document'] case final document?)
          Fact(strings('legal.case.document'), isolated('$document')),
        Fact(
          strings('legal.risk.responsibleLabel'),
          one['responsible'] == null ? strings('legal.risk.unassigned') : named(one['responsible']),
          quiet: one['responsible'] == null,
        ),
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
    );
  }

  /// A matter from what was found to the last appeal, with the penalty it is about in its place.
  Widget _matter(BuildContext context, Strings strings, Json one) {
    final chain = mapOf(one['chain']);
    final steps = rowsOf(chain['whole']);
    final links = rowsOf(chain['risks']);
    final mayContest =
        one['is_closed'] != true && one['contests_case_id'] == null && one['type'] != 'violation';

    return Panel(
      title: strings('legal.case.chain'),
      note: strings(steps.isEmpty ? 'legal.case.chainAlone' : 'legal.case.chainNote'),
      rows: [
        for (final step in steps)
          _Step(
            step,
            // A case and a risk are numbered apart, so the number alone would match either.
            link: step['step'] == 'case'
                ? null
                : links.where((link) => link['risk_id'] == step['id']).firstOrNull,
            onOpen: step['is_this'] == true
                ? null
                : desk.intoRecord(
                    step['step'] == 'case' ? 'legal.case' : 'legal.risk',
                    step['id'],
                    () async {
                      final other = idOf(step['id']);
                      await openPage<void>(
                        context,
                        step['step'] == 'case'
                            ? CaseScreen(desk: desk, id: other)
                            : RiskScreen(desk: desk, id: other),
                      );
                      if (context.mounted) await RecordPage.of(context).again();
                    },
                  ),
          ),
      ],
      foot: desk.mayOblige
          ? ActRow([
              RecordAct(
                strings('legal.case.link.title'),
                () => sheetOf(
                  context,
                  () => risksOf(desk).list(const {}),
                  (read) => tieRiskSheet(strings, desk, one, rowsOf(read['data'])),
                ),
              ),
              if (mayContest)
                RecordAct(
                  strings('legal.case.contest.title'),
                  () => sheetOf(
                    context,
                    () => casesOf(desk).list(const {}),
                    (read) => contestSheet(strings, desk, one, rowsOf(read['data'])),
                  ),
                ),
            ])
          : null,
    );
  }
}

/// One step of a matter. The one on screen says so and opens nothing.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.link, required this.onOpen});

  final Json step;

  /// How this very case is tied to the risk of this step.
  final Json? link;
  final VoidCallback? onOpen;

  /// The one day that says where it stands: when it was decided, when to answer by, when it was
  /// filed.
  String? _day(BuildContext context, Strings strings) {
    String on(String key, Object? day) =>
        strings(key, {'date': isolated(formatsOf(context).date('$day'))});

    return switch (step) {
      {'decision_on': final Object decided} => isolated(formatsOf(context).date('$decided')),
      {'is_closed': true} => null,
      {'action_deadline': final Object due} => on('legal.case.answerBy', due),
      {'filed_on': final Object filed} => on('legal.case.filedOn', filed),
      _ => null,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final penalty = mapOrNull(step['penalty']);
    final figure = mapOf(penalty?['figure']);
    final priced = step['exposure_withheld'] == true || figure['currency'] != null;
    final isCase = step['step'] == 'case';

    return PanelRow(
      onTap: onOpen,
      children: [
        Text.rich(
          TextSpan(
            text: isCase
                ? caseKind(strings, step)
                : strings(priced ? 'legal.case.penaltyStep' : 'legal.case.riskStep'),
            children: [
              if (step['is_this'] == true)
                TextSpan(
                  text: '${strings.isArabic ? '،' : ','} ${strings('legal.case.here')}',
                  style: TextStyle(
                    color: PremierColors.of(context).text,
                    fontWeight: FontWeight.w600,
                  ),
                ),
            ],
          ),
          style: small,
        ),
        Text(
          caseName(strings, step),
          style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
        ),
        if (isCase)
          Wrap(
            spacing: 10,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StageChip(step),
              if (_day(context, strings) case final day?)
                SaidText((text: day, tone: step['is_overdue'] == true ? Urgency.danger : null)),
            ],
          )
        else
          PenaltyAmount({
            'exposure_withheld': step['exposure_withheld'],
            'penalty': penalty == null ? null : {...penalty, 'currency': figure['currency']},
          }),
        if (link?['link'] case final how?)
          Text(strings('legal.risk.caseRiskLink.$how'), style: small),
        if (link?['note'] case final note?) Text(written('$note'), style: small),
      ],
    );
  }
}

/// The papers of a case that only some people may know of.
///
/// Drawn only for somebody who may read them. To anybody else the section itself would say that
/// there is something here.
class _Papers extends StatefulWidget {
  const _Papers({required this.desk, required this.one});

  final Desk desk;
  final Json one;

  @override
  State<_Papers> createState() => _PapersState();
}

class _PapersState extends State<_Papers> {
  final _section = GlobalKey<AsyncSectionState<List<Json>>>();

  Future<void> _again(Object _) async => _section.currentState?.refresh();

  Future<void> _isMarked(Object answer) async {
    final copies = answer is Json ? answer['redacted_copies_marked'] : null;
    if (copies is int && copies > 0) {
      sayDone(context, Strings.of(context)('legal.case.papers.copiesToo', {'count': '$copies'}));
    }

    return _again(answer);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final (desk, one) = (widget.desk, widget.one);
    final small = theme.textTheme.bodySmall;

    return AsyncSection<List<Json>>(
      key: _section,
      load: () => casesOf(desk).privilegedPapers(idOf(one['id'])),
      rows: 1,
      builder: (context, papers) => Panel(
        title: strings('legal.case.papers.title'),
        note: strings('legal.case.papers.note'),
        rows: [
          if (papers.isEmpty)
            PanelRow(children: [Text(strings('legal.case.papers.none'), style: small)]),
          for (final paper in papers)
            PanelRow(
              children: [
                Text(
                  caseName(strings, paper),
                  style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                ),
                if (paper['is_redacted_copy'] == true)
                  Text(strings('legal.room.paper.redacted'), style: theme.textTheme.bodyMedium),
                if (paper['privilege_reason'] case final why?)
                  Text(written('$why'), style: theme.textTheme.bodyMedium),
                Text(
                  together(strings, [
                    inLanguage(
                      strings,
                      paper['classification_label'],
                      paper['classification_label_ar'],
                    ),
                    strings('legal.case.papers.markedBy', {
                      'name': named(paper['privileged_by']),
                      'date': isolated(formats.date('${paper['privileged_at'] ?? ''}')),
                    }),
                  ]),
                  style: small,
                ),
                if (desk.mayFile)
                  ActRow([
                    RecordAct.asking(
                      strings('legal.case.papers.lift'),
                      () => liftPaperSheet(strings, desk, paper),
                      quiet: true,
                    ),
                  ], done: _again),
              ],
            ),
        ],
        foot: desk.mayFile
            ? ActRow([
                RecordAct(
                  strings('legal.case.papers.mark'),
                  () => sheetOf(context, casesOf(desk).documents, (all) {
                    final marked = {for (final paper in papers) paper['id']};

                    return markPaperSheet(strings, desk, one, [
                      for (final paper in all)
                        if (!marked.contains(paper['id'])) paper,
                    ]);
                  }),
                ),
              ], done: _isMarked)
            : null,
      ),
    );
  }
}
