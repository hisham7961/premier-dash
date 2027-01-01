/// What a person puts on record about the fine of a risk: that an authority decided it, that it is a
/// fine on a tax, and what was paid of it. None of it pays anything or answers an authority.
///
/// It is reached from the page of the risk and from the case that ended with the decision, so each act
/// is told whose fine it is. The rules are the web's (`useFineActs.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart' show decimalsOf;
import '../../../data/risks_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/legal_scope.dart' show ownBooks;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'form_asks.dart' show amountAsk, amountOf;
import 'paper_pieces.dart';
import 'risk_acts.dart' show risksOf;
import 'risk_words.dart' show amountIn;

class FineActs {
  FineActs(BuildContext context, this.desk, {this.about})
    : strings = Strings.of(context),
      formats = formatsOf(context),
      asking = Asking(context, desk.auth);

  final Desk desk;

  /// The risk the fine is kept on, as each of the sheets names it under its title.
  final String? about;
  final Strings strings;
  final Formats formats;
  final Asking asking;

  RisksRepository get _risks => risksOf(desk);
  String _said(String key, [Json? args]) => strings('legal.risk.fine.$key', args);
  String _day(Object? on) => isolated(formats.date('$on'));
  String? _label(Json row, [String key = 'label']) =>
      inLanguage(strings, row[key], row['${key}_ar']);

  /// What came of it: that it waits for somebody else where it does, or that it is on record.
  Future<Object?> _done(Future<Json> answer, String said) async {
    final waits = mapOf(mapOf((await answer)['meta'])['waits']);

    return inLanguage(strings, waits['text'], waits['text_ar']) ?? _said(said);
  }

  // ─── Which tax it is owed on ───

  List<Choice> _taxes(Json offer) => [
    for (final tax in rowsOf(offer['taxes'])) ('${tax['key']}', _label(tax) ?? '', null),
  ];

  List<Choice> _places(Json offer) => [
    for (final place in rowsOf(offer['places'])) ('${place['id']}', nameOf(strings, place)!, null),
  ];

  /// The books an entity keeps by itself have no number, so they are chosen by the one of nobody.
  List<Choice> _books(Json offer) => [
    for (final book in rowsOf(offer['books']))
      ('${book['id'] ?? ownBooks}', nameOf(strings, book) ?? '', null),
  ];

  /// Penalties a tax register has already, each by what it is and where.
  List<Choice> _penalties(Json offer) => [
    for (final one in rowsOf(offer['penalties']))
      (
        '${one['id']}',
        '${amountIn(strings, _asWritten(one))} (${_day(one['happened_on'])})',
        together(strings, [
          _label(one),
          _label(one, 'place'),
          if (one['reference'] case final number?) named(number),
        ]),
      ),
  ];

  static Metric _asWritten(Json one) => Metric.from({
    'state': 'ok',
    'value': one['amount'],
    'currency': one['currency'],
    'decimals': decimalsOf([one['amount']]),
  });

  /// What a form about a tax opens with, out of what the risk says already.
  Json _begun(Json offer, {String? first}) {
    final start = mapOf(offer['starts_with']);
    Choice? held(List<Choice> among, String key) =>
        among.where((one) => one.$1 == '${start[key]}').firstOrNull;

    return {
      'owed_on': start['tax'] != null || first == null ? 'tax' : first,
      'tax': ?held(_taxes(offer), 'tax'),
      'jurisdiction_id': ?held(_places(offer), 'jurisdiction_id'),
      'company_id': ?held(_books(offer), 'company_id'),
      for (final name in const ['period_from', 'period_to']) name: ?start[name],
    };
  }

  /// Which tax, or the penalty its register has already. [first] is what is offered before both.
  List<FormAsk> _taxAsks(Json offer, Json answers, {String? first}) {
    final penalties = _penalties(offer);
    final books = _books(offer);
    final owedOn = [?first, 'tax', if (penalties.isNotEmpty) 'known'];
    final on = owedOn.length == 1 ? 'tax' : answers['owed_on'];

    return [
      if (owedOn.length > 1)
        FormAsk.choice(
          'owed_on',
          _said('on'),
          asking.named(owedOn, 'legal.risk.fine.ons'),
          hint: _said('onHint'),
          required: true,
        ),
      if (on == 'known')
        pickAsk(
          'legal_tax_liability_event_id',
          _said('knownPenalty'),
          choices: penalties,
          required: true,
        ),
      if (on == 'tax') ...[
        pickAsk('tax', _said('tax'), choices: _taxes(offer), required: true),
        pickAsk('jurisdiction_id', _said('place'), choices: _places(offer), required: true),
        FormAsk.day('period_from', _said('from'), required: true),
        FormAsk.day('period_to', _said('to'), required: true),
        if (books.length > 1) pickAsk('company_id', _said('book'), choices: books, required: true),
      ],
    ];
  }

  /// The answers of a form as the server reads them, with the tax it names, if it names one, as one
  /// part of its own.
  Json _sent(Json body, Json offer) {
    const ofATax = ['tax', 'jurisdiction_id', 'period_from', 'period_to', 'company_id'];

    return {
      for (final MapEntry(key: name, :value) in body.entries)
        if (!ofATax.contains(name) && name != 'owed_on' && name != keptAs) name: value,
      if (body['tax'] != null)
        'tax': {
          for (final name in ofATax) name: ?body[name],
          'company_id': switch (body['company_id']) {
            null => rowsOf(offer['books']).first['id'],
            final book => '$book' == '$ownBooks' ? null : book,
          },
        },
      ...amountOf(body, 'amount', 'currency'),
    };
  }

  /// A form that is asked with what the server offers for the fine of [risk].
  Widget _offered(int risk, AskSheet Function(Json offer) sheet) => ReadySheet<Json>(
    load: () => _risks.fineChoices(risk),
    builder: (context, offer) => sheet(offer),
  );

  // ─── The acts ───

  /// A decision: the first one, or a later one than [standing]. [inCase] is the case it was decided
  /// in, [cases] those it may have been.
  RecordAct record(
    int risk, {
    Json? standing,
    int? inCase,
    List<Choice> cases = const [],
  }) => RecordAct.asking(
    _said(standing == null ? 'record' : 'later'),
    () => _offered(risk, (offer) {
      final mayBeOnATax =
          standing == null &&
          offer['may_use_the_tax_registers'] == true &&
          rowsOf(offer['books']).isNotEmpty;

      return AskSheet(
        title: _said(standing == null ? 'record' : 'later'),
        about: about,
        body: _said(standing == null ? 'body' : 'laterBody'),
        action: _said('save'),
        held: {
          if (mayBeOnATax) ..._begun(offer, first: 'here'),
          keptAs: 'document',
        },
        asks: (answers) => [
          if (mayBeOnATax) ..._taxAsks(offer, answers, first: 'here'),
          // A penalty its tax register has already has its amount and its day there.
          if (!mayBeOnATax || answers['owed_on'] != 'known') ...[
            amountAsk(
              strings,
              'amount',
              _said('amount'),
              required: true,
              currency: '${standing?['currency'] ?? mapOf(offer['starts_with'])['currency'] ?? ''}',
            ),
            FormAsk.day('decided_on', _said('decidedOn'), required: true),
            FormAsk.day('due_on', _said('dueOn'), hint: _said('dueOnHint')),
            FormAsk.words('reference', _said('reference')),
          ],
          ...asking.proof(
            desk.entityId,
            answers,
            label: _said('document'),
            // A later decision about a fine on a tax changes what is owed there, which rests on a
            // paper on file.
            kinds: ['document', 'letter', if (standing?['on_a_tax'] != true) 'named'],
          ),
          if (inCase == null && cases.isNotEmpty)
            pickAsk('legal_case_id', _said('inCase'), choices: cases),
          FormAsk.words(
            'reason',
            _said('reason'),
            hint: _said('reasonHint'),
            lines: 3,
            required: true,
          ),
        ],
        send: (body) => _done(
          _risks.recordFine(risk, {..._sent(body, offer), 'legal_case_id': ?inCase}),
          'saved',
        ),
      );
    }),
  );

  /// It turns out to be a fine on a tax. It is owed there from then on, and no longer here.
  RecordAct putOnItsTax(int risk) => RecordAct.asking(
    _said('putOnTax'),
    () => _offered(
      risk,
      (offer) => AskSheet(
        title: _said('putOnTax'),
        about: about,
        body: _said('putBody'),
        action: _said('put'),
        held: _begun(offer),
        asks: (answers) => _taxAsks(offer, answers),
        send: (body) => _done(_risks.putFineOnItsTax(risk, _sent(body, offer)), 'wasPut'),
      ),
    ),
    quiet: true,
  );

  /// A payment that was made, new or among the legal costs already. [left] is what is still to pay,
  /// said where the amount is written.
  RecordAct pay(int risk, Json standing, {Object? left}) => RecordAct.asking(
    _said('pay'),
    () => _offered(risk, (offer) {
      final listed = [
        for (final one in rowsOf(offer['payments']))
          (
            '${one['id']}',
            amountIn(strings, one['amount']),
            together(strings, [
              if (one['on'] != null) _day(one['on']),
              if (one['reference'] case final number?) named(number),
            ]),
          ),
      ];

      return AskSheet(
        title: _said('pay'),
        about: about,
        body: _said('payBody'),
        action: _said('save'),
        held: {'which': 'unlisted', 'paid_on': today},
        asks: (answers) => [
          if (listed.isNotEmpty)
            FormAsk.choice(
              'which',
              _said('which'),
              asking.named(const ['unlisted', 'listed'], 'legal.risk.fine.payments'),
              required: true,
            ),
          if (listed.isNotEmpty && answers['which'] == 'listed')
            pickAsk('legal_cost_id', _said('payment'), choices: listed, required: true)
          else ...[
            FormAsk.words(
              'amount',
              strings('app.inCurrency', {
                'label': _said('paidAmount'),
                'currency': standing['currency'],
              }),
              hint: left == null ? null : '${_said('left')}: ${amountIn(strings, left)}',
              number: true,
              required: true,
            ),
            FormAsk.day('paid_on', _said('paidOn'), required: true),
            FormAsk.words(
              'reference',
              _said('paidReference'),
              hint: strings('legal.taxLedger.pay.referenceHint'),
            ),
          ],
        ],
        send: (body) => _done(_risks.payFine(risk, {...body}..remove('which')), 'paidSaid'),
      );
    }),
  );

  /// The payment was for something else. It stays among the legal costs.
  RecordAct loosen(int risk, Json payment) => RecordAct.asking(
    _said('loosen'),
    () => AskSheet(
      title: _said('loosen'),
      about: about,
      body: _said('loosenBody', {'payment': amountIn(strings, payment['amount'])}),
      action: _said('loosen'),
      send: (_) => _done(_risks.loosenPayment(risk, idOf(payment['id'])), 'loosened'),
    ),
    quiet: true,
  );
}
