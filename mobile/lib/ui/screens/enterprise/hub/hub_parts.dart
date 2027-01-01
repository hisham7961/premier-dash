/// How what happened is said on the phone: its state, its facts, who heard of it, and the act that plays it again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../data/enterprise/hub_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../widgets/metrics.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart' show AsyncSection;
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

const _news = {'held_back': News.watch, 'set_aside': News.critical, 'waits': News.watch};

/// The same state as a mark: a sign only where somebody has to help.
NewsMark turnMark(Strings strings, Object? word) =>
    NewsMark(told(strings, word), news: _news[codeOf(word)] ?? News.calm);

/// A fact of an event in words, without an amount's money.
String factSaid(BuildContext context, Json fact, {bool isInRow = false}) {
  final formats = formatsOf(context);

  return switch (fact['kind']) {
    _ when fact['words'] != null => told(Strings.of(context), fact['words']),
    'day' when isInRow => isolated(formats.dayInList('${fact['value']}').replaceAll(' ', '\u00A0')),
    'moment' when isInRow => isolated(
      formats.momentInList('${fact['value']}').replaceFirst(' ', '\u00A0'),
    ),
    'day' => isolated(formats.date('${fact['value']}')),
    'moment' => isolated(formats.dateTime('${fact['value']}')),
    'amount' when fact['currency'] != null => isolated(
      '${formats.money(Decimal.tryParse(fact['value']), decimals: idOf(fact['decimals']))} ${fact['currency']}',
    ),
    _ => isolated('${fact['value']}'),
  };
}

/// A fact as it stands at the end of a row: money as money, everything else in words.
Widget factValue(BuildContext context, Json fact) => switch (fact['kind']) {
  'amount' when fact['words'] == null && fact['currency'] != null => MetricText(
    Metric.from({
      'state': 'ok',
      'value': '${fact['value']}',
      'currency': fact['currency'],
      'decimals': fact['decimals'],
    }),
  ),
  _ => Text(factSaid(context, fact)),
};

/// How it stands with one who heard: what came of it or why nothing did, and when it is tried again.
class HeardBy extends StatelessWidget {
  const HeardBy(this.turn, {super.key, this.isStateSaid = true});

  final Json turn;

  /// Not where the piece says it once for all of them.
  final bool isStateSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tries = idOf(turn['tries']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: Space.two,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(told(strings, turn['hearer']), style: context.type.titleMedium),
            if (isStateSaid) turnMark(strings, turn['state']),
            if (tries > 0)
              Text(
                strings.plural('enterprise.hub.trace.tries', tries),
                style: context.type.bodySmall,
              ),
          ],
        ),
        if (turn['came'] ?? turn['why'] case final Object said) Text(told(strings, said)),
        if (turn['next_at'] case final Object at)
          Text(
            hubSay(strings, 'trace.next', {'at': isolated(formatsOf(context).momentInList('$at'))}),
          ),
      ],
    );
  }
}

/// Whether what comes in is worked off. Where somebody has to help it says for what and leads there: on lime where this
/// reader can play an event again, in the hue of its matter otherwise. While all of it runs it is one teal piece.
class HubHealth extends StatelessWidget {
  const HubHealth(
    this.health, {
    super.key,
    this.everywhere,
    this.mayAgain = false,
    this.onShow,
    this.doors,
    this.beneath,
    this.grip,
  });

  /// Nothing where the answer that holds it did not come.
  final Json health;

  /// Asks how it stands over every company, for whoever runs the center.
  final Future<Json> Function()? everywhere;
  final bool mayAgain;

  /// Shows only the events that stand so.
  final ValueChanged<String>? onShow;

  /// To the addresses at which messages are turned away.
  final VoidCallback? doors;
  final Widget? beneath;
  final Cuts? grip;

  static String _label(Strings strings, Json health) => '${health['state']}' == 'aside'
      ? strings.plural('enterprise.hub.health.aside', idOf(health['aside']))
      : hubSay(strings, 'health.${health['state']}', {'n': '${health['minutes']}'});

  static List<String> _rest(Strings strings, Json health) {
    final state = '${health['state']}';
    final (aside, held) = (idOf(health['aside']), idOf(health['held_back']));

    return [
      if (idOf(health['turned_away']) > 0 && state != 'turned_away')
        hubSay(strings, 'health.turned_away'),
      if (state == 'behind' && aside > 0) strings.plural('enterprise.hub.health.aside', aside),
      if (held > 0) strings.plural('enterprise.hub.health.held', held),
    ];
  }

  static String _said(Strings strings, Json health) =>
      [_label(strings, health), ..._rest(strings, health)].join('\n');

  /// Somebody has to look at it.
  static bool isTold(Json health) =>
      health.isNotEmpty && !const {'fine', 'nothing_yet'}.contains('${health['state']}');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = '${health['state']}';
    final isMine = state == 'aside' && mayAgain && onShow != null;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: switch (state) {
        _ when isMine => null,
        'fine' => (hues) => hues.teal,
        _ when health.isEmpty => null,
        'nothing_yet' => null,
        'behind' => (hues) => hues.coral,
        _ => (hues) => hues.amber,
      },
      grip: grip,
      child: Builder(builder: (context) => _content(context, strings, isMine: isMine)),
    );
  }

  Widget _content(BuildContext context, Strings strings, {required bool isMine}) {
    final isKnown = health.isNotEmpty;
    final ways = [
      if (!isKnown)
        ...<(String, VoidCallback)>[]
      else if (onShow case final show?) ...[
        if (idOf(health['aside']) > 0)
          (hubSay(strings, 'health.showAside'), () => show('set_aside')),
        if (idOf(health['held_back']) > 0)
          (hubSay(strings, 'health.showHeld'), () => show('held_back')),
      ],
      if (isKnown && idOf(health['turned_away']) > 0 && doors != null)
        (hubSay(strings, 'health.showDoors'), doors!),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        BesideGrip(grip, child: Headline(hubSay(strings, 'health.title'))),
        if (isKnown) ...[
          Text(_label(strings, health), style: context.type.titleMedium),
          for (final one in _rest(strings, health)) Text(one),
        ],
        if (everywhere case final ask?)
          AsyncSection<Json>(
            called: hubSay(strings, 'health.everywhere'),
            rows: 1,
            load: ask,
            builder: (context, all) => Text(
              isKnown && _said(strings, all) == _said(strings, health)
                  ? hubSay(strings, 'health.same')
                  : '${hubSay(strings, 'health.everywhere')}: ${_said(strings, all)}',
              style: context.type.bodySmall,
            ),
          ),
        if (ways.firstOrNull case (final words, final go)?)
          Act(words, kind: isMine ? ActKind.main : ActKind.usual, isWide: true, onPressed: go),
        for (final (words, go) in ways.skip(1)) WordLink.on(words, onPressed: go),
        ?beneath,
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

/// How many there are, and beside it what they are kept to. In large letters the picks have the whole width under it,
/// for the longest of them does not fit beside a figure.
Widget countWith(BuildContext context, Widget count, List<Widget> picks) {
  final isBeside = Gripping.isFor(context);
  final all = Wrap(
    spacing: Space.one,
    runSpacing: Space.one,
    alignment: isBeside ? WrapAlignment.end : WrapAlignment.start,
    children: picks,
  );

  return isBeside
      ? Row(
          spacing: Space.three,
          children: [
            count,
            Expanded(child: all),
          ],
        )
      : Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [count, all],
        );
}
