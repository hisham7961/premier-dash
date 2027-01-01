/// What leads the page of one risk: what it costs over the days it has, and what waits for somebody, gripping into it.
/// After them how grave and how likely it is, as one place on a small grid.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords, gripped;
import 'case_acts.dart' show caseKind, caseName;
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'fine_pieces.dart';
import 'form_asks.dart' show Choice, today;
import 'legal_rates.dart' show percentOf;
import 'paper_pieces.dart';
import 'risk_acts.dart';
import 'risk_evidence.dart';
import 'risk_form.dart';
import 'risk_words.dart';
import 'tax_pieces.dart' show AmountLine, settled;
import 'work_pieces.dart';

/// What one risk waits for, in the order it is asked for.
enum RiskWait { fine, answer, close, confirm, work, evidence, amount, somebody }

/// One risk as its page reads it: what its reader may do about it, and what comes next.
class OneRisk {
  OneRisk(this.desk, this.risk, this.people);

  final Desk desk;
  final Json risk;

  /// Who can be given work about it.
  final List<Json> people;

  late final Json fine = mapOf(risk['fine']);
  late final bool isClosed = risk['is_closed'] == true;
  late final bool mayWork = desk.mayOblige && !isClosed;
  late final bool sees = risk['exposure_withheld'] == false;
  late final List<Json> tasks = rowsOf(risk['corrective_actions']);

  /// An amount somebody imposed or agreed is not replaced by one worked out here.
  late final bool mayEstimate =
      mayWork && sees && !const {'actual', 'confirmed'}.contains(mapOf(risk['penalty'])['basis']);

  /// Once there is a decision, the next one is recorded beside it.
  late final bool mayFine = mapOf(fine['may'])['record'] == true && decisionsOn(fine).isEmpty;

  /// Confirming it needs something on file, and is not offered for what the assistant proposed: a person records that
  /// themselves.
  late final String? confirmsAs =
      mayWork && risk['is_proposal'] != true && rowsOf(risk['evidence']).isNotEmpty
      ? listOf(risk['may_promote_to']).firstOrNull as String?
      : null;

  /// What is held up comes first, then what comes too late for the law, then the nearest day.
  late final Json? firstTask = () {
    int rank(Json task) => task['state'] == 'blocked'
        ? 0
        : task['target_misses_the_deadline'] == true
        ? 1
        : 2;
    final live =
        [
          for (final task in tasks)
            if (task['is_live'] == true) task,
        ]..sort((a, b) {
          final order = rank(a).compareTo(rank(b));
          if (order != 0) return order;

          return '${a['target_on'] ?? '9999'}'.compareTo('${b['target_on'] ?? '9999'}');
        });

    return live.firstOrNull;
  }();

  late final RiskWait? waits = () {
    final steps = closingSteps(desk, risk);
    if (mapOf(mapOf(fine['waiting'])['request'])['may_decide'] == true && !desk.auth.fromOutside) {
      return RiskWait.fine;
    }
    if (steps.answer) return RiskWait.answer;
    if (steps.close) return RiskWait.close;
    if (confirmsAs != null) return RiskWait.confirm;
    if (!isClosed && firstTask != null) return RiskWait.work;
    if (mayWork && rowsOf(risk['evidence']).isEmpty) return RiskWait.evidence;
    if (mayEstimate && penaltyOf(risk) == null) return RiskWait.amount;
    if (mayWork && tasks.isEmpty) return RiskWait.somebody;

    return null;
  }();

  /// The cases a fine may have been decided in, each by its title and by where it stands.
  List<Choice> heardIn(Strings strings) => [
    for (final one in rowsOf(risk['cases']))
      (
        '${one['id']}',
        caseName(strings, one),
        '${caseKind(strings, one)}: ${strings('legal.risk.caseStage.${one['stage']}')}',
      ),
  ];

  // ─── The acts that stand in more than one place ───

  RecordAct estimates(Strings strings) => RecordAct.asking(
    strings('legal.risk.estimate.title'),
    () => EstimateSheet(desk: desk, risk: risk, currency: desk.filters.currency ?? ''),
  );

  RecordAct gives(Strings strings) => RecordAct.asking(
    strings('legal.risk.work.add'),
    () => giveTaskSheet(strings, desk, risk, people),
  );

  /// What can be done about one task: to say how it goes, and to give it to somebody else.
  List<RecordAct?> onTask(Strings strings, Json task) => [
    if (mayWork && task['is_live'] == true)
      RecordAct.asking(
        strings('legal.risk.work.change'),
        () => moveTaskSheet(strings, desk, risk, task),
      ),
    handOn(strings, desk.auth, task['hand_on'], title: task['title'] as String?),
  ];
}

/// By when a task is done and who does it.
String taskWords(Strings strings, String Function(Object? day) dayOf, Json task) =>
    together(strings, [
      task['target_on'] == null
          ? strings('legal.risk.work.noDate')
          : strings('legal.risk.work.byDate', {'date': dayOf(task['target_on'])}),
      task['responsible'] == null ? strings('legal.risk.nobodyHasIt') : named(task['responsible']),
    ]);

/// How far a task is, where that is not the usual: begun, or held up.
NewsMark? taskNews(Strings strings, Json task) {
  final state = strings('legal.risk.actionState.${task['state']}');
  if (task['state'] == 'open') return null;

  return NewsMark(
    task['state'] == 'in_progress' && task['percent'] != null
        ? strings('legal.risk.work.soFar', {'state': state, 'percent': percentOf(task['percent'])})
        : state,
    news: task['state'] == 'blocked' ? News.watch : News.calm,
  );
}

class RiskLead extends StatelessWidget {
  const RiskLead(this.one, {super.key});

  final OneRisk one;

  Json get _risk => one.risk;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: gripped(
      context,
      above: (grip) => _cost(context, grip),
      below: one.isClosed
          ? (grip) => _over(context, grip)
          : one.waits == null
          ? null
          : (grip) => _waiting(context, grip),
    ),
  );

  String _day(BuildContext context, Object? on) => isolated(formatsOf(context).date('$on'));

  // ─── What it costs, and by when it is answered ───

  Widget _cost(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final penalty = mapOf(_risk['penalty']);
        final amount = penaltyOf(_risk);
        final small = context.type.bodySmall;
        final why = !one.sees
            ? strings('legal.risk.moneyWithheld')
            : amount == null
            ? strings(
                penalty['unavailable_reason'] == 'no_rate_rule_in_force'
                    ? 'legal.risk.noRuleStatesIt'
                    : 'legal.risk.nobodyRecordedIt',
              )
            : amount.basisText(strings.isArabic, strings.or, strings('metric.estimate'));
        final hasIt = [
          strings('legal.risk.remediation.${_risk['remediation_state']}'),
          _risk['responsible'] == null
              ? strings('legal.risk.nobodyHasIt')
              : named(_risk['responsible']),
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            RecordName(
              titleOf(strings, _risk) ?? strings('legal.risk.titleWithheld'),
              beneath: named(one.desk.entityName(strings)),
              about: [
                strings(
                  _risk['is_proposal'] == true
                      ? 'legal.risk.proposed'
                      : 'legal.risk.determination.${_risk['determination']}',
                ),
                // A place keeps its capital; without one the line begins in the middle.
                _risk['jurisdiction'] == null
                    ? amidLine(whereAndWhen(strings, _risk))
                    : whereAndWhen(strings, _risk),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  amount != null && penalty['is_imposed'] == true
                      ? strings('legal.risk.penaltyThat', {
                          'basis': strings('legal.risk.penaltyBasis.${penalty['basis']}'),
                        })
                      : strings('legal.risk.penalty'),
                  style: context.type.bodyMedium?.copyWith(color: context.shades.text),
                ),
                if (amount != null)
                  // A range is long: set large already, it grows no further than its two lines.
                  MediaQuery.withClampedTextScaling(
                    maxScaleFactor: 1.15,
                    child: Figure(amount, size: amount.isRange ? FigureSize.high : FigureSize.lead),
                  )
                else
                  LeadWord(strings(one.sees ? 'legal.risk.noAmount' : 'legal.risk.withheld')),
                SmallWords([why]),
                if (one.fine['left'] != null)
                  AmountLine(
                    together(strings, [
                      strings('legal.risk.fine.left'),
                      if (mapOf(one.fine['standing'])['due_on'] case final due?)
                        strings('legal.risk.fine.by', {'on': _day(context, due)}),
                    ]),
                    Metric.from(one.fine['left']),
                  ),
              ],
            ),
            _days(context),
            AboveGrip(
              grip,
              child: Text(
                '${strings('legal.risk.handling')}: ${together(strings, hasIt)}',
                style: small,
              ),
            ),
          ],
        );
      },
    ),
  );

  /// From the day it was found to the day the law gives, or on to the last day somebody means to answer it by. That the
  /// day has gone is the word of the server; the lane only shows where it lies.
  Widget _days(BuildContext context) {
    final strings = Strings.of(context);
    final by = _risk['statutory_deadline'];
    final isLate = _risk['is_overdue'] == true;
    final words = Text.rich(
      TextSpan(
        children: [
          TextSpan(text: '${strings('legal.risk.deadline')}: '),
          TextSpan(text: by == null ? strings('legal.risk.noDeadline') : _day(context, by)),
          if (isLate)
            TextSpan(
              text: '${strings.isArabic ? '، ' : ', '}${strings('legal.risk.passed')}',
              style: TextStyle(color: context.hues.coral.ink),
            ),
        ],
      ),
      style: context.type.titleSmall,
    );
    final found = _risk['detected_on'];
    if (by is! String || found is! String) return words;

    final (from, day) = (DateTime.parse(found), DateTime.parse(by));
    final now = DateTime.parse(today());
    final happened = [
      for (final one in rowsOf(_risk['cases']))
        if (one['decision_on'] case final String on) DateTime.parse(on),
      for (final one in decisionsOn(one.fine))
        if (one['decided_on'] case final String on) DateTime.parse(on),
    ];
    final awaited = [
      for (final task in one.tasks)
        if (task['is_live'] == true)
          if (task['target_on'] case final String on) DateTime.parse(on),
    ];
    final last = [
      day,
      ...happened,
      ...awaited,
      if (isLate && !one.isClosed) now,
    ].reduce((a, b) => a.isAfter(b) ? a : b);
    if (!from.isBefore(last)) return words;
    bool isOn(DateTime one) => !one.isBefore(from) && !one.isAfter(last);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        words,
        InHue(
          (hues) => isLate && !last.isAfter(day) ? hues.coral : hues.sky,
          child: LifeLine(
            from: from,
            to: last,
            starts: _day(context, found),
            ends: _day(context, _iso(last)),
            happened: happened.where(isOn).toList(),
            awaited: awaited.where(isOn).toList(),
            late: isLate && last.isAfter(day) ? day : null,
            on: !isLate && !one.isClosed && now.isAfter(from) && now.isBefore(last) ? now : null,
          ),
        ),
      ],
    );
  }

  static String _iso(DateTime day) => day.toIso8601String().substring(0, 10);

  // ─── What waits ───

  Widget _waiting(BuildContext context, Cuts? grip) => Tile(
    rank: one.desk.mayOblige || one.waits != RiskWait.work ? Rank.signal : Rank.usual,
    block: one.desk.mayOblige || one.waits != RiskWait.work ? null : (hues) => hues.coral,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final desk = one.desk;
        final standing = one.confirmsAs;
        final (title, told, acts) = switch (one.waits!) {
          RiskWait.fine => (
            strings('legal.risk.fine.title'),
            <Widget>[FineDecision(mapOf(one.fine['waiting']), desk: desk)],
            const <RecordAct?>[],
          ),
          RiskWait.answer => (
            strings('legal.risk.closingWords.title'),
            closingTold(context, one),
            [
              RecordAct.asking(
                strings('legal.risk.closingWords.agree'),
                () => answerClosingSheet(strings, desk, _risk, agree: true),
                primary: true,
              ),
              RecordAct.asking(
                strings('legal.risk.closingWords.refuse'),
                () => answerClosingSheet(strings, desk, _risk, agree: false),
              ),
            ],
          ),
          RiskWait.close => (
            strings('legal.risk.closingWords.title'),
            closingTold(context, one),
            [
              RecordAct(strings('legal.risk.closingWords.close'), () async {
                await risksOf(desk)
                    .close(idOf(_risk['id']), idOf(mapOf(_risk['closure'])['approval_id']));

                return true;
              }, primary: true),
            ],
          ),
          RiskWait.confirm => (
            strings('legal.risk.determination.${_risk['determination']}'),
            [_says(context, strings('legal.risk.determinationNote.${_risk['determination']}'))],
            [
              RecordAct.asking(
                strings('legal.risk.confirm.$standing'),
                () => confirmRiskSheet(strings, desk, _risk, standing!),
                primary: true,
              ),
            ],
          ),
          RiskWait.work => (
            strings('legal.risk.work.title'),
            taskTold(context, one.firstTask!, isAlone: true),
            _firstLeads(one.onTask(strings, one.firstTask!)),
          ),
          RiskWait.evidence => (
            strings('legal.risk.evidence.title'),
            [_says(context, strings('legal.risk.evidence.none'))],
            [RiskEvidence(desk: desk, risk: _risk).adds(context).leading],
          ),
          RiskWait.amount => (
            strings('legal.tower.needsYou'),
            [_says(context, strings('legal.risk.nobodyRecordedIt'))],
            [one.estimates(strings).leading],
          ),
          RiskWait.somebody => (
            strings('legal.risk.work.title'),
            [_says(context, strings('legal.risk.work.none'))],
            [one.gives(strings).leading],
          ),
        };

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(title)),
            ...told,
            if (acts.nonNulls.isNotEmpty) ActRow(acts, done: (answer) => _done(context, answer)),
          ],
        );
      },
    ),
  );

  /// Work that was handed on answers with what is to be said; everything else with the risk as it stands then.
  Future<void> _done(BuildContext context, Object answer) =>
      one.waits == RiskWait.work ? workDone(context, answer) : settled(context, answer);

  static List<RecordAct?> _firstLeads(List<RecordAct?> acts) => [
    for (final (at, act) in acts.nonNulls.indexed) at == 0 ? act.leading : act,
  ];

  static Widget _says(BuildContext context, String words) =>
      ProseText(words, style: context.type.bodyMedium?.copyWith(color: context.shades.text));

  /// It is over: how, and what was written about it.
  Widget _over(BuildContext context, Cuts? grip) => Tile(
    grip: grip,
    block: (hues) => hues.teal,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(
            grip,
            child: Headline(
              Strings.of(context)('legal.risk.remediation.${_risk['remediation_state']}'),
            ),
          ),
          ...closingTold(context, one),
        ],
      ),
    ),
  );
}

/// One task in full: what it is, by when and by whom, and what stands in its way.
List<Widget> taskTold(BuildContext context, Json task, {bool isAlone = false}) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return [
    EntryRow(
      name: written('${task['title'] ?? strings('legal.risk.withheld')}'),
      about: [
        taskWords(strings, (day) => isolated(formats.date('$day')), task),
        if (task['is_live'] == true && task['target_misses_the_deadline'] == true)
          strings('legal.risk.work.afterTheLaw'),
        for (final words in [task['detail'], task['blocked_reason']])
          if (words != null) written('$words'),
        if (isAlone && task['is_live'] == true) ?noDeadlineOf(strings, task),
      ].join('\n'),
      state: taskNews(strings, task),
    ),
  ];
}

/// Where its closing stands, what was written about it, and what is still missing.
List<Widget> closingTold(BuildContext context, OneRisk one) {
  final strings = Strings.of(context);
  final closure = mapOf(one.risk['closure']);
  final missing = one.isClosed ? const <String>[] : stillMissing(strings, one.risk);
  String word(String key, [Json? args]) => strings('legal.risk.closingWords.$key', args);

  return [
    ProseText(
      closingSentence(strings, one.risk),
      style: context.type.bodyMedium?.copyWith(color: context.shades.text),
    ),
    if (closure['note'] case final note?) QuoteText('$note'),
    if (closure['decision_note'] case final answer?)
      ProseText(
        word('answered', {'note': named(answer)}),
        style: context.type.bodyMedium?.copyWith(color: context.shades.text),
      ),
    SmallWords([
      if (closure['note'] == null && closure['note_withheld'] == true) word('noteWithheld'),
      if (closure['moved'] case final moved?) word('moved.$moved'),
      if (closure['you_asked'] == true && closure['state'] == 'waiting') word('yours'),
      if (closure['you_lowered_it'] == true && one.desk.mayOblige) word('youLowered'),
      if (missing.isNotEmpty) word('missing', {'documents': formatsOf(context).list(missing)}),
    ]),
    if (listOf(one.risk['required_closure_documents']) case final needed when needed.isNotEmpty)
      Fact(
        strings('legal.risk.form.neededToClose'),
        formatsOf(context)
            .list([for (final kind in needed) strings('legal.risk.evidenceKind.$kind')]),
      ),
  ];
}

/// What is wrong, and how grave and how likely that is: the one place it has on the grid of the register, whose rows and
/// columns stand in the same order.
class RiskPlace extends StatelessWidget {
  const RiskPlace(this.one, {super.key});

  final OneRisk one;

  static const _down = ['critical', 'high', 'medium', 'low'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final risk = one.risk;
    final isMasked = risk['masked'] == true;
    final said = isMasked
        ? strings('legal.risk.partiesWithheld')
        : inLanguage(strings, risk['description'], risk['description_ar']);
    final sure = num.tryParse('${risk['confidence']}');

    return Tile(
      title: strings('legal.risk.facts'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (said != null)
              ProseText(
                said,
                style: isMasked
                    ? context.type.bodySmall
                    : context.type.bodyMedium?.copyWith(color: context.shades.text),
              ),
            Row(
              spacing: Space.four,
              children: [
                ExcludeSemantics(child: _grid(context)),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      for (final (key, value) in [
                        ('severity', risk['severity']),
                        ('likelihood', risk['likelihood']),
                      ])
                        if (value != null)
                          _Said(
                            strings('legal.risk.${key}Label'),
                            strings('legal.risk.$key.$value'),
                          ),
                      if (sure != null)
                        _Said(
                          strings('legal.risk.confidenceLabel'),
                          percentOf('${(sure * 100).round()}'),
                        ),
                    ],
                  ),
                ),
              ],
            ),
            SmallWords([strings('legal.risk.independentJudgements')]),
            if (one.mayWork)
              ActRow([
                RecordAct.asking(
                  strings('legal.risk.correct'),
                  () => RiskForm(context, one.desk, people: one.people).toCorrect(risk),
                ),
              ], done: (answer) => settled(context, answer)),
          ],
        ),
      ),
    );
  }

  Widget _grid(BuildContext context) {
    final hues = context.hues;
    final lit = switch (one.risk['severity']) {
      'critical' => hues.coral.hue,
      'high' => hues.amber.hue,
      _ => hues.sky.hue,
    };

    return Column(
      spacing: Space.one,
      children: [
        for (final severity in _down)
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.one,
            children: [
              for (final likelihood in likelihoods)
                SizedBox.square(
                  dimension: 26,
                  child: DecoratedBox(
                    decoration: bead(
                      context,
                      one.risk['severity'] == severity && one.risk['likelihood'] == likelihood
                          ? lit
                          : context.shades.text3.withValues(alpha: 0.14),
                      corner: Corner.mark,
                    ),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}

/// A word over what it is about.
class _Said extends StatelessWidget {
  const _Said(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(label, style: context.type.bodySmall),
        Text(value, style: context.type.titleMedium),
      ],
    ),
  );
}
