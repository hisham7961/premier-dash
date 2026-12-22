/// One legal entity's tax position on a handset — V4 §§10 and 12.
///
/// Two kinds of figure, and the whole screen is about not letting them merge. **What the books
/// recorded** is tax Odoo posted. **What a rule says** is this platform's arithmetic over an
/// approved rule version. Drawn in one grid they would invite a reader to treat the second as a
/// measurement, which is the single substitution the engine behind them exists to prevent — so the
/// recorded net is the one large figure, the estimate lives under its own heading with the
/// sentence that says what it is not, and every estimate carries its badge and its basis.
///
/// ## Whose figures they are
///
/// Which companies count is the server's answer — only links somebody verified — and the count
/// excluded as merely proposed travels with the figures, because a figure over three of five
/// companies that does not say so will be read as covering all five.
///
/// ## What a withheld figure looks like
///
/// The recorded half costs `finance.view_tax` and the modelled half
/// `legal.view_financial_exposure`. A reader holding one of the two sees the other's figures
/// **named**, each carrying the server's own sentence about which grant would open it — never a
/// shorter list, because a figure that vanishes reads as a figure that is nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';
import 'legal_page.dart';

/// What the books recorded, in the order an owner reads it.
///
/// The same keys and the same order as the web's, so a reader who has learned one client has
/// learned the other — and so a figure added to the position is added in one place on each side
/// rather than being drawn by one and silently dropped by the other.
const _recorded = <(String, String)>[
  ('tax_collected', 'collected'),
  ('tax_paid', 'paid'),
  ('taxable_base', 'taxableBase'),
  ('sales_base', 'salesBase'),
];

const _coverage = <(String, String)>[
  ('base_at_a_decided_rate', 'baseDecided'),
  ('base_without_a_decided_rate', 'baseUndecided'),
];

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
        builder: (context, payload) => _Body(
          period: subject.period,
          data: mapOf(payload['data']),
          meta: mapOf(payload['meta']),
        ),
      ),
    ],
  );
}

class _Body extends StatelessWidget {
  const _Body({required this.period, required this.data, required this.meta});

  final FilingPeriod period;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final figures = mapOf(data['figures']);
    final basis = mapOf(data['basis']);
    final classification = mapOf(data['classification']);

    Metric figure(String key) => Metric.from(figures[key]);

    List<Widget> tiles(List<(String, String)> group) => [
      for (final (key, label) in group)
        MetricTile(label: strings('legal.tax.$label'), metric: figure(key), dense: true),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Net(net: figure('tax_net'), period: period, basis: basis, note: meta['recorded_note']),
        const SizedBox(height: 18),

        _Group(title: strings('legal.tax.whatWasRecorded'), children: tiles(_recorded)),
        _Why(figures: figures, group: _recorded),
        if (meta['base_note'] != null) ...[
          const SizedBox(height: 8),
          Text(
            '${meta['base_note']}',
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ],
        const SizedBox(height: 16),

        // Under its own heading and never in the row above. The tile's estimate badge is not
        // enough on its own: the heading says what kind of figure this whole region holds.
        _Group(
          title: strings('legal.tax.whatARuleSays'),
          children: [
            MetricTile(
              label: strings('legal.tax.estimated'),
              metric: figure('tax_estimated'),
              dense: true,
            ),
            MetricTile(
              label: strings('legal.tax.difference'),
              metric: figure('estimate_difference'),
              dense: true,
            ),
          ],
        ),
        _Why(
          figures: figures,
          group: const [('tax_estimated', 'estimated'), ('estimate_difference', 'difference')],
        ),
        if (meta['estimate_note'] != null) ...[
          const SizedBox(height: 8),
          Text(
            '${meta['estimate_note']}',
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ],
        const SizedBox(height: 14),

        _Group(title: strings('legal.tax.coverage'), children: tiles(_coverage)),
        _Why(figures: figures, group: _coverage),
        const SizedBox(height: 14),

        _RulesAsked(
          rates: listOf(basis['rates_in_force']),
          attributes: listOf(basis['sale_attributes_read']),
        ),
        const SizedBox(height: 14),

        _Shapes(classification: classification),
      ],
    );
  }
}

/// The one figure that answers this screen's question: what the books say this entity owes.
///
/// A measurement rather than an interpretation, which is why it and not the estimate takes the
/// largest type. It reads "Not available" where the reader may not see posted tax, or where the
/// entity's companies keep books in currencies that do not agree — and the layout is built for
/// that rather than around it.
class _Net extends StatelessWidget {
  const _Net({required this.net, required this.period, required this.basis, required this.note});

  final Metric net;
  final FilingPeriod period;
  final Map<String, dynamic> basis;
  final Object? note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    String count(Object? value) => '${(value as num?)?.toInt() ?? 0}';

    final reason = net.state == MetricState.unavailable
        ? net.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'))
        : null;

    final lines = <String>[
      strings('legal.tax.companiesCounted', {'n': count(basis['companies_counted'])}),
      if (((basis['companies_excluded_unverified'] as num?) ?? 0) > 0)
        strings('legal.tax.companiesExcluded', {
          'n': count(basis['companies_excluded_unverified']),
        }),
      strings('legal.tax.shapesCovered', {
        'covered': count(basis['sale_shapes_decided']),
        'total': count(basis['sale_shapes']),
      }),
    ];

    return SectionCard(
      title: strings('legal.tax.netLabel'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // `raw` is never read without the state deciding first, and it goes through the house
          // money widget rather than a string built here: that widget carries the currency code,
          // takes the figure's own scale rather than a global two decimals, and isolates the
          // amount so a code or a minus sign cannot travel to the far end of an Arabic line.
          if (net.isAvailable)
            MoneyText(
              net.raw,
              currency: net.currency,
              decimals: net.decimals,
              style: theme.textTheme.headlineMedium?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            )
          else
            Text(
              strings('legal.tax.netUnknown'),
              style: theme.textTheme.headlineSmall?.copyWith(
                fontWeight: FontWeight.w700,
                color: colors.muted,
              ),
            ),
          if (reason != null && reason.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(reason, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          const SizedBox(height: 10),
          Text(
            period.label(strings),
            style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
          ),
          const SizedBox(height: 4),
          for (final line in lines)
            Padding(
              padding: const EdgeInsets.only(bottom: 2),
              // One key with its figures in it, never fragments the layout puts in order: Arabic
              // and English do not order these sentences the same way, and a figure inside Arabic
              // prose has to be isolated or the bidirectional algorithm moves its sign.
              child: Text(
                isolateFiguresInProse(line),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
              ),
            ),
          if (note != null) ...[
            const SizedBox(height: 8),
            Text('$note', style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
          ],
        ],
      ),
    );
  }
}

/// Which rules were asked, whether or not they answered.
///
/// §33 asks an approved rule version's calculations to be reproducible, and a reader checking a
/// period needs the version ids — not only the rate that won.
class _RulesAsked extends StatelessWidget {
  const _RulesAsked({required this.rates, required this.attributes});

  final List<dynamic> rates;
  final List<dynamic> attributes;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return SectionCard(
      title: strings('legal.tax.rulesAsked'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (rates.isEmpty)
            Text(
              strings('legal.tax.noRates'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final row in rates.whereType<Map>())
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                children: [
                  Expanded(child: Text('${row['rule_key']}', style: theme.textTheme.bodyMedium)),
                  MoneyText(
                    row['rate'],
                    percent: true,
                    decimals: 2,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
                  const SizedBox(width: 12),
                  Text(
                    isolateFiguresInProse(
                      strings('legal.tax.versionShort', {'n': '${row['rule_version_id']}'}),
                    ),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                  ),
                ],
              ),
            ),
          if (attributes.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              '${strings('legal.tax.attributesRead')} '
              '${attributes.map((key) => strings('legal.tax.attribute.$key')).join(strings('list.separator'))}',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
        ],
      ),
    );
  }
}

/// The group-by-group answer: what the rules said about each distinct shape of sale.
///
/// This is what makes the estimate checkable rather than merely plausible, and it is the only
/// place a curator can see why a pack left part of a period unplaced. It is a decomposition of
/// the ledger, so it costs the same grant the recorded figures do — and a reader without it gets
/// the server's own sentence saying so rather than an empty list.
class _Shapes extends StatelessWidget {
  const _Shapes({required this.classification});

  final Map<String, dynamic> classification;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final shapes = listOf(classification['shapes']);
    final refused = classification['state'] == 'not_permitted';
    final refusal = strings.isArabic
        ? '${classification['reason_ar'] ?? classification['reason'] ?? ''}'
        : '${classification['reason'] ?? ''}';

    return SectionCard(
      title: strings('legal.tax.shapes'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (refused)
            Text(refusal, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted))
          else if (shapes.isEmpty)
            Text(
              strings('legal.tax.noShapes'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          for (final shape in shapes.whereType<Map>()) _Shape(shape: shape.cast<String, dynamic>()),
        ],
      ),
    );
  }
}

class _Shape extends StatelessWidget {
  const _Shape({required this.shape});

  final Map<String, dynamic> shape;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final base = Metric.from(shape['base']);
    final attributes = mapOf(shape['attributes']);
    final reason = strings.isArabic
        ? '${shape['reason_ar'] ?? shape['reason'] ?? ''}'
        : '${shape['reason'] ?? ''}';
    final agreed = listOf(shape['agreed_with']);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              // State is a word plus a shape, never colour alone: someone colour-blind, or
              // reading a printed export, has to get the same information.
              StatusChip(
                strings('legal.tax.state.${shape['state']}'),
                tone: shape['state'] == 'decided' ? colors.text : colors.muted,
              ),
              const SizedBox(width: 8),
              Expanded(child: Text('${shape['rule_key'] ?? ''}', style: theme.textTheme.bodySmall)),
              if (base.isAvailable)
                MoneyText(
                  base.raw,
                  currency: base.currency,
                  decimals: base.decimals,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
            ],
          ),
          // On its own line, whole: a sentence beside the chip has no room to say why.
          if (!base.isAvailable)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Text(
                base.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                    strings('metric.unavailable'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          const SizedBox(height: 4),
          for (final entry in attributes.entries)
            Padding(
              padding: const EdgeInsets.only(bottom: 2),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 132,
                    child: Text(
                      strings('legal.tax.attribute.${entry.key}'),
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      entry.value == null || '${entry.value}'.isEmpty
                          ? strings('legal.tax.attributeMissing')
                          : '${entry.value}',
                      style: theme.textTheme.bodySmall,
                    ),
                  ),
                ],
              ),
            ),
          if (shape['rate'] != null) ...[
            const SizedBox(height: 2),
            Row(
              children: [
                SizedBox(
                  width: 132,
                  child: Text(
                    strings('legal.tax.rate'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                  ),
                ),
                MoneyText(
                  shape['rate'],
                  percent: true,
                  decimals: 2,
                  style: theme.textTheme.bodySmall?.copyWith(
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
          ],
          if (reason.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(reason, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          if (agreed.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              '${strings('legal.tax.agreedWith')} ${agreed.join(strings('list.separator'))}',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
          const SizedBox(height: 4),
          Text(
            isolateFiguresInProse(strings('legal.tax.lines', {'n': '${shape['lines'] ?? 0}'})),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ],
      ),
    );
  }
}

/// Why the figures above are not figures, in the server's own words.
///
/// [MetricTile] prints the short name of a reason — "Not available", "Not permitted" — and stops
/// there, because a tile is a glance and a sentence inside one is a wall. For most figures that
/// is right. For these it is not: the actionable half of a tax refusal is the detail, which names
/// the grant that would open it or how much of the period was left unplaced, and a reader who
/// sees only "Not available" has been told nothing they can act on. The web prints the same
/// sentence inside its tile; this is where the handset puts it.
///
/// An estimate's basis belongs here too, for the opposite reason: the tile badges it as an
/// estimate and says nothing about what it covers.
class _Why extends StatelessWidget {
  const _Why({required this.figures, required this.group});

  final Map<String, dynamic> figures;
  final List<(String, String)> group;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final rows = <(String, String)>[];

    for (final (key, label) in group) {
      final metric = Metric.from(figures[key]);

      // The server's own detail first, and the named sentence only where there is none.
      //
      // `Metric.reasonText` prefers the dictionary's short name for a known code, which is right
      // for a tile and wrong here: "Not permitted" and "Not available" are the two sentences this
      // screen's refusals most need to go beyond. The detail is what names the grant that would
      // open the figure, or how much of the period was left unplaced — the half a reader can act
      // on — and it arrives in both languages.
      final detail = strings.isArabic && (metric.detailAr?.isNotEmpty ?? false)
          ? metric.detailAr
          : metric.detail;

      final text = switch (metric.state) {
        MetricState.unavailable =>
          (detail?.isNotEmpty ?? false)
              ? detail
              : metric.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')),
        MetricState.estimated => metric.basisIn(strings.isArabic),
        _ => null,
      };

      if (text != null && text.isNotEmpty) rows.add((strings('legal.tax.$label'), text));
    }

    if (rows.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (label, text) in rows)
            Padding(
              padding: const EdgeInsets.only(bottom: 6),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  Text(text, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// One bounded region per question, with a single quiet heading over it.
class _Group extends StatelessWidget {
  const _Group({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(bottom: 8, left: 2, right: 2),
          child: Text(
            title,
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
        MetricGrid(children: children),
      ],
    );
  }
}
