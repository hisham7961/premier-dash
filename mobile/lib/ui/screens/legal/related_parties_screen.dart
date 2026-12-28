/// Who is related to this entity, why, and what was done with them in the period.
///
/// Somebody declared each of them. A name that looks alike relates nobody, and an empty register is
/// not a finding that there is nobody to declare.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'crossing_screen.dart';
import 'dated_records.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'party_acts.dart';
import 'related_party_screen.dart';

class RelatedPartiesScreen extends StatelessWidget {
  const RelatedPartiesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.crossBorder,
    page: 'legal.related-parties',
    title: Strings.of(context)('legal.crossBorder.tabs.parties'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    regions: (context, subject) => [
      AsyncSection<Json>(
        load: () => CrossBorderRepository(auth.api, subject.entityId).parties(subject.period.span),
        panel: true,
        rows: 5,
        builder: (context, answer) => _Register(
          answer,
          auth: auth,
          filters: filters,
          entity: subject.entityId,
          period: subject.period,
        ),
      ),
    ],
  );
}

class _Register extends StatelessWidget {
  const _Register(
    this.answer, {
    required this.auth,
    required this.filters,
    required this.entity,
    required this.period,
  });

  final Json answer;
  final AuthController auth;
  final FiltersController filters;
  final int entity;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final acts = PartyActs(context, auth, entity);
    final mayWrite = auth.may('legal.manage_entities');
    final meta = mapOf(answer['meta']);
    final parties = rowsOf(answer['data']);
    final proposals = rowsOf(meta['proposals']);
    final open = parties.where((one) => one['is_confirmed'] != true).length;
    String said(String key) => strings('legal.crossBorder.party.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: said('lead'),
          metric: counted(parties.length),
          kind: MetricKind.count,
          scope: [
            if (open > 0)
              ProseText(strings.plural('legal.crossBorder.party.unconfirmed', open), style: small),
            ProseText(inLanguage(strings, meta['note'], meta['note_ar']) ?? '', style: small),
          ],
        ),
        Panel(
          title: said('register'),
          rows: [
            if (parties.isEmpty) NothingYet(said('none')),
            for (final party in parties)
              _Party(
                party,
                isRead: withoutBooks(meta) == null,
                onTap: () => openAndReturn(
                  context,
                  RelatedPartyScreen(
                    auth: auth,
                    entity: entity,
                    period: period,
                    id: idOf(party['id']),
                  ),
                ),
              ),
          ],
          foot: mayWrite
              ? ActRow([acts.declare()], done: (_) => SectionedPage.refresh(context))
              : null,
        ),
        if (proposals.isNotEmpty)
          Panel(
            title: strings('legal.crossBorder.supply.proposals'),
            note: strings('legal.crossBorder.supply.proposalsNote'),
            rows: [
              for (final one in proposals)
                PanelRow(
                  children: [
                    DatedRecord(
                      one,
                      says: partyName(strings, one),
                      note: strings('legal.crossBorder.party.basis.${one['basis']}'),
                      acts: [
                        if (mayWrite) ...[acts.confirm(one, proposed: true), acts.refuse(one)],
                      ],
                      done: (_) => SectionedPage.refresh(context),
                    ),
                  ],
                ),
            ],
          ),
        AsyncSection<Json>(
          load: CrossBorderRepository(auth.api, entity).links,
          builder: (context, links) =>
              _Links(links, acts: acts, auth: auth, filters: filters, mayAsk: mayWrite),
        ),
        if (parties.isNotEmpty)
          _Dealings(
            parties: meta['names_withheld'] == true ? const [] : parties,
            auth: auth,
            entity: entity,
            period: period,
          ),
      ],
    );
  }
}

class _Party extends StatelessWidget {
  const _Party(this.party, {required this.isRead, required this.onTap});

  final Json party;

  /// Whether there are books that could name it. Where there are none, what was done is not known.
  final bool isRead;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final (:words, :signal) = provenanceOf(strings, party);
    final done = [
      for (final flow in flows) ...rowsOf(party['dealings']).where((one) => one['flow'] == flow),
    ];

    return RecordRow(
      title: partyName(strings, party),
      quiet: party['name'] == null,
      end: StateChip(words, signal),
      lines: [
        inTurn([
          strings('legal.crossBorder.party.basis.${party['basis']}'),
          named(party['basis_note']),
        ]),
        periodOf(context, party),
        if (done.isEmpty)
          isRead
              ? strings('legal.crossBorder.party.nothingDone')
              : '${strings('legal.crossBorder.party.done')}: ${strings('legal.crossBorder.supply.notSaid')}',
      ],
      onTap: onTap,
      children: [
        for (final one in done)
          FigureRow(
            start: Text(strings('legal.crossBorder.flow.${one['flow']}'), style: small),
            end: switch (figureOf(one['amount'])) {
              final amount? => MetricText(amount),
              null => Text(
                strings.plural('legal.crossBorder.ledger.is', (one['count'] as num).toInt()),
                style: small,
              ),
            },
          ),
      ],
    );
  }
}

/// The links between the owner's entities, and the step each is waiting for. It takes two people to
/// put one in force and one person to take it back.
class _Links extends StatelessWidget {
  const _Links(
    this.answer, {
    required this.acts,
    required this.auth,
    required this.filters,
    required this.mayAsk,
  });

  final Json answer;
  final PartyActs acts;
  final AuthController auth;
  final FiltersController filters;
  final bool mayAsk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final links = rowsOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final mayApprove = auth.may('legal.approve_actions');
    Future<void> again(Object _) => SectionedPage.refresh(context);

    return Panel(
      title: strings('legal.crossBorder.link.title'),
      note: links.isEmpty ? null : inLanguage(strings, meta['note'], meta['note_ar']),
      rows: [
        if (links.isEmpty) NothingYet(strings('legal.crossBorder.link.none')),
        for (final link in links)
          RecordRow(
            title: strings('legal.crossBorder.link.between', {
              'one': isolated(nameOf(strings, rowsOf(link['entities']).first) ?? ''),
              'other': isolated(nameOf(strings, rowsOf(link['entities']).last) ?? ''),
            }),
            chips: [
              StateChip(
                strings('legal.crossBorder.link.state.${link['state']}'),
                linkSignal(link['state']),
              ),
            ],
            lines: [
              link['revoked_because'] == null
                  ? named(link['purpose'])
                  : strings('legal.crossBorder.link.revokedBecause', {
                      'why': named(link['revoked_because']),
                    }),
            ],
            children: [
              if (link['state'] == 'requested')
                ApprovalStep(
                  auth: auth,
                  filters: filters,
                  approval: mapOrNull(link['approval']),
                  may: mayApprove,
                  ask: acts.askLink(),
                  carryOut: acts.approveLink(link),
                  done: again,
                )
              else if (link['state'] == 'in_force' && mayApprove)
                ActRow([acts.revokeLink(link)], done: again),
            ],
          ),
      ],
      foot: mayAsk ? ActRow([acts.askLink()], done: again) : null,
    );
  }
}

class _Dealings extends StatelessWidget {
  const _Dealings({
    required this.parties,
    required this.auth,
    required this.entity,
    required this.period,
  });

  /// The parties the list can be narrowed to, and none where their names are kept from this reader.
  final List<Json> parties;
  final AuthController auth;
  final int entity;
  final FilingPeriod period;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return FindList(
      title: strings('legal.crossBorder.party.transactions'),
      ask: (query) =>
          CrossBorderRepository(auth.api, entity).transactions({...period.span, ...query}),
      filters: (_) => [
        if (parties.isNotEmpty)
          FormAsk.choice('party', strings('legal.crossBorder.party.name'), [
            for (final one in parties) ('${one['id']}', partyName(strings, one), null),
          ]),
        FormAsk.choice('flow', strings('legal.crossBorder.party.kind'), [
          for (final one in flows) (one, strings('legal.crossBorder.flow.$one'), null),
        ]),
      ],
      said: (name, value, _) => switch (name) {
        'party' => partyName(strings, parties.where((one) => '${one['id']}' == value).firstOrNull),
        'flow' => strings('legal.crossBorder.flow.$value'),
        _ => null,
      },
      none: (_) => strings('legal.crossBorder.party.noTransactions'),
      whyNone: (meta) => withoutBooks(meta) == null ? null : ofItsBooks(strings, meta),
      notes: (meta) => [
        if (withoutBooks(meta) == null) ?ofItsBooks(strings, meta),
        if (meta['names_withheld'] == true) strings('legal.shared.namesWithheld'),
        if (meta['amounts_withheld'] == true) strings('legal.shared.amountsWithheld'),
      ],
      row: (row, meta) => RecordRow(
        title: isolated('${row['name']}'),
        end: switch (figureOf(row['amount'])) {
          final amount? => MetricText(amount),
          null => null,
        },
        lines: [
          if (meta['names_withheld'] != true) partyName(strings, row['party']),
          inTurn([
            together(strings, [
              strings('legal.crossBorder.flow.${row['flow']}'),
              formats.date('${row['on']}'),
              if (row['reference'] != null) isolated('${row['reference']}'),
            ]),
            if (row['reverses'] == true) strings('legal.crossBorder.party.reverses'),
          ]),
        ],
        // A payment is not a supply, so nothing crossed a border with it.
        onTap: row['what'] != 'document'
            ? null
            : () => openAndReturn(
                context,
                CrossingScreen(auth: auth, entity: entity, about: 'documents', id: idOf(row['id'])),
              ),
      ),
    );
  }
}
