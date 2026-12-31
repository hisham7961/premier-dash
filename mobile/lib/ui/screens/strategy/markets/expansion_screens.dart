/// Where the company could go: markets held against each other by what is known of all of them, their numbers
/// as they were written down, the papers on going into one, and one such paper.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show PickSheet;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/coded.dart';
import '../parts/compare.dart';
import '../parts/decide.dart';
import '../parts/former.dart';
import '../parts/listing.dart';
import '../parts/narrowed.dart';
import '../parts/said.dart';
import '../parts/score.dart';
import '../parts/standing_of.dart' show LawCard;
import 'entry_parts.dart';
import 'market_desk.dart';
import 'markets_screens.dart';

class ExpansionScreen extends StatelessWidget {
  const ExpansionScreen({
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
    page: 'strategy.expansion',
    auth: auth,
    filters: filters,
    parts: (context, desk) => [
      ProseText(desk.t('expansion.subtitle')),
      if (desk.tap(context, '/strategy/markets') case final all?)
        LinkLine(desk.t('expansion.allMarkets'), all),
      _Comparison(desk, start: start),
      CenterList(
        title: desk.t('expansion.papers'),
        // The page has two things to narrow, so the address names what is of the papers.
        start: {'state': ?start['papers.state']},
        filters: [FormAsk.choice('state', desk.t('entries.state'), desk.options('entry_states'))],
        ask: desk.repository.entries,
        none: (_, {required isNarrowed}) => nothingHere(
          desk.strings,
          isNarrowed: isNarrowed,
          otherwise: desk.t('expansion.noPapers'),
        ),
        notes: (_) => [desk.t('expansion.papersNote')],
        row: (entry) => Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: EntryRow(desk, entry),
        ),
      ),
      if (desk.mayPrepare) OnTheWeb(desk.t('phone.papersOnTheWeb')),
    ],
  );
}

class _Comparison extends StatefulWidget {
  const _Comparison(this.desk, {required this.start});

  final MarketDesk desk;
  final Map<String, String> start;

  @override
  State<_Comparison> createState() => _ComparisonState();
}

class _ComparisonState extends State<_Comparison> {
  static const _most = 12;

  final _regions = <String, String>{};

  MarketDesk get _desk => widget.desk;
  String _t(String key, [Map<String, Object?>? args]) => _desk.t('expansion.$key', args);

  static List<String> _amongOf(Narrowing filters) => [
    for (final id in (filters['among'] ?? '').split(','))
      if (int.tryParse(id) != null) id,
  ];

  Future<Json> _ask(Narrowing filters) async {
    final answer = await _desk.repository.comparison({
      for (final MapEntry(:key, :value) in filters.entries)
        if (key != 'among') key: value,
    }, among: _amongOf(filters));
    if (mounted) {
      setState(
        () => _regions.addAll(
          regionsOf(_desk, [
            for (final one in rowsOf(mapOf(answer['data'])['markets'])) mapOf(one['market']),
          ]),
        ),
      );
    }

    return answer;
  }

  Future<void> _choose(BuildContext context, List<String> now, void Function(String?) set) async {
    final chosen = await showSheet<List<String>>(
      context,
      PickSheet(
        title: _t('choose'),
        note: _t('chooseBody'),
        action: _t('chooseDo'),
        choices: _desk.markets,
        chosen: now,
        least: 1,
        most: _most,
      ),
    );
    if (chosen != null && mounted) set(chosen.join(','));
  }

  @override
  Widget build(BuildContext context) => NarrowedAnswer(
    start: {
      for (final key in const ['relation', 'kind', 'region', 'offer', 'buyers', 'model', 'among'])
        key: ?widget.start[key],
    },
    filters: [
      if (_desk.offersWith(widget.start['offer']) case final offers when offers.isNotEmpty)
        FormAsk.choice('offer', _t('forOffer'), offers),
      FormAsk.choice('relation', _desk.t('ranking.relation'), _desk.options('relations')),
      ...marketFilters(_desk, _regions, linked: widget.start['region']),
    ],
    ask: _ask,
    builder: (context, answer, filters, narrow) {
      final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
      final order = [for (final id in listOf(data['order'])) '$id'];
      int place(Json one) => switch (order.indexOf('${mapOf(one['market'])['id']}')) {
        < 0 => order.length,
        final at => at,
      };
      // Those with a place first, in their order; the others as they came.
      final ranked = rowsOf(data['markets']);
      final at = {for (final (index, one) in ranked.indexed) one: index};
      ranked.sort(
        (one, other) => switch (place(one).compareTo(place(other))) {
          0 => at[one]!.compareTo(at[other]!),
          final by => by,
        },
      );
      final among = _amongOf(filters);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          _ranking(context, ranked, meta, data['on'], isNarrowed: filters.isNotEmpty),
          if (ranked.isNotEmpty)
            ..._numbers(context, ranked, among, (chosen) => narrow('among', chosen)),
        ],
      );
    },
  );

  Widget _ranking(
    BuildContext context,
    List<Json> ranked,
    Json meta,
    Object? on, {
    required bool isNarrowed,
  }) {
    final (shown, total) = (shareOf(meta['shown']), shareOf(meta['total']));

    return RowsCard(
      title: _t('ranking'),
      note: [?_first(ranked), _t('rankingNote')].join('\n'),
      empty: nothingHere(_desk.strings, isNarrowed: isNarrowed, otherwise: _t('none')),
      rows: [for (final one in ranked) _ranked(context, one, on)],
      foot: [
        if (shown != null && total != null && total > shown)
          OnTheWeb(_t('firstOnes', {'n': _desk.count(shown), 'total': _desk.count(total)})),
      ],
    );
  }

  /// What the order comes to, in one sentence: who is in front, or how far the best known one still is from a
  /// place in it.
  String? _first(List<Json> ranked) {
    if (ranked.isEmpty) return null;
    String market(Json one) => isolated(_desk.name(one['market']));
    double known(Json one) => shareOf(mapOf(one['score'])['coverage'])?.toDouble() ?? 0;
    if (pointsText(_desk.strings, mapOf(ranked.first['score'])['value']) case final points?) {
      return _t('leads', {'market': market(ranked.first), 'value': named(points)});
    }
    final best = ranked.reduce((one, other) => known(other) > known(one) ? other : one);

    return known(best) > 0
        ? _t('noneRanked', {
            'market': market(best),
            'share': shareText(mapOf(best['score'])['coverage']),
          })
        : null;
  }

  Widget _ranked(BuildContext context, Json one, Object? on) {
    final desk = _desk;
    final market = mapOf(one['market']);
    final (score, sure) = (mapOf(one['score']), mapOf(one['sure']));
    final points = pointsText(desk.strings, score['value']);
    final (least, most) = (
      pointsText(desk.strings, sure['least']),
      pointsText(desk.strings, sure['most']),
    );
    final law = '${mapOf(one['law'])['state'] ?? 'not_researched'}';

    return RowTile(
      title: isolated(desk.name(market)),
      figure: Text(
        points == null
            ? desk.t('ranking.noScore')
            : desk.strings('strategy.parts.score.of', {'value': named(points)}),
        style: Theme.of(context).textTheme.titleSmall,
      ),
      chips: [
        StateChip(
          desk.t('phone.law', {'state': desk.strings('strategy.parts.law.states.$law')}),
          switch (law) {
            'clear' => Signal.positive,
            'blocked' => Signal.danger,
            'partly_known' => Signal.warning,
            _ => Signal.none,
          },
        ),
      ],
      lines: [
        desk.label(market['relation']),
        if (points != null && least != null && most != null && least != most)
          desk.t('ranking.span', {'least': named(least), 'most': named(most)}),
        desk.says(desk.t('ranking.known'), shareText(score['coverage']) ?? desk.notKnown),
      ],
      onTap: () => showSheet<void>(context, _Why(desk, one, on: on)),
    );
  }

  /// The numbers themselves, a card for each market. One nobody wrote a number down for is named instead.
  List<Widget> _numbers(
    BuildContext context,
    List<Json> ranked,
    List<String> among,
    void Function(String?) set,
  ) {
    final desk = _desk;
    final small = Theme.of(context).textTheme.bodySmall;
    final beside = [
      for (final one in ranked)
        if (among.isNotEmpty || rowsOf(one['raw']).isNotEmpty) one,
    ];
    final without = [
      for (final one in ranked)
        if (!beside.contains(one)) desk.name(one['market']),
    ];
    final measures = {
      for (final one in beside)
        for (final raw in rowsOf(one['raw'])) wordOf(raw['measure']): desk.label(raw['measure']),
    };

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Semantics(
            header: true,
            child: Text(_t('numbers'), style: Theme.of(context).textTheme.titleMedium),
          ),
          ProseText(_t('numbersNote'), style: small),
          Wrap(
            spacing: 8,
            children: [
              TextButton(
                onPressed: () => _choose(
                  context,
                  among.isNotEmpty
                      ? among
                      : [for (final one in beside.take(_most)) '${mapOf(one['market'])['id']}'],
                  set,
                ),
                child: Text(_t('choose')),
              ),
              if (among.isNotEmpty)
                TextButton(onPressed: () => set(null), child: Text(desk.t('showAll'))),
            ],
          ),
        ],
      ),
      if (measures.isEmpty)
        SectionCard(child: ProseText(desk.t('beside.none')))
      else ...[
        CompareCards(
          items: [
            for (final one in beside)
              Compared(
                title: desk.name(one['market']),
                onTap: desk.tap(context, '/strategy/markets/${mapOf(one['market'])['id']}'),
                lines: [
                  for (final MapEntry(key: measure, value: label) in measures.entries)
                    _compared(context, measure, label ?? measure, [
                      for (final raw in rowsOf(one['raw']))
                        if (wordOf(raw['measure']) == measure) raw,
                    ]),
                ],
              ),
          ],
        ),
        if (without.isNotEmpty)
          ProseText(desk.t('phone.noNumbers', {'markets': desk.names(without)}), style: small),
      ],
    ];
  }

  ComparedLine _compared(BuildContext context, String measure, String label, List<Json> cells) {
    final desk = _desk;
    final theme = Theme.of(context).textTheme;
    if (cells.isEmpty) {
      // That nobody looked is never "no competition".
      return ComparedLine(
        label,
        note: measure == 'competitors_seen' ? desk.t('beside.nobodyLooked') : null,
      );
    }

    return ComparedLine(
      label,
      value: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 4,
        children: [
          for (final raw in cells) ...[
            if (raw['sources_disagree'] == true) StateChip(desk.t('disagree'), Signal.danger),
            for (final fact in rowsOf(raw['facts'])) ...[
              Text(desk.number(fact) ?? desk.notKnown, style: theme.titleSmall),
              ProseText(
                desk.formats.facts([
                  desk.about(fact),
                  desk.label(fact['basis']),
                  fact['source_name'] as String?,
                ]),
                style: theme.bodySmall,
              ),
              if (fact['definition'] case final String what)
                ProseText(isolated(what), style: theme.bodySmall),
            ],
            if (_inOne(raw) case final same?) ProseText(same, style: theme.bodySmall),
            // That two sources disagree is said once.
            if (raw['sources_disagree'] != true)
              if (sentenceOf(desk.strings, raw['why_not']) case final why?)
                ProseText(why, style: theme.bodySmall),
          ],
        ],
      ),
    );
  }

  /// The same amount in the currency of the comparison, with the day of its rate.
  String? _inOne(Json raw) {
    final one = mapOrNull(raw['in_one_currency']);
    if (one == null || rowsOf(raw['facts']).firstOrNull?['currency'] == one['currency']) {
      return null;
    }

    return _desk.t('beside.inOne', {
      'amount': _desk.amount(one['amount'], one['currency']),
      'day': _desk.day(one['on']),
    });
  }
}

/// Why a market stands where it does: the parts of its score, what would have to turn out true, the law.
class _Why extends StatelessWidget {
  const _Why(this.desk, this.one, {required this.on});

  final MarketDesk desk;
  final Json one;
  final Object? on;

  @override
  Widget build(BuildContext context) {
    final market = mapOf(one['market']);
    final name = desk.name(market);
    String part(Object? key) => desk.t('ranking.parts.$key');
    final assumed = [for (final key in listOf(one['assumed_parts'])) part(key)];

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(
            desk.t('ranking.whyOf', {'market': isolated(name)}),
            style: Theme.of(context).textTheme.titleLarge,
          ),
          ScoreCard(
            title: isolated(name),
            score: mapOf(one['score']),
            partName: part,
            asOf: on as String?,
          ),
          if (assumed.isNotEmpty)
            ProseText(desk.t('ranking.assumed', {'parts': desk.formats.list(assumed)})),
          if (listOf(one['has_to_hold']).isNotEmpty)
            SectionCard(title: desk.t('market.hasToHold'), child: SaidLines(one['has_to_hold'])),
          LawCard(mapOf(one['law']), title: desk.t('market.law')),
          if (desk.tap(context, '/strategy/markets/${market['id']}') case final open?)
            LinkLine(isolated(name), open),
        ],
      ),
    );
  }
}

/// One paper: what holds it back first, then what it comes to and what it takes. It approves nothing.
class EntryScreen extends StatelessWidget {
  const EntryScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.version,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// An earlier version somebody opened, as it was worked out then.
  final int? version;

  @override
  Widget build(BuildContext context) => MarketRecordPage(
    page: 'strategy.entry',
    auth: auth,
    filters: filters,
    load: (repository) async {
      final entry = await repository.entry(id);
      final earlier = version;

      return {
        ...entry,
        if (earlier != null && earlier != entry['version'])
          'earlier': await repository.version(id, earlier),
      };
    },
    parts: (context, desk, one) {
      final earlier = mapOrNull(one['earlier']);

      return [
        _head(desk, one, isPast: earlier != null),
        if (earlier != null) ...[
          SectionCard(
            title: desk.t('entry.versionOf', {'n': desk.count(earlier['version'])}),
            subtitle: desk.t('entry.pastNote'),
            child: switch (desk.tap(context, '/strategy/expansion/$id')) {
              final open? => LinkLine(desk.t('entry.toNewest'), open),
              null => const SizedBox.shrink(),
            },
          ),
          EntryPaper(desk, earlier),
        ] else ...[
          _holdsBack(desk, one),
          LawCard(
            mapOf(one['law']),
            title: desk.t('market.law'),
            opens: (link) => link == null ? null : desk.tap(context, link),
          ),
          EntryPaper(desk, mapOf(one['newest'])),
          _asks(context, desk, one),
        ],
        _versions(context, desk, one, read: earlier?['version'] ?? one['version']),
        SaidLines(one['note_on_sales'], isQuiet: true),
        if (desk.mayPrepare) OnTheWeb(desk.t('phone.papersOnTheWeb')),
      ];
    },
  );

  static List<Json> _held(Json one, {required bool isInTheWay}) => [
    for (final each in rowsOf(one['holds_back']))
      if ((each['is_in_the_way'] == true) == isInTheWay) each,
  ];

  Widget _head(MarketDesk desk, Json one, {required bool isPast}) => SectionCard(
    title: isolated('${one['name']}'),
    subtitle: desk.t('entry.about', {
      'market': named(desk.name(one['market'])),
      'n': desk.count(one['version']),
    }),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        Align(alignment: AlignmentDirectional.centerStart, child: desk.state(one['state'])),
        if (desk.byAndAt(one['decided_by'], one['decided_at']) case final by?) ProseText(by),
        if (one['decided_because'] case final String why) QuoteText(why),
        FormerAnswers(one['answered_before']),
        SaidLines(one['note_on_approval'], isQuiet: true),
        // What is decided on is the newest, and that is not what is read here.
        if (desk.mayPrepare && !isPast) _acts(desk, one),
      ],
    ),
  );

  Widget _acts(MarketDesk desk, Json one) {
    final state = wordOf(one['state']);
    final version = idOf(one['version']);
    Future<Object?> decide(String decision, [Object? because]) async {
      await desk.repository.decideEntry(id, decision, onVersion: version, because: because);

      return null;
    }

    return ActBar(
      first: state == 'draft' && _held(one, isInTheWay: true).isEmpty
          ? askingAct(
              desk.t('entry.makeReady'),
              title: desk.t('entry.makeReadyTitle'),
              about: isolated('${one['name']}'),
              body: desk.t('entry.makeReadyBody'),
              said: desk.t('entry.isReady'),
              send: (_) => decide('ready'),
            )
          : null,
      others: [
        if (state != 'draft')
          PageAct(desk.t('entry.makeDraft'), (_) async {
            await decide('draft');

            return desk.t('entry.isDraft');
          }),
        if (state != 'set_aside')
          askingAct(
            desk.t('market.setAside'),
            title: desk.t('entry.setAsideTitle'),
            about: isolated('${one['name']}'),
            said: desk.t('entry.isSetAside'),
            reason: true,
            send: (answers) => decide('set_aside', answers['reason']),
          ),
      ],
    );
  }

  Widget _holdsBack(MarketDesk desk, Json one) {
    final (inTheWay, toWeigh) = (_held(one, isInTheWay: true), _held(one, isInTheWay: false));

    return SectionCard(
      title: desk.t('entry.holdsBack'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          if (inTheWay.isEmpty && toWeigh.isEmpty) ProseText(desk.t('entry.nothingHolds')),
          SaidLines(inTheWay, title: desk.t('entry.inTheWay'), isInTheWay: true),
          SaidLines(toWeigh, title: desk.t('entry.toWeigh')),
        ],
      ),
    );
  }

  Widget _asks(BuildContext context, MarketDesk desk, Json one) {
    final tasks = rowsOf(one['tasks']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: desk.t('entry.asks'),
          note: desk.t('entry.asksNote'),
          empty: desk.t('entry.noAsks'),
          rows: [
            for (final ask in rowsOf(mapOf(one['newest'])['asks']))
              RowTile(
                title: desk.label(ask) ?? '',
                chips: [desk.state(ask['state'])],
                children: [
                  if (ask['note'] case final String note) QuoteText(note),
                  if (desk.mayPrepare && wordOf(ask['state']) == 'open')
                    ActBar(firm: false, first: _give(desk, ask)),
                ],
              ),
          ],
        ),
        if (tasks.isNotEmpty)
          RowsCard(
            title: desk.t('entry.tasks'),
            rows: [
              for (final task in tasks)
                RowTile(
                  title: isolated('${task['title']}'),
                  lines: [
                    desk.formats.facts([
                      task['assigned_to'] == null
                          ? desk.t('entry.taskOfNobody')
                          : desk.t('entry.taskOf', {'name': named(task['assigned_to'])}),
                      if (task['target_on'] != null)
                        desk.t('entry.taskBy', {'day': desk.day(task['target_on'])}),
                    ]),
                  ],
                  onTap: desk.tap(context, '/legal/inbox?task=${task['id']}'),
                ),
            ],
          ),
      ],
    );
  }

  PageAct _give(MarketDesk desk, Json ask) => askingAct(
    desk.t('entry.give'),
    title: desk.t('entry.giveTitle', {'ask': desk.label(ask)}),
    body: desk.t('entry.giveBody'),
    action: desk.t('entry.giveDo'),
    said: desk.t('entry.given'),
    asks: (_) => [
      FormAsk.words('detail', desk.t('entry.detail'), lines: 3),
      FormAsk.day('target_on', desk.t('entry.until')),
    ],
    send: (answers) async {
      await desk.repository.giveTask(
        id,
        '${ask['key']}',
        detail: typed(answers['detail']),
        until: answers['target_on'] as String?,
      );

      return null;
    },
  );

  Widget _versions(
    BuildContext context,
    MarketDesk desk,
    Json one, {
    required Object? read,
  }) => RowsCard(
    title: desk.t('entry.versions'),
    note: desk.t('entry.versionsNote'),
    most: 5,
    rows: [
      for (final each in rowsOf(one['versions']))
        RowTile(
          title: desk.t('entry.versionOf', {'n': desk.count(each['version'])}),
          chips: [
            if (each['version'] == one['version']) StateChip(desk.t('entry.isNewest'), Signal.none),
          ],
          lines: [
            desk.byAndAt(each['made_by'], each['made_at']) ??
                (each['made_at'] == null ? null : desk.day(each['made_at'])),
          ],
          onTap: each['version'] == read
              ? null
              : desk.tap(
                  context,
                  '/strategy/expansion/$id${each['version'] == one['version'] ? '' : '?version=${each['version']}'}',
                ),
        ),
    ],
  );
}
