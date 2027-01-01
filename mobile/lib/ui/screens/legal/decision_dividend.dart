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
import '../../kit/kit.dart' hide Choice;
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf, sayDone, showSheet;
import 'company_forms.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'decision_acts.dart' show writeAndOpen;
import 'decision_screen.dart';
import 'law_pieces.dart' show openRule;
import 'paper_pieces.dart';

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

/// The day of payment has passed, and not all of it is on record as paid.
bool isOverdue(Json dividend) => rowsOf(dividend['notes']).any((note) => note['key'] == _dayPassed);

const _dayPassed = 'day_of_payment_passed';

/// Whose payment it was has to be read before one can be written down, and nothing is due of a draft.
bool mayWritePayment(CompanyDesk desk, Json dividend) =>
    desk.mayWrite &&
    desk.may('legal.view_sensitive_parties') &&
    dividend['state'] == 'due' &&
    rowsOf(dividend['owners']).isNotEmpty;

// ─── What each owner is due ───

class DividendOwners extends StatelessWidget {
  const DividendOwners(this.desk, this.dividend, {super.key, this.grip, this.isNoted = false});

  final CompanyDesk desk;

  /// `dividend` of the answer about one decision.
  final Json dividend;
  final Cuts? grip;

  /// The piece over it says already that the day of payment has passed.
  final bool isNoted;

  /// Nobody is given a part where the owners on record do not say whose the money is.
  bool get _isDivided => dividend['because'] == null;

  static double _share(Json owner) => double.tryParse('${owner['percentage']}') ?? 0;

  /// An owner by what is due, and behind it what is held back of it, paid and still to come.
  Widget _owner(BuildContext context, Json owner) {
    final strings = Strings.of(context);
    final remarks = [
      if (owner['over'] != null)
        strings('legal.dividend.over', {'amount': _written(owner['over'])}),
      if (owner['differs'] == true)
        strings('legal.dividend.differs', {'amount': _written(owner['tax'])}),
    ];

    return FoldRow(
      name: isolated(_ownerOf(strings, owner)),
      about: shareText(owner['percentage']),
      figure: Figure(Metric.from(owner['due'])),
      state: remarks.isEmpty ? null : NewsMark(remarks.first, news: News.watch),
      within: within([
        Pairs([
          for (final (of, name) in const [
            ('tax', 'tax'),
            ('after_tax', 'after'),
            ('paid', 'paid'),
            ('left', 'left'),
          ])
            (strings('legal.dividend.$name'), Figure(Metric.from(owner[of]))),
        ]),
        for (final remark in remarks.skip(1)) ProseText(remark, style: context.type.bodyMedium),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final owners = rowsOf(dividend['owners']);
    final shares = [for (final owner in owners) _share(owner)]..sort((a, b) => b.compareTo(a));
    final all = shares.fold<double>(0, (sum, one) => sum + one);
    final totals = mapOf(dividend['totals']);
    final says = [
      if (_isDivided && dividend['record_day_is'] == 'record_day')
        strings('legal.dividend.onRecordDay', {'on': dayIn(strings, dividend['record_day'])}),
      if (!_isDivided) textIn(strings, dividend['because']),
      for (final note in rowsOf(dividend['notes']))
        if (!isNoted || note['key'] != _dayPassed) textIn(strings, note),
    ];

    /// Each reason and each rule once, and whom it is about.
    List<FigureNote> about(String of) => figureNotes(
      [
        if (_isDivided)
          for (final owner in owners) (isolated(_ownerOf(strings, owner)), Metric.from(owner[of])),
      ],
      strings,
      basis: true,
    );
    final notes = [...about('tax'), ...about('left')];
    final rules = {
      for (final owner in owners)
        mapOf(owner['rule'])['rule_version_id']: ?mapOrNull(owner['rule']),
    };

    return HeldPart(
      grip: grip,
      title: strings('legal.dividend.title'),
      about: strings('legal.dividend.body'),
      children: [
        if (all > 0)
          InHue(
            (hues) => hues.violet,
            child: ShareBand(
              shares,
              unknown: all < 100 ? 100 - all : 0,
              isWrong: all > 100,
              high: Space.six,
            ),
          ),
        for (final words in says) ProseText(words, style: context.type.bodyLarge),
        if (owners.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final owner in owners)
                if (_isDivided)
                  _owner(context, owner)
                else
                  EntryRow(
                    name: isolated(_ownerOf(strings, owner)),
                    figureText: shareText(owner['percentage']),
                  ),
            ],
          ),
        // What was declared, paid and is still to come of all of them stands on the lead.
        if (totals['tax'] != null || totals['after_tax'] != null)
          Pairs([
            for (final (of, name) in const [('tax', 'tax'), ('after_tax', 'after')])
              if (totals[of] != null)
                (
                  '${strings('legal.dividend.$name')} (${strings('legal.dividend.all')})',
                  Figure(Metric.from(totals[of])),
                ),
          ]),
        for (final note in notes)
          ProseText(
            note.all ? note.text : '${formatsOf(context).list(note.labels)}: ${note.text}',
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        for (final MapEntry(key: version, value: rule) in rules.entries)
          EntryRow(
            name: strings('legal.dividend.openRule', {'name': named(titleOf(strings, rule))}),
            goesOn: true,
            onTap: () => openRule(
              context,
              Desk(auth: desk.auth, filters: desk.filters, entity: desk.company),
              version,
            ),
          ),
      ],
    );
  }
}

// ─── What was paid ───

/// The day of payment has passed: that it has, and the way to write down what was paid.
class PaymentDue extends StatelessWidget {
  const PaymentDue(this.forms, this.act, {super.key, this.grip, required this.written});

  final RecordForms forms;
  final Json act;
  final Cuts? grip;
  final Future<void> Function() written;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final note = rowsOf(mapOf(act['dividend'])['notes'])
        .where((note) => note['key'] == _dayPassed)
        .firstOrNull;

    return HeldPart(
      grip: grip,
      rank: Rank.signal,
      title: strings('legal.folder.nextStep'),
      children: [
        // Its ink is that of the ground it stands on.
        Builder(
          builder: (context) => ProseText(textIn(strings, note), style: context.type.titleMedium),
        ),
        ActRow([
          RecordAct(
            strings('legal.dividend.payment.add'),
            () => forms.writePayment(context, act),
            primary: true,
          ),
        ], done: (_) => written()),
      ],
    );
  }
}

/// What is on record as paid, the latest first.
class DividendPayments {
  const DividendPayments(this.forms, this.act, {required this.onWritten, this.isOffered = false});

  final RecordForms forms;
  final Json act;
  final Future<void> Function() onWritten;

  /// Writing one down stands on the signal over it already.
  final bool isOffered;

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

  /// Null for a draft: nobody is due anything of it, and nothing was paid of it.
  RecordPanel? panel(BuildContext context) {
    final strings = Strings.of(context);
    final dividend = mapOf(act['dividend']);
    final owners = rowsOf(dividend['owners']);
    final rows = [
      for (final owner in owners)
        for (final one in rowsOf(owner['payments'])) _row(strings, one),
      for (final one in rowsOf(dividend['others'])) _row(strings, one, isAnOwner: false),
    ]..sort((a, b) => '${b.record['paid_on']}'.compareTo('${a.record['paid_on']}'));
    final takenBack = rowsOf(dividend['taken_back']);
    if (dividend['state'] == 'proposed' && rows.isEmpty && takenBack.isEmpty) return null;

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
      foot: !isOffered && mayWritePayment(forms.desk, dividend)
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
        about: decisionTitle(strings, act),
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
      about: together(strings, [
        payment['to'] as String? ?? strings('legal.record.nameWithheld'),
        _written(payment['amount']),
        dayIn(strings, payment['paid_on']),
      ]),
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
    final dividends = [
      for (final act in acts)
        if (act['kind'] == dividendDeclaration) act,
    ];

    final write = forms.desk.mayWrite
        ? ActRow([
            RecordAct(
              strings('legal.decision.write'),
              () => writeAndOpen(context, forms, kinds: const [dividendDeclaration]),
            ),
          ], done: (_) => onWritten())
        : null;
    // None yet: one line that says so, with the way to the first.
    if (dividends.isEmpty) {
      return RowPanel(
        children: [
          EntryRow(
            name: strings('legal.owners.dividends'),
            about: strings('legal.owners.noDividends'),
            figure: write == null ? null : IntrinsicWidth(child: write),
          ),
        ],
      );
    }

    return RowPanel(
      title: strings('legal.owners.dividends'),
      foot: write,
      children: [
        for (final act in dividends)
          EntryRow(
            name: isolated(decisionTitle(strings, act)),
            about: together(strings, [decidedWhen(strings, act), dividendLine(strings, act)]),
            state: RecordFold.stateOf(decisionStanding(strings, act)),
            beneath: _paidOf(act),
            goesOn: true,
            onTap: () => openPage<void>(
              context,
              DecisionScreen(desk: forms.desk, id: idOf(act['id']), onWritten: onWritten),
            ),
          ),
        Text(
          strings('legal.owners.dividendsBody'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ],
    );
  }

  /// How much of what was decided has reached the owners.
  static Widget? _paidOf(Json act) {
    final said = mapOf(mapOf(act['dividend_paid'])['paid']);
    final declared = double.tryParse('${mapOf(act['particulars'])['total_amount']}') ?? 0;
    final paid = double.tryParse('${said['value']}');
    if (paid == null || declared <= 0) return null;

    return ExcludeSemantics(
      child: InHue(
        (hues) => hues.azure,
        child: Bullet(value: paid, of: declared, high: 8),
      ),
    );
  }
}
