/// One related party: what each side recorded about the other, side by side.
///
/// Nothing is netted or eliminated. Each side is totalled for each set of books and each currency,
/// the difference is shown beside them, and where the other side is closed to this reader the page
/// says so once and shows nothing of it. Where a side cannot be read nothing was compared: that is
/// said in place of a count, and what stands alone on the other side is not said to agree.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'dated_records.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'party_acts.dart';

class RelatedPartyScreen extends StatelessWidget {
  const RelatedPartyScreen({
    super.key,
    required this.auth,
    required this.entity,
    required this.period,
    required this.id,
  });

  final AuthController auth;
  final int entity;
  final FilingPeriod period;
  final int id;

  Future<Json> _load() async {
    final api = CrossBorderRepository(auth.api, entity);
    final [ledgers, register] = await Future.wait([
      api.ledgers(id, period.span),
      api.parties(period.span),
    ]);

    return {
      'id': id,
      ...mapOf(ledgers['data']),
      'meta': ledgers['meta'],
      'party': rowsOf(register['data']).where((one) => idOf(one['id']) == id).firstOrNull,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.crossBorder.tabs.parties'),
      load: _load,
      words: () async => true,
      notFound: (
        title: strings('legal.crossBorder.party.missingTitle'),
        body: strings('legal.crossBorder.party.missingBody'),
      ),
      open: (id) => RelatedPartyScreen(auth: auth, entity: entity, period: period, id: id),
      regions: (context, compared, _) => _regions(context, compared),
    );
  }

  List<Widget> _regions(BuildContext context, Json compared) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = PartyActs(context, auth, entity);
    final mayPair = auth.may('legal.manage_obligations');
    final meta = mapOf(compared['meta']);
    final other = mapOf(compared['other_side']);
    final party = mapOrNull(compared['party']);
    final open = other['is_open'] == true;
    final every = rowsOf(compared['flows']);
    final flows = [
      for (final flow in every)
        if ((flow['total'] as num) > 0) flow,
    ];
    final entries = [
      for (final flow in flows)
        for (final row in rowsOf(flow['rows'])) {...row, 'flow': flow['flow']},
    ];
    final wrong = [
      for (final row in entries)
        if (listOf(row['why']).isNotEmpty) row,
    ];
    final right = [
      for (final row in entries)
        if (listOf(row['why']).isEmpty && (!open || (row['ours'] != null && row['theirs'] != null)))
          row,
    ];
    // Stands alone because the other side cannot be read, and so neither agrees nor disagrees.
    final alone = [
      for (final row in entries)
        if (listOf(row['why']).isEmpty && !right.contains(row)) row,
    ];
    int sum(String key) => every.fold(0, (sum, flow) => sum + ((flow[key] as num?)?.toInt() ?? 0));
    // A server that does not count them yet sends how many there are and how many do not agree.
    final agreeing = every.any((flow) => flow['agree'] != null)
        ? sum('agree')
        : sum('total') - sum('to_look_at');
    final gaps = rowsOf(compared['not_known']);
    final unread = open && sum('to_look_at') + agreeing == 0
        ? gaps.where((gap) => gap['is_silent'] == true).firstOrNull
        : null;
    bool isMissing(Json gap) => !open || flows.any((flow) => flow['${gap['side']}'] == null);
    final bookless = withoutBooks(meta);
    final lead = switch ((open, unread)) {
      (true, final gap?) => Metric.from({
        'state': 'unavailable',
        'detail': gap['text'],
        'detail_ar': gap['text_ar'],
      }),
      (true, null) => counted(sum('to_look_at')),
      _ => bookless ?? counted(sum('total')),
    };
    String said(String key) => strings('legal.crossBorder.ledger.$key');

    Widget pairOf(Json row) =>
        _Pair(row, open: open, among: entries, acts: acts, party: id, mayPair: mayPair);

    Widget list(List<Json> rows) => ShortList(first: 4, [for (final row in rows) pairOf(row)]);

    // Nought of nothing is no answer: where neither side recorded anything, that is what leads, and the ledgers have no piece.
    final isQuiet = lead.isAvailable && sum('total') == 0;

    Widget compare([Cuts? grip]) => _Compared(
      quiet: isQuiet ? said(open ? 'nobody' : 'nobodyHere') : null,
      party: party,
      period: period.label(strings),
      figure: lead,
      label: said(open ? 'lead' : 'leadClosed'),
      kinds: [
        if (open && lead.isAvailable) ...[
          (said('differ'), sum('to_look_at'), (hues) => hues.coral),
          (said('same'), agreeing, (hues) => hues.teal),
          (
            said('alone'),
            math.max(0, sum('total') - sum('to_look_at') - agreeing),
            (hues) => hues.mute,
          ),
        ],
      ],
      lines: [
        if (open && agreeing > 0) strings.plural('legal.crossBorder.ledger.agree', agreeing),
        if (open && other['purpose'] != null)
          strings('legal.crossBorder.ledger.linkedFor', {'purpose': named(other['purpose'])}),
        // Why nothing stands against it is part of the answer.
        for (final gap in gaps)
          if (gap != unread && isMissing(gap)) ?inLanguage(strings, gap['text'], gap['text_ar']),
      ],
      grip: grip,
    );
    Widget ledgers([Cuts? grip]) =>
        _Ledgers(flows, open: open, amounts: meta['amounts_withheld'] != true, grip: grip);
    final restsOn = [
      for (final line in [
        for (final gap in gaps)
          if (gap != unread && !isMissing(gap)) inLanguage(strings, gap['text'], gap['text_ar']),
        for (final flow in flows)
          if ((flow['total'] as num) > rowsOf(flow['rows']).length)
            strings('legal.crossBorder.ledger.shown', {
              'kind': strings('legal.crossBorder.ledger.flow.${flow['flow']}'),
              'n': formats.count(rowsOf(flow['rows']).length),
              'total': formats.count(flow['total'] as num),
            }),
        if (bookless == null && flows.isNotEmpty) ofItsBooks(strings, meta),
        inLanguage(strings, meta['note'], meta['note_ar']),
      ])
        if (line != null && line.isNotEmpty) line,
    ];
    final hasLedgers = flows.isNotEmpty;
    final declared = party == null || hasLedgers
        ? null
        : ([Cuts? grip]) => _declaration(context, party, acts, grip);

    return [
      if (!hasLedgers) ...[
        if (declared != null && Gripping.isFor(context))
          Gripping(above: compare, below: declared)
        else ...[
          compare(),
          ?declared?.call(),
        ],
      ] else if (Gripping.isFor(context))
        Gripping(above: compare, below: ledgers)
      else ...[
        compare(),
        ledgers(),
      ],
      if (restsOn.isNotEmpty)
        StateLine([Caution(title: said('restsOn'), points: restsOn, news: News.calm)]),
      if (wrong.isNotEmpty) RowPanel(title: said('toLookAt'), children: [list(wrong)]),
      if (right.isNotEmpty || alone.isNotEmpty)
        RowPanel(
          children: [
            for (final (words, rows) in [(open ? 'matched' : 'is', right), ('notCompared', alone)])
              if (rows.isNotEmpty)
                FoldRow(
                  name: strings.plural('legal.crossBorder.ledger.$words', rows.length),
                  within: (_) => list(rows),
                ),
          ],
        ),
      if (party != null) ...[
        if (declared == null) _declaration(context, party, acts),
        _facts(context, party, acts),
      ],
    ];
  }

  /// What is on record of the party, each with how far it can be relied on and what can be done to it.
  Widget _stated(
    BuildContext context,
    Json record, {
    required String says,
    String? note,
    List<RecordAct> acts = const [],
  }) {
    final strings = Strings.of(context);
    final (:quiet, :news) = reliedOn(strings, record);
    final line = together(strings, [
      ?quiet,
      if (periodOf(context, record) case final period when period.isNotEmpty)
        quiet == null ? period : amidLine(period),
    ]);

    return EntryRow(
      name: says,
      about: [
        line,
        if (note != null && note.isNotEmpty) note,
      ].where((one) => one.isNotEmpty).join('\n'),
      state: news,
      beneath: acts.isEmpty ? null : ActRow(acts),
    );
  }

  Widget _facts(BuildContext context, Json party, PartyActs acts) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_entities');
    final facts = rowsOf(party['facts']);

    return RowPanel(
      title: strings('legal.crossBorder.party.facts'),
      about: facts.isEmpty ? null : strings('legal.crossBorder.party.factsNote'),
      foot: mayWrite ? ActRow([acts.learn(id)]) : null,
      children: [
        if (facts.isEmpty)
          ProseText(strings('legal.crossBorder.party.noFacts'), style: context.type.bodyMedium),
        for (final fact in facts)
          _stated(
            context,
            fact,
            says: partyFactText(strings, fact),
            note: fact['withheld'] == true
                ? strings('legal.shared.withheld')
                : fact['source_note'] == null
                ? null
                : named(fact['source_note']),
            acts: [
              if (mayWrite) ...[
                if (fact['is_confirmed'] != true) acts.confirmFact(id, fact),
                if (fact['effective_to'] == null) acts.endFact(id, fact),
              ],
            ],
          ),
      ],
    );
  }

  /// Why it is a related party. On the signal while nobody checked it and this reader may.
  Widget _declaration(BuildContext context, Json party, PartyActs acts, [Cuts? grip]) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_entities');
    final waits = mayWrite && party['is_confirmed'] != true;
    final note = party['basis_note'] ?? party['source_note'];

    return Tile(
      rank: waits ? Rank.signal : Rank.usual,
      title: grip == null ? strings('legal.crossBorder.party.declaration') : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip != null)
              BesideGrip(grip, child: Headline(strings('legal.crossBorder.party.declaration'))),
            _stated(
              context,
              party,
              says: strings('legal.crossBorder.party.basis.${party['basis']}'),
              note: note == null ? null : named(note),
              acts: [
                if (mayWrite) ...[
                  if (waits) acts.confirm(party).leading,
                  acts.declare(party),
                  if (party['effective_to'] == null) acts.end(party),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// The party, how many entries of the two ledgers do not agree, and a dot for each entry by how it stands.
class _Compared extends StatelessWidget {
  const _Compared({
    required this.party,
    required this.period,
    required this.figure,
    required this.label,
    required this.kinds,
    required this.lines,
    this.quiet,
    this.grip,
  });

  /// What is said where neither side recorded anything, in place of a nought.
  final String? quiet;
  final Json? party;
  final String period;
  final Metric figure;
  final String label;
  final List<(String, int, HueStep Function(Spectrum))> kinds;
  final List<String> lines;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);
        final there = [
          for (final kind in kinds)
            if (kind.$2 > 0) kind,
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Headline(partyName(strings, party), about: period),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (this.quiet == null)
                  Text(
                    label,
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                if (this.quiet case final words?)
                  Text(
                    words,
                    style: context.type.headlineMedium?.copyWith(
                      fontSize: TypeStep.five,
                      height: 1.3,
                    ),
                  )
                else if (figure.isAvailable)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Digits(figure.decimal, style: FigureSize.hero.style(context)),
                  )
                else
                  Text(
                    figure.refusalText(
                          strings.isArabic,
                          strings.or,
                          strings('metric.unavailable'),
                        ) ??
                        strings('metric.unavailable'),
                    style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four),
                  ),
              ],
            ),
            if (there.length > 1)
              CountDots(
                there,
                says: formats.list([
                  for (final (name, n, _) in there) '$name: ${formats.count(n)}',
                ]),
              ),
            if (there.length > 1)
              DrawingKey([for (final (name, _, hue) in there) (name, hue(context.hues).hue)]),
            AboveGrip(
              grip,
              child: lines.isEmpty ? null : ProseText(lines.join('\n'), style: quiet),
            ),
          ],
        );
      },
    ),
  );
}

/// How many sets of books one side is kept in. Each has to be named where there is more than one.
int _booksOf(List<Json> flows, String side) => {
  for (final flow in flows)
    for (final one in rowsOf(flow[side])) mapOf(one['odoo_connection'])['id'],
}.length;

/// What each side holds of every kind of movement, the two over each other on one scale, and the difference between them.
class _Ledgers extends StatelessWidget {
  const _Ledgers(this.flows, {required this.open, required this.amounts, this.grip});

  final List<Json> flows;
  final bool open;

  /// Whether this reader may see what the entries came to. Without that there is no difference to
  /// state either, and the page has said so once.
  final bool amounts;

  /// Said where neither side names the other.
  final Cuts? grip;

  static double _long(Json one) =>
      double.tryParse('${figureOf(one['recorded'])?.decimal}')?.abs() ?? 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.ledger.$key');
    // Two amounts are held against each other only in one currency.
    final most = <String, double>{};
    for (final flow in flows) {
      for (final one in [...rowsOf(flow['ours']), ...rowsOf(flow['theirs'])]) {
        most['${one['currency']}'] = math.max(most['${one['currency']}'] ?? 0, _long(one));
      }
    }

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            BesideGrip(grip, child: Headline(said(open ? 'sideBySide' : 'oneSide'))),
            if (!amounts)
              ProseText(
                strings('legal.shared.amountsWithheld'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
            for (final flow in flows)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Text(said('flow.${flow['flow']}'), style: context.type.titleSmall),
                  ..._side(context, flow, 'ours', most, (hues) => hues.teal),
                  if (open) ..._side(context, flow, 'theirs', most, (hues) => hues.sky),
                  for (final one in amounts ? rowsOf(flow['differences']) : const <Json>[])
                    NameAndFigure(
                      least: 0,
                      way: Directionality.of(context),
                      children: [
                        Text(said('difference'), style: context.type.bodyMedium),
                        Figure(Metric.from(mapOf(one['difference']))),
                      ],
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  List<Widget> _side(
    BuildContext context,
    Json flow,
    String which,
    Map<String, double> most,
    HueStep Function(Spectrum) hue,
  ) {
    final strings = Strings.of(context);
    final who = strings('legal.crossBorder.ledger.$which');
    final several = _booksOf(flows, which) > 1;
    Widget line(String name, String says) => NameAndFigure(
      least: 0,
      way: Directionality.of(context),
      children: [
        Text(name, style: context.type.bodySmall),
        Text(says, style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
      ],
    );

    return [
      // A side that names nobody is not a side with nothing.
      if (rowsOf(flow[which]).isEmpty)
        line(
          who,
          flow[which] == null
              ? strings('legal.crossBorder.supply.notSaid')
              : strings('legal.crossBorder.ledger.nothing'),
        ),
      for (final one in rowsOf(flow[which]))
        if ((
              several ? '$who (${named(mapOf(one['odoo_connection'])['name'])})' : who,
              strings.plural('legal.crossBorder.ledger.is', (one['count'] as num).toInt()),
            )
            case (final name, final count))
          switch (figureOf(one['recorded'])) {
            null => line(name, count),
            final recorded => Bars(
              [Bar(name, recorded.decimal, about: count, news: hue(context.hues).hue)],
              most: most['${one['currency']}'],
              measure: Measure(currency: recorded.currency, decimals: recorded.decimals),
            ),
          },
    ];
  }
}

/// An entry with what stands opposite it, and why the two do not agree. Where the other side is
/// closed to the reader it stands alone and says nothing about it.
class _Pair extends StatelessWidget {
  const _Pair(
    this.row, {
    required this.open,
    required this.among,
    required this.acts,
    required this.party,
    required this.mayPair,
  });

  final Json row;
  final bool open;

  /// Every row of every flow, to choose the other end of this one from.
  final List<Json> among;
  final PartyActs acts;
  final int party;
  final bool mayPair;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (here, there) = row['ours'] == null ? ('theirs', 'ours') : ('ours', 'theirs');
    final ends = row[there] != null
        ? const <Json>[]
        : [
            for (final one in among)
              if (one['flow'] == row['flow'] && one[here] == null && one[there] != null) one,
          ];

    final entry = mapOf(row[here]);
    final opposite = mapOrNull(row[there]);
    String side(String which) => strings('legal.crossBorder.ledger.$which');
    Widget? draft(Json? of) => of == null || of['state'] == 'posted'
        ? null
        : NewsMark(side('state.${of['state']}'), news: News.watch);

    return EntryRow(
      name: isolated('${entry['name']}'),
      figure: switch (figureOf(entry['amount'])) {
        final amount? => Figure(amount),
        null => null,
      },
      about: together(strings, [
        side('flow.${row['flow']}'),
        if (here == 'theirs') amidLine(side('theirs')),
        formatsOf(context).date('${entry['on']}'),
      ]),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          ?draft(entry),
          if (open)
            NameAndFigure(
              least: 0,
              way: Directionality.of(context),
              children: [
                ProseText(
                  opposite == null
                      // Without a reason against it the other side was never looked in.
                      ? '${side(there)}: ${amidLine(strings(listOf(row['why']).isEmpty ? 'legal.crossBorder.supply.notSaid' : 'legal.crossBorder.ledger.notThere'))}'
                      : '${side(there)}: ${together(strings, [isolated('${opposite['name']}'), formatsOf(context).date('${opposite['on']}')])}',
                  style: context.type.bodySmall,
                ),
                switch (figureOf(opposite?['amount'])) {
                  final amount? => Figure(amount, size: FigureSize.dense),
                  null => const SizedBox.shrink(),
                },
              ],
            ),
          ?draft(opposite),
          for (final why in listOf(row['why'])) NewsMark(side('why.$why'), news: News.critical),
          if (row['basis'] != null)
            Text(
              side('basis.${row['basis']}'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          if (mayPair && (ends.isNotEmpty || row['link_id'] != null))
            ActRow([
              if (ends.isNotEmpty) acts.pair(party, row, ends),
              if (row['link_id'] != null) acts.unpair(party, row),
            ]),
        ],
      ),
    );
  }
}
