/// The markets a company looks at, and one of them: why it is looked at, what is known of it and who says
/// so, what the law asks for there, and how our offers stand.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/forecast.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show today;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/former.dart';
import '../parts/listing.dart';
import '../parts/project.dart' show placesOfCurrency;
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard;
import '../parts/statement.dart' show AddressLine, webAddress;
import 'entry_parts.dart';
import 'market_desk.dart';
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
      ProseText(desk.t('list.subtitle')),
      if (desk.tap(context, '/strategy/expansion') case final compare?)
        LinkLine(desk.t('list.compare'), compare),
      _Markets(desk, start: start),
      if (desk.mayFollow) OnTheWeb(desk.t('phone.marketsOnTheWeb')),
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
      title: desk.t('pages.markets'),
      search: desk.t('list.search'),
      start: widget.start,
      filters: [
        FormAsk.choice('relation', desk.t('ranking.relation'), desk.options('relations')),
        FormAsk.choice('state', desk.t('entries.state'), desk.options('states')),
        ...marketFilters(desk, _regions, linked: widget.start['region']),
        FormAsk.choice('offer', desk.t('form.offer'), desk.offersWith(widget.start['offer'])),
      ],
      ask: _ask,
      none: (_, {required isNarrowed}) =>
          nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: desk.t('list.none')),
      row: (one) => _row(context, one),
      together: (rows, _) => _grouped(context, rows),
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

  Widget _grouped(BuildContext context, List<Json> rows) {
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
    // Whatever is none of those is looked at. Its region, or that it belongs to none, stands over it.
    final groups = <String, List<Json>>{};
    for (final one in rows) {
      if (suggested.contains(one) || aside.contains(one) || gone.contains(one)) continue;
      final place = mapOrNull(one['place']);
      final region = desk.name(place?['region']);
      groups
          .putIfAbsent(
            region.isNotEmpty ? region : desk.t(place == null ? 'list.apart' : 'list.noRegion'),
            () => [],
          )
          .add(one);
    }
    final last = [desk.t('list.noRegion'), desk.t('list.apart')];
    final names = groups.keys.toList()
      ..sort((one, other) => last.indexOf(one).compareTo(last.indexOf(other)));
    // Pages that are still to come could add to any of them, so they are counted once all are here.
    final isWhole = _total == rows.length;
    String counted(String name, String key, int count) => isWhole ? desk.many(key, count) : name;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (suggested.isNotEmpty) ...[
          _Heading(desk.t('list.suggested'), note: desk.t('list.suggestedNote')),
          for (final one in suggested) ...[const Divider(), _row(context, one, isSuggested: true)],
        ],
        for (final name in names) ...[
          if (suggested.isNotEmpty || name != names.first) const Divider(),
          _Heading(
            isolated(name),
            note: isWhole ? desk.many('list.count', groups[name]!.length) : null,
          ),
          for (final one in groups[name]!) ...[const Divider(), _row(context, one)],
        ],
        if (aside.isNotEmpty) ...[
          const Divider(),
          Folded(
            title: counted(desk.t('phone.setAside'), 'list.setAside', aside.length),
            flush: true,
            children: [for (final one in aside) _row(context, one)],
          ),
        ],
        if (gone.isNotEmpty) ...[
          const Divider(),
          Folded(
            title: counted(desk.t('phone.gone'), 'list.gone', gone.length),
            flush: true,
            children: [for (final one in gone) _row(context, one)],
          ),
        ],
      ],
    );
  }

  Widget _row(BuildContext context, Json one, {bool isSuggested = false}) {
    final desk = _desk;
    final (state, facts) = (wordOf(one['state']), countOfNumber(one['facts']));
    final isOver = state == 'set_aside' || state == 'gone';

    return RowTile(
      title: isolated(desk.name(one)),
      quiet: isOver,
      onTap: desk.tap(context, '/strategy/markets/${one['id']}'),
      lines: [
        desk.formats.facts([
          desk.label(one['kind']),
          desk.label(one['relation']),
          if (mapOrNull(one['parent']) case final parent?)
            desk.t('list.within', {'name': named(desk.name(parent))}),
          desk.label(one['buyers']),
        ]),
        leftOutText(desk, one),
        if (isSuggested || state == 'gone') ...sentencesOf(desk.strings, one['because']),
        if (!isOver)
          desk.formats.facts([
            facts == 0
                ? desk.t('list.noFacts')
                : desk.says(desk.t('list.facts'), desk.count(one['facts'])),
            desk.says(desk.t('pages.gaps'), desk.count(one['gaps'])),
          ]),
      ],
      children: [
        if (one['decided_because'] case final String why when state == 'set_aside') QuoteText(why),
        if (isSuggested && desk.mayFollow)
          ActBar(firm: false, first: followMarket(desk, one), others: [setMarketAside(desk, one)]),
      ],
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

class _Heading extends StatelessWidget {
  const _Heading(this.title, {this.note});

  final String title;
  final String? note;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 2,
      children: [
        Semantics(
          header: true,
          child: ProseText(title, style: Theme.of(context).textTheme.titleSmall),
        ),
        if (note case final words?) ProseText(words, style: Theme.of(context).textTheme.bodySmall),
      ],
    ),
  );
}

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
    load: (repository) => repository.market(id),
    parts: (context, desk, one) => [
      _head(context, desk, one),
      _numbers(context, desk, one),
      if (_measures(desk, one) case final measures when measures.isNotEmpty)
        _Series(desk, market: id, measures: measures),
      _words(context, desk),
      SectionCard(
        title: desk.t('market.hasToHold'),
        subtitle: desk.t('market.hasToHoldNote'),
        child: listOf(one['has_to_hold']).isEmpty
            ? ProseText(desk.t('market.nothingToHold'))
            : SaidLines(one['has_to_hold']),
      ),
      LawCard(
        mapOf(one['law']),
        title: desk.t('market.law'),
        opens: (link) => link == null ? null : desk.tap(context, link),
      ),
      _Offers(desk, market: id),
      RowsCard(
        title: desk.t('market.entries'),
        empty: desk.t('market.noEntries'),
        rows: [for (final entry in rowsOf(one['entries'])) EntryRow(desk, entry)],
        foot: [if (desk.mayPrepare) OnTheWeb(desk.t('phone.papersOnTheWeb'))],
      ),
      if (rowsOf(one['parts']) case final parts when parts.isNotEmpty)
        RowsCard(
          title: desk.t('market.parts'),
          rows: [for (final part in parts) _other(context, desk, part)],
        ),
      _about(context, desk, one),
    ],
  );

  /// What was counted in more than one way is one measure.
  static List<(String, String, String?)> _measures(MarketDesk desk, Json one) => [
    for (final MapEntry(:key, :value) in {
      for (final number in rowsOf(one['numbers'])) wordOf(number['measure']): number['measure'],
    }.entries)
      (key, desk.label(value) ?? key, null),
  ];

  Widget _other(BuildContext context, MarketDesk desk, Json market) => RowTile(
    title: isolated(desk.name(market)),
    lines: [desk.label(market['kind'])],
    onTap: desk.tap(context, '/strategy/markets/${market['id']}'),
  );

  Widget _head(BuildContext context, MarketDesk desk, Json one) {
    final (state, kind) = (wordOf(one['state']), wordOf(one['kind']));

    return SectionCard(
      title: isolated(desk.name(one)),
      subtitle: desk.label(one['relation']),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              desk.state(one['state']),
              if (leftOutText(desk, one) case final words?) StateChip(words, Signal.warning),
            ],
          ),
          SaidLines(one['because'], title: desk.t('market.because')),
          if (desk.mayFollow)
            ActBar(
              first: state == 'followed' ? null : followMarket(desk, one),
              others: [
                // Where the company sells already is not for this page to leave.
                if (state != 'set_aside' &&
                    !(kind == 'country' && wordOf(one['relation']) == 'present'))
                  setMarketAside(desk, one),
                if (kind == 'country' && state != 'set_aside')
                  PageAct(desk.t('market.readOfficial'), (_) async {
                    final answer = await desk.repository.readOfficial(id);

                    return sentenceOf(desk.strings, answer['said']) ?? desk.t('market.isRead');
                  }),
              ],
            ),
          if (desk.tap(context, '/strategy/gaps?of=$id') case final open?)
            LinkLine(desk.many('market.gaps', countOfNumber(one['gaps'])), open),
        ],
      ),
    );
  }

  /// A row for each source: two that disagree both stand here, and neither is chosen.
  Widget _numbers(BuildContext context, MarketDesk desk, Json one) => RowsCard(
    title: desk.t('numbers.title'),
    note: desk.t('numbers.subtitle'),
    empty: desk.t('numbers.none'),
    most: 12,
    rows: [
      for (final number in rowsOf(one['numbers']))
        for (final fact in rowsOf(number['facts'])) _number(context, desk, number, fact),
    ],
    foot: [
      if (one['withheld'] == true)
        ProseText(
          desk.strings('strategy.parts.region.withheld'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      if (desk.mayJudge) OnTheWeb(desk.t('phone.numbersOnTheWeb')),
    ],
  );

  Widget _number(BuildContext context, MarketDesk desk, Json number, Json fact) {
    final measure = desk.label(number['measure']) ?? '';

    return RowTile(
      title: measure,
      figure: Text(
        desk.number(fact) ?? desk.notKnown,
        style: Theme.of(context).textTheme.titleMedium,
      ),
      chips: [
        desk.basis(fact['basis']),
        if (number['sources_disagree'] == true) StateChip(desk.t('disagree'), Signal.danger),
      ],
      lines: [
        desk.about(fact) ?? desk.t('numbers.noTime'),
        if (fact['offer_key'] case final key?) isolated(desk.offer(key)),
        if (fact['definition'] case final String what) isolated(what),
        desk.formats.facts([
          desk.whose(fact) ?? desk.t('numbers.noSource'),
          desk.t(fact['is_official'] == true ? 'numbers.readOn' : 'numbers.seenOn', {
            'day': desk.day(fact['seen_on']),
          }),
        ]),
      ],
      children: [
        if (webAddress(fact['address']) case final address?) AddressLine(address),
        LinkLine(
          desk.strings('strategy.parts.evidence.open'),
          () => desk.showWhatFor(context, id, fact, measure),
        ),
      ],
    );
  }

  Widget _words(BuildContext context, MarketDesk desk) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: 10,
    children: [
      CenterList(
        title: desk.t('words.title'),
        start: {'topic': ?start['said.topic']},
        filters: [FormAsk.choice('topic', desk.t('words.topic'), desk.options('topics'))],
        ask: (filters, page) => desk.repository.words(id, filters, page),
        none: (_, {required isNarrowed}) => desk.t(isNarrowed ? 'words.noneOfThis' : 'words.none'),
        notes: (answer) => [
          if (mapOf(answer['meta'])['withheld'] == true)
            desk.strings('strategy.parts.region.withheld'),
        ],
        row: (fact) {
          final topic = desk.label(fact['topic']) ?? '';
          final names = desk.names(listOf(fact['names']));

          return RowTile(
            title: names ?? topic,
            chips: [desk.basis(fact['basis'])],
            lines: [
              desk.formats.facts([
                if (names != null) topic,
                desk.whose(fact),
                desk.t('words.seen', {'day': desk.day(fact['seen_on'])}),
              ]),
            ],
            children: [
              if (fact['text'] case final String text) QuoteText(text),
              LinkLine(
                desk.strings('strategy.parts.evidence.open'),
                () => desk.showWhatFor(context, id, fact, names ?? topic),
              ),
            ],
          );
        },
      ),
      if (desk.mayJudge) ActBar(firm: false, first: _write(desk)),
    ],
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (mapOrNull(one['parent']) case final parent?)
          RowsCard(title: desk.t('form.parent'), rows: [_other(context, desk, parent)]),
        SectionCard(
          title: desk.t('market.about'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (label, value) in facts)
                if (value != null && value.isNotEmpty)
                  FactRow(
                    label.startsWith('strategy.') ? desk.strings(label) : desk.t(label),
                    value: value,
                  ),
              SaidLines(official['reason'], isQuiet: true),
              FormerAnswers(one['answered_before']),
            ],
          ),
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

/// One measure over its years, a picture for each source. Two sources are never joined into one line.
class _Series extends StatefulWidget {
  const _Series(this.desk, {required this.market, required this.measures});

  final MarketDesk desk;
  final int market;
  final List<(String, String, String?)> measures;

  @override
  State<_Series> createState() => _SeriesState();
}

class _SeriesState extends State<_Series> {
  /// How many of the years that were measured stand open beneath a picture.
  static const _years = 6;
  static const _telling = ['population', 'economy_growth', 'market_growth'];

  String? _chosen;

  String get _measure {
    final all = [for (final (key, _, _) in widget.measures) key];

    return all.contains(_chosen) ? _chosen! : _telling.where(all.contains).firstOrNull ?? all.first;
  }

  @override
  Widget build(BuildContext context) {
    final desk = widget.desk;
    final measure = _measure;

    return SectionCard(
      title: desk.t('series.title'),
      subtitle: desk.t('series.subtitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          const SizedBox.shrink(),
          ChoiceField(
            label: desk.t('series.measure'),
            value: measure,
            choices: widget.measures,
            required: true,
            onChanged: (chosen) => setState(() => _chosen = chosen),
          ),
          AsyncSection<Json>(
            key: ValueKey(measure),
            load: () => desk.repository.series(widget.market, measure),
            builder: (context, series) {
              final lines = rowsOf(series['lines']);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 18,
                children: [
                  if (lines.isEmpty) ProseText(desk.t('series.none')),
                  for (final line in lines) _line(context, line, series['unit']),
                ],
              );
            },
          ),
        ],
      ),
    );
  }

  Widget _line(BuildContext context, Json line, Object? unit) {
    final desk = widget.desk;
    final small = Theme.of(context).textTheme.bodySmall;
    final source = isolated(line['source_name'] as String? ?? desk.t('series.noSource'));
    final outlook = mapOf(line['outlook']);
    final history = [
      for (final point in rowsOf(outlook['history']))
        if (point['value'] != null) point,
    ];
    final projection = mapOrNull(outlook['projection']);
    String said(Json point) =>
        desk.number({'value': point['value'], 'unit': unit, 'currency': line['currency']})!;
    final ahead = [
      for (final point in rowsOf(outlook['points']))
        if (point['value'] != null) point,
    ];
    String? spanned(Json point) => point['lower'] == null || point['upper'] == null
        ? null
        : desk.number({
            'value': point['lower'],
            'value_to': point['upper'],
            'unit': unit,
            'currency': line['currency'],
          });
    String year(Json point) => named(desk.formats.bucket(point['bucket'] as String?, 'year'));
    final measured = [
      ...rowsOf(outlook['history'])
          .skipWhile((point) => point['value'] == null)
          .toList()
          .reversed
          .skipWhile((point) => point['value'] == null),
    ];
    Widget told(Json point) => FigureRow(
      start: ProseText(year(point)),
      end: ProseText(point['value'] == null ? desk.notKnown : said(point)),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        ProseText(source, style: Theme.of(context).textTheme.titleSmall),
        if (line['definition'] case final String what) ProseText(isolated(what), style: small),
        if (history.length < 2) ...[
          if (history.isNotEmpty) ProseText(desk.says(year(history.single), said(history.single))),
          ProseText(desk.t('phone.oneYear'), style: small),
        ] else ...[
          ProseText(
            desk.t('phone.seriesSays', {
              'from': said(history.first),
              'start': year(history.first),
              'to': said(history.last),
              'end': year(history.last),
            }),
          ),
          ForecastChart(
            forecast: Forecast.from({
              'data': outlook,
              'meta': const {'grain': 'year'},
            }),
          ),
          // The picture has no room for its figures, so its years are written out, the newest first and
          // the ones long past in a fold. A year between them that nobody measured says so.
          for (final point in measured.take(_years)) told(point),
          if (measured.length > _years)
            Folded(
              bare: true,
              title: desk.t('phone.earlierYears', {'n': desk.count(measured.length - _years)}),
              children: [for (final point in measured.skip(_years)) told(point)],
            ),
          if (listOf(outlook['points']).isNotEmpty)
            ProseText(desk.t('series.estimated'), style: small),
          for (final point in ahead)
            FigureRow(
              start: ProseText(year(point)),
              end: Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  ProseText(said(point), style: Theme.of(context).textTheme.titleSmall),
                  if (spanned(point) case final span?) ProseText(span, style: small),
                ],
              ),
            ),
          if (ahead.isNotEmpty && ahead.every((point) => spanned(point) == null))
            ProseText(desk.t('phone.noRange'), style: small),
          ProseText(desk.t('series.own'), style: small),
          if (projection != null)
            if (inLanguage(
                  desk.strings,
                  projection[projection['available'] == true ? 'methodology' : 'reason'],
                  projection[projection['available'] == true ? 'methodology_ar' : 'reason_ar'],
                )
                case final how?)
              ProseText(how, style: small),
        ],
      ],
    );
  }
}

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
      // What is open for every one of them is said once, below them.
      Set<String> openOf(Json one) => {...sentencesOf(desk.strings, one['open'])};
      final openForAll = offers.length < 2
          ? const <String>{}
          : offers.map(openOf).reduce((one, other) => one.intersection(other));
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

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          RowsCard(
            title: _t('title'),
            note: _t('subtitle'),
            empty: _t('none'),
            rows: [for (final one in offers) _offer(one, openForAll)],
            foot: [if (desk.mayPrepare) OnTheWeb(desk.t('phone.pricesOnTheWeb'))],
          ),
          if (openForAll.isNotEmpty) NoteBox(title: _t('openForAll'), lines: openForAll.toList()),
          SectionCard(
            title: _t('room'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                for (final words in room) ProseText(isolated(words)),
                if (room.isEmpty)
                  sentenceOf(desk.strings, meta['capacity_is_open']) == null
                      ? ProseText(desk.notKnown)
                      : SaidLines(meta['capacity_is_open']),
              ],
            ),
          ),
        ],
      );
    },
  );

  Widget _offer(Json one, Set<String> openForAll) {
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
      ('both', desk.names(listOf(channels['both']))),
      ('notOurs', desk.names(listOf(channels['not_ours']))),
    ];

    return RowTile(
      title: isolated(desk.name(one['offer'])),
      chips: [if (desk.label(ours?['stands']) case final words?) StateChip(words, Signal.info)],
      children: [
        for (final (label, value) in facts)
          if (value != null) FactRow(_t(label), value: value),
        SaidLines([
          for (final line in listOf(one['open']))
            if (!openForAll.contains(sentenceOf(desk.strings, line))) line,
        ], title: _t('open')),
        OfferStock(desk, market: market, offer: mapOf(one['offer'])),
      ],
    );
  }
}
