/// The company as a stranger finds it: whether its sites answer, what is wrong on them, and which channels can
/// be seen at all. And one site by itself, with its visits, its pages and those of competitors beside it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../parts/asking.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import '../know/brands_drawn.dart' show leading;
import 'finding_pieces.dart';
import 'presence_drawn.dart';
import 'presence_words.dart';
import 'site_drawn.dart';

class PresenceScreen extends StatefulWidget {
  const PresenceScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<PresenceScreen> createState() => _PresenceScreenState();
}

class _PresenceScreenState extends State<PresenceScreen> {
  late final _link = LinkStart(widget.at);

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presence',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () async {
            final now = await reader.repository.home();

            return {
              ...now,
              // What is to be mended first comes with the page, so that nothing on it moves once it stands. Where it does not
              // come its own place asks again and says so.
              if (rowsOf(now['sites']).isNotEmpty)
                'gravest': await MendFirst.ask(reader)
                    .then<Json?>((found) => found, onError: (Object _) => null),
            };
          },
          builder: (context, now) => _parts(context, reader, now, _link.of(subject)),
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, PresenceReader reader, Json now, Map<String, String> start) {
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'home.$key', args);
    final (sites, channels) = (rowsOf(now['sites']), rowsOf(now['channels']));
    final readiness = mapOf(now['readiness']);
    final profile = reader.tap(context, '/strategy/onboarding');
    if (sites.isEmpty && channels.isEmpty) {
      return Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => PartsBelow(spacing: Space.three, [
            ProseText(t('nothing'), style: context.type.titleLarge),
            if (profile != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(t('toProfile'), kind: ActKind.main, onPressed: profile),
              ),
          ]),
        ),
      );
    }

    return Sides([
      if (sites.isNotEmpty)
        leading(
          context,
          (grip) => SitesFound(
            sites,
            grip: grip,
            open: (site) => reader.tap(context, '/strategy/presence/${site['id']}'),
          ),
          (grip) => MendFirst(reader, answer: mapOrNull(now['gravest']), grip: grip),
        )
      else
        _channels(context, reader, channels, rank: Rank.lead),
      _standing(context, reader, now),
      if (sites.isNotEmpty) _channels(context, reader, channels),
      RowPanel(
        title: t('sites'),
        children: [
          if (sites.isEmpty) ProseText(t('noSite')),
          for (final (at, site) in sites.indexed)
            _read(context, reader, site, isDrawn: at < SitesFound.most),
        ],
      ),
      if (readiness['state'] != 'ready')
        if (sentencesOf(Strings.of(context), readiness['gaps']).isEmpty)
          // What this page rests on is said also where nothing is named that is missing.
          Tile(
            padding: Tile.room,
            child: PartsBelow(spacing: Space.two, [
              ProseText(t('exploratory')),
              if (profile != null) WordLink(t('toProfile'), onPressed: profile),
            ]),
          )
        else
          GapsNote(
            readiness['gaps'],
            note: t('exploratory'),
            way: profile == null ? null : WordLink(t('toProfile'), onPressed: profile),
          ),
      if (sites.isNotEmpty) Aside(FindingList(reader, start: start), key: const ValueKey('found')),
    ]);
  }

  /// The score, and what waits elsewhere for a word.
  Widget _standing(BuildContext context, PresenceReader reader, Json now) {
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'home.$key', args);
    final score = pointsText(Strings.of(context), mapOf(now['score'])['value']);
    Widget count(String key, Object? n, String address) {
      final open = reader.tap(context, address);

      return EntryRow(
        name: t(key),
        figureText: countOf(context, n),
        goesOn: open != null,
        onTap: open,
      );
    }

    final toScore = reader.tap(context, '/strategy/brand-score');
    final found = mapOf(now['open_findings']);
    // The gravest first.
    final open = [
      for (final severity in const ['critical', 'high', 'medium', 'low'])
        if ((shareOf(found[severity]) ?? 0) > 0)
          t('openOf', {
            'n': countOf(context, found[severity]),
            'severity': Strings.of(context)('strategy.parts.severity.$severity'),
          }),
    ];

    return RowPanel(
      title: t('elsewhere'),
      children: [
        EntryRow(
          name: t('score'),
          about: score == null
              ? t('noScore')
              : switch (dayOf(context, mapOf(now['score'])['on'])) {
                  final day? => t('scoreOn', {'day': day}),
                  null => null,
                },
          figureText: score == null ? null : t('scoreIs', {'value': score}),
          beneath: score == null
              ? null
              : Bullet(
                  value: (shareOf(mapOf(now['score'])['value']) ?? 0).toDouble(),
                  of: 100,
                  color: context.hues.violet.hue,
                  high: Space.two,
                ),
          goesOn: toScore != null,
          onTap: toScore,
        ),
        if (rowsOf(now['sites']).isNotEmpty)
          EntryRow(
            name: t('openFindings'),
            about: open.isEmpty ? t('noneOpen') : formatsOf(context).list(open),
          ),
        count('advice', now['advice_to_decide'], '/strategy/presence-advice?state=proposed'),
        count('mentions', now['mentions_to_look_at'], '/strategy/reputation?issue=any&state=open'),
      ],
    );
  }

  /// Each channel, and whether somebody without an account sees it. When all were looked at in one round, that is said once.
  Widget _channels(
    BuildContext context,
    PresenceReader reader,
    List<Json> channels, {
    Rank rank = Rank.usual,
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'home.$key', args);
    final looks = {for (final one in channels) one['tried_at']};
    String? look(Object? at) => at is String
        ? t('lastLook', {'when': isolated(formatsOf(context).momentInList(at))})
        : null;

    return RowPanel(
      title: t('channels'),
      rank: rank,
      about: channels.length > 1 && looks.length == 1 ? look(looks.single) : null,
      children: [
        if (channels.isEmpty) ProseText(t('noChannel')),
        for (final one in channels)
          Builder(
            builder: (context) {
              final open = reader.tap(context, '/strategy/channels?channel=${one['id']}');

              return EntryRow(
                lead: SeenMark(one['state']),
                name: nameOfPlace(strings, one),
                about: [
                  beside(strings, [
                    codedOf(strings, one['kind']),
                    amidLine(presenceSays(context, 'looks.${lookOf(one['state']).$1}')),
                    if (channels.length == 1 || looks.length > 1) amidLine(look(one['tried_at'])),
                  ]),
                  ?sentenceOf(strings, one['why_not_read']),
                ].join('\n'),
                goesOn: open != null,
                onTap: open,
              );
            },
          ),
      ],
    );
  }

  /// When a site was last read from end to end, and how long its certificate holds. One that found no room in the first piece
  /// says here how it answered as well.
  Widget _read(BuildContext context, PresenceReader reader, Json one, {required bool isDrawn}) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'home.$key', args);
    final share = shareText(mapOf(one['answered'])['percent']);
    final walked = dayOf(context, one['walked_at']);
    final open = reader.tap(context, '/strategy/presence/${one['id']}');

    return EntryRow(
      name: nameOfPlace(strings, one),
      figureText: isDrawn ? null : share,
      about: [
        if (!isDrawn) ...[
          isolated('${one['host']}'),
          beside(strings, [
            share == null
                ? presenceSays(context, 'looks.${lookOf(one['state']).$1}')
                : presenceCounts(context, 'home.answersOf', mapOf(one['answered'])['known']),
            presenceCounts(context, 'home.openCount', one['open_findings']),
            if (one['worst'] case final worst?) amidLine(strings('strategy.parts.severity.$worst')),
          ]),
        ],
        walked == null
            ? '${t('walked')}: ${t('never')}'
            : t('read', {
                'day': walked,
                'pages': presenceCounts(
                  context,
                  'home.${one['is_walk_whole'] == true ? 'whole' : 'partly'}',
                  one['pages_read'],
                ),
              }),
        t('until', {
          'day': dayOf(context, one['certificate_until']) ?? strings('strategy.parts.notKnown'),
        }),
      ].join('\n'),
      goesOn: open != null,
      onTap: open,
    );
  }
}

/// One of our sites. A competitor's is read by the same measures and stands beside it.
class SiteScreen extends StatefulWidget {
  const SiteScreen({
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
  State<SiteScreen> createState() => _SiteScreenState();
}

class _SiteScreenState extends State<SiteScreen> {
  static const _tabs = ['findings', 'pages', 'beside'];

  // What the site answers leads the page; a link that asks for it opens on that and on what was found.
  late String _tab = _tabs.contains(widget.at['tab']) ? widget.at['tab']! : _tabs.first;

  final _part = GlobalKey();
  late bool _isToBeShown = _tab != _tabs.first;

  /// A link that asks for the pages or the competitors comes to them, once.
  void _show() {
    if (!_isToBeShown) return;
    _isToBeShown = false;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_part.currentContext case final at? when at.mounted) Scrollable.ensureVisible(at);
    });
  }

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceSite',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () async {
            final (site, gravest) = await (
              reader.repository.site(widget.id),
              // It comes with the page, so that nothing on it moves. Where it does not come its own place asks again.
              MendFirst.ask(
                reader,
                site: widget.id,
              ).then<Json?>((found) => found, onError: (Object _) => null),
            ).wait;

            return {...site, 'gravest': gravest};
          },
          builder: (context, site) {
            _show();

            return _parts(context, reader, site);
          },
        ),
      ];
    },
  );

  Widget _parts(BuildContext context, PresenceReader reader, Json site) => Sides([
    leading(
      context,
      (grip) => SiteLead(
        site,
        grip: grip,
        look: reader.mayManage ? lookNow(context, reader, site['id']) : null,
        advice: reader.tap(context, '/strategy/presence-advice?place=${site['id']}'),
      ),
      (grip) => MendFirst(reader, answer: mapOrNull(site['gravest']), site: widget.id, grip: grip),
    ),
    Aside(
      PartsBelow(key: _part, spacing: Space.two, [
        CenterTabs(
          tabs: [
            for (final (tab, name) in const [
              ('findings', 'found'),
              ('pages', 'pages'),
              ('beside', 'rivals'),
            ])
              (tab, presenceSays(context, 'phone.$name')),
          ],
          value: _tab,
          onChanged: (tab) => setState(() => _tab = tab),
        ),
        KeyedSubtree(
          key: ValueKey(_tab),
          child: switch (_tab) {
            'pages' => PartsBelow(spacing: Space.two, [
              SiteSpeed(mapOf(site['speed'])),
              SitePages(reader, site: widget.id),
            ]),
            'beside' => SiteBeside(mapOf(site['beside_peers'])),
            _ => FindingList(reader, site: widget.id, start: widget.at),
          },
        ),
      ]),
    ),
    SiteKnown(site),
  ]);
}
