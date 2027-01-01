/// The parts of the page of one piece of work: the answer to its question, its steps and earlier attempts, what it
/// belongs with, what was said, and what was asked for in full.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show RowSides;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../ops/ops_words.dart' show clockName;
import '../parts/asking.dart';
import '../parts/faced_row.dart' show UsualLine, usualOf;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../parts/work.dart';
import '../studio/studio_parts.dart' show StepFields;
import 'work_words.dart';

/// The question a piece of work waits with, and its answer: field by field where it asked for fields, in words
/// where not. What was typed stays when the work changed meanwhile.
class AnswerHere extends StatefulWidget {
  const AnswerHere({super.key, required this.question, required this.fields, required this.send});

  final String? question;

  /// What its question asks for, or nothing where it is answered in words.
  final List<Json> fields;

  /// Null where the reader may not answer. Then only the question is shown.
  final Future<void> Function(Json said, {required bool byField})? send;

  @override
  State<AnswerHere> createState() => _AnswerHereState();
}

class _AnswerHereState extends State<AnswerHere> with Acts {
  final _answers = <String, dynamic>{};
  Map<String, String> _errors = const {};

  List<FormAsk> _asks(Strings strings) => widget.fields.isEmpty
      ? [noteAsk('answer', workSay(strings, 'waits.words'))]
      : fieldAsks(strings, widget.fields);

  Future<void> _send(Strings strings, List<FormAsk> asks) async {
    final byField = widget.fields.isNotEmpty;
    final errors = byField
        ? neededOf(strings, asks, _answers)
        : {if (isBlank(_answers['answer'])) 'answer': workSay(strings, 'waits.wordsMissing')};
    setState(() => _errors = errors);
    if (errors.isNotEmpty) return;

    final isDone = await act(
      () => doneOrReadAgain(
        context,
        () => widget.send!(
          byField
              ? fieldAnswers(widget.fields, _answers)
              : {'answer': '${_answers['answer']}'.trim()},
          byField: byField,
        ),
      ),
    );
    if (!isDone || !mounted) return;
    setState(_answers.clear);
    sayDone(context, workSay(strings, 'waits.sent'));
    await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asks = _asks(strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        if (widget.question case final question? when question.isNotEmpty)
          QuoteText(isolated(question)),
        if (widget.send != null) ...[
          StepFields(
            asks: asks,
            answers: _answers,
            errors: _errors,
            onChanged: (name, answer) => setState(() {
              _answers[name] = answer;
              _errors = {..._errors}..remove(name);
            }),
          ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          FilledButton(
            onPressed: busy ? null : () => _send(strings, asks),
            child: Text(workSay(strings, 'waits.send')),
          ),
        ] else
          for (final ask in asks)
            if (widget.fields.isNotEmpty) QuietLine(ask.label),
      ],
    );
  }
}

/// The steps of one attempt in their order: what was done, what goes on, what comes, and of what was left out or
/// went wrong, why. Each was written down when it happened. Nobody guesses how long one takes.
class RunSteps extends StatelessWidget {
  const RunSteps(this.steps, {super.key});

  final List<Json> steps;

  static const _gives = ['figures', 'tables', 'findings', 'sources', 'unknown'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'step.$key', args);

    String? gave(Json step) {
      final it = mapOf(step['gave']);
      final parts = [
        for (final what in _gives)
          if ((it[what] as num? ?? 0) > 0)
            strings.plural('workforce.work.step.gave.$what', (it[what] as num).toInt()),
      ];

      return parts.isEmpty ? null : '${t('gaveLead')}: ${formatsOf(context).list(parts)}';
    }

    // What most of the steps say is said once under them.
    final usual = usualOf<Object>([for (final step in steps) step['state']]);
    String? ended(Json step) =>
        step['ended_at'] == null ? null : momentOf(context, step['ended_at']);
    final usually = usualOf([for (final step in steps) ended(step)]);
    final hasUsual = usual != null && usual != 'waiting';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final step in steps)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              ProseText(
                inLanguage(strings, step['title'], step['title_ar']) ??
                    strings.or('workforce.work.step.kinds.${step['kind']}', ''),
                style: Theme.of(context).textTheme.titleSmall?.copyWith(
                  color: step['state'] == 'waiting'
                      ? Theme.of(context).textTheme.bodySmall?.color
                      : null,
                ),
              ),
              if (!hasUsual || step['state'] != usual || step['why'] != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StateMark(StateOf.step, step['state'], why: step['why']),
                ),
              if (gave(step) case final words?) QuietLine(words),
              if (step['is_closed_to_you'] == true) QuietLine(t('closed')),
              if (together(strings, [
                    if (ended(step) case final at?) ...[
                      if (at != usually) at,
                    ] else if (step['began_at'] != null)
                      t('began', {'when': momentOf(context, step['began_at'])}),
                    if ((step['tries'] as num? ?? 0) > 1)
                      strings.plural('workforce.work.step.tries', (step['tries'] as num).toInt()),
                    if (step['may_be_missing'] == true &&
                        const {'waiting', 'skipped'}.contains(step['state']))
                      t('optional'),
                  ])
                  case final words when words.isNotEmpty)
                QuietLine(words),
            ],
          ),
        if (hasUsual || usually != null)
          UsualLine([if (hasUsual) stateWord(strings, StateOf.step, usual), ?usually]),
      ],
    );
  }
}

/// The attempts before the last one: when each was, for which aim, how it ended and why.
class RunsBefore extends StatelessWidget {
  const RunsBefore(this.runs, {super.key});

  final List<Json> runs;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);

    return FewRows([
      for (final run in runs)
        RowTile(
          title: t('step.attempt', {'n': countOf(context, run['number'])}),
          chips: [StateMark(StateOf.run, run['outcome'] ?? run['state'], why: run['why'])],
          lines: [
            run['began_at'] == null
                ? t('runs.never')
                : t('step.began', {'when': momentOf(context, run['began_at'])}),
            '${t('runs.steps')}: ${run['steps_known'] == null ? countOf(context, run['steps_done']) : t('runs.of', {'done': countOf(context, run['steps_done']), 'known': countOf(context, run['steps_known'])})}',
            '${t('runs.aim')}: ${countOf(context, run['plan_version'])}',
          ],
        ),
    ], most: 5);
  }
}

/// The work around one piece of it: what it is a part of, its parts, what it waits for and what waits for it. A piece
/// that is two of these at once stands once, under what it is.
class AroundIt extends StatelessWidget {
  const AroundIt(this.order, {super.key, required this.tap});

  final Json order;
  final Tap tap;

  /// By how much each matters to whoever wonders why it stands where it does: what the pieces are to this one, and them.
  static List<(List<String>, List<Json>)> groupsOf(Json order) {
    final (rowOf, isTo) = (<int, Json>{}, <int, List<String>>{});
    for (final (name, rows) in [
      ('needs', rowsOf(order['needs'])),
      ('parent', [?mapOrNull(order['parent'])]),
      ('children', rowsOf(order['children'])),
      ('holds_up', rowsOf(order['holds_up'])),
    ]) {
      for (final row in rows) {
        rowOf.putIfAbsent(idOf(row['id']), () => row);
        (isTo[idOf(row['id'])] ??= []).add(name);
      }
    }
    final groups = <String, (List<String>, List<Json>)>{};
    for (final MapEntry(:key, :value) in isTo.entries) {
      (groups[value.join('_')] ??= (value, [])).$2.add(rowOf[key]!);
    }

    return [...groups.values];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (names, rows) in groupsOf(order))
          RowsCard(
            title: strings.or(
              'workforce.phone.work.around.${names.join('_')}',
              [for (final name in names) workSay(strings, 'around.$name')]
                  .join(strings.isArabic ? '، ' : ', '),
            ),
            most: 6,
            rows: [
              for (final one in rows) RowSides(18, child: OrderRow(lineOf(strings, one), tap: tap)),
            ],
          ),
      ],
    );
  }
}

/// What was asked, answered and handed on, in the words of whoever said it, the latest last.
class SaidOfIt extends StatelessWidget {
  const SaidOfIt(this.said, {super.key});

  final List<Json> said;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return FewRows([
      for (final one in said)
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              QuietLine(
                together(strings, [
                  strings.or('workforce.work.said.${one['kind']}', workSay(strings, 'said.other')),
                  if (Somebody.from(one['by']) case final who?) isolated(who.name(strings)),
                  momentOf(context, one['at']),
                ]),
              ),
              if (one['said'] case final String words when words.isNotEmpty)
                ProseText(isolated(words)),
              if (one['open'] case final String open when open.isNotEmpty)
                ProseText('${workSay(strings, 'said.open')}: ${isolated(open)}'),
            ],
          ),
        ),
    ], most: 8);
  }
}

/// What was asked, whole: the aim as it stands now, who asked and who answers for it, and the aims it had before.
class AimOfIt extends StatelessWidget {
  const AimOfIt(this.order, {super.key});

  final Json order;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'aim.$key', args);
    String? day(Object? on) => on == null ? null : dayOf(context, on);
    String? own(Object? words) => words is String && words.isNotEmpty ? isolated(words) : null;
    String? said(String of, Object? key) => strings.or('workforce.work.$of.$key', '');
    final input = mapOf(order['input']);
    final period = mapOf(input['period']);
    final (from, to) = (day(period['from']), day(period['to']));
    String? person(String key) => switch (Somebody.from(order[key])) {
      final who? => isolated(who.name(strings)),
      null => null,
    };
    final facts = <(String, String?)>[
      ('purpose', own(order['purpose'])),
      ('question', own(input['question'])),
      ('instructions', own(input['instructions'])),
      ('detail', own(order['detail'])),
      ('result', own(mapOf(order['expects'])['result'])),
      (
        'period',
        from != null && to != null
            ? t('from', {'from': from, 'to': to})
            : from != null
            ? t('since', {'from': from})
            : to != null
            ? t('upTo', {'to': to})
            : null,
      ),
      (
        'due',
        order['due'] == null
            ? null
            : t('dueZone', {
                'day': dayOf(context, order['due']),
                'clock': clockName(strings, order['due_clock']),
              }),
      ),
      ('asked_by', person('asked_by')),
      if (mapOf(order['on_behalf_of'])['id'] != mapOf(order['asked_by'])['id'])
        ('on_behalf_of', person('on_behalf_of')),
      ('responsible', person('responsible')),
      ('reviewer', person('reviewer')),
      (
        'department',
        own(
          inLanguage(
            strings,
            mapOf(order['department'])['name'],
            mapOf(order['department'])['name_ar'],
          ),
        ),
      ),
      ('kind', said('kind', order['kind'])),
      ('priority', said('priority', order['priority'])),
      ('risk', said('risk', order['risk'])),
      ('expected_outcome', own(order['expected_outcome'])),
      ('look_on', day(order['look_on'])),
      ('given', order['at'] == null ? null : momentOf(context, order['at'])),
    ];
    final former = [
      for (final one in rowsOf(order['aims']).reversed)
        if (one['number'] != order['plan_version']) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (key, value) in facts)
          if (value != null && value.isNotEmpty) FactRow(t(key), value: value),
        if (former.isNotEmpty)
          Folded(
            title: strings.plural('workforce.work.order.stoodHere', former.length),
            bare: true,
            children: [
              for (final one in former)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: 3,
                    children: [
                      QuietLine(
                        t('number', {
                          'n': countOf(context, one['number']),
                          'when': momentOf(context, one['at']),
                        }),
                      ),
                      ProseText(isolated('${one['purpose'] ?? ''}')),
                      if (own(one['why']) case final why?) QuietLine('${t('why')}: $why'),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );
  }
}
