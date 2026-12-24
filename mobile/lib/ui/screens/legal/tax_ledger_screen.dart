/// What a company owes each tax authority for one filing period, what was paid or given back, and
/// what being late could cost. Over every company at once it is what each of them owes, a line a tax
/// (`balances_of_every.dart`).
///
/// Two authorities are never owed one sum, so nothing here is added up. A payment nobody recorded is
/// not a payment of nought, and says so. A liability goes when it is paid, or by what is recorded here
/// with its document, and turning the register off is neither.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'balances_of_every.dart';
import 'common_asks.dart' show today;
import 'compliance_pieces.dart' show StateChip;
import 'document_screen.dart';
import 'filing_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'register_at_rest.dart' show StillTakes;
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
      several: true,
      period: true,
      now: now,
      follows: const {ViewPart.day, ViewPart.form},
      stillTakes: StillTakes.liability,
      regions: (context, subject) {
        final desk = TaxDesk(auth, filters, subject);
        // An earlier day shows what was on record by then. One still to come is no answer of this
        // ledger, and it says that it shows today.
        final chosen = subject.view[ViewPart.day.parameter];
        final asOf = chosen != null && chosen.compareTo(today) < 0 ? chosen : null;

        if (subject.every) {
          Future<Json> page(int page) =>
              desk.api.settlements({...subject.period.span, ...subject.view, 'page': page});

          return [
            AsyncSection<Json>(
              rows: 5,
              panel: true,
              load: () => page(1),
              builder: (context, answer) => BalancesOfEvery(
                answer,
                desk: desk,
                chosen: chosen,
                page: page,
                kindOf: _kindOf,
                ledger: () => TaxLedgerScreen(auth: auth, filters: filters, now: now),
              ),
            ),
          ];
        }

        return [
          ...ofTheBooks(
            context,
            desk,
            (book) => [
              AsyncSection<Json>(
                key: ValueKey(book.key),
                rows: 5,
                panel: true,
                load: () => desk.api.settlements({...desk.about, 'as_of': ?asOf}),
                builder: (context, answer) => _Ledger(
                  desk,
                  mapOf(answer['data']),
                  isPast: asOf != null,
                  isYetToCome: chosen != null && chosen.compareTo(today) > 0,
                ),
              ),
            ],
          ),
          if (desk.auth.opensPage('legal.taxLedger.register'))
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
  const _Ledger(this.desk, this.data, {this.isPast = false, this.isYetToCome = false});

  final TaxDesk desk;
  final Json data;

  /// It is read as it stood on an earlier day, on which nothing is written any more.
  final bool isPast;

  /// The day chosen for the center is still to come, and this shows today.
  final bool isYetToCome;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = SettlementActs(
      context,
      desk,
      taxes: rowsOf(data['taxes']),
      kinds: rowsOf(data['event_kinds']),
    );
    final may = !isPast && desk.mayRecord;
    final day = mapOrNull(data['as_of']);
    final now = day == null ? today : '${day['day']}';
    final events = rowsOf(data['events']);
    final kinds = rowsOf(data['kinds']);
    final balances = TaxBalance.all(data);
    final known = balances.where((one) => one.due.isAvailable).toList();
    final unknown = balances.where((one) => !one.due.isAvailable).toList();
    final payments = rowsOf(data['payments']);
    final claims = rowsOf(data['claims']);

    String said(String key, [Json? args]) => strings('legal.taxLedger.$key', args);
    Widget? foot(RecordAct act) =>
        may ? ActRow([act], done: (said) => settled(context, said)) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        if (isYetToCome) ProseText(said('asOf.notYet')),
        if (day != null)
          SectionCard(
            title: said('asOf.title', {'on': isolated(formatsOf(context).date(now))}),
            child: ProseText(
              [
                inLanguage(strings, day['note'], day['note_ar']),
                if (day['known_later'] == true) said('asOf.late'),
              ].nonNulls.join(' '),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
          ),
        _Lead(TaxStandings.of(balances, today: now)),
        if (known.isNotEmpty)
          Panel(
            title: strings('legal.taxLedger.balances.title'),
            rows: [
              for (final one in known) _Balance(one, desk: desk, acts: acts, may: may, now: now),
            ],
          ),
        if (unknown.isNotEmpty)
          Panel(
            title: strings('legal.taxLedger.balances.unknown'),
            note: strings('legal.taxLedger.balances.unknownNote'),
            rows: [for (final one in unknown) _Unknown(one, desk: desk, acts: acts, may: may)],
          ),
        if (data['events'] is List)
          Panel(
            title: said('event.title'),
            note: said('event.note'),
            rows: [
              if (events.isEmpty) NothingYet(said('event.none')),
              for (final one in events) _Change(one, desk: desk, acts: acts, may: may),
            ],
            foot: foot(acts.change()),
          ),
        if (!isPast)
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
            for (final one in payments) _Payment(one, desk: desk, acts: acts, may: may),
          ],
          foot: foot(acts.pay()),
        ),
        Panel(
          title: strings('legal.taxLedger.refund.title'),
          note: claims.isEmpty ? null : strings('legal.taxLedger.refund.note'),
          rows: [
            if (claims.isEmpty) NothingYet(strings('legal.taxLedger.refund.none')),
            for (final one in claims) _Claim(one, desk: desk, acts: acts, may: may),
          ],
          foot: foot(acts.askBack()),
        ),
        if (kinds.isNotEmpty)
          FoldedParts([
            (
              title: said('balances.kinds'),
              said: null,
              children: [
                for (final kind in kinds)
                  Fact(
                    inLanguage(strings, kind['label'], kind['label_ar']) ?? '',
                    inLanguage(strings, kind['note'], kind['note_ar']) ?? '',
                  ),
              ],
            ),
          ]),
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
    final TaxStandings(:standing, :owed, :late, :unknown, :someEnded) = standings;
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
      why: said(standing == Owing.settled && someEnded ? 'endedWhy' : '${standing.name}Why'),
      notes: [
        if (late > 0) strings.plural('legal.taxLedger.standing.alsoLate', late),
        if (unknown > 0 && (standing == Owing.owed || standing == Owing.settled))
          strings.plural('legal.taxLedger.standing.alsoUnknown', unknown),
      ],
    );
  }
}

/// Whether a tax is on record, estimated or settled, in words.
Widget? _kindOf(Strings strings, TaxBalance one) => switch (one.kind) {
  final kind? => StateChip(
    inLanguage(strings, kind['label'], kind['label_ar']) ?? '',
    switch (kind['key']) {
      'settled_liability' => Signal.positive,
      'estimated_obligation' => Signal.info,
      'owed_back' => Signal.none,
      _ => Signal.warning,
    },
  ),
  null => null,
};

/// What the figures of a tax rest on, what was added to it or taken off, and how the cash forecast
/// counts it.
List<String?> _remarks(BuildContext context, TaxBalance one, Json period) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  String said(String key, [Json? args]) => strings('legal.taxLedger.balances.$key', args);
  Json on(Object? day) => {'on': isolated(formats.date('$day'))};
  String? amount(String key, Metric? of) =>
      of != null && of.isAvailable && of.decimal?.isZero == false
      ? said(key, {'amount': amountIn(strings, of)})
      : null;

  final handedIn = one.filing?['submitted_on'];
  final own = mapOf(one.row['period']);
  final assessed = mapOrNull(one.row['assessment']);
  final books = mapOf(one.entry?['said']);
  final waiting = (one.row['waiting'] as num?)?.toInt() ?? 0;

  return [
    if (own.isNotEmpty && (own['from'] != period['from'] || own['to'] != period['to']))
      said('forDays', {'days': isolated(formats.range('${own['from']}', '${own['to']}') ?? '')}),
    if (one.row['basis'] == 'assessed' && assessed != null)
      said('assessed', on(assessed['happened_on'])),
    if (one.row['basis'] == 'filed' && handedIn != null) said('filed', on(handedIn)),
    if (one.row['basis'] == 'worked_out')
      handedIn == null ? said('workedOut') : said('filedSilent', on(handedIn)),
    if (one.row['turned_down'] == true) said('turnedDown'),
    if (mapOf(one.row['duty'])['applies'] == 'unknown') said('open'),
    if (one.entry case final entry?)
      said(entry['waits'] == true ? 'named' : 'inBooks', {'number': named(entry['number'])}),
    inLanguage(strings, books['en'], books['ar']),
    amount('beyondBooks', one.beyondBooks),
    for (final open in one.offered)
      said('offered', {
        'number': named(open['number']),
        'on': isolated(formats.date('${open['dated']}')),
        'amount': amountIn(strings, _recorded(open)),
      }),
    amount('saidPaid', one.saidPaid),
    amount('charged', one.charged),
    amount('charge', one.charge),
    amount('removed', one.removed),
    amount('givenBack', one.givenBack),
    amount('awaited', one.awaited),
    if (waiting > 0) strings.plural('legal.taxLedger.balances.waiting', waiting),
    if (const {
      'beyond_its_parts',
      'in_its_parts',
      'in_a_longer_period',
    }.contains(one.row['counted_how']))
      said('counted.${one.row['counted_how']}'),
    if (one.row['overlaps'] == true) said('overlaps'),
    if (one.row['known_later'] == true) said('knownLater'),
  ];
}

class _Balance extends StatelessWidget {
  const _Balance(
    this.one, {
    required this.desk,
    required this.acts,
    required this.may,
    required this.now,
  });

  final TaxBalance one;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// The day it is read on.
  final String now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final entry = one.entry;
    final isToday = now == today;

    return PanelRow(
      children: [
        ProseText(taxAndPlace(strings, one.row), style: theme.textTheme.titleMedium),
        if (_kindOf(strings, one) case final kind?)
          Align(alignment: AlignmentDirectional.centerStart, child: kind),
        if (one.dueOn case final due?) ...[
          Fact(
            said('dueOn'),
            formatsOf(context).date(due),
            note: one.owes && isToday ? daysAway(strings, due).text : null,
            tone: one.owes && isToday ? daysAway(strings, due).tone : null,
          ),
        ] else
          Fact(said('dueOn'), said('noDay'), quiet: true),
        AmountLine(said('due'), one.due),
        AmountLine(
          said('paid'),
          one.paid,
          instead: said(one.saidPaid == null ? 'nonePaid' : 'noneShown'),
        ),
        AmountLine(said('outstanding'), one.outstanding, strong: one.owes),
        ...remarksOf(context, _remarks(context, one, desk.about)),
        if (one.filing case final filing? when desk.desk.opens('filings'))
          LinkText(
            said('openFiling'),
            onTap: () =>
                openAndReturn(context, FilingScreen(desk: desk.desk, id: idOf(filing['id']))),
          ),
        if (may)
          ActRow([
            acts.pay(one.row),
            // Only a company's ledger in Odoo has an entry a tax can be tied to.
            if (entry?['waits'] == true) acts.proveEntry(entry!),
            if (entry != null)
              acts.forgetEntry(entry)
            else if (!desk.book!.isOwn)
              acts.nameEntry(one.row),
            acts.change(one.row),
          ], done: (done) => settled(context, done)),
      ],
    );
  }
}

/// A tax that may be owed and that nobody can put a figure on, with why. A payment of it can still
/// be recorded.
class _Unknown extends StatelessWidget {
  const _Unknown(this.one, {required this.desk, required this.acts, required this.may});

  final TaxBalance one;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return PanelRow(
      children: [
        ProseText(taxAndPlace(strings, one.row), style: Theme.of(context).textTheme.titleMedium),
        if (_kindOf(strings, one) case final kind?)
          Align(alignment: AlignmentDirectional.centerStart, child: kind),
        ...remarksOf(context, [
          one.due.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
        ]),
        if (one.paid.isAvailable) AmountLine(strings('legal.taxLedger.balances.paid'), one.paid),
        ...remarksOf(context, _remarks(context, one, desk.about)),
        if (may)
          ActRow([acts.pay(one.row), acts.change(one.row)], done: (done) => settled(context, done)),
      ],
    );
  }
}

/// `{amount, currency}` of a row, as a figure somebody recorded.
Metric _recorded(Json row) =>
    Metric(state: MetricState.ok, raw: row['amount'], currency: row['currency'] as String?);

/// What changed a liability without being a payment. One that was refused or taken back stays on the
/// list: nothing else takes a liability away, so each names its document, who recorded it and who
/// approved it.
class _Change extends StatelessWidget {
  const _Change(this.event, {required this.desk, required this.acts, required this.may});

  final Json event;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final state = mapOf(event['state']);
    final kind = mapOf(event['kind']);
    final paper = mapOrNull(event['paper']);
    final letter = mapOrNull(event['correspondence']);
    final approval = mapOrNull(event['approval']);
    final withdrawing = mapOrNull(event['take_back']);
    final withdrawn = mapOrNull(event['withdrawn']);
    String said(String key, [Json? args]) => strings('legal.taxLedger.event.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));
    String? answered(Json? request, Map<String, String> words) =>
        switch (words[request?['status']]) {
          final word? => said(word, {
            'name': named(request!['decided_by']),
            'on': day(request['decided_at']),
          }),
          null => null,
        };

    return RecordRow(
      title: together(strings, [
        inLanguage(strings, kind['label'], kind['label_ar']),
        taxAndPlace(strings, event),
      ]),
      end: MoneyText(event['amount'], currency: event['currency'] as String?),
      chips: [
        StateChip(
          inLanguage(strings, state['label'], state['label_ar']) ?? '',
          switch (state['key']) {
            'stands' => Signal.positive,
            'waiting' => Signal.warning,
            'refused' => Signal.danger,
            _ => Signal.none,
          },
        ),
      ],
      lines: [
        event['reference'] == null
            ? day(event['happened_on'])
            : said('line', {
                'on': day(event['happened_on']),
                'reference': named(event['reference']),
              }),
        if (event['due_on'] case final due?) said('payBy', {'on': day(due)}),
        if (paper == null && letter == null)
          said('noPaper')
        else if (paper?['withheld'] == true)
          said('paperWithheld'),
        if (letter != null)
          letter['withheld'] == true
              ? said('letterWithheld')
              : said('letter', {
                  'subject': named(
                    inLanguage(strings, letter['subject'], letter['subject_ar']) ??
                        letter['reference'],
                  ),
                }),
        strings('legal.taxLedger.pay.by', {
          'name': named(event['recorded_by']),
          'on': day(event['recorded_at']),
        }),
        answered(approval, const {'approved': 'approved', 'rejected': 'refused'}),
        if (withdrawing?['status'] == 'pending')
          said('takeBackWaits', {'name': named(withdrawing!['asked_by'])}),
        answered(withdrawing, const {'rejected': 'takeBackRefused'}),
        if (withdrawn != null)
          said('withdrawn', {
            'name': named(withdrawn['by']),
            'on': day(withdrawn['at']),
            'reason': named(withdrawn['reason']),
          }),
      ],
      children: [
        QuoteText('${event['reason']}'),
        if (paper != null && paper['withheld'] != true)
          LinkText(
            titleOf(strings, paper) ?? '',
            onTap: () =>
                openPage<void>(context, DocumentScreen(desk: desk.desk, id: idOf(paper['id']))),
          ),
        if (approval?['status'] == 'pending')
          LinkText(
            strings('legal.shared.openApprovals'),
            onTap: () =>
                openAndReturn(context, LegalModule.approvals.screen(desk.auth, desk.filters)),
          ),
        if (may && event['may_be_taken_back'] == true)
          ActRow([acts.takeBackChange(event)], done: (done) => settled(context, done)),
      ],
    );
  }
}

class _Payment extends StatelessWidget {
  const _Payment(this.payment, {required this.desk, required this.acts, required this.may});

  final Json payment;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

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
        if (may)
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
  const _Claim(this.claim, {required this.desk, required this.acts, required this.may});

  final Json claim;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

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
        if (may && rowsOf(claim['may_become']).isNotEmpty)
          ActRow([acts.step(claim)], done: (done) => settled(context, done)),
      ],
    );
  }
}
