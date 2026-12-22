/// What one legal entity's books recorded as sales tax in a filing period, and what the approved
/// rules say it should have been — V4 §§10 and 12.
///
/// The two are never one group of figures. The first is a record and the second is this platform's
/// arithmetic, and a reader who took one for the other would copy an estimate onto a return.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';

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
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        rows: 4,
        panel: true,
        load: () => LegalRepository(
          auth.api,
        ).taxPosition(entityId: subject.entityId, from: subject.period.from, to: subject.period.to),
        builder: (context, payload) => _Position(
          period: subject.period,
          data: mapOf(payload['data']),
          meta: mapOf(payload['meta']),
        ),
      ),
    ],
  );
}

class _Position extends StatelessWidget {
  const _Position({required this.period, required this.data, required this.meta});

  final FilingPeriod period;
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

    Figure figure(String key, String label) =>
        Figure(strings('legal.tax.$label'), Metric.from(figures[key]));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        LeadFigure(
          label: strings('legal.tax.netLabel'),
          metric: Metric.from(figures['tax_net']),
          scope: [
            Text(period.label(strings), style: theme.textTheme.titleMedium),
            for (final line in _scope(strings, formats, basis))
              ProseText(line, style: theme.textTheme.bodySmall),
          ],
        ),
        if (contested.isNotEmpty) ContestedRules(contested),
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
            figure('base_without_a_decided_rate', 'baseUndecided'),
          ],
        ),
        SectionCard(
          title: strings('legal.tax.ratesInForce'),
          subtitle: changed.isEmpty
              ? null
              : strings('legal.tax.rateChanged', {'dates': formats.list(changed)}),
          child: rates.isEmpty
              ? Text(strings('legal.tax.noRates'), style: theme.textTheme.bodySmall)
              : RatesInForce(rates),
        ),
        _Kinds(classification: mapOf(data['classification']), dated: changed.isNotEmpty),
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
    final settled = kind['state'] == 'decided';

    final remarks = [
      if (dated) formats.range(kind['from'] as String?, kind['to'] as String?),
      (strings.isArabic ? kind['reason_ar'] : null) ?? kind['reason'],
      base.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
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
                  TextSpan(
                    text: value == null || '$value'.isEmpty
                        ? strings('legal.tax.attributeMissing')
                        : isolated('$value'),
                  ),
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
                    style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                  ),
                if (!settled)
                  StatusChip(strings('legal.tax.state.${kind['state']}'), tone: colors.warning),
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
