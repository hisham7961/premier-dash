/// What a company owes each tax authority for one filing period, what was paid or given back, and
/// what being late could cost. Over every company at once it is what each of them owes, a line a tax
/// (`balances_of_every.dart`).
///
/// Two authorities are never owed one sum, so nothing here is added up. A payment nobody recorded is
/// not a payment of nought, and says so. A liability goes when it is paid, or by what is recorded here
/// with its document, and turning the register off is neither.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/tax_repository.dart' show TaxRegister;
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show Span;
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'balances_of_every.dart';
import 'common_asks.dart' show today;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'register_at_rest.dart' show StillTakes;
import 'signing_pieces.dart' show daysAway;
import 'tax_in_ledger.dart';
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
      hasSides: true,
      saysNoBooks: saidByAnswer,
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
            lead: 'legal.taxLedger.lead',
          ),
          if (desk.auth.opensPage('legal.taxLedger.register'))
            RowPanel(
              children: [
                for (final register in TaxRegister.values)
                  EntryRow(
                    name: strings('legal.taxLedger.tabs.${register.name}'),
                    goesOn: true,
                    onTap: () => openAndReturn(
                      context,
                      TaxRegisterScreen(auth: auth, filters: filters, register: register),
                    ),
                  ),
              ],
            ),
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
    final LedgerByTax(:taxes, :rest) = LedgerByTax.of(data);
    final known = taxes.where((one) => one.$1.due.isAvailable).toList();
    final unknown = taxes.where((one) => !one.$1.due.isAvailable).toList();
    final standings = TaxStandings.of([for (final (one, _) in taxes) one], today: now);
    final first = taxes.map((one) => one.$1).where((one) => one.owes).firstOrNull;
    // Where nothing leads that is left to pay, the day that comes first of the others is said.
    final next = first ?? TaxBalance.withFirstDay([for (final (one, _) in taxes) one]);
    // What kind of liability it is stands on the rows only where they differ in it.
    final kinds = {for (final (one, _) in taxes) '${one.kind?['key']}'};
    final isOneKind = kinds.length == 1;

    // One reason for all that is not known is said once, by the piece that leads.
    final reasons = {
      for (final (one, _) in unknown)
        one.due.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
    };
    final reason = first == null && reasons.length == 1 ? reasons.first : null;

    String said(String key, [Json? args]) => strings('legal.taxLedger.$key', args);
    TaxInLedger row((TaxBalance, TaxRecords) one) => TaxInLedger(
      one.$1,
      one.$2,
      desk: desk,
      acts: acts,
      may: may,
      now: now,
      saysKind: !isOneKind,
      saysWhy: reason == null,
    );

    return Sides([
      if (isYetToCome || day != null)
        StateLine([
          if (isYetToCome)
            Caution(title: said('asOf.notYet'), news: News.calm)
          else
            Caution(
              title: said('asOf.title', {'on': isolated(formatsOf(context).date(now))}),
              body: [
                inLanguage(strings, day!['note'], day['note_ar']),
                if (day['known_later'] == true) said('asOf.late'),
              ].nonNulls.join(' '),
              news: News.calm,
            ),
        ]),
      ...gripped(
        context,
        above: (grip) => first == null
            ? _Standing(standings, count: taxes.length, reason: reason, grip: grip)
            : _First(first, now: now, grip: grip),
        below: next == null || (next.dueOn == null && !may)
            ? null
            : (grip) => _ItsDay(
                next,
                now: now,
                grip: grip,
                isNamed: first == null,
                act: may && first != null ? acts.pay(first.row, true) : null,
              ),
      ),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (known.isNotEmpty)
              RowPanel(
                title: said('balances.title'),
                about: [
                  if (first != null)
                    '${standings.inWords(strings).first}. ${standings.inWords(strings).skip(1).join(' ')}',
                  if (isOneKind) ?kindInWords(strings, known.first.$1),
                ].join(' '),
                children: [for (final one in known) row(one)],
              ),
            if (unknown.isNotEmpty)
              RowPanel(
                title: said('balances.unknown'),
                about: said('balances.unknownNote'),
                children: [for (final one in unknown) row(one)],
              ),
          ],
        ),
      ),
      if (!isPast)
        AsyncSection<Json>(
          key: const ValueKey('late'),
          called: said('late.title'),
          rows: 1,
          load: () => desk.api.lateness(desk.about),
          builder: (context, answer) => LatenessPanels(answer),
        ),
      if (!rest.isEmpty)
        RowPanel(
          title: said('balances.others'),
          children: [RecordsOfTax(rest, desk: desk, acts: acts, may: may, isNamed: true)],
        ),
      if (may || rowsOf(data['payments']).isEmpty || rowsOf(data['claims']).isEmpty)
        RowPanel(
          title: may ? said('balances.another') : null,
          children: [
            const SizedBox(height: Space.two),
            SmallWords([
              if (rowsOf(data['payments']).isEmpty) said('pay.none'),
              if (data['events'] is List && rowsOf(data['events']).isEmpty) said('event.none'),
              if (rowsOf(data['claims']).isEmpty) said('refund.none'),
            ]),
            const SizedBox(height: Space.three),
            if (may)
              ActRow([
                acts.pay(),
                if (data['events'] is List) acts.change(),
                acts.askBack(),
              ], done: (done) => settled(context, done)),
          ],
        ),
      ExplainNotes([
        for (final kind in rowsOf(data['kinds']))
          '${inLanguage(strings, kind['label'], kind['label_ar'])}: '
              '${inLanguage(strings, kind['note'], kind['note_ar'])}',
        said('pay.note'),
        if (data['events'] is List) said('event.note'),
        said('refund.note'),
      ], title: rowsOf(data['kinds']).isEmpty ? null : said('balances.kinds')),
    ]);
  }
}

/// The tax whose money is wanted first: what is left of it, over what is due and what was paid of it.
class _First extends StatelessWidget {
  const _First(this.one, {required this.now, required this.grip});

  final TaxBalance one;
  final String now;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final left = one.outstanding;
    final isDrawn = one.paid.isAvailable && one.paid.decimal?.isZero == false;
    final measure = Measure(currency: left.currency ?? '', decimals: left.displayDecimals ?? 0);

    return Tile(
      title: taxAndPlace(strings, one.row),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(said('outstanding'), style: context.type.bodyMedium),
                Figure(left, size: FigureSize.lead),
              ],
            ),
            if (isDrawn)
              InHue(
                (hues) => hues.teal,
                child: Parts(
                  [
                    (said('paid'), one.paid.decimal, context.hues.teal.hue),
                    (said('outstanding'), left.decimal, context.hues.coral.hue),
                  ],
                  says: said('due'),
                  measure: measure,
                ),
              )
            else
              Bullet(value: 1, of: 1, color: context.hues.coral.hue, isNotYet: left.isEstimate),
            AboveGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // Where nothing was paid of it and nothing changed it, what is due is the figure over it.
                  if ('${one.due.decimal}' != '${left.decimal}')
                    EntryRow(name: said('due'), figure: Figure(one.due)),
                  if (!isDrawn) paidRow(strings, one),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// How the period stands where nothing is known to be left to pay: settled, not known, or nothing on
/// record. A ring for every tax nobody can put a figure on.
class _Standing extends StatelessWidget {
  const _Standing(this.standings, {required this.count, required this.reason, required this.grip});

  final TaxStandings standings;
  final int count;

  /// Why nothing is known of any of them, where it is the same for all.
  final String? reason;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final [word, ...why] = standings.inWords(strings);
    final unknown = standings.unknown;

    return Tile(
      title: strings('legal.taxLedger.lead'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(word, style: FigureSize.lead.words(context)),
            if (count > 0)
              CountDots(
                [
                  if (count > unknown)
                    (
                      strings('legal.taxLedger.standing.settled'),
                      count - unknown,
                      (hues) => hues.teal,
                    ),
                  if (unknown > 0)
                    (strings('legal.taxLedger.balances.unknown'), unknown, (hues) => hues.amber),
                ],
                says: strings('legal.taxLedger.balances.title'),
                unsure: {if (unknown > 0) count > unknown ? 1 : 0},
              ),
            AboveGrip(grip, child: SmallWords([...why, reason])),
          ],
        ),
      ),
    );
  }
}

/// The day it has to be paid by, how far away that is, and the payment to record.
class _ItsDay extends StatelessWidget {
  const _ItsDay(
    this.one, {
    required this.now,
    required this.grip,
    required this.isNamed,
    required this.act,
  });

  final TaxBalance one;
  final String now;
  final Cuts? grip;

  /// The piece over it is about no single tax, so this one says its name.
  final bool isNamed;
  final RecordAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final due = one.dueOn;
    final isToday = now == today;

    return Tile(
      rank: act == null ? Rank.usual : Rank.signal,
      block: act == null ? (hues) => hues.sky : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: NameText(
                isNamed ? taxAndPlace(strings, one.row) : said('dueOn'),
                style: context.type.titleMedium,
              ),
            ),
            if (due == null)
              Text(said('noDay'), style: context.type.headlineSmall)
            else ...[
              if (isNamed) Text(said('dueOn'), style: context.type.bodyMedium),
              Text(isolated(formatsOf(context).date(due)), style: FigureSize.head.words(context)),
              if (isToday) Text(daysAway(strings, due).text, style: context.type.bodyLarge),
            ],
            if (act case final act?)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: ActRow([act], fill: true, done: (done) => settled(context, done)),
              ),
          ],
        ),
      ),
    );
  }
}
