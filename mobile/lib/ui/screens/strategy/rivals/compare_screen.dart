/// Our offers beside theirs. What does not compare says why and shows no distance; the price it was recorded at
/// stands either way. A second view holds which of theirs belongs to which of ours.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart' show MetricText;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show PickField, picked;
import '../parts/asking.dart';
import '../parts/compare.dart';
import '../parts/figures.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show GapsNote;
import '../strategy_page.dart';
import 'rival_words.dart';
import 'rivals_changed.dart';

/// The most the server takes at once.
const _most = {'offers': 50, 'rivals': 8};

class CompareScreen extends StatefulWidget {
  const CompareScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<CompareScreen> createState() => _CompareScreenState();
}

class _CompareScreenState extends State<CompareScreen> {
  late final _link = LinkStart(widget.at);
  late String _view = widget.at['view'] == 'matches' ? 'matches' : 'prices';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.rivalsCompare',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final reader = RivalReader(auth: widget.auth, filters: widget.filters, subject: subject);
      final start = _link.of(subject);

      return [
        CenterTabs(
          tabs: [
            for (final view in const ['prices', 'matches'])
              (view, rivalSays(context, 'compare.views.$view')),
          ],
          value: _view,
          onChanged: (view) => setState(() => _view = view),
        ),
        if (_view == 'matches')
          _Matches(reader, start: start)
        else
          _Prices(
            reader,
            offers: _listed(start['offers']),
            rivals: [
              for (final id in _listed(start['rivals']))
                if (int.tryParse(id) != null) id,
            ],
            price: start['price'] == 'offer' ? 'offer' : 'list',
            inFull: start['offer'],
          ),
      ];
    },
  );
}

/// `a,b` as a link names several.
List<String> _listed(String? said) => [
  for (final one in (said ?? '').split(','))
    if (one.isNotEmpty) one,
];

/// Which of theirs belongs to which of ours, those nobody has looked at first.
class _Matches extends StatelessWidget {
  const _Matches(this.reader, {required this.start});

  final RivalReader reader;
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'match.$key');

    return PartsBelow(spacing: 8, [
      CenterList(
        title: t('title'),
        start: start,
        notes: (_) => [t('note')],
        firstStep: (_) => null,
        ask: reader.repository.matches,
        filters: [
          FormAsk.choice(
            'state',
            t('state'),
            choicesOf(strings, 'match_states', ['suggested', 'confirmed', 'refused']),
          ),
          FormAsk.choice(
            'verdict',
            t('verdict'),
            choicesOf(strings, 'verdicts', ['exact', 'substitute', 'refused']),
          ),
        ],
        none: (_, {required isNarrowed}) =>
            isNarrowed ? strings('strategy.parts.region.narrowed') : t('none'),
        together: (rows, _) {
          final asked = rows
              .where((one) => mapOf(one['state'])['value'] == 'suggested' && reader.mayJudge)
              .firstOrNull;
          final rest = [
            for (final one in rows)
              if (one != asked) one,
          ];

          return PartsBelow(spacing: Space.two, [
            if (asked != null)
              Tile(
                rank: Rank.signal,
                title: strings('strategy.phone.rivals.same'),
                child: MatchTile(asked, reader: reader, isAsked: true),
              ),
            if (rest.isNotEmpty)
              RowPanel(
                children: [for (final one in rest) MatchTile(one, reader: reader, isInPanel: true)],
              ),
          ]);
        },
        row: (one) => MatchTile(one, reader: reader),
      ),
    ]);
  }
}

class _Prices extends StatefulWidget {
  const _Prices(
    this.reader, {
    required this.offers,
    required this.rivals,
    required this.price,
    required this.inFull,
  });

  final RivalReader reader;
  final List<String> offers;
  final List<String> rivals;
  final String price;
  final String? inFull;

  @override
  State<_Prices> createState() => _PricesState();
}

class _PricesState extends State<_Prices> {
  late List<String> _offers = widget.offers;
  late List<String> _rivals = widget.rivals;
  late String _price = widget.price;

  /// The one offer that is shown with its features and its prices over time.
  late String? _inFull = widget.inFull;

  @override
  Widget build(BuildContext context) {
    final offers = switch (_inFull) {
      final key? => [key],
      null => _offers,
    };

    return AsyncSection<Json>(
      // Named by what is asked for: an answer to another question is never drawn under this one.
      key: ValueKey('$offers $_rivals $_price'),
      rows: 6,
      panel: true,
      load: () => widget.reader.repository.beside(offers: offers, rivals: _rivals, price: _price),
      // The other price, and the way back to every offer, are not lost with one answer.
      over: (context) => _scope(context, const {}, const [], mayChoose: false),
      builder: (context, answer) => PartsBelow(_answered(context, answer)),
    );
  }

  /// Which price and whose: one line over the piece that leads.
  Widget _scope(BuildContext context, Json meta, List<Json> shown, {required bool mayChoose}) {
    final strings = Strings.of(context);
    String kindOf(String kind) => rivalSays(context, 'words.price_kinds.$kind');

    return ScopeLine([
      ScopePick(
        label: strings('strategy.phone.rivals.price'),
        value: kindOf(_price),
        onTap: () => openSheet<void>(
          context,
          title: strings('strategy.phone.rivals.price'),
          builder: (sheet) => Column(
            children: [
              for (final kind in const ['list', 'offer'])
                ChoiceRow(
                  kindOf(kind),
                  isChosen: _price == kind,
                  onTap: () {
                    Navigator.pop(sheet);
                    setState(() => _price = kind);
                  },
                ),
            ],
          ),
        ),
      ),
      if (mayChoose)
        ScopePick(
          label: rivalSays(context, 'phone.choose'),
          value: strings('strategy.phone.rivals.shown'),
          onTap: () => _choose(context, meta, shown),
        ),
      if (_inFull != null)
        ScopePick(
          label: rivalSays(context, 'compare.inFull'),
          value: rivalSays(context, 'compare.allOffers'),
          onTap: () => setState(() => _inFull = null),
        ),
    ]);
  }

  Future<void> _choose(BuildContext context, Json meta, List<Json> shown) async {
    final strings = Strings.of(context);
    final chosen = await showSheet<Json>(
      context,
      FormSheet(
        title: rivalSays(context, 'phone.choose'),
        action: strings('filters.apply'),
        held: {
          'offers': _offers,
          'rivals': _rivals.isEmpty ? [for (final one in shown) '${one['id']}'] : _rivals,
        },
        wrong: (name, answers) => picked(answers[name]).length > _most[name]!
            ? rivalSays(context, 'phone.most', {'n': countOf(context, _most[name])})
            : null,
        asks: (_) => [
          for (final (name, label, all, key) in [
            if (_inFull == null) ('offers', 'chooseOffers', 'offers_to_choose', 'key'),
            ('rivals', 'chooseRivals', 'rivals_to_choose', 'id'),
          ])
            FormAsk.own(
              name,
              rivalSays(context, 'compare.$label'),
              (value, onChanged, error) => PickField(
                label: rivalSays(context, 'compare.$label'),
                choices: [
                  for (final one in rowsOf(meta[all]))
                    (
                      '${one[key]}',
                      isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
                      null,
                    ),
                ],
                chosen: picked(value),
                onChanged: onChanged,
                error: error,
              ),
            ),
        ],
        send: (answers) async => answers,
      ),
    );
    if (chosen == null || !mounted) return;
    setState(() {
      _offers = picked(chosen['offers']);
      _rivals = picked(chosen['rivals']);
    });
  }

  List<Widget> _answered(BuildContext context, Json answer) {
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'compare.$key', args);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final (rows, rivals) = (rowsOf(data['rows']), rowsOf(data['rivals']));
    final offersThere = listOf(meta['offers_to_choose']).length;
    final rivalsThere = listOf(meta['rivals_to_choose']).length;
    final gaps = listOf(mapOf(meta['readiness'])['gaps']);
    final reader = widget.reader;
    final directory = reader.tap(context, '/strategy/competitors');
    final profile = reader.tap(context, '/strategy/knowledge');
    Widget nothing(String words, [String? way, VoidCallback? open]) => Builder(
      builder: (context) => PartsBelow(spacing: Space.three, [
        ProseText(words, style: context.type.titleLarge),
        if (way != null && open != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(way, kind: ActKind.main, onPressed: open),
          ),
      ]),
    );
    // What the server says of all these prices, at the foot of the piece they stand in.
    final notes = SaidLines(meta['notes'], isQuiet: true);

    final pairs = pairsOf(rows);
    final as = meta['as_of'] == null ? null : t('asOf', {'day': dayOf(context, meta['as_of'])});
    final isBeside = rows.isNotEmpty && rivals.isNotEmpty;
    // The server takes the first few by itself. Whom it left out is not passed over in silence.
    final shown = rivalSays(context, 'phone.shown', {
      'n': countOf(context, rows.length),
      'of': countOf(context, offersThere),
      'rivals': countOf(context, rivals.length),
      'ofRivals': countOf(context, rivalsThere),
    });

    return [
      if (offersThere > 0 && rivalsThere > 0) _scope(context, meta, rivals, mayChoose: true),
      if (pairs.isNotEmpty)
        _Farthest(
          pairs,
          title: t(_price == 'offer' ? 'titleOffer' : 'title'),
          about: as,
          rivals: rivals,
          reader: reader,
          note: shown,
          notes: notes,
        )
      else
        Tile(
          rank: Rank.lead,
          title: t(_price == 'offer' ? 'titleOffer' : 'title'),
          about: as,
          child: PartsBelow(spacing: Space.two, [
            isBeside
                ? PartsBelow([ProseText(t('none')), ProseText(shown)])
                : rivalsThere == 0
                ? nothing(t('noRivals'), t('toDirectory'), directory)
                : offersThere == 0
                ? nothing(t('noOffers'), rivalSays(context, 'directory.toProfile'), profile)
                : ProseText(t('none')),
            notes,
          ]),
        ),
      if (isBeside) ...[
        RowPanel(
          title: rivalSays(context, 'phone.ours'),
          children: [
            for (final row in rows)
              _OfferCard(
                row,
                rivals: rivals,
                reader: reader,
                price: _price,
                onFull: _inFull == null
                    ? () => setState(() => _inFull = '${mapOf(row['offer'])['key']}')
                    : null,
              ),
          ],
        ),
        if (_inFull != null && rows.length == 1)
          _InFull(rows.single, rivals: rivals, reader: reader, price: _price),
      ],
      if (gaps.isNotEmpty) GapsNote(gaps),
    ];
  }
}

/// Where they are cheapest beside us: the one farthest under our price in figures, and every pair that
/// compares as far from the line of our price as it lies.
class _Farthest extends StatelessWidget {
  const _Farthest(
    this.pairs, {
    required this.title,
    required this.rivals,
    required this.reader,
    required this.note,
    required this.notes,
    this.about,
  });

  final List<PricePair> pairs;
  final String title;
  final String? about;
  final List<Json> rivals;
  final RivalReader reader;
  final String note;
  final Widget notes;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      title: title,
      about: about,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.two, [
          for (final (at, one) in pairs.indexed)
            PairLane(
              one,
              widest: widestOf(pairs),
              isLed: at == 0,
              name: strings('strategy.phone.rivals.atFor', {
                'who': _nameOf(strings, _rivalOf(rivals, one.cell['party_id'])),
                'what': _nameOf(strings, one.offer),
              }),
              onTap: reader.tap(
                context,
                '/strategy/competitors/${one.cell['party_id']}'
                '?tab=items&item=${mapOf(one.cell['item'])['id']}',
              ),
            ),
          ProseText(note, style: context.type.bodySmall),
          notes,
        ]),
      ),
    );
  }
}

String _nameOf(Strings strings, Json? one) =>
    isolated(inLanguage(strings, one?['name'], one?['name_ar']) ?? '');

Json? _rivalOf(List<Json> rivals, Object? id) =>
    rivals.where((one) => '${one['id']}' == '$id').firstOrNull;

/// One line of the comparison: our side of it, and a card for each competitor to swipe through.
class _OfferCard extends StatelessWidget {
  const _OfferCard(
    this.row, {
    required this.rivals,
    required this.reader,
    required this.price,
    this.onFull,
  });

  final Json row;
  final List<Json> rivals;
  final RivalReader reader;
  final String price;

  /// Shows this one offer in full.
  final VoidCallback? onFull;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offer = mapOf(row['offer']);
    // Whom nothing is known of that matches is named in one sentence. One alone keeps its own words.
    final cells = rowsOf(row['cells']);
    final without = [
      for (final cell in cells)
        if (cell['state'] == 'nothing_like_it') cell,
    ];
    final isGathered = without.length > 1;

    final compared = cells.where((cell) => cell['state'] == 'compares').length;

    return FoldRow(
      name: _nameOf(strings, offer),
      about: beside(strings, [
        rivalSays(context, 'words.item_kinds.${offer['kind']}'),
        strings('strategy.phone.rivals.compared', {'n': countOf(context, compared)}),
      ]),
      figureText: moneyOf(mapOf(offer['price'])['amount']),
      isOpen: onFull == null,
      within: (context) => PartsBelow(spacing: 12, [
        _ours(context, mapOrNull(offer['price'])),
        if (cells.length > without.length || !isGathered)
          CompareCards(
            items: [
              for (final cell in cells)
                if (!isGathered || !without.contains(cell)) _theirs(context, cell),
            ],
          ),
        if (isGathered)
          ProseText(
            rivalSays(context, 'compare.nothingAt', {
              'names': formatsOf(context).list([
                for (final cell in without) _nameOf(strings, _rivalOf(rivals, cell['party_id'])),
              ]),
            }),
          ),
        if (onFull case final open?) LinkLine(rivalSays(context, 'compare.inFull'), open),
      ]),
    );
  }

  /// The price the profile states, what customers paid on average apart from it, and where we stand among
  /// those that compare.
  Widget _ours(BuildContext context, Json? stated) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'compare.$key', args);
    final among = mapOf(row['among']);
    final realized = rowsOf(row['realized']);
    final days = daysTold(strings, row['realized_days']);

    return PartsBelow(spacing: 4, [
      if (stated != null)
        FactRow(
          t('stated', {'day': dayOf(context, stated['on'])}),
          value: moneyOf(stated['amount']),
        )
      else
        SaidLines(row['why_no_price']),
      for (final one in realized) ...[
        FactRow(
          one['name'] == null ? t('paid') : t('paidAt', {'name': isolated('${one['name']}')}),
          child: MetricText(Metric.from(one['figure'])),
        ),
        SaidLines([
          for (final note in figureNotes([('', Metric.from(one['figure']))], strings, basis: true))
            note.text,
        ], isQuiet: true),
        if (days != null && Metric.from(one['figure']).isAvailable) ProseText(days, style: small),
      ],
      if (stated != null)
        if (among['percent'] == null)
          SaidLines(among['why_none'])
        else
          ProseText(
            t('among.${wayOf(among['percent'])}', {
              'share': distanceOf(among['percent']),
              'middle': moneyOf(among['middle']),
              'basis': codedOf(strings, among['basis']),
              'n': countOf(context, among['counted']),
            }),
          ),
    ]);
  }

  /// How far apart on the basis both share, or why that cannot be said.
  Compared _theirs(BuildContext context, Json cell) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'compare.$key', args);
    final rival = _rivalOf(rivals, cell['party_id']);
    final item = mapOrNull(cell['item']);
    final pair = cell['state'] == 'compares' ? mapOrNull(cell['pair']) : null;
    final match = mapOf(cell['match']);
    final state = mapOf(match['state'])['value'];
    // What limits the comparison before what merely differs.
    final mind = [...listOf(cell['limits']), ...listOf(cell['differences'])];
    final open = item == null
        ? null
        : reader.tap(
            context,
            '/strategy/competitors/${cell['party_id']}?tab=items&item=${item['id']}',
          );

    return Compared(
      title: inLanguage(strings, rival?['name'], rival?['name_ar']) ?? '',
      subtitle: rival?['state'] == 'suggested'
          ? rivalSays(context, 'words.states.suggested')
          : null,
      lines: [
        if (pair != null)
          ComparedLine(
            rivalSays(context, 'phone.distance'),
            value: Text(
              t(wayOf(pair['percent']), {'share': distanceOf(pair['percent'])}),
              style: theme.titleSmall,
            ),
            note: t('basis', {
              'basis': codedOf(strings, pair['basis']),
              'ours': moneyOf(pair['ours']),
              'theirs': moneyOf(pair['theirs']),
            }),
          ),
        if (item != null) ...[
          ComparedLine(
            rivalSays(context, 'words.price_kinds.$price'),
            value: RivalPrice(mapOrNull(mapOf(item['prices'])[price])),
          ),
          ComparedLine(
            rivalSays(context, 'item.verdict'),
            value: codedChip(context, match['verdict'], (_) => Signal.none),
          ),
          if (state == 'suggested')
            ComparedLine(
              rivalSays(context, 'phone.checked'),
              value: codedChip(context, match['state'], signalOfRival),
            ),
        ],
      ],
      note: PartsBelow(spacing: 4, [
        if (pair == null) SaidLines(cell['why']),
        if (item != null) ProseText(_nameOf(strings, item)),
        if (cell['is_far_off'] == true) Wrap(children: [StateChip(t('farOff'), Signal.warning)]),
        LinksBeside([
          if (sentencesOf(strings, mind).isNotEmpty)
            LinkLine(
              t('differences'),
              () => showSheet<void>(
                context,
                SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
                  child: SaidLines(mind, title: t('differences')),
                ),
              ),
            ),
          if (open != null) LinkLine(rivalSays(context, 'phone.openItem'), open),
        ]),
      ]),
    );
  }
}

/// One offer of ours in full: what each side names of it, and the prices of theirs over time on the basis
/// all of them share.
class _InFull extends StatelessWidget {
  const _InFull(this.row, {required this.rivals, required this.reader, required this.price});

  final Json row;
  final List<Json> rivals;
  final RivalReader reader;
  final String price;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'compare.$key', args);
    final offer = mapOf(row['offer']);
    final beside = [
      for (final cell in rowsOf(row['cells']))
        if (cell['item'] != null) cell,
    ];

    return PartsBelow([
      SectionCard(
        title: t('sideBySide'),
        subtitle: t('sideBySideNote'),
        child: beside.isEmpty
            ? ProseText(t('nothingBeside'))
            : CompareCards(items: _named(context, offer, beside)),
      ),
      SectionCard(
        title: t('overTime'),
        subtitle: t(price == 'offer' ? 'overTimeOffer' : 'overTimeList'),
        child: AsyncSection<Json>(
          key: ValueKey('${offer['key']} $price ${[for (final one in rivals) one['id']]}'),
          load: () => reader.repository.series('${offer['key']}', [
            for (final one in rivals) '${one['id']}',
          ], price: price),
          builder: (context, answer) => PartsBelow(_overTime(context, strings, answer)),
        ),
      ),
    ]);
  }

  /// The same lines on every card. That one side does not name a thing is no word that it lacks it.
  List<Compared> _named(BuildContext context, Json offer, List<Json> beside) {
    final strings = Strings.of(context);
    String t(String key) => rivalSays(context, 'compare.$key');
    String plain(Object? words) => '$words'.trim().toLowerCase();
    final sides = [offer, for (final cell in beside) mapOf(cell['item'])];
    String? period(Json side) => switch (side['period']) {
      final String key => rivalSays(context, 'words.periods.$key'),
      final coded => codedOf(strings, coded),
    };
    final hasPeriod = sides.any((side) => side['period'] != null);
    final names = {
      for (final key in const ['features', 'limits'])
        key: {
          for (final side in sides)
            for (final words in listOf(side[key])) plain(words): '$words',
        },
    };
    Widget? said(String? words) => words == null || words.isEmpty ? null : ProseText(words);

    return [
      for (final (at, side) in sides.indexed)
        Compared(
          title: at == 0
              ? t('ours')
              : inLanguage(
                      strings,
                      _rivalOf(rivals, beside[at - 1]['party_id'])?['name'],
                      _rivalOf(rivals, beside[at - 1]['party_id'])?['name_ar'],
                    ) ??
                    '',
          subtitle: _nameOf(strings, side),
          lines: [
            ComparedLine(
              t('lines.brand'),
              value: said(side['brand'] == null ? null : isolated('${side['brand']}')),
            ),
            ComparedLine(
              t('lines.size'),
              value: said(sentenceOf(strings, mapOf(side['size'])['said'])),
            ),
            if (hasPeriod) ComparedLine(t('lines.period'), value: said(period(side))),
            for (final MapEntry(key: family, value: all) in names.entries)
              for (final MapEntry(:key, value: words) in all.entries)
                ComparedLine(
                  isolated(words),
                  value: said(
                    t(listOf(side[family]).any((own) => plain(own) == key) ? 'names' : 'namesNot'),
                  ),
                ),
          ],
        ),
    ];
  }

  List<Widget> _overTime(BuildContext context, Strings strings, Json answer) {
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'compare.$key', args);
    final lines = rowsOf(answer['lines']);
    String who(Json line) => _nameOf(strings, _rivalOf(rivals, line['rival_id']));
    // Only lines on the first basis there is stand beside one another. One on another says so.
    final basis = [for (final line in lines) ?mapOrNull(line['basis'])].firstOrNull;
    final drawn = [
      for (final line in lines)
        if (basis != null && mapOf(line['basis'])['value'] == basis['value'])
          (
            who(line),
            [
              for (final point in rowsOf(line['points']))
                if (mapOf(point['price']) case final read
                    when read['kind'] == price && listOf(read['doubts']).isEmpty)
                  if (mapOrNull(point['on_basis']) case final money?)
                    (day: '${read['seen_on']}', money: money),
            ],
          ),
    ].where((line) => line.$2.isNotEmpty).toList();
    final currencies = {
      for (final (_, readings) in drawn)
        for (final one in readings) one.money['currency'],
    };
    final readings =
        [
          for (final line in lines)
            for (final point in rowsOf(line['points']))
              if (mapOf(point['price'])['kind'] == price) (line: line, point: point),
        ]..sort(
          (one, other) => '${mapOf(other.point['price'])['seen_on']}'.compareTo(
            '${mapOf(one.point['price'])['seen_on']}',
          ),
        );

    return [
      if (readings.isEmpty)
        ProseText(t('noReadings'))
      else if (currencies.length != 1)
        ProseText(t('noSharedBasis'))
      else ...[
        if (codedOf(strings, basis) case final words?) ProseText('$words. ${t('sharedBasis')}'),
        if (moneyOf(answer['ours_on_basis']) case final amount?)
          ProseText(t('oursNow', {'amount': amount})),
        for (final (at, (name, some)) in drawn.indexed)
          PriceLine(
            title: name,
            readings: some,
            method: [if (at == drawn.length - 1) rivalSays(context, 'chart.converted')],
          ),
      ],
      if (readings.isNotEmpty)
        FewRows([
          for (final (:line, :point) in readings) _reading(context, who(line), line, point),
        ], most: 8),
    ];
  }

  Widget _reading(BuildContext context, String who, Json line, Json point) {
    final strings = Strings.of(context);
    final read = mapOf(point['price']);
    final onBasis = moneyOf(point['on_basis']);

    return RowTile(
      title: dayOf(context, read['seen_on']) ?? '',
      lines: [who, countryName(strings, read['place']) ?? strings('strategy.parts.notKnown')],
      children: [
        FactRow(
          rivalSays(context, 'compare.columns.recorded'),
          child: RivalPrice(read, isPlain: true),
        ),
        FactRow(
          rivalSays(context, 'compare.columns.basis'),
          value: onBasis == null
              ? rivalSays(context, 'compare.noBasis')
              : [onBasis, ?codedOf(strings, line['basis'])].join('. '),
        ),
      ],
    );
  }
}
