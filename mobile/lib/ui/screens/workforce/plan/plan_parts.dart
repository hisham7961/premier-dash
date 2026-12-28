/// A plan of the Chief of Staff, part by part: what was understood and where each of it is from, who does what and
/// what waits for whom, who is missing and who could do it instead, what it may cost, and what it will not do.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/said.dart' show SaidLines;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap, isBlank;
import 'plan_words.dart';
import '../parts/ways_out.dart';

/// Settles something of a plan: what `known` takes with it. It throws where it is refused.
typedef Settle = Future<void> Function(Json more);

/// A plan before it begins, whole.
class PlanShown extends StatelessWidget {
  const PlanShown(this.plan, {super.key, required this.tap, this.title, this.settle, this.correct});

  final Json plan;
  final Tap tap;
  final String? title;

  /// Null where the reader may not settle what is missing here.
  final Settle? settle;

  /// Says that something was understood wrongly.
  final PageAct? correct;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => chiefSay(strings, key);
    final understood = mapOf(plan['understood']);
    final steps = rowsOf(plan['steps']);
    final people = {
      for (final step in steps)
        if (mapOf(step['who'])['id'] case final Object id) id,
    }.length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (listOf(plan['problems']).isNotEmpty)
          SectionCard(
            title: t('plan.cannot'),
            child: SaidLines(plan['problems'], isInTheWay: true),
          ),
        if (understood['purpose'] != null || listOf(understood['outside']).isNotEmpty)
          SectionCard(
            title: t('understood.title'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 10,
              children: [
                _Understood(plan),
                if (correct case final act?) ActBar(first: act, firm: false),
              ],
            ),
          ),
        if (steps.isNotEmpty) ...[
          PlanSteps(
            plan,
            title: title ?? t('plan.title'),
            note: together(strings, [
              strings.plural('workforce.chief.plan.parts', steps.length),
              if (people > 0) strings.plural('workforce.chief.plan.people', people),
            ]),
            tap: tap,
          ),
          _Missing(plan, settle: settle, tap: tap),
          SectionCard(title: t('terms.title'), child: _Terms(plan)),
        ],
      ],
    );
  }
}

/// What was taken out of a request: what it is about, each part with where that is known from, and what was asked
/// for and does not happen.
class _Understood extends StatelessWidget {
  const _Understood(this.plan);

  final Json plan;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        chiefSay(strings, 'understood.$key', args);
    final it = mapOf(plan['understood']);
    final period = mapOrNull(it['period']);
    String between(Json days) =>
        t('between', {'from': dayOf(context, days['from']), 'to': dayOf(context, days['to'])});
    final span = period == null
        ? null
        : period['range'] != null
        ? strings.or('range.${period['range']}', '')
        : between(period);
    final days = mapOrNull(it['days']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        for (final (label, value, from) in <(String, String?, List<String?>)>[
          (t('purpose'), saidOf(strings, it['purpose']), const []),
          for (final one in rowsOf(it['inputs']))
            (
              strings.or('workforce.chief.understood.takes.${one['key']}', '${one['key']}'),
              switch (saidOf(strings, one)) {
                final words? => isolated(words),
                null => null,
              },
              [saidOf(strings, one['from'])],
            ),
          (
            t('period'),
            span,
            [
              if (period?['range'] != null && days != null) between(days),
              saidOf(strings, it['period_from']),
            ],
          ),
          if (it['purpose'] != null) ...[
            (t('decides'), saidOf(strings, it['decides']), const []),
            (
              t('by'),
              saidOf(strings, plan['made_by']),
              [
                if (it['model'] != null)
                  chiefSay(strings, 'ask.byModel', {'model': isolated('${it['model']}')}),
              ],
            ),
          ],
        ])
          if (value != null && value.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                FactRow(label, value: value),
                // Where each of it is known from stands beside it.
                for (final words in from.nonNulls)
                  if (words.isNotEmpty) QuietLine(words),
              ],
            ),
        if (listOf(it['outside']).isNotEmpty)
          SaidLines(it['outside'], title: t('outside'), isInTheWay: true),
      ],
    );
  }
}

/// The parts of a plan in the order they begin in, each with who does it and what it waits for.
class PlanSteps extends StatelessWidget {
  const PlanSteps(
    this.plan, {
    super.key,
    required this.title,
    this.note,
    required this.tap,
    this.result,
  });

  final Json plan;
  final String title;
  final String? note;
  final Tap tap;

  /// The way to the joined result, where there is one that is open to this reader.
  final String? result;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'plan.$key', args);
    final steps = rowsOf(plan['steps']);
    if (steps.isEmpty) return SectionCard(title: title, child: ProseText(t('noSteps')));
    final rounds = roundsOf(steps);
    final numbers = {
      for (final (at, step) in rounds.expand((round) => round).indexed) step['key']: at + 1,
    };
    final chief = Somebody.from(plan['chief']);
    final decides = saidOf(strings, mapOf(plan['understood'])['decides']);
    Widget heading(String words) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 2),
      child: Semantics(
        header: true,
        child: Text(words, style: Theme.of(context).textTheme.titleSmall),
      ),
    );

    return RowsCard(
      title: title,
      note: note,
      rows: [
        for (final (at, round) in rounds.indexed)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              heading(t(at == 0 ? 'now' : 'then')),
              for (final step in round)
                _Step(step, number: numbers[step['key']]!, steps: steps, tap: tap),
            ],
          ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            heading(t('last')),
            RowTile(
              title: t('joined'),
              lines: [
                chief == null
                    ? t('joinedByNobody')
                    : t('joinedBy', {'name': isolated(chief.name(strings))}),
                decides,
              ],
            ),
            if (tap(result) case final open?) LinkLine(t('result'), open),
          ],
        ),
      ],
    );
  }
}

/// One part of a plan and, once that is under way, where it stands by its piece of work.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.number, required this.steps, required this.tap});

  final Json step;
  final int number;
  final List<Json> steps;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'plan.$key', args);
    final became = mapOf(step['became']);
    final isOut = became['left_out'] != null;
    final names = waitsFor(strings, step, steps);
    final who = Somebody.from(step['who']);
    final reviewer = Somebody.from(step['reviewer']);
    final tries = (became['attempts'] as num? ?? 0).toInt();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        RowTile(
          title: '${countOf(context, number)}. ${partTitle(strings, step)}',
          quiet: isOut,
          onTap: tap(became['to'] as String?),
          chips: [
            if (standsAt(step) case (final of, final state, final why))
              StateMark(of, state, why: why),
            if (const {'moderate', 'sensitive'}.contains(step['risk']))
              StateChip(t('risk.${step['risk']}'), Signal.warning),
          ],
          children: [
            if (who != null)
              WhoLine(step['who'], size: 28)
            else if (!isOut) ...[
              ProseText(
                t('nobody', {
                  'role': isolated(
                    inLanguage(
                          strings,
                          mapOf(step['role'])['name'],
                          mapOf(step['role'])['name_ar'],
                        ) ??
                        '',
                  ),
                }),
              ),
              if (step['may_be_missing'] == true) QuietLine(t('mayMiss')),
            ],
            for (final words in [
              if (names.isNotEmpty) t('after', {'names': formatsOf(context).list(names)}),
              if (reviewer != null) t('reviewer', {'name': isolated(reviewer.name(strings))}),
              if (became['kept_from'] != null) t('kept'),
              if (became['ended_at'] != null)
                t('ended', {'when': momentOf(context, became['ended_at'])})
              else if (became['began_at'] != null)
                t('began', {'when': momentOf(context, became['began_at'])}),
              if (tries > 1) strings.plural('workforce.chief.plan.tries', tries),
            ])
              QuietLine(words),
          ],
        ),
        if (tap(mapOf(became['result'])['to'] as String?) case final open?)
          Padding(
            padding: const EdgeInsetsDirectional.symmetric(horizontal: 16),
            child: LinkLine(t('result'), open),
          ),
      ],
    );
  }
}

/// The parts of a plan nobody has: which role, why, whether the plan can begin without it, and who could do it
/// instead. Nothing is given to anybody until somebody presses.
class _Missing extends StatelessWidget {
  const _Missing(this.plan, {required this.settle, required this.tap});

  /// As many are offered by name. Everybody else is found by changing the plan.
  static const _most = 3;

  final Json plan;
  final Settle? settle;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'missing.$key', args);
    final missing = rowsOf(plan['missing']);
    final steps = {for (final one in rowsOf(plan['steps'])) one['key']: one};
    final settle = this.settle;
    PageAct settles(String label, Json more) => PageAct.taking(label, (_) => settle!(more));

    return SectionCard(
      title: t('title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 18,
        children: [
          if (missing.isEmpty) QuietLine(t('none')),
          for (final one in missing)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                ProseText(
                  partTitle(strings, steps[one['step']]),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
                if (inLanguage(strings, mapOf(one['role'])['name'], mapOf(one['role'])['name_ar'])
                    case final role?)
                  QuietLine(isolated(role)),
                if (saidOf(strings, one['why']) case final why?) ProseText(why),
                if (rowsOf(one['ways']).isNotEmpty) WaysOut(one['ways'], tap: tap),
                QuietLine(t(one['needed'] == true ? 'needed' : 'goesOn')),
                if (rowsOf(one['instead']).isEmpty) QuietLine(t('nobody')),
                if (settle != null)
                  () {
                    final [first, ...others] = [
                      for (final who in rowsOf(one['instead']).take(_most))
                        settles(
                          t('give', {
                            'name': isolated(
                              inLanguage(strings, who['name'], who['name_ar']) ?? '',
                            ),
                          }),
                          {
                            'who': {'${one['step']}': who['id']},
                          },
                        ),
                      settles(t('without'), {
                        'without': [one['step']],
                      }),
                    ];

                    return ActBar(first: first, others: others, firm: false);
                  }(),
                if (rowsOf(one['instead']).isEmpty)
                  if (tap('/workforce/employees') case final open?) LinkLine(t('hire'), open),
              ],
            ),
          if (settle != null &&
              missing.where((one) => rowsOf(one['instead']).isNotEmpty).length > 1)
            ActBar(first: settles(t('all'), const {'take_instead': true}), firm: false),
        ],
      ),
    );
  }
}

/// What a plan may cost, what bounds it, and what it will not do. A cost that is not known is said to be that, and
/// is never nought.
class _Terms extends StatelessWidget {
  const _Terms(this.plan);

  final Json plan;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'terms.$key', args);
    final limits = mapOrNull(plan['limits']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        FactRow(
          t('cost'),
          value: saidOf(strings, plan['cost']) ?? strings('strategy.parts.notKnown'),
        ),
        if (limits != null) ...[
          FactRow(
            t('limits'),
            value: t('most', {
              for (final name in const ['steps', 'at_once', 'attempts'])
                name: countOf(context, limits[name]),
            }),
          ),
          QuietLine(
            strings.plural(
              'workforce.chief.terms.minutes',
              ((limits['seconds'] as num? ?? 0) / 60).round(),
            ),
          ),
        ],
        if (listOf(plan['will_not']).isNotEmpty) SaidLines(plan['will_not'], title: t('willNot')),
      ],
    );
  }
}

/// The one thing that has to be known before there can be a plan, and its answer. The next question comes with the
/// next plan.
class QuestionHere extends StatefulWidget {
  const QuestionHere(this.question, {super.key, required this.send});

  final Json question;

  /// Takes what the answer adds to what is known. Null where the reader may not answer.
  final Settle? send;

  @override
  State<QuestionHere> createState() => _QuestionHereState();
}

class _QuestionHereState extends State<QuestionHere> with Acts {
  Object? _answer;
  String? _error;

  Future<void> _send(Strings strings) async {
    final answer = _answer;
    setState(() => _error = isBlank(answer) ? chiefSay(strings, 'question.missing') : null);
    if (_error == null) await act(() => widget.send!(answerTo(widget.question, answer!)));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SectionCard(
      title: chiefSay(strings, 'question.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (widget.send == null)
            ProseText(saidOf(strings, widget.question) ?? '')
          else ...[
            questionAsk(strings, widget.question).field(
              _answer,
              (answer) => setState(() {
                _answer = answer;
                _error = null;
              }),
              error: _error,
            ),
            if (refusals.isNotEmpty) RefusalNote(refusals),
            FilledButton(
              onPressed: busy ? null : () => _send(strings),
              child: Text(chiefSay(strings, 'question.send')),
            ),
          ],
        ],
      ),
    );
  }
}
