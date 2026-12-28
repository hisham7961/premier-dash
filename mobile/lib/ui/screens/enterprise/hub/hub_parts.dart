/// How what happened is said on the phone: its state, its facts, who heard of it, and the act that plays it again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';

String hubSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.hub.$key', args);

/// Words of the server in the language of the reader.
String told(Strings strings, Object? word) =>
    inLanguage(strings, mapOf(word)['en'], mapOf(word)['ar']) ?? '';

String codeOf(Object? word) => '${mapOf(word)['code']}';

const _severity = {'notice': Signal.info, 'warning': Signal.warning, 'critical': Signal.danger};

/// Only what waits for a person is loud.
const _state = {
  'working': Signal.info,
  'done': Signal.positive,
  'held_back': Signal.warning,
  'set_aside': Signal.danger,
  'waits': Signal.warning,
  'open': Signal.positive,
};

Widget severityChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _severity[codeOf(word)] ?? Signal.none);

Widget stateChip(Strings strings, Object? word) =>
    StateChip(told(strings, word), _state[codeOf(word)] ?? Signal.none);

/// What an event or a message is about, with its number.
String? aboutOf(Strings strings, Object? about, Object? key) =>
    about == null ? null : [told(strings, about), if (key != null) isolated('$key')].join(' ');

const _order = ['set_aside', 'held_back', 'working', 'waiting', 'dropped', 'done'];

/// The gravest among those who heard.
Json? worstOf(List<Json> turns) =>
    ([...turns]..sort(
          (one, other) =>
              _order.indexOf(codeOf(one['state'])) - _order.indexOf(codeOf(other['state'])),
        ))
        .firstOrNull;

/// A choice for a filter out of the words of the server.
List<Choice> choicesOf(Strings strings, List<Json> words) => [
  for (final one in words)
    ('${one['code'] ?? one['id']}', '${one['name'] ?? told(strings, one)}', null),
];

class FactOf extends StatelessWidget {
  const FactOf(this.fact, {super.key});

  final Json fact;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final value = fact['value'];

    return FactRow(
      told(strings, fact['name']),
      child: switch (fact['kind']) {
        _ when fact['words'] != null => Text(told(strings, fact['words'])),
        'amount' when fact['currency'] != null => MetricText(
          Metric.from({
            'state': 'ok',
            'value': '$value',
            'currency': fact['currency'],
            'decimals': fact['decimals'],
          }),
        ),
        'day' => Text(isolated(formats.date('$value'))),
        'moment' => Text(isolated(formats.dateTime('$value'))),
        _ => Text(isolated('$value')),
      },
    );
  }
}

/// How it stands with one who heard: what came of it or why nothing did, and when it is tried again.
class TurnTile extends StatelessWidget {
  const TurnTile(this.turn, {super.key});

  final Json turn;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tries = idOf(turn['tries']);

    return RowTile(
      title: told(strings, turn['hearer']),
      chips: [stateChip(strings, turn['state'])],
      lines: [
        if (turn['came'] ?? turn['why'] case final Object said) told(strings, said),
        if (tries > 0) strings.plural('enterprise.hub.trace.tries', tries),
        if (turn['next_at'] case final Object at)
          hubSay(strings, 'trace.next', {'at': isolated(formatsOf(context).dateTime('$at'))}),
      ],
    );
  }
}

/// Whether messages and events are worked off, and what waits for a person.
class HubHealth extends StatelessWidget {
  const HubHealth(this.health, {super.key});

  final Json health;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = '${health['state']}';
    final (aside, held) = (idOf(health['aside']), idOf(health['held_back']));
    final setAside = strings.plural('enterprise.hub.health.aside', aside);

    return Wrap(
      spacing: 10,
      runSpacing: 6,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        StateChip(
          state == 'aside'
              ? setAside
              : hubSay(strings, 'health.$state', {'n': '${health['minutes']}'}),
          const {
                'fine': Signal.positive,
                'behind': Signal.danger,
                'nothing_yet': Signal.none,
              }[state] ??
              Signal.warning,
        ),
        if (health['turned_away'] case final num away when away > 0 && state != 'turned_away')
          Text(hubSay(strings, 'health.turned_away')),
        if (state == 'behind' && aside > 0) Text(setAside),
        if (held > 0) Text(strings.plural('enterprise.hub.health.held', held)),
      ],
    );
  }
}

/// Plays [events] again. What would come of it is asked first and said on the sheet, and where nothing would, that
/// is all there is to read.
PageAct againAct(Strings strings, HubRepository hub, List<Json> events, List<Json> hearers) {
  String t(String key) => hubSay(strings, key);
  final numbers = HubRepository.numbersOf(events);

  return askAct(
    t('again'),
    title: strings.plural('enterprise.hub.againTitle', numbers.length),
    body: t('foreseenNote'),
    about: numbers.join(','),
    asks: () async {
      final foreseen = await hub.foresee(numbers);
      final happens = idOf(foreseen['happens']);
      final each = rowsOf(foreseen['each']);
      final can = [
        for (final one in hearers)
          if (each.any(
            (say) =>
                codeOf(say['hearer']) == one['code'] &&
                const ['heard_again', 'heard_first'].contains(codeOf(say['what'])),
          ))
            one,
      ];

      return (_) => [
        if (happens > 0 && can.length > 1)
          FormAsk.choice('hearer', t('who'), choicesOf(strings, can), hint: t('all')),
        noteAsk(
          'why',
          t('why'),
          hint: [
            happens == 0 ? t('foreseenNone') : strings.plural('enterprise.hub.foreseen', happens),
            t('whyHint'),
          ].join(' '),
        ),
      ];
    },
    send: (answers) => hub.again(numbers, '${answers['why']}'.trim(), answers['hearer'] as String?),
    done: t('againDone'),
  );
}
