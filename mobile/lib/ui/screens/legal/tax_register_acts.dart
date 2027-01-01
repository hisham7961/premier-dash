/// What can be done with an entry of a tax register: recorded, approved by a second person, revised,
/// refused, taken back, or taken off again. Nothing counts before its approval is carried out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'form_asks.dart' show amountAsk, amountOf, byNumber;
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class EntryActs {
  EntryActs(
    BuildContext context,
    this.desk,
    this.register, {
    required this.taxTypes,
    this.abroad = (on: const [], taxes: const []),
  }) : strings = Strings.of(context),
       asking = Asking(context, desk.auth);

  final TaxDesk desk;
  final TaxRegister register;

  /// The taxes this register can hold an entry of, as the server names them.
  final List<String> taxTypes;

  /// Of tax paid in another country: what may have been taxed there, and the taxes such a credit can
  /// come off. As the server names them.
  final ({List<String> on, List<String> taxes}) abroad;
  final Strings strings;
  final Asking asking;

  String _said(String key) => strings('legal.taxEntry.$key');
  String _own(String key) => strings('legal.taxEntry.${register.name}.$key');

  /// The figure, under the name the server gives it here.
  String get _figure => register == TaxRegister.results ? 'result' : 'amount';

  Future<Object?> _done(Future<Json> answer, String said) async {
    await answer;

    return strings(said);
  }

  FormAsk _income({bool required = false}) => FormAsk.words(
    'income_amount',
    strings('legal.taxEntry.credits.incomeOf'),
    hint: strings('legal.taxEntry.credits.incomeHint'),
    number: true,
    required: required,
  );

  /// Where the tax was paid, if that was in another country, on what, and out of how much.
  List<FormAsk> _paidAbroad(Json answers, List<Choice> countries) => [
    if (countries.isNotEmpty && abroad.taxes.contains((answers['tax_type'] as Choice?)?.$1)) ...[
      pickAsk('taxed_in_id', _own('paidIn'), choices: countries, hint: _own('paidInHint')),
      if (answers['taxed_in_id'] != null) ...[
        FormAsk.choice(
          'taxed_on',
          _own('taxedOn'),
          asking.named(abroad.on, 'legal.taxEntry.credits.on'),
          required: true,
        ),
        _income(),
      ],
    ],
  ];

  /// The figure and what it rests on, which a revision states anew.
  List<FormAsk> _claim() => [
    amountAsk(
      strings,
      _figure,
      _own('amount'),
      hint: register == TaxRegister.results ? _own('amountHint') : null,
      required: true,
      currency: '${desk.subject.entity['functional_currency'] ?? ''}',
    ),
    if (register == TaxRegister.credits) ...[
      FormAsk.choice(
        'eligibility',
        _own('eligibility'),
        asking.named(const ['eligible', 'uncertain', 'ineligible'], 'legal.taxEntry.credits.may'),
        required: true,
      ),
      FormAsk.words('evidence_kind', _own('evidence'), hint: _own('evidenceHint')),
      FormAsk.words('evidence_reference', _own('evidenceReference')),
      asking.paper(desk.entity, name: 'document_id', label: _own('paper'), hint: _own('paperHint')),
    ],
    for (final ask in inBoth(
      strings,
      register == TaxRegister.credits ? 'eligibility_basis' : 'basis',
      _said('basis'),
    ))
      FormAsk.words(ask.name, ask.label, lines: 3, required: true),
  ];

  /// What shows a credit may be named later, and lies folded until then.
  Set<String> get _proof => register == TaxRegister.credits
      ? const {'evidence_kind', 'evidence_reference', 'document_id'}
      : const {};

  Json _claimed(Json body) => {...body, ...amountOf(body, _figure, 'currency_code')};

  RecordAct propose({bool primary = false}) => RecordAct.asking(
    _own('propose'),
    () => ReadySheet<List<Json>>(
      load: asking.choices.places,
      builder: (context, known) {
        final places = asking.among(known);
        final countries = asking.among(known.where((one) => one['level'] == 'country'));

        return AskSheet(
          title: _own('propose'),
          body: _said('propose'),
          action: strings('app.save'),
          mayWait: _proof,
          held: {
            'jurisdiction_id': places
                .where((one) => one.$1 == '${desk.subject.entity['jurisdiction_id']}')
                .firstOrNull,
          },
          asks: (answers) => [
            pickAsk(
              'tax_type',
              _said('tax'),
              choices: asking.named(taxTypes, 'legal.otherTax.tax'),
              required: true,
            ),
            pickAsk('jurisdiction_id', _said('place'), choices: places, required: true),
            FormAsk.day('period_from', _said('from'), required: true),
            FormAsk.day('period_to', _said('to'), required: true),
            ..._claim(),
            if (register == TaxRegister.credits) ..._paidAbroad(answers, countries),
          ],
          send: (body) =>
              _done(desk.api.propose(register, _claimed(body)), 'legal.taxEntry.proposed'),
        );
      },
    ),
    primary: primary,
  );

  /// One country's documents put on the register as one credit. [found] is the list they stand in. What
  /// they come to is read from the books again by the server.
  RecordAct putHeldBack(Json country, Json found, List<String> eligibilities) {
    final abroadWord = {'place': isolated(nameOf(strings, country) ?? '${country['code']}')};
    String said(String key) => strings('legal.taxEntry.credits.abroad.$key', abroadWord);
    final places = byNumber(strings, rowsOf(found['claimed_in']));
    final documents = <Choice>[
      for (final one in rowsOf(country['documents']))
        if (one['credit_id'] == null)
          ('${one['id']}', named(one['name']), asking.formats.date('${one['on']}')),
    ];

    return RecordAct.asking(
      said('put'),
      () => AskSheet(
        title: said('putIn'),
        body: said('putBody'),
        action: said('put'),
        // Where there are several places, the first is where it would be claimed.
        held: {'documents': documents, if (places.length > 1) 'jurisdiction_id': places.first},
        asks: (_) => [
          severalAsk('documents', said('documents'), documents, required: true),
          if (places.length > 1)
            pickAsk('jurisdiction_id', said('claimedIn'), choices: places, required: true),
          FormAsk.choice(
            'eligibility',
            _own('eligibility'),
            asking.named(eligibilities, 'legal.taxEntry.credits.may'),
            required: true,
          ),
          asking.paper(
            desk.entity,
            name: 'document_id',
            label: _own('paper'),
            hint: said('paperHint'),
            required: true,
          ),
          for (final ask in inBoth(strings, 'eligibility_basis', _said('basis')))
            FormAsk.words(ask.name, ask.label, lines: 3, required: true),
        ],
        send: (body) => _done(
          desk.api.putHeldBackAbroad({
            ...body,
            'company_id': desk.book!.id,
            'country': country['code'],
            'period_from': mapOf(found['period'])['from'],
            'period_to': mapOf(found['period'])['to'],
          }),
          'legal.taxEntry.proposed',
        ),
      ),
    );
  }

  RecordAct revise(Json entry) => RecordAct.asking(
    _said('revise'),
    () => AskSheet(
      title: _said('reviseTitle'),
      body: _said('reviseBody'),
      action: strings('app.save'),
      mayWait: _proof,
      // Where it was paid stays as it is, like its period. What it was paid on may be corrected.
      asks: (_) => [..._claim(), if (entry['taxed_in'] != null) _income()],
      send: (body) => _done(_step(entry, 'supersede', _claimed(body)), 'legal.taxEntry.revised'),
    ),
  );

  Future<Json> _step(Json entry, String step, [Json body = const {}]) =>
      desk.api.step(register, idOf(entry['id']), step, body);

  RecordAct ask(Json entry, {bool primary = false}) => RecordAct.asking(
    strings('legal.shared.askApproval'),
    () => AskSheet(
      title: strings('legal.shared.askApproval'),
      body: strings('legal.shared.askIntro'),
      action: strings('legal.shared.ask'),
      send: (_) => _done(_step(entry, 'approval'), 'legal.shared.asked'),
    ),
    primary: primary,
  );

  /// The tax, where, and the days it is of.
  String _called(Json entry) => together(strings, [
    strings('legal.otherTax.tax.${entry['tax_type']}'),
    nameOf(strings, entry['jurisdiction']),
    Formats(strings.locale.languageCode)
        .range('${mapOf(entry['period'])['from']}', '${mapOf(entry['period'])['to']}'),
  ]);

  /// Carries out what somebody else approved.
  RecordAct _carryOut(
    Json entry,
    String step, {
    required String action,
    required String body,
    required String said,
    bool danger = false,
  }) => RecordAct.asking(
    _said(action),
    () => AskSheet(
      title: _said(action),
      about: _called(entry),
      body: _said(body),
      action: _said(action),
      danger: danger,
      send: (_) => _done(
        _step(entry, step, {'approval_id': mapOf(entry['approval'])['id']}),
        'legal.taxEntry.$said',
      ),
    ),
    primary: true,
  );

  RecordAct approve(Json entry) =>
      _carryOut(entry, 'approve', action: 'approve', body: 'approveBody', said: 'approved');
  RecordAct release(Json entry) => _carryOut(
    entry,
    'release',
    action: 'release',
    body: 'releaseNow',
    said: 'released',
    danger: true,
  );

  /// An act that has to be explained. [name] is what the server calls the reason.
  RecordAct _because(
    Json entry,
    String step, {
    required String label,
    required String title,
    required String said,
    String? body,
    String? action,
    String name = 'note',
    bool danger = true,
  }) => RecordAct.asking(
    _said(label),
    () => AskSheet(
      title: _said(title),
      about: _called(entry),
      body: body == null ? null : _said(body),
      action: action ?? _said(label),
      danger: danger,
      asks: (_) => [
        FormAsk.words(name, _said('why'), hint: _said('whyHint'), lines: 3, required: true),
      ],
      send: (reason) => _done(_step(entry, step, reason), said),
    ),
    quiet: true,
  );

  RecordAct reject(Json entry) => _because(
    entry,
    'reject',
    label: 'reject',
    title: 'rejectTitle',
    said: 'legal.taxEntry.rejected',
  );
  RecordAct withdraw(Json entry) => _because(
    entry,
    'withdraw',
    label: 'withdraw',
    title: 'withdrawTitle',
    said: 'legal.taxEntry.withdrawn',
  );
  RecordAct askRelease(Json entry) => _because(
    entry,
    'release-approval',
    label: 'askRelease',
    title: 'releaseTitle',
    body: 'releaseBody',
    action: strings('legal.shared.ask'),
    said: 'legal.shared.asked',
    name: 'reason',
    danger: false,
  );
}
