/// A plan of the Chief of Staff, part by part: what was understood and where each of it is from, who does what and
/// what waits for whom, who is missing and who could do it instead, what it may cost, and what it will not do.
library;

import 'dart:convert';

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/said.dart' show SaidLines;
import '../../strategy/parts/words.dart' show countOf;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap, isBlank;
import 'plan_words.dart';

/// Settles something of a plan: what `known` takes with it. It throws where it is refused.
typedef Settle = Future<void> Function(Json more);

/// A plan before it begins, whole.
class PlanShown extends StatelessWidget {
  const PlanShown(
    this.plan, {
    super.key,
    required this.tap,
    this.title,
    this.settle,
    this.isReadAbove = false,
    this.lead,
  });

  final Json plan;
  final Tap tap;
  final String? title;

  /// Null where the reader may not settle what is missing here.
  final Settle? settle;

  /// The page says above it what was understood ([Understood]) and what holds the plan up ([PlanWaits]).
  final bool isReadAbove;

  /// What stands first and grips into the parts: how a version of a plan ended.
  final Widget Function(Cuts? grip)? lead;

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

    final hasUnderstood = understood['purpose'] != null || listOf(understood['outside']).isNotEmpty;
    // A question comes before what keeps the plan from beginning, which is then told here.
    final isHeldTold =
        isReadAbove && mapOrNull(plan['question']) == null && heldParts(plan).isNotEmpty;
    final missing = [
      for (final one in rowsOf(plan['missing']))
        if (!isHeldTold || one['needed'] != true) one,
    ];
    final cost = saidOf(strings, plan['cost']);

    final isGripping =
        lead != null &&
        steps.isNotEmpty &&
        listOf(plan['problems']).isEmpty &&
        Gripping.isFor(context);
    Widget parts(Cuts? grip) => PlanSteps(
      plan,
      grip: grip,
      title: title ?? t('plan.title'),
      note: together(strings, [
        strings.plural('workforce.chief.plan.parts', steps.length),
        if (people > 0) strings.plural('workforce.chief.plan.people', people),
      ]),
      foot: rowsOf(plan['missing']).isEmpty ? t('missing.none') : null,
      isGapTold: rowsOf(plan['missing']).isNotEmpty,
      tap: tap,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!isGripping) ?lead?.call(null),
        if (listOf(plan['problems']).isNotEmpty && !isHeldTold)
          Tile(title: t('plan.cannot'), child: SaidLines(problemsOf(plan), isInTheWay: true)),
        if (steps.isNotEmpty)
          if (lead case final first? when isGripping)
            Gripping(above: first, below: parts)
          else
            parts(null),
        if (steps.isNotEmpty && missing.isNotEmpty)
          Tile(
            title: t('missing.title'),
            child: _Missing(plan, missing, settle: settle, tap: tap),
          ),
        if ((hasUnderstood && !isReadAbove) || steps.isNotEmpty)
          RowPanel(
            children: [
              if (hasUnderstood && !isReadAbove)
                FoldRow(
                  name: t('understood.title'),
                  about: saidOf(strings, understood['purpose']),
                  isAboutKept: false,
                  beneath: notDone(strings, plan),
                  within: (_) => Understood(plan),
                ),
              if (steps.isNotEmpty)
                FoldRow(
                  name: t('terms.title'),
                  about: cost ?? strings('strategy.parts.notKnown'),
                  isAboutKept: false,
                  within: (_) => _Terms(plan),
                ),
            ],
          ),
      ],
    );
  }
}

/// What was asked for and does not happen. It is never put under a fold: who keeps the request has to know it.
Widget? notDone(Strings strings, Json plan) => switch (mapOf(plan['understood'])['outside']) {
  final List<Object?> outside when outside.isNotEmpty => SaidLines(
    outside,
    title: chiefSay(strings, 'understood.outside'),
    isInTheWay: true,
  ),
  _ => null,
};

/// What was taken out of a request: what it is about, and each part with where that is known from. Beside it stands
/// [notDone].
class Understood extends StatelessWidget {
  const Understood(this.plan, {super.key});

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
            _Read(label, value, [
              for (final words in from.nonNulls)
                if (words.isNotEmpty) words,
            ]),
      ],
    );
  }
}

/// One thing that was understood: its name, and what it is with where that is known from under it.
class _Read extends StatelessWidget {
  const _Read(this.name, this.value, this.from);

  final String name;
  final String value;
  final List<String> from;

  @override
  Widget build(BuildContext context) {
    final label = Text(name, style: _quiet(context));
    final said = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        NameText(value, style: context.type.titleSmall),
        if (from.isNotEmpty)
          Text(together(Strings.of(context), amidLines(from)), style: _quiet(context)),
      ],
    );

    return MergeSemantics(
      child: MediaQuery.textScalerOf(context).scale(1) > 1.2
          ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [label, said])
          : Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                Expanded(flex: 2, child: label),
                Expanded(flex: 5, child: said),
              ],
            ),
    );
  }
}

/// What was understood in one line: what is wanted, what was taken out of the words, over which days.
String? understoodInShort(Strings strings, Json plan) {
  final it = mapOf(plan['understood']);
  final period = mapOf(it['period'])['range'];
  final said = [
    ?saidOf(strings, it['purpose']),
    for (final one in rowsOf(it['inputs']))
      if (one['key'] != 'subject') ?saidOf(strings, one),
    if (period != null) strings.or('range.$period', ''),
  ].where((words) => words.isNotEmpty);

  return said.isEmpty ? null : together(strings, amidLines(said));
}

/// Why a plan cannot begin, in the shape every sentence of the server has.
List<Json> problemsOf(Json plan) => [
  for (final one in rowsOf(plan['problems']))
    {'text': one['text'] ?? one['en'], 'text_ar': one['text_ar'] ?? one['ar']},
];

/// The parts a plan cannot begin without and nobody does.
List<Json> heldParts(Json plan) => plan['can_begin'] == true
    ? const []
    : [
        for (final one in rowsOf(plan['missing']))
          if (one['needed'] == true) one,
      ];

/// What holds a plan up, on lime: why it cannot begin, and each part it needs with who could do it.
class PlanWaits extends StatelessWidget {
  const PlanWaits(this.plan, {super.key, required this.settle, required this.tap, this.grip});

  final Json plan;
  final Settle settle;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final title = Headline(chiefSay(Strings.of(context), 'plan.cannot'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            SaidLines(problemsOf(plan)),
            _Missing(plan, heldParts(plan), settle: settle, tap: tap, isReasonTold: true),
          ],
        );
      },
    ),
  );
}

/// The parts of a plan on one thread, in the order they begin in: the face of whoever does each, where it stands, and
/// what it waits for. The thread is whole past what is done and dotted before what is still to come.
class PlanSteps extends StatelessWidget {
  const PlanSteps(
    this.plan, {
    super.key,
    required this.title,
    this.note,
    this.foot,
    required this.tap,
    this.result,
    this.grip,
    this.isGapTold = false,
  });

  /// What nobody does is told of in a piece of its own on this page, with what follows from it.
  final bool isGapTold;

  final Json plan;
  final String title;
  final String? note;

  /// What holds of all of them, under them.
  final String? foot;
  final Tap tap;

  /// The way to the joined result, where there is one that is open to this reader.
  final String? result;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(builder: _parts),
  );

  Widget _parts(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'plan.$key', args);
    final steps = rowsOf(plan['steps']);
    final rounds = roundsOf(steps);
    final chief = Somebody.from(plan['chief']);
    final head = Headline(title, about: note);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (grip case final cut?) BesideGrip(cut, child: head) else head,
        const SizedBox(height: Space.four),
        if (steps.isEmpty) ProseText(t('noSteps')),
        for (final (at, round) in rounds.indexed)
          for (final (n, step) in round.indexed)
            _Step(
              step,
              over: n > 0 ? null : t(at == 0 ? 'now' : 'then'),
              steps: steps,
              isGapTold: isGapTold,
              tap: tap,
            ),
        if (steps.isNotEmpty)
          _Bead(
            face: chief == null ? null : WhoFace(chief, size: _Bead.size, isMarked: false),
            over: t('last'),
            onTap: tap(chief?.to),
            children: [
              Text(t('joined'), style: context.type.titleSmall),
              for (final words in [
                chief == null
                    ? t('joinedByNobody')
                    : t('joinedBy', {'name': isolated(chief.name(strings))}),
                ?saidOf(strings, mapOf(plan['understood'])['decides']),
              ])
                Text(words, style: _quiet(context)),
              if (tap(result) case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(t('result'), onPressed: open),
                ),
            ],
          ),
        if (foot case final words?)
          Padding(
            padding: const EdgeInsets.only(top: Space.four),
            child: ProseText(words, style: _quiet(context)),
          ),
      ],
    );
  }
}

TextStyle? _quiet(BuildContext context) =>
    context.type.bodySmall?.copyWith(color: context.shades.text2);

/// One place on the thread: a face, or a hatched ground where nobody stands, and what is said beside it.
class _Bead extends StatelessWidget {
  const _Bead({
    required this.face,
    this.over,
    this.thread,
    this.isFaint = false,
    this.onTap,
    required this.children,
  });

  static const double size = 40;

  final Widget? face;

  /// When this and those after it begin.
  final String? over;

  /// Whether the way from here on was gone already; null at the end of it.
  final bool? thread;
  final bool isFaint;
  final VoidCallback? onTap;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final nobody = Hatched(
      radius: BorderRadius.circular(_Bead.size * 0.26),
      color: context.shades.text3,
      child: const SizedBox.square(dimension: _Bead.size),
    );

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.small),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              children: [
                ExcludeSemantics(
                  child: Opacity(opacity: isFaint ? 0.45 : 1, child: face ?? nobody),
                ),
                if (thread case final isGone?)
                  Expanded(
                    child: CustomPaint(
                      size: const Size(_Bead.size, 0),
                      painter: _Thread(
                        isGone ? context.hues.teal.hue : context.shades.text3,
                        isWhole: isGone,
                      ),
                    ),
                  ),
              ],
            ),
            Expanded(
              child: Padding(
                padding: EdgeInsets.only(bottom: thread == null ? 0 : Space.five),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 3,
                  children: [
                    if (over case final words?)
                      Semantics(
                        header: true,
                        child: Text(
                          words,
                          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                        ),
                      ),
                    ...children,
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Thread extends CustomPainter {
  const _Thread(this.color, {required this.isWhole});

  final Color color;
  final bool isWhole;

  @override
  void paint(Canvas canvas, Size size) {
    final x = size.width / 2;
    if (isWhole) {
      canvas.drawLine(
        Offset(x, 4),
        Offset(x, size.height - 4),
        Paint()
          ..color = color
          ..strokeWidth = 2,
      );

      return;
    }
    for (var y = 6.0; y < size.height - 3; y += 6) {
      canvas.drawCircle(Offset(x, y), 1, Paint()..color = color);
    }
  }

  @override
  bool shouldRepaint(_Thread old) => old.color != color || old.isWhole != isWhole;
}

/// One part of a plan and, once that is under way, where it stands by its piece of work.
class _Step extends StatelessWidget {
  const _Step(
    this.step, {
    this.over,
    required this.steps,
    required this.isGapTold,
    required this.tap,
  });

  final bool isGapTold;

  final Json step;
  final String? over;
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
    final role = inLanguage(strings, mapOf(step['role'])['name'], mapOf(step['role'])['name_ar']);

    return _Bead(
      face: who == null ? null : WhoFace(who, size: _Bead.size, isMarked: false),
      over: over,
      thread: became['stage'] == 'completed',
      isFaint: isOut,
      onTap: tap(became['to'] as String?),
      children: [
        NameText(
          partTitle(strings, step),
          style: context.type.titleSmall?.copyWith(color: isOut ? context.shades.text2 : null),
        ),
        if (standsAt(step) case (final of, final state, final why)) StateMark(of, state, why: why),
        if (const {'moderate', 'sensitive'}.contains(step['risk']))
          StateChip(t('risk.${step['risk']}'), Signal.warning),
        for (final words in [
          if (who != null)
            together(strings, [
              isolated(who.name(strings)),
              ?inLanguage(strings, mapOf(step['who'])['title'], mapOf(step['who'])['title_ar']),
            ])
          else if (!isOut) ...[
            t('nobody', {'role': isolated(role ?? '')}),
            if (step['may_be_missing'] == true && !isGapTold) t('mayMiss'),
          ],
          if (names.isNotEmpty) t('after', {'names': formatsOf(context).list(names)}),
          if (reviewer != null) t('reviewer', {'name': isolated(reviewer.name(strings))}),
          if (became['kept_from'] != null) t('kept'),
          if (became['ended_at'] != null)
            t('ended', {'when': momentOf(context, became['ended_at'])})
          else if (became['began_at'] != null)
            t('began', {'when': momentOf(context, became['began_at'])}),
          if (tries > 1) strings.plural('workforce.chief.plan.tries', tries),
        ])
          Text(words, style: _quiet(context)),
        if (tap(mapOf(became['result'])['to'] as String?) case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(t('result'), onPressed: open),
          ),
      ],
    );
  }
}

/// The parts of a plan nobody has: which role, why, whether the plan can begin without it, and who could do it
/// instead. Nothing is given to anybody until somebody presses.
class _Missing extends StatelessWidget {
  const _Missing(
    this.plan,
    this.missing, {
    required this.settle,
    required this.tap,
    this.isReasonTold = false,
  });

  /// As many are offered by name. Everybody else is found by changing the plan.
  static const _most = 3;

  final Json plan;

  /// Those of its missing parts that are told of here.
  final List<Json> missing;

  /// That the plan cannot begin without them is said above.
  final bool isReasonTold;
  final Settle? settle;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'missing.$key', args);
    final steps = {for (final one in rowsOf(plan['steps'])) one['key']: one};
    final settle = this.settle;
    PageAct settles(String label, Json more) => PageAct.taking(label, (_) => settle!(more));

    // Parts that are missing for the same reason, with the same to follow, stand together under it: it is said once.
    final groups = <String, List<Json>>{};
    for (final one in missing) {
      final same = jsonEncode([
        one['why'],
        one['needed'],
        one['ways'],
        rowsOf(one['instead']).isEmpty,
      ]);
      groups.putIfAbsent(same, () => []).add(one);
    }
    final canGive = [
      for (final one in missing)
        if (rowsOf(one['instead']).isNotEmpty) one,
    ];

    /// Who could do it, and going on without it.
    Widget answers(Json one) {
      final [first, ...others] = [
        for (final who in rowsOf(one['instead']).take(_most))
          settles(
            t('give', {'name': isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '')}),
            {
              'who': {'${one['step']}': who['id']},
            },
          ),
        settles(t('without'), {
          'without': [one['step']],
        }),
      ];

      return ActBar(first: first, others: others, firm: isReasonTold);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.five,
      children: [
        for (final group in groups.values)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ProseText(
                [
                  ?saidOf(strings, group.first['why']),
                  if (!isReasonTold) t(group.first['needed'] == true ? 'needed' : 'goesOn'),
                  if (rowsOf(group.first['instead']).isEmpty) t('nobody'),
                ].join(' '),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
              if (rowsOf(group.first['ways']).isNotEmpty) WaysOut(group.first['ways'], tap: tap),
              for (final one in group)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    EntryRow(
                      name: partTitle(strings, steps[one['step']]),
                      about: switch (inLanguage(
                        strings,
                        mapOf(one['role'])['name'],
                        mapOf(one['role'])['name_ar'],
                      )) {
                        final role? => isolated(role),
                        null => null,
                      },
                    ),
                    if (settle != null) answers(one),
                  ],
                ),
            ],
          ),
        if (settle != null && canGive.length > 1)
          ActBar(first: settles(t('all'), const {'take_instead': true}), firm: false),
        if (canGive.length < missing.length)
          if (tap('/workforce/employees') case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(t('hire'), onPressed: open),
            ),
      ],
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
  const QuestionHere(this.question, {super.key, required this.send, this.grip});

  final Json question;

  /// Takes what the answer adds to what is known. Null where the reader may not answer.
  final Settle? send;
  final Cuts? grip;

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

  /// On lime where the answer is this reader's.
  @override
  Widget build(BuildContext context) => Tile(
    rank: widget.send == null ? Rank.usual : Rank.signal,
    grip: widget.grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(chiefSay(strings, 'question.title'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (widget.grip case final cut?) BesideGrip(cut, child: title) else title,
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
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  chiefSay(strings, 'question.send'),
                  kind: ActKind.main,
                  isUnderWay: busy,
                  onPressed: busy ? null : () => _send(strings),
                ),
              ),
            ],
          ],
        );
      },
    ),
  );
}
