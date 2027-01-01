/// Our channels as anybody sees them: how often each publishes and which reactions are shown, or why what it
/// shows is not known. Nothing is posted, answered or followed from here.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'channels_drawn.dart';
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
    hasSides: true,
    regions: (context, subject) {
      final reader = PresenceReader(auth: auth, filters: filters, subject: subject);

      return [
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
    final assets = reader.tap(context, '/strategy/assets');
    if (channels.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.three, [
            ProseText(presenceSays(context, 'channels.none'), style: context.type.titleLarge),
            if (assets != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  presenceSays(context, 'channels.toAssets'),
                  kind: ActKind.main,
                  onPressed: assets,
                ),
              ),
          ]),
        ),
      );
    }
    final shut = channels.where(cannotBeOpened).firstOrNull;

    return leading(
      context,
      (grip) => ChannelRuns(
        // Those that speak first, so that what wants somebody stands over its answer.
        [
          ...channels.where((one) => one['rhythm'] != null),
          ...channels.where((one) => one['rhythm'] == null && one != shut),
          ?shut,
        ],
        grip: grip,
        told: shut,
        open: (one) => reader.tap(context, '/strategy/channels?channel=${one['id']}'),
        way: shut == null ? assets : null,
      ),
      shut == null ? null : (grip) => ChannelShut(shut, reader: reader, grip: grip),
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
  /// What a link asks for under the names the page had: what it shows, competitors, and what somebody brought.
  late String _tab = switch (widget.at['tab']) {
    'beside' => 'beside',
    'own' || 'voices' => 'own',
    _ => 'postsOf',
  };

  final _part = GlobalKey();
  late bool _isToBeShown = widget.at['tab'] != null && widget.at['tab'] != 'rhythm';

  /// A link that asks for a part comes to it, once.
  void _show() {
    if (!_isToBeShown) return;
    _isToBeShown = false;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_part.currentContext case final at? when at.mounted) Scrollable.ensureVisible(at);
    });
  }

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.channels',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.channel(widget.id),
          builder: (context, answer) {
            _show();

            return _parts(context, reader, mapOf(answer['data']), mapOf(answer['meta'])['called']);
          },
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, PresenceReader reader, Json channel, Object? called) {
    final rhythm = mapOrNull(channel['rhythm']);

    return Sides([
      leading(
        context,
        (grip) => ChannelLead(channel, grip: grip),
        (grip) => rhythm == null
            ? ChannelShut(channel, reader: reader, grip: grip, isItsPage: true)
            : LastPost(channel, reader: reader, grip: grip),
      ),
      if (rhythm != null) WhatItPublishes(rhythm, called: called),
      Aside(
        PartsBelow(key: _part, spacing: Space.two, [
          CenterTabs(
            tabs: [
              for (final (tab, name) in const [
                ('postsOf', 'channels.postsOf'),
                ('beside', 'phone.rivals'),
                ('own', 'phone.brought'),
              ])
                (tab, presenceSays(context, name)),
            ],
            value: _tab,
            onChanged: (tab) => setState(() => _tab = tab),
          ),
          KeyedSubtree(
            key: ValueKey(_tab),
            child: switch (_tab) {
              'beside' => ChannelBeside(channel),
              'own' => PartsBelow(spacing: Space.two, [
                BroughtFigures(channel, mayPrepare: reader.mayPrepare),
                WhatPeopleWrite(rowsOf(channel['feedback'])),
                _BroughtTables(reader, channel: channel),
              ]),
              _ => PartsBelow(spacing: Space.two, [
                if (rhythm != null) ReactionsShown(rowsOf(channel['reactions'])),
                _Posts(reader, channel: channel),
              ]),
            },
          ),
        ]),
      ),
    ]);
  }
}

/// The line a list opens with, and its rows in one piece under it.
Widget _inOnePiece(List<Json> rows, Widget line, Widget Function(Json one) row, {Widget? foot}) =>
    PartsBelow(spacing: Space.two, [
      line,
      RowPanel(foot: foot, children: [for (final one in rows) row(one)]),
    ]);

/// Every table that was brought, the figures and the comments, each with where it came from behind a press.
class _BroughtTables extends StatelessWidget {
  const _BroughtTables(this.reader, {required this.channel});

  final PresenceReader reader;
  final Json channel;

  @override
  Widget build(BuildContext context) {
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);

    return CenterList(
      title: t('history'),
      ask: (_, page) => reader.repository.exports(idOf(channel['id']), page),
      none: (_, {required isNarrowed}) => t('noTable'),
      row: (one) => _table(context, one),
      leads: (context, rows, about) =>
          _inOnePiece(rows, about.line(), (one) => _table(context, one)),
    );
  }

  Widget _table(BuildContext context, Json one) {
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);

    return FoldRow(
      name: isolated('${one['file_name']}'),
      about: [
        t(one['kind'] == 'feedback' ? 'feedback' : 'figures'),
        t('rows', {'taken': countOf(context, one['taken']), 'rows': countOf(context, one['rows'])}),
      ].join('\n'),
      within: (context) => PartsBelow(spacing: Space.one, [
        for (final line in [...originOf(context, one), ...problemsOf(context, one)])
          ProseText(line),
      ]),
    );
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

    return CenterList(
      title: t('postsOf'),
      notes: (_) => [t('postsSubtitle')],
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
      row: (one) => _post(context, one, [one]),
      leads: (context, rows, about) => _inOnePiece(
        rows,
        about.line(),
        (one) => _post(context, one, rows),
        foot: _brought(context, rows),
      ),
    );
  }

  /// By metric: the figure as it is written and as it is counted, and whether it stands in a table somebody brought.
  static List<(String, String, Object?, bool)> _figuresOf(Strings strings, Json one) => [
    for (final MapEntry(key: metric, :value) in mapOf(one['figures']).entries)
      if (figureOf(strings, mapOf(value)['value'], mapOf(value)['currency']) case final figure?)
        (metric, figure, mapOf(value)['value'], mapOf(value)['origin'] == 'export'),
  ];

  /// Which of the figures stand in the table somebody brought and are not seen by others, once for all posts here.
  Widget? _brought(BuildContext context, List<Json> rows) {
    final metrics = {
      for (final one in rows)
        for (final figure in _figuresOf(Strings.of(context), one))
          if (figure.$4) presenceSays(context, 'metrics.${figure.$1}'),
    };

    return switch (namesOf(context, [...metrics])) {
      final names? => Text(
        presenceSays(context, 'channels.byExport', {'figure': names}),
        style: context.type.bodySmall,
      ),
      null => null,
    };
  }

  Widget _post(BuildContext context, Json one, List<Json> rows) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        presenceSays(context, 'channels.$key', args);
    final format = codedOf(strings, one['format']);
    final isFormKnown = mapOf(one['format'])['value'] != 'unknown';
    final day = dayInRow(context, one['published_on']);
    final title = one['title'] == null ? null : isolated('${one['title']}');
    final about = [
      for (final topic in rowsOf(one['topics'])) ?codedOf(strings, topic),
      ...calledOf(strings, one['offers'], one['called']),
    ];
    final figures = _figuresOf(strings, one);
    final first = figures.firstOrNull;
    final most = first == null
        ? null
        : rows
              .map(
                (post) =>
                    _figuresOf(strings, post).where((figure) => figure.$1 == first.$1).firstOrNull,
              )
              .map((figure) => shareOf(figure?.$3))
              .nonNulls
              .fold<num>(0, math.max);
    String named((String, String, Object?, bool) figure) =>
        '${presenceSays(context, 'metrics.${figure.$1}')} ${figure.$2}';
    String whole((String, String, Object?, bool) figure) =>
        figure.$4 ? t('byExport', {'figure': named(figure)}) : named(figure);

    return FoldRow(
      // A post without words is known by its day.
      name: title ?? day ?? t('untitled'),
      about: [
        beside(strings, [
          if (title == null && day != null) t('untitled'),
          if (isFormKnown && format != null)
            title == null && day != null ? amidLine(format) : format,
          if (title != null || day == null)
            day ?? '${amidLine(t('day'))}: ${amidLine(strings('strategy.parts.notKnown'))}',
        ]),
        if (first == null)
          '${t('seen')}: ${t('hidden')}'
        else
          ?namesOf(context, [for (final figure in figures.skip(1)) named(figure)]),
      ].join('\n'),
      figureText: first?.$2,
      under: first == null ? null : presenceSays(context, 'metrics.${first.$1}'),
      // Held against the other posts of this list by the same reaction.
      beneath: first == null || most == null || most <= 0 || rows.length < 2
          ? null
          : ExcludeSemantics(
              child: Bullet(
                value: (shareOf(first.$3) ?? 0).toDouble(),
                of: most.toDouble(),
                color: first.$4 ? context.hues.orchid.hue : context.hues.sky.hue,
                high: Space.one,
              ),
            ),
      within: (context) => PartsBelow(spacing: Space.one, [
        if (!isFormKnown) ProseText(presenceSays(context, 'formats.unknown')),
        if (namesOf(context, about) case final names?) ProseText(names),
        if (namesOf(context, [for (final figure in figures) whole(figure)]) case final names?)
          ProseText('${t('seen')}: $names'),
        if (webAddress(one['address']) case final address?) AddressLine(address),
      ]),
    );
  }
}
