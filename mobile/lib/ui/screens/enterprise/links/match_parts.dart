/// How two sides of a question are said, what speaks for it and against it, and the acts that answer it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/signs.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, besides, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';

String linkSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.links.$key', args);

/// Words of the server in the language of the reader.
String? saidBy(Strings strings, Object? said) =>
    inLanguage(strings, mapOf(said)['text'], mapOf(said)['text_ar']);

/// What a part is called: by its name, or by what it goes by where it stands. A side that is not theirs to see
/// says that.
String partName(Strings strings, Json part) => part['hidden'] == true
    ? linkSay(strings, 'hidden')
    : '${part['name'] ?? saidBy(strings, part['calls']) ?? ''}';

const _sure = {'certain': Signal.positive, 'likely': Signal.info, 'weak': Signal.warning};

Widget sureChip(Strings strings, Object? word) => StateChip(
  saidBy(strings, mapOf(word)['title']) ?? '',
  _sure[mapOf(word)['key']] ?? Signal.none,
);

/// What the same rule asks for the same reason, or null where it has to be answered by itself.
String? likenessOf(Json match) => rowsOf(match['against']).isNotEmpty || match['may_decide'] != true
    ? null
    : [
        match['kind'],
        mapOf(match['rule'])['key'],
        mapOf(match['sureness'])['key'],
        for (final one in rowsOf(match['for'])) one['code'],
      ].join('|');

bool goTogether(Iterable<Json> chosen, Json match) =>
    likenessOf(match) != null && chosen.every((other) => likenessOf(other) == likenessOf(match));

/// One reason in a line, with what both sides say where they say something. A day is written as a person reads it.
String reasonOf(BuildContext context, Json reason) {
  final strings = Strings.of(context);
  final words = saidBy(strings, reason['title']) ?? '';
  final [ours, theirs] = [
    for (final side in const ['ours', 'theirs']) besides(context, reason[side]?.toString()),
  ];
  if (ours == null && theirs == null) return words;
  final nothing = linkSay(strings, 'nothing');
  final isOne = '$ours'.toLowerCase() == '$theirs'.toLowerCase();

  return '$words: ${isOne ? isolated('$ours') : '${isolated(ours ?? nothing)} / ${isolated(theirs ?? nothing)}'}';
}

class Reasons extends StatelessWidget {
  const Reasons(this.reasons, {super.key, this.against = false});

  final List<Json> reasons;
  final bool against;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tone = signalColor(context, against ? Signal.warning : Signal.positive);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        for (final one in reasons)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: 8,
            children: [
              Icon(
                against ? Signs.warning : Signs.check,
                size: 18,
                color: tone,
                semanticLabel: linkSay(strings, against ? 'speaksAgainst' : 'speaksFor'),
              ),
              Expanded(child: ProseText(reasonOf(context, one))),
            ],
          ),
      ],
    );
  }
}

/// One thing a source says, as what it is.
Widget valueOf(BuildContext context, Json value) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return switch (value['type']) {
    'figure' => MetricText(Metric.from(value['value'])),
    'said' => Text(saidBy(strings, value['value']) ?? ''),
    'day' => Text(isolated(formats.date('${value['value']}'))),
    'moment' => Text(isolated(formats.dateTime('${value['value']}'))),
    _ => Text(isolated('${value['value']}')),
  };
}

/// What stands in the box for the reason of every answer.
String _why(Json answers) => '${answers['why']}'.trim();

/// The acts about things. [read] has the state that is sent along.
class ThingActs {
  const ThingActs(this.strings, this.things);

  final Strings strings;
  final ThingsRepository things;

  String _t(String key, [Map<String, Object?>? args]) => linkSay(strings, key, args);

  PageAct _asks(
    String key,
    String label, {
    String? title,
    List<FormAsk> more = const [],
    required Future<void> Function(Json answers) send,
  }) => askAct(
    label,
    title: title ?? _t('${key}Title'),
    body: _t('${key}Means'),
    asks: () async =>
        (_) => [...more, noteAsk('why', _t('why'), hint: _t('whyHint'))],
    send: send,
    done: _t('answered'),
  );

  PageAct yes(Json match) =>
      _asks('yes', _t('yes'), send: (answers) => things.answer(match, _why(answers), yes: true));

  PageAct no(Json match) =>
      _asks('no', _t('no'), send: (answers) => things.answer(match, _why(answers), yes: false));

  /// One answer to all of [matches].
  PageAct all(List<Json> matches, {required bool yes}) => _asks(
    yes ? 'yes' : 'no',
    _t(yes ? 'yes' : 'no'),
    title: strings.plural('enterprise.links.${yes ? 'yesTo' : 'noTo'}', matches.length),
    send: (answers) => things.answerAll(matches, _why(answers), yes: yes),
  );

  PageAct another(Json match) {
    final (pick, found) = _pick('${match['kind']}', {match['thing'], match['other_thing']});

    return _asks(
      'another',
      _t('another'),
      more: [pick],
      send: (answers) => things.another(match, idOf(found(answers)['id']), _why(answers)),
    );
  }

  PageAct join(Json thing) {
    final (pick, found) = _pick('${thing['kind']}', {thing['id']});

    return _asks(
      'join',
      _t('joinWith'),
      more: [pick],
      send: (answers) => things.join(thing, found(answers), _why(answers)),
    );
  }

  PageAct split(Json thing, List<int> parts) => _asks(
    'split',
    _t('splitThese'),
    send: (answers) => things.split(thing, parts, _why(answers)),
  );

  PageAct undo(Json change) =>
      _asks('undo', _t('undo'), send: (answers) => things.undo(change, _why(answers)));

  /// Another thing of the kind, found by typing, with the state it was found in.
  (FormAsk, Json Function(Json answers)) _pick(String kind, Set<Object?> but) {
    final found = <String, Json>{};

    return (
      pickAsk(
        'other',
        _t('which'),
        hint: _t('whichHint'),
        required: true,
        search: (words) async => [
          for (final one in await things.find(kind, words))
            if (!but.contains(one['id']))
              () {
                found['${one['id']}'] = one;

                return (
                  '${one['id']}',
                  saidBy(strings, one['name']) ?? '',
                  _t('number', {'number': one['id']}),
                );
              }(),
        ],
      ),
      (answers) => found[(answers['other'] as Choice).$1]!,
    );
  }
}
