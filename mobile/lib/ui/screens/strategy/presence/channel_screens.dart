/// Our channels as anybody sees them: how often each publishes and which reactions are shown, or why what it
/// shows is not known. Nothing is posted, answered or followed from here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/figures.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'presence_words.dart';

class ChannelsScreen extends StatelessWidget {
  const ChannelsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.channels',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
        ListNote(presenceSays(context, 'channels.subtitle')),
        AsyncSection<Json>(
          rows: 4,
          panel: true,
          load: reader.repository.channels,
          builder: (context, answer) => _list(context, reader, rowsOf(answer['data'])),
        ),
      ];
    },
  );

  Widget _list(BuildContext context, PresenceReader reader, List<Json> channels) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);
    final assets = reader.tap(context, '/strategy/assets');
    if (channels.isEmpty) {
      return NoteBox(
        lines: [t('none')],
        action: assets == null ? null : LinkLine(t('toAssets'), assets),
      );
    }

    return RowsCard(
      title: presenceSays(context, 'home.channels'),
      most: 20,
      rows: [
        for (final one in channels)
          RowTile(
            title: nameOfPlace(strings, one),
            chips: [lookChip(context, one['state'])],
            lines: [
              codedOf(strings, one['kind']),
              switch (mapOrNull(one['rhythm'])) {
                final rhythm? =>
                  '${t('aWeek', {'n': valueText(strings, rhythm['a_week'])})}. '
                      '${t('lastOn', {'day': dayOf(context, rhythm['last_on'])})}',
                null => t('unread'),
              },
              sentenceOf(strings, one['why_not_read']),
            ],
            onTap: reader.tap(context, '/strategy/channels?channel=${one['id']}'),
          ),
      ],
    );
  }
}

class ChannelScreen extends StatefulWidget {
  const ChannelScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final Map<String, String> at;

  @override
  State<ChannelScreen> createState() => _ChannelScreenState();
}

class _ChannelScreenState extends State<ChannelScreen> {
  static const _tabs = ['rhythm', 'beside', 'own', 'voices', 'postsOf'];
  late String _tab = _tabs.contains(widget.at['tab']) ? widget.at['tab']! : _tabs.first;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.channels',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.channel(widget.id),
          builder: (context, answer) {
            final channel = mapOf(answer['data']);

            return PartsBelow([
              _head(context, reader, channel),
              CenterTabs(
                tabs: [for (final tab in _tabs) (tab, presenceSays(context, 'channels.$tab'))],
                value: _tab,
                onChanged: (tab) => setState(() => _tab = tab),
              ),
              KeyedSubtree(
                key: ValueKey(_tab),
                child: switch (_tab) {
                  'beside' => _Beside(channel),
                  'own' => _Statistics(reader, channel: channel),
                  'voices' => _Voices(rowsOf(channel['feedback'])),
                  'postsOf' => _Posts(reader, channel: channel),
                  _ => _Rhythm(channel, called: mapOf(answer['meta'])['called']),
                },
              ),
            ]);
          },
        ),
      ];
    },
  );

  Widget _head(BuildContext context, PresenceReader reader, Json channel) {
    final strings = Strings.of(context);

    return SectionCard(
      title: nameOfPlace(strings, channel),
      subtitle: codedOf(strings, channel['kind']),
      child: PartsBelow(spacing: 6, [
        if (webAddress(channel['address']) case final address?) AddressLine(address),
        Wrap(children: [lookChip(context, channel['state'])]),
        SaidLines(channel['why_not_read']),
        if (reader.mayManage) ActBar(firm: false, first: lookNow(context, reader, channel['id'])),
      ]),
    );
  }
}

String _topic(BuildContext context, String key) => presenceSays(context, 'topics.$key');

String _weeks(BuildContext context, Json rhythm) => presenceSays(context, 'channels.weeksOf', {
  'some': countOf(context, rhythm['weeks_with_a_post']),
  'of': countOf(context, rhythm['weeks']),
});

String _pause(BuildContext context, Json rhythm) => rhythm['longest_pause_days'] == null
    ? Strings.of(context)('strategy.parts.notKnown')
    : presenceCounts(context, 'channels.pauseDays', rhythm['longest_pause_days']);

/// How often it publishes, and the reactions that are shown with how many posts show them.
class _Rhythm extends StatelessWidget {
  const _Rhythm(this.channel, {required this.called});

  final Json channel;
  final Object? called;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'channels.$key');
    final rhythm = mapOrNull(channel['rhythm']);
    if (rhythm == null) return NoteBox(lines: [t('noPosts')]);

    return PartsBelow([
      SectionCard(
        title: t('rhythm'),
        child: PartsBelow(spacing: 6, [
          Text(t('inTheMiddle'), style: Theme.of(context).textTheme.bodySmall),
          Text(
            valueText(strings, rhythm['a_week']) ?? strings('strategy.parts.notKnown'),
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          SaidLines(rhythm['said']),
          Facts([
            (t('posts'), countOf(context, rhythm['posts'])),
            (t('lastPost'), dayOf(context, rhythm['last_on'])),
            (t('weeks'), _weeks(context, rhythm)),
            (t('pause'), _pause(context, rhythm)),
            (t('topics'), countsOf(context, rhythm['topics'], (key) => _topic(context, key))),
            (
              t('formats'),
              countsOf(context, rhythm['formats'], (key) => presenceSays(context, 'formats.$key')),
            ),
            (
              t('weekdays'),
              // The server counts them from Monday, which is 1, to Sunday, which is 7.
              countsOf(
                context,
                rhythm['weekdays'],
                (day) => strings('weekday.${(int.tryParse(day) ?? 0) % 7}'),
              ),
            ),
            (
              t('shown'),
              namesOf(context, calledOf(strings, mapOf(rhythm['offers']).keys.toList(), called)),
            ),
          ]),
        ]),
      ),
      RowsCard(
        title: t('reactions'),
        note: t('reactionsSubtitle'),
        empty: t('noReactions'),
        rows: [
          for (final one in rowsOf(channel['reactions']))
            RowTile(
              title: presenceSays(context, 'metrics.${one['metric']}'),
              lines: [
                presenceSays(context, 'formats.${one['format']}'),
                sentenceOf(strings, one['said']),
              ],
              children: [
                Facts([
                  // A count that is hidden is unknown.
                  (t('middle'), countOf(context, one['middle'])),
                  (t('readOn'), dayOf(context, one['read_on'])),
                ]),
              ],
            ),
        ],
      ),
    ]);
  }
}

/// One channel beside those of confirmed competitors on the same network. A reaction stands beside ours only
/// where the server says that the two compare; elsewhere it says that too few posts show it.
class _Beside extends StatelessWidget {
  const _Beside(this.channel);

  final Json channel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'channels.$key');
    final peers = rowsOf(channel['beside_peers']);
    if (peers.isEmpty) return NoteBox(lines: [t('noPeer')]);
    Json? sameOf(Json peer, Json ours) =>
        rowsOf(peer['reactions'])
            .where((one) => one['format'] == ours['format'] && one['metric'] == ours['metric'])
            .firstOrNull;
    final reactions = [
      for (final ours in rowsOf(channel['reactions']))
        if (peers.any((peer) => sameOf(peer, ours)?['compares'] == true)) ours,
    ];

    Compared card(String title, Json one, {Json? peer}) {
      final rhythm = mapOrNull(one['rhythm']);
      Widget? told(String? Function(Json rhythm) of) => switch (rhythm) {
        null => null,
        final known => switch (of(known)) {
          final said? => ProseText(said),
          null => null,
        },
      };

      return Compared(
        title: title,
        subtitle: peer == null
            ? null
            : switch (dayOf(context, peer['read_at'])) {
                final day? => strings('strategy.parts.fresh.asOf', {'day': day}),
                null => null,
              },
        lines: [
          ComparedLine(
            t('inTheMiddle'),
            value: told((rhythm) => valueText(strings, rhythm['a_week'])),
          ),
          ComparedLine(t('weeks'), value: told((rhythm) => _weeks(context, rhythm))),
          ComparedLine(t('pause'), value: told((rhythm) => _pause(context, rhythm))),
          ComparedLine(
            t('topics'),
            value: told(
              (rhythm) =>
                  countsOf(context, rhythm['topics'], (key) => _topic(context, key), most: 3),
            ),
          ),
          for (final ours in reactions)
            if (peer == null ? ours : sameOf(peer, ours) case final row)
              ComparedLine(
                '${presenceSays(context, 'metrics.${ours['metric']}')}. '
                '${presenceSays(context, 'formats.${ours['format']}')}. ${t('middle')}',
                value: ProseText(
                  peer != null && row?['compares'] != true
                      ? t('tooFew')
                      : countOf(context, row?['middle']),
                ),
                note: peer != null && row?['compares'] != true
                    ? null
                    : sentenceOf(strings, row?['said']),
              ),
        ],
        note: PartsBelow(spacing: 4, [
          if (rhythm == null) SaidLines(one['why_not_read']),
          if (peer != null)
            if (webAddress(peer['address']) case final address?) AddressLine(address),
        ]),
      );
    }

    return PartsBelow([
      ListNote(t('besideSubtitle')),
      CompareCards(
        items: [
          card(t('ours'), channel),
          for (final peer in peers) card(nameOfPlace(strings, peer), peer, peer: peer),
        ],
      ),
    ]);
  }
}

/// The statistics somebody exported from the account and brought, with their origin and their days, and what
/// stays unknown without them. Two tables are never added together.
class _Statistics extends StatelessWidget {
  const _Statistics(this.reader, {required this.channel});

  final PresenceReader reader;
  final Json channel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);
    final own = mapOrNull(channel['own_statistics']);
    final unknown = [
      for (final one in rowsOf(channel['not_known'])) ?sentenceOf(strings, one['said']),
    ];

    return PartsBelow([
      SectionCard(
        title: t('own'),
        subtitle: t('ownSubtitle'),
        child: PartsBelow(spacing: 6, [
          if (own == null)
            ProseText(t('noOwn'))
          else ...[
            for (final line in _originOf(context, own)) ProseText(line),
            for (final one in rowsOf(own['totals']))
              FactRow(
                codedOf(strings, one) ?? '',
                value: [
                  figureOf(strings, one['value'], one['currency']) ??
                      strings('strategy.parts.notKnown'),
                  one['is_the_last'] == true
                      ? t('lastValue')
                      : '${t('counted')}: ${presenceCounts(context, 'channels.days', one['days'])}',
                ].join('. '),
              ),
            for (final line in _problemsOf(context, own))
              ProseText(line, style: Theme.of(context).textTheme.bodySmall),
          ],
          if (unknown.isNotEmpty)
            ProseText(t('notKnownWithout', {'names': formatsOf(context).list(unknown)})),
          if (reader.mayPrepare) ProseText(presenceSays(context, 'phone.statsOnTheWeb')),
        ]),
      ),
      CenterList(
        title: t('history'),
        ask: (_, page) => reader.repository.exports(idOf(channel['id']), page),
        none: (_, {required isNarrowed}) => t('noTable'),
        row: (one) => RowTile(
          title: isolated('${one['file_name']}'),
          lines: [
            t(one['kind'] == 'feedback' ? 'feedback' : 'figures'),
            ..._originOf(context, one),
            t('rows', {
              'taken': countOf(context, one['taken']),
              'rows': countOf(context, one['rows']),
            }),
            ..._problemsOf(context, one),
          ],
        ),
      ),
    ]);
  }

  static List<String> _originOf(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String t(String key, Map<String, Object?> args) => presenceSays(context, 'channels.$key', args);

    return [
      t('from', {'from': isolated('${one['taken_from']}')}),
      ?daysTold(strings, {'start': one['days_from'], 'end': one['days_to']}),
      t('broughtBy', {
        'name': one['brought_by'] == null
            ? strings('strategy.parts.notKnown')
            : isolated('${one['brought_by']}'),
        'day': dayOf(context, one['brought_at']),
      }),
    ];
  }

  static List<String> _problemsOf(BuildContext context, Json one) {
    String t(String key, Map<String, Object?> args) => presenceSays(context, 'channels.$key', args);
    final left = [for (final name in listOf(one['left_out'])) isolated('$name')];

    return [
      for (final problem in rowsOf(one['problems']))
        t('lineNote', {
          'n': countOf(context, problem['line']),
          'said': sentenceOf(Strings.of(context), problem['said']),
        }),
      if (left.isNotEmpty) t('leftOut', {'names': formatsOf(context).list(left)}),
    ];
  }
}

/// What people wrote, in sum: by language, with how many were read and how sure that makes it. No comment and
/// nobody's name is here.
class _Voices extends StatelessWidget {
  const _Voices(this.feedback);

  final List<Json> feedback;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);
    if (feedback.isEmpty) return NoteBox(lines: [t('noVoices')]);
    List<Json> byCount(Object? all) => [
      for (final one in rowsOf(all))
        if ((shareOf(one['count']) ?? 0) > 0) one,
    ]..sort((one, other) => shareOf(other['count'])!.compareTo(shareOf(one['count'])!));

    return PartsBelow([
      ListNote(t('voicesSubtitle')),
      for (final one in feedback)
        SectionCard(
          title: t('voicesOf', {
            'language': codedOf(strings, one['language']),
            'sample': presenceCounts(context, 'channels.sample', one['sample']),
          }),
          child: PartsBelow(spacing: 6, [
            Facts([
              (
                presenceSays(context, 'mentions.rating'),
                one['rating'] == null
                    ? null
                    : t('rated', {
                        'value': valueText(strings, one['rating']),
                        'of': valueText(strings, one['rating_of']),
                        'n': countOf(context, one['with_rating']),
                      }),
              ),
              (
                t('tone'),
                namesOf(context, [
                  for (final tone in byCount(one['tone']))
                    t('toneIs', {
                      'label': codedOf(strings, tone),
                      'share': shareText(tone['percent']),
                    }),
                ]),
              ),
            ]),
            if (byCount(one['themes']) case final themes when themes.isNotEmpty) ...[
              Text(t('themes'), style: Theme.of(context).textTheme.bodySmall),
              for (final theme in themes)
                ProseText(
                  t('themeIs', {
                    'label': codedOf(strings, theme),
                    'share': shareText(theme['percent']),
                    'bad': countOf(context, theme['bad']),
                  }),
                ),
            ],
            if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
          ]),
        ),
    ]);
  }
}

/// The public posts of one channel, ours or a competitor's on the same network, each with the figures that
/// were shown.
class _Posts extends StatelessWidget {
  const _Posts(this.reader, {required this.channel});

  final PresenceReader reader;
  final Json channel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);
    final peers = rowsOf(channel['beside_peers']);

    return PartsBelow(spacing: 8, [
      ListNote(t('postsSubtitle')),
      CenterList(
        title: t('postsOf'),
        ask: (filters, page) => reader.repository.posts(
          int.tryParse(filters['of'] ?? '') ?? idOf(channel['id']),
          {...filters}..remove('of'),
          page,
        ),
        filters: [
          if (peers.isNotEmpty)
            FormAsk.choice('of', t('whose'), [
              for (final peer in peers) ('${peer['place_id']}', nameOfPlace(strings, peer), null),
            ], hint: nameOfPlace(strings, channel)),
          FormAsk.choice('topic', t('topics'), wordsOf(context, 'topics.', topics)),
          FormAsk.choice('format', t('form'), wordsOf(context, 'formats.', formats)),
        ],
        none: (_, {required isNarrowed}) => t(isNarrowed ? 'noPostsSo' : 'noPosts'),
        row: (one) {
          final about = [
            for (final topic in rowsOf(one['topics'])) ?codedOf(strings, topic),
            ...calledOf(strings, one['offers'], one['called']),
          ];
          final figures = [
            for (final MapEntry(key: metric, :value) in mapOf(one['figures']).entries)
              if (figureOf(strings, mapOf(value)['value'], mapOf(value)['currency'])
                  case final figure?)
                if ('${presenceSays(context, 'metrics.$metric')} $figure' case final said)
                  mapOf(value)['origin'] == 'export' ? t('byExport', {'figure': said}) : said,
          ];

          return RowTile(
            title: one['title'] == null ? t('untitled') : isolated('${one['title']}'),
            lines: [
              [
                ?codedOf(strings, one['format']),
                dayOf(context, one['published_on']) ??
                    '${t('day')}: ${strings('strategy.parts.notKnown')}',
              ].join('. '),
              ?namesOf(context, about),
              '${t('seen')}: ${namesOf(context, figures) ?? t('hidden')}',
            ],
            children: [if (webAddress(one['address']) case final address?) AddressLine(address)],
          );
        },
      ),
    ]);
  }
}
