/// Where the company could go: markets held against each other by what is known of all of them, their numbers
/// as they were written down, the papers on going into one, and one such paper.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, EntryRow;
import '../../../kit/rows.dart' as kit show EntryRow;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show PickSheet;
import '../know/brands_drawn.dart' show leading;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/lights.dart' show LargeSentence, PointLight;
import '../parts/listing.dart';
import '../parts/narrowed.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart' show LawCard;
import '../parts/words.dart' show PartsBelow, beside;
import 'entry_drawn.dart';
import 'entry_parts.dart';
import 'expansion_drawn.dart';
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
        // Before the first paper there is nothing to narrow. Who may write one reads at the foot where that is done.
        firstStep: (_) => null,
        firstRank: Rank.usual,
        row: (_) => const SizedBox.shrink(),
        together: (rows, _) => EntryRows(desk, rows),
      ),
      if (desk.tap(context, '/strategy/markets') case final all?)
        Tile(
          padding: Tile.room,
          child: PartsBelow(spacing: Space.two, [
            kit.EntryRow(name: desk.t('expansion.allMarkets'), goesOn: true, onTap: all),
            if (desk.mayPrepare) OnTheWeb(desk.t('phone.papersOnTheWeb')),
          ]),
        )
      else if (desk.mayPrepare)
        Tile(padding: Tile.room, child: OnTheWeb(desk.t('phone.papersOnTheWeb'))),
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
        most: mostBeside,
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
    holdsNothing: (answer) => rowsOf(mapOf(answer['data'])['markets']).isEmpty,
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
      if (ranked.isEmpty) {
        return Tile(
          title: _t('ranking'),
          rank: Rank.lead,
          child: Builder(
            builder: (context) => LargeSentence(
              nothingHere(_desk.strings, isNarrowed: filters.isNotEmpty, otherwise: _t('none')),
              style: FigureSize.head.words(context),
            ),
          ),
        );
      }
      void why(Json one) => showSheet<void>(context, WhyThere(_desk, one, on: data['on']));
      final front = inFront(ranked);

      Widget lead(Cuts? grip) =>
          PartsLead(ranked, desk: _desk, meta: meta, grip: grip, onOpen: why);
      Widget next(Cuts? grip) => FrontOne(front!, desk: _desk, grip: grip, onWhy: why);
      final numbers = NumbersBeside(
        ranked,
        desk: _desk,
        isChosen: among.isNotEmpty,
        onChoose: (now) =>
            _choose(context, among.isEmpty ? now : among, (chosen) => narrow('among', chosen)),
        onAll: () => narrow('among', null),
      );

      return Gripping.isFor(context)
          // In two columns the numbers stand under whichever of the two ends higher.
          ? Gripping(above: lead, below: front == null ? null : next, beneath: [numbers])
          : Sides.led([lead(null), if (front != null) next(null), numbers]);
    },
  );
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
      final shown = earlier ?? mapOf(one['newest']);
      final toNewest = earlier == null ? null : desk.tap(context, '/strategy/expansion/$id');
      final holds = EntryHolds(one);

      return [
        // The plan stands under what leads; what is said about it stands beside both.
        Sides([
          leading(
            context,
            (grip) => EntryLead(one, shown, desk: desk, grip: grip),
            (grip) => EntryStep(
              one,
              desk: desk,
              holds: holds,
              past: earlier,
              toNewest: toNewest,
              // What is decided on is the newest, and that is not what is read here.
              acts: desk.mayPrepare && earlier == null ? _acts(desk, one, holds) : null,
              give: desk.mayPrepare ? (ask) => _give(desk, ask) : null,
              grip: grip,
            ),
          ),
          if (earlier == null) ...[
            if (holds.rest case final rest when rest.isNotEmpty)
              Aside(EntryWeighs(rest, desk: desk, isDraft: holds.isDraft)),
            if (rowsOf(one['tasks']) case final tasks when tasks.isNotEmpty)
              Aside(_tasks(context, desk, tasks)),
            Aside(
              LawCard(
                mapOf(one['law']),
                title: desk.t('market.law'),
                opens: (link) => link == null ? null : desk.tap(context, link),
              ),
            ),
          ],
          EntryPaper(desk, shown),
          if (earlier == null)
            if (_asks(context, desk, one, holds) case final asks?) Aside(asks),
          Aside(_about(context, desk, one, shown)),
        ]),
      ];
    },
  );

  ActBar _acts(MarketDesk desk, Json one, EntryHolds holds) {
    final state = wordOf(one['state']);
    final version = idOf(one['version']);
    Future<Object?> decide(String decision, [Object? because]) async {
      await desk.repository.decideEntry(id, decision, onVersion: version, because: because);

      return null;
    }

    return ActBar(
      first: state == 'draft' && holds.inTheWay.isEmpty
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

  /// What it takes, without what the step names and hands out already.
  Widget? _asks(BuildContext context, MarketDesk desk, Json one, EntryHolds holds) {
    final all = rowsOf(mapOf(one['newest'])['asks']);
    final rest = [
      for (final ask in all)
        if (!holds.named.contains(ask['key'])) ask,
    ];
    if (rest.isEmpty && all.isNotEmpty) return null;
    // Points that stand alike for the same reason are one row. An open one is given out by itself.
    final alike = <Object, List<Json>>{};
    for (final ask in rest) {
      final state = wordOf(ask['state']);
      (alike[state == 'open' ? ask['key'] as Object : (state, ask['note'])] ??= []).add(ask);
    }

    return RowPanel(
      title: desk.t('entry.asks'),
      about: all.isEmpty ? null : desk.t('entry.asksNote'),
      children: [
        if (all.isEmpty) ProseText(desk.t('entry.noAsks')),
        ShortList([
          for (final same in alike.values)
            kit.EntryRow(
              name: desk.names([for (final ask in same) desk.label(ask)]) ?? '',
              lead: PointLight(switch (wordOf(same.first['state'])) {
                'open' => context.hues.amber,
                'settled' => context.hues.teal,
                _ => null,
              }),
              about: beside(desk.strings, [
                desk.label(same.first['state']) ?? '',
                if (same.first['note'] case final String note) named(note),
              ]),
              beneath: desk.mayPrepare && wordOf(same.first['state']) == 'open'
                  ? ActBar(firm: false, first: _give(desk, same.first))
                  : null,
            ),
        ]),
      ],
    );
  }

  Widget _tasks(BuildContext context, MarketDesk desk, List<Json> tasks) => RowPanel(
    title: desk.t('entry.tasks'),
    children: [
      for (final task in tasks)
        if (desk.tap(context, '/legal/inbox?task=${task['id']}') case final open)
          kit.EntryRow(
            name: isolated('${task['title']}'),
            about: beside(desk.strings, [
              task['assigned_to'] == null
                  ? desk.t('entry.taskOfNobody')
                  : desk.t('entry.taskOf', {'name': named(task['assigned_to'])}),
              if (task['target_on'] != null)
                amidLine(desk.t('entry.taskBy', {'day': desk.day(task['target_on'])})),
            ]),
            onTap: open,
            goesOn: open != null,
          ),
    ],
  );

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

  /// What the paper is about, and every version of it.
  Widget _about(BuildContext context, MarketDesk desk, Json one, Json shown) {
    final versions = rowsOf(one['versions']);
    final facts = <(String, String?)>[
      ('form.activity', shown['activity'] == null ? null : named(shown['activity'])),
      ('form.offers', desk.names([for (final key in listOf(shown['offer_keys'])) desk.offer(key)])),
      ('form.note', shown['note'] == null ? null : named(shown['note'])),
    ];

    return RowPanel(
      title: desk.t('phone.aboutPaper'),
      foot: PartsBelow(spacing: Space.two, [
        SaidLines(one['note_on_sales'], isQuiet: true),
        if (desk.mayPrepare) OnTheWeb(desk.t('phone.papersOnTheWeb')),
      ]),
      children: [
        for (final (label, value) in facts)
          if (value != null) FactRow(desk.t(label), value: value),
        if (versions.isNotEmpty)
          FoldRow(
            name: desk.t('entry.versions'),
            figureText: desk.count(versions.length),
            about: desk.t('entry.versionsNote'),
            within: (context) => ShortList([
              for (final each in versions)
                if (each['version'] == shown['version']
                        ? null
                        : desk.tap(
                            context,
                            '/strategy/expansion/$id${each['version'] == one['version'] ? '' : '?version=${each['version']}'}',
                          )
                    case final open)
                  kit.EntryRow(
                    name: desk.t('entry.versionOf', {'n': desk.count(each['version'])}),
                    about: beside(desk.strings, [
                      if (each['version'] == one['version']) desk.t('entry.isNewest'),
                      ?(desk.byAndAt(each['made_by'], each['made_at']) ??
                          (each['made_at'] == null ? null : desk.day(each['made_at']))),
                    ]),
                    onTap: open,
                    goesOn: open != null,
                  ),
            ]),
          ),
      ],
    );
  }
}
