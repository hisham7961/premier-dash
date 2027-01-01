/// What the page of one site draws: each of our visits on its day, how long its pages take against each other, and where it
/// stands between those of competitors.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/kit.dart';
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, FirstFew, PageAct;
import '../parts/lights.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import 'presence_words.dart';

/// Every visit as a stone on its day: teal where the site answered, coral where it did not, hatched where nothing can be said
/// of it. The days on which nobody looked are the room between them. The finger reads a day. Time runs from the left.
class VisitDays extends StatefulWidget {
  const VisitDays(this.days, {super.key});

  /// `[{on, visits, answered, not_known}]`
  final List<Json> days;

  @override
  State<VisitDays> createState() => _VisitDaysState();
}

class _VisitDaysState extends State<VisitDays> {
  static const double _high = 88;
  static const double _gap = 3;
  int? _chosen;

  late List<Json> _days = _inOrder();

  List<Json> _inOrder() => [
    for (final one in widget.days)
      if (DateTime.tryParse('${one['on']}') != null) one,
  ]..sort((one, other) => '${one['on']}'.compareTo('${other['on']}'));

  @override
  void didUpdateWidget(VisitDays before) {
    super.didUpdateWidget(before);
    if (before.days == widget.days) return;
    _days = _inOrder();
    _chosen = null;
  }

  static int _count(Object? n) => (shareOf(n) ?? 0).toInt();

  /// Where each day begins: as far from the first as it is in time, and never over the one before it.
  List<double> _places(double room, double wide) {
    final at = [for (final one in _days) DateTime.parse('${one['on']}').millisecondsSinceEpoch];
    final span = at.last - at.first;
    final step = _days.length < 2 ? 0.0 : math.min(wide + _gap, room / (_days.length - 1));
    final places = [for (final one in at) span == 0 ? room / 2 : (one - at.first) / span * room];
    for (var n = 1; n < places.length; n++) {
      places[n] = math.max(places[n], places[n - 1] + step);
    }
    places.last = math.min(places.last, room);
    for (var n = places.length - 2; n >= 0; n--) {
      places[n] = math.min(places[n], places[n + 1] - step);
    }

    return places;
  }

  @override
  Widget build(BuildContext context) {
    if (_days.isEmpty) return const SizedBox.shrink();
    final most = _days.map((one) => _count(one['visits'])).fold(1, math.max);
    final tall = math.min(36.0, _high / most - _gap);
    final high = most * (tall + _gap);
    final chosen = _chosen ?? _days.length - 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Semantics(
          label: presenceSays(context, 'site.days'),
          value: dayWas(context, _days[chosen]),
          child: LayoutBuilder(
            builder: (context, box) {
              final wide = (box.maxWidth / _days.length * 0.7).clamp(3.0, 22.0);
              final places = _places(box.maxWidth - wide, wide);
              void choose(double x) {
                var near = 0;
                for (var n = 1; n < places.length; n++) {
                  if ((places[n] + wide / 2 - x).abs() < (places[near] + wide / 2 - x).abs()) {
                    near = n;
                  }
                }
                if (near != _chosen) setState(() => _chosen = near);
              }

              return GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTapDown: (touch) => choose(touch.localPosition.dx),
                onHorizontalDragUpdate: (touch) => choose(touch.localPosition.dx),
                child: SizedBox(
                  height: high + Space.two,
                  child: Stack(
                    children: [
                      for (final (n, day) in _days.indexed)
                        Positioned(
                          left: places[n],
                          width: wide,
                          bottom: 0,
                          child: _pile(context, day, tall, isChosen: n == chosen),
                        ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        Text(dayWas(context, _days[chosen]), style: context.type.bodySmall),
      ],
    );
  }

  Widget _pile(BuildContext context, Json day, double tall, {required bool isChosen}) {
    final (all, came, open) = (
      _count(day['visits']),
      _count(day['answered']),
      _count(day['not_known']),
    );
    final corner = BorderRadius.circular(Corner.mark);
    Widget stone(HueStep hue) => DecoratedBox(
      decoration: BoxDecoration(gradient: hue.run(), borderRadius: corner),
      child: const SizedBox.expand(),
    );

    return Column(
      mainAxisSize: MainAxisSize.min,
      spacing: _gap,
      children: [
        for (var n = 0; n < open; n++)
          SizedBox(
            height: tall,
            width: double.infinity,
            child: Hatched(radius: corner, step: 5),
          ),
        for (var n = 0; n < all - came - open; n++)
          SizedBox(height: tall, child: stone(context.hues.coral)),
        for (var n = 0; n < came; n++) SizedBox(height: tall, child: stone(context.hues.teal)),
        Container(height: 2, color: isChosen ? context.shades.text : Colors.transparent),
      ],
    );
  }
}

/// How one day went: how many of its visits were answered, and how many nobody can speak for.
String dayWas(BuildContext context, Json day, {bool isInList = true}) {
  final strings = Strings.of(context);
  final unknown = shareOf(day['not_known']) ?? 0;
  final on = isInList
      ? formatsOf(context).dayInList(day['on'] as String?)
      : dayOf(context, day['on']) ?? '';

  return beside(strings, [
    '$on: ${presenceSays(context, 'site.dayWas', {'answered': countOf(context, day['answered']), 'visits': countOf(context, day['visits'])})}',
    if (unknown > 0)
      '${amidLine(presenceSays(context, 'site.unknown'))}: ${countOf(context, unknown)}',
  ]);
}

/// How the site answers us: the share of our visits over the days they fell on. Where no visit counts, the last look in words.
class SiteLead extends StatelessWidget {
  const SiteLead(this.site, {super.key, this.grip, this.look, this.advice});

  final Json site;
  final Cuts? grip;

  /// Having it looked at now, for whoever may.
  final PageAct? look;
  final VoidCallback? advice;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: nameOfPlace(Strings.of(context), site),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final quiet = context.type.bodySmall;
        final answers = mapOf(site['availability']);
        final share = shareText(answers['percent']);
        final why = sentenceOf(strings, site['why']);
        final (look, kind) = lookOf(site['state']);
        final about = [
          ?countryName(strings, site['country']),
          ?languageName(strings, site['language']),
        ];

        return PartsBelow(spacing: Space.three, [
          PartsBelow(spacing: 0, [
            if (webAddress(site['address']) case final address?) AddressLine(address),
            if (about.isNotEmpty) Text(formatsOf(context).facts(about), style: quiet),
          ]),
          if (share == null)
            Text(presenceSays(context, 'looks.$look'), style: FigureSize.head.words(context))
          else
            PartsBelow(spacing: 0, [
              Text(share, style: FigureSize.lead.style(context)),
              Text(
                beside(strings, [
                  presenceSays(context, 'site.answered'),
                  presenceCounts(context, 'home.answersOf', answers['known']),
                ]),
                style: quiet,
              ),
            ]),
          VisitDays(rowsOf(answers['days'])),
          // How the last look went is said where it was not as usual.
          if (why != null || (share != null && kind != lookOf('unchanged').$2))
            Text(
              [if (share != null) presenceSays(context, 'looks.$look'), ?why].join(': '),
              style: quiet,
            ),
          AboveGrip(
            grip,
            child: Wrap(
              spacing: Space.four,
              runSpacing: Space.two,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (this.look case final act?) ActBar(firm: false, first: act),
                if (advice != null)
                  WordLink.on(presenceSays(context, 'site.advice'), onPressed: advice!),
              ],
            ),
          ),
        ]);
      },
    ),
  );
}

/// What the visits say besides: when it did not answer and why, when it was last read through, how long its certificate holds,
/// and every day by itself.
class SiteKnown extends StatelessWidget {
  const SiteKnown(this.site, {super.key});

  final Json site;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'site.$key');
    String? at(Object? moment) =>
        moment is String ? isolated(formatsOf(context).momentInList(moment)) : null;
    final answers = mapOf(site['availability']);
    final days = rowsOf(answers['days']).reversed;
    final walked = at(site['walked_at']);
    // What went wrong the same way is said once, with all its moments.
    final failed = <String, List<String>>{};
    for (final one in rowsOf(answers['last_failures'])) {
      if (at(one['at']) case final moment?) {
        failed.putIfAbsent(sentenceOf(strings, one['reason']) ?? '', () => []).add(moment);
      }
    }
    String? some(Object? n) => (shareOf(n) ?? 0) > 0 ? countOf(context, n) : null;

    return RowPanel(
      title: presenceSays(context, 'phone.known'),
      // What we do there and what we never do is said of every site, for whoever asks how the figures came about.
      foot: Text(t('subtitle'), style: context.type.bodySmall),
      children: [
        for (final MapEntry(key: why, value: moments) in failed.entries)
          EntryRow(
            lead: PointLight(context.hues.coral),
            name: t('failures'),
            about: [
              if (why.isNotEmpty) why,
              moments.join(strings.isArabic ? '؛ ' : '; '),
            ].join('\n'),
          ),
        EntryRow(
          name: t('walked'),
          figureText: walked,
          about: walked == null
              ? t('noPages')
              : presenceCounts(
                  context,
                  'home.${site['is_walk_whole'] == true ? 'whole' : 'partly'}',
                  site['pages_read'],
                ),
        ),
        EntryRow(
          name: t('certificate'),
          figureText:
              dayOf(context, site['certificate_until']) ?? strings('strategy.parts.notKnown'),
        ),
        if (at(site['tried_at']) case final moment?)
          EntryRow(name: t('lastVisit'), figureText: moment),
        FoldRow(
          name: t('visits'),
          about: days.isEmpty ? null : t('days'),
          figureText: countOf(context, answers['visits']),
          within: (context) => PartsBelow(spacing: Space.two, [
            SaidLines(answers['said']),
            Facts([
              (t('unknown'), some(answers['not_known'])),
              (t('shutOut'), some(answers['shut_out'])),
            ]),
            for (final day in days)
              Text(dayWas(context, day, isInList: false), style: context.type.bodyMedium),
          ]),
        ),
      ],
    );
  }
}

/// How long the page in the middle takes beside the slowest, and behind a press how that was measured.
class SiteSpeed extends StatelessWidget {
  const SiteSpeed(this.speed, {super.key});

  final Json speed;

  @override
  Widget build(BuildContext context) {
    String t(String key) => presenceSays(context, 'site.$key');
    final (middle, slowest) = (
      waitOf(context, speed['middle_ms']),
      waitOf(context, speed['slowest_ms']),
    );
    if (middle == null) {
      return Tile(title: t('speed'), about: t('speedSubtitle'), child: SaidLines(speed['said']));
    }
    final (half, all) = (shareOf(speed['middle_ms'])!, shareOf(speed['slowest_ms']) ?? 0);
    final most = math.max(1, math.max(half, all)).toDouble();
    Widget took(String name, String figure, num ms, HueStep hue) => EntryRow(
      name: name,
      figureText: figure,
      beneath: Bullet(value: ms.toDouble(), of: most, color: hue.hue, high: Space.two),
    );

    return RowPanel(
      title: t('speed'),
      children: [
        took(t('middle'), middle, half, context.hues.sky),
        if (slowest != null) took(t('slowest'), slowest, all, context.hues.amber),
        FoldRow(
          name: presenceSays(context, 'phone.measured'),
          about:
              '${t('measured')}: ${dayOf(context, speed['on']) ?? Strings.of(context)('strategy.parts.notKnown')}',
          within: (context) => PartsBelow(spacing: Space.two, [
            SaidLines(speed['said']),
            Facts([
              (t('size'), weightOf(context, speed['middle_bytes'])),
              (t('pagesTimed'), countOf(context, speed['pages'])),
              (
                t('measuredFrom'),
                switch (speed['from']) {
                  final String from => isolated(from),
                  _ => t('noPlace'),
                },
              ),
            ]),
            Text(t('speedSubtitle'), style: context.type.bodySmall),
          ]),
        ),
      ],
    );
  }
}

/// The pages of the last reading by what kind of page each is: how long it took against the slowest, the articles and prices on
/// it, and what is wrong with it. What most of them lack is said once at the foot.
class SitePages extends StatelessWidget {
  const SitePages(this.reader, {super.key, required this.site});

  final PresenceReader reader;
  final int site;

  @override
  Widget build(BuildContext context) => CenterList(
    title: presenceSays(context, 'site.pages'),
    ask: (filters, _) => reader.repository.pages(site, filters),
    filters: [
      FormAsk.choice(
        'kind',
        presenceSays(context, 'kind'),
        wordsOf(context, 'pageKinds.', pageKinds),
      ),
    ],
    none: (_, {required isNarrowed}) =>
        presenceSays(context, isNarrowed ? 'findings.noneSo' : 'site.noPages'),
    notes: (_) => [presenceSays(context, 'site.pagesSubtitle')],
    row: (one) => PageOfSite(one),
    // The whole reading arrives at once.
    leads: (context, rows, about) {
      final usual = _usual(context, rows);
      final slowest = rows.map((one) => shareOf(one['milliseconds']) ?? 0).fold<num>(1, math.max);

      return PartsBelow(spacing: Space.two, [
        about.line(),
        FirstFew(
          count: rows.length,
          most: 12,
          builder: (context, shown, more) {
            final kinds = <String, List<Json>>{};
            for (final one in rows.take(shown)) {
              kinds.putIfAbsent(codedOf(Strings.of(context), one['kind']) ?? '', () => []).add(one);
            }

            return PartsBelow(spacing: Space.two, [
              for (final (at, MapEntry(key: kind, value: some)) in kinds.entries.indexed)
                _ofKind(
                  context,
                  kind,
                  some,
                  slowest: slowest,
                  usual: usual,
                  foot: at == kinds.length - 1 && (usual != null || more.isNotEmpty)
                      ? PartsBelow(spacing: Space.two, [
                          if (usual != null)
                            Text(
                              presenceSays(context, 'site.lacksMost', {'what': usual}),
                              style: context.type.bodySmall,
                            ),
                          ...more,
                        ])
                      : null,
                ),
            ]);
          },
        ),
      ]);
    },
  );

  Widget _ofKind(
    BuildContext context,
    String kind,
    List<Json> some, {
    required num slowest,
    required String? usual,
    required Widget? foot,
  }) {
    final strings = Strings.of(context);
    final tongues = {for (final one in some) ?languageName(strings, one['language'])};

    return RowPanel(
      title: kind,
      about: tongues.length == 1 ? tongues.single : null,
      foot: foot,
      children: [
        for (final one in some)
          PageOfSite(one, slowest: slowest, usual: usual, saysLanguage: tongues.length > 1),
      ],
    );
  }

  /// What more than half of them lack, where it is the same.
  static String? _usual(BuildContext context, List<Json> rows) {
    final counts = <String, int>{};
    for (final one in rows) {
      if (lacksOf(context, one) case final lacks?) counts[lacks] = (counts[lacks] ?? 0) + 1;
    }

    return counts.entries
        .where((one) => one.value > 1 && one.value * 2 > rows.length)
        .firstOrNull
        ?.key;
  }
}

/// What a page does not say of itself, or null where it lacks nothing or was not read.
String? lacksOf(BuildContext context, Json page) {
  final build = mapOrNull(page['build']);
  if (build == null) return null;

  return namesOf(context, [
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
  ]);
}

/// One page of a site. Its address and all it lacks open under it.
class PageOfSite extends StatelessWidget {
  const PageOfSite(this.one, {super.key, this.slowest = 1, this.usual, this.saysLanguage = true});

  final Json one;
  final num slowest;

  /// What most pages lack, said once for all of them.
  final String? usual;
  final bool saysLanguage;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'site.$key');
    final notKnown = strings('strategy.parts.notKnown');
    final title = one['title'] as String?;
    final address = webAddress(one['address']);
    final ms = shareOf(one['milliseconds']);
    final isRead = mapOrNull(one['build']) != null;
    final lacks = lacksOf(context, one);
    final (look, kind) = lookOf(one['state']);
    final isUsual = kind == lookOf('unchanged').$2;
    final redirects = shareOf(one['redirects']) ?? 0;
    final why = sentenceOf(strings, one['why']);
    // Nothing is claimed of a page that was not read.
    final missing = isRead ? lacks ?? t('nothingLacks') : notKnown;
    final about = [
      if (!isUsual || why != null)
        [if (!isUsual) presenceSays(context, 'looks.$look'), ?why].join(': '),
      for (final product in rowsOf(one['products'])) ...[
        beside(strings, [
          if (product['name'] case final String name when name != title) isolated(name),
          ?_priceOf(context, product),
          if (product['availability'] case final String stock)
            presenceSays(context, 'stock.$stock'),
        ]),
        if (listOf(mapOf(product['price'])['doubts']).isNotEmpty) t('doubt'),
      ],
      if (!isRead || (lacks != null && lacks != usual)) '${t('lacks')}: $missing',
    ].where((line) => line.isNotEmpty).join('\n');

    return FoldRow(
      // One without a title goes by its path: whose site it is stands over all of them.
      name: isolated(title ?? _pathOf(address) ?? ''),
      about: about.isEmpty
          ? null
          : strings.isArabic
          ? isolateFiguresInProse(about)
          : about,
      figureText: waitOf(context, ms) ?? notKnown,
      beneath: ms == null
          ? null
          : Bullet(
              value: ms.toDouble(),
              of: slowest.toDouble(),
              color: context.hues.sky.hue,
              high: Space.one,
            ),
      within: (context) => PartsBelow(spacing: Space.one, [
        if (address != null) AddressLine(address),
        Facts([if (isRead) (t('lacks'), missing)]),
        if ([
              if (saysLanguage) ?languageName(strings, one['language']),
              if (redirects > 0) presenceCounts(context, 'site.redirects', redirects),
            ]
            case final more when more.isNotEmpty)
          Text(beside(strings, more), style: context.type.bodySmall),
      ]),
    );
  }

  static String? _pathOf(String? address) =>
      switch (address == null ? null : Uri.tryParse(address)?.path) {
        null || '' || '/' => address,
        final path => path,
      };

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
}

/// One site of ours between those of confirmed competitors, by the same measures: ours is the bar, each of theirs a stroke on
/// the same line. What was not read of somebody is not known, and never nought.
class SiteBeside extends StatelessWidget {
  const SiteBeside(this.beside, {super.key});

  final Json beside;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => presenceSays(context, 'site.$key');
    final (peers, measures) = (rowsOf(beside['peers']), rowsOf(beside['measures']));
    final said = sentenceOf(strings, beside['said']);
    if (peers.isEmpty) return Tile(title: t('beside'), child: SaidLines(beside['said']));
    bool isKnown(Json one) =>
        [mapOf(one['ours']), ...rowsOf(one['peers'])].any((fact) => shareOf(fact['value']) != null);
    final open = [
      for (final one in measures)
        if (!isKnown(one)) ?sentenceOf(strings, one['title']),
    ];

    return PartsBelow(spacing: Space.two, [
      RowPanel(
        title: t('beside'),
        about: [?said, t('besideSubtitle')].join('\n'),
        foot: open.isEmpty
            ? null
            : Text(
                presenceSays(context, 'phone.ofNobody', {
                  'what': formatsOf(context).list([for (final one in open) amidLine(one)]),
                }),
                style: context.type.bodySmall,
              ),
        children: [
          for (final one in measures)
            if (isKnown(one)) _measure(context, one, peers),
        ],
      ),
      RowPanel(
        title: t('readOf'),
        children: [
          for (final peer in peers)
            EntryRow(
              name: nameOfPlace(strings, peer),
              about: switch (dayOf(context, peer['read_at'])) {
                final day? => strings('strategy.parts.fresh.asOf', {'day': day}),
                null => sentenceOf(strings, peer['why']) ?? presenceSays(context, 'looks.never'),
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

  Widget _measure(BuildContext context, Json one, List<Json> peers) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => presenceSays(context, 'site.$key', args);
    final notKnown = strings('strategy.parts.notKnown');
    final isTime = one['key'] == 'middle_ms';
    String? said(Json fact) => isTime ? waitOf(context, fact['value']) : shareText(fact['value']);
    String? of(Json fact) => said(fact) == null || fact['some'] == null || fact['of'] == null
        ? null
        : t('measure', {
            'some': countOf(context, fact['some']),
            'of': countOf(context, fact['of']),
          });
    final ours = mapOf(one['ours']);
    final theirs = [
      for (final peer in peers)
        (
          nameOfPlace(strings, peer),
          rowsOf(one['peers']).where((fact) => fact['place_id'] == peer['place_id']).firstOrNull ??
              const <String, dynamic>{},
        ),
    ];
    final values = [shareOf(ours['value']), for (final (_, fact) in theirs) shareOf(fact['value'])];
    final most = isTime ? values.nonNulls.fold<num>(1, math.max) : 100;

    return EntryRow(
      name: sentenceOf(strings, one['title']) ?? '',
      figureText: said(ours) ?? notKnown,
      under: of(ours),
      about: [
        if (one['stands'] case final stands?) t('stands.$stands'),
        for (final (name, fact) in theirs)
          '$name: ${said(fact) ?? amidLine(notKnown)}${of(fact) == null ? '' : ' (${of(fact)})'}',
      ].join('\n'),
      beneath: OursAmongTheirs(values, most: most),
    );
  }
}

/// Ours as the bar and each of theirs as a stroke on the same line. What is not known of somebody has no stroke.
class OursAmongTheirs extends StatelessWidget {
  const OursAmongTheirs(this.values, {super.key, required this.most});

  /// Ours first.
  final List<num?> values;
  final num most;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: Space.four,
      child: Stack(
        alignment: Alignment.center,
        children: [
          Bullet(
            value: values.first?.toDouble(),
            of: most.toDouble(),
            color: context.hues.teal.hue,
            high: Space.two,
          ),
          for (final their in values.skip(1).nonNulls)
            Align(
              alignment: AlignmentDirectional(2 * (their / most).clamp(0.0, 1.0) - 1, 0),
              child: Container(
                width: 4,
                height: Space.four,
                decoration: bead(context, context.shades.text),
              ),
            ),
        ],
      ),
    ),
  );
}
