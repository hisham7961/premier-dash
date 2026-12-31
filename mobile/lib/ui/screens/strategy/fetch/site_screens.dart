/// One site: whether it answers and what it wants of us. And one page of it: what it says, and since when.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/strategy/sources_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../know/brands_drawn.dart' show leading;
import '../know/know_words.dart';
import '../parts/charts.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show AddressLine;
import '../parts/words.dart' show ListNote, PartsBelow, beside;
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'site_drawn.dart';
import 'sources_screens.dart' show askOfSite, choicesSaid;

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.fetch.$key', args);

String _phone(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.phone.fetch.$key', args);

String? _at(BuildContext context, Object? moment) =>
    moment is String ? formatsOf(context).dateTime(moment) : null;

/// The same in a row of a list: without the year that everybody knows.
String? _atInRow(BuildContext context, Object? moment) =>
    moment is String ? formatsOf(context).momentInList(moment) : null;

String? _day(BuildContext context, Object? on) => on is String ? formatsOf(context).date(on) : null;

String _count(BuildContext context, Object? number) => switch (shareOf(number)) {
  final value? => formatsOf(context).count(value),
  null => Strings.of(context)('strategy.parts.notKnown'),
};

/// A name in its own direction that begins where the page does, and can be taken along.
class _Host extends StatelessWidget {
  const _Host(this.name);

  final String name;

  @override
  Widget build(BuildContext context) => Semantics(
    header: true,
    child: Text(isolated(name), style: context.type.titleMedium, textAlign: readersEdge(context)),
  );
}

/// One site: how its last visits went, what it wants of us, its pages, and its rules behind a press.
class SiteScreen extends StatelessWidget {
  const SiteScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.site',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => repository.site(id),
          builder: (context, one) => Sides.led(_record(context, repository, one)),
        ),
      ];
    },
  );

  PageAct _closing(
    BuildContext context,
    WebSourcesRepository repository,
    Json one,
    String label,
    String to, {
    bool danger = false,
  }) => PageAct.asking(
    _t(context, 'site.$label'),
    (context) => askOfSite(
      context,
      title: _t(context, 'site.$label'),
      body: _t(context, 'site.${to}Note'),
      action: _t(context, 'site.$label'),
      danger: danger,
      asks: [
        FormAsk.choice(
          'because',
          _t(context, 'site.because'),
          choicesSaid(Strings.of(context), one['reasons']),
          required: true,
        ),
      ],
      send: (answers) => repository.stand(id, to, because: '${answers['because']}'),
    ),
  );

  List<Widget> _record(BuildContext context, WebSourcesRepository repository, Json one) {
    final strings = Strings.of(context);
    final standing = mapOf(one['standing'])['code'];
    final isOpen = standing == 'open';
    final limits = [for (final limit in rowsOf(one['limits'])) ?saidOf(strings, limit)];
    final exclude = _closing(context, repository, one, 'exclude', 'excluded', danger: true);
    final visits = rowsOf(one['visits']);
    final pages = rowsOf(one['read_pages']);

    // Not read any more, it waits to be opened again. What it lacks while it is read is told on the web.
    Widget wants(Cuts? grip) => Tile(
      rank: isOpen ? Rank.usual : Rank.signal,
      block: isOpen ? (hues) => hues.amber : null,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(_t(context, 'site.wants'), style: context.type.titleSmall)),
          if (!isOpen)
            ProseText(_t(context, 'site.${standing}Note'), style: context.type.titleMedium),
          for (final said in limits)
            ProseText(said, style: isOpen ? context.type.titleMedium : context.type.bodySmall),
          if (isOpen)
            ProseText(_t(context, 'phone.rulesOnTheWeb'), style: context.type.bodySmall)
          else
            ActBar(
              first: PageAct(_t(context, 'site.open'), (_) async {
                await repository.stand(id, 'open');

                return null;
              }),
              others: [if (standing != 'excluded') exclude],
            ),
        ]),
      ),
    );

    return [
      leading(
        context,
        (grip) => _SiteLead(
          one,
          grip: grip,
          acts: [
            if (isOpen) ...[_closing(context, repository, one, 'pause', 'paused'), exclude],
          ],
        ),
        !isOpen || limits.isNotEmpty ? wants : null,
      ),
      if (pages.isEmpty)
        ListNote(_t(context, 'site.noPages'))
      else
        RowPanel(
          title: _t(context, 'site.pages'),
          children: [
            for (final page in pages.take(_atOnce)) _page(context, page),
            if (pages.length > _atOnce)
              FoldRow(
                name: strings('legal.document.showAll'),
                figureText: '+${_count(context, pages.length - _atOnce)}',
                within: (context) =>
                    PartsBelow([for (final page in pages.skip(_atOnce)) _page(context, page)]),
              ),
          ],
        ),
      RowPanel(
        children: [
          FoldRow(
            name: _t(context, 'site.rules'),
            about: switch ([
              if (mapOf(one['kind'])['code'] != 'unknown') saidOf(strings, one['kind']),
              if (one['publisher'] case final String name) isolated(name),
            ].nonNulls.toList()) {
              [] => null,
              final said => said.join(strings.isArabic ? '، ' : ', '),
            },
            within: (context) => _Rules(one),
          ),
          if (visits.isNotEmpty)
            FoldRow(
              name: _t(context, 'visits.each'),
              about: _t(context, 'visits.subtitle'),
              figureText: _count(context, visits.length),
              within: (context) => PartsBelow([
                for (final visit in visits)
                  EntryRow(
                    name:
                        saidOf(strings, visit['state']) ??
                        _t(context, 'visits.kinds.${visit['what']}'),
                    about: beside(strings, [
                      _t(context, 'visits.kinds.${visit['what']}'),
                      _at(context, visit['at']),
                      saidOf(strings, visit['reason']) ??
                          (visit['status'] == null
                              ? null
                              : _t(context, 'visits.status', {
                                  'status': isolated('${visit['status']}'),
                                })),
                    ]),
                  ),
              ]),
            ),
        ],
      ),
      if (!isOpen || limits.isEmpty) ListNote(_t(context, 'phone.rulesOnTheWeb')),
    ];
  }

  static const int _atOnce = 5;

  Widget _page(BuildContext context, Json page) {
    final strings = Strings.of(context);
    final state = mapOf(page['state'])['code'];
    final tap = centerTap(
      context,
      '/strategy/sources/pages/${page['id']}',
      auth: auth,
      filters: filters,
    );

    return EntryRow(
      name: isolated('${page['title'] ?? page['address']}'),
      // That a page was read is the usual case: only another one is said.
      state: cameOf(state) == Came.read
          ? null
          : NewsMark(saidOf(strings, page['state']) ?? '', news: News.watch),
      about: [
        if (page['title'] != null) isolated('${page['address']}'),
        if (cameOf(state) != Came.read) ?saidOf(strings, page['reason']),
        if (_atInRow(context, page['visited_at']) case final date?)
          _t(context, 'site.visitedAt', {'date': date}),
      ].join('\n'),
      goesOn: tap != null,
      onTap: tap,
    );
  }
}

class _SiteLead extends StatelessWidget {
  const _SiteLead(this.one, {required this.acts, this.grip});

  final Json one;
  final List<PageAct> acts;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOpen = mapOf(one['standing'])['code'] == 'open';
    final visits = rowsOf(one['visits']);
    final asked = [
      for (final visit in visits)
        if (cameOf(mapOf(visit['state'])['code']) != Came.unasked) visit,
    ];
    final read = asked.where((one) => cameOf(mapOf(one['state'])['code']) == Came.read).length;
    final since = _day(context, one['standing_since']);
    final lines = [
      saidOf(strings, one['because']),
      if (since != null) _t(context, 'site.since', {'date': since}),
      if (_at(context, one['last_success_at']) case final at?)
        _t(context, 'site.lastRead', {'at': at})
      else
        _t(context, 'site.neverRead'),
      if (_at(context, one['last_error_at']) case final at?)
        _t(context, 'site.lastFailed', {
          'at': at,
          'why': saidOf(strings, one['last_error']) ?? '',
        }).trim(),
      if (_at(context, one['rests_until']) case final at?)
        _t(context, 'site.restsUntil', {'at': at}),
    ].nonNulls;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          _Host('${one['host']}'),
          if (!isOpen || asked.isEmpty)
            ProseText(saidOf(strings, one['standing']) ?? '', style: context.type.headlineMedium),
          if (asked.isNotEmpty)
            PartsBelow(spacing: 0, [
              Text(_t(context, 'visits.title'), style: context.type.bodySmall),
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.two,
                children: [
                  Text(
                    _count(context, read),
                    style: (isOpen ? FigureSize.lead : FigureSize.head).style(context),
                  ),
                  Text(
                    _phone(context, 'succeeded', {'n': _count(context, asked.length)}),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
            ]),
          if (visits.isEmpty)
            ProseText(_t(context, 'visits.none'), style: context.type.bodySmall)
          else
            VisitsByDay(visits),
          PartsBelow(spacing: 0, [
            for (final line in lines) ProseText(line, style: context.type.bodySmall),
          ]),
          if (acts.isNotEmpty) ActBar(others: acts),
          if (grip != null) AboveGrip(grip),
        ]),
      ),
    );
  }
}

/// The rules of a site: its own first, and under them those that are as everywhere.
class _Rules extends StatelessWidget {
  const _Rules(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String field(String key) => _t(context, 'site.fields.$key');
    String yesNo(Object? value) => _t(context, value == true ? 'site.yes' : 'site.no');
    String own(String key, [String? unit]) => one[key] == null
        ? _t(context, 'site.asEverywhere')
        : unit == null
        ? _count(context, one[key])
        : _t(context, 'site.$unit', {'n': _count(context, one[key])});
    final closed = listOf(one['closed_paths']);
    final rules = <(String, String?, bool)>[
      (field('kind'), saidOf(strings, one['kind']), false),
      (field('publisher'), one['publisher'] as String?, false),
      (field('licence'), one['licence'] as String?, false),
      (field('robots'), _t(context, 'site.robots.${one['robots']}'), false),
      (field('seconds_between'), own('seconds_between', 'seconds'), one['seconds_between'] == null),
      (field('pages_a_day'), own('pages_a_day'), one['pages_a_day'] == null),
      (field('keeps_wording'), yesNo(one['keeps_wording']), one['keeps_wording'] == true),
      (field('keep_days'), own('keep_days', 'days'), one['keep_days'] == null),
      (field('excerpt_length'), own('excerpt_length', 'characters'), one['excerpt_length'] == null),
      (field('may_render'), yesNo(one['may_render']), one['may_render'] == true),
      (field('with_subdomains'), yesNo(one['with_subdomains']), one['with_subdomains'] != true),
      (field('closed_paths'), closed.isEmpty ? null : isolated(closed.join('  ')), false),
    ];
    List<(String, Object)> those({required bool isUsual}) => [
      for (final (label, value, usual) in rules)
        if (value != null && usual == isUsual) (label, value),
    ];
    final usual = those(isUsual: true);

    return PartsBelow([
      Pairs(those(isUsual: false)),
      if (one['terms_address'] case final String address)
        PartsBelow(spacing: 0, [
          Text(_t(context, 'site.terms'), style: context.type.bodySmall),
          AddressLine(address),
        ]),
      if (usual.isNotEmpty) ...[
        Text(
          _t(context, 'site.usualRules', {'n': _count(context, usual.length)}),
          style: context.type.titleSmall,
        ),
        Pairs(usual),
      ],
    ]);
  }
}

/// What a page may say of the stock of a product, in a word of a program.
const _stock = {
  'in_stock',
  'out_of_stock',
  'limited',
  'in_store_only',
  'pre_order',
  'back_order',
  'made_to_order',
  'reserved',
  'discontinued',
};

String _codeOf(Json fact) => '${mapOf(fact['attribute'])['code']}';

String _valueOf(Strings strings, Json fact) {
  if (_codeOf(fact) == 'availability' && _stock.contains(fact['value'])) {
    return strings('strategy.presence.stock.${fact['value']}');
  }
  if (fact['currency'] != null) {
    return KnowWords(strings, const {}).amount(fact['value'], fact['currency']);
  }

  // A day and a count are written as everywhere.
  final formats = Formats(strings.locale.languageCode);
  final written = '${fact['value'] ?? ''}';
  if (RegExp(r'^\d{4}-\d\d-\d\d$').hasMatch(written)) return formats.date(written);
  if (const {'views', 'reviews'}.contains(_codeOf(fact)) && fact['unit'] == null) {
    if (num.tryParse(written) case final count?) return formats.count(count);
  }

  return isolated(
    [fact['value'], fact['unit']].nonNulls.where((one) => '$one'.isNotEmpty).join(' '),
  );
}

/// How it was found: whose word it is, and where on the page it stood.
String _howOf(Strings strings, Json fact) =>
    together(strings, [?saidOf(strings, fact['nature']), ?saidOf(strings, fact['method'])]);

/// The facts about one thing, with what a page of a thing is opened for first: its price and whether it is there.
typedef _Said = ({String? name, List<Json> facts});

Json? _priceOf(_Said? said) => said?.facts.where((fact) => _codeOf(fact) == 'price').firstOrNull;

List<_Said> _things(Json one) {
  final found = <Object?, List<Json>>{};
  for (final fact in rowsOf(one['facts'])) {
    found.putIfAbsent(fact['item'], () => []).add(fact);
  }
  int rankOf(Json fact) => switch (_codeOf(fact)) {
    'price' => 0,
    'availability' => 1,
    _ => 2,
  };
  final all = [
    for (final facts in found.values)
      if (facts.map((one) => one['about']).nonNulls.firstOrNull case final name)
        (
          name: name == null || '$name'.trim().isEmpty ? null : '$name',
          facts: switch ([
            // A name that only repeats the heading over it says nothing, unless it is all that is said.
            for (final fact in facts)
              if (!const {'name', 'title'}.contains(_codeOf(fact)) || fact['value'] != name) fact,
          ]) {
            [] => facts,
            final more => [
              for (final rank in const [0, 1, 2])
                for (final fact in more)
                  if (rankOf(fact) == rank) fact,
            ],
          },
        ),
  ];

  // What the page says most of comes first, and among equals what stands first on it.
  return [
    for (final (_, one)
        in (all.indexed.toList()..sort(
          (a, b) => switch (b.$2.facts.length.compareTo(a.$2.facts.length)) {
            0 => a.$1.compareTo(b.$1),
            final more => more,
          },
        )))
      one,
  ];
}

/// One page as it was read: what it says of the thing it is about, since when, and each fact with its words.
class ReadPageScreen extends StatelessWidget {
  const ReadPageScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.readPage',
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = WebSourcesRepository(subject.desk);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => repository.page(id),
          builder: (context, one) => Sides.led(_record(context, repository, one)),
        ),
      ];
    },
  );

  List<Widget> _record(BuildContext context, WebSourcesRepository repository, Json one) {
    final strings = Strings.of(context);
    final versions = rowsOf(one['versions']);
    final newest = versions.firstOrNull;
    final facts = rowsOf(one['facts']);
    final things = _things(one);
    final all = (shareOf(one['facts_in_all']) ?? 0).toInt();
    final hows = <String, int>{};
    for (final fact in facts) {
      final how = _howOf(strings, fact);
      if (how.isNotEmpty) hows[how] = (hows[how] ?? 0) + 1;
    }
    final usual = hows.isEmpty
        ? null
        : hows.entries.reduce((a, b) => b.value > a.value ? b : a).key;
    final doubts = [
      ?saidOf(strings, one['reason']),
      for (final sign in rowsOf(newest?['signs'])) ?saidOf(strings, sign),
    ];
    final isRead = cameOf(mapOf(one['state'])['code']) == Came.read;
    final mayTranslate = facts.isNotEmpty && auth.user?.can('strategy.use_ai') == true;
    // What stands large above is not said once more: its words lie behind a press, unless something is doubted.
    final isPriced = _priceOf(things.firstOrNull) != null && isRead;
    bool isLed(Json fact) =>
        isPriced &&
        const {'price', 'availability'}.contains(_codeOf(fact)) &&
        rowsOf(fact['doubts']).isEmpty &&
        rowsOf(fact['translations']).isEmpty;
    Widget thing(_Said said, {required bool isFirst, Widget? foot}) {
      final led = [if (isFirst) ...said.facts.where(isLed)];

      return RowPanel(
        title: isFirst && said.name == one['title']
            ? _phone(context, 'said')
            : said.name == null
            ? null
            : isolated(said.name!),
        foot: foot,
        children: [
          for (final fact in said.facts)
            if (!led.contains(fact)) _Fact(fact, usual: usual),
          if (led.isNotEmpty)
            FoldRow(
              name: together(strings, [
                for (final fact in led) ?saidOf(strings, fact['attribute']),
              ]),
              about: _t(context, 'page.factsNote'),
              within: (context) => PartsBelow([for (final fact in led) _Fact(fact, usual: usual)]),
            ),
        ],
      );
    }

    // How all of it was read, and the words in the other language: at the foot of the last of what is said.
    final read = PartsBelow(spacing: Space.two, [
      ListNote(
        [
          if (all > facts.length)
            _t(context, 'page.firstFacts', {
              'shown': _count(context, facts.length),
              'all': _count(context, all),
            })
          else
            _t(context, 'page.factsNote'),
          if (usual != null && facts.length > 1) _t(context, 'page.usually', {'how': usual}),
        ].join(' '),
      ),
      if (mayTranslate)
        ActBar(
          firm: false,
          first: PageAct(_t(context, 'page.translate'), (_) async {
            await repository.translate(id, strings.isArabic ? 'ar' : 'en');

            return null;
          }),
        ),
    ]);

    Widget doubted(Cuts? grip) => Tile(
      block: (hues) => hues.amber,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          BesideGrip(grip, child: Text(_phone(context, 'doubt'), style: context.type.titleSmall)),
          for (final said in doubts) ProseText(said, style: context.type.titleMedium),
        ]),
      ),
    );

    return [
      leading(
        context,
        (grip) => _PageLead(one, first: things.firstOrNull, grip: grip),
        doubts.isEmpty ? null : doubted,
      ),
      for (final (at, said) in things.indexed)
        thing(said, isFirst: at == 0, foot: at == things.length - 1 ? read : null),
      if (facts.isEmpty) Tile(child: ListNote(_t(context, 'page.noFacts'))),
      RowPanel(
        children: [
          FoldRow(
            name: _t(context, 'versions.title'),
            about: versions.isEmpty
                ? _t(context, 'versions.none')
                : strings.plural('strategy.fetch.versions.note', versions.length),
            figureText: versions.isEmpty ? null : _count(context, versions.length),
            within: (context) => PartsBelow([
              for (final version in versions)
                EntryRow(
                  name: _day(context, version['observed_at']) ?? '',
                  about: beside(strings, [
                    _t(context, 'versions.because.${version['because']}'),
                    if (_day(context, version['published_on']) case final on?)
                      _t(context, 'versions.publishedOn', {'day': on}),
                  ]),
                  figureText: _count(context, version['number']),
                ),
            ]),
          ),
          FoldRow(
            name: _t(context, 'visits.title'),
            about: saidOf(strings, one['state']),
            within: (context) => PartsBelow([
              AddressLine('${one['address']}'),
              Pairs([
                for (final (key, value) in <(String, String?)>[
                  if (one['canonical_address'] != one['address'])
                    (
                      'canonical',
                      one['canonical_address'] == null
                          ? null
                          : isolated('${one['canonical_address']}'),
                    ),
                  ('visited', _at(context, one['visited_at'])),
                  ('read', _at(context, one['read_at']) ?? _t(context, 'neverYet')),
                  ('published', _day(context, newest?['published_on'])),
                  ('changed', _at(context, one['changed_at'])),
                ])
                  if (value != null) (_t(context, 'page.$key'), value),
              ]),
            ]),
          ),
        ],
      ),
    ];
  }
}

/// What the page says, large: the price it asks and whether the thing is there, or its own title. Under it the
/// course from the first reading to our last visit.
class _PageLead extends StatelessWidget {
  const _PageLead(this.one, {required this.first, this.grip});

  final Json one;
  final _Said? first;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final versions = [
      for (final version in rowsOf(one['versions']))
        ?DateTime.tryParse('${version['observed_at']}'),
    ];
    final seen = DateTime.tryParse('${one['visited_at']}');
    final read = DateTime.tryParse('${one['read_at']}') ?? seen;
    final came = cameOf(mapOf(one['state'])['code']);
    final price = _priceOf(first);
    final stock = first?.facts.where((fact) => _codeOf(fact) == 'availability').firstOrNull;
    final title = one['title'] ?? first?.name;
    // Of a page nobody could read its state is the answer; what it said before stands under it.
    final isLost = came != Came.read;
    final since = _day(context, one['changed_at']);
    final last = _day(context, one['visited_at']);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => MediaQuery.withClampedTextScaling(
          maxScaleFactor: 1.5,
          child: PartsBelow(spacing: Space.three, [
            PartsBelow(spacing: 0, [
              Text(
                isolated('${one['host']}'),
                style: context.type.bodySmall,
                textAlign: readersEdge(context),
              ),
              if (title != null)
                Semantics(
                  header: true,
                  child: ProseText(
                    isolated('$title'),
                    style: price == null && !isLost
                        ? context.type.headlineMedium
                        : context.type.titleMedium,
                  ),
                ),
            ]),
            if (isLost)
              ProseText(saidOf(strings, one['state']) ?? '', style: context.type.headlineMedium)
            else if (price != null)
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.three,
                runSpacing: Space.one,
                children: [
                  Text(_valueOf(strings, price), style: FigureSize.head.style(context)),
                  if (stock != null)
                    Text(_valueOf(strings, stock), style: context.type.titleMedium),
                ],
              ),
            if (versions.isNotEmpty && seen != null && read != null) ...[
              PageCourse(
                versions: versions,
                readTo: read,
                seenTo: seen,
                says: _phone(context, 'course', {
                  'from': _day(context, versions.last.toIso8601String()),
                  'to': last,
                  'n': _count(context, versions.length),
                }),
              ),
              // The two ends of the course, in its own direction.
              Row(
                textDirection: TextDirection.ltr,
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  Expanded(
                    child: Text(
                      since == null ? '' : _phone(context, 'since', {'day': since}),
                      textDirection: Directionality.of(context),
                      textAlign: TextAlign.left,
                      style: context.type.bodySmall,
                    ),
                  ),
                  Expanded(
                    child: Text(
                      last == null ? '' : _phone(context, 'seen', {'day': last}),
                      textDirection: Directionality.of(context),
                      textAlign: TextAlign.right,
                      style: context.type.bodySmall,
                    ),
                  ),
                ],
              ),
            ] else if (last != null)
              ProseText(_phone(context, 'seen', {'day': last}), style: context.type.bodySmall),
            if (grip != null) AboveGrip(grip),
          ]),
        ),
      ),
    );
  }
}

/// One fact with the words it was read from, what is doubted about it, and its words in another language.
class _Fact extends StatelessWidget {
  const _Fact(this.fact, {required this.usual});

  final Json fact;

  /// How most of them were found, which is said once under all of them.
  final String? usual;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final how = _howOf(strings, fact);
    final value = _valueOf(strings, fact);
    final isLong = value.length > 28;
    final label = Text(saidOf(strings, fact['attribute']) ?? '', style: context.type.bodyMedium);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: PartsBelow(spacing: Space.one, [
        if (isLong) ...[
          label,
          ProseText(value, style: context.type.titleSmall),
        ] else
          // The figure ends where its row does, and goes under the name where both have no room.
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: Space.three,
              children: [
                label,
                Text(value, style: context.type.titleMedium),
              ],
            ),
          ),
        if (how.isNotEmpty && how != usual) ProseText(how, style: context.type.bodySmall),
        for (final doubt in rowsOf(fact['doubts']))
          NewsMark(saidOf(strings, doubt) ?? '', news: News.watch),
        // The words it was read from, where they are more than the value once more.
        if (fact['excerpt'] case final String words
            when words.isNotEmpty && words != '${fact['value']}' && words != fact['about'])
          QuoteText(words),
        for (final other in rowsOf(fact['translations'])) ...[
          QuoteText('${other['words'] ?? ''}'),
          ProseText(
            _t(context, 'page.translatedBy', {
              'name': isolated('${other['by'] ?? ''}'),
              'date': _day(context, other['on']) ?? '',
            }),
            style: context.type.bodySmall,
          ),
        ],
      ]),
    );
  }
}
