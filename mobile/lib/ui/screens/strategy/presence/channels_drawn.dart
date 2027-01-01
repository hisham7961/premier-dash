/// What the pages of our channels draw: the weeks in which something was published, the days of the week it falls on, how
/// many posts show a reaction, and how people sound in the comments somebody brought.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/charts.dart' show Bead, Beads;
import '../parts/figures.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import 'presence_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    presenceSays(context, 'channels.$key', args);

int _count(Object? n) => (shareOf(n) ?? 0).toInt();

/// A channel of the profile that is not there or did not answer wants somebody. One whose network shows nothing to
/// strangers does not.
bool cannotBeOpened(Json channel) => lookOf(channel['state']).$2 == Signal.danger;

String weeksSaid(BuildContext context, Json rhythm) => _t(context, 'weeksOf', {
  'some': countOf(context, rhythm['weeks_with_a_post']),
  'of': countOf(context, rhythm['weeks']),
});

String pauseSaid(BuildContext context, Json rhythm) => rhythm['longest_pause_days'] == null
    ? Strings.of(context)('strategy.parts.notKnown')
    : presenceCounts(context, 'channels.pauseDays', rhythm['longest_pause_days']);

/// The last weeks of a channel side by side, lit for as many as had a post. The lit ones stand together, for nobody says
/// which they were. Hatched where nothing of it could be read, coral where it does not answer at all.
class WeekRun extends StatelessWidget {
  const WeekRun(this.rhythm, {super.key, this.high = 44, this.isBroken = false});

  final Json? rhythm;
  final double high;
  final bool isBroken;

  static const int _most = 16;

  @override
  Widget build(BuildContext context) {
    final all = _count(rhythm?['weeks']);
    final drawn = math.min(all, _most);
    final lit = all == 0 ? 0 : (_count(rhythm?['weeks_with_a_post']) / all * drawn).round();
    final corner = BorderRadius.circular(Corner.small);

    return ExcludeSemantics(
      child: SizedBox(
        height: high,
        child: drawn == 0
            ? Hatched(radius: corner, color: isBroken ? context.hues.coral.hue : null)
            : Row(
                spacing: Space.one,
                children: [
                  for (var n = 0; n < drawn; n++)
                    Expanded(
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          gradient: n < lit ? context.hues.teal.run() : null,
                          color: n < lit ? null : context.shades.line,
                          borderRadius: corner,
                        ),
                        child: const SizedBox.expand(),
                      ),
                    ),
                ],
              ),
      ),
    );
  }
}

/// Our channels under each other, each as the run of its weeks with how often it publishes. Those that speak stand first.
class ChannelRuns extends StatelessWidget {
  const ChannelRuns(this.channels, {super.key, this.grip, this.told, required this.open, this.way});

  final List<Json> channels;
  final Cuts? grip;

  /// The one whose reason stands on the next piece, and not here as well.
  final Json? told;
  final VoidCallback? Function(Json channel) open;

  /// To where the channels are kept, where no other piece leads there.
  final VoidCallback? way;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: _t(context, 'rhythm'),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          for (final one in channels) _channel(context, one),
          AboveGrip(
            grip,
            child: PartsBelow(spacing: Space.one, [
              Text(_t(context, 'weeksNote'), style: context.type.bodySmall),
              if (way != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(_t(context, 'toAssets'), onPressed: way!),
                ),
            ]),
          ),
        ],
      ),
    ),
  );

  Widget _channel(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final rhythm = mapOrNull(one['rhythm']);
    final figure = FigureSize.head.style(context).copyWith(height: 1);
    final why = one == told ? null : sentenceOf(strings, one['why_not_read']);

    return InkWell(
      onTap: open(one),
      borderRadius: BorderRadius.circular(Corner.inner),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                spacing: Space.three,
                children: [
                  Expanded(child: Text(nameOfPlace(strings, one), style: context.type.titleMedium)),
                  if (rhythm != null)
                    Text(
                      valueText(strings, rhythm['a_week']) ?? strings('strategy.parts.notKnown'),
                      style: figure,
                      strutStyle: StrutStyle.fromTextStyle(figure, forceStrutHeight: true),
                    ),
                ],
              ),
              Wrap(
                alignment: WrapAlignment.spaceBetween,
                spacing: Space.three,
                children: [
                  Text(_about(context, one), style: quiet),
                  if (rhythm != null) Text(_t(context, 'inTheMiddle'), style: quiet),
                ],
              ),
            ],
          ),
          WeekRun(rhythm, isBroken: cannotBeOpened(one)),
          Text(
            rhythm == null
                ? [_t(context, 'unread'), ?why].join('. ')
                : [
                    beside(strings, [
                      '${_t(context, 'weeks')}: ${weeksSaid(context, rhythm)}',
                      amidLine(_t(context, 'lastOn', {'day': dayOf(context, rhythm['last_on'])})),
                    ]),
                    // Read once and not any more: what is drawn is of then.
                    ?why,
                  ].join('\n'),
            style: quiet,
          ),
        ],
      ),
    );
  }
}

/// The network, and how the last look went where that was not as usual.
String _about(BuildContext context, Json channel) {
  final strings = Strings.of(context);
  final (look, kind) = lookOf(channel['state']);

  return beside(strings, [
    ?codedOf(strings, channel['kind']),
    if (kind != Signal.positive) amidLine(presenceSays(context, 'looks.$look')),
  ]);
}

/// A channel nothing could be read of: what went wrong, at which address and when, and what can be done. Lime where this
/// reader may have it looked at, or may put its address right.
class ChannelShut extends StatelessWidget {
  const ChannelShut(
    this.channel, {
    super.key,
    required this.reader,
    this.grip,
    this.isItsPage = false,
  });

  final Json channel;
  final PresenceReader reader;
  final Cuts? grip;

  /// On the page of the channel itself its name and its address stand above, and it can be looked at again.
  final bool isItsPage;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final assets = reader.tap(context, '/strategy/assets');
    final open = reader.tap(context, '/strategy/channels?channel=${channel['id']}');
    final isBroken = cannotBeOpened(channel);
    final moment = channel['tried_at'];
    final address = webAddress(channel['address']);
    final why =
        sentenceOf(strings, channel['why_not_read']) ??
        presenceSays(context, 'looks.${lookOf(channel['state']).$1}');

    return Tile(
      rank: reader.mayManage && (isBroken || isItsPage) ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(
            grip,
            child: Text(
              _t(context, isBroken ? 'broken' : 'unread'),
              style: context.type.titleSmall,
            ),
          ),
          LargeSentence(
            isItsPage
                ? why
                : beside(strings, [
                    nameOfPlace(strings, channel),
                    ?codedOf(strings, channel['kind']),
                  ]),
            style: context.type.titleLarge,
          ),
          PartsBelow(spacing: 0, [
            if (!isItsPage) Text(why, style: context.type.bodyLarge),
            if (!isItsPage && address != null) AddressLine(address),
            if (moment is String)
              Text(
                '${_t(context, 'tried')}: ${isolated(formatsOf(context).momentInList(moment))}',
                style: context.type.bodySmall,
              ),
          ]),
          if (isItsPage && reader.mayManage)
            ActBar(first: lookNow(context, reader, channel['id']))
          else if (!isItsPage && assets != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                _t(context, 'toAssets'),
                // The signal is for a step this reader can take.
                kind: reader.mayManage ? ActKind.main : ActKind.usual,
                after: Signs.onward,
                onPressed: assets,
              ),
            ),
          if (isItsPage && isBroken && assets != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(_t(context, 'toAssets'), onPressed: assets),
            )
          else if (!isItsPage && open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(presenceSays(context, 'phone.openChannel'), onPressed: open),
            ),
        ]),
      ),
    );
  }
}

/// One channel: how many posts a week, over the days of the week they fall on.
class ChannelLead extends StatelessWidget {
  const ChannelLead(this.channel, {super.key, this.grip});

  final Json channel;
  final Cuts? grip;

  /// A channel nobody could open may still have posts out of a table that was brought, and they stand under this on the same
  /// page: then it is how often it posts that is not known, and not the posts.
  String _withoutRhythm(BuildContext context) =>
      rowsOf(channel['reactions']).any((one) => _count(one['of']) > 0)
      ? '${_t(context, 'inTheMiddle')}: ${amidLine(Strings.of(context)('strategy.parts.notKnown'))}'
      : _t(context, 'noPosts');

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: nameOfPlace(Strings.of(context), channel),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall;
        final rhythm = mapOrNull(channel['rhythm']);

        return PartsBelow(spacing: Space.four, [
          PartsBelow(spacing: 0, [
            Text(_about(context, channel), style: quiet),
            if (webAddress(channel['address']) case final address?) AddressLine(address),
          ]),
          if (rhythm == null) ...[
            WeekRun(null, high: 72, isBroken: cannotBeOpened(channel)),
            AboveGrip(grip, child: Text(_withoutRhythm(context), style: context.type.titleLarge)),
          ] else ...[
            PartsBelow(spacing: 0, [
              Text(
                valueText(strings, rhythm['a_week']) ?? strings('strategy.parts.notKnown'),
                style: FigureSize.lead.style(context),
              ),
              Text(_t(context, 'inTheMiddle'), style: quiet),
            ]),
            _week(context, mapOf(rhythm['weekdays'])),
            AboveGrip(grip, isRead: true, child: SaidLines(rhythm['said'])),
          ],
        ]);
      },
    ),
  );

  /// The server counts the days from Monday, which is 1, to Sunday, which is 7.
  static Widget _week(BuildContext context, Json counts) {
    final strings = Strings.of(context);
    final most = counts.values.map(_count).fold(1, math.max);

    return InHue(
      (hues) => hues.teal,
      child: WeekShares(says: _t(context, 'weekdays'), [
        for (var day = 1; day <= 7; day++)
          if ((strings('weekday.${day % 7}'), _count(counts['$day'])) case (final name, final n))
            WeekShare(
              name,
              // Arabic has no short form of its days that a reader would know: the bare name without its article is one.
              strings.isArabic ? name.replaceFirst('ال', '') : name.substring(0, 3),
              // A day without a post is bare and says no nought.
              n == 0 ? '' : countOf(context, n),
              n / most,
            ),
      ]),
    );
  }
}

/// When it last spoke and how long it was ever silent, with having it looked at now.
class LastPost extends StatelessWidget {
  const LastPost(this.channel, {super.key, required this.reader, this.grip});

  final Json channel;
  final PresenceReader reader;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final rhythm = mapOf(channel['rhythm']);

    return Tile(
      rank: reader.mayManage ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: Text(_t(context, 'lastPost'), style: context.type.titleSmall)),
          PartsBelow(spacing: 0, [
            Text(
              dayOf(context, rhythm['last_on']) ?? Strings.of(context)('strategy.parts.notKnown'),
              style: FigureSize.head.words(context),
            ),
            Text(
              '${_t(context, 'pause')}: ${pauseSaid(context, rhythm)}',
              style: context.type.bodyMedium,
            ),
            // Read once and not any more: the days above are of then.
            if (sentenceOf(Strings.of(context), channel['why_not_read']) case final why?)
              ProseText(why, style: context.type.bodyMedium),
          ]),
          if (reader.mayManage) ActBar(first: lookNow(context, reader, channel['id'])),
        ]),
      ),
    );
  }
}

/// What its posts are about and of which form, a dot for each post, and in how many of its weeks there was one.
class WhatItPublishes extends StatelessWidget {
  const WhatItPublishes(this.rhythm, {super.key, required this.called});

  final Json rhythm;
  final Object? called;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offers = namesOf(
      context,
      calledOf(strings, mapOf(rhythm['offers']).keys.toList(), called),
    );

    return RowPanel(
      title: presenceSays(context, 'phone.publishes'),
      children: [
        EntryRow(name: _t(context, 'posts'), figureText: countOf(context, rhythm['posts'])),
        EntryRow(
          name: _t(context, 'weeks'),
          figureText: weeksSaid(context, rhythm),
          beneath: WeekRun(rhythm, high: Space.four),
        ),
        _kinds(context, 'topics', rhythm['topics']),
        _kinds(context, 'formats', rhythm['formats']),
        if (offers != null) EntryRow(name: _t(context, 'shown'), about: offers),
      ],
    );
  }

  /// One kind alone is a word beside its name. Several are dots in their hues.
  Widget _kinds(BuildContext context, String family, Object? counts) {
    final all = [
      for (final MapEntry(:key, :value) in mapOf(counts).entries)
        if (_count(value) > 0) (presenceSays(context, '$family.$key'), _count(value)),
    ]..sort((one, other) => other.$2.compareTo(one.$2));

    return EntryRow(
      name: _t(context, family),
      figureText: all.length == 1
          ? all.single.$1
          : all.isEmpty
          ? Strings.of(context)('strategy.parts.notKnown')
          : null,
      beneath: all.length < 2
          ? null
          : PartsBelow(spacing: Space.two, [
              CountDots(says: _t(context, family), [
                for (final (at, (name, n)) in all.indexed)
                  (name, n, (hues) => hues.series[at % hues.series.length]),
              ]),
              Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  for (final (at, (name, n)) in all.indexed)
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.two,
                      children: [
                        Beads(size: Space.three, [
                          (context.hues.series[at % context.hues.series.length], Bead.done),
                        ]),
                        Flexible(
                          child: Text(
                            '$name ${isolated(countOf(context, n))}',
                            style: context.type.bodySmall,
                          ),
                        ),
                      ],
                    ),
                ],
              ),
            ]),
    );
  }
}

/// The reactions that are shown to anybody: the post in the middle, and a dot for each post that shows it at all.
class ReactionsShown extends StatelessWidget {
  const ReactionsShown(this.reactions, {super.key});

  final List<Json> reactions;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (reactions.isEmpty) {
      return Tile(title: _t(context, 'reactions'), child: ProseText(_t(context, 'noReactions')));
    }
    String told(Json one) => [
      presenceSays(context, 'formats.${one['format']}'),
      ?sentenceOf(strings, one['said']),
    ].join(': ');
    final hidden = {
      for (final one in reactions)
        if (one['middle'] == null) told(one),
    };

    return RowPanel(
      title: _t(context, 'reactions'),
      about: _t(context, 'reactionsSubtitle'),
      // Why one is hidden is mostly the same for all that are; where it is not, each says its own.
      foot: hidden.length == 1 ? Text(hidden.single, style: context.type.bodySmall) : null,
      children: [
        for (final one in reactions)
          EntryRow(
            name: presenceSays(context, 'metrics.${one['metric']}'),
            // A count that is hidden is unknown.
            figureText: countOf(context, one['middle']),
            under: one['middle'] == null ? null : _t(context, 'middle'),
            about: [
              if (one['middle'] != null || hidden.length > 1) told(one),
              if (dayOf(context, one['read_on']) case final day?) '${_t(context, 'readOn')}: $day',
            ].join('\n'),
            beneath: one['middle'] == null || _count(one['of']) > 24
                ? null
                : Beads(size: Space.three, [
                    for (var n = 0; n < _count(one['of']); n++)
                      n < _count(one['shown_on'])
                          ? (context.hues.sky, Bead.done)
                          : (null, Bead.ahead),
                  ]),
          ),
      ],
    );
  }
}

/// One channel among those of confirmed competitors on the same network. A reaction stands beside ours only where the
/// server says that the two compare; elsewhere it says that too few posts show it.
class ChannelBeside extends StatelessWidget {
  const ChannelBeside(this.channel, {super.key});

  final Json channel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final peers = rowsOf(channel['beside_peers']);
    if (peers.isEmpty) {
      return Tile(title: _t(context, 'beside'), child: ProseText(_t(context, 'noPeer')));
    }
    final notKnown = strings('strategy.parts.notKnown');
    // Who was never read through has no lane, and is named once under all of them.
    final read = [
      for (final peer in peers)
        if (mapOrNull(peer['rhythm']) != null || rowsOf(peer['reactions']).isNotEmpty) peer,
    ];
    final unread = [
      for (final peer in peers)
        if (!read.contains(peer)) nameOfPlace(strings, peer),
    ];
    Json? sameOf(Json peer, Json ours) =>
        rowsOf(peer['reactions'])
            .where((one) => one['format'] == ours['format'] && one['metric'] == ours['metric'])
            .firstOrNull;

    Widget measure(
      String name,
      String? Function(Json rhythm) said,
      num? Function(Json rhythm) at, {
      num? most,
    }) {
      T? of<T>(Json one, T? Function(Json rhythm) told) => switch (mapOrNull(one['rhythm'])) {
        final rhythm? => told(rhythm),
        null => null,
      };

      return _LanesBeside(name, most: most, [
        for (final one in [channel, ...read])
          (
            name: one == channel ? _t(context, 'ours') : nameOfPlace(strings, one),
            value: of(one, at),
            said: of(one, said) ?? notKnown,
            about: null,
          ),
      ]);
    }

    Widget reaction(Json ours) => _LanesBeside(
      presenceSays(context, 'metrics.${ours['metric']}'),
      about: beside(strings, [
        presenceSays(context, 'formats.${ours['format']}'),
        amidLine(_t(context, 'middle')),
      ]),
      [
        (
          name: _t(context, 'ours'),
          value: shareOf(ours['middle']),
          said: countOf(context, ours['middle']),
          about: sentenceOf(strings, ours['said']),
        ),
        for (final peer in read)
          if (sameOf(peer, ours) case final row)
            (
              name: nameOfPlace(strings, peer),
              value: row?['compares'] == true ? shareOf(row?['middle']) : null,
              said: row?['compares'] == true ? countOf(context, row?['middle']) : notKnown,
              about: row?['compares'] == true
                  ? sentenceOf(strings, row?['said'])
                  : _t(context, 'tooFew'),
            ),
      ],
    );

    return PartsBelow(spacing: Space.two, [
      RowPanel(
        title: _t(context, 'beside'),
        about: _t(context, 'besideSubtitle'),
        foot: unread.isEmpty
            ? null
            : Text('$notKnown: ${unread.map(isolated).join(strings.isArabic ? '، ' : ', ')}'),
        children: [
          measure(
            _t(context, 'inTheMiddle'),
            (rhythm) => valueText(strings, rhythm['a_week']),
            (rhythm) => shareOf(rhythm['a_week']),
          ),
          measure(
            _t(context, 'weeks'),
            (rhythm) => weeksSaid(context, rhythm),
            (rhythm) => _count(rhythm['weeks_with_a_post']) / math.max(1, _count(rhythm['weeks'])),
            most: 1,
          ),
          measure(
            _t(context, 'pause'),
            (rhythm) => pauseSaid(context, rhythm),
            (rhythm) => shareOf(rhythm['longest_pause_days']),
          ),
          for (final ours in rowsOf(channel['reactions']))
            if (peers.any((peer) => sameOf(peer, ours)?['compares'] == true)) reaction(ours),
          _TopicsBeside([
            for (final one in [channel, ...read])
              (
                one == channel ? _t(context, 'ours') : nameOfPlace(strings, one),
                mapOf(mapOf(one['rhythm'])['topics']),
              ),
          ]),
        ],
      ),
      RowPanel(
        title: presenceSays(context, 'site.readOf'),
        children: [
          for (final peer in peers)
            EntryRow(
              name: nameOfPlace(strings, peer),
              about: switch ((
                dayOf(context, peer['read_at']),
                sentenceOf(strings, peer['why_not_read']),
              )) {
                (final day?, final why) => [
                  strings('strategy.parts.fresh.asOf', {'day': day}),
                  ?why,
                ].join('\n'),
                (null, final why) => why ?? presenceSays(context, 'looks.never'),
              },
              beneath: switch (webAddress(peer['address'])) {
                final address? => AddressLine(address),
                null => null,
              },
            ),
        ],
      ),
    ]);
  }
}

/// One channel on a measure: ours first, then theirs by name.
typedef _OnLane = ({String name, num? value, String said, String? about});

/// One measure, a lane for each channel under the other on one scale, so that the eye sees who is ahead and by how much.
class _LanesBeside extends StatelessWidget {
  const _LanesBeside(this.name, this.lanes, {this.about, this.most});

  final String name;
  final String? about;
  final List<_OnLane> lanes;
  final num? most;

  @override
  Widget build(BuildContext context) {
    final all = most ?? lanes.map((one) => one.value).nonNulls.fold<num>(0, math.max);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.three),
      child: PartsBelow(spacing: Space.three, [
        PartsBelow(spacing: 0, [
          Semantics(header: true, child: Text(name, style: context.type.titleSmall)),
          if (about case final about?) Text(about, style: context.type.bodySmall),
        ]),
        for (final (at, one) in lanes.indexed)
          MergeSemantics(
            child: PartsBelow(spacing: Space.one, [
              NameAndFigure(
                least: 0,
                way: Directionality.of(context),
                children: [
                  Text(
                    isolated(one.name),
                    style: at == 0 ? context.type.labelLarge : context.type.bodyMedium,
                  ),
                  Text(
                    one.said,
                    style: one.value == null ? context.type.bodySmall : context.type.labelLarge,
                  ),
                ],
              ),
              Bullet(
                value: one.value?.toDouble(),
                of: all == 0 ? 1 : all.toDouble(),
                color: at == 0 ? context.hues.teal.hue : context.shades.text3,
                high: Space.two,
              ),
              if (one.about case final about?) Text(about, style: context.type.bodySmall),
            ]),
          ),
      ]),
    );
  }
}

/// What each channel speaks of: its posts as one band, a topic in the same hue on every one of them.
class _TopicsBeside extends StatelessWidget {
  const _TopicsBeside(this.channels);

  final List<(String, Json)> channels;

  @override
  Widget build(BuildContext context) {
    final series = context.hues.series;
    final topics = {for (final (_, held) in channels) ...held.keys}.toList();
    HueStep hueOf(String topic) => series[topics.indexOf(topic) % series.length];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.three),
      child: PartsBelow(spacing: Space.three, [
        Semantics(header: true, child: Text(_t(context, 'topics'), style: context.type.titleSmall)),
        for (final (at, (name, held)) in channels.indexed)
          MergeSemantics(
            child: PartsBelow(spacing: Space.one, [
              Text(
                isolated(name),
                style: at == 0 ? context.type.labelLarge : context.type.bodyMedium,
              ),
              if (held.isEmpty)
                Text(Strings.of(context)('strategy.parts.notKnown'), style: context.type.bodySmall)
              else ...[
                Row(
                  spacing: 2,
                  children: [
                    for (final MapEntry(key: topic, value: n) in held.entries)
                      if (_count(n) > 0)
                        Expanded(
                          flex: _count(n),
                          child: Container(
                            height: Space.two,
                            decoration: bead(context, hueOf(topic).hue),
                          ),
                        ),
                  ],
                ),
                Wrap(
                  spacing: Space.four,
                  children: [
                    for (final MapEntry(key: topic, value: n) in held.entries)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.two,
                        children: [
                          Beads(size: Space.three, [(hueOf(topic), Bead.done)]),
                          Flexible(
                            child: Text(
                              '${presenceSays(context, 'topics.$topic')} ${isolated(countOf(context, n))}',
                              style: context.type.bodySmall,
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ],
            ]),
          ),
      ]),
    );
  }
}

/// From where a table came, over which days, and who brought it.
List<String> originOf(BuildContext context, Json one) => [
  _t(context, 'from', {'from': isolated('${one['taken_from']}')}),
  ?daysTold(Strings.of(context), {'start': one['days_from'], 'end': one['days_to']}),
  _t(context, 'broughtBy', {
    'name': one['brought_by'] == null
        ? Strings.of(context)('strategy.parts.notKnown')
        : isolated('${one['brought_by']}'),
    'day': dayOf(context, one['brought_at']),
  }),
];

/// Its lines and its columns that could not be read.
List<String> problemsOf(BuildContext context, Json one) {
  final left = [for (final name in listOf(one['left_out'])) isolated('$name')];

  return [
    for (final problem in rowsOf(one['problems']))
      _t(context, 'lineNote', {
        'n': countOf(context, problem['line']),
        'said': sentenceOf(Strings.of(context), problem['said']),
      }),
    if (left.isNotEmpty) _t(context, 'leftOut', {'names': formatsOf(context).list(left)}),
  ];
}

/// The statistics somebody exported from the account and brought, and what stays unknown without them. Two tables are
/// never added together.
class BroughtFigures extends StatelessWidget {
  const BroughtFigures(this.channel, {super.key, required this.mayPrepare});

  final Json channel;
  final bool mayPrepare;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final own = mapOrNull(channel['own_statistics']);
    final unknown = [
      for (final one in rowsOf(channel['not_known'])) ?sentenceOf(strings, one['said']),
    ];
    final without = [
      if (unknown.isNotEmpty)
        _t(context, 'notKnownWithout', {'names': formatsOf(context).list(unknown)}),
      if (mayPrepare) presenceSays(context, 'phone.statsOnTheWeb'),
    ];
    if (own == null) {
      return Tile(
        title: _t(context, 'own'),
        about: _t(context, 'ownSubtitle'),
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.two, [
            Text(_t(context, 'noOwn'), style: context.type.titleMedium),
            for (final line in without) Text(line, style: context.type.bodySmall),
          ]),
        ),
      );
    }
    String over(Json one) => one['is_the_last'] == true
        ? _t(context, 'lastValue')
        : '${_t(context, 'counted')}: ${presenceCounts(context, 'channels.days', one['days'])}';
    final totals = rowsOf(own['totals']);
    final spans = {for (final one in totals) over(one)};

    return RowPanel(
      title: _t(context, 'own'),
      about: _t(context, 'ownSubtitle'),
      foot: PartsBelow(spacing: Space.one, [
        for (final line in [
          // Over how many days all of them were counted, where it is the same for all.
          if (spans.length == 1) spans.single,
          ...originOf(context, own),
          ...problemsOf(context, own),
          ...without,
        ])
          ProseText(line, style: context.type.bodySmall),
      ]),
      children: [
        for (final one in totals)
          EntryRow(
            name: codedOf(strings, one) ?? '',
            figureText:
                figureOf(strings, one['value'], one['currency']) ??
                strings('strategy.parts.notKnown'),
            about: spans.length == 1 ? null : over(one),
          ),
      ],
    );
  }
}

/// What people wrote, in sum and by language: how they sound as one band, what they speak of as bars, with how many were
/// read and how sure that makes it. No comment and nobody's name is here.
class WhatPeopleWrite extends StatelessWidget {
  const WhatPeopleWrite(this.feedback, {super.key});

  final List<Json> feedback;

  static List<Json> _byCount(Object? all) => [
    for (final one in rowsOf(all))
      if (_count(one['count']) > 0) one,
  ]..sort((one, other) => shareOf(other['count'])!.compareTo(shareOf(one['count'])!));

  @override
  Widget build(BuildContext context) => feedback.isEmpty
      ? Tile(title: _t(context, 'voices'), child: ProseText(_t(context, 'noVoices')))
      : PartsBelow(spacing: Space.two, [
          for (final (at, one) in feedback.indexed)
            Tile(
              title: at == 0 ? _t(context, 'voices') : null,
              about: at == 0 ? _t(context, 'voicesSubtitle') : null,
              child: Builder(builder: (context) => _language(context, one)),
            ),
        ]);

  Widget _language(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final (tones, themes) = (_byCount(one['tone']), _byCount(one['themes']));
    final hues = context.hues;

    return PartsBelow(spacing: Space.three, [
      PartsBelow(spacing: 0, [
        Text(
          _t(context, 'voicesOf', {
            'language': codedOf(strings, one['language']),
            'sample': presenceCounts(context, 'channels.sample', one['sample']),
          }),
          style: context.type.titleMedium,
        ),
        if (one['rating'] != null)
          Text(
            _t(context, 'rated', {
              'value': valueText(strings, one['rating']),
              'of': valueText(strings, one['rating_of']),
              'n': countOf(context, one['with_rating']),
            }),
            style: context.type.bodySmall,
          ),
      ]),
      if (tones.isNotEmpty) ...[
        Text(_t(context, 'tone'), style: context.type.labelMedium),
        Parts(says: _t(context, 'tone'), measure: const Measure(unit: '%'), [
          for (final tone in tones)
            (
              codedOf(strings, tone) ?? '',
              Decimal.tryParse('${tone['percent']}'),
              switch (tone['value']) {
                'good' => hues.teal.hue,
                'bad' => hues.coral.hue,
                _ => hues.mute.hue,
              },
            ),
        ]),
      ],
      if (themes.isNotEmpty) ...[
        Text(_t(context, 'themes'), style: context.type.labelMedium),
        for (final theme in themes)
          PartsBelow(spacing: Space.one, [
            Text(
              _t(context, 'themeIs', {
                'label': codedOf(strings, theme),
                'share': shareText(theme['percent']),
                'bad': countOf(context, theme['bad']),
              }),
              style: context.type.bodyMedium,
            ),
            ExcludeSemantics(
              child: Bullet(
                value: (shareOf(theme['percent']) ?? 0).toDouble(),
                of: 100,
                color: hues.orchid.hue,
                high: Space.two,
              ),
            ),
          ]),
      ],
      if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
    ]);
  }
}
