/// One of the three registers kept beside the books: tax credits, provisions, or the taxable result
/// of each period with the losses carried from one to the next.
///
/// An entry counts once a second person has approved it, and until it is replaced or taken off. The
/// three read alike, so one page draws them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show amountText, figureOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_credit_pieces.dart';
import 'tax_held_back.dart';
import 'tax_pieces.dart';
import 'tax_register_acts.dart';

class TaxRegisterScreen extends StatelessWidget {
  const TaxRegisterScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.register,
  });

  final AuthController auth;
  final FiltersController filters;
  final TaxRegister register;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxLedger,
    page: 'legal.taxLedger.register',
    title: Strings.of(context)('legal.taxLedger.tabs.${register.name}'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 5,
          panel: true,
          load: () => desk.api.register(register),
          builder: (context, answer) => _Register(desk, register, answer),
        ),
      ];
    },
  );
}

/// The way to the register of credits, for a reader it is open to.
VoidCallback? registerOfCredits(
  BuildContext context,
  AuthController auth,
  FiltersController filters,
) => auth.opens(LegalModule.taxLedger)
    ? () => openAndReturn(
        context,
        TaxRegisterScreen(auth: auth, filters: filters, register: TaxRegister.credits),
      )
    : null;

String _whatAndWhere(Strings strings, Json row) => together(strings, [
  strings('legal.otherTax.tax.${row['tax_type']}'),
  nameOf(strings, row['jurisdiction']),
]);

/// "2 credits in force", "Not approved yet: 1".
class _Counts extends StatelessWidget {
  const _Counts(this.register, this.counts);

  final TaxRegister register;
  final Json counts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    Widget line(String label, String key) =>
        Fact(strings('legal.taxEntry.count.$label'), formats.count(counted(counts[key]).count));

    return Column(
      children: [
        line('inForce', 'carried'),
        line('waiting', 'awaiting_decision'),
        if (register == TaxRegister.credits && (counted(counts['to_review']).count ?? 0) > 0)
          line('toReview', 'to_review'),
      ],
    );
  }
}

class _Register extends StatelessWidget {
  const _Register(this.desk, this.register, this.answer);

  final TaxDesk desk;
  final TaxRegister register;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final entries = RegisterEntry.all(data[register.name]);
    final acts = EntryActs(
      context,
      desk,
      register,
      taxTypes: [for (final one in meta['tax_types'] as List? ?? const []) '$one'],
      abroad: (
        on: [for (final one in listOf(meta['taxed_on'])) '$one'],
        taxes: [for (final one in listOf(meta['taxes_on_a_profit'])) '$one'],
      ),
    );
    String said(String key) => strings('legal.taxEntry.$key');
    String own(String key) => strings('legal.taxEntry.${register.name}.$key');
    List<RegisterEntry> those(bool Function(EntryStanding) are) =>
        entries.where((one) => are(one.standing)).toList();
    final inForce = those((one) => one == EntryStanding.carried);
    final waiting = those((one) => one == EntryStanding.proposed);
    final closed = those((one) => one != EntryStanding.carried && one != EntryStanding.proposed);
    Widget row(RegisterEntry entry) => _Entry(entry, desk: desk, register: register, acts: acts);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        switch (register) {
          TaxRegister.credits => _Credits(data, any: entries.isNotEmpty, inForce: inForce.length),
          TaxRegister.provisions => LeadFigure(
            label: own('lead'),
            metric: Metric.from(data['carried_total']),
            answer: [_Counts(register, mapOf(data['counts']))],
          ),
          TaxRegister.results => _Losses(desk, inForce),
        },
        if (waiting.isNotEmpty)
          Panel(
            title: said('waiting'),
            note: said('waitingNote'),
            rows: [for (final one in waiting) row(one)],
          ),
        Panel(
          title: register == TaxRegister.results ? own('recorded') : said('inForce'),
          note: inForce.isEmpty ? null : said('inForceNote'),
          rows: [
            if (inForce.isEmpty) NothingYet(own(entries.isEmpty ? 'none' : 'noneInForce')),
            for (final one in inForce) row(one),
          ],
          foot: desk.mayRecord && !desk.rests
              ? ActRow([acts.propose()], done: (done) => settled(context, done))
              : null,
        ),
        if (closed.isNotEmpty)
          Panel(title: said('closed'), rows: [for (final one in closed) row(one)]),
        // What a customer held back is read from the documents of the books, which is another right.
        if (register == TaxRegister.credits && desk.auth.may('finance.view_tax'))
          HeldBackAbroad(desk, acts: acts),
        ExplainNotes([
          inLanguage(strings, meta['estimate_note'], meta['estimate_note_ar']),
          inLanguage(strings, meta['eligibility_note'], meta['eligibility_note_ar']),
          inLanguage(strings, meta['result_note'], meta['result_note_ar']),
        ]),
      ],
    );
  }
}

/// Credits are never one sum: each reduces its own tax. So how many there are leads, in words.
class _Credits extends StatelessWidget {
  const _Credits(this.data, {required this.any, required this.inForce});

  final Json data;
  final bool any;
  final int inForce;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxEntry.credits.$key');

    return StandingLead(
      label: said('lead'),
      standing: !any
          ? said('none')
          : inForce == 0
          ? said('noneInForce')
          : strings.plural('legal.taxEntry.credits.some', inForce),
      why: !any
          ? said('noneWhy')
          : inForce == 0
          ? strings('legal.taxEntry.waitingNote')
          : said('someWhy'),
      facts: [_Counts(TaxRegister.credits, mapOf(data['counts']))],
    );
  }
}

class _Entry extends StatelessWidget {
  const _Entry(this.entry, {required this.desk, required this.register, required this.acts});

  final RegisterEntry entry;
  final TaxDesk desk;
  final TaxRegister register;
  final EntryActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final row = entry.row;
    final standing = entry.standing;
    final figure = entry.figure;
    final (mayRecord, mayDecide) = desk.rests ? (false, false) : (desk.mayRecord, desk.mayDecide);
    final approval = entry.approval;
    Future<void> done(Object said) => settled(context, said);

    return RecordRow(
      title: _whatAndWhere(strings, row),
      end: MoneyText(figure.raw, currency: figure.currency, decimals: figure.displayDecimals),
      lines: [
        isolated(
          formatsOf(context)
                  .range('${mapOf(row['period'])['from']}', '${mapOf(row['period'])['to']}') ??
              '',
        ),
        if (register == TaxRegister.credits) ...[
          strings('legal.taxEntry.credits.mayLine.${row['eligibility']}'),
          ...paidAbroad(strings, row),
          strings('legal.taxEntry.credits.${entry.hasPaper ? 'proven' : 'unproven'}'),
          if (mapOf(row['paper'])['withheld'] == true)
            strings('legal.taxEntry.credits.paperWithheld'),
        ],
        if (row['supersedes_id'] != null && standing != EntryStanding.carried)
          strings('legal.taxEntry.revises'),
        if (row['release_note'] ?? row['decision_note'] case final why?)
          strings('legal.taxEntry.note', {'why': named(why)}),
      ],
      chips: [
        if (standing != EntryStanding.carried && standing != EntryStanding.proposed)
          StatusChip(strings('legal.taxEntry.status.${standing.name}')),
      ],
      children: [
        if (inLanguage(strings, figure.basis, figure.basisAr) case final basis?) QuoteText(basis),
        if (register == TaxRegister.credits) ...proofOf(context, desk, row),
        if (standing == EntryStanding.proposed)
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: approval,
            may: approval == null ? mayRecord : mayDecide,
            ask: acts.ask(row),
            carryOut: acts.approve(row),
            others: [if (mayDecide) acts.reject(row), if (mayRecord) acts.withdraw(row)],
            done: done,
          ),
        if (standing == EntryStanding.carried && approval != null)
          ApprovalStep(
            auth: desk.auth,
            filters: desk.filters,
            approval: approval,
            may: mayDecide,
            ask: acts.askRelease(row),
            carryOut: acts.release(row),
            done: done,
          ),
        if (standing == EntryStanding.carried && approval == null && mayRecord)
          ActRow([acts.revise(row), acts.askRelease(row)], done: done),
      ],
    );
  }
}

/// What is left of the losses of one tax in one place, and how each period used them.
class _Losses extends StatefulWidget {
  const _Losses(this.desk, this.inForce);

  final TaxDesk desk;

  /// The results in force, which the schedule is worked out from.
  final List<RegisterEntry> inForce;

  @override
  State<_Losses> createState() => _LossesState();
}

class _LossesState extends State<_Losses> {
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Every tax and place there is a result in force for. A schedule is about one of them.
    final kept = <String, Json>{
      for (final one in widget.inForce)
        '${one.row['tax_type']} ${mapOf(one.row['jurisdiction'])['id']}': one.row,
    };
    if (kept.isEmpty) return Card(child: NothingYet(strings('legal.taxLoss.none')));

    final which = kept.containsKey(_chosen) ? _chosen! : kept.keys.first;
    final row = kept[which]!;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (kept.length > 1)
          ChoiceMenu<String>(
            value: which,
            label: strings('legal.taxLoss.which'),
            choices: [for (final one in kept.entries) (one.key, _whatAndWhere(strings, one.value))],
            onChanged: (value) => setState(() => _chosen = value),
          ),
        AsyncSection<Json>(
          key: ValueKey(which),
          panel: true,
          load: () => widget.desk.api.losses(
            tax: '${row['tax_type']}',
            place: idOf(mapOf(row['jurisdiction'])['id']),
          ),
          builder: (context, answer) => _Schedule(
            mapOf(answer['data']),
            kept.length > 1 ? null : _whatAndWhere(strings, row),
          ),
        ),
      ],
    );
  }
}

class _Schedule extends StatelessWidget {
  const _Schedule(this.data, this.about);

  final Json data;

  /// Which tax and place it is about, where the reader had none to choose between.
  final String? about;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final periods = rowsOf(data['periods']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.taxEntry.results.lead'),
          metric: Metric.from(data['closing_balance']),
          scope: [
            if (data['closing_as_at'] case final day?)
              ProseText(
                strings('legal.taxLoss.asAt', {'on': isolated(formatsOf(context).date('$day'))}),
              ),
            if (about case final words?) ProseText(words),
          ],
        ),
        if (periods.isNotEmpty)
          Panel(
            title: strings('legal.taxLoss.title'),
            note: strings('legal.taxLoss.notApproved', {'currency': data['currency']}),
            rows: [
              for (final period in periods) _Period(period, last: identical(period, periods.last)),
            ],
          ),
        ExplainNotes([inLanguage(strings, data['methodology'], data['methodology_ar'])]),
      ],
    );
  }
}

/// One period of the schedule: what came in, what was used, and what went on to the next.
class _Period extends StatelessWidget {
  const _Period(this.period, {required this.last});

  final Json period;

  /// Only the last says what is still carried: an earlier one has been used since.
  final bool last;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final movement = mapOf(period['movement']);
    final days = mapOf(period['period']);
    final used = figureOf(movement['utilised'])?.decimal?.isZero == false;
    String said(String key, [Json? args]) => strings('legal.taxLoss.$key', args);
    String amount(Object? money) => amountText(strings, money);

    return PanelRow(
      children: [
        ProseText(
          formats.range('${days['from']}', '${days['to']}') ?? '',
          style: Theme.of(context).textTheme.titleMedium,
        ),
        for (final (key, money) in [
          ('result', period['result']),
          ('opening', period['opening_balance']),
          ('used', movement['utilised']),
          ('expired', movement['expired']),
          ('closing', period['closing_balance']),
        ])
          if (figureOf(money) case final figure?)
            AmountLine(said(key), figure, strong: key == 'closing'),
        ...remarksOf(context, [
          if (used && period['ceiling'] != null)
            said('ceiling', {'amount': amount(period['ceiling'])}),
          if (used && period['profit_after_losses'] != null)
            said('taxed', {'amount': amount(period['profit_after_losses'])}),
          if (last)
            for (final one in rowsOf(period['carried']))
              said(one['last_day'] == null ? 'forever' : 'last', {
                'amount': amount(one['left']),
                'period': isolated(formats.date('${mapOf(one['arose_in'])['to']}')),
                if (one['last_day'] case final day?) 'on': isolated(formats.date('$day')),
              }),
          if (mapOrNull(period['carry_back']) case final back?)
            inLanguage(strings, back['note'], back['note_ar']),
        ]),
      ],
    );
  }
}
