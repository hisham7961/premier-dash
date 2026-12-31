/// Market gaps: what is asked for and not served well, what we could offer, on which evidence, and what
/// speaks against it at the same size.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../know/brands_drawn.dart' show leading;
import '../parts/coded.dart';
import '../parts/decide.dart';
import '../parts/former.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show EvidenceList;
import '../parts/words.dart' show PartsBelow;
import 'gaps_drawn.dart';
import 'market_desk.dart';
import 'markets_screens.dart' show typed;

class GapsScreen extends StatelessWidget {
  const GapsScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `of` names the market in the address: the frame has a filter of its own by the name of `market`.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => MarketListsPage(
    page: 'strategy.gaps',
    auth: auth,
    filters: filters,
    parts: (context, desk) => [_Gaps(desk, start: start)],
  );
}

class _Gaps extends StatefulWidget {
  const _Gaps(this.desk, {required this.start});

  final MarketDesk desk;
  final Map<String, String> start;

  @override
  State<_Gaps> createState() => _GapsState();
}

class _GapsState extends State<_Gaps> {
  /// What the market of the link is called, where the choices leave it out and its gaps name it.
  String? _linked;

  MarketDesk get _desk => widget.desk;

  /// The market of the link. What is no number is none.
  String? get _of => int.tryParse(widget.start['of'] ?? '')?.toString();

  List<(String, String, String?)> get _markets =>
      _desk.withLinked(_desk.markets, _of, name: _linked);

  Future<Json> _ask(Map<String, String> filters, int page) async {
    final answer = await _desk.repository.gaps(filters, page);
    final own = [
      for (final one in rowsOf(answer['data']))
        if (mapOrNull(one['market']) case final market? when '${market['id']}' == _of) market,
    ].firstOrNull;
    if (mounted && own != null) setState(() => _linked = _desk.name(own));

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final desk = _desk;

    return CenterList(
      title: '',
      search: desk.t('gaps.search'),
      start: widget.start,
      filters: [
        if (_markets.isNotEmpty) FormAsk.choice('of', desk.t('form.market'), _markets),
        FormAsk.choice('state', desk.t('entries.state'), desk.options('gap_states')),
        FormAsk.choice('kind', desk.t('form.gapKind'), desk.options('gap_kinds')),
        if (desk.offersWith(widget.start['offer']) case final offers when offers.isNotEmpty)
          FormAsk.choice('offer', desk.t('form.offer'), offers),
      ],
      ask: _ask,
      counted: (_, total) => desk.many('market.gaps', total),
      none: (_, {required isNarrowed}) =>
          nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: desk.t('gaps.none')),
      act: desk.mayJudge ? ActBar(firm: false, first: _enter(desk)) : null,
      firstStep: (_) => desk.mayJudge ? ActBar(first: _enter(desk)) : const SizedBox.shrink(),
      notes: (answer) => [
        desk.t('gaps.note'),
        if (mapOf(answer['meta'])['withheld'] == true)
          desk.strings('strategy.parts.region.withheld'),
      ],
      row: (one) => GapRow(one, desk: desk, said: const {}),
      leads: (context, rows, about) => _pieces(
        context,
        rows,
        about.line(),
        isWhole: about.meta['total'] == rows.length,
        narrow: (kind) => about.narrow({...about.filters, 'kind': kind}),
      ),
    );
  }

  /// Every kind of gap in its lane leads, and the first nobody has judged waits beside it. Under the one line of the list
  /// the gaps stand by their kind, which says once what all of them share.
  Widget _pieces(
    BuildContext context,
    List<Json> rows,
    Widget line, {
    required bool isWhole,
    required void Function(String kind) narrow,
  }) {
    final desk = _desk;
    final kinds = gapsByKind(rows);
    final waiting = rows.where((one) => wordOf(one['state']) == 'suggested').firstOrNull;

    return PartsBelow(spacing: Space.two, [
      if (rows.isNotEmpty)
        leading(
          context,
          (grip) => GapLanes(kinds, desk: desk, isWhole: isWhole, onKind: narrow, grip: grip),
          waiting == null ? null : (grip) => FirstGap(waiting, desk: desk, grip: grip),
        ),
      line,
      for (final some in kinds.values) GapsOfKind(some, desk: desk),
    ]);
  }

  PageAct _enter(MarketDesk desk) => askingAct(
    desk.t('gaps.enter'),
    title: desk.t('form.enterGap'),
    body: desk.t('form.enterGapBody'),
    action: desk.t('form.enterGapDo'),
    said: desk.t('form.enterGapDone'),
    held: {'market_id': ?_of},
    asks: (_) => [
      FormAsk.choice(
        'kind',
        desk.t('form.gapKind'),
        desk.options('gap_kinds', only: desk.choices['gap_kinds_by_hand']),
        required: true,
      ),
      FormAsk.words('subject', desk.t('form.gapSubject'), required: true),
      if (_markets.isNotEmpty) FormAsk.choice('market_id', desk.t('form.market'), _markets),
      if (desk.offers.isNotEmpty) FormAsk.choice('offer_key', desk.t('form.offer'), desk.offers),
      FormAsk.words(
        'asked',
        desk.t('form.asked'),
        hint: desk.t('form.askedHint'),
        lines: 3,
        required: true,
      ),
      FormAsk.words('offered', desk.t('form.offered'), lines: 2),
      FormAsk.words('could', desk.t('form.could'), lines: 2),
      FormAsk.words('against', desk.t('form.against'), hint: desk.t('form.againstHint'), lines: 2),
    ],
    send: (answers) async {
      await desk.repository.enterGap({
        for (final key in const [
          'kind',
          'subject',
          'offer_key',
          'asked',
          'offered',
          'could',
          'against',
        ])
          key: ?typed(answers[key]),
        'market_id': ?int.tryParse('${answers['market_id']}'),
      });

      return null;
    },
  );
}

class GapScreen extends StatelessWidget {
  const GapScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  static const _sides = ['asked', 'offered', 'could', 'against'];

  @override
  Widget build(BuildContext context) => MarketRecordPage(
    page: 'strategy.gaps',
    auth: auth,
    filters: filters,
    load: (repository) => repository.gap(id),
    parts: (context, desk, one) {
      final state = wordOf(one['state']);
      final offer = mapOrNull(one['offer']);
      final facts = <(String, String?)>[
        (
          desk.t('form.offer'),
          offer == null ? null : named(nameOf(desk.strings, offer) ?? desk.offer(offer['key'])),
        ),
        (desk.t('gap.foundBy'), desk.label(one['found_by'])),
        (
          desk.t('gap.seen'),
          desk.t('gap.seenFrom', {
            'from': desk.day(one['first_seen_on']),
            'to': desk.day(one['last_seen_on']),
          }),
        ),
        (desk.t('gap.decided'), desk.byAndAt(one['decided_by'], one['decided_at'])),
        (
          desk.strings('strategy.parts.decision.reason'),
          one['decided_because'] == null ? null : named(one['decided_because']),
        ),
        (desk.t('form.note'), one['note'] == null ? null : named(one['note'])),
      ];

      return [
        SectionCard(
          title: isolated(gapName(desk, one)),
          subtitle: desk.label(one['kind']),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              Align(alignment: AlignmentDirectional.centerStart, child: desk.state(one['state'])),
              if (mapOrNull(one['confidence']) case final sure?) ConfidenceNote(sure),
              FormerAnswers(one['answered_before']),
              if (desk.mayJudge)
                ActBar(
                  first: state == 'confirmed'
                      ? null
                      : PageAct(desk.t('gap.confirm'), (_) async {
                          await desk.repository.decideGap(id, 'confirmed');

                          return desk.t('gap.isConfirmed');
                        }),
                  others: [
                    if (state != 'set_aside')
                      askingAct(
                        desk.t('market.setAside'),
                        title: desk.t('gap.setAsideTitle'),
                        about: isolated(gapName(desk, one)),
                        said: desk.t('gap.isSetAside'),
                        reason: true,
                        send: (answers) async {
                          await desk.repository.decideGap(
                            id,
                            'set_aside',
                            because: answers['reason'],
                          );

                          return null;
                        },
                      ),
                  ],
                ),
            ],
          ),
        ),
        for (final side in _sides)
          SectionCard(
            title: desk.t('gap.$side'),
            child: sentencesOf(desk.strings, one[side]).isEmpty
                ? ProseText(desk.t('gap.${side}Unknown'))
                : SaidLines(one[side]),
          ),
        EvidenceList(mapOrNull(one['evidence'])),
        if (mapOrNull(one['market']) case final market?)
          RowsCard(
            title: desk.t('form.market'),
            rows: [
              RowTile(
                title: isolated(desk.name(market)),
                onTap: desk.tap(context, '/strategy/markets/${market['id']}'),
              ),
            ],
          ),
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (label, value) in facts)
                if (value != null && value.isNotEmpty) FactRow(label, value: value),
            ],
          ),
        ),
      ];
    },
  );
}
