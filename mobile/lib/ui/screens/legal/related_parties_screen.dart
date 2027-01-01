/// Who is related to this entity, why, and what was done with them in the period.
///
/// Somebody declared each of them. A name that looks alike relates nobody, and an empty register is
/// not a finding that there is nobody to declare.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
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
    final acts = PartyActs(context, auth, entity);
    final mayWrite = auth.may('legal.manage_entities');
    final meta = mapOf(answer['meta']);
    final parties = rowsOf(answer['data']);
    final waiting = [
      for (final one in rowsOf(meta['proposals'])) (one, true),
      for (final one in parties)
        if (one['is_confirmed'] != true) (one, false),
    ];
    Widget lead([Cuts? grip]) => _Dealt(
      parties,
      meta: meta,
      grip: grip,
      act: mayWrite ? acts.declare() : null,
      onOpen: (party) => openAndReturn(
        context,
        RelatedPartyScreen(auth: auth, entity: entity, period: period, id: idOf(party['id'])),
      ),
    );
    Widget unchecked([Cuts? grip]) =>
        _Unchecked(waiting, acts: acts, mayWrite: mayWrite, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (waiting.isEmpty)
          lead()
        else if (Gripping.isFor(context))
          Gripping(above: lead, below: unchecked)
        else ...[
          lead(),
          unchecked(),
        ],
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

/// What was done in one kind of movement, where this reader may see it.
Decimal? _amountOf(Json one) => figureOf(one['amount'])?.decimal;

/// Every party by its name, why it is one, and what was done with it in the period as bars on one scale.
class _Dealt extends StatelessWidget {
  const _Dealt(this.parties, {required this.meta, required this.onOpen, this.act, this.grip});

  final List<Json> parties;
  final Json meta;
  final void Function(Json party) onOpen;
  final RecordAct? act;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.party.$key');
    // Bars are held against each other only in one currency.
    final most = <String, double>{};
    for (final party in parties) {
      for (final one in rowsOf(party['dealings'])) {
        final (currency, amount) = ('${one['currency']}', double.tryParse('${_amountOf(one)}'));
        if (amount != null && amount.abs() > (most[currency] ?? 0)) most[currency] = amount.abs();
      }
    }

    // What holds for each of several of them is said once under them.
    final isNothingDone =
        parties.length > 1 && parties.every((party) => rowsOf(party['dealings']).isEmpty);

    final isBare = parties.every((party) => rowsOf(party['dealings']).isEmpty);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              said('lead'),
              beside: parties.isEmpty || isBare
                  ? null
                  : Text(
                      formatsOf(context).count(parties.length),
                      style: FigureSize.head.style(context),
                    ),
            ),
            // With no dealings to draw, how many there are leads, with a mark for each by whether it was checked.
            if (isBare && parties.isNotEmpty) ...[
              Text(formatsOf(context).count(parties.length), style: FigureSize.hero.style(context)),
              AskedMarks(isLead: true, [
                for (final party in parties)
                  party['is_confirmed'] == true ? Asked.held : Asked.unchecked,
              ]),
            ],
            if (parties.isEmpty)
              Text(
                said('none'),
                style: context.type.headlineMedium?.copyWith(fontSize: TypeStep.four, height: 1.4),
              ),
            ShortList(first: 4, [
              for (final party in parties)
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.four),
                  child: _Party(
                    party,
                    isRead: withoutBooks(meta) == null,
                    isDoneSaid: isNothingDone,
                    // Whoever may check it finds it on the signal below, and nobody else has a row for it there.
                    isToldUnchecked: act == null && party['is_confirmed'] != true,
                    most: most,
                    onTap: () => onOpen(party),
                  ),
                ),
            ]),
            if (isNothingDone)
              ProseText(
                withoutBooks(meta) == null
                    ? '${said('done')}: ${amidLine(said('nothingDone'))}'
                    : '${said('done')}: ${strings('legal.crossBorder.supply.notSaid')}',
                style: context.type.bodySmall,
              ),
            // Nobody is found here by a name that looks alike: who is on the list was put there by somebody.
            if (inLanguage(strings, meta['note'], meta['note_ar']) case final note?)
              ProseText(note, style: context.type.bodySmall),
            AboveGrip(
              grip,
              child: act == null
                  ? null
                  : ActRow([act], done: (_) => SectionedPage.refresh(context)),
            ),
          ],
        ),
      ),
    );
  }
}

class _Party extends StatelessWidget {
  const _Party(
    this.party, {
    required this.isRead,
    required this.isDoneSaid,
    required this.isToldUnchecked,
    required this.most,
    required this.onTap,
  });

  final Json party;

  /// Whether there are books that could name it. Where there are none, what was done is not known.
  final bool isRead;

  /// Whether it is said under all of them that nothing was done with any.
  final bool isDoneSaid;

  /// Whether it is said here that nobody checked it.
  final bool isToldUnchecked;

  /// The largest of all amounts, by its currency.
  final Map<String, double> most;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final done = [
      for (final flow in flows) ...rowsOf(party['dealings']).where((one) => one['flow'] == flow),
    ];
    final counted = [
      for (final one in done)
        if (_amountOf(one) != null) one,
    ];
    String what(Json one) => strings('legal.crossBorder.flow.${one['flow']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        EntryRow(
          name: partyName(strings, party),
          about: [
            together(strings, [
              strings('legal.crossBorder.party.basis.${party['basis']}'),
              if (party['basis_note'] != null) named(party['basis_note']),
              amidLine(periodOf(context, party)),
            ]),
            if (done.isEmpty && !isDoneSaid)
              isRead
                  ? strings('legal.crossBorder.party.nothingDone')
                  : '${strings('legal.crossBorder.party.done')}: ${strings('legal.crossBorder.supply.notSaid')}',
          ].join('\n'),
          state: isToldUnchecked
              ? NewsMark(provenanceOf(strings, party).words, news: News.watch)
              : null,
          goesOn: true,
          onTap: onTap,
        ),
        for (final currency in {for (final one in counted) '${one['currency']}'})
          Bars(
            [
              for (final one in counted)
                if ('${one['currency']}' == currency)
                  Bar(what(one), _amountOf(one), news: _hueOf(one, context.hues).hue),
            ],
            most: most[currency],
            measure: Measure(
              currency: currency,
              decimals: (mapOf(counted.first['amount'])['decimals'] as num?)?.toInt(),
            ),
          ),
        for (final one in done)
          if (!counted.contains(one))
            Text(
              '${what(one)}: ${strings.plural('legal.crossBorder.ledger.is', (one['count'] as num).toInt())}',
              style: quiet,
            ),
      ],
    );
  }

  /// What was sold, what came in, and what went out.
  static HueStep _hueOf(Json one, Spectrum hues) => switch (one['flow']) {
    'sold' => hues.violet,
    'received' => hues.azure,
    _ => hues.coral,
  };
}

/// Whom somebody named as related and nobody checked, and whom the platform only suggests, each with its answer.
class _Unchecked extends StatelessWidget {
  const _Unchecked(this.waiting, {required this.acts, required this.mayWrite, this.grip});

  /// Each with whether it is only suggested. Never empty.
  final List<(Json, bool)> waiting;
  final PartyActs acts;
  final bool mayWrite;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: mayWrite ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final open = waiting.where((one) => !one.$2).length;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.crossBorder.party.toCheck'))),
            if (open > 0)
              ProseText(
                strings.plural('legal.crossBorder.party.unconfirmed', open),
                style: context.type.bodyMedium,
              ),
            if (open < waiting.length)
              ProseText(
                strings('legal.crossBorder.supply.proposalsNote'),
                style: context.type.bodyMedium,
              ),
            ShortList(first: 3, [
              for (final (index, (party, isProposed)) in waiting.indexed)
                if (mayWrite || isProposed)
                  Padding(
                    // Each answer belongs to the name over it: the next name keeps clear of it.
                    padding: EdgeInsets.only(top: index == 0 ? Space.two : Space.five),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        NameText(partyName(strings, party), style: context.type.titleMedium),
                        Text(
                          // Whoever is on the register stands above with why it is one and since when.
                          inTurn([
                            provenanceOf(strings, party).words,
                            if (isProposed)
                              together(strings, [
                                strings('legal.crossBorder.party.basis.${party['basis']}'),
                                amidLine(periodOf(context, party)),
                              ]),
                          ]),
                          style: context.type.bodySmall,
                        ),
                        if (mayWrite)
                          ActRow([
                            index == 0
                                ? acts.confirm(party, proposed: isProposed).leading
                                : acts.confirm(party, proposed: isProposed),
                            if (isProposed) acts.refuse(party),
                          ], done: (_) => SectionedPage.refresh(context)),
                      ],
                    ),
                  ),
            ]),
          ],
        );
      },
    ),
  );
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

    return RowPanel(
      title: strings('legal.crossBorder.link.title'),
      about: links.isEmpty ? null : inLanguage(strings, meta['note'], meta['note_ar']),
      foot: mayAsk ? ActRow([acts.askLink()], done: again) : null,
      children: [
        if (links.isEmpty)
          ProseText(strings('legal.crossBorder.link.none'), style: context.type.bodyMedium),
        for (final link in links)
          EntryRow(
            name: strings('legal.crossBorder.link.between', {
              'one': isolated(nameOf(strings, rowsOf(link['entities']).first) ?? ''),
              'other': isolated(nameOf(strings, rowsOf(link['entities']).last) ?? ''),
            }),
            about: link['revoked_because'] == null
                ? together(strings, [
                    if (link['state'] == 'in_force')
                      strings('legal.crossBorder.link.state.in_force'),
                    named(link['purpose']),
                  ])
                : strings('legal.crossBorder.link.revokedBecause', {
                    'why': named(link['revoked_because']),
                  }),
            state: link['state'] == 'in_force'
                ? null
                : NewsMark(
                    strings('legal.crossBorder.link.state.${link['state']}'),
                    news: link['state'] == 'requested' ? News.watch : News.calm,
                  ),
            beneath: link['state'] == 'requested'
                ? ApprovalStep(
                    auth: auth,
                    filters: filters,
                    approval: mapOrNull(link['approval']),
                    may: mayApprove,
                    ask: acts.askLink(),
                    carryOut: acts.approveLink(link),
                    done: again,
                  )
                : link['state'] == 'in_force' && mayApprove
                ? ActRow([acts.revokeLink(link)], done: again)
                : null,
          ),
      ],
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
      row: (row, meta) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: Space.four),
        child: EntryRow(
          name: isolated('${row['name']}'),
          figure: switch (figureOf(row['amount'])) {
            final amount? => Figure(amount),
            null => null,
          },
          about: together(strings, [
            strings('legal.crossBorder.flow.${row['flow']}'),
            formats.date('${row['on']}'),
            if (row['reference'] != null) isolated('${row['reference']}'),
            if (meta['names_withheld'] != true && parties.length > 1)
              partyName(strings, row['party']),
          ]),
          state: row['reverses'] == true
              ? NewsMark(strings('legal.crossBorder.party.reverses'), news: News.calm)
              : null,
          goesOn: row['what'] == 'document',
          // A payment is not a supply, so nothing crossed a border with it.
          onTap: row['what'] != 'document'
              ? null
              : () => openAndReturn(
                  context,
                  CrossingScreen(
                    auth: auth,
                    entity: entity,
                    about: 'documents',
                    id: idOf(row['id']),
                  ),
                ),
        ),
      ),
    );
  }
}
