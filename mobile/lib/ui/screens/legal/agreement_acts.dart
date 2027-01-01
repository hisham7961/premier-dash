/// What can be recorded about an agreement between related parties: its terms, what happened under
/// it, what proves it, and what is withheld when it is paid. Nothing is posted, invoiced or paid.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/cross_border_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'paper_pieces.dart';

/// Who it can be made with, and whose shares a lower rate may depend on.
typedef _Known = ({List<Choice> parties, List<Choice> holdings});

class AgreementActs {
  AgreementActs(BuildContext context, this.auth, this.entity)
    : strings = Strings.of(context),
      asking = Asking(context, auth),
      api = CrossBorderRepository(auth.api, entity);

  final AuthController auth;
  final int entity;
  final Strings strings;
  final Asking asking;
  final CrossBorderRepository api;

  String _said(String key) => strings('legal.crossBorder.agreement.$key');
  String _term(String key) => strings('legal.crossBorder.agreement.term.$key');

  Future<Object?> _read(Future<Json> answer) async {
    await answer;

    return true;
  }

  Future<List<Choice>> parties() async => [
    for (final party in rowsOf((await api.parties())['data']))
      ('${party['id']}', partyName(strings, party), null),
  ];

  Future<_Known> _known() async {
    final [parties as List<Choice>, entity as Json] = await Future.wait<Object?>([
      this.parties(),
      LegalRepository(auth.api).entity(this.entity),
    ]);

    return (
      parties: parties,
      holdings: [
        for (final fact in rowsOf(mapOf(entity['data'])['facts']))
          if (fact['fact_key'] == 'shareholder')
            (
              '${fact['id']}',
              fact['masked'] == true
                  ? strings('legal.shared.withheld')
                  : '${named(mapOf(fact['value'])['name'])} (${percentText(mapOf(fact['value'])['percentage'])})',
              null,
            ),
      ],
    );
  }

  /// What an agreement holds without: its last day, its words, and days that may still come.
  static const _mayWait = {'effective_to', 'payable_on', 'covers', 'drawn_on'};

  List<FormAsk> _terms(Object? kind, Json answers, _Known known, {bool isNamed = true}) {
    final priced = kind == 'management_fee' || kind == 'royalty';

    return [
      if (isNamed) FormAsk.words('title', _said('title'), required: true),
      pickAsk('related_party_id', _said('party'), choices: known.parties),
      FormAsk.choice(
        'our_side',
        _said('sideLabel'),
        asking.named(agreementSides, 'legal.crossBorder.agreement.side'),
        required: true,
      ),
      FormAsk.day('effective_from', _said('starts'), required: true),
      FormAsk.day('effective_to', _said('ends')),
      FormAsk.words('currency_code', _said('currency'), required: true),
      if (kind == 'loan') ...[
        FormAsk.words('principal', _term('principal'), number: true, required: true),
        FormAsk.words(
          'annual_rate_percent',
          '${_term('annual_rate_percent')} (%)',
          number: true,
          required: true,
        ),
        FormAsk.choice(
          'day_count',
          _term('day_count'),
          asking.named(dayCounts, 'legal.crossBorder.agreement.dayCount'),
          required: true,
        ),
      ],
      if (kind == 'shared_expense')
        FormAsk.choice(
          'allocation_basis',
          _term('allocation_basis'),
          asking.named(allocationBases, 'legal.crossBorder.agreement.basis'),
          required: true,
        ),
      if (priced)
        FormAsk.choice(
          'price_basis',
          _term('price_basis'),
          asking.named(priceBases, 'legal.crossBorder.agreement.price'),
          required: true,
        ),
      if (priced && answers['price_basis'] != 'fixed')
        FormAsk.words(
          'price_rate_percent',
          '${_term('price_rate_percent')} (%)',
          hint: _said('priceHint'),
          number: true,
        ),
      if (kind == 'dividend') ...[
        FormAsk.day('declared_on', _term('declared_on'), required: true),
        FormAsk.day('payable_on', _term('payable_on')),
        FormAsk.words('gross_amount', _term('gross_amount'), number: true, required: true),
        pickAsk(
          'shareholding_fact_id',
          _term('shareholding'),
          choices: known.holdings,
          hint: known.holdings.isEmpty ? _said('noHolding') : null,
        ),
      ],
      FormAsk.words('covers', _said('covers'), lines: 3),
    ];
  }

  /// [currency] is what its books are kept in, which most agreements are in too.
  RecordAct record(Object? currency) => RecordAct.asking(
    _said('record'),
    () => ReadySheet<_Known>(
      load: _known,
      builder: (context, known) => AskSheet(
        title: _said('record'),
        body: _said('recordIntro'),
        mayWait: _mayWait,
        action: strings('app.save'),
        held: {'kind': 'loan', 'effective_from': today, 'currency_code': currency},
        asks: (answers) => [
          FormAsk.choice(
            'kind',
            _said('kindLabel'),
            asking.named(agreementKinds, 'legal.crossBorder.agreement.kind'),
            required: true,
          ),
          ..._terms(answers['kind'], answers, known),
          if (answers['kind'] == 'loan')
            FormAsk.day('drawn_on', _said('drawnOn'), hint: _said('drawnHint')),
        ],
        send: (body) => _read(api.recordAgreement(body)),
      ),
    ),
  );

  RecordAct change(Json one) => RecordAct.asking(_said('change'), () {
    final terms = mapOf(one['terms']);
    Choice? held(List<Choice> among, Object? id) =>
        among.where((choice) => choice.$1 == '$id').firstOrNull;

    return ReadySheet<_Known>(
      load: _known,
      builder: (context, known) => AskSheet(
        title: _said('change'),
        body: named(agreementName(strings, one)),
        mayWait: _mayWait,
        action: strings('app.save'),
        held: {
          for (final name in const [
            'title',
            'covers',
            'our_side',
            'effective_from',
            'effective_to',
          ])
            name: one[name],
          'currency_code': one['currency'],
          for (final name in const [
            'day_count',
            'allocation_basis',
            'price_basis',
            'declared_on',
            'payable_on',
          ])
            name: terms[name],
          for (final name in const ['annual_rate_percent', 'price_rate_percent'])
            name: plainDecimal(terms[name]),
          for (final name in const ['principal', 'gross_amount'])
            name: plainDecimal(mapOf(terms[name])['amount']),
          'related_party_id': held(known.parties, mapOf(one['party'])['id']),
          'shareholding_fact_id': held(known.holdings, mapOf(terms['shareholding'])['fact_id']),
        },
        // What this reader is not told stays as it is on record.
        asks: (answers) =>
            _terms(one['kind'], answers, known, isNamed: one['title_withheld'] != true),
        send: (body) => _read(api.changeAgreement(idOf(one['id']), body)),
      ),
    );
  });

  /// A record of what happened under it, and not a posting.
  RecordAct enter(Json one) => RecordAct.asking(
    _said('enter'),
    () => ReadySheet<List<Choice>>(
      load: () async => one['kind'] == 'shared_expense' ? await parties() : const [],
      builder: (context, parties) => AskSheet(
        title: _said('enter'),
        body: _said('enterIntro'),
        action: strings('app.save'),
        held: {'kind': listOf(one['may_enter']).first, 'entry_on': today},
        asks: (answers) => [
          FormAsk.choice(
            'kind',
            _said('entry'),
            asking.named(listOf(one['may_enter']).cast<String>(), 'legal.crossBorder.flow'),
            required: true,
          ),
          FormAsk.day('entry_on', strings('legal.shared.date'), required: true),
          FormAsk.words(
            'amount',
            '${strings('legal.crossBorder.supply.amount')} (${one['currency']})',
            number: true,
            required: true,
          ),
          if (const ['pooled_cost', 'price_base', 'fixed_fee'].contains(answers['kind'])) ...[
            FormAsk.day('period_from', strings('legal.crossBorder.pricing.from')),
            FormAsk.day('period_to', strings('legal.crossBorder.pricing.to')),
          ],
          if (answers['kind'] == 'pooled_cost')
            linesAsk(
              'shares',
              _said('shares'),
              add: _said('addShare'),
              asks: (_) => [
                pickAsk(
                  'who',
                  _said('shareOf'),
                  choices: [('ours', _said('oursShare'), null), ...parties],
                  required: true,
                ),
                FormAsk.words('quantity', _said('quantity'), number: true, required: true),
              ],
              said: (line) => (
                (line['who'] as Choice?)?.$2 ?? '',
                '${_said('quantity')}: ${named(line['quantity'])}',
              ),
              required: true,
            ),
          FormAsk.words('note', strings('legal.shared.note')),
        ],
        send: (body) => _read(
          api.addToAgreement(idOf(one['id']), 'entries', {
            ...body,
            if (body['shares'] != null)
              'shares': [
                for (final share in rowsOf(body['shares']))
                  {
                    'related_party_id': share['who'] == 'ours' ? null : share['who'],
                    'quantity': share['quantity'],
                  },
              ],
          }),
        ),
      ),
    ),
  );

  RecordAct strike(Json one, Json entry) => RecordAct.asking(
    _said('remove'),
    () => AskSheet(
      title: _said('removeTitle'),
      about: together(strings, [
        strings('legal.crossBorder.flow.${entry['kind']}'),
        isolated(Formats(strings.locale.languageCode).date('${entry['on']}')),
      ]),
      body: _said('removeIntro'),
      action: _said('remove'),
      danger: true,
      send: (_) => _read(api.removeFromAgreement(idOf(one['id']), 'entries', idOf(entry['id']))),
    ),
    quiet: true,
  );

  /// What is attached is kept already: a paper in an archive, or a row of either set of books.
  RecordAct attach(
    Json one,
    FilingPeriod period, {
    bool primary = false,
  }) => RecordAct.asking(_said('attach'), primary: primary, () {
    final party = mapOrNull(one['party']);

    return ReadySheet<Json>(
      load: () async => party == null
          ? const {}
          : mapOf((await api.ledgers(idOf(party['id']), period.span))['data']),
      builder: (context, books) {
        final other = mapOf(books['other_side']);
        final open = other['is_open'] == true;
        final kept = [for (final flow in rowsOf(books['flows'])) ...rowsOf(flow['rows'])];
        List<Choice> entries(String side) => [
          for (final row in kept)
            if (mapOrNull(row[side]) case final entry?)
              (
                '${entry['what'] == 'document' ? 'invoice' : 'payment'}-${entry['id']}',
                together(strings, [
                  named(entry['name']),
                  asking.formats.date('${entry['on']}'),
                  amountText(strings, entry['amount']),
                ]),
                null,
              ),
        ];

        return AskSheet(
          title: _said('attach'),
          body: _said('attachIntro'),
          action: strings('app.save'),
          held: {
            'purpose': listOf(one['missing']).firstOrNull ?? 'contract',
            'side': 'ours',
            'what': 'document',
          },
          asks: (answers) {
            final theirs = answers['side'] == 'theirs';

            return [
              FormAsk.choice(
                'purpose',
                _said('proves'),
                asking.named(evidencePurposes, 'legal.crossBorder.agreement.purpose'),
                required: true,
              ),
              FormAsk.choice(
                'what',
                _said('what'),
                asking.named(const ['document', 'entry'], 'legal.crossBorder.agreement.kept'),
                required: true,
              ),
              if (open)
                FormAsk.choice(
                  'side',
                  _said('whose'),
                  asking.named(const ['ours', 'theirs'], 'legal.crossBorder.ledger'),
                  required: true,
                ),
              // Each side's papers and entries are a list of their own, so what was chosen from one
              // is not carried over to the other.
              if (answers['what'] == 'entry')
                pickAsk(
                  theirs ? 'their_entry' : 'our_entry',
                  _said('anEntry'),
                  choices: entries(theirs ? 'theirs' : 'ours'),
                  required: true,
                )
              else
                asking.paper(
                  theirs ? idOf(mapOf(other['entity'])['id']) : entity,
                  name: theirs ? 'their_paper' : 'our_paper',
                  required: true,
                ),
              FormAsk.words('note', strings('legal.shared.note')),
            ];
          },
          send: (body) {
            final [what, id] = body['what'] == 'entry'
                ? '${body['their_entry'] ?? body['our_entry']}'.split('-')
                : ['document', '${body['their_paper'] ?? body['our_paper']}'];

            return _read(
              api.addToAgreement(idOf(one['id']), 'evidence', {
                'purpose': body['purpose'],
                'side': body['side'] ?? 'ours',
                'what': what,
                'id': int.parse(id),
                'note': ?body['note'],
              }),
            );
          },
        );
      },
    );
  });

  RecordAct detach(Json one, Json paper) => RecordAct.asking(
    _said('detach'),
    () => AskSheet(
      title: _said('detachTitle'),
      body: _said('detachIntro'),
      action: _said('detach'),
      send: (_) => _read(api.removeFromAgreement(idOf(one['id']), 'evidence', idOf(paper['id']))),
    ),
    quiet: true,
  );

  /// Works out what is withheld from a payment under it. Nothing is paid or filed.
  RecordAct withhold(Json one, FilingPeriod period) => RecordAct.asking(
    strings(
      one['withholding'] == null
          ? 'legal.crossBorder.withhold.work'
          : 'legal.crossBorder.withhold.workAgain',
    ),
    () => AskSheet(
      title: strings('legal.crossBorder.withhold.work'),
      body: strings('legal.crossBorder.withhold.intro'),
      action: strings('legal.crossBorder.withhold.work'),
      held: {'paid_on': mapOf(one['terms'])['payable_on'] ?? today},
      asks: (_) => [
        FormAsk.day('paid_on', strings('legal.crossBorder.withhold.paidOn'), required: true),
        FormAsk.words(
          'gross',
          '${strings('legal.crossBorder.withhold.gross')} (${one['currency']})',
          hint: strings('legal.crossBorder.withhold.grossHint'),
          number: true,
        ),
        // Only whoever receives a payment knows what it cost to earn, and only its own country asks.
        if (one['we_pay'] == false)
          FormAsk.words(
            'costs',
            '${strings('legal.crossBorder.withhold.costs')} (${one['currency']})',
            hint: strings('legal.crossBorder.withhold.costsHint'),
            number: true,
          ),
      ],
      send: (body) =>
          _read(api.addToAgreement(idOf(one['id']), 'withholding', {...body, ...period.span})),
    ),
  );
}
