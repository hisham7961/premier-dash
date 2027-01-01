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
import '../../../kit/kit.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show amountAsk, amountOf;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import 'guard_words.dart';
import 'incident_screen.dart' show ChangeRow;

const _steps = ['waiting', 'approved', 'underway', 'done', 'measured'];

/// What was chosen: the step each is at, who does it, what can be done now, and what came of it.
class RemedyWork extends StatelessWidget {
  const RemedyWork(
    this.remedies, {
    super.key,
    required this.desk,
    this.told,
    this.isActedAbove = true,
  });

  final List<Json> remedies;

  /// The one that is told above already, with who does it, by when and its next step: here it says the rest.
  final Object? told;

  /// Whether what can be done about that one stands above with it, or here since something else comes first there.
  final bool isActedAbove;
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
    final isTold = told != null && one['id'] == told;
    final acts = isTold && isActedAbove ? const <PageAct>[] : workActs(context, desk, one);

    return RowTile(
      title: sentence(context, one['name']) ?? '',
      chips: [
        if (isStopped) StateChip(sentence(context, one['state_said']) ?? '', signalOfRemedy(state)),
      ],
      children: [
        if (one['is_late'] == true && !isTold)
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
        if (!isTold)
          FactRow(
            _t(context, 'holder'),
            value: switch (mapOrNull(one['holder'])) {
              final holder? => named(holder['name']),
              null => say(context, 'incident.nobody'),
            },
          ),
        if (one['done_on'] == null && one['due_on'] != null && !isStopped && !isTold)
          FactRow(_t(context, 'due'), value: dayOf(context, one['due_on'])),
        if (one['done_on'] case final on?) ...[
          FactRow(_t(context, 'doneAt'), value: dayOf(context, on)),
          if (one['done_note'] case final String note) QuoteText(note),
        ],
        if (hasNoMeasure)
          ProseText(_t(context, 'notMeasured'))
        else if (result == null && one['measure_on'] != null && !isStopped && !isTold)
          FactRow(_t(context, 'measureOn'), value: dayOf(context, one['measure_on'])),
        SaidLines(one['waits_for'], isQuiet: true),
        if (result != null) _result(context, result, mapOrNull(one['measure'])),
        if (state == 'waiting' && !isTold)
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

/// What can be done now about a way that was chosen, its next step first.
List<PageAct> workActs(BuildContext context, GuardDesk desk, Json one) {
  if (!desk.mayPrepare) return const [];
  String t(String key) => say(context, 'work.$key');
  final state = one['state'];
  Future<void> send(String how, [Json? body]) => desk.repository.onRemedy(one['id'], how, body);

  return [
    if (state == 'approved') pressAct(t('start'), send: () => send('start'), done: t('started')),
    if (state == 'underway')
      askAct(
        t('done'),
        record: sentence(context, one['name']),
        asks: () async =>
            (_) => [
              FormAsk.day(
                'on',
                t('doneOn'),
                required: true,
                from: DateTime.tryParse('${one['started_on']}'),
                to: Formats.toBusiness(DateTime.now()),
              ),
              noteAsk('note', t('doneNote')),
            ],
        send: (answers) => send('done', {'on': answers['on'], 'note': typedIn(answers['note'])}),
        done: t('doneSaid'),
      ),
    if (const {'waiting', 'approved', 'underway'}.contains(state))
      askAct(
        t('drop'),
        record: sentence(context, one['name']),
        danger: true,
        asks: () async =>
            (_) => [noteAsk('note', t('dropNote'))],
        send: (answers) => send('drop', {'note': typedIn(answers['note'])}),
        done: t('dropped'),
      ),
  ];
}

/// Choosing a way of the incident [id], or leaving it as it is with a reason.
PageAct chooseAct(BuildContext context, GuardDesk desk, int id, Json way) {
  String t(String key, [Map<String, Object?>? args]) => say(context, 'ways.$key', args);
  Future<void> send(Json body) => desk.repository.onRemedy(way['id'], 'choose', body);
  final because = noteAsk('because', t('because'));

  return way['weight'] == 'nothing'
      ? askAct(
          t('leave'),
          body: t('leaveBody'),
          asks: () async =>
              (_) => [because],
          send: (answers) => send({'because': typedIn(answers['because'])}),
          done: t('left'),
        )
      : askAct(
          t('choose'),
          title: t('chooseTitle', {'name': sentence(context, way['name']) ?? ''}),
          body: t(way['needs_approval'] == true ? 'chooseMaterial' : 'chooseLight'),
          asks: () async {
            final people = await desk.repository.peopleFor(id);

            return (_) => [
              because,
              FormAsk.choice(
                'holder_id',
                t('holder'),
                peopleChoices(people),
                hint: t('holderHint'),
              ),
              FormAsk.day(
                'due_on',
                t('due'),
                hint: t('dueHint'),
                from: Formats.toBusiness(DateTime.now()),
              ),
            ];
          },
          send: (answers) => send({
            'because': typedIn(answers['because']),
            'holder_id': ?int.tryParse('${answers['holder_id']}'),
            'due_on': ?typedIn(answers['due_on']),
          }),
          done: t(way['needs_approval'] == true ? 'sent' : 'chosen'),
        );
}

const _figures = ['revenue', 'operating_expenses', 'net_profit'];

/// The ways, with leaving it as it is among them: under its name what each is, at its end what it would bring, all in the same
/// figure so that they can be held against each other; opened, what it takes and risks, who does it, and what the figures
/// would be under the assumptions named with it.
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

  /// The mark of an estimate stands beside the figure it belongs to, or once over all of them.
  static Metric _change(Json line) => Metric.from({...mapOf(line['change']), 'state': 'ok'});

  @override
  Widget build(BuildContext context) {
    final ways = rowsOf(incident['remedies']);
    if (ways.isEmpty) {
      return RowPanel(title: _t(context, 'title'), about: _t(context, 'none'), children: const []);
    }
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    // A figure no way has, or expenses no way moves, are no line of their own. Why there is none stands once under them.
    final figures = [
      for (final figure in _figures)
        if (ways.any(
          (way) => figure == 'operating_expenses'
              ? _moves(_line(way, figure))
              : Metric.from(_line(way, figure)?['then']).isAvailable,
        ))
          figure,
    ];
    // What they are held against each other by: what is left, or what is sold where nobody knows what is left.
    final by = ['net_profit', 'revenue']
        .where(
          (figure) => figures.contains(figure) && ways.any((way) => _moves(_line(way, figure))),
        )
        .firstOrNull;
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
    // Several ways lack a figure for the same reason: the reason once, with the figures it is true of.
    final reasons = <String, Set<String>>{};
    for (final way in ways) {
      for (final figure in _figures) {
        if (_line(way, figure) case final line?) {
          final name = _t(context, 'figures.$figure');
          for (final note in notesOf(strings, [(name, Metric.from(line['then']))])) {
            (reasons[note] ??= {}).add(sentence(context, way['name']) ?? '');
          }
        }
      }
    }

    return RowPanel(
      title: _t(context, 'title'),
      about: [
        _t(context, 'note'),
        if (by != null) _t(context, by == 'net_profit' ? 'byProfit' : 'byRevenue'),
      ].join('\n'),
      foot: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final line in [
            ?sentence(context, incident['remedies_order']),
            _t(context, 'costNote'),
            ...spans,
            if (withheld.isNotEmpty && figures.isEmpty)
              '${together(strings, withheld)}: ${_t(context, 'withheld')}',
          ])
            ProseText(line, style: small),
          if (reasons.isNotEmpty)
            StateLine([
              Caution(
                title: _t(context, 'cost.basis'),
                news: News.calm,
                points: [
                  for (final MapEntry(key: note, value: of) in reasons.entries)
                    of.length == ways.length ? note : '${together(strings, of.toList())}: $note',
                ],
              ),
            ]),
        ],
      ),
      children: [for (final way in ways) _way(context, way, figures, by)],
    );
  }

  Widget _way(BuildContext context, Json way, List<String> figures, String? by) {
    final isNothing = way['weight'] == 'nothing';
    final measure = mapOrNull(way['measure']);
    // Leaving it as it is takes no work, which is not that nobody knows how much.
    String ofWork(String text) => isNothing ? '—' : text;
    final acts = [
      if (desk.mayPrepare && incident['state'] != 'closed') ...[
        if (way['state'] == 'offered') chooseAct(context, desk, idOf(incident['id']), way),
        if (way['may_say_cost'] == true) ..._costs(context, way),
      ],
    ];
    // Leaving it as it is brings nothing of its own: what may come by itself is said inside, with what it assumes.
    final line = by == null || isNothing ? null : _line(way, by);

    return FoldRow(
      name: sentence(context, way['name']) ?? '',
      about: sentence(context, way['what']),
      state: way['state'] == 'offered'
          ? null
          : NewsMark(sentence(context, way['state_said']) ?? ''),
      figure: line != null && _moves(line) ? MetricText(_change(line), signed: true) : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            (_t(context, 'expected'), sentence(context, way['expected']) ?? notKnown(context)),
            (_t(context, 'assumed'), _assumed(context, way)),
          ]),
          for (final figure in figures)
            FigureRow(
              start: Text(_t(context, 'figures.$figure'), style: context.type.bodySmall),
              end: _figure(context, way, figure),
            ),
          FigureRow(
            start: Text(_t(context, 'cost'), style: context.type.bodySmall),
            // Somebody's word where it was written down, and else that nobody knows it.
            end: switch (mapOrNull(way['cost'])) {
              final cost? => _cost(context, cost),
              null => Text(ofWork(notKnown(context))),
            },
          ),
          Pairs([
            (_t(context, 'effort'), ofWork(_t(context, 'levels.${way['effort']}'))),
            (_t(context, 'risk'), way['risk'] == null ? '—' : _t(context, 'levels.${way['risk']}')),
            (_t(context, 'role'), ofWork(sentence(context, way['role_said']) ?? notKnown(context))),
            (
              _t(context, 'weight'),
              _t(context, way['needs_approval'] == true ? 'needsApproval' : 'noApproval'),
            ),
            (
              _t(context, 'measure'),
              measure == null
                  ? _t(context, 'measureNone')
                  : sayMany(context, 'ways.measureIn', measure['days'], {
                      'name': figureName(context, measure),
                    }),
            ),
            (_t(context, 'state'), sentence(context, way['state_said']) ?? ''),
          ]),
          if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        ],
      ),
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
}
