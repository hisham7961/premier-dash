/// The gaps by their kind, the first that waits for an answer, a gap as a row, and what one of them is judged by.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart' show Formats;
import '../../../../models/json.dart' show mapOrNull;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/primitives.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/charts.dart' show Bead, Beads, PlaceOverDays;
import '../parts/coded.dart';
import '../parts/former.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow, beside;
import 'market_desk.dart';

String gapName(MarketDesk desk, Json one) =>
    inLanguage(desk.strings, one['subject'], one['subject_ar']) ?? '';

/// The one mark of a gap: a ring while nobody has judged it, full where it is confirmed, faint where it was set aside.
(HueStep, Bead) markOfGap(BuildContext context, String state) => switch (state) {
  'confirmed' => (context.hues.teal, Bead.done),
  'suggested' => (context.hues.amber, Bead.ahead),
  _ => (context.hues.petrol, Bead.done),
};

/// The gaps under their kinds, in the order in which the server names them.
Map<String, List<Json>> gapsByKind(List<Json> rows) {
  final kinds = <String, List<Json>>{};
  for (final one in rows) {
    (kinds[wordOf(one['kind'])] ??= []).add(one);
  }

  return kinds;
}

/// The first of what is said on one side of a gap, or that nobody said anything there.
String sideOf(MarketDesk desk, Json one, String side) => desk.says(
  desk.t('gap.$side'),
  sentencesOf(desk.strings, one[side]).firstOrNull ?? desk.t('gap.${side}Unknown'),
);

/// A bead for each gap in the lane of its kind: a ring while nobody has judged it, full where it is confirmed, faint where
/// it was set aside. A lane narrows the list to its kind.
class GapLanes extends StatelessWidget {
  const GapLanes(
    this.kinds, {
    super.key,
    required this.desk,
    required this.isWhole,
    required this.onKind,
    this.grip,
  });

  final Map<String, List<Json>> kinds;
  final MarketDesk desk;

  /// All that the list holds are here. Before that nothing is counted.
  final bool isWhole;
  final void Function(String kind) onKind;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    title: desk.t('gaps.title'),
    about: desk.t('gaps.subtitle'),
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final states = <String, Json>{
          for (final some in kinds.values)
            for (final one in some) wordOf(one['state']): one,
        };

        return PartsBelow(spacing: Space.two, [
          for (final MapEntry(key: kind, value: some) in kinds.entries)
            kit.EntryRow(
              name: desk.label(some.first['kind']) ?? '',
              figureText: isWhole ? desk.count(some.length) : null,
              beneath: Beads(size: 14, [
                for (final one in some) markOfGap(context, wordOf(one['state'])),
              ]),
              onTap: kinds.length > 1 ? () => onKind(kind) : null,
            ),
          AboveGrip(
            grip,
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final MapEntry(key: state, value: one) in states.entries)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.one,
                    children: [
                      Beads(size: 12, [markOfGap(context, state)]),
                      Flexible(
                        child: Text(desk.label(one['state']) ?? '', style: context.type.bodySmall),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        ]);
      },
    ),
  );
}

/// The first gap nobody has judged, with all its row would say, for it is not in the list again. It is judged on its own
/// page, one press away.
class FirstGap extends StatelessWidget {
  const FirstGap(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final MarketDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: desk.mayJudge ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.two, [
        BesideGrip(
          grip,
          child: Text(desk.label(one['state']) ?? '', style: context.type.titleSmall),
        ),
        MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.25,
          child: NameText(isolated(gapName(desk, one)), style: context.type.titleLarge),
        ),
        Text(
          beside(desk.strings, [
            desk.label(one['kind']) ?? '',
            if (one['market'] != null) desk.name(one['market']),
          ]),
          style: context.type.bodySmall,
        ),
        for (final side in const ['asked', 'against']) ProseText(sideOf(desk, one, side)),
        Text(GapRow.seen(desk, one), style: context.type.bodySmall),
        if (desk.tap(context, '/strategy/gaps?gap=${one['id']}') case final open?)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.on(desk.t('phone.openGap'), onPressed: open),
          ),
      ]),
    ),
  );
}

/// The gaps of one kind. What all of them say alike stands once under the name of the kind.
class GapsOfKind extends StatelessWidget {
  const GapsOfKind(this.gaps, {super.key, required this.desk});

  final List<Json> gaps;
  final MarketDesk desk;

  @override
  Widget build(BuildContext context) {
    final shared = gaps.length < 2
        ? const <String>{}
        : gaps
              .map((one) => GapRow.linesOf(desk, one).toSet())
              .reduce((one, other) => one.intersection(other));

    return RowPanel(
      title: desk.label(gaps.first['kind']),
      about: shared.isEmpty ? null : shared.join('\n'),
      children: [for (final one in gaps) GapRow(one, desk: desk, said: shared)],
    );
  }
}

/// A gap: its name, where, how it stands, and what of its two sides the others of its kind do not say as well.
class GapRow extends StatelessWidget {
  const GapRow(this.one, {super.key, required this.desk, required this.said});

  final Json one;
  final MarketDesk desk;

  /// Said once for all of them already.
  final Set<String> said;

  /// What speaks against it stands in the list as well, as large as what speaks for it.
  static List<String> linesOf(MarketDesk desk, Json one) => [
    _standing(desk, one),
    sideOf(desk, one, 'asked'),
    sideOf(desk, one, 'against'),
    seen(desk, one),
  ];

  static String _standing(MarketDesk desk, Json one) => desk.label(one['state']) ?? '';

  static String seen(MarketDesk desk, Json one) =>
      desk.says(desk.t('gaps.lastSeen'), desk.day(one['last_seen_on']));

  @override
  Widget build(BuildContext context) {
    final standing = _standing(desk, one), lastSeen = seen(desk, one);
    final own = [
      for (final line in linesOf(desk, one))
        if (!said.contains(line) && line != lastSeen && line != standing) line,
    ];
    final differs = beside(
      desk.strings,
      amidLines([
        if (!said.contains(standing)) standing,
        if (one['market'] != null) isolated(desk.name(one['market'])),
        if (!said.contains(lastSeen)) lastSeen,
      ]),
    );
    final (hue, bead) = markOfGap(context, wordOf(one['state']));

    return kit.EntryRow(
      name: isolated(gapName(desk, one)),
      lead: Beads(size: 12, [(hue, bead)]),
      about: differs.isEmpty ? null : differs,
      beneath: own.isEmpty ? null : quietly(context, own),
      onTap: desk.tap(context, '/strategy/gaps?gap=${one['id']}'),
      goesOn: true,
    );
  }
}

/// A side of a gap under its name, all that is said there, or that nobody said anything.
class GapSide extends StatelessWidget {
  const GapSide(this.one, this.side, {super.key, required this.desk});

  final Json one;
  final String side;
  final MarketDesk desk;

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: Space.one, [
    Text(desk.t('gap.$side'), style: context.type.titleSmall),
    if (sentencesOf(desk.strings, one[side]).isEmpty)
      ProseText(desk.t('gap.${side}Unknown'), style: context.type.bodySmall)
    else
      SaidLines(one[side]),
  ]);
}

/// What is missing, who asks for it held against what speaks against it, and the place itself over its days.
class GapLead extends StatelessWidget {
  const GapLead(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final MarketDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    title: desk.label(one['kind']),
    about: one['market'] == null ? null : desk.name(one['market']),
    child: Builder(
      builder: (context) {
        final small = context.type.bodySmall;
        final from = DateTime.tryParse('${one['first_seen_on']}');
        final to = DateTime.tryParse('${one['last_seen_on']}');
        final today = DateUtils.dateOnly(Formats.toBusiness(DateTime.now()));
        final (hue, bead) = markOfGap(context, wordOf(one['state']));
        String day(Object? day) => isolated(desk.formats.dayInList('$day'));

        return PartsBelow(spacing: Space.four, [
          MediaQuery.withClampedTextScaling(
            maxScaleFactor: 1.25,
            child: NameText(isolated(gapName(desk, one)), style: context.type.headlineSmall),
          ),
          GapSide(one, 'asked', desk: desk),
          GapSide(one, 'against', desk: desk),
          if (from != null && to != null)
            PartsBelow(spacing: Space.one, [
              PlaceOverDays(
                from: from,
                to: to,
                today: today,
                hue: hue,
                isOpen: bead == Bead.ahead,
                says: desk.t('gap.seenFrom', {
                  'from': desk.day(one['first_seen_on']),
                  'to': desk.day(one['last_seen_on']),
                }),
              ),
              ExcludeSemantics(
                child: Wrap(
                  textDirection: TextDirection.ltr,
                  alignment: WrapAlignment.spaceBetween,
                  spacing: Space.three,
                  children: [
                    Text(day(one['first_seen_on']), style: small),
                    if (to.isAfter(from)) Text(day(one['last_seen_on']), style: small),
                    if (!PlaceOverDays.isSeen(to, today))
                      Text(desk.strings('range.today'), style: small),
                  ],
                ),
              ),
            ]),
          AboveGrip(
            grip,
            child: switch (desk.label(one['found_by'])) {
              final by? => Text(desk.says(desk.t('gap.foundBy'), by), style: small),
              null => null,
            },
          ),
        ]);
      },
    ),
  );
}

/// How a gap stands, how sure it is, what was said to it before, and the word on it: lime while it waits for this reader.
class GapWord extends StatelessWidget {
  const GapWord(this.one, {super.key, required this.desk, this.acts, this.grip});

  final Json one;
  final MarketDesk desk;
  final Widget? acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: acts != null && wordOf(one['state']) == 'suggested' ? Rank.signal : Rank.usual,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => PartsBelow(spacing: Space.three, [
        BesideGrip(
          grip,
          child: Text(desk.label(one['state']) ?? '', style: context.type.titleMedium),
        ),
        if (desk.byAndAt(one['decided_by'], one['decided_at']) case final by?)
          Text(by, style: context.type.bodySmall),
        if (one['decided_because'] case final String why) QuoteText(why),
        if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
        PartsBelow(spacing: 0, [?acts, FormerAnswers(one['answered_before'])]),
      ]),
    ),
  );
}

/// What others offer already and what we could: the answer to the gap in one piece.
class GapAnswer extends StatelessWidget {
  const GapAnswer(this.one, {super.key, required this.desk});

  final Json one;
  final MarketDesk desk;

  @override
  Widget build(BuildContext context) => Tile(
    child: PartsBelow(spacing: Space.four, [
      for (final side in const ['could', 'offered']) GapSide(one, side, desk: desk),
    ]),
  );
}
