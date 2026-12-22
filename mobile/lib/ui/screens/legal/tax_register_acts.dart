/// What can be done with an entry of a tax register: recorded, approved by a second person, revised,
/// refused, taken back, or taken off again. Nothing counts before its approval is carried out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'form_asks.dart' show amountAsk, amountOf;
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class EntryActs {
  EntryActs(BuildContext context, this.desk, this.register, {required this.taxTypes})
    : strings = Strings.of(context),
      asking = Asking(context, desk.auth);

  final TaxDesk desk;
  final TaxRegister register;

  /// The taxes this register can hold an entry of, as the server names them.
  final List<String> taxTypes;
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
    ],
    for (final ask in inBoth(
      strings,
      register == TaxRegister.credits ? 'eligibility_basis' : 'basis',
      _said('basis'),
    ))
      FormAsk.words(ask.name, ask.label, lines: 3, required: true),
  ];

  Json _claimed(Json body) => {...body, ...amountOf(body, _figure, 'currency_code')};

  RecordAct propose({bool primary = false}) => RecordAct.asking(
    _own('propose'),
    () => ReadySheet<List<Choice>>(
      load: asking.places,
      builder: (context, places) => AskSheet(
        title: _own('propose'),
        body: _said('propose'),
        action: strings('app.save'),
        held: {
          'jurisdiction_id': places
              .where((one) => one.$1 == '${desk.subject.entity['jurisdiction_id']}')
              .firstOrNull,
        },
        asks: (_) => [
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
        ],
        send: (body) =>
            _done(desk.api.propose(register, _claimed(body)), 'legal.taxEntry.proposed'),
      ),
    ),
    primary: primary,
  );

  RecordAct revise(Json entry) => RecordAct.asking(
    _said('revise'),
    () => AskSheet(
      title: _said('reviseTitle'),
      body: _said('reviseBody'),
      action: strings('app.save'),
      asks: (_) => _claim(),
      send: (body) => _done(_step(entry, 'supersede', _claimed(body)), 'legal.taxEntry.revised'),
    ),
  );

  Future<Json> _step(Json entry, String step, [Json body = const {}]) =>
      desk.api.step(register, idOf(entry['id']), step, body);

  RecordAct ask(Json entry) => RecordAct.asking(
    strings('legal.shared.askApproval'),
    () => AskSheet(
      title: strings('legal.shared.askApproval'),
      body: strings('legal.shared.askIntro'),
      action: strings('legal.shared.ask'),
      send: (_) => _done(_step(entry, 'approval'), 'legal.shared.asked'),
    ),
  );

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
