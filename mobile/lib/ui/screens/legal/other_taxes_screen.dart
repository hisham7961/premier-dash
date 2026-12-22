/// The other tax types on a handset — V4 §10.
///
/// Withholding, payroll and customs. A separate screen from the tax position and not a tab of it,
/// because the two answer different kinds of question: the sales tax has a figure Odoo posted to
/// compare an estimate against, and these three have nothing of the kind.
///
/// ## This screen's real subject is the refusal
///
/// Two of the three taxes cannot be measured from this platform's records at all — the mirror
/// holds no employees, no payroll runs, no customs values and no tariff codes — and the server
/// says so by name rather than returning nought or omitting them. A tax absent from a screen reads
/// as a tax with nothing owed, so all three are drawn, and the two that cannot be measured are
/// drawn with the server's own sentence saying what is missing and that it is the base and not the
/// law.
///
/// So the layout is built to be read when every figure on it is a refusal, rather than treating
/// that as the edge case. The per-tax cards exist mainly to carry sentences.
///
/// ## Why the lead figure is an estimate, and how that is kept honest
///
/// The tax position's lead is a measurement — net tax on record — and this screen has none to
/// show. Its lead is therefore the withholding estimate, which is an interpretation, so three
/// things travel with it and none of them is optional: the word *estimated* in the label, the badge
/// [MoneyText] draws for an estimated metric, and the server's own basis printed underneath. The
/// basis is the one that matters: the base rests on supplier country as a **proxy** for tax
/// residence, which is not the legal test, and a figure that does not say so invites being read as
/// a determination.
///
/// ## Two different silences
///
/// "No approved rule states a rate for this tax" and "a rule is in force and its base is not
/// mirrored" are different answers, and a reader deciding whether to chase an accountant needs the
/// right one. So the rules in force are listed for every tax, measurable or not, and the state
/// chip tells the two apart in a word rather than in a colour.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_modules.dart';
import 'tax_position_screen.dart' show FilingPeriod;

/// Every tax this endpoint answers, in the order a reader reads them.
///
/// Fixed, and deliberately NOT read off the payload's keys. The server's contract is that all
/// three arrive whether or not they can be measured; a screen driven by the keys that happen to
/// carry a figure would drop one the first time the server sent a thinner body, and the same list
/// in the same order on both clients is what lets a reader who has learned one read the other.
const otherTaxTypes = <String>['withholding', 'payroll', 'customs'];

/// One tax as this screen reads it: what is known, and — where nothing is — which silence it is.
///
/// `state` is the row's one-word answer, and the word is the whole signal: `base_only` and
/// `rules_only` differ by what the platform could derive, and a reader of a printed export or a
/// reader who cannot distinguish two greys has to get the same information.
class OtherTaxRow {
  const OtherTaxRow({
    required this.tax,
    required this.base,
    required this.estimated,
    required this.rules,
    required this.state,
    required this.missing,
    required this.excluded,
  });

  final String tax;
  final Metric base;
  final Metric estimated;

  /// The approved rate rules in force for this tax, listed whether or not any figure came of them.
  final List<Map<String, dynamic>> rules;

  /// `estimated` | `base_only` | `rules_only` | `nothing` | `withheld`.
  final String state;

  /// True where the payload said nothing at all about this tax. Not the same as a refusal, and
  /// worth printing rather than hiding behind a row of dashes.
  final bool missing;

  /// Suppliers left out of a withholding base because nothing records where they are, with the
  /// payload's own functional currency attached — the block itself carries none.
  final ExcludedSuppliers? excluded;

  /// Read one tax out of `data.taxes`.
  factory OtherTaxRow.from(String tax, Map<String, dynamic>? row, String? currency) {
    final base = row == null ? Metric.missing : Metric.from(row['base']);
    final estimated = row == null ? Metric.missing : Metric.from(row['estimated']);
    final rules = [
      for (final rule in listOf(row?['rules_in_force']).whereType<Map>())
        rule.cast<String, dynamic>(),
    ];

    /*
     * A withheld figure is told apart from an unmeasurable one by the server's own reason code and
     * never by guessing from the absence. The two read alike on the wire — `unavailable` with a
     * sentence — and they are opposite facts: one says this platform cannot know, the other says
     * this reader may not be told. Conflating them tells an under-privileged reader that the
     * product is less capable than it is.
     */
    final withheld = base.reason == 'not_permitted' && estimated.reason == 'not_permitted';

    final state = withheld
        ? 'withheld'
        : estimated.isAvailable
        ? 'estimated'
        : base.isAvailable
        ? 'base_only'
        : rules.isNotEmpty
        ? 'rules_only'
        : 'nothing';

    return OtherTaxRow(
      tax: tax,
      base: base,
      estimated: estimated,
      rules: rules,
      state: state,
      missing: row == null,
      excluded: ExcludedSuppliers.from(row?['excluded_for_unknown_residence'], currency),
    );
  }

  /// Every tax, in order, from one payload.
  static List<OtherTaxRow> all(Map<String, dynamic> data) {
    final taxes = mapOf(data['taxes']);
    final currency = data['currency'] as String?;

    return [
      for (final tax in otherTaxTypes)
        OtherTaxRow.from(
          tax,
          taxes[tax] is Map ? (taxes[tax] as Map).cast<String, dynamic>() : null,
          currency,
        ),
    ];
  }

  /// The row that answers the screen's question, for the one large figure.
  ///
  /// The first tax with an estimate, else the first with a base, else the first row at all — so
  /// the lead is the most specific thing the payload actually holds, and on this platform that is
  /// withholding. Where nothing is known the lead is still a row and still names its tax: a hero
  /// region that disappears when every figure is unavailable leaves a gap, and a gap where a
  /// figure was reads as nought.
  static OtherTaxRow lead(List<OtherTaxRow> rows) {
    for (final row in rows) {
      if (row.state == 'estimated') return row;
    }
    for (final row in rows) {
      if (row.state == 'base_only') return row;
    }

    return rows.first;
  }

  /// How many taxes this platform cannot measure at all, for the sentence above the rows.
  ///
  /// Counted rather than fixed at two: the mirror gains tables over time, and a sentence saying
  /// "two of three" while the payload says otherwise is the kind of wrong a reader trusts.
  /// A `withheld` row is not counted — a figure this reader may not see is not a figure the
  /// platform cannot derive.
  static int unmeasured(List<OtherTaxRow> rows) =>
      rows.where((row) => row.state == 'rules_only' || row.state == 'nothing').length;
}

/// The suppliers a withholding base left out, because nothing records their country.
///
/// Excluded AND counted. Assuming resident understates the base, assuming non-resident overstates
/// it, and a figure that silently drops them is a figure the owner will read as covering every
/// supplier.
class ExcludedSuppliers {
  const ExcludedSuppliers({
    required this.groups,
    required this.amount,
    required this.currency,
    required this.reason,
    required this.reasonAr,
  });

  final int groups;

  /// Null where those documents were in currencies with no rate between them. The count is still
  /// the honest half of the answer, and must not be printed as nought.
  final Object? amount;

  final String? currency;
  final String? reason;
  final String? reasonAr;

  static ExcludedSuppliers? from(Object? node, String? currency) {
    if (node is! Map) return null;

    final map = node.cast<String, dynamic>();

    return ExcludedSuppliers(
      groups: (map['supplier_document_groups'] as num?)?.toInt() ?? 0,
      amount: map['amount'],
      currency: currency,
      reason: map['reason'] as String?,
      reasonAr: map['reason_ar'] as String?,
    );
  }

  String? reasonIn(bool arabic) => arabic && (reasonAr?.isNotEmpty ?? false) ? reasonAr : reason;
}

class OtherTaxesScreen extends StatefulWidget {
  const OtherTaxesScreen({super.key, required this.auth, required this.now, required this.filters});

  final AuthController auth;

  /// Passed in rather than read from the clock, so a test states the period it means instead of
  /// depending on the day it runs.
  final DateTime now;

  /// Carried only so the module strip can hand it back to the other modules. This screen sends no
  /// company selection: which companies count is the server's answer, and only verified links
  /// count.
  final FiltersController filters;

  @override
  State<OtherTaxesScreen> createState() => _OtherTaxesScreenState();
}

class _OtherTaxesScreenState extends State<OtherTaxesScreen> {
  final _view = GlobalKey<AsyncViewState<Map<String, dynamic>>>();

  late final List<FilingPeriod> _periods = FilingPeriod.around(widget.now);

  int? _entityId;
  late String _periodKey = _periods.first.key;

  FilingPeriod get _period => _periods.firstWhere((row) => row.key == _periodKey);

  /// A withholding figure drawn for the previous quarter, sitting under this quarter's heading, is
  /// the most confidently wrong thing this screen could show — so a change of either choice
  /// re-asks the server rather than re-labelling what is already on screen.
  void _choose(VoidCallback change) {
    setState(change);
    _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final repository = LegalRepository(widget.auth.api);

    return Scaffold(
      appBar: AppBar(title: Text(strings('legal.otherTax.title'))),
      body: AsyncView<Map<String, dynamic>>(
        key: _view,
        skeleton: const PanelSkeleton(rows: 4),
        load: () async {
          final entities = listOf(mapOf(await repository.entities())['data']);

          if (entities.isEmpty) return <String, dynamic>{'entities': const []};

          _entityId ??= (mapOf(entities.first)['id'] as num?)?.toInt();

          return <String, dynamic>{
            'entities': entities,
            'position': await repository.otherTaxes(
              entityId: _entityId!,
              from: _period.from,
              to: _period.to,
            ),
          };
        },
        builder: (context, payload, state) {
          final entities = listOf(payload['entities']);

          if (entities.isEmpty) {
            return StateBlock(
              state: LoadState.empty,
              title: strings('legal.otherTax.noEntity'),
              body: strings('legal.otherTax.noEntityBody'),
            );
          }

          final position = mapOf(payload['position']);

          return _Body(
            auth: widget.auth,
            filters: widget.filters,
            entities: entities,
            entityId: _entityId,
            periods: _periods,
            period: _period,
            onEntity: (id) => _choose(() => _entityId = id),
            onPeriod: (key) => _choose(() => _periodKey = key),
            data: mapOf(position['data']),
            meta: mapOf(position['meta']),
          );
        },
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.auth,
    required this.filters,
    required this.entities,
    required this.entityId,
    required this.periods,
    required this.period,
    required this.onEntity,
    required this.onPeriod,
    required this.data,
    required this.meta,
  });

  final AuthController auth;
  final FiltersController filters;
  final List<dynamic> entities;
  final int? entityId;
  final List<FilingPeriod> periods;
  final FilingPeriod period;
  final ValueChanged<int?> onEntity;
  final ValueChanged<String> onPeriod;
  final Map<String, dynamic> data;
  final Map<String, dynamic> meta;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final rows = OtherTaxRow.all(data);
    final lead = OtherTaxRow.lead(rows);
    final unmeasured = OtherTaxRow.unmeasured(rows);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        LegalModuleStrip(current: LegalModule.otherTaxes, auth: auth, filters: filters),

        _Chooser(
          entities: entities,
          entityId: entityId,
          periods: periods,
          period: period,
          onEntity: onEntity,
          onPeriod: onPeriod,
        ),
        const SizedBox(height: 14),

        _Lead(
          row: lead,
          period: period,
          unmeasured: unmeasured,
          total: rows.length,
          note: meta['estimate_note'],
        ),
        const SizedBox(height: 16),

        // A table on a phone becomes a list of rows where the figures that matter are visible
        // without opening anything — which on this screen means the refusal is visible too.
        SectionCard(
          title: strings('legal.otherTax.whereEachStands'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final row in rows) _Standing(row: row),
              if (meta['unmeasured_note'] != null) ...[
                const SizedBox(height: 4),
                Text(
                  '${meta['unmeasured_note']}',
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                ),
              ],
            ],
          ),
        ),

        for (final row in rows) ...[
          const SizedBox(height: 12),
          _Detail(row: row, withholdingNote: meta['withholding_note']),
        ],

        if (data['sales_tax_is_elsewhere'] != null) ...[
          const SizedBox(height: 12),
          SectionCard(
            title: strings('legal.otherTax.salesTax'),
            child: Text(
              strings.isArabic
                  ? '${mapOf(data['sales_tax_is_elsewhere'])['note_ar'] ?? mapOf(data['sales_tax_is_elsewhere'])['note'] ?? ''}'
                  : '${mapOf(data['sales_tax_is_elsewhere'])['note'] ?? ''}',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ),
        ],
      ],
    );
  }
}

/// The two choices this screen offers, and there are no others: the entity that files and the
/// period it files for. The same pair the tax position offers, because the two screens are halves
/// of one filing question.
class _Chooser extends StatelessWidget {
  const _Chooser({
    required this.entities,
    required this.entityId,
    required this.periods,
    required this.period,
    required this.onEntity,
    required this.onPeriod,
  });

  final List<dynamic> entities;
  final int? entityId;
  final List<FilingPeriod> periods;
  final FilingPeriod period;
  final ValueChanged<int?> onEntity;
  final ValueChanged<String> onPeriod;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    String nameOf(Map<String, dynamic> row) {
      final arabic = '${row['name_ar'] ?? ''}';

      return strings.isArabic && arabic.isNotEmpty ? arabic : '${row['name'] ?? ''}';
    }

    return SectionCard(
      title: strings('legal.otherTax.entity'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          DropdownButtonFormField<int>(
            initialValue: entityId,
            isExpanded: true,
            decoration: InputDecoration(labelText: strings('legal.otherTax.entity')),
            items: [
              for (final row in entities.whereType<Map>())
                DropdownMenuItem<int>(
                  value: (row['id'] as num?)?.toInt(),
                  child: Text(nameOf(row.cast<String, dynamic>()), overflow: TextOverflow.ellipsis),
                ),
            ],
            onChanged: onEntity,
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            initialValue: period.key,
            isExpanded: true,
            decoration: InputDecoration(labelText: strings('legal.otherTax.period')),
            items: [
              for (final row in periods)
                DropdownMenuItem<String>(value: row.key, child: Text(row.label(strings))),
            ],
            onChanged: (key) {
              if (key != null) onPeriod(key);
            },
          ),
        ],
      ),
    );
  }
}

/// The one figure that answers this screen's question, set large and alone.
///
/// It is an interpretation and not a measurement, so it never appears without the word *estimated*
/// in its label and the server's own basis underneath. Where even this is unavailable it reads as
/// unavailable and the region stays: a hero that vanishes leaves a gap, and a gap reads as nought.
class _Lead extends StatelessWidget {
  const _Lead({
    required this.row,
    required this.period,
    required this.unmeasured,
    required this.total,
    required this.note,
  });

  final OtherTaxRow row;
  final FilingPeriod period;
  final int unmeasured;
  final int total;
  final Object? note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final estimated = row.estimated;
    final basis = estimated.state == MetricState.estimated
        ? estimated.basisIn(strings.isArabic)
        : estimated.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'));

    return SectionCard(
      title: strings('legal.otherTax.tax.${row.tax}'),
      subtitle: strings('legal.otherTax.estimated'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // `raw` is never read without the state deciding first, and it goes through the house
          // money widget rather than a string built here: that widget carries the currency code,
          // takes the figure's own scale rather than a global two decimals — three places for a
          // dinar — and isolates the amount so a code or a minus sign cannot travel to the far end
          // of an Arabic line.
          if (estimated.isAvailable)
            MoneyText(
              estimated.raw,
              currency: estimated.currency,
              decimals: estimated.decimals,
              style: theme.textTheme.headlineMedium?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            )
          else
            Text(
              strings('legal.otherTax.estimatedUnknown'),
              style: theme.textTheme.headlineSmall?.copyWith(
                fontWeight: FontWeight.w700,
                color: colors.muted,
              ),
            ),
          if (basis != null && basis.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(basis, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          const SizedBox(height: 10),
          Text(
            period.label(strings),
            style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
          ),
          if (unmeasured > 0) ...[
            const SizedBox(height: 2),
            Text(
              // One key with its figures in it, never fragments the layout puts in order: Arabic
              // and English do not order this sentence the same way, and a figure inside Arabic
              // prose has to be isolated or the bidirectional algorithm moves its sign.
              isolateFiguresInProse(
                strings('legal.otherTax.unmeasured', {'n': '$unmeasured', 'total': '$total'}),
              ),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
          if (note != null) ...[
            const SizedBox(height: 8),
            Text('$note', style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle)),
          ],
        ],
      ),
    );
  }
}

/// One tax's line in the standing list: its name, its one-word state, and its two figures.
class _Standing extends StatelessWidget {
  const _Standing({required this.row});

  final OtherTaxRow row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  strings('legal.otherTax.tax.${row.tax}'),
                  style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                ),
              ),
              // State is a word inside a shape, never a colour alone. The difference between a row
              // with a figure and one without is weight, not hue.
              StatusChip(
                strings('legal.otherTax.state.${row.state}'),
                tone: row.state == 'estimated' || row.state == 'base_only'
                    ? colors.text
                    : colors.muted,
              ),
            ],
          ),
          const SizedBox(height: 6),
          _Figure(label: strings('legal.otherTax.base'), metric: row.base),
          _Figure(label: strings('legal.otherTax.estimated'), metric: row.estimated),
        ],
      ),
    );
  }
}

/// A label over its figure, which is the shape a narrow screen can read without a table.
///
/// An unavailable figure prints the server's own sentence and never a nought — that is the whole
/// reason the envelope exists, and on this screen most of these cells are that sentence.
class _Figure extends StatelessWidget {
  const _Figure({required this.label, required this.metric});

  final String label;
  final Metric metric;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 96,
            child: Text(
              label,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ),
          Expanded(
            child: metric.isAvailable
                ? Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: MoneyText(
                      metric.raw,
                      currency: metric.currency,
                      decimals: metric.decimals,
                      style: theme.textTheme.bodyMedium?.copyWith(
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  )
                : Text(
                    metric.reasonText(strings.isArabic, strings.or, strings('metric.unavailable')) ??
                        strings('metric.unavailable'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
          ),
        ],
      ),
    );
  }
}

/// One tax's own card, carrying the sentences.
///
/// This is where "we hold a rule and cannot measure its base" is told apart from "we hold no
/// rule", which is the distinction the endpoint exists for.
class _Detail extends StatelessWidget {
  const _Detail({required this.row, required this.withholdingNote});

  final OtherTaxRow row;
  final Object? withholdingNote;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    /*
     * The server's own detail, not the dictionary's short name for the code. "Not available" is
     * the wrong half of the answer here: the detail is what says there is no wage base to measure
     * payroll tax on, which is the half a reader can act on, and it arrives in both languages.
     *
     * Read off `base` rather than `estimated`, because where the base cannot be derived the
     * estimate carries the base's reason through and printing both says the same thing twice.
     */
    String? sentenceOf(Metric metric) {
      if (metric.state == MetricState.estimated) return metric.basisIn(strings.isArabic);

      final detail = strings.isArabic && (metric.detailAr?.isNotEmpty ?? false)
          ? metric.detailAr
          : metric.detail;

      if (detail?.isNotEmpty ?? false) return detail;

      return metric.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'));
    }

    final sentence = row.missing ? strings('legal.otherTax.missing') : sentenceOf(row.base);

    /*
     * The estimate's own sentence, where it says something the base's does not.
     *
     * Two cases need it and one must not have it. A base that exists with no settled rate: the
     * refusal is about the RATE and is the half a reader can act on. A withheld pair: the two
     * halves cost different grants — `finance.view_tax` for the base and
     * `legal.view_financial_exposure` for the estimate — and naming only one tells a reader to ask
     * for the wrong permission. Payroll and customs carry the same sentence twice, because the
     * estimate inherits the base's reason, and printing it twice makes one refusal look like two
     * separate problems.
     */
    final estimateSentence = sentenceOf(row.estimated);
    final rateSentence = (estimateSentence?.isNotEmpty ?? false) && estimateSentence != sentence
        ? estimateSentence
        : null;

    final excluded = row.excluded;

    return SectionCard(
      title: strings('legal.otherTax.tax.${row.tax}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            strings('legal.otherTax.measuredOnLabel'),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
          Text(
            strings('legal.otherTax.measuredOn.${row.tax}'),
            style: theme.textTheme.bodyMedium,
          ),

          if (sentence != null && sentence.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(sentence, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],
          if (rateSentence != null && rateSentence.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(rateSentence, style: theme.textTheme.bodySmall?.copyWith(color: colors.muted)),
          ],

          if (excluded != null) ...[
            const SizedBox(height: 10),
            Text(
              strings('legal.otherTax.excluded'),
              style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
            ),
            // A Wrap and not a Row. The count and the amount are two whole figures and neither may
            // be clipped; at one and a half times the text size on a 390pt handset — which a
            // finance app's audience often reads at — a Row overflowed them by 272pt.
            Wrap(
              spacing: 10,
              runSpacing: 2,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Text(
                  isolateFiguresInProse(
                    strings('legal.otherTax.excludedGroups', {'n': '${excluded.groups}'}),
                  ),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
                if (excluded.amount != null)
                  MoneyText(
                    excluded.amount,
                    currency: excluded.currency,
                    style: theme.textTheme.bodySmall?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
              ],
            ),
            if (excluded.amount == null)
              Text(
                strings('legal.otherTax.excludedAmountUnknown'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            if ((excluded.reasonIn(strings.isArabic)?.isNotEmpty ?? false))
              Text(
                excluded.reasonIn(strings.isArabic)!,
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
          ],

          const SizedBox(height: 10),
          Text(
            strings('legal.otherTax.rulesInForce'),
            style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600),
          ),
          if (row.rules.isEmpty && !row.missing)
            Text(
              strings('legal.otherTax.noRules'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          // §33 asks an approved rule version's calculations to be reproducible, so the version id
          // travels with the rate rather than only the rate that won.
          for (final rule in row.rules)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 3),
              child: Row(
                children: [
                  Expanded(child: Text('${rule['key']}', style: theme.textTheme.bodySmall)),
                  MoneyText(
                    rule['rate'],
                    percent: true,
                    decimals: 2,
                    style: theme.textTheme.bodySmall?.copyWith(
                      fontFeatures: const [FontFeature.tabularFigures()],
                    ),
                  ),
                  const SizedBox(width: 10),
                  Text(
                    isolateFiguresInProse(
                      strings('legal.tax.versionShort', {'n': '${rule['rule_version_id']}'}),
                    ),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                  ),
                ],
              ),
            ),

          if (row.tax == 'withholding' && withholdingNote != null) ...[
            const SizedBox(height: 10),
            Text(
              '$withholdingNote',
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
        ],
      ),
    );
  }
}
