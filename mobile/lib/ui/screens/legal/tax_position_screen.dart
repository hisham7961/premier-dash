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
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/other_taxes.dart' show TaxCredits;
import '../../../models/papers.dart' show counted, rowsOf, titleOf;
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart' show isNotOnOdoo;
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show openPage;
import 'filing_pieces.dart' show bookInUse;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'market_pieces.dart' show Rights, WaysOn;
import 'paper_pieces.dart' show LinkText;
import 'tax_alternatives_screen.dart';
import 'tax_credit_pieces.dart';
import 'tax_pieces.dart';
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
        WaysOn([
          for (final (title, page) in [
            if (auth.opensPage('legal.taxReconciliation'))
              (
                'legal.taxWork.tabs.compare',
                () => TaxReconciliationScreen(auth: auth, filters: filters),
              ),
            if (auth.opensPage('legal.taxWorkings'))
              ('legal.taxWork.tabs.working', () => TaxWorkingsScreen(auth: auth, filters: filters)),
            if (auth.opensPage('legal.taxAlternatives'))
              (
                'legal.taxWork.tabs.alternatives',
                () => TaxAlternativesScreen(auth: auth, filters: filters),
              ),
            if (auth.opens(LegalModule.taxLedger))
              ('legal.taxWork.openLedger', () => LegalModule.taxLedger.screen(auth, filters)),
          ])
            (title: Strings.of(context)(title), figure: null, signal: Signal.none, page: page),
        ]),
      ];
    },
  );
}

class _Position extends StatelessWidget {
  const _Position({required this.desk, required this.data, required this.meta});

  final TaxDesk desk;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final theme = Theme.of(context);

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
    final relieved = Metric.from(figures['base_relieved']);
    final yours = mapOf(data['in_your_currency']);
    // Why there is no net tax stands under the figure the page leads with, and is not said again.
    final whyNone = mapOf(figures['tax_net'])['detail'];
    final missing = [
      for (final one in rowsOf(data['missing_data']))
        if (one['detail'] == null || one['detail'] != whyNone) one,
    ];

    StripFigure figure(String key, String label) =>
        StripFigure(strings('legal.tax.$label'), Metric.from(figures[key]));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LeadFigure(
          label: strings('legal.tax.netLabel'),
          metric: Metric.from(figures['tax_net']),
          answer: [
            if (!saysTax) ...[
              ProseText(strings('legal.tax.own.body')),
              if (desk.auth.opens(LegalModule.filings))
                LinkText(
                  strings('legal.tax.own.returns'),
                  onTap: () =>
                      openPage<void>(context, LegalModule.filings.screen(desk.auth, desk.filters)),
                ),
            ],
          ],
          scope: [
            Text(desk.period.label(strings), style: theme.textTheme.titleMedium),
            if (saysTax)
              for (final line in _scope(strings, formats, basis))
                ProseText(line, style: theme.textTheme.bodySmall),
          ],
        ),
        if (contested.isNotEmpty) ContestedRules(contested),
        if (saysTax) ...[
          FigureStrip(
            title: strings('legal.tax.whatWasRecorded'),
            figures: [
              figure('tax_collected', 'collected'),
              figure('tax_paid', 'paid'),
              figure('taxable_base', 'taxableBase'),
              figure('sales_base', 'salesBase'),
            ],
          ),
          FigureStrip(
            title: strings('legal.tax.whatARuleSays'),
            basis: true,
            figures: [
              figure('tax_estimated', 'estimated'),
              figure('estimate_difference', 'difference'),
              figure('base_at_a_decided_rate', 'baseDecided'),
              if (relieved.isAvailable && !(Decimal.tryParse(relieved.raw)?.isZero ?? true))
                figure('base_relieved', 'baseRelieved'),
              figure('base_without_a_decided_rate', 'baseUndecided'),
            ],
          ),
          if (TaxCredits.from(data['credits']) case final credits?)
            CreditsHeld(credits, open: registerOfCredits(context, desk.auth, desk.filters)),
        ],
        // The same figures in the reader's own currency, where the law works the tax out in another.
        if (yours.isNotEmpty)
          FigureStrip(
            title: strings('legal.tax.inYours.title', {'currency': yours['currency']}),
            subtitle: strings('legal.tax.inYours.body', {
              'on': isolated(formats.date('${yours['on']}')),
            }),
            figures: [
              for (final (key, label) in const [
                ('tax_collected', 'collected'),
                ('tax_paid', 'paid'),
                ('tax_net', 'netLabel'),
                ('tax_estimated', 'estimated'),
                ('estimate_difference', 'difference'),
              ])
                if (mapOf(yours['figures'])[key] case final shown?)
                  StripFigure(strings('legal.tax.$label'), Metric.from(shown)),
            ],
          ),
        if (missing.isNotEmpty) MissingData(desk, missing),
        SectionCard(
          title: strings('legal.tax.ratesInForce'),
          subtitle: changed.isEmpty
              ? null
              : strings('legal.tax.rateChanged', {'dates': formats.list(changed)}),
          child: rates.isEmpty
              ? Text(strings('legal.tax.noRates'), style: theme.textTheme.bodySmall)
              : RatesInForce(rates),
        ),
        if (saysTax)
          _Kinds(classification: mapOf(data['classification']), dated: changed.isNotEmpty),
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
      ],
    );
  }

  /// Over how much of the business the figures were worked out.
  List<String> _scope(Strings strings, Formats formats, Map<String, dynamic> basis) {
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

/// The kinds of sale the rules told apart, and what they said of each.
///
/// This is what makes the estimate checkable, and the only place a reader sees why a rule pack left
/// part of a period without a rate. It takes the ledger apart, so it costs what the recorded
/// figures cost.
class _Kinds extends StatelessWidget {
  const _Kinds({required this.classification, required this.dated});

  final Map<String, dynamic> classification;

  /// A rate changed inside the period, so each kind stands for part of it.
  final bool dated;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final kinds = [
      for (final kind in listOf(classification['shapes']).whereType<Map<dynamic, dynamic>>())
        kind.cast<String, dynamic>(),
    ];

    final refusal = classification['state'] == 'not_permitted'
        ? '${(strings.isArabic ? classification['reason_ar'] : null) ?? classification['reason'] ?? ''}'
        : null;

    return SectionCard(
      title: strings('legal.tax.shapes'),
      child: refusal != null || kinds.isEmpty
          ? Text(refusal ?? strings('legal.tax.noShapes'), style: small)
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, kind) in kinds.indexed) ...[
                  if (index > 0) const Divider(),
                  _Kind(kind: kind, dated: dated),
                ],
              ],
            ),
    );
  }
}

class _Kind extends StatelessWidget {
  const _Kind({required this.kind, required this.dated});

  final Map<String, dynamic> kind;
  final bool dated;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;

    final base = Metric.from(kind['base']);
    final attributes = mapOf(kind['attributes']);
    final agreed = [for (final rule in listOf(kind['agreed_with'])) isolated('$rule')];
    final relief = mapOf(kind['relief']);
    final settled = kind['state'] == 'decided';

    final remarks = [
      if (dated) formats.range(kind['from'] as String?, kind['to'] as String?),
      if (relief.isNotEmpty)
        // A rule may take the tax off and not say what the sale becomes.
        strings('legal.tax.treatment.${relief['treatment'] ?? 'unsaid'}', {
          'title': isolated(titleOf(strings, relief) ?? '${relief['rule_key']}'),
        }),
      (strings.isArabic ? kind['reason_ar'] : null) ?? kind['reason'],
      base.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
      if (counted(kind['kind_not_said']).count case final unknown? when unknown > 0)
        strings.plural('legal.tax.linesOfNoKind', unknown),
      if (agreed.isNotEmpty) strings('legal.tax.agreedWith', {'rules': formats.list(agreed)}),
    ];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          if (attributes.isEmpty)
            Text(
              strings('legal.tax.everySale'),
              style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
            ),
          for (final MapEntry(key: name, :value) in attributes.entries)
            Text.rich(
              TextSpan(
                children: [
                  TextSpan(
                    text: '${strings('legal.tax.attribute.$name')}  ',
                    style: TextStyle(color: colors.muted),
                  ),
                  TextSpan(text: _valueOf(strings, name, value)),
                ],
              ),
              style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
            ),
          FigureRow(
            start: MetricText(base, strong: true),
            // A state is a word and not only a colour.
            end: Wrap(
              spacing: 8,
              runSpacing: 4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (kind['rate'] != null)
                  Text(
                    percentOf(kind['rate']),
                    style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
                  ),
                if (!settled)
                  StatusChip(
                    strings('legal.tax.state.${kind['state']}'),
                    // A sale the law takes the tax off is answered: nothing about it waits.
                    tone: kind['state'] == 'relieved' ? null : colors.warning,
                  ),
              ],
            ),
          ),
          Text(
            strings('legal.tax.lines', {'n': isolateFigure(formats.count(kind['lines'] as num?))}),
            style: small,
          ),
          for (final remark in remarks)
            if (remark != null && '$remark'.isNotEmpty) ProseText('$remark', style: small),
        ],
      ),
    );
  }
}

/// What a sale carries, as its reader would say it.
String _valueOf(Strings strings, String attribute, Object? value) => switch (value) {
  null || '' => strings('legal.tax.attributeMissing'),
  final bool answer => strings('legal.crossBorder.${answer ? 'yes' : 'no'}'),
  _ => isolated(
    attribute.endsWith('_country') ? countryName(strings, value) ?? '$value' : '$value',
  ),
};
