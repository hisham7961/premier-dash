/// Market gaps: what is asked for and not served well, what we could offer, on which evidence, and what
/// speaks against it at the same size.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/decide.dart';
import '../parts/listing.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show EvidenceList;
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
    parts: (context, desk) => [
      ProseText(desk.t('gaps.subtitle')),
      if (desk.mayJudge) ActBar(firm: false, first: _enter(desk)),
      CenterList(
        title: desk.t('gaps.title'),
        search: desk.t('gaps.search'),
        start: start,
        filters: [
          if (desk.markets.isNotEmpty) FormAsk.choice('of', desk.t('form.market'), desk.markets),
          FormAsk.choice('state', desk.t('entries.state'), desk.options('gap_states')),
          FormAsk.choice('kind', desk.t('form.gapKind'), desk.options('gap_kinds')),
          if (desk.offers.isNotEmpty) FormAsk.choice('offer', desk.t('form.offer'), desk.offers),
        ],
        ask: desk.repository.gaps,
        none: (_, {required isNarrowed}) =>
            nothingHere(desk.strings, isNarrowed: isNarrowed, otherwise: desk.t('gaps.none')),
        notes: (answer) => [
          desk.t('gaps.note'),
          if (mapOf(answer['meta'])['withheld'] == true)
            desk.strings('strategy.parts.region.withheld'),
        ],
        row: (one) => _row(context, desk, one),
      ),
    ],
  );

  Widget _row(BuildContext context, MarketDesk desk, Json one) {
    String first(String side) =>
        sentencesOf(desk.strings, one[side]).firstOrNull ?? desk.t('gap.${side}Unknown');

    return RowTile(
      title: isolated(gapName(desk, one)),
      chips: [desk.state(one['state'])],
      lines: [
        desk.formats.facts([
          desk.label(one['kind']),
          if (one['market'] != null) desk.name(one['market']),
        ]),
        desk.t('phone.says', {'name': desk.t('gap.asked'), 'value': first('asked')}),
        // What speaks against it stands in the list as well, as large as what speaks for it.
        desk.t('phone.says', {'name': desk.t('gap.against'), 'value': first('against')}),
        desk.t('phone.says', {
          'name': desk.t('gaps.lastSeen'),
          'value': desk.day(one['last_seen_on']),
        }),
      ],
      onTap: desk.tap(context, '/strategy/gaps?gap=${one['id']}'),
    );
  }

  PageAct _enter(MarketDesk desk) => askingAct(
    desk.t('gaps.enter'),
    title: desk.t('form.enterGap'),
    body: desk.t('form.enterGapBody'),
    action: desk.t('form.enterGapDo'),
    said: desk.t('form.enterGapDone'),
    held: {if (int.tryParse(start['of'] ?? '') != null) 'market_id': start['of']},
    asks: (_) => [
      FormAsk.choice(
        'kind',
        desk.t('form.gapKind'),
        desk.options('gap_kinds', only: desk.choices['gap_kinds_by_hand']),
        required: true,
      ),
      FormAsk.words('subject', desk.t('form.gapSubject'), required: true),
      if (desk.markets.isNotEmpty) FormAsk.choice('market_id', desk.t('form.market'), desk.markets),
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

String gapName(MarketDesk desk, Json one) =>
    inLanguage(desk.strings, one['subject'], one['subject_ar']) ?? '';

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
