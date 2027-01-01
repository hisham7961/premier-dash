/// What a person writes down about a tax: that it was paid, that an authority assessed, charged or
/// cancelled some of it, that some of it was asked back and what came of that, and which entry
/// carries it in the books. None of it moves money or reaches an authority.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'form_asks.dart' show amountAsk, amountOf;
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class SettlementActs {
  SettlementActs(BuildContext context, this.desk, {required this.taxes, this.kinds = const []})
    : strings = Strings.of(context),
      asking = Asking(context, desk.auth);

  final TaxDesk desk;

  /// `{key, label, label_ar}` of every tax a payment can be recorded against.
  final List<Json> taxes;

  /// `{key, label, label_ar, takes_off, needs_a_paper, needs_approval}` of all that can change one
  /// without being a payment.
  final List<Json> kinds;
  final Strings strings;
  final Asking asking;

  String _said(String key) => strings('legal.taxLedger.$key');

  /// Which tax, where and for which days: the row's own, or what is asked for the period on show.
  Json _about(Json? row) {
    final period = mapOf(row?['period']);

    return {
      'company_id': desk.book!.id,
      if (row != null) ...{'jurisdiction_id': mapOf(row['place'])['id'], 'tax': row['tax']},
      'period_from': period['from'] ?? desk.period.from,
      'period_to': period['to'] ?? desk.period.to,
    };
  }

  /// A form about a tax the reader still has to name, or about the one of a row.
  Widget _which(Json? row, Widget Function(List<FormAsk> which) sheet) => row != null
      ? sheet(const [])
      : ReadySheet<List<Choice>>(
          load: asking.places,
          builder: (context, places) => sheet([
            pickAsk(
              'tax',
              _said('pay.tax'),
              choices: [
                for (final tax in taxes)
                  ('${tax['key']}', inLanguage(strings, tax['label'], tax['label_ar']) ?? '', null),
              ],
              required: true,
            ),
            pickAsk(
              'jurisdiction_id',
              strings('legal.taxEntry.place'),
              choices: places,
              required: true,
            ),
          ]),
        );

  FormAsk _amount(String label, {String? hint}) => amountAsk(
    strings,
    'amount',
    label,
    hint: hint,
    required: true,
    currency: desk.book!.currency ?? '',
  );

  FormAsk _why() => FormAsk.words(
    'reason',
    _said('pay.why'),
    hint: _said('pay.whyHint'),
    lines: 2,
    required: true,
  );

  Future<Object?> _done(Future<Json> answer, String said) async {
    await answer;

    return _said(said);
  }

  /// [isMain] where it is the one act its piece is there for.
  RecordAct pay([Json? row, bool isMain = false]) => RecordAct.asking(
    _said('pay.record'),
    primary: isMain,
    () => _which(
      row,
      (which) => AskSheet(
        title: row == null
            ? _said('pay.record')
            : strings('legal.taxLedger.pay.recordOf', {
                'tax': inLanguage(strings, row['label'], row['label_ar']),
              }),
        body: _said('pay.body'),
        action: _said('pay.record'),
        held: {'paid_on': today},
        asks: (_) => [
          ...which,
          _amount(_said('pay.amount')),
          FormAsk.day('paid_on', _said('pay.on'), required: true),
          FormAsk.words(
            'reference',
            _said('pay.reference'),
            hint: _said('pay.referenceHint'),
            required: true,
          ),
          asking.paper(desk.entity, name: 'document_id'),
        ],
        send: (body) => _done(
          desk.api.pay({..._about(row), ...body, ...amountOf(body, 'amount', 'currency')}),
          'pay.recorded',
        ),
      ),
    ),
  );

  /// What changed it without a payment. All but a penalty needs its document and waits for somebody
  /// else.
  RecordAct change([Json? row]) => RecordAct.asking(
    _said('event.record'),
    () => _which(row, (which) {
      Json kindOf(Json answers) =>
          kinds.where((one) => one['key'] == answers['kind']).firstOrNull ?? const {};

      return AskSheet(
        title: row == null
            ? _said('event.record')
            : strings('legal.taxLedger.event.recordOf', {
                'tax': inLanguage(strings, row['label'], row['label_ar']),
              }),
        body: _said('event.body'),
        action: _said('event.record'),
        held: {'happened_on': today},
        asks: (answers) => [
          ...which,
          FormAsk.choice('kind', _said('event.what'), [
            for (final one in kinds)
              ('${one['key']}', inLanguage(strings, one['label'], one['label_ar']) ?? '', null),
          ], required: true),
          _amount(_said('event.amount'), hint: _said('event.amountHint')),
          FormAsk.day('happened_on', _said('event.on'), required: true),
          if (kindOf(answers)['takes_off'] == false)
            FormAsk.day('due_on', _said('event.dueOn'), hint: _said('event.dueOnHint')),
          FormAsk.words('reference', _said('pay.reference'), hint: _said('event.referenceHint')),
          asking.paper(
            desk.entity,
            name: 'document_id',
            required: kindOf(answers)['needs_a_paper'] != false,
          ),
          FormAsk.words(
            'reason',
            _said('event.why'),
            hint: _said('event.whyHint'),
            lines: 3,
            required: true,
          ),
        ],
        send: (body) => _done(
          desk.api.recordChange({..._about(row), ...body, ...amountOf(body, 'amount', 'currency')}),
          'event.recorded',
        ),
      );
    }),
    quiet: row != null,
  );

  /// What changed the tax, and on which day.
  String _changeCalled(Json event) {
    final kind = mapOf(event['kind']);

    return together(strings, [
      inLanguage(strings, kind['label'], kind['label_ar']),
      isolated(Formats(strings.locale.languageCode).date('${event['happened_on']}')),
    ]);
  }

  RecordAct takeBackChange(Json event) => RecordAct.asking(
    _said('event.takeBack'),
    () => AskSheet(
      title: _said('event.takeBack'),
      about: _changeCalled(event),
      body: _said(
        event['take_back_needs_approval'] == true ? 'event.takeBackAsks' : 'event.takeBackBody',
      ),
      action: _said('event.takeBack'),
      danger: true,
      asks: (_) => [_why()],
      send: (body) => _done(desk.api.takeBackChange(idOf(event['id']), body), 'event.takenBack'),
    ),
    quiet: true,
  );

  RecordAct takeBack(Json payment) => RecordAct.asking(
    _said('pay.takeBack'),
    () => AskSheet(
      title: _said('pay.takeBack'),
      about: strings('legal.taxLedger.pay.line', {
        'on': isolated(Formats(strings.locale.languageCode).date('${payment['paid_on']}')),
        'reference': named(payment['reference']),
      }),
      body: _said('pay.takeBackBody'),
      action: _said('pay.takeBack'),
      danger: true,
      asks: (_) => [_why()],
      send: (body) => _done(desk.api.takeBackPayment(idOf(payment['id']), body), 'pay.takenBack'),
    ),
    quiet: true,
  );

  RecordAct addReceipt(Json payment) => RecordAct.asking(
    _said('pay.addProof'),
    () => AskSheet(
      title: _said('pay.addProof'),
      action: strings('app.save'),
      asks: (_) => [asking.paper(desk.entity, name: 'document_id', required: true)],
      send: (body) => _done(desk.api.addReceipt(idOf(payment['id']), body), 'pay.proofAdded'),
    ),
  );

  RecordAct askBack() => RecordAct.asking(
    _said('refund.record'),
    () => _which(
      null,
      (which) => AskSheet(
        title: _said('refund.record'),
        body: _said('refund.body'),
        action: strings('app.save'),
        asks: (_) => [
          ...which,
          _amount(_said('refund.amount')),
          FormAsk.words(
            'basis',
            _said('refund.basis'),
            hint: _said('refund.basisHint'),
            lines: 3,
            required: true,
          ),
        ],
        send: (body) => _done(
          desk.api.askBack({..._about(null), ...body, ...amountOf(body, 'amount', 'currency')}),
          'refund.recorded',
        ),
      ),
    ),
  );

  /// What became of a refund. Which questions there are follows from what happened.
  RecordAct step(Json claim) {
    final next = rowsOf(claim['may_become']);
    bool hasAmount(Object? state) =>
        next.any((one) => one['state'] == state && one['needs_an_amount'] == true);

    return RecordAct.asking(
      _said('refund.step'),
      () => AskSheet(
        title: _said('refund.step'),
        action: strings('app.save'),
        held: {'happened_on': today},
        asks: (answers) => [
          FormAsk.choice('state', _said('refund.what'), [
            for (final one in next)
              ('${one['state']}', inLanguage(strings, one['label'], one['label_ar']) ?? '', null),
          ], required: true),
          FormAsk.day('happened_on', _said('refund.on'), required: true),
          if (hasAmount(answers['state']))
            FormAsk.words(
              'amount',
              strings('app.inCurrency', {
                'label': _said('refund.stepAmount'),
                'currency': claim['currency'],
              }),
              number: true,
              required: true,
            ),
          FormAsk.words('reference', _said('pay.reference'), hint: _said('pay.referenceHint')),
          asking.paper(desk.entity, name: 'document_id'),
          FormAsk.words(
            'note',
            _said('refund.stepNote'),
            hint: _said('refund.stepNoteHint'),
            lines: 2,
          ),
        ],
        send: (body) => _done(desk.api.addStep(idOf(claim['id']), body), 'refund.stepped'),
      ),
    );
  }

  RecordAct nameEntry(Json row) => RecordAct.asking(
    _said('entry.name'),
    () => AskSheet(
      title: _said('entry.name'),
      body: _said('entry.body'),
      action: strings('app.save'),
      // The one it may be, where the books hold one. Whoever names it says that it is.
      held: {
        if (rowsOf(row['entries_offered']).firstOrNull case final open?) 'number': open['number'],
      },
      asks: (_) => [
        FormAsk.words(
          'number',
          _said('entry.number'),
          hint: _said('entry.numberHint'),
          required: true,
        ),
        FormAsk.words(
          'share',
          strings('app.inCurrency', {
            'label': _said('entry.share'),
            'currency': desk.book!.currency ?? '',
          }),
          hint: _said('entry.shareHint'),
          number: true,
        ),
        asking.paper(desk.entity, name: 'document_id'),
      ],
      send: (body) => _done(desk.api.nameEntry({..._about(row), ...body}), 'entry.named'),
    ),
    quiet: true,
  );

  /// What shows that the entry is the tax, for one that waits for that.
  RecordAct proveEntry(Json entry) => RecordAct.asking(
    _said('entry.addPaper'),
    () => AskSheet(
      title: _said('entry.addPaper'),
      action: strings('app.save'),
      asks: (_) => [asking.paper(desk.entity, name: 'document_id', required: true)],
      send: (body) => _done(desk.api.proveEntry(idOf(entry['id']), body), 'entry.paperAdded'),
    ),
    quiet: true,
  );

  RecordAct forgetEntry(Json entry) => RecordAct.asking(
    _said('entry.forget'),
    () => AskSheet(
      title: _said('entry.forget'),
      about: entry['number'] == null ? null : isolated('${entry['number']}'),
      body: _said('entry.forgetBody'),
      action: _said('entry.forget'),
      danger: true,
      asks: (_) => [_why()],
      send: (body) => _done(desk.api.forgetEntry(idOf(entry['id']), body), 'entry.forgotten'),
    ),
    quiet: true,
  );
}
