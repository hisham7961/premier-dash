/// The fine of a risk on a handset: what an authority decided about it, the latest first, and what was
/// paid of it.
///
/// One amount stands at a time. A lower one that waits for a second person is read and decided from
/// here. A fine on a tax is owed and paid on the register of that tax, so it has no payments of its
/// own. The rules are the web's (`RiskFine.vue` and `FineList.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords;
import 'approval_sheet.dart';
import 'duty_pieces.dart' show linkerOf;
import 'fine_acts.dart';
import 'form_asks.dart' show Choice;
import 'law_pieces.dart' show IfAny;
import 'legal_links.dart';
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';
import 'risk_words.dart';
import 'tax_pieces.dart' show settled;

/// Every decision on record about the fine of a risk, the one that waits first.
List<Json> decisionsOn(Json fine) => [
  ?mapOrNull(fine['waiting']),
  ?mapOrNull(fine['standing']),
  ...rowsOf(fine['earlier']),
];

/// What was decided about the fine of one risk, and what was paid of it where it is owed here.
class RiskFine extends StatelessWidget {
  const RiskFine({
    super.key,
    required this.desk,
    required this.risk,
    this.cases = const [],
    this.isAsked = false,
  });

  final Desk desk;
  final Json risk;

  /// The one that waits is asked for at the head of the page and is not said again here.
  final bool isAsked;

  /// The cases it may have been decided in.
  final List<Choice> cases;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final fine = mapOf(risk['fine']);
    final may = mapOf(fine['may']);
    final standing = mapOrNull(fine['standing']);
    final payments = rowsOf(fine['payments']);
    final onATax = standing?['on_a_tax'] == true;
    final on = FineActs(context, desk, about: riskTitle(strings, risk));
    final id = idOf(risk['id']);
    final ledger = onATax
        ? legalLink(
            context,
            '/legal/tax-ledger?entity=${desk.entityId}',
            auth: desk.auth,
            filters: desk.filters,
          )
        : null;
    final here = [
      for (final one in decisionsOn(fine))
        if (!isAsked || one['state'] != 'waiting') one,
    ];
    final acts = [
      if (may['record'] == true) on.record(id, standing: standing, cases: cases),
      if (may['put_on_its_tax'] == true) on.putOnItsTax(id),
      if (ledger != null)
        RecordAct(strings('legal.taxWork.openLedger'), () async {
          await ledger();

          return true;
        }, quiet: true),
    ];
    String said(String key) => strings('legal.risk.fine.$key');
    Future<void> done(Object answer) => settled(context, answer);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (acts.isNotEmpty || here.isNotEmpty)
          RowPanel(
            title: said('title'),
            about: onATax ? said('paidThere') : null,
            foot: acts.isEmpty ? null : ActRow(acts, done: done),
            children: [for (final one in here) FineDecision(one, desk: desk)],
          ),
        if (standing != null && !onATax && fine['withheld'] != true)
          RowPanel(
            title: said('paid'),
            about: payments.isEmpty ? said('nothingPaid') : null,
            foot: may['pay'] == true
                ? ActRow([on.pay(id, standing, left: fine['left'])], done: done)
                : null,
            children: [
              for (final one in payments)
                _Payment(one, act: may['loosen'] == true ? on.loosen(id, one) : null),
              if (payments.isNotEmpty)
                EntryRow(name: said('left'), figure: Figure(Metric.from(fine['left']))),
            ],
          ),
      ],
    );
  }
}

/// The fine a case ended with. A fine is kept on a risk, so what the decision set goes on one of those
/// the case is about.
class CaseFine extends StatelessWidget {
  const CaseFine({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  /// It ended with a decision, and is about no risk a fine could be kept on.
  static bool _lacksARisk(Desk desk, Json one) =>
      desk.mayOblige &&
      desk.auth.may('legal.view_financial_exposure') &&
      const {'decided', 'settled'}.contains(one['stage']) &&
      rowsOf(mapOf(one['chain'])['risks']).isEmpty;

  /// There is something to say about a fine, or one can be recorded.
  static bool isCalledFor(Desk desk, Json one) =>
      rowsOf(one['fines']).isNotEmpty ||
      rowsOf(one['fine_on']).isNotEmpty ||
      _lacksARisk(desk, one);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final link = linkerOf(context, desk);

    return RowPanel(
      title: strings('legal.case.fine.title'),
      about: _lacksARisk(desk, one) ? strings('legal.case.fine.linkFirst') : null,
      children: [
        for (final fine in rowsOf(one['fines'])) FineDecision(fine, desk: desk),
        for (final risk in rowsOf(one['fine_on']))
          EntryRow(
            name: named(titleOf(strings, risk) ?? strings('legal.risk.fine.outOfSight')),
            about: strings('legal.case.fine.${risk['standing'] == null ? 'none' : 'stands'}'),
            goesOn: risk['to'] != null,
            onTap: risk['to'] == null ? null : link('${risk['to']}'),
            beneath: ActRow([
              FineActs(context, desk, about: riskTitle(strings, risk)).record(
                idOf(risk['id']),
                standing: mapOrNull(risk['standing']),
                inCase: idOf(one['id']),
              ),
            ], done: (answer) => settled(context, answer)),
          ),
      ],
    );
  }
}

/// One decision: how much and on which day, the paper that says so, what the risk said until then, and
/// what became of it.
class FineDecision extends StatelessWidget {
  const FineDecision(this.fine, {super.key, required this.desk});

  /// A decision as the server sends it. On a case it names its `risk`.
  final Json fine;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final request = mapOrNull(fine['request']);
    final before = mapOrNull(fine['was']);
    final state = fine['state'];
    final mayDecide = request?['may_decide'] == true;
    final link = linkerOf(context, desk);
    String said(String key, [Json? args]) => strings('legal.risk.fine.$key', args);
    String day(Object? on) => isolated(formats.date('$on'));

    /// Who has to agree to it, or who did or did not.
    String? answered() {
      if (request == null) return null;
      if (state == 'waiting') {
        return said(request['you_asked'] == true ? 'youAsked' : 'waitsFor', {
          'name': named(request['asked_by']),
        });
      }

      return request['decided_by'] == null
          ? null
          : said(state == 'refused' ? 'refusedBy' : 'agreedBy', {
              'name': named(request['decided_by']),
              'on': day(request['decided_at']),
            });
    }

    /// The tax it is owed on, where it is owed there and not on the risk.
    String? owedOn() {
      if (fine['on_a_tax'] != true) return null;
      final tax = mapOrNull(fine['tax']);
      if (tax == null) return said('onHiddenTax');
      final period = mapOf(tax['period']);

      return said('onTax', {
        'tax': inLanguage(strings, tax['label'], tax['label_ar']),
        'place': named(inLanguage(strings, tax['place'], tax['place_ar'])),
        'period': isolated(formats.range('${period['from']}', '${period['to']}') ?? ''),
      });
    }

    /// The paper it rests on, and the other record it is on: the risk on a case, the case on a risk.
    final papers = [
      if (mapOrNull(fine['paper']) case final paper?)
        (said(paper['kind'] == 'letter' ? 'letterIs' : 'documentIs'), paper),
      if (mapOrNull(fine['risk']) case final risk?)
        (said('riskIs'), risk)
      else if (mapOrNull(fine['case']) case final one?)
        (said('caseIs'), one),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: said('decided', {'on': day(fine['decided_on'])}),
          figure: fine['amount_withheld'] == true ? null : Figure(Metric.from(fine['amount'])),
          figureText: fine['amount_withheld'] == true ? strings('legal.risk.withheld') : null,
          state: state == 'stands'
              ? null
              : NewsMark(
                  said('state.$state'),
                  news: switch (state) {
                    'waiting' => News.watch,
                    'refused' => News.critical,
                    _ => News.calm,
                  },
                ),
          about: [
            if (fine['due_on'] != null) said('payBy', {'on': day(fine['due_on'])}),
            ?owedOn(),
            if (before != null)
              said('before', {
                'amount': amountIn(strings, before['figure']),
                'basis': said('beforeBasis.${before['basis']}'),
              }),
          ].join('\n').ifAny,
        ),
        SmallWords([
          if (fine['reference'] != null) said('number', {'reference': named(fine['reference'])}),
          strings('legal.taxLedger.pay.by', {
            'name': named(fine['recorded_by']),
            'on': day(fine['recorded_at']),
          }),
          answered(),
          if (fine['words_withheld'] == true) strings('legal.frame.whyWithheld'),
        ]),
        if (fine['reason'] case final why?) QuoteText('$why'),
        for (final (kind, one) in papers)
          LinkText(
            // A name that is out of sight says that the record is there.
            '$kind: ${named(titleOf(strings, one) ?? said('outOfSight'))}',
            onTap: one['to'] == null ? null : link('${one['to']}'),
          ),
        // An engagement opens what waits to be read, and never the request itself.
        if (state == 'waiting' && request != null && !desk.auth.fromOutside)
          ActRow(
            [
              RecordAct.asking(
                strings(mayDecide ? 'legal.approval.decide' : 'legal.approval.look'),
                () => ApprovalSheet(
                  auth: desk.auth,
                  filters: desk.filters,
                  id: idOf(request['id']),
                  desk: desk,
                ),
                primary: mayDecide,
              ),
            ],
            done: (answer) async {
              if (answer is String) {
                await legalLink(context, answer, auth: desk.auth, filters: desk.filters)?.call();
              }
              if (context.mounted) await RecordPage.of(context).again();
            },
          ),
      ],
    );
  }
}

/// A payment of a fine that is owed on the risk, or the day somebody agreed to pay it on.
class _Payment extends StatelessWidget {
  const _Payment(this.payment, {this.act});

  final Json payment;
  final RecordAct? act;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, Json args) => strings('legal.risk.fine.$key', args);

    return EntryRow(
      name: said(payment['is_still_to_pay'] == true ? 'agreedFor' : 'paidOnDay', {
        'on': isolated(formatsOf(context).date('${payment['on']}')),
      }),
      figure: Figure(Metric.from(payment['amount'])),
      about: [
        if (payment['reference'] != null)
          said('number', {'reference': named(payment['reference'])}),
        if (payment['recorded_by'] != null)
          said('recordedBy', {'name': named(payment['recorded_by'])}),
      ].join('\n').ifAny,
      beneath: act == null ? null : ActRow([act], done: (answer) => settled(context, answer)),
    );
  }
}
