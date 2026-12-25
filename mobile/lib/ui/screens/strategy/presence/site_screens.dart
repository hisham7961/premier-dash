/// The company as a stranger finds it: whether its sites answer, what is wrong on them, and which channels can
/// be seen at all. And one site by itself, with its visits, its pages and those of competitors beside it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/compare.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import '../strategy_page.dart';
import 'finding_pieces.dart';
import 'presence_words.dart';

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
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        ListNote(presenceSays(context, 'home.subtitle')),
        RecordSection(
          load: reader.repository.home,
          builder: (context, now) => PartsBelow(_parts(context, reader, now, _link.of(subject))),
        ),
      ];
    },
  );

  List<Widget> _parts(
    BuildContext context,
    PresenceReader reader,
    Json now,
    Map<String, String> start,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'home.$key', args);
    final (sites, channels) = (rowsOf(now['sites']), rowsOf(now['channels']));
    final isBare = sites.isEmpty && channels.isEmpty;
    final readiness = mapOf(now['readiness']);
    final profile = reader.tap(context, '/strategy/onboarding');
    final toProfile = profile == null ? null : LinkLine(t('toProfile'), profile);
    if (isBare) {
      return [
        NoteBox(lines: [t('nothing')], action: toProfile),
      ];
    }
    final score = pointsText(strings, mapOf(now['score'])['value']);
    // The gravest first, as the findings below stand.
    final found = mapOf(now['open_findings']);
    final open = [
      for (final severity in const ['critical', 'high', 'medium', 'low'])
        if ((shareOf(found[severity]) ?? 0) > 0)
          t('openOf', {
            'n': countOf(context, found[severity]),
            'severity': strings('strategy.parts.severity.$severity'),
          }),
    ];

    return [
      RowsCard(
        title: t('elsewhere'),
        rows: [
          for (final (key, lines, address) in [
            (
              'score',
              score == null
                  ? [t('noScore')]
                  : [
                      t('scoreIs', {'value': score}),
                      if (dayOf(context, mapOf(now['score'])['on']) case final day?)
                        t('scoreOn', {'day': day}),
                    ],
              '/strategy/brand-score',
            ),
            if (sites.isNotEmpty)
              (
                'openFindings',
                [open.isEmpty ? t('noneOpen') : formatsOf(context).list(open)],
                null,
              ),
            (
              'mentions',
              [countOf(context, now['mentions_to_look_at'])],
              '/strategy/reputation?issue=any&state=open',
            ),
            (
              'advice',
              [countOf(context, now['advice_to_decide'])],
              '/strategy/presence-advice?state=proposed',
            ),
          ])
            RowTile(
              title: t(key),
              lines: lines,
              onTap: address == null ? null : reader.tap(context, address),
            ),
        ],
      ),
      RowsCard(
        title: t('sites'),
        empty: t('noSite'),
        most: 8,
        rows: [for (final site in sites) _site(context, reader, site)],
      ),
      if (sites.isNotEmpty) FindingList(reader, start: start),
      RowsCard(
        title: t('channels'),
        empty: t('noChannel'),
        most: 8,
        rows: [
          for (final one in channels)
            RowTile(
              title: nameOfPlace(strings, one),
              chips: [lookChip(context, one['state'])],
              lines: [
                codedOf(strings, one['kind']),
                sentenceOf(strings, one['why_not_read']),
                if (one['tried_at'] case final String at)
                  t('lastLook', {'when': isolated(formatsOf(context).dateTime(at))}),
              ],
              onTap: reader.tap(context, '/strategy/channels?channel=${one['id']}'),
            ),
        ],
      ),
      if (readiness['state'] != 'ready') ...[
        NoteBox(lines: [t('exploratory')], action: toProfile),
        GapsNote(readiness['gaps']),
      ],
    ];
  }

  Widget _site(BuildContext context, PresenceReader reader, Json one) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'home.$key');
    final answered = mapOf(one['answered']);
    final share = shareText(answered['percent']);
    final walked = dayOf(context, one['walked_at']);

    return RowTile(
      title: nameOfPlace(strings, one),
      chips: [
        if (one['worst'] case final String worst) SeverityChip(worst),
        if (share == null) lookChip(context, one['state']),
      ],
      lines: [isolated('${one['host']}')],
      onTap: reader.tap(context, '/strategy/presence/${one['id']}'),
      children: [
        Facts([
          if (share != null)
            (
              t('answers'),
              '$share ${presenceCounts(context, 'home.answersOf', answered['known'])}',
            ),
          (
            t('worst'),
            one['open_findings'] == 0 ? t('noneOpen') : countOf(context, one['open_findings']),
          ),
          (
            t('walked'),
            walked == null
                ? t('never')
                : '$walked. ${presenceCounts(context, 'home.${one['is_walk_whole'] == true ? 'whole' : 'partly'}', one['pages_read'])}',
          ),
          (
            t('certificate'),
            dayOf(context, one['certificate_until']) ?? strings('strategy.parts.notKnown'),
          ),
        ]),
      ],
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
  static const _tabs = ['findings', 'answers', 'pages', 'beside'];
  late String _tab = _tabs.contains(widget.at['tab']) ? widget.at['tab']! : _tabs.first;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.presenceSite',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = PresenceReader(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () => reader.repository.site(widget.id),
          builder: (context, site) => PartsBelow([
            _head(context, reader, site),
            CenterTabs(
              tabs: [
                for (final tab in _tabs)
                  (tab, presenceSays(context, tab == 'findings' ? 'findings.title' : 'site.$tab')),
              ],
              value: _tab,
              onChanged: (tab) => setState(() => _tab = tab),
            ),
            KeyedSubtree(
              key: ValueKey(_tab),
              child: switch (_tab) {
                'answers' => _Standing(site),
                'pages' => _Pages(reader, site: widget.id),
                'beside' => _Beside(mapOf(site['beside_peers'])),
                _ => FindingList(reader, site: widget.id, start: widget.at),
              },
            ),
          ]),
        ),
      ];
    },
  );

  Widget _head(BuildContext context, PresenceReader reader, Json site) {
    final strings = Strings.of(context);
    final about = [
      ?countryName(strings, site['country']),
      ?languageName(strings, site['language']),
    ];
    final advice = reader.tap(context, '/strategy/presence-advice?place=${site['id']}');

    return SectionCard(
      title: nameOfPlace(strings, site),
      subtitle: presenceSays(context, 'site.subtitle'),
      child: PartsBelow(spacing: 6, [
        if (webAddress(site['address']) case final address?) AddressLine(address),
        if (about.isNotEmpty) ProseText(formatsOf(context).facts(about)),
        Wrap(children: [lookChip(context, site['state'])]),
        SaidLines(site['why']),
        if (advice != null) LinkLine(presenceSays(context, 'site.advice'), advice),
        if (reader.mayManage) ActBar(firm: false, first: lookNow(context, reader, site['id'])),
      ]),
    );
  }
}

/// How a site answers and how long its pages take. Both come from our own visits: nothing is claimed of the
/// hours between them, and a measurement of ours is not what a visitor waits.
class _Standing extends StatelessWidget {
  const _Standing(this.site);

  final Json site;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'site.$key');
    String? at(Object? value) =>
        value is String ? isolated(formatsOf(context).dateTime(value)) : null;
    String? some(Object? n) => (shareOf(n) ?? 0) > 0 ? countOf(context, n) : null;
    final (answers, speed) = (mapOf(site['availability']), mapOf(site['speed']));
    final days = rowsOf(answers['days']).reversed;
    final failures = rowsOf(answers['last_failures']);
    final walked = at(site['walked_at']);

    return PartsBelow([
      SectionCard(
        title: t('answers'),
        child: PartsBelow(spacing: 6, [
          if (shareText(answers['percent']) case final share?) _Lead(t('answered'), share),
          SaidLines(answers['said']),
          Facts([
            (t('visits'), some(answers['visits'])),
            (t('unknown'), some(answers['not_known'])),
            (t('shutOut'), some(answers['shut_out'])),
            (t('lastVisit'), at(site['tried_at'])),
            (
              t('certificate'),
              dayOf(context, site['certificate_until']) ?? strings('strategy.parts.notKnown'),
            ),
            (
              t('walked'),
              walked == null
                  ? t('noPages')
                  : '$walked. ${presenceCounts(context, 'home.${site['is_walk_whole'] == true ? 'whole' : 'partly'}', site['pages_read'])}',
            ),
          ]),
          if (failures.isNotEmpty) ...[
            Text(t('failures'), style: Theme.of(context).textTheme.titleSmall),
            for (final one in failures)
              ProseText(
                [?at(one['at']), ?sentenceOf(strings, one['reason'])].join('. '),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
          if (days.isNotEmpty)
            Folded(
              bare: true,
              title: t('days'),
              children: [
                for (final one in days)
                  RowTile(
                    title: dayOf(context, one['on']) ?? '',
                    children: [
                      Facts([
                        (t('visits'), countOf(context, one['visits'])),
                        (presenceSays(context, 'home.answers'), countOf(context, one['answered'])),
                        (t('unknown'), some(one['not_known'])),
                      ]),
                    ],
                  ),
              ],
            ),
        ]),
      ),
      SectionCard(
        title: t('speed'),
        subtitle: t('speedSubtitle'),
        child: PartsBelow(spacing: 6, [
          if (waitOf(context, speed['middle_ms']) case final middle?) ...[
            _Lead(t('middle'), middle),
            SaidLines(speed['said']),
            Facts([
              (t('slowest'), waitOf(context, speed['slowest_ms'])),
              (t('size'), weightOf(context, speed['middle_bytes'])),
              (t('pagesTimed'), countOf(context, speed['pages'])),
              (t('measured'), dayOf(context, speed['on'])),
              (
                t('measuredFrom'),
                switch (speed['from']) {
                  final String from => isolated(from),
                  _ => t('noPlace'),
                },
              ),
            ]),
          ] else
            SaidLines(speed['said']),
        ]),
      ),
    ]);
  }
}

/// A figure that leads its part, with what it is of.
class _Lead extends StatelessWidget {
  const _Lead(this.label, this.figure);

  final String label;
  final String figure;

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: 0, [
    Text(label, style: Theme.of(context).textTheme.bodySmall),
    Text(figure, style: Theme.of(context).textTheme.headlineSmall),
  ]);
}

/// The pages of the last reading: how each came, what it does not say of itself, and which articles and
/// prices stand on it.
class _Pages extends StatelessWidget {
  const _Pages(this.reader, {required this.site});

  final PresenceReader reader;
  final int site;

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'site.$key');

    return PartsBelow(spacing: 8, [
      ListNote(t('pagesSubtitle')),
      CenterList(
        title: t('pages'),
        ask: (filters, _) => reader.repository.pages(site, filters),
        filters: [
          FormAsk.choice(
            'kind',
            presenceSays(context, 'kind'),
            wordsOf(context, 'pageKinds.', pageKinds),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? presenceSays(context, 'findings.noneSo') : t('noPages'),
        // The whole reading arrives at once.
        together: (rows, _) => FewRows([for (final one in rows) _page(context, one)], most: 12),
        row: (one) => _page(context, one),
      ),
    ]);
  }

  Widget _page(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'site.$key', args);
    final build = mapOrNull(one['build']);
    final lacks = _lacksOf(context, build);
    final title = one['title'] as String?;
    final products = rowsOf(one['products']);
    final address = webAddress(one['address']);

    return RowTile(
      title: isolated(title ?? address ?? ''),
      chips: [lookChip(context, one['state'])],
      lines: [
        [
          codedOf(strings, one['kind']) ?? '',
          ?languageName(strings, one['language']),
          if ((shareOf(one['redirects']) ?? 0) > 0)
            presenceCounts(context, 'site.redirects', one['redirects']),
        ].join('. '),
        sentenceOf(strings, one['why']),
      ],
      children: [
        if (title != null && address != null) AddressLine(address),
        Facts([
          (t('time'), waitOf(context, one['milliseconds']) ?? strings('strategy.parts.notKnown')),
          // Nothing is claimed of a page that was not read.
          (
            t('lacks'),
            build == null
                ? strings('strategy.parts.notKnown')
                : namesOf(context, lacks) ?? t('nothingLacks'),
          ),
        ]),
        for (final product in products) ...[
          ProseText(
            [
              if (product['name'] case final String name when name != title) isolated(name),
              ?_priceOf(context, product),
              if (product['availability'] case final String stock)
                presenceSays(context, 'stock.$stock'),
            ].join('. '),
          ),
          if (listOf(mapOf(product['price'])['doubts']).isNotEmpty)
            ProseText(t('doubt'), style: small),
        ],
      ],
    );
  }

  static String? _priceOf(BuildContext context, Json product) {
    final strings = Strings.of(context);
    String t(String key, Map<String, Object?> args) => presenceSays(context, 'site.$key', args);
    String? written(Json price) =>
        price['currency'] == null ? null : figureOf(strings, price['amount'], price['currency']);
    final price = mapOf(product['price']);
    final now = written(price);

    return now == null
        ? null
        : [
            now,
            if (written(mapOf(product['list_price'])) case final usual?)
              t('listPrice', {'price': usual}),
            if (dayOf(context, price['until']) case final day?) t('until', {'day': day}),
          ].join(' ');
  }

  static List<String> _lacksOf(BuildContext context, Json? build) => build == null
      ? const []
      : [
          for (final (key, isMissing) in [
            ('hidden', build['may_be_listed'] == false),
            ('description', build['description'] == null || build['description'] == ''),
            ('heading', build['heading'] == null || build['heading'] == ''),
            ('language', build['names_its_language'] == false),
            ('phones', build['fits_small_screens'] == false),
          ])
            if (isMissing) presenceSays(context, 'lacks.$key'),
          for (final (key, count) in [
            ('images', build['images_without_words']),
            ('fields', build['fields_without_label']),
            ('links', build['links_without_words']),
          ])
            if ((shareOf(count) ?? 0) > 0) presenceCounts(context, 'lacks.$key', count),
        ];
}

/// One site of ours beside those of confirmed competitors, by the same measures. What was not read of
/// somebody is not known, and never nought.
class _Beside extends StatelessWidget {
  const _Beside(this.beside);

  final Json beside;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'site.$key', args);
    final (peers, measures) = (rowsOf(beside['peers']), rowsOf(beside['measures']));
    String? factOf(Object? key, Object? fact) {
      final one = mapOf(fact);
      final written = key == 'middle_ms' ? waitOf(context, one['value']) : shareText(one['value']);
      if (written == null || one['some'] == null || one['of'] == null) return written;

      return '$written (${t('measure', {'some': countOf(context, one['some']), 'of': countOf(context, one['of'])})})';
    }

    Widget? drawn(String? words) => words == null ? null : ProseText(words);

    return PartsBelow([
      if (peers.isNotEmpty) ListNote(t('besideSubtitle')),
      SectionCard(
        title: t('beside'),
        child: PartsBelow(spacing: 10, [
          SaidLines(beside['said']),
          if (peers.isNotEmpty)
            CompareCards(
              items: [
                Compared(
                  title: t('ours'),
                  lines: [
                    for (final one in measures)
                      ComparedLine(
                        sentenceOf(strings, one['title']) ?? '',
                        value: drawn(factOf(one['key'], one['ours'])),
                        note: one['stands'] == null ? null : t('stands.${one['stands']}'),
                      ),
                  ],
                ),
                for (final peer in peers)
                  Compared(
                    title: nameOfPlace(strings, peer),
                    subtitle: switch (dayOf(context, peer['read_at'])) {
                      final day? => strings('strategy.parts.fresh.asOf', {'day': day}),
                      null =>
                        sentenceOf(strings, peer['why']) ?? presenceSays(context, 'looks.never'),
                    },
                    lines: [
                      for (final one in measures)
                        ComparedLine(
                          sentenceOf(strings, one['title']) ?? '',
                          value: drawn(
                            factOf(
                              one['key'],
                              rowsOf(one['peers'])
                                  .where((theirs) => theirs['place_id'] == peer['place_id'])
                                  .firstOrNull,
                            ),
                          ),
                          note:
                              '${t('ours')}: ${factOf(one['key'], one['ours']) ?? strings('strategy.parts.notKnown')}',
                        ),
                    ],
                    note: switch (webAddress(peer['address'])) {
                      final address? => AddressLine(address),
                      null => null,
                    },
                  ),
              ],
            ),
        ]),
      ),
    ]);
  }
}
