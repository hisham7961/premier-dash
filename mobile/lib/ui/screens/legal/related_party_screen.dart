/// One related party: what each side recorded about the other, side by side.
///
/// Nothing is netted or eliminated. Each side is totalled for each set of books and each currency,
/// the difference is shown beside them, and where the other side is closed to this reader the page
/// says so once and shows nothing of it. Where a side cannot be read nothing was compared: that is
/// said in place of a count, and what stands alone on the other side is not said to agree.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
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
    final small = Theme.of(context).textTheme.bodySmall;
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

    return [
      RecordHead(
        title: partyName(strings, party),
        lines: [period.label(strings)],
        quiet: party?['name'] == null,
      ),
      LeadFigure(
        label: said(open ? 'lead' : 'leadClosed'),
        metric: lead,
        kind: MetricKind.count,
        scope: [
          for (final line in [
            if (open && agreeing > 0) strings.plural('legal.crossBorder.ledger.agree', agreeing),
            if (open && other['purpose'] != null)
              strings('legal.crossBorder.ledger.linkedFor', {'purpose': named(other['purpose'])}),
            for (final gap in gaps)
              if (gap != unread) inLanguage(strings, gap['text'], gap['text_ar']) ?? '',
            inLanguage(strings, meta['note'], meta['note_ar']) ?? '',
          ])
            if (line.isNotEmpty) ProseText(line, style: small),
        ],
      ),
      if (flows.isEmpty && lead.isAvailable)
        Card(child: NothingYet(said(open ? 'nobody' : 'nobodyHere'))),
      if (flows.isNotEmpty)
        Panel(
          title: said(open ? 'sideBySide' : 'oneSide'),
          rows: [
            for (final flow in flows)
              _Totals(
                flow,
                open: open,
                amounts: meta['amounts_withheld'] != true,
                several: (side) => _booksOf(flows, side) > 1,
              ),
          ],
          foot: switch ([
            for (final flow in flows)
              if ((flow['total'] as num) > rowsOf(flow['rows']).length)
                strings('legal.crossBorder.ledger.shown', {
                  'kind': strings('legal.crossBorder.ledger.flow.${flow['flow']}'),
                  'n': formats.count(rowsOf(flow['rows']).length),
                  'total': formats.count(flow['total'] as num),
                }),
            if (bookless == null) ?ofItsBooks(strings, meta),
            if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
          ]) {
            [] => null,
            final notes => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [for (final note in notes) ProseText(note, style: small)],
            ),
          },
        ),
      if (wrong.isNotEmpty)
        FirstFew(
          count: wrong.length,
          most: 8,
          builder: (context, shown, more) => Panel(
            title: said('toLookAt'),
            rows: [for (final row in wrong.take(shown)) pairOf(row)],
            foot: more.firstOrNull,
          ),
        ),
      if (right.isNotEmpty || alone.isNotEmpty)
        FoldedParts([
          for (final (words, rows) in [(open ? 'matched' : 'is', right), ('notCompared', alone)])
            if (rows.isNotEmpty)
              (
                title: strings.plural('legal.crossBorder.ledger.$words', rows.length),
                said: null,
                children: [
                  FirstFew(
                    count: rows.length,
                    most: 12,
                    builder: (context, shown, more) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [for (final row in rows.take(shown)) pairOf(row), ...more],
                    ),
                  ),
                ],
              ),
        ]),
      if (party != null) ...[_facts(context, party, acts), _declaration(context, party, acts)],
    ];
  }

  Widget _facts(BuildContext context, Json party, PartyActs acts) {
    final strings = Strings.of(context);
    final mayWrite = auth.may('legal.manage_entities');
    final facts = rowsOf(party['facts']);

    return Panel(
      title: strings('legal.crossBorder.party.facts'),
      note: facts.isEmpty ? null : strings('legal.crossBorder.party.factsNote'),
      rows: [
        if (facts.isEmpty) NothingYet(strings('legal.crossBorder.party.noFacts')),
        for (final fact in facts)
          PanelRow(
            children: [
              DatedRecord(
                fact,
                says: partyFactText(strings, fact),
                note: fact['withheld'] == true
                    ? strings('legal.shared.withheld')
                    : named(fact['source_note']),
                acts: [
                  if (mayWrite) ...[
                    if (fact['is_confirmed'] != true) acts.confirmFact(id, fact),
                    if (fact['effective_to'] == null) acts.endFact(id, fact),
                  ],
                ],
              ),
            ],
          ),
      ],
      foot: mayWrite ? ActRow([acts.learn(id)]) : null,
    );
  }

  Widget _declaration(BuildContext context, Json party, PartyActs acts) {
    final strings = Strings.of(context);

    return Panel(
      title: strings('legal.crossBorder.party.declaration'),
      rows: [
        PanelRow(
          children: [
            DatedRecord(
              party,
              says: strings('legal.crossBorder.party.basis.${party['basis']}'),
              note: named(party['basis_note'] ?? party['source_note']),
              acts: [
                if (auth.may('legal.manage_entities')) ...[
                  if (party['is_confirmed'] != true) acts.confirm(party),
                  acts.declare(party),
                  if (party['effective_to'] == null) acts.end(party),
                ],
              ],
            ),
          ],
        ),
      ],
    );
  }
}

/// How many sets of books one side is kept in. Each has to be named where there is more than one.
int _booksOf(List<Json> flows, String side) => {
  for (final flow in flows)
    for (final one in rowsOf(flow[side])) mapOf(one['odoo_connection'])['id'],
}.length;

/// One kind of movement: what each side holds of it, and the difference between them.
class _Totals extends StatelessWidget {
  const _Totals(this.flow, {required this.open, required this.amounts, required this.several});

  final Json flow;
  final bool open;

  /// Whether this reader may see what the entries came to. Without that there is no difference to
  /// state either, and the page has said so once.
  final bool amounts;
  final bool Function(String side) several;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    List<Widget> side(String which) {
      final who = strings('legal.crossBorder.ledger.$which');
      final totals = rowsOf(flow[which]);

      return [
        if (totals.isEmpty)
          FigureRow(
            start: Text(who, style: small),
            // A side that names nobody is not a side with nothing.
            end: Text(
              flow[which] == null
                  ? strings('legal.crossBorder.supply.notSaid')
                  : strings('legal.crossBorder.ledger.nothing'),
              style: small,
            ),
          ),
        for (final one in totals)
          FigureRow(
            start: ProseText(
              several(which) ? '$who (${named(mapOf(one['odoo_connection'])['name'])})' : who,
              style: small,
            ),
            end: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                if (figureOf(one['recorded']) case final recorded?) MetricText(recorded),
                Text(
                  strings.plural('legal.crossBorder.ledger.is', (one['count'] as num).toInt()),
                  style: small,
                ),
              ],
            ),
          ),
      ];
    }

    return PanelRow(
      children: [
        Text(
          strings('legal.crossBorder.ledger.flow.${flow['flow']}'),
          style: theme.textTheme.bodyLarge,
        ),
        ...side('ours'),
        if (open) ...side('theirs'),
        for (final one in amounts ? rowsOf(flow['differences']) : const <Json>[])
          FigureRow(
            start: Text(
              strings('legal.crossBorder.ledger.difference'),
              style: small?.copyWith(fontWeight: FontWeight.w600),
            ),
            end: MetricText(
              Metric.from(mapOf(one['difference'])),
              style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
            ),
          ),
      ],
    );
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
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final (here, there) = row['ours'] == null ? ('theirs', 'ours') : ('ours', 'theirs');
    final ends = row[there] != null
        ? const <Json>[]
        : [
            for (final one in among)
              if (one['flow'] == row['flow'] && one[here] == null && one[there] != null) one,
          ];

    return PanelRow(
      children: [
        Text(
          strings('legal.crossBorder.ledger.flow.${row['flow']}'),
          style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
        ),
        for (final side in ['ours', if (open) 'theirs']) ..._side(context, side),
        for (final why in listOf(row['why']))
          ProseText(
            strings('legal.crossBorder.ledger.why.$why'),
            style: theme.textTheme.bodyMedium,
          ),
        if (row['basis'] != null)
          Text(strings('legal.crossBorder.ledger.basis.${row['basis']}'), style: small),
        if (mayPair)
          ActRow([
            if (ends.isNotEmpty) acts.pair(party, row, ends),
            if (row['link_id'] != null) acts.unpair(party, row),
          ]),
      ],
    );
  }

  /// Whose it is and what it came to on one line, so that the two amounts stand one over the other,
  /// and under it which entry it is.
  List<Widget> _side(BuildContext context, String side) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final entry = mapOrNull(row[side]);
    final which = entry == null
        ? null
        : ProseText(
            together(strings, [
              isolated('${entry['name']}'),
              formatsOf(context).date('${entry['on']}'),
            ]),
            style: theme.textTheme.bodyMedium,
          );
    final amount = switch (figureOf(entry?['amount'])) {
      final amount? => MetricText(amount),
      null => const SizedBox.shrink(),
    };

    return [
      if (open)
        FigureRow(
          start: Text(strings('legal.crossBorder.ledger.$side'), style: theme.textTheme.bodySmall),
          end: entry == null
              ? Text(
                  // Without a reason against it the other side was never looked in.
                  strings(
                    listOf(row['why']).isEmpty
                        ? 'legal.crossBorder.supply.notSaid'
                        : 'legal.crossBorder.ledger.notThere',
                  ),
                  style: theme.textTheme.bodyMedium,
                )
              : amount,
        ),
      if (which != null) open ? which : FigureRow(start: which, end: amount),
      if (entry != null && entry['state'] != 'posted')
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StateChip(
            strings('legal.crossBorder.ledger.state.${entry['state']}'),
            Signal.warning,
          ),
        ),
    ];
  }
}
