/// What a company owes each tax authority for one filing period, what was paid or given back, and
/// what being late could cost.
///
/// Two authorities are never owed one sum, so nothing here is added up. A payment nobody recorded is
/// not a payment of nought, and says so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'common_asks.dart' show today;
import 'document_screen.dart';
import 'filing_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'signing_pieces.dart' show daysAway;
import 'tax_lateness.dart';
import 'tax_ledger_acts.dart';
import 'tax_pieces.dart';
import 'tax_register_screen.dart';

class TaxLedgerScreen extends StatelessWidget {
  const TaxLedgerScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.taxLedger,
      title: strings('legal.taxLedger.title'),
      auth: auth,
      filters: filters,
      entity: true,
      period: true,
      now: now,
      regions: (context, subject) {
        final desk = TaxDesk(auth, filters, subject);

        return [
          ...ofTheBooks(
            context,
            desk,
            (book) => [
              AsyncSection<Json>(
                key: ValueKey(book.id),
                rows: 5,
                panel: true,
                load: () => desk.api.settlements(desk.about),
                builder: (context, answer) => _Ledger(desk, mapOf(answer['data'])),
              ),
            ],
          ),
          if (desk.mayReadModelled)
            WaysOn([
              for (final register in TaxRegister.values)
                (
                  title: strings('legal.taxLedger.tabs.${register.name}'),
                  figure: null,
                  signal: Signal.none,
                  page: () => TaxRegisterScreen(auth: auth, filters: filters, register: register),
                ),
            ]),
        ];
      },
    );
  }
}

class _Ledger extends StatelessWidget {
  const _Ledger(this.desk, this.data);

  final TaxDesk desk;
  final Json data;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = SettlementActs(context, desk, taxes: rowsOf(data['taxes']));
    final balances = TaxBalance.all(data);
    final known = balances.where((one) => one.due.isAvailable).toList();
    final unknown = balances.where((one) => !one.due.isAvailable).toList();
    final payments = rowsOf(data['payments']);
    final claims = rowsOf(data['claims']);

    Widget? foot(RecordAct act) =>
        desk.mayRecord ? ActRow([act], done: (said) => settled(context, said)) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        _Lead(TaxStandings.of(balances, today: today)),
        if (known.isNotEmpty)
          Panel(
            title: strings('legal.taxLedger.balances.title'),
            rows: [for (final one in known) _Balance(one, desk: desk, acts: acts)],
          ),
        if (unknown.isNotEmpty)
          Panel(
            title: strings('legal.taxLedger.balances.unknown'),
            note: strings('legal.taxLedger.balances.unknownNote'),
            rows: [for (final one in unknown) _Unknown(one, desk: desk, acts: acts)],
          ),
        AsyncSection<Json>(
          key: const ValueKey('late'),
          title: strings('legal.taxLedger.late.title'),
          load: () => desk.api.lateness(desk.about),
          builder: (context, answer) => LatenessPanels(answer),
        ),
        Panel(
          title: strings('legal.taxLedger.pay.title'),
          note: payments.isEmpty ? null : strings('legal.taxLedger.pay.note'),
          rows: [
            if (payments.isEmpty) NothingYet(strings('legal.taxLedger.pay.none')),
            for (final one in payments) _Payment(one, desk: desk, acts: acts),
          ],
          foot: foot(acts.pay()),
        ),
        Panel(
          title: strings('legal.taxLedger.refund.title'),
          note: claims.isEmpty ? null : strings('legal.taxLedger.refund.note'),
          rows: [
            if (claims.isEmpty) NothingYet(strings('legal.taxLedger.refund.none')),
            for (final one in claims) _Claim(one, desk: desk, acts: acts),
          ],
          foot: foot(acts.askBack()),
        ),
      ],
    );
  }
}

/// How the period stands, in words: how many taxes are still owed, and what is not known beside them.
class _Lead extends StatelessWidget {
  const _Lead(this.standings);

  final TaxStandings standings;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final TaxStandings(:standing, :owed, :late, :unknown) = standings;
    String said(String key) => strings('legal.taxLedger.standing.$key');

    return StandingLead(
      label: strings('legal.taxLedger.lead'),
      standing: standing == Owing.owed
          ? strings.plural('legal.taxLedger.standing.owed', owed)
          : said(standing.name),
      signal: switch (standing) {
        Owing.owed => late > 0 ? Signal.danger : Signal.warning,
        Owing.unknown => Signal.warning,
        Owing.settled => unknown > 0 ? Signal.none : Signal.positive,
        Owing.none => Signal.none,
      },
      why: said('${standing.name}Why'),
      notes: [
        if (late > 0) strings.plural('legal.taxLedger.standing.alsoLate', late),
        if (unknown > 0 && (standing == Owing.owed || standing == Owing.settled))
          strings.plural('legal.taxLedger.standing.alsoUnknown', unknown),
      ],
    );
  }
}

/// What the figures of a tax rest on, and what else has happened to it.
List<String?> _remarks(BuildContext context, TaxBalance one) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  String said(String key, [Json? args]) => strings('legal.taxLedger.balances.$key', args);
  final handedIn = one.filing?['submitted_on'];
  final on = {'on': isolated(formats.date('${handedIn ?? ''}'))};

  return [
    if (one.row['basis'] == 'filed' && handedIn != null) said('filed', on),
    if (one.row['basis'] == 'worked_out')
      handedIn == null ? said('workedOut') : said('filedSilent', on),
    if (mapOf(one.row['duty'])['applies'] == 'unknown') said('open'),
    if (one.entry case final entry?) said('inBooks', {'number': named(entry['number'])}),
    if (one.givenBack.isAvailable) said('givenBack', {'amount': amountIn(strings, one.givenBack)}),
    if (one.awaited.isAvailable && one.awaited.decimal?.isZero == false)
      said('awaited', {'amount': amountIn(strings, one.awaited)}),
  ];
}

class _Balance extends StatelessWidget {
  const _Balance(this.one, {required this.desk, required this.acts});

  final TaxBalance one;
  final TaxDesk desk;
  final SettlementActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final entry = one.entry;

    return PanelRow(
      children: [
        ProseText(taxAndPlace(strings, one.row), style: theme.textTheme.titleMedium),
        if (one.dueOn case final due?) ...[
          Fact(
            said('dueOn'),
            formatsOf(context).date(due),
            note: one.owes ? daysAway(strings, due).text : null,
            tone: one.owes ? daysAway(strings, due).tone : null,
          ),
        ] else
          Fact(said('dueOn'), said('noDay'), quiet: true),
        AmountLine(said('due'), one.due),
        AmountLine(said('paid'), one.paid, instead: said('nonePaid')),
        AmountLine(said('outstanding'), one.outstanding, strong: one.owes),
        ...remarksOf(context, _remarks(context, one)),
        if (one.filing case final filing? when desk.desk.opens('filings'))
          LinkText(
            said('openFiling'),
            onTap: () =>
                openAndReturn(context, FilingScreen(desk: desk.desk, id: idOf(filing['id']))),
          ),
        if (desk.mayRecord)
          ActRow([
            acts.pay(one.row),
            entry == null ? acts.nameEntry(one.row) : acts.forgetEntry(entry),
          ], done: (done) => settled(context, done)),
      ],
    );
  }
}

/// A tax that may be owed and that nobody can put a figure on, with why. A payment of it can still
/// be recorded.
class _Unknown extends StatelessWidget {
  const _Unknown(this.one, {required this.desk, required this.acts});

  final TaxBalance one;
  final TaxDesk desk;
  final SettlementActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PanelRow(
      children: [
        ProseText(taxAndPlace(strings, one.row), style: Theme.of(context).textTheme.titleMedium),
        ...remarksOf(context, [
          one.due.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ]),
        if (one.paid.isAvailable) AmountLine(strings('legal.taxLedger.balances.paid'), one.paid),
        ...remarksOf(context, _remarks(context, one)),
        if (desk.mayRecord) ActRow([acts.pay(one.row)], done: (done) => settled(context, done)),
      ],
    );
  }
}

/// `{amount, currency}` of a row, as a figure somebody recorded.
Metric _recorded(Json row) =>
    Metric(state: MetricState.ok, raw: row['amount'], currency: row['currency'] as String?);

class _Payment extends StatelessWidget {
  const _Payment(this.payment, {required this.desk, required this.acts});

  final Json payment;
  final TaxDesk desk;
  final SettlementActs acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final paper = mapOrNull(payment['paper']);
    String said(String key, [Json? args]) => strings('legal.taxLedger.pay.$key', args);

    return RecordRow(
      title: taxAndPlace(strings, payment),
      end: MoneyText(payment['amount'], currency: payment['currency'] as String?),
      lines: [
        said('line', {
          'on': isolated(formats.date('${payment['paid_on']}')),
          'reference': named(payment['reference']),
        }),
        if (paper == null)
          said('noProof')
        else if (paper['withheld'] == true)
          said('proofWithheld'),
        said('by', {
          'name': named(payment['recorded_by']),
          'on': isolated(formats.date('${payment['recorded_at']}')),
        }),
      ],
      children: [
        if (payment['note'] case final note?) QuoteText('$note'),
        if (paper != null && paper['withheld'] != true)
          LinkText(
            titleOf(strings, paper) ?? '',
            onTap: desk.desk.into(
              'documents',
              () => openPage<void>(context, DocumentScreen(desk: desk.desk, id: idOf(paper['id']))),
            ),
          ),
        if (desk.mayRecord)
          ActRow([
            if (paper == null) acts.addReceipt(payment),
            acts.takeBack(payment),
          ], done: (done) => settled(context, done)),
      ],
    );
  }
}

/// Tax asked back, from the request to the money arriving.
class _Claim extends StatelessWidget {
  const _Claim(this.claim, {required this.desk, required this.acts});

  final Json claim;
  final TaxDesk desk;
  final SettlementActs acts;

  String _step(BuildContext context, Json step) {
    final strings = Strings.of(context);

    return together(strings, [
      inLanguage(strings, step['label'], step['label_ar']),
      isolated(formatsOf(context).date('${step['happened_on']}')),
      if (step['amount'] != null)
        amountIn(strings, _recorded({'amount': step['amount'], 'currency': claim['currency']})),
      if (step['reference'] != null)
        strings('legal.taxLedger.refund.reference', {'reference': named(step['reference'])}),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordRow(
      title: taxAndPlace(strings, claim),
      end: MoneyText(claim['amount'], currency: claim['currency'] as String?),
      chips: [
        SaidChip((
          text: inLanguage(strings, claim['state_label'], claim['state_label_ar']) ?? '',
          tone: switch (claim['state']) {
            'refused' => Urgency.danger,
            'agreed' => Urgency.info,
            _ => null,
          },
        )),
      ],
      children: [
        QuoteText('${claim['basis']}'),
        for (final step in rowsOf(claim['steps'])) ...[
          ...remarksOf(context, [_step(context, step)]),
          if (step['note'] case final note?) QuoteText('$note'),
        ],
        if (desk.mayRecord && rowsOf(claim['may_become']).isNotEmpty)
          ActRow([acts.step(claim)], done: (done) => settled(context, done)),
      ],
    );
  }
}
