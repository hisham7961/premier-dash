/// Reorder — إعادة الطلب. V3 §36 on the handset.
///
/// A watch list, never an order. Nothing on this screen writes to Odoo and nothing here
/// creates a purchase order; the one action it offers records what the OWNER decided, in
/// Premier, against the exact quantity they were looking at when they decided it.
///
/// Three things the list is arranged to keep visible, because each is a way a reorder screen
/// quietly misleads:
///
///  - A product whose demand could not be measured is `not_assessable`, which is not a clean
///    bill of health. It is counted and named rather than dropped.
///  - A lead time somebody typed into Odoo is a plan; one read from the purchase history is a
///    fact. Every row says which its cover was worked out from.
///  - A suggested quantity is what would cover the horizon, not what anybody should buy. The
///    cost beside it is an estimate at the last price paid.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/planning.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

/// The risk bands, worst first: the order an owner reads them in.
const _risks = ['all', 'out_of_stock', 'critical', 'at_risk', 'adequate', 'not_assessable'];

class ReorderScreen extends StatefulWidget {
  const ReorderScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ReorderScreen> createState() => _ReorderScreenState();
}

class _ReorderScreenState extends State<ReorderScreen> {
  String _risk = 'all';
  final _view = GlobalKey<AsyncViewState<ReorderList>>();

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  /// Files a decision, then reloads: the row must come back carrying what was recorded, so a
  /// reader is never looking at a button that claims something the server did not store.
  Future<void> _decide(ReorderRow row, String status) async {
    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await widget.auth.planning.decideReorder(
        company: row.companyId,
        product: row.productId,
        status: status,
        againstQuantity: row.suggestedQuantity,
      );

      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(strings('reorder.recorded.$status'))));
      await _view.currentState?.refresh();
    } on ApiException catch (cause) {
      if (!mounted) return;
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            cause.isForbidden
                ? strings('reorder.decisionForbidden')
                : strings('reorder.decisionFailed'),
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('reorder.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      /*
       * The registry's definitions of the three stock quantities, for the card at the foot of
       * this screen that already holds its caveats. Every card above prints "on hand", and the
       * owner's note of this round was that a stock figure which does not say which of the
       * three it is cannot be read: the engine behind this screen reads the same quants the
       * stock screens do.
       *
       * The registry half of the dictionary rather than the dashboard's, because
       * `stock_quantity`, `reserved_quantity` and `available_quantity` are registry ids and
       * `GET /kpis/definitions` carries none of the three. See `models/metric_registry.dart`
       * for why the two halves are never merged.
       */
      body: MetricDictionaryScope(
        load: () => widget.auth.intelligence.metricCatalogue(widget.filters.analyticsQuery),
        reader: '${widget.auth.user?.id}',
        child: AsyncView<ReorderList>(
          key: _view,
          load: () => widget.auth.planning.reorder(
            widget.filters.analyticsQuery,
            risk: _risk == 'all' ? null : _risk,
          ),
          builder: (context, list, state) => _Body(
            list: list,
            risk: _risk,
            filters: widget.filters,
            onRisk: (value) {
              setState(() => _risk = value);
              _view.currentState?.refresh();
            },
            onDecide: _decide,
          ),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.list,
    required this.risk,
    required this.filters,
    required this.onRisk,
    required this.onDecide,
  });

  final ReorderList list;
  final String risk;

  /// The reader's grant and selection, for the company label on each card.
  final FiltersController filters;

  final void Function(String) onRisk;
  final Future<void> Function(ReorderRow, String) onDecide;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.muted);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
      children: [
        Text(strings('reorder.watchListNote'), style: small),
        const SizedBox(height: 12),

        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final band in _risks)
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 8),
                  child: ChoiceChip(
                    label: Text(
                      band == 'all'
                          ? strings('reorder.risk.all')
                          : '${strings('reorder.risk.$band')} ${list.byRisk[band] ?? 0}',
                    ),
                    selected: band == risk,
                    onSelected: (_) => onRisk(band),
                  ),
                ),
            ],
          ),
        ),

        const SizedBox(height: 14),
        Wrap(
          spacing: 16,
          runSpacing: 6,
          children: [
            Text(strings('reorder.asked', {'n': list.productsAsked}), style: small),
            Text(strings('reorder.found', {'n': list.recommendations}), style: small),
            Text(strings('reorder.actionable', {'n': list.actionable}), style: small),
            if (list.horizon > 0)
              Text(strings.plural('reorder.horizon', list.horizon), style: small),
          ],
        ),

        // A product nothing could be said about is counted here rather than dropped: a list
        // that quietly omits the unmeasurable reads as a clean bill of health.
        if (list.notAssessable > 0) ...[
          const SizedBox(height: 10),
          Text(
            strings.plural('reorder.unassessed', list.notAssessable),
            style: small?.copyWith(color: PremierColors.of(context).warning),
          ),
        ],

        const SizedBox(height: 16),

        if (list.rows.isEmpty)
          StateBlock(
            state: LoadState.empty,
            title: strings('reorder.emptyTitle'),
            body: strings('reorder.emptyBody'),
          )
        else
          for (final row in list.rows)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _Row(
                row: row,
                canDecide: list.canDecide,
                filters: filters,
                onDecide: onDecide,
              ),
            ),

        const SizedBox(height: 16),
        SectionCard(
          title: strings('reorder.limitationsTitle'),
          // What "on hand" on every card above is, and the two figures it is confused
          // with. This card is where this screen's caveats already live, so the marker
          // goes in its heading rather than under each of twenty cards.
          metrics: const ['stock_quantity', 'reserved_quantity', 'available_quantity'],
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings('reorder.neverOrders'), style: small),
              if (list.positionText(arabic) != null) ...[
                const SizedBox(height: 8),
                Text(list.positionText(arabic)!, style: small),
              ],
              if (list.budgetsText(arabic) != null) ...[
                const SizedBox(height: 8),
                Text(list.budgetsText(arabic)!, style: small),
              ],
            ],
          ),
        ),
      ],
    );
  }
}

class _Row extends StatelessWidget {
  const _Row({
    required this.row,
    required this.canDecide,
    required this.filters,
    required this.onDecide,
  });

  final ReorderRow row;
  final bool canDecide;
  final FiltersController filters;
  final Future<void> Function(ReorderRow, String) onDecide;

  /// Not a `const` map: a risk tone answers to the theme, so it is read per build.
  static Map<String, Color> _tonesOf(BuildContext context) {
    final colors = PremierColors.of(context);

    return {
      'out_of_stock': colors.negative,
      'critical': colors.negative,
      'at_risk': colors.warning,
      'adequate': colors.positive,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final small = theme.textTheme.bodySmall?.copyWith(color: colors.subtle);

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  row.product,
                  textDirection: directionOf(row.product),
                  style: theme.textTheme.titleSmall,
                ),
              ),
              const SizedBox(width: 10),
              // The band in a word as well as a colour, so a printed export and a reader who
              // cannot see colour get the same information.
              StatusChip(
                strings('reorder.risk.${row.risk}'),
                tone: _tonesOf(context)[row.risk] ?? colors.muted,
              ),
            ],
          ),
          // Which business has to order. Every card is keyed by company AND product and none
          // of them named the company, so two companies short of the same item produced two
          // cards that looked identical — and a reader recording "ordered" on one of them
          // could not tell which business they had just ordered for.
          if (companyRowChip(filters, row.companyId) case final chip when chip.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Row(children: chip),
            ),
          const SizedBox(height: 10),

          Wrap(
            spacing: 18,
            runSpacing: 8,
            children: [
              _Fact(
                label: strings('reorder.onHand'),
                value: '${row.inventoryPosition ?? row.onHand ?? '—'} ${row.unit ?? ''}'.trim(),
              ),
              // Cover is in days, and a product nobody could measure demand for has none:
              // a nought here would read as "out tomorrow", which is a different claim.
              _Fact(
                label: strings('reorder.coverDays'),
                value: row.assessable ? '${row.coverDays}' : '—',
              ),
              if (row.suggestedQuantity != null && row.suggestedQuantity != '0.000')
                _Fact(
                  label: strings('reorder.suggested'),
                  value: '${row.suggestedQuantity} ${row.unit ?? ''}'.trim(),
                ),
              if (row.estimatedCost != null)
                _Fact(
                  label: strings('reorder.estimatedCost'),
                  value: '${row.estimatedCost} ${row.costCurrency ?? ''}'.trim(),
                ),
            ],
          ),

          if (row.depletionDate != null) ...[
            const SizedBox(height: 8),
            Text(
              '${strings('reorder.depletes')}: '
              '${isolated(formats.date(row.depletionDate!))}',
              style: small,
            ),
          ],

          // Whether the cover above rests on a measured wait or on one somebody typed in.
          if (row.leadTime?.basisText(arabic) != null) ...[
            const SizedBox(height: 8),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                UprightIcon(
                  row.leadTime!.measured ? Icons.straighten_rounded : Icons.edit_note_rounded,
                  size: 15,
                  color: colors.subtle,
                ),
                const SizedBox(width: 6),
                Expanded(child: Text(row.leadTime!.basisText(arabic)!, style: small)),
              ],
            ),
          ],

          if (row.decision != null) ...[
            const SizedBox(height: 10),
            StatusChip(
              strings('reorder.decision.${row.decision}'),
              tone: PremierColors.of(context).brand,
            ),
          ],

          // The one action, and it orders nothing: it records what the owner chose, against
          // the exact quantity printed above.
          if (row.actionable && canDecide) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              children: [
                for (final status in ['approved', 'ordered', 'rejected'])
                  OutlinedButton(
                    onPressed: () => onDecide(row, status),
                    child: Text(strings('reorder.record.$status')),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: theme.textTheme.labelSmall?.copyWith(color: colors.muted)),
        const SizedBox(height: 2),
        Text(
          value,
          style: theme.textTheme.bodyMedium?.copyWith(
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
          textDirection: TextDirection.ltr,
        ),
      ],
    );
  }
}
