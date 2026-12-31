/// What the pages about followed things draw: how all of them stand, each on its days up to now, and the one that is asked about first.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/look_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../parts/words.dart' show PartsBelow;
import '../rivals/rivals_changed.dart' show sentenceRow;
import 'look_words.dart';

Stood stoodOf(Json item) => Stood.of('${codeOf(item['stands'])}');

/// The standings that hold something, from what is worst to what is well and on to what rests, as `(code, name, how many)`.
List<(String, String, int)> standsOf(LookWords words, Iterable<Json> all) => [
  for (final one in all)
    if ((shareOf(one['count']) ?? 0).toInt() case final n when n > 0)
      ('${one['code']}', words.said(one) ?? '', n),
]..sort((one, other) => Stood.of(one.$1).index.compareTo(Stood.of(other.$1).index));

/// What needs somebody first, and within one standing in the order it came.
List<Json> worstFirst(Iterable<Json> items) {
  final all = items.toList();
  final places = {for (final (at, one) in all.indexed) one: at};

  return all..sort((one, other) {
    final by = stoodOf(one).index.compareTo(stoodOf(other).index);

    return by != 0 ? by : places[one]!.compareTo(places[other]!);
  });
}

/// Each standing on a line of its own: its name, a mark for each thing in it, and their number. With [onChoose] a touch leaves only
/// what is in it, and a second touch all of them again.
class StandLines extends StatelessWidget {
  const StandLines(this.stands, {super.key, this.chosen = '', this.onChoose});

  final List<(String, String, int)> stands;
  final String chosen;
  final ValueChanged<String>? onChoose;

  static const double _mark = 22;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [for (final one in stands) _line(context, one)],
  );

  Widget _line(BuildContext context, (String, String, int) one) {
    final (code, name, count) = one;
    final (isChosen, isBack) = (code == chosen, chosen.isNotEmpty && code != chosen);
    final words = LookWords(context);
    final line = Container(
      constraints: const BoxConstraints(minHeight: 48),
      padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.one),
      decoration: BoxDecoration(
        color: isChosen ? context.hues.track : null,
        borderRadius: BorderRadius.circular(Corner.inner / 2),
      ),
      child: Row(
        spacing: Space.two,
        children: [
          Expanded(
            flex: 5,
            child: Text(
              name,
              style: context.type.bodyMedium!.copyWith(
                color: isBack ? context.shades.text3 : context.shades.text,
              ),
            ),
          ),
          Expanded(
            flex: 6,
            child: Opacity(
              opacity: isBack ? 0.4 : 1,
              child: LayoutBuilder(
                builder: (context, room) {
                  final most = math.max(1, ((room.maxWidth + 4) / (_mark + 4)).floor());

                  return Row(
                    spacing: 4,
                    children: [
                      for (var at = 0; at < math.min(count, most); at++)
                        StoodMark(Stood.of(code), size: _mark),
                    ],
                  );
                },
              ),
            ),
          ),
          Text(words.count(count), style: context.type.titleMedium),
        ],
      ),
    );

    return onChoose == null
        ? Semantics(label: '$name: ${words.count(count)}', excludeSemantics: true, child: line)
        : Semantics(
            button: true,
            selected: isChosen,
            label: '${words('coverage.pick', {'what': name})}. ${words.count(count)}',
            excludeSemantics: true,
            onTap: () => onChoose!(isChosen ? '' : code),
            child: InkWell(
              borderRadius: BorderRadius.circular(Corner.inner / 2),
              onTap: () => onChoose!(isChosen ? '' : code),
              child: line,
            ),
          );
  }
}

/// The days the lanes of one page stand on: from the first that anything was seen up to now.
typedef LaneDays = (DateTime from, DateTime now);

DateTime? _at(Object? moment) => moment is String ? DateTime.tryParse(moment) : null;

LaneDays laneDays(Iterable<Json> items) {
  final now = DateTime.now();
  final first = items
      .map((one) => _at(one['seen_at']))
      .nonNulls
      .fold(
        now.subtract(const Duration(days: 1)),
        (one, other) => other.isBefore(one) ? other : one,
      );

  return (first, now);
}

/// The first day and now over the ends of the lanes. Days run from the left in both languages.
class DaysOver extends StatelessWidget {
  const DaysOver(this.days, {super.key});

  final LaneDays days;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);

    return Row(
      textDirection: TextDirection.ltr,
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        for (final said in [words.formats.date(days.$1.toIso8601String()), words('coverage.now')])
          Text(said, textDirection: Directionality.of(context), style: context.type.bodySmall),
      ],
    );
  }
}

/// A followed thing: how it stands as its mark, when it was seen on its days, and what is to be said of that. Seen on time is the
/// usual, and has no word.
class WatchedRow extends StatelessWidget {
  const WatchedRow(
    this.item, {
    super.key,
    required this.words,
    this.days,
    this.onTap,
    this.withList = false,
    this.tellsState = true,
    this.tellsTrouble = true,
    this.tellsLast = false,
  });

  final Json item;
  final LookWords words;

  /// Without them it has no lane: nothing is late where nobody is to look.
  final LaneDays? days;
  final VoidCallback? onTap;

  /// With the name of its list, where the rows are of several.
  final bool withList;
  final bool tellsState;

  /// Not where the piece over the list tells it already.
  final bool tellsTrouble;

  /// With what became of the last try, also where all went well: read and unchanged is news of its own.
  final bool tellsLast;

  @override
  Widget build(BuildContext context) {
    final stood = stoodOf(item);
    final last = mapOf(item['last']);
    final trouble = words.trouble(item, inRow: true);
    final isTold = tellsLast && tellsTrouble && codeOf(item['stands']) != 'suggested';
    final wasSeenThen = last['asked_at'] != null && last['asked_at'] == item['seen_at'];

    return EntryRow(
      lead: StoodMark(stood),
      name: isolated('${item['name']}'),
      state: tellsState ? stateNews(context, 'stands', item['stands'], usual: 'fresh') : null,
      about: [
        words.line([
          words.said(item['kind']),
          if (withList) words.name(item['list']),
          if (words.momentInRow(item['changed_at']) case final changed?)
            words('item.changed', {'when': changed}),
        ]),
        words.line([
          words.seen(item, inRow: true),
          if (isTold && wasSeenThen) words.said(last['reason']) ?? words.said(last['came_to']),
          if (stood.isLookedAt) words.next(item, inRow: true),
        ]),
        if (tellsTrouble) ?trouble,
        if (isTold && !wasSeenThen)
          if (words.tried(item, inRow: true) case final tried? when tried != trouble) tried,
        if (stood.isLookedAt && last['asked_at'] == null) words('coverage.notTried'),
      ].where((one) => one.isNotEmpty).join('\n'),
      beneath: switch (days) {
        final days? => SeenLane(
          stood: stood,
          from: days.$1,
          now: days.$2,
          seen: _at(item['seen_at']),
          due: _at(item['next_at']),
        ),
        null => null,
      },
      goesOn: onTap != null,
      onTap: onTap,
    );
  }
}

/// The first of those nobody can open: what became of the last try, and the next one under the thumb of whoever may ask for it. Coral
/// for a reader who may only look.
class CannotBeSeen extends StatelessWidget {
  const CannotBeSeen(
    this.item, {
    super.key,
    required this.words,
    required this.repository,
    required this.may,
    this.onOpen,
    this.grip,
  });

  final Json item;
  final LookWords words;
  final LookRepository repository;
  final bool may;
  final VoidCallback? onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final asks =
        may &&
        const {'watched', 'snoozed'}.contains(codeOf(item['state'])) &&
        codeOf(mapOf(item['list'])['state']) == 'watched';

    return Tile(
      rank: asks ? Rank.signal : Rank.usual,
      block: asks ? null : (hues) => hues.coral,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(
            grip,
            child: Text(words.said(item['stands']) ?? '', style: context.type.titleSmall),
          ),
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: NameText(isolated('${item['name']}'), style: context.type.titleLarge),
          ),
          Text(
            words.line([words.said(item['kind']), words.name(item['list'])]),
            style: context.type.bodySmall,
          ),
          Text(words.trouble(item) ?? words.seen(item)),
          if (asks)
            ActBar(
              first: doesAtOnce(
                words('item.look'),
                words('item.looking'),
                () => repository.lookNow(idOf(item['id'])),
              ),
            ),
          if (onOpen case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(words.strings('strategy.phone.look.itsPage'), onPressed: open),
            ),
        ]),
      ),
    );
  }
}

/// A mark for each thing on a list, by how it stands and from what is worst on.
class StoodMarks extends StatelessWidget {
  const StoodMarks(this.stands, {super.key});

  final List<(String, String, int)> stands;

  static const _most = 40;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 4,
    runSpacing: 4,
    children: [
      for (final code in [
        for (final (code, _, count) in stands)
          for (var at = 0; at < count; at++) code,
      ].take(_most))
        StoodMark(Stood.of(code), size: 26),
    ],
  );
}

/// Each standing of a list with its number, in one line.
String standsSaid(LookWords words, List<(String, String, int)> stands) => words.formats.list(
  amidLines([
    for (final (_, name, count) in stands)
      words('run.each', {'what': name, 'n': words.count(count)}),
  ]),
);

/// The lists beside each other: a mark for each thing on them, so that a list with gaps is seen before it is opened.
class ListBoard extends StatelessWidget {
  const ListBoard(
    this.lists, {
    super.key,
    required this.standsOfList,
    required this.to,
    this.foot,
    this.grip,
  });

  final List<Json> lists;
  final List<(String, String, int)> Function(Json list) standsOfList;
  final VoidCallback? Function(Json list) to;

  /// What makes another one.
  final Widget? foot;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: lists.isEmpty ? null : words('watch.howLists'),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          if (lists.isEmpty) ...[
            ProseText(words('watch.noLists'), style: context.type.titleLarge),
            // Under it nothing is listed as changed: this is why.
            ProseText(words('watch.nothingFollowed'), style: context.type.bodySmall),
          ],
          for (final one in lists)
            if (standsOfList(one) case final stands)
              EntryRow(
                name: words.name(one),
                // The reason says it as well, where there is one.
                state: one['paused_because'] == null
                    ? stateNews(context, 'list', one['state'], usual: 'watched')
                    : null,
                about: [
                  standsSaid(words, stands),
                  words.line([
                    // The whole company is what a list is about unless it says so.
                    if (codeOf(one['about']) != 'company') words.about(one),
                    if (mapOrNull(one['owner']) case final owner?)
                      words('watch.ownedBy', {'name': words.name(owner)}),
                  ]),
                  if (words.momentInRow(one['changed_at']) case final moment?)
                    words('watch.lastChange', {'when': moment}),
                  if (one['paused_because'] != null)
                    words('watch.pausedBecause', {'because': isolated('${one['paused_because']}')}),
                ].where((said) => said.isNotEmpty).join('\n'),
                figure: Text(
                  words.counted('watch.items', one['items']),
                  style: context.type.titleSmall,
                ),
                beneath: stands.isEmpty ? null : StoodMarks(stands),
                goesOn: to(one) != null,
                onTap: to(one),
              ),
          ?foot,
          if (grip != null) AboveGrip(grip!),
        ]),
      ),
    );
  }
}

/// The step an amount took, or null where what changed is no amount of one currency.
Widget? stepOf(LookWords words, Json change) {
  final (was, now) = (shareOf(change['before']), shareOf(change['now']));
  if (was == null || now == null || change['currency'] == null) return null;
  String said(Object? value) => words.value({...change, 'value': value, 'said': null}) ?? '$value';

  return WasNow(
    now: now.toDouble(),
    was: was.toDouble(),
    nowSays: said(change['now']),
    wasSays: said(change['before']),
    names: (
      words.strings('strategy.phone.rivals.now'),
      words.strings('strategy.phone.rivals.before'),
    ),
  );
}

/// What changed: the sentence of it, the step where it is an amount, and when it was seen. The rest of what is known of it, and what it
/// rests on, open under it.
class ChangeRow extends StatelessWidget {
  const ChangeRow(
    this.change, {
    super.key,
    required this.repository,
    this.onOpen,
    this.tellsStep = true,
  });

  final Json change;
  final LookRepository repository;

  /// To what it changed at. On its own page that would lead nowhere.
  final VoidCallback? onOpen;

  /// Not where a drawing over the row has its step.
  final bool tellsStep;

  @override
  Widget build(BuildContext context) {
    final words = LookWords(context);
    final sentence = sentenceOf(words.strings, change['said']) ?? words.said(change['kind']) ?? '';
    final names = listOf(change['names']);
    final said = [
      if (words.day(change['published_on']) case final day?)
        words('changes.published', {'day': day}),
      if (words.day(change['happened_on']) case final day?) words('changes.happened', {'day': day}),
      if (words.moment(change['seen_before_at']) case final moment?)
        words('changes.before', {'when': moment}),
      if (names.length > 1) words('changes.names', {'names': words.names(names)}),
    ];

    return FoldRow(
      name: sentenceRow(words.strings, sentence),
      state: stateNews(context, 'weight', change['weight'], usual: 'minor'),
      about: [
        if (onOpen != null && change['item'] != null)
          words('changes.at', {
            'name': isolated('${change['item']}'),
            'kind': words.said(change['watched']) ?? '',
          }),
        words('changes.observed', {'when': words.momentInRow(change['observed_at'])}),
        for (final doubt in rowsOf(change['doubts'])) ?words.said(doubt),
      ].join('\n'),
      beneath: tellsStep ? stepOf(words, change) : null,
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: PartsBelow(spacing: Space.one, [
          for (final one in said) Text(one, style: context.type.bodySmall),
          Wrap(
            spacing: Space.three,
            children: [
              WordLink.on(
                words.strings('strategy.parts.evidence.open'),
                onPressed: () => showEvidence(
                  context,
                  load: () => repository.evidenceOf(idOf(change['id'])),
                  what: sentence,
                ),
              ),
              if (onOpen case final open?)
                WordLink.on(words.strings('strategy.phone.look.itsPage'), onPressed: open),
            ],
          ),
        ]),
      ),
    );
  }
}
