/// The markets a company looks at, and one of them: why it is looked at, what is known of it and who says
/// so, what the law asks for there, and how our offers stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' as kit;
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show today;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../know/brands_drawn.dart' show leading;
import '../parts/charts.dart' show PricesSeen;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/former.dart';
import '../parts/listing.dart';
import '../parts/project.dart' show placesOfCurrency;
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard;
import '../parts/words.dart' show PartsBelow;
import 'entry_parts.dart';
import 'market_desk.dart';
import 'market_drawn.dart';
import 'markets_drawn.dart';
import 'offer_stock.dart';

class MarketsScreen extends StatelessWidget {
  const MarketsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => MarketListsPage(
    page: 'strategy.markets',
    auth: auth,
    filters: filters,
    parts: (context, desk) => [
      _Markets(desk, start: start),
      kit.Tile(
        padding: kit.Tile.room,
        child: PartsBelow(spacing: Space.two, [
          if (desk.tap(context, '/strategy/expansion') case final compare?)
            kit.EntryRow(name: desk.t('list.compare'), goesOn: true, onTap: compare),
          if (desk.mayFollow) OnTheWeb(desk.t('phone.marketsOnTheWeb')),
        ]),
      ),
    ],
  );
}

/// What this app leaves to the web, said where somebody would look for it.
class OnTheWeb extends StatelessWidget {
  const OnTheWeb(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}

/// Setting a market aside takes the reason along.
PageAct setMarketAside(MarketDesk desk, Json one) => askingAct(
  desk.t('market.setAside'),
  title: desk.t('market.setAsideTitle', {'name': named(desk.name(one))}),
  said: desk.t('market.isSetAside'),
  reason: true,
  send: (answers) async {
    await desk.repository.decide(idOf(one['id']), 'set_aside', because: answers['reason']);

    return null;
  },
);

PageAct followMarket(MarketDesk desk, Json one) => PageAct(desk.t('market.follow'), (_) async {
  await desk.repository.decide(idOf(one['id']), 'followed');

  return desk.t('market.isFollowed');
});

/// That the company's profile leaves the market out, or a part of it.
String? leftOutText(MarketDesk desk, Json one) => one['is_left_out_by_the_profile'] == true
    ? desk.t('list.leftOut')
    : switch (desk.names(rowsOf(one['left_out']))) {
        null => null,
        final places => desk.t('list.leftOutIn', {'places': places}),
      };

class _Markets extends StatefulWidget {
  const _Markets(this.desk, {required this.start});

  final MarketDesk desk;
  final Map<String, String> start;

  @override
  State<_Markets> createState() => _MarketsState();
}

class _MarketsState extends State<_Markets> {
  /// The regions that were seen, by code: one that is chosen keeps its name when the others leave.
  final _regions = <String, String>{};
  int? _total;

  MarketDesk get _desk => widget.desk;

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await _desk.repository.markets(filters, page);
    if (mounted) {
      setState(() {
        _total = (mapOf(answer['meta'])['total'] as num?)?.toInt();
        _regions.addAll(regionsOf(_desk, rowsOf(answer['data'])));
      });
    }

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final desk = _desk;

    return CenterList(
      title: '',
      search: desk.t('list.search'),
      start: widget.start,
      filters: [
        FormAsk.choice('relation', desk.t('ranking.relation'), desk.options('relations')),
        FormAsk.choice('state', desk.t('entries.state'), desk.options('states')),
        ...marketFilters(desk, _regions, linked: widget.start['region']),
        FormAsk.choice('offer', desk.t('form.offer'), desk.offersWith(widget.start['offer'])),
      ],
      ask: _ask,
      counted: (_, total) => desk.many('list.count', total),
      none: (_, {required isNarrowed}) =>
          nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: desk.t('list.none')),
      firstStep: (_) => const SizedBox.shrink(),
      row: (one) => _row(context, one),
      leads: (context, rows, about) => _pieces(context, rows, about.line()),
      notes: (answer) => [
        if (mapOf(answer['meta'])['withheld'] == true)
          desk.strings('strategy.parts.region.withheld'),
        if (mapOf(answer['meta'])['official_is_off_because'] case final why?) ...[
          desk.t('list.officialOff'),
          ?sentenceOf(desk.strings, why),
        ],
      ],
    );
  }

  /// What we know of those that are followed leads, and the first nobody has answered waits beside it. Under the one line
  /// of the list stand the others: those worth a look, those nothing is known of, and folded what was left.
  Widget _pieces(BuildContext context, List<Json> rows, Widget line) {
    final desk = _desk;
    List<Json> standing(String state) => [
      for (final one in rows)
        if (wordOf(one['state']) == state) one,
    ];
    final (suggested, aside, gone) = (
      standing('suggested'),
      standing('set_aside'),
      standing('gone'),
    );
    // Whatever is none of those is looked at.
    final followed = [
      for (final one in rows)
        if (![...suggested, ...aside, ...gone].contains(one)) one,
    ];
    final known = followed.where(isKnown).toList();
    // Where nothing is known of any of them their names lead.
    final leads = known.isEmpty ? followed : known;
    final unknown = known.isEmpty
        ? const <Json>[]
        : followed.where((one) => !isKnown(one)).toList();
    // Where the region of none is on record, the piece that leads says it for all.
    final noneHasRegion =
        leads.isNotEmpty &&
        rows.any(lacksRegion) &&
        rows.every((one) => mapOrNull(one['place']) == null || lacksRegion(one));
    Widget row(Json one) => _row(context, one, saysNoRegion: !noneHasRegion);
    // Pages that are still to come could add to any of them, so they are counted once all are here.
    final isWhole = _total == rows.length;
    Widget lead(kit.Cuts? grip) => MarketLanes(
      leads,
      desk: desk,
      count: isWhole ? followed.length : null,
      grip: grip,
      saysNoRegion: !noneHasRegion,
      noneHasRegion: noneHasRegion,
    );
    Widget first(kit.Cuts? grip) => WorthALook(
      suggested.first,
      desk: desk,
      count: isWhole ? suggested.length : null,
      grip: grip,
    );
    Widget folded(String name, String key, List<Json> some) => kit.FoldRow(
      name: isWhole ? desk.many(key, some.length) : name,
      within: (context) => PartsBelow(spacing: 0, [for (final one in some) row(one)]),
    );
    final head = leads.isEmpty
        ? suggested.isEmpty
              ? null
              : first(null)
        : leading(context, lead, suggested.isEmpty ? null : first);
    final rest = PartsBelow(spacing: Space.two, [
      line,
      if (suggested.length > 1)
        kit.RowPanel(
          title: desk.t('list.alsoSuggested'),
          children: [for (final one in suggested.skip(1)) row(one)],
        ),
      if (unknown.isNotEmpty)
        kit.RowPanel(
          title: desk.t('phone.nothingKnown'),
          children: [for (final one in unknown) row(one)],
        ),
      // Asked for alone they stand open, each kind under its own name.
      if (head == null)
        for (final (name, some) in [('phone.setAside', aside), ('phone.gone', gone)])
          if (some.isNotEmpty)
            kit.RowPanel(title: desk.t(name), children: [for (final one in some) row(one)]),
      if (head != null && (aside.isNotEmpty || gone.isNotEmpty))
        kit.RowPanel(
          children: [
            if (aside.isNotEmpty) folded(desk.t('phone.setAside'), 'list.setAside', aside),
            if (gone.isNotEmpty) folded(desk.t('phone.gone'), 'list.gone', gone),
          ],
        ),
    ]);

    return head == null ? rest : kit.Sides.led([head, rest]);
  }

  /// One that does not lead: what it is, and what speaks for it or why it was left.
  Widget _row(BuildContext context, Json one, {bool saysNoRegion = true}) {
    final desk = _desk;
    final state = wordOf(one['state']);
    final (isSuggested, isOver) = (state == 'suggested', state == 'set_aside' || state == 'gone');

    return kit.EntryRow(
      name: desk.name(one),
      about: [
        ?aboutMarket(desk, one, saysRelation: true, saysNoRegion: saysNoRegion),
        if (isSuggested || state == 'gone') ...sentencesOf(desk.strings, one['because']),
        if (isSuggested || isKnown(one) && !isOver) knownOf(desk, one),
      ].join('\n'),
      onTap: desk.tap(context, '/strategy/markets/${one['id']}'),
      goesOn: true,
      beneath: switch (one['decided_because']) {
        final String why when state == 'set_aside' => QuoteText(why),
        _ when isSuggested && desk.mayFollow => ActBar(
          firm: false,
          first: followMarket(desk, one),
          others: [setMarketAside(desk, one)],
        ),
        _ => null,
      },
    );
  }
}

/// The regions of some markets, by code with their names.
Map<String, String> regionsOf(MarketDesk desk, List<Json> markets) => {
  for (final one in markets)
    if (mapOrNull(mapOf(one['place'])['region']) case final region?)
      '${region['code']}': desk.name(region),
};

/// What both the list and the comparison are narrowed by. The names of the [regions] come with the answers,
/// so the one a link names is a choice before any of them is known.
List<FormAsk> marketFilters(MarketDesk desk, Map<String, String> regions, {String? linked}) => [
  FormAsk.choice('kind', desk.t('form.kind'), desk.options('kinds')),
  if (desk.withLinked([
        for (final MapEntry(key: code, value: name) in regions.entries) (code, name, null),
      ], linked)
      case final known when known.isNotEmpty)
    FormAsk.choice('region', desk.t('list.region'), known),
  FormAsk.choice(
    'buyers',
    desk.t('form.buyers'),
    desk.options('buyers', only: const ['consumers', 'businesses']),
  ),
  FormAsk.choice('model', desk.t('form.models'), desk.options('models')),
];

int countOfNumber(Object? raw) => (raw as num?)?.toInt() ?? 0;

class MarketScreen extends StatelessWidget {
  const MarketScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// `said.topic` narrows what was written down in words.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => MarketRecordPage(
    page: 'strategy.market',
    auth: auth,
    filters: filters,
    load: (repository) async {
      final one = await repository.market(id);
      final first = numbersLead(one) || wordOf(one['state']) == 'followed'
          ? firstMeasure(one)
          : null;

      return {
        ...one,
        // The years of the number that leads come with the page, so that nothing on it moves once it stands. Where they
        // do not come their own place asks for them again and says so.
        if (first != null)
          'years': await repository
              .series(id, first)
              .then<Json?>((years) => years, onError: (Object _) => null),
      };
    },
    parts: (context, desk, one) {
      final state = wordOf(one['state']);
      final isFollowed = !const ['suggested', 'set_aside', 'gone'].contains(state);
      final isCountry = wordOf(one['kind']) == 'country';
      final years = mapOrNull(one['years']);

      return [
        Sides.led([
          leading(
            context,
            (grip) => MarketLead(one, desk: desk, years: years, grip: grip),
            (grip) => MarketNext(
              one,
              desk: desk,
              years: years,
              grip: grip,
              write: desk.mayJudge ? _write(desk) : null,
              follow: desk.mayFollow && state != 'followed' ? followMarket(desk, one) : null,
              others: [
                if (desk.mayFollow) ...[
                  // Where the company sells already is not for this page to leave.
                  if (state != 'set_aside' && !(isCountry && wordOf(one['relation']) == 'present'))
                    setMarketAside(desk, one),
                  if (isCountry && state != 'set_aside')
                    PageAct(desk.t('market.readOfficial'), (_) async {
                      final answer = await desk.repository.readOfficial(id);

                      return sentenceOf(desk.strings, answer['said']) ?? desk.t('market.isRead');
                    }),
                ],
              ],
              gaps: desk.tap(context, '/strategy/gaps?of=$id'),
            ),
          ),
          // A market that waits for its answer has that beside the lead, and here what the other two would have said there.
          if (!isFollowed)
            Tile(
              title: desk.t(numbersLead(one) ? 'market.hasToHold' : 'numbers.title'),
              child: PartsBelow(spacing: Space.three, [
                numbersLead(one) ? ToHold(one, desk: desk) : NumbersRead(one, desk: desk),
                if (desk.mayJudge) ActBar(firm: false, first: _write(desk)),
              ]),
            ),
          LawCard(
            mapOf(one['law']),
            title: desk.t('market.law'),
            opens: (link) => link == null ? null : desk.tap(context, link),
          ),
          _Offers(desk, market: id),
          if (rowsOf(one['entries']) case final entries when entries.isNotEmpty)
            EntryRows(
              desk,
              entries,
              title: desk.t('market.entries'),
              foot: desk.mayPrepare ? OnTheWeb(desk.t('phone.papersOnTheWeb')) : null,
              isWithin: true,
            )
          else
            RowPanel(
              title: desk.t('market.entries'),
              foot: desk.mayPrepare ? OnTheWeb(desk.t('phone.papersOnTheWeb')) : null,
              children: [ProseText(desk.t('market.noEntries'))],
            ),
          _words(context, desk),
          _about(context, desk, one),
        ]),
      ];
    },
  );

  Widget _other(BuildContext context, MarketDesk desk, Json market, {String? how}) => kit.EntryRow(
    name: isolated(desk.name(market)),
    about: desk.formats.facts([?how, desk.label(market['kind'])]),
    onTap: desk.tap(context, '/strategy/markets/${market['id']}'),
    goesOn: true,
  );

  /// What people there said and what was seen, each with who said it and when.
  Widget _words(BuildContext context, MarketDesk desk) => CenterList(
    title: desk.t('words.title'),
    start: {'topic': ?start['said.topic']},
    filters: [FormAsk.choice('topic', desk.t('words.topic'), desk.options('topics'))],
    ask: (filters, page) => desk.repository.words(id, filters, page),
    none: (_, {required isNarrowed}) => desk.t(isNarrowed ? 'words.noneOfThis' : 'words.none'),
    notes: (answer) => [
      if (mapOf(answer['meta'])['withheld'] == true) desk.strings('strategy.parts.region.withheld'),
    ],
    row: (fact) {
      final topic = desk.label(fact['topic']) ?? '';
      final names = desk.names(listOf(fact['names']));

      // The rows of a list stand on a panel that gives them no room of its own.
      return Padding(
        padding: const EdgeInsets.symmetric(horizontal: Space.four),
        child: kit.EntryRow(
          name: names ?? topic,
          about: desk.formats.facts([
            if (names != null) topic,
            desk.whose(fact),
            amidLine(desk.label(fact['basis'])),
            amidLine(desk.t('words.seen', {'day': desk.day(fact['seen_on'])})),
          ]),
          beneath: PartsBelow(spacing: Space.one, [
            if (fact['text'] case final String text) QuoteText(text),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(
                desk.strings('strategy.parts.evidence.open'),
                onPressed: () => desk.showWhatFor(context, id, fact, names ?? topic),
              ),
            ),
          ]),
        ),
      );
    },
  );

  /// Something heard or seen, written down between two meetings. A number is entered on the web.
  PageAct _write(MarketDesk desk) => askingAct(
    desk.t('words.enter'),
    body: desk.t('form.enterFactBody'),
    action: desk.t('form.enterFactDo'),
    said: desk.t('form.enterFactDone'),
    held: {'topic': 'demand', 'seen_on': today()},
    asks: (answers) => [
      FormAsk.choice('topic', desk.t('form.topic'), desk.options('topics'), required: true),
      FormAsk.words('names', desk.t('form.names'), hint: desk.t('phone.oneName')),
      FormAsk.words('text', desk.t('form.text'), lines: 3),
      if (desk.offers.isNotEmpty)
        FormAsk.choice(
          'offer_key',
          desk.t('form.offer'),
          desk.offers,
          hint: desk.t('form.offerHint'),
        ),
      FormAsk.choice(
        'basis',
        desk.t('form.basis'),
        desk.options('bases'),
        hint: desk.t('form.basisHint'),
        required: true,
      ),
      if (answers['basis'] == 'verified') paperAsk(desk),
      if (const ['quoted', 'observed'].contains(answers['basis'])) ...[
        FormAsk.words('source_name', desk.t('form.source'), required: true),
        FormAsk.words('address', desk.t('form.address'), hint: desk.t('form.addressHint')),
      ],
      FormAsk.day('seen_on', desk.t('form.seenOn'), required: true),
    ],
    send: (answers) async {
      final isNamed = const ['quoted', 'observed'].contains(answers['basis']);
      await desk.repository.enterFact(id, {
        'topic': answers['topic'],
        if (typed(answers['names']) case final name?) 'names': [name],
        'text': ?typed(answers['text']),
        'offer_key': ?answers['offer_key'],
        'basis': answers['basis'],
        if (isNamed) 'source_name': ?typed(answers['source_name']),
        if (isNamed) 'address': ?typed(answers['address']),
        if (answers['basis'] == 'verified') 'evidence_id': ?mapOf(answers['paper'])['id'],
        'seen_on': answers['seen_on'],
      });

      return null;
    },
  );

  Widget _about(BuildContext context, MarketDesk desk, Json one) {
    final (place, official) = (mapOrNull(one['place']), mapOf(one['official']));
    final isFollowed = !const ['suggested', 'set_aside', 'gone'].contains(wordOf(one['state']));
    final facts = <(String, String?)>[
      ('form.kind', desk.label(one['kind'])),
      ('form.about', one['about'] == null ? null : named(one['about'])),
      ('form.countries', desk.names(rowsOf(one['countries']))),
      ('list.region', place?['region'] == null ? null : named(desk.name(place?['region']))),
      ('form.currency', place?['currency'] as String?),
      ('form.buyers', desk.label(one['buyers'])),
      ('form.models', desk.labels(one['models'])),
      ('form.offers', desk.names([for (final key in listOf(one['offer_keys'])) desk.offer(key)])),
      (
        wordOf(one['state']) == 'set_aside' ? 'market.setAsideBy' : 'market.followedBy',
        desk.byAndAt(one['decided_by'], one['decided_at']),
      ),
      (
        'strategy.parts.decision.reason',
        one['decided_because'] == null ? null : named(one['decided_because']),
      ),
      (
        'market.official',
        official['state'] == null
            ? wordOf(one['kind']) == 'country'
                  ? desk.t('market.officialNever')
                  : null
            : desk.formats.facts([
                desk.label(official['state']),
                if (official['at'] case final String at) desk.formats.dateTime(at),
              ]),
      ),
    ];

    final known = [
      for (final (label, value) in facts)
        if (value != null && value.isNotEmpty)
          (label.startsWith('strategy.') ? desk.strings(label) : desk.t(label), value as Object),
    ];

    return RowPanel(
      children: [
        if (mapOrNull(one['parent']) case final parent?)
          _other(context, desk, parent, how: desk.t('form.parent')),
        if (rowsOf(one['parts']) case final parts when parts.isNotEmpty)
          FoldRow(
            name: desk.t('market.parts'),
            about: desk.names([for (final part in parts) desk.name(part)]),
            figureText: desk.count(parts.length),
            isAboutKept: false,
            within: (context) =>
                PartsBelow(spacing: 0, [for (final part in parts) _other(context, desk, part)]),
          ),
        FoldRow(
          name: desk.t('market.about'),
          about: isFollowed ? sentencesOf(desk.strings, one['because']).firstOrNull : null,
          isAboutKept: false,
          within: (_) => PartsBelow(spacing: Space.three, [
            if (isFollowed) SaidLines(one['because'], title: desk.t('market.because')),
            Pairs(known),
            SaidLines(official['reason'], isQuiet: true),
            FormerAnswers(one['answered_before']),
          ]),
        ),
      ],
    );
  }
}

/// What somebody typed, or null where they left it empty.
String? typed(Object? answer) => switch ('${answer ?? ''}'.trim()) {
  '' => null,
  final words => words,
};

/// The paper something is proven by, answered with the paper itself.
FormAsk paperAsk(MarketDesk desk, {bool required = true}) => FormAsk.own(
  'paper',
  desk.t('form.paper'),
  (value, onChanged, error) => PaperField(
    desk,
    paper: value == null ? null : mapOf(value),
    onChanged: onChanged,
    error: error,
  ),
  required: required,
);

/// Each offer of the company, held against what was seen in the market.
class _Offers extends StatelessWidget {
  const _Offers(this.desk, {required this.market});

  final MarketDesk desk;
  final int market;

  String _t(String key, [Map<String, Object?>? args]) => desk.t('offers.$key', args);

  /// How often it was written down, and by whom.
  String? _toldBy(List<Json> facts) => facts.isEmpty
      ? null
      : desk.formats.facts([
          desk.many('offers.times', facts.length),
          desk.names({for (final fact in facts) ?desk.whose(fact)}),
        ]);

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 4,
    load: () => desk.repository.offers(market),
    builder: (context, answer) {
      final meta = mapOf(answer['meta']);
      final offers = rowsOf(answer['data']);
      // What is open for several of them is said once, below them, with whom it is open for.
      final open = <String, List<Json>>{};
      for (final one in offers) {
        for (final line in sentencesOf(desk.strings, one['open'])) {
          (open[line] ??= []).add(mapOf(one['offer']));
        }
      }
      final shared = {
        for (final MapEntry(:key, :value) in open.entries)
          if (value.length > 1) key: value,
      };
      final isForAll = shared.values.every((some) => some.length == offers.length);
      final room = [
        for (final one in rowsOf(meta['capacity']))
          ?switch (one['value']) {
            final String words => words,
            {'text': final String words} => words,
            {'amount': final Object amount} =>
              '$amount ${mapOf(one['value'])['unit'] ?? ''}'.trim(),
            _ => null,
          },
      ];

      // The channels of the place are the same for nearly every offer: said once where they are.
      String? same(String key) =>
          switch ({for (final one in offers) desk.names(listOf(mapOf(one['channels'])[key]))}) {
            final all when all.length == 1 => all.single,
            _ => null,
          };
      final channels = {
        for (final key in const ['both', 'not_ours']) key: ?same(key),
      };

      return RowPanel(
        title: _t('title'),
        about: _t('subtitle'),
        foot: PartsBelow(spacing: Space.three, [
          if (shared.isNotEmpty)
            PartsBelow(spacing: Space.one, [
              Text(_t(isForAll ? 'openForAll' : 'open'), style: context.type.titleSmall),
              for (final MapEntry(key: line, value: some) in shared.entries) ...[
                ProseText(line),
                if (some.length < offers.length)
                  ProseText(
                    desk.names([for (final offer in some) desk.name(offer)]) ?? '',
                    style: context.type.bodySmall,
                  ),
              ],
            ]),
          PartsBelow(spacing: Space.one, [
            Text(_t('room'), style: context.type.titleSmall),
            for (final words in room) ProseText(isolated(words)),
            if (room.isEmpty)
              ProseText(sentenceOf(desk.strings, meta['capacity_is_open']) ?? desk.notKnown),
          ]),
          if (desk.mayPrepare) OnTheWeb(desk.t('phone.pricesOnTheWeb')),
        ]),
        children: [
          if (offers.isEmpty) ProseText(_t('none')),
          if (channels.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Pairs([
                for (final MapEntry(:key, :value) in channels.entries)
                  (_t(key == 'both' ? 'both' : 'notOurs'), value),
              ]),
            ),
          for (final one in offers)
            _offer(context, one, shared.keys.toSet(), channels.keys.toSet()),
        ],
      );
    },
  );

  /// What we ask for it, on the stretch between the lowest and the highest price that was seen there; the rest of what is
  /// known of it opens under it.
  Widget _offer(BuildContext context, Json one, Set<String> saidBelow, Set<String> saidOnce) {
    final prices = mapOrNull(one['prices']);
    final ours = mapOrNull(one['ours']);
    final problems = rowsOf(one['problems']);
    final channels = mapOf(one['channels']);
    String? money(Json from, String key) => desk.amount(from[key], from['currency']);
    int left(String key) => countOfNumber(prices?[key]);
    final facts = <(String, String?)>[
      ('asked', _toldBy(rowsOf(one['asked_for']))),
      ('problems', desk.names([for (final fact in problems) ?fact['text']]) ?? _toldBy(problems)),
      (
        'prices',
        prices == null
            ? null
            : [
                _t('band', {
                  for (final at in const ['low', 'middle', 'high']) at: money(prices, at),
                }),
                desk.many('offers.seen', left('seen'), {'day': desk.day(prices['oldest_on'])}),
              ].join(desk.strings.isArabic ? '، ' : ', '),
      ),
      (
        'notAdded',
        left('not_added') > 0 ? _t('notAddedSays', {'n': desk.count(left('not_added'))}) : null,
      ),
      (
        'assumed',
        left('assumed') > 0 ? _t('assumedSays', {'n': desk.count(left('assumed'))}) : null,
      ),
      (
        'ours',
        ours == null
            ? null
            : desk.formats.facts([
                money(ours, 'amount'),
                if (ours['there'] != null && ours['currency'] != prices?['currency'])
                  // Worked out from another currency, and written as finely as its own.
                  _t('there', {
                    'amount': desk.amount(
                      Decimal.tryParse('${ours['there']}')
                          ?.roundTo(placesOfCurrency(prices?['currency'])),
                      prices?['currency'],
                    ),
                  }),
              ]),
      ),
      ('both', saidOnce.contains('both') ? null : desk.names(listOf(channels['both']))),
      ('notOurs', saidOnce.contains('not_ours') ? null : desk.names(listOf(channels['not_ours']))),
    ];

    final open = [
      for (final line in sentencesOf(desk.strings, one['open']))
        if (!saidBelow.contains(line)) line,
    ];
    final (low, high) = (_known(prices?['low']), _known(prices?['high']));
    final isHere = mapOf(ours)['currency'] == mapOf(prices)['currency'];
    final here = _known(isHere ? mapOf(ours)['amount'] : mapOf(ours)['there']);

    final about = [
      desk.formats.facts([
        desk.label(ours?['stands']),
        if (!isHere && here != null)
          _t('there', {
            'amount': desk.amount(
              here.roundTo(placesOfCurrency(prices?['currency'])),
              prices?['currency'],
            ),
          }),
      ]),
      ...open,
    ].where((line) => line.isNotEmpty);

    return FoldRow(
      name: isolated(desk.name(one['offer'])),
      about: about.isEmpty ? null : about.join('\n'),
      figureText: ours == null ? null : money(ours, 'amount'),
      beneath: low == null || high == null
          ? null
          : PricesSeen(
              low: low,
              high: high,
              middle: _known(prices?['middle']),
              ours: here,
              ends: (money(prices!, 'low') ?? '', money(prices, 'high') ?? ''),
              says: _t('band', {
                for (final at in const ['low', 'middle', 'high']) at: money(prices, at),
              }),
            ),
      within: (_) => PartsBelow(spacing: Space.three, [
        Pairs([
          for (final (label, value) in facts)
            if (value != null) (_t(label), value),
        ]),
        OfferStock(desk, market: market, offer: mapOf(one['offer'])),
      ]),
    );
  }

  static Decimal? _known(Object? amount) => Decimal.tryParse('${amount ?? ''}');
}
