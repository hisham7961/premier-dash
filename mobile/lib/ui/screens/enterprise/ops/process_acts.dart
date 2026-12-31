/// What a person proposes on how work runs, and what they think is behind something. Whoever proposes is never who
/// approves.
library;

import '../../../../data/enterprise/agreed_work_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../ui/widgets/primitives.dart';
import '../../legal/act_sheet.dart' show AskFold, FormAsk;
import '../../legal/choosing.dart' show severalAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart';
import '../../strategy/parts/asked_acts.dart';
import '../ties/money_parts.dart' show titleIn;
import 'agreed_work.dart';

String workSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.ops.$key', args);

/// What something is called, where the server tells its name in both languages.
String saidIn(Strings strings, Object? said) => titleIn(strings, {'title': said});

class ProcessActs {
  const ProcessActs(this.strings, this.desk, this.told);

  final Strings strings;
  final AgreedWorkRepository desk;

  /// What the page was answered: its measures, its people and its currency.
  final Json told;

  String _t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();
  static Json _only(Json answers, List<String> keys) => {
    for (final key in keys)
      if (_typed(answers, key).isNotEmpty) key: _typed(answers, key),
  };
  String get _currency => '${told['currency'] ?? 'KWD'}';
  FormAsk get _why => noteAsk('why', _t('why'), hint: _t('whyHint'));

  PageAct _ask(
    String key, {
    required Object? about,
    String? label,
    Json? process,
    String? record,
    Json held = const {},
    List<AskFold> folds = const [],
    List<FormAsk> Function(Json answers) of = _nothing,
    required Future<void> Function(Json answers) send,
  }) => askAct(
    label ?? _t('$key.act'),
    title: _t('$key.title', {
      if (process != null) 'process': isolated(saidIn(strings, process['name'])),
    }),
    record: record,
    follows: _t('$key.means'),
    folds: folds,
    action: _t('$key.act'),
    about: about,
    held: held,
    asks: () async => of,
    send: send,
    done: _t('kept'),
  );

  static List<FormAsk> _nothing(Json answers) => const [];

  List<Choice> stepsOf(Json process) => [
    for (final step in rowsOf(process['steps'])) ('${step['key']}', titleIn(strings, step), null),
  ];

  /// How a process is meant to go and how long it may take.
  PageAct agree(Json process) {
    final steps = stepsOf(process);
    final isTold = process['is_told'] == true;
    String named(Object? key) => key == whole
        ? _t('agree.whole')
        : steps.where((one) => one.$1 == key).map((one) => one.$2).firstOrNull ?? '$key';
    String way(Json row) => row['from'] == whole
        ? named(whole)
        : '${_t('agree.from')} ${isolated(named(row['from']))} ${_t('agree.to')} ${isolated(named(row['to']))}';
    FormAsk step(String key, String label, [List<Choice>? of]) =>
        FormAsk.choice(key, _t('agree.$label'), of ?? steps, required: true);

    return _ask(
      'agree',
      about: process['key'],
      label: process['stands'] == null ? null : _t('agree.change'),
      process: process,
      held: asAnswers(process, steps),
      folds: [
        (name: _t('agree.fold.way'), asks: const {'name', 'steps', 'starts', 'ends'}),
        (
          name: _t(isTold ? 'agree.fold.onTheWay' : 'lines.waiting_or_work'),
          asks: const {'exits', 'optional', 'repeats', 'loose', 'fails', 'is'},
        ),
        (name: _t('agree.fold.who'), asks: const {'teams', 'fixed'}),
      ],
      of: (_) => _howLongFirst(isTold, [
        if (isTold) ...[
          FormAsk.words('name', _t('agree.name'), hint: _t('agree.nameHint')),
          rowsAsk(
            'steps',
            _t('agree.steps'),
            hint: _t('agree.stepsHint'),
            add: _t('agree.addStep'),
            of: (_) => [step('step', 'step')],
            said: (row) => named(row['step']),
            required: true,
          ),
        ],
        for (final key in [
          if (isTold) ...['starts', 'ends'],
          for (final one in listsOf(process))
            if (one != 'starts') one,
        ])
          severalAsk(
            key,
            _t('agree.$key'),
            steps,
            hint: _t('agree.${key}Hint'),
            required: const ['starts', 'ends'].contains(key),
          ),
        rowsAsk(
          'agreed',
          _t('agree.times'),
          hint: _t('agree.timesHint'),
          add: _t('agree.addTime'),
          start: const {'in': 'hours'},
          of: (row) => [
            step('from', 'from', [(whole, _t('agree.whole'), null), ...steps]),
            if (row['from'] != whole) step('to', 'to'),
            FormAsk.words('hours', _t('agree.hours'), number: true, required: true),
            FormAsk.choice('in', _t('agree.in'), [
              for (final by in const ['hours', 'working_hours']) (by, _t('agree.by.$by'), null),
            ], required: true),
          ],
          said: way,
          detail: (row) =>
              '${_t('agree.hours')}: ${isolated('${row['hours']}')}, ${_t('agree.by.${row['in'] ?? 'hours'}')}',
        ),
        rowsAsk(
          'is',
          _t('agree.between'),
          hint: _t('agree.betweenHint'),
          add: _t('agree.addBetween'),
          of: (_) => [
            step('from', 'from'),
            step('to', 'to'),
            FormAsk.choice('is', _t('agree.isA'), [
              for (final one in const ['wait', 'work']) (one, _t('agree.is.$one'), null),
            ], required: true),
          ],
          said: way,
          detail: (row) => _t('agree.is.${row['is']}'),
        ),
        rowsAsk(
          'teams',
          _t('agree.teams'),
          hint: _t('agree.teamsHint', {'n': told['least_people']}),
          add: _t('agree.addTeam'),
          of: (_) => [
            FormAsk.words('team', _t('agree.team'), required: true),
            FormAsk.words('people', _t('agree.people'), number: true, required: true),
          ],
          said: (row) => '${row['team']}',
          detail: (row) => '${_t('agree.people')}: ${isolated('${row['people']}')}',
        ),
        amountAsk(
          strings,
          'fixed',
          _t('agree.fixed'),
          hint: _t('agree.fixedHint'),
          currency: _currency,
        ),
        _why,
      ]),
      send: (answers) => desk.propose({
        'process': process['key'],
        ..._only(answers, const ['name', 'why']),
        'definition': asDefinition(process, answers, amountOf(answers, 'fixed', 'amount')),
      }),
    );
  }

  /// Of a process our own records show the steps are no question: how long they may take is the first one.
  static List<FormAsk> _howLongFirst(bool isTold, List<FormAsk> asks) => isTold
      ? asks
      : [
          for (final one in asks)
            if (one.name == 'agreed') one,
          for (final one in asks)
            if (one.name != 'agreed') one,
        ];

  PageAct stop(Json process) => _ask(
    'stop',
    about: process['key'],
    record: saidIn(strings, process['name']),
    send: (_) => desk.end(mapOf(process['stands'])),
  );

  /// What the process should come to.
  PageAct aim(Json process) => _ask(
    'aim',
    about: process['key'],
    process: process,
    of: (answers) => [
      FormAsk.choice('measure', _t('aim.measure'), [
        for (final one in rowsOf(told['measures'])) ('${one['key']}', titleIn(strings, one), null),
      ], required: true),
      if (answers['measure'] == 'cost_each')
        amountAsk(strings, 'cost', _t('aim.cost'), required: true, currency: _currency)
      else
        FormAsk.words(
          'value',
          _t('aim.value'),
          hint: _t('aim.valueHint'),
          number: true,
          required: true,
        ),
      FormAsk.choice('owner', _t('aim.owner'), [
        for (final one in rowsOf(told['people'])) ('${one['id']}', '${one['name']}', null),
      ], required: true),
      FormAsk.day('from_day', _t('from'), required: true),
      FormAsk.day('until_day', _t('until'), hint: _t('untilHint')),
      _why,
    ],
    send: (answers) => desk.aim({
      'process': process['key'],
      ..._only(answers, const ['measure', 'from_day', 'until_day', 'why']),
      'owner': int.tryParse(_typed(answers, 'owner')),
      if (answers['measure'] == 'cost_each')
        ...amountOf(answers, 'cost', 'value')
      else
        'value': _typed(answers, 'value'),
    }),
  );

  PageAct stopAim(Json target) => _ask(
    'stopAim',
    about: target['id'],
    record: _aimOf(target),
    send: (_) => desk.endAim(target),
  );

  PageAct except(Json target) => _ask(
    'except',
    about: target['id'],
    record: _aimOf(target),
    of: (_) => [
      FormAsk.day('from_day', _t('from'), required: true),
      FormAsk.day('until_day', _t('until'), required: true),
      _why,
    ],
    send: (answers) => desk.except(target, _only(answers, const ['from_day', 'until_day', 'why'])),
  );

  PageAct exceptNoMore(Json target, Json exception) => _ask(
    'exceptNoMore',
    about: exception['id'],
    record: _aimOf(target),
    send: (_) => desk.exceptNoMore(exception),
  );

  /// What a target asks, by the name of what is measured.
  String _aimOf(Json target) {
    final measure = rowsOf(told['measures'])
        .where((one) => one['key'] == target['measure'])
        .firstOrNull;

    return [if (measure != null) titleIn(strings, measure), '${target['says']}'].join(': ');
  }

  PageAct think(Json process) => _ask(
    'think',
    about: process['key'],
    process: process,
    of: (_) => [
      noteAsk('thought', _t('think.thought')),
      noteAsk('test', _t('think.test'), hint: _t('think.testHint')),
    ],
    send: (answers) => desk.think({
      'process': process['key'],
      ..._only(answers, const ['thought', 'test']),
    }),
  );

  FormAsk _one(String group, String key, List<String> values) => FormAsk.choice(
    key,
    _t('$group.$key'),
    [for (final value in values) (value, _t('$group.${key}s.$value'), null)],
    required: true,
  );

  PageAct evidence(Json thought) => _ask(
    'evidence',
    about: thought['id'],
    record: isolated('${thought['thought']}'),
    of: (_) => [
      _one('evidence', 'side', const ['for', 'against']),
      noteAsk('said', _t('evidence.said')),
    ],
    send: (answers) => desk.about(thought, 'evidence', _only(answers, const ['side', 'said'])),
  );

  PageAct tested(Json thought) => _ask(
    'tested',
    about: thought['id'],
    record: isolated('${thought['thought']}'),
    of: (_) => [
      _one('tested', 'came', const ['held_up', 'refuted']),
      noteAsk('result', _t('tested.result'), hint: _t('tested.resultHint')),
    ],
    send: (answers) => desk.about(thought, 'result', _only(answers, const ['came', 'result'])),
  );

  PageAct drop(Json thought) => _ask(
    'drop',
    about: thought['id'],
    record: isolated('${thought['thought']}'),
    send: (_) => desk.about(thought, 'drop'),
  );
}
