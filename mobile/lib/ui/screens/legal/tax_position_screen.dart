/// What one legal entity's books recorded as sales tax in a filing period, and what the approved
/// rules say it should have been — V4 §§10 and 12.
///
/// The two are never one group of figures. The first is a record and the second is this platform's
/// arithmetic, and a reader who took one for the other would copy an estimate onto a return.
///
/// An entry of a company's own books says nothing of tax. There both are one reason and no table of
/// empty places, with the way to where the amounts are put in from its papers.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart' show Decimal;
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/other_taxes.dart' show TaxCredits;
import '../../../models/papers.dart' show rowsOf;
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart' show isNotOnOdoo;
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'across_border.dart' show AmongRows;
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'filing_pieces.dart' show bookInUse;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'market_pieces.dart';
import 'tax_alternatives_screen.dart';
import 'tax_credit_pieces.dart';
import 'tax_pieces.dart';
import 'tax_position_kinds.dart';
import 'tax_position_pieces.dart';
import 'tax_reconciliation_screen.dart';
import 'tax_register_screen.dart' show registerOfCredits;
import 'tax_workings_screen.dart';

class TaxPositionScreen extends StatelessWidget {
  const TaxPositionScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxPosition,
    title: Strings.of(context)('legal.tax.title'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    hasSides: true,
    now: now,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Map<String, dynamic>>(
          rows: 4,
          panel: true,
          load: () => LegalRepository(auth.api).taxPosition(
            entityId: subject.entityId,
            from: subject.period.from,
            to: subject.period.to,
          ),
          builder: (context, payload) =>
              _Position(desk: desk, data: mapOf(payload['data']), meta: mapOf(payload['meta'])),
        ),
        // The platform's own reports are no part of an engagement, and all of them read Odoo.
        if (bookInUse(desk.desk, onOdoo: true) case final book? when !auth.fromOutside)
          TaxReports(desk, book),
        RowPanel(
          children: [
            for (final (title, page) in [
              if (auth.opensPage('legal.taxReconciliation'))
                (
                  'legal.taxWork.tabs.compare',
                  () => TaxReconciliationScreen(auth: auth, filters: filters),
                ),
              if (auth.opensPage('legal.taxWorkings'))
                (
                  'legal.taxWork.tabs.working',
                  () => TaxWorkingsScreen(auth: auth, filters: filters),
                ),
              if (auth.opensPage('legal.taxAlternatives'))
                (
                  'legal.taxWork.tabs.alternatives',
                  () => TaxAlternativesScreen(auth: auth, filters: filters),
                ),
              if (auth.opens(LegalModule.taxLedger))
                ('legal.taxWork.openLedger', () => LegalModule.taxLedger.screen(auth, filters)),
            ])
              EntryRow(
                name: Strings.of(context)(title),
                goesOn: true,
                onTap: () => openAndReturn(context, page()),
              ),
          ],
        ),
      ];
    },
  );
}

bool _isSomething(Metric metric) =>
    metric.isAvailable && !(Decimal.tryParse(metric.raw)?.isZero ?? true);

double _sized(Metric metric) => double.tryParse('${metric.raw}')?.abs() ?? 0;

class _Position extends StatelessWidget {
  const _Position({required this.desk, required this.data, required this.meta});

  final TaxDesk desk;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    final figures = mapOf(data['figures']);
    final basis = mapOf(data['basis']);
    final rates = listOf(basis['rates_in_force']);
    final contested = listOf(basis['rules_ambiguous']);
    final changed = [
      for (final date in listOf(basis['rate_changed_on'])) isolated(formats.date('$date')),
    ];
    final read = [
      for (final key in listOf(basis['sale_attributes_read'])) strings('legal.tax.attribute.$key'),
    ];

    final saysTax = !isNotOnOdoo(desk.subject.entity);
    final yours = mapOf(data['in_your_currency']);
    // Why there is no net tax stands under the figure the page leads with, and is not said again.
    final whyNone = mapOf(figures['tax_net'])['detail'];
    final missing = [
      for (final one in rowsOf(data['missing_data']))
        if (one['detail'] == null || one['detail'] != whyNone) one,
    ];

    Metric figure(String key) => Metric.from(figures[key]);
    Widget ratesInForce(Cuts? grip) => _Rates(rates, changed: changed, grip: grip);

    // Where the books recorded no tax at all, the figure of the rules leads, as the estimate it is.
    final isByRules = !_isSomething(figure('tax_net')) && figure('tax_estimated').isAvailable;
    final recorded = [
      if (saysTax && isByRules) ('tax_net', 'netLabel'),
      ('tax_paid', 'paid'),
      ('taxable_base', 'taxableBase'),
      ('sales_base', 'salesBase'),
    ];
    final rated = [
      ('base_at_a_decided_rate', 'baseDecided'),
      if (_isSomething(figure('base_relieved'))) ('base_relieved', 'baseRelieved'),
      ('base_without_a_decided_rate', 'baseUndecided'),
    ];
    final theirs = [
      for (final (key, label) in const [
        ('tax_collected', 'collected'),
        ('tax_paid', 'paid'),
        ('tax_net', 'netLabel'),
        ('tax_estimated', 'estimated'),
        ('estimate_difference', 'difference'),
      ])
        if (mapOf(yours['figures'])[key] case final shown?)
          (strings('legal.tax.$label'), Metric.from(shown)),
    ];
    final sales = [for (final (key, _) in rated) _sized(figure(key))].fold(0.0, (a, b) => a + b);

    return Sides([
      ...gripped(
        context,
        above: (grip) => _Lead(
          figures: figures,
          isByRules: isByRules,
          saysTax: saysTax,
          covers: saysTax ? _covers(strings, formats, basis) : const [],
          returns: desk.auth.opens(LegalModule.filings)
              ? () => openAndReturn(context, LegalModule.filings.screen(desk.auth, desk.filters))
              : null,
          grip: grip,
        ),
        below: missing.isNotEmpty ? (grip) => MissingData(desk, missing, grip: grip) : ratesInForce,
      ),
      if (contested.isNotEmpty) ContestedRules(contested),
      if (missing.isNotEmpty) Aside(ratesInForce(null)),
      if (saysTax) ...[
        Aside(
          RowPanel(
            title: strings('legal.tax.whatWasRecorded'),
            children: [
              for (final (key, label) in recorded)
                EntryRow(name: strings('legal.tax.$label'), figure: Figure(figure(key))),
              if (whyOfEach(strings, [
                    for (final (key, label) in recorded) (strings('legal.tax.$label'), figure(key)),
                  ])
                  case final why when why.isNotEmpty)
                SmallWords([...why]),
            ],
          ),
        ),
        Aside(
          RowPanel(
            title: strings('legal.tax.whatARuleSays'),
            children: [
              for (final (key, label) in rated)
                EntryRow(
                  name: strings('legal.tax.$label'),
                  figure: Figure(figure(key)),
                  beneath: sales > 0 && figure(key).isAvailable
                      ? Bullet(
                          value: _sized(figure(key)),
                          of: sales,
                          color: context.hues.violet.hue,
                          isNotYet: key == 'base_without_a_decided_rate',
                        )
                      : null,
                ),
              SmallWords([
                ...whyOfEach(strings, [
                  // These two stand in the piece above, with why one of them is missing.
                  for (final (key, label) in const [
                    ('tax_estimated', 'estimated'),
                    ('estimate_difference', 'difference'),
                  ])
                    if (figure(key).isEstimate) (strings('legal.tax.$label'), figure(key)),
                  for (final (key, label) in rated) (strings('legal.tax.$label'), figure(key)),
                ], basis: true),
              ]),
            ],
          ),
        ),
        if (TaxCredits.from(data['credits']) case final credits?)
          Aside(CreditsHeld(credits, open: registerOfCredits(context, desk.auth, desk.filters))),
        KindsOfSale(classification: mapOf(data['classification']), dated: changed.isNotEmpty),
      ],
      // The same figures in the reader's own currency, where the law works the tax out in another.
      if (yours.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.tax.inYours.title', {'currency': yours['currency']}),
            about: strings('legal.tax.inYours.body', {
              'on': isolated(formats.date('${yours['on']}')),
            }),
            children: [
              for (final (name, metric) in theirs) EntryRow(name: name, figure: Figure(metric)),
              AmongRows([...whyOfEach(strings, theirs)]),
            ],
          ),
        ),
      if (rowsOf(mapOf(data['sales_under_another_tax'])['rows']) case final taxed
          when taxed.isNotEmpty)
        SalesTaxedAbroad(desk, taxed),
      if (listOf(data['registered_abroad']).isNotEmpty) TaxesAbroad(desk),
      if (saysTax)
        ExplainNotes([
          meta['recorded_note'],
          meta['base_note'],
          meta['estimate_note'],
          if (read.isNotEmpty) strings('legal.tax.attributesRead', {'list': formats.list(read)}),
        ]),
    ]);
  }

  /// Over how much of the business the figures were worked out.
  List<String> _covers(Strings strings, Formats formats, Map<String, dynamic> basis) {
    int count(String key) => (basis[key] as num?)?.toInt() ?? 0;

    return [
      strings.plural('legal.frame.companiesCounted', count('companies_counted')),
      if (count('companies_excluded_unverified') > 0)
        strings.plural('legal.frame.companiesExcluded', count('companies_excluded_unverified')),
      if (count('sale_shapes') > 0)
        strings('legal.tax.shapesCovered', {
          'covered': formats.count(count('sale_shapes_decided')),
          'total': formats.count(count('sale_shapes')),
        }),
      if (count('sale_shapes_decided_without_a_value') > 0)
        strings('legal.tax.shapesWithoutValue', {
          'n': formats.count(count('sale_shapes_decided_without_a_value')),
        }),
      if (data['books_currency'] case final books? when books != data['currency'])
        strings('legal.tax.workedIn', {
          'law': isolated('${data['currency']}'),
          'books': isolated('$books'),
        }),
    ];
  }
}

/// The answer: what the books come to, or the rules where the books recorded nothing. Under it the tax the books
/// collected and the tax the rules arrive at, on one scale, and what lies between them.
class _Lead extends StatelessWidget {
  const _Lead({
    required this.figures,
    required this.isByRules,
    required this.saysTax,
    required this.covers,
    required this.returns,
    required this.grip,
  });

  final Map<String, dynamic> figures;
  final bool isByRules;

  /// The books behind the entity say something of tax: an entry of a company's own books does not.
  final bool saysTax;
  final List<String> covers;

  /// The way to where the amounts are put in from the papers. Null for a reader it stays closed to.
  final VoidCallback? returns;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Metric figure(String key) => Metric.from(figures[key]);
    final (net, collected, estimated, gap) = (
      figure('tax_net'),
      figure('tax_collected'),
      figure('tax_estimated'),
      figure('estimate_difference'),
    );
    final most = [_sized(collected), _sized(estimated)].reduce((a, b) => a > b ? a : b);

    Widget? bar(BuildContext context, Metric metric) => most > 0 && metric.isAvailable
        ? Bullet(
            value: _sized(metric),
            of: most,
            color: context.hues.coral.hue,
            high: 20,
            isNotYet: metric.isEstimate,
          )
        : null;

    return Tile(
      title: strings(isByRules ? 'legal.tax.estimated' : 'legal.tax.netLabel'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (isByRules || net.isAvailable)
              Figure(isByRules ? estimated : net, size: FigureSize.lead)
            else
              LeadWord(strings('metric.unavailable')),
            if (!saysTax) ...[
              SmallWords([
                ...whyMissing(strings, [net]),
                strings('legal.tax.own.body'),
              ]),
              if (returns case final open?)
                AboveGrip(grip, child: LeadsOn(strings('legal.tax.own.returns'), open)),
            ] else ...[
              if (isByRules) ?bar(context, estimated),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  EntryRow(
                    name: strings('legal.tax.collected'),
                    figure: Figure(collected),
                    beneath: bar(context, collected),
                  ),
                  if (!isByRules)
                    EntryRow(
                      name: strings('legal.tax.estimated'),
                      figure: Figure(estimated),
                      beneath: bar(context, estimated),
                    ),
                  EntryRow(
                    name: strings('legal.tax.difference'),
                    figure: Figure(gap, signed: true),
                  ),
                ],
              ),
              SmallWords([
                ...whyOfEach(strings, [
                  (strings('legal.tax.netLabel'), net),
                  (strings('legal.tax.collected'), collected),
                  (strings('legal.tax.estimated'), estimated),
                  (strings('legal.tax.difference'), gap),
                ]),
              ]),
              AboveGrip(grip, child: SmallWords(covers)),
            ],
          ],
        ),
      ),
    );
  }
}

/// The rates approved for the period, on the hue of what is outside.
class _Rates extends StatelessWidget {
  const _Rates(this.rates, {required this.changed, required this.grip});

  final List<dynamic> rates;

  /// The days within the period on which one of them changed.
  final List<String> changed;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.tax.ratesInForce'))),
            if (changed.isNotEmpty)
              SmallWords([
                strings('legal.tax.rateChanged', {
                  'dates': Formats(strings.locale.languageCode).list(changed),
                }),
              ]),
            rates.isEmpty ? SmallWords([strings('legal.tax.noRates')]) : RatesInForce(rates),
          ],
        ),
      ),
    );
  }
}
