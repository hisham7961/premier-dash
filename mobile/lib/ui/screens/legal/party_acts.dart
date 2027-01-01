/// Who is related to an entity, what is known about them, which rows of two ledgers are one
/// movement, and the links that let two of the owner's entities be read side by side.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'dated_records.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';

class PartyActs {
  PartyActs(BuildContext context, this.auth, this.entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = CrossBorderRepository(auth.api, entity);

  final AuthController auth;
  final int entity;
  final Strings strings;
  final Asking asking;
  final CrossBorderRepository api;

  String _party(String key) => strings('legal.crossBorder.party.$key');
  String _link(String key) => strings('legal.crossBorder.link.$key');
  String _ledger(String key) => strings('legal.crossBorder.ledger.$key');

  FormAsk get _against => FormAsk.words(
    'checked_against',
    strings('legal.shared.checkedAgainst'),
    hint: strings('legal.industries.form.againstHint'),
  );
  FormAsk get _since =>
      FormAsk.day('effective_from', strings('legal.crossBorder.supply.since'), required: true);

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  /// Every entity of the owner this person holds, and not only those of the companies selected.
  Future<List<Choice>> _entities() async => [
    for (final one in rowsOf(mapOf((await api.links())['meta'])['entities']))
      ('${one['id']}', nameOf(strings, one) ?? '', null),
  ];

  // ─── The register ───

  /// [held] is the entry a correction takes the place of.
  RecordAct declare([Json? held]) => RecordAct.asking(
    _party(held == null ? 'declare' : 'correct'),
    () => ReadySheet<List<Choice>>(
      load: _entities,
      builder: (context, entities) {
        final contact = mapOrNull(held?['counterparty']);

        return AskSheet(
          title: _party(held == null ? 'declare' : 'correct'),
          body: _party('declareIntro'),
          action: strings('app.save'),
          // Who it is, by which contact its dealings are known, why and since when. The rest can follow.
          mayWait: const {
            'counterparty_legal_entity_id',
            'basis_note',
            'legal_document_id',
            'checked_against',
          },
          held: {
            'effective_from': held?['effective_from'] ?? today,
            for (final name in const ['name', 'basis', 'basis_note']) name: held?[name],
            if (contact != null) 'partner_id': ('${contact['id']}', '${contact['name']}', null),
            'counterparty_legal_entity_id': entities
                .where((one) => one.$1 == '${mapOf(held?['entity'])['id']}')
                .firstOrNull,
            if (held?['legal_document_id'] case final paper?)
              'legal_document_id': ('$paper', strings('legal.crossBorder.agreement.onFile'), null),
          },
          asks: (_) => [
            FormAsk.words('name', _party('theirName'), required: true),
            // A contact is found by name, so only somebody who may see the names is asked for one.
            if (auth.may('legal.view_sensitive_parties'))
              pickAsk(
                'partner_id',
                _party('contact'),
                hint: _party('contactHint'),
                search: (words) async => words.length < 2
                    ? const []
                    : [
                        for (final row in await api.counterparties(words))
                          (
                            '${row['id']}',
                            '${row['name']}',
                            countryName(strings, row['country_code']),
                          ),
                      ],
              ),
            pickAsk(
              'counterparty_legal_entity_id',
              _party('entity'),
              choices: [
                for (final one in entities)
                  if (one.$1 != '$entity') one,
              ],
            ),
            FormAsk.choice(
              'basis',
              _party('why'),
              asking.named(partyBases, 'legal.crossBorder.party.basis'),
              required: true,
            ),
            _since,
            FormAsk.words('basis_note', _party('basisNote')),
            asking.paper(entity),
            _against,
          ],
          send: (body) =>
              _read(api.recordParty({...body, if (held != null) 'replaces_id': held['id']})),
        );
      },
    ),
  );

  RecordAct confirm(Json party, {bool proposed = false}) => RecordActs(strings).confirm(
    (body) => _read(api.confirmParty(idOf(party['id']), body)),
    proposed: proposed,
    about: partyName(strings, party),
  );
  RecordAct end(Json party) => RecordActs(
    strings,
  ).end((body) => _read(api.endParty(idOf(party['id']), body)), about: partyName(strings, party));
  RecordAct refuse(Json party) => RecordActs(strings).refuse(
    party,
    (body) => _read(api.endParty(idOf(party['id']), body)),
    about: partyName(strings, party),
  );

  /// Records one of the two things relief from a tax depends on.
  RecordAct learn(int party) => RecordAct.asking(
    _party('addFact'),
    () => AskSheet(
      title: _party('addFact'),
      body: _party('factsNote'),
      action: strings('app.save'),
      mayWait: const {'legal_document_id', 'checked_against'},
      held: {'effective_from': today, 'kind': partyFacts.first},
      asks: (answers) => [
        FormAsk.choice(
          'kind',
          strings('legal.shared.kind'),
          asking.named(partyFacts, 'legal.crossBorder.party.factKind'),
          required: true,
        ),
        if (answers['kind'] == 'beneficial_owner')
          yesNoAsk(strings, 'holds', _party('itsOwn'), required: true)
        else
          asking.country('country_code', required: true),
        _since,
        asking.paper(entity),
        _against,
      ],
      send: (body) => _read(api.recordFact(party, body)),
    ),
  );
  RecordAct confirmFact(int party, Json fact) => RecordActs(strings).confirm(
    (body) => _read(api.confirmFact(party, idOf(fact['id']), body)),
    about: isolated(partyFactText(strings, fact)),
  );
  RecordAct endFact(int party, Json fact) => RecordActs(strings).end(
    (body) => _read(api.endFact(party, idOf(fact['id']), body)),
    about: isolated(partyFactText(strings, fact)),
  );

  // ─── The two ledgers ───

  /// One entry in a line: its number, its day, and what it came to where that may be shown.
  String line(Json entry) => together(strings, [
    named(entry['name']),
    asking.formats.date('${entry['on']}'),
    amountText(strings, entry['amount']),
  ]);

  /// Says which of [ends], the entries of the same kind that miss the side [row] has, is its other
  /// end.
  RecordAct pair(int party, Json row, List<Json> ends) {
    final ours = mapOrNull(row['ours']);
    final (here, there) = ours == null ? ('theirs', 'ours') : ('ours', 'theirs');
    final mine = mapOf(row[here]);

    return RecordAct.asking(
      _ledger('pair'),
      () => AskSheet(
        title: _ledger('pairTitle'),
        body: '${_ledger('pairIntro')} ${line(mine)}',
        action: _ledger('pair'),
        asks: (_) => [
          pickAsk(
            'other',
            _ledger('otherEnd'),
            choices: [
              for (final one in ends) ('${mapOf(one[there])['id']}', line(mapOf(one[there])), null),
            ],
            required: true,
          ),
          FormAsk.words('note', strings('legal.shared.note')),
        ],
        send: (body) => _read(
          api.pair(party, {
            'what': mine['what'],
            here: mine['id'],
            there: body['other'],
            'note': ?body['note'],
          }),
        ),
      ),
    );
  }

  RecordAct unpair(int party, Json row) => RecordAct.asking(
    _ledger('unpair'),
    () => AskSheet(
      title: _ledger('unpair'),
      body: _ledger('unpairIntro'),
      action: _ledger('unpair'),
      send: (_) => _read(api.unpair(party, idOf(row['link_id']))),
    ),
    quiet: true,
  );

  // ─── Links between the owner's entities ───

  RecordAct askLink() => RecordAct.asking(
    _link('ask'),
    () => ReadySheet<List<Choice>>(
      load: _entities,
      builder: (context, entities) => AskSheet(
        title: _link('ask'),
        body: _link('askIntro'),
        action: strings('legal.shared.ask'),
        held: {'legal_entity_id': entities.where((one) => one.$1 == '$entity').firstOrNull},
        asks: (_) => [
          pickAsk('legal_entity_id', _link('one'), choices: entities, required: true),
          pickAsk(
            'counterparty_legal_entity_id',
            _link('other'),
            choices: entities,
            required: true,
          ),
          FormAsk.words('purpose', _link('purpose'), required: true),
        ],
        send: (body) => _read(api.askLink(body)),
      ),
    ),
  );

  RecordAct approveLink(Json link) => RecordAct.asking(
    _link('approve'),
    () => AskSheet(
      title: _link('approve'),
      body: _link('askIntro'),
      action: _link('approve'),
      send: (_) => _read(api.approveLink(idOf(link['id']), idOf(mapOf(link['approval'])['id']))),
    ),
    primary: true,
  );

  RecordAct revokeLink(Json link) => RecordAct.asking(
    _link('revoke'),
    () => AskSheet(
      title: _link('revoke'),
      about: strings('legal.crossBorder.link.between', {
        'one': isolated(nameOf(strings, rowsOf(link['entities']).first) ?? ''),
        'other': isolated(nameOf(strings, rowsOf(link['entities']).last) ?? ''),
      }),
      body: _link('revokeIntro'),
      action: _link('revoke'),
      danger: true,
      asks: (_) => [FormAsk.words('because', _link('because'), required: true)],
      send: (body) => _read(api.revokeLink(idOf(link['id']), body)),
    ),
    quiet: true,
  );
}
