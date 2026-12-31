/// The ways to go on about an incident beside one another, and the work and the result of those that were
/// chosen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/legal_products.dart' show plainDecimal;
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show amountAsk, amountOf;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/compare.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import 'guard_words.dart';
import 'incident_screen.dart' show ChangeRow;

const _steps = ['waiting', 'approved', 'underway', 'done', 'measured'];

/// What was chosen: the step each is at, who does it, what can be done now, and what came of it.
class RemedyWork extends StatelessWidget {
  const RemedyWork(this.remedies, {super.key, required this.desk});

  final List<Json> remedies;
  final GuardDesk desk;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'work.$key', args);

  @override
  Widget build(BuildContext context) => RowsCard(
    title: _t(context, 'title'),
    rows: [for (final one in remedies) _work(context, one)],
  );

  Widget _work(BuildContext context, Json one) {
    // One that is light waits for nobody. One that was refused or dropped stands where it stopped.
    final steps = one['needs_approval'] == true ? _steps : _steps.sublist(2);
    final state = '${one['state']}';
    final isStopped = const {'refused', 'dropped'}.contains(state);
    final at = switch (state) {
      'refused' => 'waiting',
      'dropped' =>
        one['started_on'] != null || one['needs_approval'] != true ? 'underway' : 'waiting',
      _ => state,
    };
    final result = mapOrNull(one['result']);
    final hasNoMeasure = one['measure'] == null && one['done_on'] != null;
    final acts = _acts(context, one);

    return RowTile(
      title: sentence(context, one['name']) ?? '',
      chips: [
        if (isStopped) StateChip(sentence(context, one['state_said']) ?? '', signalOfRemedy(state)),
      ],
      children: [
        if (one['is_late'] == true)
          NoteBox(
            tone: Urgency.warning,
            lines: [
              say(context, 'remedies.lateSince', {
                'day': isolated(dayOf(context, one['due_on']) ?? ''),
              }),
            ],
          ),
        StageBar(
          steps: [for (final step in steps) _t(context, 'steps.$step')],
          at: steps.indexOf(at),
          isStopped: isStopped,
        ),
        if (one['because'] case final String because) ...[
          Text(_t(context, 'because'), style: Theme.of(context).textTheme.bodySmall),
          QuoteText(because),
        ],
        FactRow(
          _t(context, 'holder'),
          value: switch (mapOrNull(one['holder'])) {
            final holder? => named(holder['name']),
            null => say(context, 'incident.nobody'),
          },
        ),
        if (one['done_on'] == null && one['due_on'] != null && !isStopped)
          FactRow(_t(context, 'due'), value: dayOf(context, one['due_on'])),
        if (one['done_on'] case final on?) ...[
          FactRow(_t(context, 'doneAt'), value: dayOf(context, on)),
          if (one['done_note'] case final String note) QuoteText(note),
        ],
        if (hasNoMeasure)
          ProseText(_t(context, 'notMeasured'))
        else if (result == null && one['measure_on'] != null && !isStopped)
          FactRow(_t(context, 'measureOn'), value: dayOf(context, one['measure_on'])),
        SaidLines(one['waits_for'], isQuiet: true),
        if (result != null) _result(context, result, mapOrNull(one['measure'])),
        if (state == 'waiting')
          if (desk.toDecisions(context) case final open?)
            LinkLine(_t(context, 'toDecisions'), open)
          else
            ProseText(
              _t(context, 'decidedElsewhere'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
      ],
    );
  }

  List<PageAct> _acts(BuildContext context, Json one) {
    if (!desk.mayPrepare) return const [];
    final state = one['state'];
    Future<void> send(String how, [Json? body]) => desk.repository.onRemedy(one['id'], how, body);

    return [
      if (state == 'approved')
        pressAct(_t(context, 'start'), send: () => send('start'), done: _t(context, 'started')),
      if (state == 'underway')
        askAct(
          _t(context, 'done'),
          record: sentence(context, one['name']),
          asks: () async =>
              (_) => [
                FormAsk.day(
                  'on',
                  _t(context, 'doneOn'),
                  required: true,
                  from: DateTime.tryParse('${one['started_on']}'),
                  to: Formats.toBusiness(DateTime.now()),
                ),
                noteAsk('note', _t(context, 'doneNote')),
              ],
          send: (answers) => send('done', {'on': answers['on'], 'note': typedIn(answers['note'])}),
          done: _t(context, 'doneSaid'),
        ),
      if (const {'waiting', 'approved', 'underway'}.contains(state))
        askAct(
          _t(context, 'drop'),
          record: sentence(context, one['name']),
          danger: true,
          asks: () async =>
              (_) => [noteAsk('note', _t(context, 'dropNote'))],
          send: (answers) => send('drop', {'note': typedIn(answers['note'])}),
          done: _t(context, 'dropped'),
        ),
    ];
  }

  /// The figure before and after, and what else happened in the same days: not all of it is its doing.
  Widget _result(BuildContext context, Json result, Json? measure) {
    final beside = rowsOf(result['beside']);
    final theme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(_t(context, 'result'), style: theme.titleSmall),
            StateChip(
              sentence(context, result['outcome_said']) ?? '',
              signalOfOutcome(result['outcome']),
            ),
            if (measure != null) Text(figureName(context, measure), style: theme.bodySmall),
          ],
        ),
        ChangeRow(
          _t(context, 'change'),
          result['change'],
          inPoints: result['in_points'] == true,
          figures: [
            (_t(context, 'before'), result['before']),
            (_t(context, 'after'), result['after']),
          ],
          kind: measure?['kind'],
          current: 1,
        ),
        if (beside.isNotEmpty) ...[
          Text(_t(context, 'beside'), style: theme.titleSmall),
          ProseText(_t(context, 'besideNote'), style: theme.bodySmall),
          for (final one in beside) _beside(context, one),
        ],
      ],
    );
  }

  Widget _beside(BuildContext context, Json one) {
    final words =
        '${isolated(sentence(context, one['title']) ?? '')}, '
        '${isolated(dayOf(context, one['on']) ?? notKnown(context))}';
    final open = one['kind'] == 'incident' && one['incident_id'] != null
        ? desk.tap(context, '/strategy/incidents/${one['incident_id']}')
        : null;

    return open == null ? ProseText(words) : LinkLine(words, open);
  }
}

const _figures = ['revenue', 'operating_expenses', 'net_profit'];

/// The ways beside one another, with leaving it as it is among them: what each brings, takes and risks,
/// who does it, and what the figures would be under the assumptions named with it.
class WaysCompared extends StatelessWidget {
  const WaysCompared(this.incident, {super.key, required this.desk});

  final Json incident;
  final GuardDesk desk;

  String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
      say(context, 'ways.$key', args);

  static Json? _line(Json way, String figure) =>
      rowsOf(mapOf(way['simulated'])['lines'])
          .where((line) => line['figure'] == figure)
          .firstOrNull;

  static bool _moves(Json? line) => switch (Metric.from(line?['change'])) {
    final change when change.isAvailable =>
      (Decimal.tryParse('${change.raw}')?.isZero ?? true) == false,
    _ => false,
  };

  @override
  Widget build(BuildContext context) {
    final ways = rowsOf(incident['remedies']);
    if (ways.isEmpty) {
      return RowsCard(title: _t(context, 'title'), empty: _t(context, 'none'));
    }
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    // A figure no way has, or expenses no way moves, are no line of their own. Why there is none stands
    // once under the cards.
    final figures = [
      for (final figure in _figures)
        if (ways.any(
          (way) => figure == 'operating_expenses'
              ? _moves(_line(way, figure))
              : Metric.from(_line(way, figure)?['then']).isAvailable,
        ))
          figure,
    ];
    final spans = {
      for (final way in ways)
        if (listOf(mapOf(way['simulated'])['days']) case [final String from, final String to])
          _t(context, 'days', {
            'from': isolated(dayOf(context, from) ?? ''),
            'to': isolated(dayOf(context, to) ?? ''),
          }),
    };
    final withheld = [
      for (final way in ways)
        if (way['simulated_withheld'] == true) sentence(context, way['name']) ?? '',
    ];
    final reasons = notesOf(strings, [
      for (final way in ways)
        for (final figure in _figures)
          if (_line(way, figure) case final line?)
            (
              '${sentence(context, way['name'])}, ${_t(context, 'figures.$figure')}',
              Metric.from(line['then']),
            ),
    ]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        SectionCard(
          title: _t(context, 'title'),
          child: ProseText(_t(context, 'note'), style: small),
        ),
        CompareCards(items: [for (final way in ways) _way(context, way, figures)]),
        for (final line in [
          ...spans,
          if (withheld.isNotEmpty && figures.isEmpty)
            '${together(strings, withheld)}: ${_t(context, 'withheld')}',
          ...reasons,
          ?sentence(context, incident['remedies_order']),
          _t(context, 'costNote'),
        ])
          ProseText(line, style: small),
      ],
    );
  }

  Compared _way(BuildContext context, Json way, List<String> figures) {
    final isNothing = way['weight'] == 'nothing';
    final measure = mapOrNull(way['measure']);
    Widget words(String? text) => ProseText(text ?? notKnown(context));
    // Leaving it as it is takes no work, which is not that nobody knows how much.
    Widget ofWork(String text) => isNothing ? const Text('—') : words(text);
    final acts = [
      if (desk.mayPrepare && incident['state'] != 'closed') ...[
        if (way['state'] == 'offered') _choose(context, way, isNothing: isNothing),
        if (way['may_say_cost'] == true) ..._costs(context, way),
      ],
    ];

    return Compared(
      title: sentence(context, way['name']) ?? '',
      lines: [
        ComparedLine(_t(context, 'what'), value: words(sentence(context, way['what']))),
        ComparedLine(_t(context, 'expected'), value: words(sentence(context, way['expected']))),
        ComparedLine(_t(context, 'assumed'), value: words(_assumed(context, way))),
        for (final figure in figures)
          ComparedLine(_t(context, 'figures.$figure'), value: _figure(context, way, figure)),
        // Somebody's word where it was written down, and else that nobody knows it.
        ComparedLine(
          _t(context, 'cost'),
          value: switch (mapOrNull(way['cost'])) {
            final cost? => _cost(context, cost),
            null => ofWork(notKnown(context)),
          },
        ),
        ComparedLine(_t(context, 'effort'), value: ofWork(_t(context, 'levels.${way['effort']}'))),
        ComparedLine(
          _t(context, 'risk'),
          value: way['risk'] == null
              ? const Text('—')
              : words(_t(context, 'levels.${way['risk']}')),
        ),
        ComparedLine(
          _t(context, 'role'),
          value: ofWork(sentence(context, way['role_said']) ?? notKnown(context)),
        ),
        ComparedLine(
          _t(context, 'weight'),
          value: words(_t(context, way['needs_approval'] == true ? 'needsApproval' : 'noApproval')),
        ),
        ComparedLine(
          _t(context, 'measure'),
          value: words(
            measure == null
                ? _t(context, 'measureNone')
                : sayMany(context, 'ways.measureIn', measure['days'], {
                    'name': figureName(context, measure),
                  }),
          ),
        ),
        ComparedLine(
          _t(context, 'state'),
          value: StateChip(
            sentence(context, way['state_said']) ?? '',
            way['state'] == 'offered' ? Signal.none : signalOfRemedy(way['state']),
          ),
        ),
      ],
      note: acts.isEmpty ? null : ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
    );
  }

  /// The amount, whose word it is and from when, and what would be left of what the way brings.
  Widget _cost(BuildContext context, Json cost) {
    final small = Theme.of(context).textTheme.bodySmall;
    final strings = Strings.of(context);
    final left = Metric.from(cost['left']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: 4,
      children: [
        Wrap(
          spacing: 6,
          runSpacing: 4,
          crossAxisAlignment: WrapCrossAlignment.center,
          alignment: WrapAlignment.end,
          children: [
            MetricText(Metric.from(cost['metric'])),
            Text(sentence(context, cost['every_said']) ?? '', style: small),
            if (cost['is_old'] == true) StateChip(_t(context, 'cost.old'), Signal.warning),
          ],
        ),
        ProseText(sentence(context, cost['said']) ?? '', style: small),
        if (left.isAvailable)
          Wrap(
            spacing: 4,
            alignment: WrapAlignment.end,
            children: [
              Text(_t(context, 'cost.left'), style: small),
              MetricText(left, signed: true),
            ],
          )
        else
          for (final why in notesOf(strings, [(_t(context, 'cost'), left)]))
            ProseText(why, style: small),
      ],
    );
  }

  /// Writing down what it costs, as the word of whoever does it, and taking that back.
  List<PageAct> _costs(BuildContext context, Json way) {
    final strings = Strings.of(context);
    final cost = mapOrNull(way['cost']);
    final held = mapOf(cost?['metric']);
    final currencies = [
      held['currency'],
      for (final line in rowsOf(mapOf(way['simulated'])['lines'])) mapOf(line['then'])['currency'],
    ];
    List<(String, String, String?)> among(String key, List<String> codes) => [
      for (final code in codes) (code, _t(context, 'cost.$key.$code'), null),
    ];

    return [
      askAct(
        _t(context, cost == null ? 'cost.write' : 'cost.change'),
        title: _t(context, 'cost.formTitle', {'name': sentence(context, way['name']) ?? ''}),
        body: _t(context, 'cost.body'),
        action: _t(context, 'cost.keep'),
        held: {
          if (cost != null) ...{
            'amount': {'amount': plainDecimal(held['value']), 'currency': held['currency']},
            for (final key in const ['every', 'basis', 'from', 'on', 'holds_until']) key: cost[key],
          },
        },
        asks: () async =>
            (answers) => [
              amountAsk(
                strings,
                'amount',
                _t(context, 'cost.amount'),
                currency: '${currencies.nonNulls.firstOrNull ?? ''}',
                required: true,
              ),
              FormAsk.choice(
                'every',
                _t(context, 'cost.every'),
                among('everyOf', const ['once', 'month']),
                required: true,
              ),
              FormAsk.choice(
                'basis',
                _t(context, 'cost.basis'),
                among('basisOf', const ['quoted', 'assumed']),
                required: true,
              ),
              FormAsk.words(
                'from',
                _t(context, 'cost.from'),
                hint: _t(context, 'cost.fromHint'),
                required: true,
              ),
              FormAsk.day(
                'on',
                _t(context, 'cost.on'),
                required: true,
                to: Formats.toBusiness(DateTime.now()),
              ),
              FormAsk.day(
                'holds_until',
                _t(context, 'cost.until'),
                hint: _t(context, 'cost.untilHint'),
                from: DateTime.tryParse('${answers['on']}'),
              ),
            ],
        send: (answers) => desk.repository.sayCost(way['id'], {
          ...amountOf(answers, 'amount', 'currency'),
          for (final key in const ['every', 'basis', 'on']) key: answers[key],
          'from': typedIn(answers['from']),
          'holds_until': typedIn(answers['holds_until']),
        }),
        done: _t(context, 'cost.kept'),
      ),
      if (cost != null)
        askAct(
          _t(context, 'cost.back'),
          record: sentence(context, way['name']),
          body: _t(context, 'cost.backBody'),
          danger: true,
          asks: () async =>
              (_) => const <FormAsk>[],
          send: (_) => desk.repository.takeCostBack(way['id']),
          done: _t(context, 'cost.takenBack'),
        ),
    ];
  }

  String _assumed(BuildContext context, Json way) {
    final given = [
      for (final one in rowsOf(way['assumptions']))
        _t(context, 'assumedOne', {
          'name': sentence(context, one['name']) ?? '',
          'percent': signedShare(context, one['percent']),
        }),
    ];

    return given.isEmpty ? _t(context, 'assumedNone') : together(Strings.of(context), given);
  }

  Widget _figure(BuildContext context, Json way, String figure) {
    final small = Theme.of(context).textTheme.bodySmall;
    if (way['simulated_withheld'] == true) return ProseText(_t(context, 'withheld'), style: small);
    final line = _line(way, figure);
    if (line == null) return ProseText(_t(context, 'notSimulated'), style: small);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        MetricText(Metric.from(line['then'])),
        if (_moves(line))
          Wrap(
            spacing: 4,
            children: [
              Text(_t(context, 'figures.change'), style: small),
              // The mark of an estimate stands beside the figure above, and once is enough.
              MetricText(Metric.from({...mapOf(line['change']), 'state': 'ok'}), signed: true),
            ],
          ),
      ],
    );
  }

  PageAct _choose(BuildContext context, Json way, {required bool isNothing}) {
    Future<void> send(Json body) => desk.repository.onRemedy(way['id'], 'choose', body);
    final because = noteAsk('because', _t(context, 'because'));

    return isNothing
        ? askAct(
            _t(context, 'leave'),
            body: _t(context, 'leaveBody'),
            asks: () async =>
                (_) => [because],
            send: (answers) => send({'because': typedIn(answers['because'])}),
            done: _t(context, 'left'),
          )
        : askAct(
            _t(context, 'choose'),
            title: _t(context, 'chooseTitle', {'name': sentence(context, way['name']) ?? ''}),
            body: _t(context, way['needs_approval'] == true ? 'chooseMaterial' : 'chooseLight'),
            asks: () async {
              final people = await desk.repository.peopleFor(idOf(incident['id']));

              return (_) => [
                because,
                FormAsk.choice(
                  'holder_id',
                  _t(context, 'holder'),
                  peopleChoices(people),
                  hint: _t(context, 'holderHint'),
                ),
                FormAsk.day(
                  'due_on',
                  _t(context, 'due'),
                  hint: _t(context, 'dueHint'),
                  from: Formats.toBusiness(DateTime.now()),
                ),
              ];
            },
            send: (answers) => send({
              'because': typedIn(answers['because']),
              'holder_id': ?int.tryParse('${answers['holder_id']}'),
              'due_on': ?typedIn(answers['due_on']),
            }),
            done: _t(context, way['needs_approval'] == true ? 'sent' : 'chosen'),
          );
  }
}
