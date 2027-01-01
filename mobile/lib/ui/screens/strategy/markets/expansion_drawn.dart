/// Markets held against each other as they are read first: what counts and what is known of it, a field for each part;
/// the one in front with what is still to be shown; the numbers themselves; and why one stands where it does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../parts/charts.dart' show Bead, Beads, PartFields, hueOfPart;
import '../parts/coded.dart' show wordOf;
import '../parts/lights.dart' show LargeSentence;
import '../parts/said.dart';
import '../parts/score.dart' show ScoreCard;
import '../parts/standing_of.dart' show LawCard;
import '../parts/words.dart' show PartsBelow;
import 'market_desk.dart';
import 'markets_screens.dart' show OnTheWeb;

/// So many can be laid beside each other by name.
const mostBeside = 12;

Json _scoreOf(Json one) => mapOf(one['score']);

/// A part of what counts is known of it, or it has a score.
bool _isTold(Json one) =>
    _scoreOf(one)['value'] != null ||
    rowsOf(_scoreOf(one)['parts']).any((part) => shareOf(part['value']) != null);

/// The first of the order; where none has a place in it yet, the one most is known of. Null where nothing is known of any.
Json? inFront(List<Json> ranked) {
  double known(Json one) => shareOf(_scoreOf(one)['coverage'])?.toDouble() ?? 0;
  if (ranked.firstOrNull case final first? when _scoreOf(first)['value'] != null) return first;
  final best = ranked.fold<Json?>(
    null,
    (best, one) => best == null || known(one) > known(best) ? one : best,
  );

  return best != null && known(best) > 0 ? best : null;
}

/// What a market is for the company and how far its law is known.
String _about(MarketDesk desk, Json one) => desk.formats.facts([
  desk.label(mapOf(one['market'])['relation']),
  amidLine(
    desk.t('phone.law', {
      'state': amidLine(
        desk.strings('strategy.parts.law.states.${mapOf(one['law'])['state'] ?? 'not_researched'}'),
      ),
    }),
  ),
]);

/// The law of a market that stands in the way is news; everything else about it is said in the quiet line.
NewsMark? _barred(MarketDesk desk, Json one) => mapOf(one['law'])['state'] == 'blocked'
    ? NewsMark(desk.strings('strategy.parts.law.states.blocked'), news: News.critical)
    : null;

/// An amount keeps its currency beside it where it goes on in a second line.
String _whole(String amount) =>
    amount.replaceAllMapped(RegExp(r'(\d) (?=[A-Z]{3})'), (one) => '${one[1]}\u00a0');

String _part(MarketDesk desk, Object? key) => desk.t('ranking.parts.$key');

/// What leads: every market something is known of, in its order, on the same row of fields. What fills a field is how it
/// stands there; what is hatched nobody wrote down yet.
class PartsLead extends StatelessWidget {
  const PartsLead(
    this.ranked, {
    super.key,
    required this.desk,
    required this.meta,
    required this.onOpen,
    this.grip,
  });

  final List<Json> ranked;
  final MarketDesk desk;
  final Json meta;
  final void Function(Json one) onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final told = [
      for (final one in ranked)
        if (_isTold(one)) one,
    ];
    final others = [
      for (final one in ranked)
        if (!_isTold(one)) one,
    ];
    final hasOrder = told.any((one) => _scoreOf(one)['value'] != null);
    final keys = <String>[
      for (final part in rowsOf(_scoreOf(ranked.first)['parts'])) '${part['key']}',
    ];
    bool isKnown(String key) => told.any(
      (one) =>
          rowsOf(_scoreOf(one)['parts'])
              .any((part) => part['key'] == key && shareOf(part['value']) != null),
    );
    final unknown = [
      for (final key in keys)
        if (!isKnown(key)) amidLine(_part(desk, key)),
    ];
    final (shown, total) = (shareOf(meta['shown']), shareOf(meta['total']));

    return Tile(
      title: desk.t('expansion.ranking'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          if (told.isEmpty)
            Text(desk.t('ranking.nothingKnown'), style: context.type.bodySmall)
          else
            Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final (index, key) in keys.indexed)
                  if (isKnown(key))
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: Space.one,
                      children: [
                        Beads(size: 12, [(hueOfPart(index, context.hues), Bead.done)]),
                        Flexible(child: Text(_part(desk, key), style: context.type.bodySmall)),
                      ],
                    ),
              ],
            ),
          for (final one in told) _row(context, one, hasOrder: hasOrder),
          if (told.isEmpty)
            for (final one in others) _plain(context, one)
          else if (others.isNotEmpty)
            FoldRow(
              name: desk.t('ranking.nothingKnown'),
              about: desk.names([for (final one in others) desk.name(one['market'])]),
              isAboutKept: false,
              figureText: desk.count(others.length),
              within: (context) => PartsBelow(spacing: 0, [
                for (final one in others) _plain(context, one, hasOrder: hasOrder),
              ]),
            ),
          if (told.isNotEmpty && unknown.isNotEmpty)
            ProseText(
              desk.t('ranking.noneKnows', {'parts': desk.formats.list(unknown)}),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          AboveGrip(
            grip,
            child: PartsBelow(spacing: Space.two, [
              FoldRow(
                name: desk.t('ranking.order'),
                within: (context) =>
                    ProseText(desk.t('expansion.rankingNote'), style: context.type.bodySmall),
              ),
              if (shown != null && total != null && total > shown)
                OnTheWeb(
                  desk.t('expansion.firstOnes', {
                    'n': desk.count(shown),
                    'total': desk.count(total),
                  }),
                ),
            ]),
          ),
        ]),
      ),
    );
  }

  Widget _row(BuildContext context, Json one, {required bool hasOrder}) {
    final (score, sure) = (_scoreOf(one), mapOf(one['sure']));
    final points = pointsText(desk.strings, score['value']);
    final known = shareText(score['coverage']) ?? desk.notKnown;
    final (least, most) = (
      pointsText(desk.strings, sure['least']),
      pointsText(desk.strings, sure['most']),
    );
    final span = points != null && least != null && most != null && least != most
        ? desk.t('ranking.span', {'least': named(least), 'most': named(most)})
        : null;

    return EntryRow(
      name: isolated(desk.name(one['market'])),
      about: [_about(desk, one), ?span].join('\n'),
      state: _barred(desk, one),
      figureText: points != null
          ? desk.strings('strategy.parts.score.of', {'value': points})
          : hasOrder
          ? desk.t('ranking.noScore')
          : known,
      under: hasOrder
          ? desk.says(desk.t('ranking.known'), known)
          : amidLine(desk.t('ranking.known')),
      beneath: PartFields([
        for (final part in rowsOf(score['parts']))
          (
            weight: shareOf(part['weight'])?.toDouble() ?? 0,
            value: shareOf(part['value'])?.toDouble(),
          ),
      ]),
      onTap: () => onOpen(one),
    );
  }

  Widget _plain(BuildContext context, Json one, {bool hasOrder = false}) => EntryRow(
    name: isolated(desk.name(one['market'])),
    about: _about(desk, one),
    state: _barred(desk, one),
    figureText: hasOrder ? desk.t('ranking.noScore') : null,
    onTap: () => onOpen(one),
  );
}

/// The market in front, or the one nearest to a place: what is still to be shown of it, and the way there. Lime for who
/// can write down what is missing.
class FrontOne extends StatelessWidget {
  const FrontOne(this.one, {super.key, required this.desk, required this.onWhy, this.grip});

  final Json one;
  final MarketDesk desk;
  final void Function(Json one) onWhy;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final market = mapOf(one['market']);
    final name = desk.name(market);
    final open = desk.tap(context, '/strategy/markets/${market['id']}');
    final points = pointsText(desk.strings, _scoreOf(one)['value']);
    final isMine = desk.mayJudge && open != null;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: NameText(name, style: context.type.titleMedium)),
          LargeSentence(
            points == null
                ? sentenceOf(desk.strings, _scoreOf(one)['why_none']) ??
                      desk.t('expansion.noneRanked', {
                        'market': isolated(name),
                        'share': shareText(_scoreOf(one)['coverage']),
                      })
                : desk.t('expansion.leads', {'market': isolated(name), 'value': named(points)}),
            style: context.type.titleLarge,
          ),
          SaidLines(one['has_to_hold'], title: desk.t('market.hasToHold')),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.one,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (open != null)
                Act(
                  desk.t('phone.openMarket'),
                  kind: isMine ? ActKind.main : ActKind.usual,
                  onPressed: open,
                ),
              WordLink.on(
                key: const ValueKey('why'),
                desk.t('ranking.whyOf', {'market': isolated(name)}),
                onPressed: () => onWhy(one),
              ),
            ],
          ),
        ]),
      ),
    );
  }
}

/// The numbers themselves, one measure after the other, those first that are known of most: who has it, how much, and
/// where it comes from. A measure two markets have in one unit is drawn on one scale.
class NumbersBeside extends StatelessWidget {
  const NumbersBeside(
    this.ranked, {
    super.key,
    required this.desk,
    required this.isChosen,
    required this.onChoose,
    required this.onAll,
  });

  final List<Json> ranked;
  final MarketDesk desk;

  /// Somebody chose which stand beside each other. One without a number stands there too, then.
  final bool isChosen;
  final void Function(List<String> now) onChoose;
  final VoidCallback onAll;

  @override
  Widget build(BuildContext context) {
    final beside = [
      for (final one in ranked)
        if (isChosen || rowsOf(one['raw']).isNotEmpty) one,
    ];
    final without = [
      for (final one in ranked)
        if (!beside.contains(one)) desk.name(one['market']),
    ];
    final measures = <String, ({String label, List<(Json, List<Json>)> known})>{};
    for (final one in beside) {
      for (final raw in rowsOf(one['raw'])) {
        final code = wordOf(raw['measure']);
        final all = (measures[code] ??= (label: desk.label(raw['measure']) ?? code, known: []));
        if (all.known.lastOrNull case (final last, final cells) when identical(last, one)) {
          cells.add(raw);
        } else {
          all.known.add((one, [raw]));
        }
      }
    }
    final order = measures.entries.toList();
    final at = {for (final (index, one) in order.indexed) one.key: index};
    order.sort(
      (one, other) => switch (other.value.known.length.compareTo(one.value.known.length)) {
        0 => at[one.key]!.compareTo(at[other.key]!),
        final by => by,
      },
    );
    final names = [for (final one in beside) desk.name(one['market'])];
    void choose() =>
        onChoose([for (final one in beside.take(mostBeside)) '${mapOf(one['market'])['id']}']);

    return RowPanel(
      title: desk.t('expansion.numbers'),
      about: desk.t('expansion.numbersNote'),
      foot: without.isEmpty || order.isEmpty
          ? null
          : ProseText(
              desk.t('phone.noNumbers', {'markets': desk.names(without)}),
              style: context.type.bodySmall,
            ),
      children: [
        ScopeLine([
          ScopePick(
            key: const ValueKey('beside'),
            label: desk.t('expansion.choose'),
            value: isChosen ? desk.names(names) ?? '' : desk.t('expansion.choose'),
            sign: Signs.tune,
            onTap: choose,
          ),
          if (isChosen) ScopePick(label: desk.t('showAll'), value: desk.t('showAll'), onTap: onAll),
        ]),
        if (order.isEmpty)
          ProseText(desk.t('beside.none'))
        else
          ShortList([
            for (final MapEntry(:key, :value) in order) _measure(context, key, value, beside),
          ], first: 6),
      ],
    );
  }

  Widget _measure(
    BuildContext context,
    String measure,
    ({String label, List<(Json, List<Json>)> known}) told,
    List<Json> beside,
  ) {
    final facts = [
      for (final (_, cells) in told.known)
        for (final raw in cells) ...rowsOf(raw['facts']),
    ];
    // Laid on one scale only where all of them are single values of one unit, and of more than one market.
    final canDraw =
        told.known.length > 1 &&
        facts.every((fact) => shareOf(fact['value']) != null && fact['value_to'] == null) &&
        {for (final fact in facts) (fact['unit'], fact['currency'], fact['definition'])}.length ==
            1;
    final most = facts.fold(0.0, (most, fact) {
      final value = shareOf(fact['value'])?.toDouble() ?? 0;

      return value > most ? value : most;
    });
    final unknown = [
      for (final one in beside)
        if (!told.known.any((all) => identical(all.$1, one))) desk.name(one['market']),
    ];
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);

    // A measure one market alone has is its own row; one that several have stands over them.
    final isAlone = facts.length == 1 && told.known.length == 1;
    EntryRow row(Json one, Json raw, Json fact) => EntryRow(
      name: isAlone ? told.label : isolated(desk.name(one['market'])),
      figure: Text(
        _whole(desk.number(fact) ?? desk.notKnown),
        style: context.type.titleSmall,
        textAlign: TextAlign.end,
      ),
      about: [
        desk.formats.facts([
          if (isAlone) isolated(desk.name(one['market'])),
          desk.about(fact),
          isAlone || desk.about(fact) != null
              ? amidLine(desk.label(fact['basis']))
              : desk.label(fact['basis']),
          fact['source_name'] as String?,
        ]),
        if (fact['definition'] case final String what) isolated(what),
        ?_inOne(raw),
        // That two sources disagree is said once.
        if (raw['sources_disagree'] != true) ?sentenceOf(desk.strings, raw['why_not']),
      ].where((line) => line.isNotEmpty).join('\n'),
      beneath: canDraw && most > 0
          ? InHue(
              (hues) => hues.sky,
              child: Bullet(
                value: shareOf(fact['value'])!.toDouble(),
                of: most,
                isNotYet: raw['is_a_guess'] == true,
              ),
            )
          : null,
      onTap: desk.tap(context, '/strategy/markets/${mapOf(one['market'])['id']}'),
    );

    return PartsBelow(spacing: 0, [
      if (!isAlone)
        Padding(
          padding: const EdgeInsets.only(top: Space.two),
          child: Semantics(
            header: true,
            child: Text(
              told.label,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
        ),
      for (final (one, cells) in told.known)
        for (final raw in cells) ...[
          if (raw['sources_disagree'] == true) NewsMark(desk.t('disagree'), news: News.critical),
          for (final fact in rowsOf(raw['facts'])) row(one, raw, fact),
        ],
      if (unknown.isNotEmpty)
        ProseText(
          desk.t(measure == 'competitors_seen' ? 'beside.nobodyLookedAt' : 'beside.notKnownOf', {
            'markets': desk.names(unknown),
          }),
          style: quiet,
        ),
      const SizedBox(height: Space.two),
    ]);
  }

  /// The same amount in the currency of the comparison, with the day of its rate.
  String? _inOne(Json raw) {
    final one = mapOrNull(raw['in_one_currency']);
    if (one == null || rowsOf(raw['facts']).firstOrNull?['currency'] == one['currency']) {
      return null;
    }

    return desk.t('beside.inOne', {
      'amount': desk.amount(one['amount'], one['currency'], isWorkedOut: true),
      'day': desk.day(one['on']),
    });
  }
}

/// Why a market stands where it does: the parts of its score, what would have to turn out true, the law.
class WhyThere extends StatelessWidget {
  const WhyThere(this.desk, this.one, {super.key, required this.on});

  final MarketDesk desk;
  final Json one;
  final Object? on;

  @override
  Widget build(BuildContext context) {
    final market = mapOf(one['market']);
    final name = desk.name(market);
    final assumed = [for (final key in listOf(one['assumed_parts'])) _part(desk, key)];

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(Space.four, 0, Space.four, Space.six),
      child: PartsBelow(spacing: Space.two, [
        ScoreCard(
          rank: Rank.lead,
          title: desk.t('ranking.whyOf', {'market': isolated(name)}),
          about: [
            if (desk.label(market['relation']) case final relation?)
              Builder(builder: (context) => Text(relation, style: context.type.bodySmall)),
          ],
          score: _scoreOf(one),
          partName: (key) => _part(desk, key),
          asOf: on as String?,
          foot: [
            if (assumed.isNotEmpty)
              ProseText(desk.t('ranking.assumed', {'parts': desk.formats.list(assumed)})),
          ],
        ),
        if (listOf(one['has_to_hold']).isNotEmpty)
          Tile(title: desk.t('market.hasToHold'), child: SaidLines(one['has_to_hold'])),
        LawCard(mapOf(one['law']), title: desk.t('market.law')),
        if (desk.tap(context, '/strategy/markets/${market['id']}') case final open?)
          Act(isolated(name), kind: ActKind.bone, after: Signs.goOn, isWide: true, onPressed: open),
      ]),
    );
  }
}
