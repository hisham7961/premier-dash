/// What a declared dividend comes to for each owner, and what somebody wrote down as paid.
///
/// The parts are worked out by the server from the owners on record. Where those do not say whose
/// the money is, nobody is given a part and the page says what to put right. "On record as paid" and
/// never "paid": the platform knows what was written down here and no more, and pays nobody.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart' show writeAndOpen;
import 'decision_screen.dart';
import 'law_pieces.dart' show openRule;
import 'paper_pieces.dart';
import 'tax_pieces.dart' show AmountLine, remarksOf;

/// The kind of decision by which owners declare one.
const dividendDeclaration = 'dividend_declaration';

/// A figure the server sent, inside a sentence.
String? _written(Object? figure) {
  final said = mapOf(figure);

  return amountText(said['value'], said['currency']);
}

String _ownerOf(Strings strings, Json owner) {
  final holding = mapOf(owner['holding']);

  return holding['masked'] == true
      ? strings('legal.record.nameWithheld')
      : '${mapOf(holding['value'])['name']}';
}

/// What a list says of a dividend beside its date: how much, when it is payable, and what is on
/// record as paid. Null for any other decision, and where the reader is not told.
String? dividendLine(Strings strings, Json act) {
  final (standing, said) = (mapOrNull(act['dividend_paid']), mapOf(act['particulars']));
  if (standing == null || said.isEmpty) return null;

  return together(strings, [
    strings('legal.dividend.line.declared', {
      'amount': amountText(said['total_amount'], said['currency']),
    }),
    if (dayIn(strings, said['payment_date']) case final on?)
      strings('legal.dividend.line.payable', {'on': on}),
    strings('legal.dividend.line.paid', {'amount': _written(standing['paid'])}),
  ]);
}

// ─── What each owner is due ───

class DividendOwners extends StatelessWidget {
  const DividendOwners(this.desk, this.dividend, {super.key});

  final CompanyDesk desk;

  /// `dividend` of the answer about one decision.
  final Json dividend;

  /// Nobody is given a part where the owners on record do not say whose the money is.
  bool get _isDivided => dividend['because'] == null;

  Widget _owner(BuildContext context, Json owner) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(isolated(_ownerOf(strings, owner)), style: theme.textTheme.titleSmall),
          end: Text(shareText(owner['percentage']) ?? '', style: theme.textTheme.titleSmall),
        ),
        for (final (of, name) in const [
          ('due', 'due'),
          ('tax', 'tax'),
          ('after_tax', 'after'),
          ('paid', 'paid'),
          ('left', 'left'),
        ])
          AmountLine(strings('legal.dividend.$name'), Metric.from(owner[of]), strong: of == 'due'),
        ...remarksOf(context, [
          if (owner['over'] != null)
            strings('legal.dividend.over', {'amount': _written(owner['over'])}),
          if (owner['differs'] == true)
            strings('legal.dividend.differs', {'amount': _written(owner['tax'])}),
        ]),
      ],
    );
  }

  /// All owners together or, where nobody is given a part, the whole of what was declared.
  Widget _whole(BuildContext context) {
    final strings = Strings.of(context);
    final totals = mapOf(dividend['totals']);

    return PanelRow(
      children: [
        if (_isDivided)
          Text(strings('legal.dividend.all'), style: Theme.of(context).textTheme.titleSmall),
        AmountLine(
          strings('legal.dividend.declared'),
          Metric.from(dividend['total']),
          strong: true,
        ),
        for (final (of, name) in const [
          ('tax', 'tax'),
          ('after_tax', 'after'),
          ('paid', 'paid'),
          ('left', 'left'),
        ])
          if (totals[of] != null)
            AmountLine(strings('legal.dividend.$name'), Metric.from(totals[of])),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final owners = _isDivided ? rowsOf(dividend['owners']) : const <Json>[];
    final says = [
      if (_isDivided && dividend['record_day_is'] == 'record_day')
        strings('legal.dividend.onRecordDay', {'on': dayIn(strings, dividend['record_day'])}),
      if (!_isDivided) textIn(strings, dividend['because']),
      for (final note in rowsOf(dividend['notes'])) textIn(strings, note),
    ];

    /// Each reason and each rule once, and whom it is about.
    List<FigureNote> about(String of) => figureNotes(
      [for (final owner in owners) (isolated(_ownerOf(strings, owner)), Metric.from(owner[of]))],
      strings,
      basis: true,
    );
    final notes = [...about('tax'), ...about('left')];
    final rules = {
      for (final owner in owners)
        mapOf(owner['rule'])['rule_version_id']: ?mapOrNull(owner['rule']),
    };

    return Panel(
      title: strings('legal.dividend.title'),
      note: strings('legal.dividend.body'),
      rows: [
        if (says.isNotEmpty)
          PanelRow(
            children: [
              for (final words in says) ProseText(words, style: theme.textTheme.bodyMedium),
            ],
          ),
        for (final owner in owners) _owner(context, owner),
        _whole(context),
        if (notes.isNotEmpty)
          PanelRow(
            children: [
              for (final note in notes) ...[
                if (!note.all)
                  Text(
                    formatsOf(context).list(note.labels),
                    style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ProseText(note.text, style: theme.textTheme.bodySmall),
              ],
            ],
          ),
        for (final MapEntry(key: version, value: rule) in rules.entries)
          PanelRow(
            onTap: () => openRule(
              context,
              Desk(auth: desk.auth, filters: desk.filters, entity: desk.company),
              version,
            ),
            children: [
              Text(
                strings('legal.dividend.openRule', {'name': named(titleOf(strings, rule))}),
                style: theme.textTheme.bodyMedium,
              ),
            ],
          ),
      ],
    );
  }
}

// ─── What was paid ───

class DividendPayments extends StatelessWidget {
  const DividendPayments(this.forms, this.act, {super.key, required this.onWritten});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() onWritten;

  static RecordRow _row(Strings strings, Json payment, {bool isAnOwner = true}) {
    final held = Metric.from(payment['tax_withheld']);

    return RecordRow(
      record: payment,
      name: payment['to'] as String? ?? strings('legal.record.nameWithheld'),
      about: together(strings, [
        dayIn(strings, payment['paid_on']),
        if (!isAnOwner) strings('legal.dividend.payment.notAnOwner'),
      ]),
      aside: _written(payment['amount']),
      standing: payment['withdrawn_at'] == null
          ? null
          : (label: strings('legal.dividend.payment.taken'), mark: Mark.none),
      lines: [
        (
          label: strings('legal.dividend.tax'),
          value: held.isAvailable
              ? _written(payment['tax_withheld'])
              : held.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ),
        (
          label: strings('legal.dividend.payment.reference'),
          value: payment['reference'] as String?,
        ),
        ...behind(strings, {...payment, 'closing_note': payment['withdrawal_reason']}),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final dividend = mapOf(act['dividend']);
    final owners = rowsOf(dividend['owners']);
    final rows = [
      for (final owner in owners)
        for (final one in rowsOf(owner['payments'])) _row(strings, one),
      for (final one in rowsOf(dividend['others'])) _row(strings, one, isAnOwner: false),
    ]..sort((a, b) => '${b.record['paid_on']}'.compareTo('${a.record['paid_on']}'));
    final takenBack = rowsOf(dividend['taken_back']);
    // Nobody is due anything of a draft, and nothing was paid of it.
    if (dividend['state'] == 'proposed' && rows.isEmpty && takenBack.isEmpty) {
      return const SizedBox.shrink();
    }

    // Whose payment it was has to be read before one can be written down.
    final mayWrite = forms.desk.mayWrite && forms.desk.may('legal.view_sensitive_parties');

    return RecordPanel(
      title: strings('legal.dividend.payment.title'),
      rows: rows,
      earlier: [for (final one in takenBack) _row(strings, one)],
      empty: strings('legal.dividend.payment.none'),
      onWritten: onWritten,
      acts: (row) => [
        if (mayWrite)
          RecordAct(
            strings('legal.dividend.payment.back'),
            () => forms.takeBackPayment(context, row.record),
            quiet: true,
          ),
      ],
      foot: mayWrite && dividend['state'] == 'due' && owners.isNotEmpty
          ? RecordAct(strings('legal.dividend.payment.add'), () => forms.writePayment(context, act))
          : null,
    );
  }
}

/// What a person may write down about a dividend: that an owner was paid, and that an entry was a
/// mistake.
extension DividendForms on RecordForms {
  Future<Object?> writePayment(BuildContext context, Json act) async {
    final strings = Strings.of(context);
    final dividend = mapOf(act['dividend']);
    final currency = '${mapOf(dividend['total'])['currency']}';

    /// An owner, and what is on record as still to come, so that nobody has to look it up on the
    /// page beneath.
    Choice choice(Json owner) {
      final id = idOf(mapOf(owner['holding'])['id']);
      final left = Metric.from(owner['left']);

      return Choice(
        '$id',
        _ownerOf(strings, owner),
        detail: left.isAvailable
            ? '${strings('legal.dividend.left')}: ${_written(owner['left'])}'
            : null,
        sent: id,
      );
    }

    final paid = await showSheet<Object>(
      context,
      BoxSheet(
        title: strings('legal.dividend.payment.add'),
        body: strings('legal.dividend.payment.addBody'),
        action: strings('app.save'),
        boxes: [
          Box.choice(
            'holding_id',
            strings('legal.dividend.payment.to'),
            required: true,
            choices: [for (final owner in rowsOf(dividend['owners'])) choice(owner)],
          ),
          Box.day('paid_on', strings('legal.dividend.payment.on'), required: true),
          Box.figure(
            'amount',
            strings('legal.dividend.payment.reached', {'currency': currency}),
            required: true,
          ),
          Box.figure(
            'tax_withheld',
            strings('legal.dividend.payment.tax', {'currency': currency}),
            hint: strings('legal.dividend.payment.taxHint'),
          ),
          Box.words(
            'reference',
            strings('legal.dividend.payment.reference'),
            hint: strings('legal.dividend.payment.referenceHint'),
            required: true,
          ),
          paper(strings),
        ],
        send: (said) => desk.record.dividendPaid(idOf(act['id']), said),
      ),
    );
    if (paid != null && context.mounted) sayDone(context, strings('legal.dividend.payment.saved'));

    return paid;
  }

  /// Kept under the decision it was written down for, which another may have replaced since.
  Future<Object?> takeBackPayment(BuildContext context, Json payment) {
    final strings = Strings.of(context);

    return because(
      context,
      title: strings('legal.dividend.payment.back'),
      body: strings('legal.dividend.payment.backBody'),
      action: strings('legal.dividend.payment.back'),
      send: (said) => desk.record.takeBackDividendPayment(
        idOf(payment['legal_governance_act_id']),
        idOf(payment['id']),
        said,
      ),
    );
  }
}

// ─── The dividends of a company ───

/// Every dividend its owners decided on, the latest first, each opening on its own page.
class DividendsPanel extends StatelessWidget {
  const DividendsPanel(this.forms, this.acts, {super.key, required this.onWritten});

  final RecordForms forms;
  final List<Json> acts;
  final Future<void> Function() onWritten;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final dividends = [
      for (final act in acts)
        if (act['kind'] == dividendDeclaration) act,
    ];

    return Panel(
      title: strings('legal.owners.dividends'),
      note: strings('legal.owners.dividendsBody'),
      rows: [
        if (dividends.isEmpty) SaidInstead(strings('legal.owners.noDividends')),
        for (final act in dividends)
          PanelRow(
            onTap: () => openPage<void>(
              context,
              DecisionScreen(desk: forms.desk, id: idOf(act['id']), onWritten: onWritten),
            ),
            children: [
              FigureRow(
                start: Text(
                  isolated(decisionTitle(strings, act)),
                  style: theme.textTheme.titleSmall,
                ),
                end: StandingChip(decisionStanding(strings, act)),
              ),
              ProseText(
                together(strings, [decidedWhen(strings, act), dividendLine(strings, act)]),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
      ],
      foot: forms.desk.mayWrite
          ? ActRow([
              RecordAct(
                strings('legal.decision.write'),
                () => writeAndOpen(context, forms, kinds: const [dividendDeclaration]),
              ),
            ], done: (_) => onWritten())
          : null,
    );
  }
}
