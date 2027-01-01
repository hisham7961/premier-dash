/// One tax of the ledger with everything that is on record about it: how it stands, its payments, what
/// changed it and what was asked back. A row that opens; what belongs to a tax without a row stands
/// under the list by itself.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_ledger.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'common_asks.dart' show today;
import 'filing_screen.dart';
import 'legal_modules.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'signing_pieces.dart' show daysAway;
import 'tax_ledger_acts.dart';
import 'tax_pieces.dart';

/// Whether a tax is on record, estimated or settled, in a word.
String? kindInWords(Strings strings, TaxBalance one) => switch (one.kind) {
  final kind? => switch (inLanguage(strings, kind['label'], kind['label_ar'])) {
    final words? => '$words.',
    null => null,
  },
  null => null,
};

extension StandingInWords on TaxStandings {
  /// How the period stands in a word, and after it what that means and what is not known beside it.
  List<String> inWords(Strings strings) {
    String said(String key) => strings('legal.taxLedger.standing.$key');

    return [
      standing == Owing.owed
          ? strings.plural('legal.taxLedger.standing.owed', owed)
          : said(standing.name),
      said(standing == Owing.settled && someEnded ? 'endedWhy' : '${standing.name}Why'),
      if (late > 0) strings.plural('legal.taxLedger.standing.alsoLate', late),
      if (unknown > 0 && (standing == Owing.owed || standing == Owing.settled))
        strings.plural('legal.taxLedger.standing.alsoUnknown', unknown),
    ];
  }
}

/// What was paid of it. With no payment on record it says so, for that is not a payment of nought.
Widget paidRow(Strings strings, TaxBalance one) {
  final name = strings('legal.taxLedger.balances.paid');

  return one.paid.isAvailable || one.paid.isRange
      ? EntryRow(name: name, figure: Figure(one.paid))
      : EntryRow(
          name: name,
          figureText: strings(
            'legal.taxLedger.balances.${one.saidPaid == null ? 'nonePaid' : 'noneShown'}',
          ),
        );
}

/// What the figures of a tax rest on, what was added to it or taken off, and how the cash forecast
/// counts it.
List<String?> remarksOn(BuildContext context, TaxBalance one, Json period) {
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
        'amount': amountIn(strings, recordedAmount(open)),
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

/// A tax by its name, its day and what is left of it. How that comes about, what is on record and what
/// can be recorded opens under it.
class TaxInLedger extends StatelessWidget {
  const TaxInLedger(
    this.one,
    this.records, {
    super.key,
    required this.desk,
    required this.acts,
    required this.may,
    required this.now,
    required this.saysKind,
    this.saysWhy = false,
  });

  final TaxBalance one;
  final TaxRecords records;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// The day it is read on.
  final String now;

  /// The taxes of the list differ in what kind of liability they are.
  final bool saysKind;

  /// Why nobody can put a figure on it stands in its row, since the others have another reason.
  final bool saysWhy;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final left = one.outstanding;
    final isLate = one.lateOn(now);
    final why = saysWhy && !one.due.isAvailable
        ? one.due.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))
        : null;

    return FoldRow(
      name: taxAndPlace(strings, one.row),
      about: together(strings, [
        if (one.dueOn case final due?) ...[
          isolated(formatsOf(context).date(due)),
          if (one.owes && now == today) amidLine(daysAway(strings, due).text),
        ] else if (why == null)
          said('noDay'),
        why,
      ]),
      isAboutKept: why == null,
      state: isLate
          ? NewsMark(strings('legal.taxLedger.each.late'), news: News.critical)
          : saysKind && one.kind != null
          ? NewsMark(
              inLanguage(strings, one.kind!['label'], one.kind!['label_ar']) ?? '',
              news: one.kind!['key'] == 'settled_liability' ? News.good : News.calm,
            )
          : null,
      figure: left.isAvailable || left.isRange ? Figure(left) : null,
      within: _within,
    );
  }

  Widget _within(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.taxLedger.balances.$key');
    final entry = one.entry;
    final isKnown = one.due.isAvailable;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isKnown || one.paid.isAvailable)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (isKnown) EntryRow(name: said('due'), figure: Figure(one.due)),
              paidRow(strings, one),
              if (isKnown) EntryRow(name: said('outstanding'), figure: Figure(one.outstanding)),
            ],
          ),
        SmallWords([
          if (saysKind && one.lateOn(now)) kindInWords(strings, one),
          if (!isKnown)
            one.due.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
          ...remarksOn(context, one, desk.about),
        ]),
        if (one.filing case final filing?)
          if (desk.desk.intoRecord(
                'legal.filing',
                filing['id'],
                () => openAndReturn(context, FilingScreen(desk: desk.desk, id: idOf(filing['id']))),
              )
              case final open?)
            LeadsOn(said('openFiling'), open),
        if (may)
          ActRow([
            acts.pay(one.row),
            if (isKnown) ...[
              // Only a company's ledger in Odoo has an entry a tax can be tied to.
              if (entry?['waits'] == true) acts.proveEntry(entry!),
              if (entry != null)
                acts.forgetEntry(entry)
              else if (!desk.book!.isOwn)
                acts.nameEntry(one.row),
            ],
            acts.change(one.row),
          ], done: (done) => settled(context, done)),
        if (!records.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: RecordsOfTax(records, desk: desk, acts: acts, may: may),
          ),
      ],
    );
  }
}

/// What is on record of one tax, each kind under its name: payments, what changed it, what was asked
/// back. A kind with nothing in it is not named.
class RecordsOfTax extends StatelessWidget {
  const RecordsOfTax(
    this.records, {
    super.key,
    required this.desk,
    required this.acts,
    required this.may,
    this.isNamed = false,
  });

  final TaxRecords records;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// No row over them says of which tax they are, so each says it.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? whose(Json row) => isNamed ? taxAndPlace(strings, row) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final (title, rows) in [
          (
            'pay',
            [
              for (final one in records.payments)
                _Payment(one, desk: desk, acts: acts, may: may, whose: whose(one)),
            ],
          ),
          (
            'event',
            [
              for (final one in records.events)
                _Change(one, desk: desk, acts: acts, may: may, whose: whose(one)),
            ],
          ),
          (
            'refund',
            [
              for (final one in records.claims)
                _Claim(one, desk: desk, acts: acts, may: may, whose: whose(one)),
            ],
          ),
        ])
          if (rows.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    strings('legal.taxLedger.$title.title'),
                    style: context.type.titleSmall,
                  ),
                ),
                ...rows,
              ],
            ),
      ],
    );
  }
}

/// One thing on record: its name with its amount, what is known of it, and what can be done with it.
class _OnRecord extends StatelessWidget {
  const _OnRecord({
    required this.name,
    required this.row,
    this.state,
    this.lines = const [],
    this.children = const [],
  });

  final String name;
  final Json row;
  final NewsMark? state;
  final List<String?> lines;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      EntryRow(name: name, state: state, figure: Figure(recordedAmount(row))),
      SmallWords(lines),
      ...children,
    ],
  );
}

/// `{amount, currency}` of a row, as a figure somebody recorded.
Metric recordedAmount(Json row) =>
    Metric(state: MetricState.ok, raw: row['amount'], currency: row['currency'] as String?);

/// What changed a liability without being a payment. One that was refused or taken back stays on the
/// list: nothing else takes a liability away, so each names its document, who recorded it and who
/// approved it.
class _Change extends StatelessWidget {
  const _Change(
    this.event, {
    required this.desk,
    required this.acts,
    required this.may,
    this.whose,
  });

  final Json event;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// The tax it is of, where no row over it says so.
  final String? whose;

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

    return _OnRecord(
      name: together(strings, [inLanguage(strings, kind['label'], kind['label_ar']), whose]),
      row: event,
      state: NewsMark(
        inLanguage(strings, state['label'], state['label_ar']) ?? '',
        news: switch (state['key']) {
          'stands' => News.good,
          'waiting' => News.watch,
          'refused' => News.critical,
          _ => News.calm,
        },
      ),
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
          LeadsOn(titleOf(strings, paper) ?? '', desk.desk.intoPaper(context, paper['id'])),
        if (approval?['status'] == 'pending')
          LeadsOn(
            strings('legal.shared.openApprovals'),
            () => openAndReturn(context, LegalModule.approvals.screen(desk.auth, desk.filters)),
          ),
        if (may && event['may_be_taken_back'] == true)
          ActRow([acts.takeBackChange(event)], done: (done) => settled(context, done)),
      ],
    );
  }
}

class _Payment extends StatelessWidget {
  const _Payment(
    this.payment, {
    required this.desk,
    required this.acts,
    required this.may,
    this.whose,
  });

  final Json payment;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// The tax it is of, where no row over it says so.
  final String? whose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final paper = mapOrNull(payment['paper']);
    String said(String key, [Json? args]) => strings('legal.taxLedger.pay.$key', args);
    final paid = said('line', {
      'on': isolated(formats.date('${payment['paid_on']}')),
      'reference': named(payment['reference']),
    });

    return _OnRecord(
      name: whose ?? paid,
      row: payment,
      lines: [
        if (whose != null) paid,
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
          LeadsOn(titleOf(strings, paper) ?? '', desk.desk.intoPaper(context, paper['id'])),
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
  const _Claim(this.claim, {required this.desk, required this.acts, required this.may, this.whose});

  final Json claim;
  final TaxDesk desk;
  final SettlementActs acts;
  final bool may;

  /// The tax it is of, where no row over it says so.
  final String? whose;

  String _step(BuildContext context, Json step) {
    final strings = Strings.of(context);

    return together(strings, [
      inLanguage(strings, step['label'], step['label_ar']),
      isolated(formatsOf(context).date('${step['happened_on']}')),
      if (step['amount'] != null)
        amountIn(
          strings,
          recordedAmount({'amount': step['amount'], 'currency': claim['currency']}),
        ),
      if (step['reference'] != null)
        strings('legal.taxLedger.refund.reference', {'reference': named(step['reference'])}),
    ]);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return _OnRecord(
      name: whose ?? inLanguage(strings, claim['state_label'], claim['state_label_ar']) ?? '',
      row: claim,
      state: whose == null
          ? null
          : NewsMark(
              inLanguage(strings, claim['state_label'], claim['state_label_ar']) ?? '',
              news: claim['state'] == 'refused' ? News.critical : News.calm,
            ),
      children: [
        QuoteText('${claim['basis']}'),
        for (final step in rowsOf(claim['steps'])) ...[
          SmallWords([_step(context, step)]),
          if (step['note'] case final note?) QuoteText('$note'),
        ],
        if (may && rowsOf(claim['may_become']).isNotEmpty)
          ActRow([acts.step(claim)], done: (done) => settled(context, done)),
      ],
    );
  }
}
