/// What one case comes to: the day it has to be answered by or how it ended, the step that follows, and the whole matter
/// it is a step of.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show daysBetween, howFar;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated, written;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'case_acts.dart';
import 'case_rows.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'form_asks.dart' show today;
import 'paper_pieces.dart';
import 'risk_words.dart';

/// While it is open, how far off its last day is; once it is over, how it ended. Beneath it how far it has come.
class CaseLead extends StatelessWidget {
  const CaseLead(this.one, {super.key, this.grip});

  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final stage = Text(
          strings('legal.risk.caseStage.${one['stage']}'),
          style: context.type.titleSmall,
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ...one['is_closed'] == true ? _ended(context, strings) : _open(context, strings),
            const SizedBox(height: Space.one),
            StageOfCase(one, high: 14),
            if (grip != null) AboveGrip(grip, child: stage) else stage,
          ],
        );
      },
    ),
  );

  List<Widget> _open(BuildContext context, Strings strings) {
    final by = one['action_deadline'];
    final hearing = one['hearing_on'];
    String on(Object? day) => isolated(formatsOf(context).date('$day'));

    return [
      Headline(strings('legal.case.deadline')),
      if (by == null) ...[
        Text(strings('legal.case.noDeadline'), style: FigureSize.high.style(context)),
        SmallWords([strings('legal.case.noDeadlineNote')]),
      ] else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            LeadWord(howFar(strings, daysBetween(today(), '$by'))),
            Row(
              spacing: Space.three,
              children: [
                Flexible(child: Text(on(by), style: context.type.bodyMedium)),
                if (one['is_overdue'] == true)
                  NewsMark(strings('legal.risk.passed'), news: News.critical),
              ],
            ),
          ],
        ),
      if (hearing != null) Text(strings('legal.case.hearingOn', {'date': on(hearing)})),
    ];
  }

  List<Widget> _ended(BuildContext context, Strings strings) {
    final isDecided = one['stage'] == 'decided';
    final words = !isDecided
        ? strings('legal.risk.caseStage.${one['stage']}')
        : one['masked'] == true
        ? strings('legal.risk.withheld')
        : inLanguage(strings, one['decision_summary'], one['decision_summary_ar']);

    return [
      Headline(
        !isDecided
            ? strings('legal.case.ended')
            : one['decision_on'] == null
            ? strings('legal.case.decided')
            : strings('legal.case.decidedOn', {
                'date': isolated(formatsOf(context).date('${one['decision_on']}')),
              }),
      ),
      if (words != null)
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.25,
          child: Text(words, style: FigureSize.high.style(context)),
        ),
    ];
  }
}

/// The one step that can be taken now, with what it means, where the reader may take it.
class CaseStep extends StatelessWidget {
  const CaseStep(this.act, {super.key, required this.title, this.says, this.grip});

  final RecordAct act;
  final String title;
  final String? says;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(title)),
          if (says case final words?) Text(words, style: context.type.bodyMedium),
          ActRow([act]),
        ],
      ),
    ),
  );
}

/// A matter from what was found to the last appeal, with the penalty it is about in its place: one line, whole as far as
/// it is decided and broken where it is still open.
class WholeMatter extends StatelessWidget {
  const WholeMatter(this.one, {super.key, required this.onOpen, this.acts = const []});

  final Json one;

  /// The way to a step, or null where the reader may not go.
  final VoidCallback? Function(Json step) onOpen;
  final List<RecordAct> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final chain = mapOf(one['chain']);
    final steps = rowsOf(chain['whole']);
    final links = rowsOf(chain['risks']);

    return Tile(
      title: strings('legal.case.chain'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (steps.isNotEmpty)
            TimeLine([
              for (final step in steps)
                // A case and a risk are numbered apart, so the number alone would match either.
                step['step'] == 'case'
                    ? _case(context, strings, step)
                    : _risk(
                        strings,
                        step,
                        links.where((link) => link['risk_id'] == step['id']).firstOrNull,
                      ),
            ]),
          SmallWords([strings(steps.isEmpty ? 'legal.case.chainAlone' : 'legal.case.chainNote')]),
          if (acts.isNotEmpty) ActRow(acts),
        ],
      ),
    );
  }

  Happening _case(BuildContext context, Strings strings, Json step) {
    String on(Object? day) => isolated(formatsOf(context).date('$day'));
    final day = switch (step) {
      {'decision_on': final Object decided} => on(decided),
      {'is_closed': true} => null,
      {'action_deadline': final Object due} => strings('legal.case.answerBy', {'date': on(due)}),
      {'filed_on': final Object filed} => strings('legal.case.filedOn', {'date': on(filed)}),
      _ => null,
    };

    return Happening(
      together(strings, [
        caseKind(strings, step),
        if (step['is_this'] == true) strings('legal.case.here'),
      ]),
      caseName(strings, step),
      about: together(strings, [
        strings('legal.risk.caseStage.${step['stage']}'),
        amidLine(day),
      ]),
      state: step['is_overdue'] == true
          ? NewsMark(strings('legal.risk.passed'), news: News.critical)
          : null,
      isNotYet: step['is_closed'] != true,
      saysSo: true,
      onOpen: step['is_this'] == true ? null : onOpen(step),
    );
  }

  Happening _risk(Strings strings, Json step, Json? link) {
    final penalty = mapOrNull(step['penalty']);
    final currency = mapOf(penalty?['figure'])['currency'];
    final isPriced = step['exposure_withheld'] == true || currency != null;
    final risk = {
      'exposure_withheld': step['exposure_withheld'],
      'penalty': penalty == null ? null : {...penalty, 'currency': currency},
    };

    return Happening(
      strings(isPriced ? 'legal.case.penaltyStep' : 'legal.case.riskStep'),
      caseName(strings, step),
      about: [
        if (step['exposure_withheld'] == true)
          strings('legal.risk.withheld')
        else if (penaltyOf(risk) case final amount?)
          together(strings, [amountIn(strings, amount), amidLine(basisWords(strings, risk))])
        else
          strings('legal.risk.noAmount'),
        if (link?['link'] case final how?) strings('legal.risk.caseRiskLink.$how'),
        if (link?['note'] case final note?) written('$note'),
      ].join('\n'),
      onOpen: onOpen(step),
    );
  }
}
