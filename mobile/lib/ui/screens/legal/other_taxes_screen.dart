/// The taxes that are not the sales tax, over one filing period: withholding, payroll, customs,
/// corporate income and digital services — V4 §10.
///
/// The one that gets furthest leads. One with no figure is named with what it is missing, because a
/// tax absent from a screen reads as a tax with nothing owed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/other_taxes.dart';
import '../../../models/papers.dart' show inLanguage, nameOf;
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'supply_kinds_screen.dart';
import 'tax_credit_pieces.dart';
import 'tax_pieces.dart';
import 'tax_register_screen.dart' show registerOfCredits;
import 'tax_withholding_screen.dart';

class OtherTaxesScreen extends StatelessWidget {
  const OtherTaxesScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.otherTaxes,
    title: Strings.of(context)('legal.otherTax.title'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        rows: 3,
        panel: true,
        load: () => LegalRepository(
          auth.api,
        ).otherTaxes(entityId: subject.entityId, from: subject.period.from, to: subject.period.to),
        builder: (context, payload) => _Taxes(
          period: subject.period,
          data: mapOf(payload['data']),
          meta: mapOf(payload['meta']),
          // What a sale is called abroad is where the answer to an unclassified service is kept.
          classify: auth.fromOutside ? null : () => SupplyKindsScreen(auth: auth, filters: filters),
          credits: registerOfCredits(context, auth, filters),
        ),
      ),
      WaysOn([
        (
          title: Strings.of(context)('legal.taxWork.tabs.withholding'),
          figure: null,
          signal: Signal.none,
          page: () => TaxWithholdingScreen(auth: auth, filters: filters),
        ),
        if (auth.opens(LegalModule.taxLedger))
          (
            title: Strings.of(context)('legal.taxWork.openLedger'),
            figure: null,
            signal: Signal.none,
            page: () => LegalModule.taxLedger.screen(auth, filters),
          ),
      ]),
    ],
  );
}

class _Taxes extends StatelessWidget {
  const _Taxes({
    required this.period,
    required this.data,
    required this.meta,
    required this.classify,
    required this.credits,
  });

  final FilingPeriod period;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  /// Where somebody says what a service is, which some of these taxes wait for. Null for an adviser
  /// from outside, who reads that it waits.
  final Widget Function()? classify;

  /// The register of credits. Null for a reader it stays closed to.
  final VoidCallback? credits;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final small = Theme.of(context).textTheme.bodySmall;

    final taxes = OtherTax.all(data);
    final lead = OtherTax.lead(taxes);
    final changed = [for (final date in lead.changedOn) isolated(formats.date(date))];
    final elsewhere = mapOf(data['sales_tax_is_elsewhere']);
    final worked = taxes.where((tax) => tax != lead && tax.isWorkedOut).toList();
    final others = taxes.where((tax) => tax != lead && !tax.isWorkedOut).toList();

    // Another silence than having nothing to apply a rate to.
    final withoutRules = [
      for (final tax in others)
        if (!tax.missing && tax.rules.isEmpty && tax.contested.isEmpty)
          strings('legal.otherTax.tax.${tax.tax}'),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.otherTax.tax.${lead.tax}'),
          metric: lead.estimated,
          scope: _scope(context, lead),
        ),
        if (lead.contested.isNotEmpty) ContestedRules(lead.contested),
        if (lead.credits case final held?) CreditsHeld(held, open: credits),
        SectionCard(
          title: strings('legal.tax.ratesInForce'),
          subtitle: changed.isEmpty
              ? null
              : strings('legal.otherTax.rateChanged', {'dates': formats.list(changed)}),
          child: lead.rules.isEmpty
              ? Text(strings('legal.otherTax.noRules'), style: small)
              : RatesInForce(lead.rules),
        ),
        for (final tax in worked) ...[
          _WorkedOut(tax, classify: classify),
          if (tax.credits case final held?)
            CreditsHeld(held, tax: strings('legal.otherTax.tax.${tax.tax}'), open: credits),
        ],
        if (others.isNotEmpty)
          SectionCard(
            title: strings('legal.otherTax.others'),
            subtitle: strings('legal.otherTax.othersNote'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, tax) in others.indexed) ...[
                  if (index > 0) const Divider(),
                  _OtherTax(tax, classify: classify),
                ],
                if (withoutRules.isNotEmpty) ...[
                  const Divider(),
                  const SizedBox(height: 10),
                  ProseText(
                    strings('legal.otherTax.noRulesFor', {'taxes': formats.list(withoutRules)}),
                    style: small,
                  ),
                ],
              ],
            ),
          ),
        if (elsewhere.isNotEmpty)
          ProseText(
            '${(strings.isArabic ? elsewhere['note_ar'] : null) ?? elsewhere['note']}',
            style: small,
          ),
        ExplainNotes([meta['withholding_note'], meta['estimate_note'], meta['unmeasured_note']]),
      ],
    );
  }

  /// The period, what the tax is charged on, and whoever was left out of that.
  List<Widget> _scope(BuildContext context, OtherTax lead) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final excluded = lead.excluded;

    Set<String> say(List<Metric> metrics) => {
      for (final note in figureNotes(
        [for (final metric in metrics) ('', metric)],
        strings,
        basis: true,
      ))
        note.text,
    };
    Widget amount(String label, Metric metric) => FigureRow(
      start: Text(label, style: theme.textTheme.bodyMedium),
      end: MetricText(metric, strong: true),
    );

    return [
      Text(period.label(strings), style: theme.textTheme.titleMedium),
      amount(strings('legal.otherTax.base'), lead.base),
      if (excluded != null) ...[
        amount(
          strings.plural('legal.otherTax.excludedDocuments', excluded.documents),
          excluded.amount,
        ),
        ProseText(
          (strings.isArabic ? excluded.reasonAr : null) ?? excluded.reason ?? '',
          style: small,
        ),
      ],
      // What the estimate above has said already is not said again.
      for (final note in say([lead.base, ?excluded?.amount]).difference(say([lead.estimated])))
        ProseText(note, style: small),
    ];
  }
}

/// Another tax that comes to something: country by country where each works out its own, and never
/// added together.
class _WorkedOut extends StatelessWidget {
  const _WorkedOut(this.row, {required this.classify});

  final OtherTax row;
  final Widget Function()? classify;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.otherTax.$key');

    List<Widget> figures(Metric base, Metric estimated, [Metric? afterCredits]) => [
      AmountLine(said('base'), base),
      AmountLine(said('estimated'), estimated, strong: true),
      if (afterCredits != null) AmountLine(said('afterCredits'), afterCredits),
      ...remarksOf(
        context,
        figureNotes([('', base), ('', estimated)], strings, basis: true).map((note) => note.text),
      ),
    ];

    return Panel(
      title: said('tax.${row.tax}'),
      note: row.places.length > 1 ? said('onlyByPlace') : null,
      rows: [
        if (row.places.isEmpty) PanelRow(children: figures(row.base, row.estimated)),
        for (final one in row.places)
          PanelRow(
            children: [
              Text(
                nameOf(strings, one.place) ?? '',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              ...figures(one.base, one.estimated, one.afterCredits),
            ],
          ),
        if (row.contested.isNotEmpty || row.rules.isNotEmpty)
          PanelRow(
            children: [
              if (row.contested.isNotEmpty) ContestedRules(row.contested),
              if (row.rules.isNotEmpty) RatesInForce(row.rules),
            ],
          ),
        for (final one in row.waiting)
          PanelRow(
            children: [
              ProseText(
                inLanguage(strings, one['text'], one['text_ar']) ?? '',
                style: Theme.of(context).textTheme.bodyMedium,
              ),
              if (classify case final page?) _Classify(page),
            ],
          ),
      ],
    );
  }
}

class _Classify extends StatelessWidget {
  const _Classify(this.page);

  final Widget Function() page;

  @override
  Widget build(BuildContext context) => LinkText(
    Strings.of(context)('legal.otherTax.classify'),
    onTap: () => openAndReturn(context, page()),
  );
}

/// A tax with no figure of its own here, and why.
class _OtherTax extends StatelessWidget {
  const _OtherTax(this.row, {required this.classify});

  final OtherTax row;
  final Widget Function()? classify;

  /// In one sentence about this tax.
  String? _whyNone(Strings strings) {
    if (row.missing) return strings('legal.otherTax.missing');
    if (row.base.reason == 'base_not_mirrored') {
      return strings('legal.otherTax.chargedOn.${row.tax}');
    }

    final metric = row.base.isAvailable ? row.estimated : row.base;

    return metric.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final why = _whyNone(strings);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          Text(
            strings('legal.otherTax.tax.${row.tax}'),
            style: theme.textTheme.bodyMedium?.copyWith(
              color: colors.text,
              fontWeight: FontWeight.w500,
            ),
          ),
          if (why != null) ProseText(why, style: theme.textTheme.bodySmall),
          if (classify case final page? when row.waiting.isNotEmpty) _Classify(page),
          if (row.contested.isNotEmpty) ContestedRules(row.contested),
          if (row.rules.isNotEmpty) RatesInForce(row.rules),
        ],
      ),
    );
  }
}
