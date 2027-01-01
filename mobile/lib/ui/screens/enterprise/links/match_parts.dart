/// How two sides of a question are said, what speaks for it and against it, and the acts that answer it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/things_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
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

/// What the two of a question are called: once where both say the same.
List<String> namesOf(Strings strings, Json match) {
  final ours = rowsOf(match['ours']).firstOrNull;
  final one = ours == null || ours['hidden'] == true
      ? saidBy(strings, match['name']) ?? ''
      : partName(strings, ours);
  final other = partName(strings, rowsOf(match['theirs']).firstOrNull ?? const {});

  return one.trim().toLowerCase() == other.trim().toLowerCase() ? [one] : [one, other];
}

/// A rule that is called what the evidence is called that it found.
const _evidenceOf = {'same_gtin': 'same_bar_code', 'same_place_code': 'same_code'};

/// By which rule the two were found, where what speaks for it does not say that in the same words already.
String? ruleOf(Strings strings, Json match) {
  final key = mapOf(match['rule'])['key'];
  final isTold = rowsOf(match['for']).any((one) => one['code'] == (_evidenceOf[key] ?? key));

  return isTold ? null : saidBy(strings, mapOf(match['rule'])['title']);
}

/// From where to where: once where both stand in the same source. Each on a line of its own, for a name may hold a comma.
String originsOf(Strings strings, Json match) => {
  for (final side in const ['ours', 'theirs'])
    if (rowsOf(match[side]).firstOrNull case final part?)
      if (saidBy(strings, part['origin']) case final from?) isolated(from),
}.join('\n');

/// Whether what a reason says of both sides is among what these say of themselves anyway.
bool isTold(Json reason, Json match) {
  bool has(String side) {
    final said = reason[side]?.toString();
    if (said == null) return true;
    final number = double.tryParse(said.split(' ').first);
    final part = rowsOf(match[side]).firstOrNull ?? const <String, dynamic>{};

    return [
      part['name'],
      for (final one in rowsOf(part['values']))
        one['value'] is Map ? mapOf(one['value'])['value'] : one['value'],
    ].nonNulls.any(
      (told) =>
          '$told'.toLowerCase().startsWith(said.toLowerCase()) ||
          number != null && double.tryParse('$told') == number,
    );
  }

  return has('ours') && has('theirs');
}

const _sure = {'certain': Signal.positive, 'likely': Signal.info, 'weak': Signal.warning};

NewsMark sureMark(Strings strings, Object? word) => NewsMark(
  saidBy(strings, mapOf(word)['title']) ?? '',
  news: mapOf(word)['key'] == 'weak' ? News.watch : News.calm,
);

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
    for (final side in const ['ours', 'theirs'])
      // A sum and its currency go into the next line together.
      besides(
        context,
        reason[side]?.toString(),
      )?.replaceAllMapped(RegExp(r'(\d) (?=[A-Z]{3}\b)'), (found) => '${found[1]}\u00a0'),
  ];
  if (ours == null && theirs == null) return words;
  final nothing = linkSay(strings, 'nothing');
  final isOne = '$ours'.toLowerCase() == '$theirs'.toLowerCase();

  return '$words: ${isOne ? isolated('$ours') : '${isolated(ours ?? nothing)} / ${isolated(theirs ?? nothing)}'}';
}

class Reasons extends StatelessWidget {
  const Reasons(this.reasons, {super.key, this.against = false, this.within, this.flows = false});

  final List<Json> reasons;
  final bool against;

  /// The question they belong to, where what both sides say stands beside them already.
  final Json? within;

  /// Short ones stand beside each other where the line has room for two.
  final bool flows;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tone = signalColor(context, against ? Signal.warning : Signal.positive);

    final all = [
      for (final one in reasons)
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: flows ? MainAxisSize.min : MainAxisSize.max,
          spacing: Space.two,
          children: [
            Icon(
              against ? Signs.warning : Signs.check,
              size: 18,
              color: tone,
              semanticLabel: linkSay(strings, against ? 'speaksAgainst' : 'speaksFor'),
            ),
            Flexible(
              fit: flows ? FlexFit.loose : FlexFit.tight,
              child: ProseText(
                within != null && isTold(one, within!)
                    ? saidBy(strings, one['title']) ?? ''
                    : reasonOf(context, one),
                style: context.type.bodyMedium,
              ),
            ),
          ],
        ),
    ];

    return flows
        ? Wrap(spacing: Space.five, runSpacing: Space.one, children: all)
        : Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: Space.one, children: all);
  }
}

/// One question with its answer under the thumb: what is asked, of which two, what speaks for it and against it, and the
/// money on it. The same acts as on its page, which is one press away.
class QuestionInHand extends StatelessWidget {
  const QuestionInHand(
    this.match, {
    super.key,
    required this.acts,
    this.grip,
    this.tick,
    this.open,
    this.said,
  });

  final Json match;
  final ThingActs acts;
  final Cuts? grip;

  /// The name both have, where the page said it already.
  final String? said;

  /// Takes it together with others, where the page can do that.
  final Widget? tick;
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final mayDecide = match['may_decide'] == true;
    final names = namesOf(strings, match);
    final against = rowsOf(match['against']);

    return Tile(
      rank: mayDecide ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(linkSay(strings, 'pages.match'), beside: tick)),
            if (names.length > 1 || names.single != said)
              NameText(
                names.length == 1
                    ? names.single
                    : linkSay(strings, 'isItOne', {
                        'one': isolated(names.first),
                        'other': isolated(names.last),
                      }),
                style: FigureSize.head.words(context),
              ),
            ProseText(
              originsOf(strings, match),
              style: names.length == 1 && names.single == said
                  ? context.type.titleMedium
                  : context.type.bodyMedium,
            ),
            if (match['worth'] != null) Figure(Metric.from(match['worth']), size: FigureSize.high),
            if (against.isNotEmpty) Reasons(against, against: true),
            // How sure it is decides the answer, and stands over what it rests on.
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if ([
                  ?saidBy(strings, mapOf(match['sureness'])['title']),
                  ?ruleOf(strings, match),
                ] case final sure when sure.isNotEmpty)
                  Text(together(strings, amidLines(sure)), style: context.type.titleSmall),
                Reasons(rowsOf(match['for'])),
              ],
            ),
            if (mayDecide) ...[
              ActBar(isEven: true, first: acts.yes(match), others: [acts.no(match)]),
              if (open case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(linkSay(strings, 'bothSides'), onPressed: open),
                ),
            ] else ...[
              ProseText(linkSay(strings, 'mayNotDecide'), style: context.type.bodyMedium),
              if (open case final open?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(linkSay(strings, 'bothSides'), onPressed: open),
                ),
            ],
          ],
        ),
      ),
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

  /// Which two an answer is about, for their page lies under the sheet.
  String _both(Json match) => namesOf(strings, match).map(isolated).join(' / ');

  PageAct _asks(
    String key,
    String label, {
    String? title,
    required String? record,
    List<FormAsk> more = const [],
    required Future<void> Function(Json answers) send,
  }) => askAct(
    label,
    title: title ?? _t('${key}Title'),
    record: record,
    body: _t('${key}Means'),
    asks: () async =>
        (_) => [...more, noteAsk('why', _t('why'), hint: _t('whyHint'))],
    send: send,
    done: _t('answered'),
  );

  PageAct yes(Json match) => _asks(
    'yes',
    _t('yes'),
    record: _both(match),
    send: (answers) => things.answer(match, _why(answers), yes: true),
  );

  PageAct no(Json match) => _asks(
    'no',
    _t('no'),
    record: _both(match),
    send: (answers) => things.answer(match, _why(answers), yes: false),
  );

  /// One answer to all of [matches].
  PageAct all(List<Json> matches, {required bool yes}) => _asks(
    yes ? 'yes' : 'no',
    _t(yes ? 'yes' : 'no'),
    title: strings.plural('enterprise.links.${yes ? 'yesTo' : 'noTo'}', matches.length),
    // Its title counts them, and they stand by name in the piece it was opened from.
    record: null,
    send: (answers) => things.answerAll(matches, _why(answers), yes: yes),
  );

  PageAct another(Json match) {
    final (pick, found) = _pick('${match['kind']}', {match['thing'], match['other_thing']});

    return _asks(
      'another',
      _t('another'),
      record: _both(match),
      more: [pick],
      send: (answers) => things.another(match, idOf(found(answers)['id']), _why(answers)),
    );
  }

  PageAct join(Json thing) {
    final (pick, found) = _pick('${thing['kind']}', {thing['id']});

    return _asks(
      'join',
      _t('joinWith'),
      record: saidBy(strings, thing['name']),
      more: [pick],
      send: (answers) => things.join(thing, found(answers), _why(answers)),
    );
  }

  PageAct split(Json thing, List<int> parts) => _asks(
    'split',
    _t('splitThese'),
    record: saidBy(strings, thing['name']),
    send: (answers) => things.split(thing, parts, _why(answers)),
  );

  PageAct undo(Json change) => _asks(
    'undo',
    _t('undo'),
    record: saidBy(strings, mapOf(change['act'])['title']),
    send: (answers) => things.undo(change, _why(answers)),
  );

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
