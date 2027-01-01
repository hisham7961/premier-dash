/// Reorder — إعادة الطلب. V3 §36 on the handset.
///
/// A watch list, never an order. Nothing on this screen writes to Odoo and nothing here
/// creates a purchase order; what it offers records what somebody decided, in Premier, against
/// the exact quantity they were looking at when they decided it (`BuyingDecision`), and asks a
/// second person where the business wants two.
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

import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/planning.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'planning_decisions.dart';

/// The risk bands, worst first: the order an owner reads them in.
const _risks = ['all', 'out_of_stock', 'critical', 'at_risk', 'adequate', 'not_assessable'];

class ReorderScreen extends StatefulWidget {
  const ReorderScreen({super.key, required this.auth, required this.filters, this.product});

  final AuthController auth;
  final FiltersController filters;

  /// The one product somebody came for, from a request about it. It need not be on the watch list.
  final int? product;

  @override
  State<ReorderScreen> createState() => _ReorderScreenState();
}

class _ReorderScreenState extends State<ReorderScreen> {
  String _risk = 'all';
  late int? _only = widget.product;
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('reorder.title')),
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
          skeleton: const PageShape(),
          also: () => (_risk, _only),
          load: () => widget.auth.planning.reorder(
            widget.filters.analyticsQuery,
            risk: _risk == 'all' ? null : _risk,
            product: _only,
          ),
          builder: (context, list, state) => _Body(
            list: list,
            risk: _risk,
            filters: widget.filters,
            planning: widget.auth.planning,
            onRisk: (value) {
              setState(() => _risk = value);
              _view.currentState?.refresh();
            },
            onShowAll: _only == null
                ? null
                : () {
                    setState(() => _only = null);
                    _view.currentState?.refresh();
                  },
            // The row comes back carrying what was recorded, so nobody is looking at a button that
            // claims something the server did not store.
            onChanged: () async => _view.currentState?.refresh(),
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
    required this.planning,
    required this.onRisk,
    required this.onShowAll,
    required this.onChanged,
  });

  final ReorderList list;
  final String risk;

  /// The reader's grant and selection, for the company label on each card.
  final FiltersController filters;

  final PlanningRepository planning;
  final void Function(String) onRisk;

  /// Leaves the one product somebody came for. Null while the whole list is shown.
  final VoidCallback? onShowAll;
  final Future<void> Function() onChanged;

  static const _urgent = {'out_of_stock', 'critical', 'at_risk'};

  Widget _decision(ReorderRow row) => BuyingDecision(
    row,
    planning: planning,
    mayDecide: list.canDecide,
    takesTwo: list.needsSomebodyElse,
    onChanged: onChanged,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    // The first that runs out leads by its name; the server has them in that order.
    final first = list.rows.where((row) => _urgent.contains(row.risk)).firstOrNull;
    final rest = [
      for (final row in list.rows)
        if (row != first) row,
    ];

    final most = [
      for (final row in list.rows)
        if (row.assessable) row.coverDays,
    ].fold(0, (most, one) => one > most ? one : most);

    Widget lead(Cuts? grip) =>
        _Lead(list: list, risk: risk, onRisk: onRisk, onShowAll: onShowAll, grip: grip);
    Widget next(Cuts? grip) => _First(
      row: first!,
      filters: filters,
      mayDecide: list.canDecide && (first.actionable || first.waiting != null),
      decision: _decision(first),
      grip: grip,
    );

    return PageBody(
      cautions: [
        Caution(
          title: strings('reorder.limitationsTitle'),
          news: News.calm,
          sign: Signs.info,
          points: [strings('reorder.watchListNote'), strings('reorder.neverOrders')],
        ),
        // A product nothing could be said about is counted rather than dropped: a list that leaves out what cannot be
        // measured reads as a clean bill of health.
        if (list.notAssessable > 0)
          Caution(title: strings.plural('reorder.unassessed', list.notAssessable)),
      ],
      pieces: [
        Sides([
          if (first != null && Gripping.isFor(context))
            Gripping(above: lead, below: next)
          else if (first != null)
            // One piece, so that what the list does not do comes after what is decided and not before it.
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [lead(null), next(null)],
            )
          else
            lead(null),
          if (rest.isNotEmpty)
            Aside(
              RowPanel(
                children: [
                  for (final row in rest)
                    _Row(
                      key: ValueKey((row.companyId, row.productId)),
                      row: row,
                      filters: filters,
                      isOpen: onShowAll != null,
                      most: most,
                      decision: _decision(row),
                    ),
                ],
              ),
            ),
          Aside(
            Tile(
              padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.one),
              child: FoldRow(
                name: strings('stock.whatTheseMean'),
                within: (context) {
                  final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      if (list.positionText(arabic) case final String said)
                        Text(said, style: quiet),
                      if (list.budgetsText(arabic) case final String said) Text(said, style: quiet),
                      // The three quantities one could take for each other.
                      const MetricHintGroup(
                        metrics: ['stock_quantity', 'reserved_quantity', 'available_quantity'],
                      ),
                    ],
                  );
                },
              ),
            ),
          ),
        ]),
      ],
    );
  }
}

/// Enough on the shelf is the usual case and says so in words alone. The screen exists for the other three.
News _newsOf(String risk) => switch (risk) {
  'out_of_stock' || 'critical' => News.critical,
  'at_risk' => News.watch,
  _ => News.calm,
};

HueStep _hueOf(Spectrum hues, String risk) => switch (risk) {
  'out_of_stock' || 'critical' => hues.coral,
  'at_risk' => hues.amber,
  'adequate' => hues.teal,
  _ => hues.mute,
};

/// How many are worth an order now, out of what was looked at, and the bands that narrow the list.
class _Lead extends StatelessWidget {
  const _Lead({
    required this.list,
    required this.risk,
    required this.onRisk,
    required this.onShowAll,
    required this.grip,
  });

  final ReorderList list;
  final String risk;
  final void Function(String) onRisk;
  final VoidCallback? onShowAll;
  final Cuts? grip;

  /// A dot for each product that was looked at, in the hue of its band.
  Widget _dots(Strings strings, Formats formats, List<(String, int)> counted) => CountDots(
    [
      for (final (band, count) in counted)
        (strings('reorder.risk.$band'), count, (hues) => _hueOf(hues, band)),
    ],
    says: formats.facts([
      for (final (band, count) in counted) '${strings('reorder.risk.$band')} $count',
    ]),
    unsure: {
      for (final (at, (band, _)) in counted.indexed)
        if (band == 'not_assessable') at,
    },
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final counted = [
      for (final band in _risks.skip(1))
        if ((list.byRisk[band] ?? 0) > 0) (band, list.byRisk[band]!),
    ];
    final isEmpty = list.rows.isEmpty;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (isEmpty)
                _LeadSentence(strings('reorder.emptyTitle'), about: strings('reorder.emptyBody'))
              else ...[
                Text(strings('reorder.worthOrdering'), style: context.type.titleSmall),
                Row(
                  spacing: Space.four,
                  children: [
                    Text(formats.count(list.actionable), style: FigureSize.hero.style(context)),
                    Expanded(child: _dots(strings, formats, counted)),
                  ],
                ),
              ],
              if (isEmpty && counted.isNotEmpty) ...[
                const SizedBox(height: Space.three),
                _dots(strings, formats, counted),
              ],
              const SizedBox(height: Space.three),
              if (onShowAll case final leave?) ...[
                Text(strings('reorder.onlyThis'), style: context.type.bodyMedium),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink(strings('reorder.showAll'), onPressed: leave),
                ),
              ] else if (counted.isNotEmpty || risk != 'all') ...[
                // Worst first, on one line: what is out of sight at its end is what has enough. Its colours are the
                // key of the dots.
                ScopeLine([
                  for (final band in _risks)
                    Choice(
                      band == 'all'
                          ? strings('reorder.risk.all')
                          : '${strings('reorder.risk.$band')} ${list.byRisk[band] ?? 0}',
                      hue: band == 'all' ? null : (hues) => _hueOf(hues, band),
                      isOn: band == risk,
                      onChange: (_) => onRisk(band),
                    ),
                ]),
                const SizedBox(height: Space.two),
              ],
              AboveGrip(
                grip,
                child: Wrap(
                  spacing: Space.three,
                  children: [
                    Text(strings('reorder.asked', {'n': list.productsAsked}), style: quiet),
                    Text(strings('reorder.found', {'n': list.recommendations}), style: quiet),
                    // It leads over a list; over one without a row it would be said nowhere.
                    if (isEmpty && list.actionable > 0)
                      Text(strings('reorder.actionable', {'n': list.actionable}), style: quiet),
                    if (list.horizon > 0)
                      Text(strings.plural('reorder.horizon', list.horizon), style: quiet),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

/// What the page says where it has no figure to lead with.
class _LeadSentence extends StatelessWidget {
  const _LeadSentence(this.words, {required this.about});

  final String words;
  final String about;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Text(words, style: context.type.headlineSmall),
      Text(about, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
    ],
  );
}

/// The first that runs out: how much of it to order and by when it is gone, with the decision under the thumb.
class _First extends StatelessWidget {
  const _First({
    required this.row,
    required this.filters,
    required this.mayDecide,
    required this.decision,
    required this.grip,
  });

  final ReorderRow row;
  final FiltersController filters;
  final bool mayDecide;
  final Widget decision;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final suggested = switch (row.suggestedQuantity) {
      null || '0.000' => null,
      final some => some,
    };

    return Tile(
      // Lime is for a step this reader can take; whoever only reads sees the goods.
      rank: mayDecide ? Rank.signal : Rank.usual,
      block: mayDecide ? null : (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: NewsMark(strings('reorder.risk.${row.risk}'), sign: Signs.warning),
              ),
            ),
            const SizedBox(height: Space.two),
            Text(
              row.product,
              textDirection: directionOf(row.product),
              textAlign: readersEdge(context),
              style: context.type.titleMedium,
            ),
            if (companyRowChip(filters, row.companyId) case final chip when chip.isNotEmpty)
              Row(children: chip),
            const SizedBox(height: Space.two),
            if (suggested != null) ...[
              Text(strings('reorder.suggested'), style: context.type.bodySmall),
              Text(quantityOf(suggested, row.unit), style: FigureSize.high.style(context)),
            ],
            if (row.depletionDate case final String day)
              EntryRow(
                name: strings('reorder.depletes'),
                figureText: isolated(formats.dayInList(day)),
              ),
            // The answer stands in the first window, what it rests on under it.
            decision,
            _Facts(row: row),
          ],
        ),
      ),
    );
  }
}

/// What the suggestion rests on.
class _Facts extends StatelessWidget {
  const _Facts({required this.row, this.isWhole = false});

  final ReorderRow row;

  /// The quantity to order is said here too: nothing over it does.
  final bool isWhole;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Cover is in days, and what nobody could measure demand for has none: a nought would read as "out tomorrow".
        if (!isWhole)
          EntryRow(
            name: strings('reorder.coverDays'),
            figureText: row.assessable ? '${row.coverDays}' : '—',
          ),
        if (isWhole)
          if (row.suggestedQuantity case final String some when some != '0.000')
            EntryRow(name: strings('reorder.suggested'), figureText: quantityOf(some, row.unit)),
        EntryRow(
          name: strings('reorder.onHand'),
          figureText: switch (row.inventoryPosition ?? row.onHand) {
            null => '—',
            final there => quantityOf(there, row.unit),
          },
        ),
        if (row.estimatedCost case final cost?)
          EntryRow(
            name: strings('reorder.estimatedCost'),
            figureText: '\u2066$cost ${row.costCurrency ?? ''}\u2069'.trim(),
          ),
        // Whether the days rest on a wait that was measured or on one somebody typed in.
        if (row.leadTime?.basisText(strings.isArabic) case final String basis)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.one,
            children: [
              UprightIcon(
                row.leadTime!.measured ? Signs.ruler : Signs.pencil,
                size: 15,
                color: context.shades.text2,
              ),
              Expanded(child: Text(basis, style: context.type.bodySmall)),
            ],
          ),
      ],
    );
  }
}

/// Another product: how many days it lasts, beside the one that lasts longest, and the rest of what is known under it.
class _Row extends StatelessWidget {
  const _Row({
    super.key,
    required this.row,
    required this.filters,
    required this.decision,
    required this.isOpen,
    required this.most,
  });

  final ReorderRow row;
  final FiltersController filters;
  final bool isOpen;

  /// The longest cover in the list.
  final int most;

  /// What is decided about buying it. Empty where nothing is and nothing can be.
  final Widget decision;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final news = _newsOf(row.risk);
    final word = strings('reorder.risk.${row.risk}');

    return FoldRow(
      name: row.product,
      state: news == News.calm ? null : NewsMark(word, news: news),
      about: formats.facts([
        if (news == News.calm) word,
        if (row.depletionDate case final String day)
          '${strings('reorder.depletes')} ${formats.dayInList(day)}',
      ]),
      figureText: row.assessable ? '${row.coverDays}' : '—',
      under: strings('reorder.coverDays'),
      isOpen: isOpen,
      beneath: switch (row.assessable) {
        true when most > 0 => InHue(
          (hues) => _hueOf(hues, row.risk),
          child: Bullet(value: row.coverDays.toDouble(), of: most.toDouble(), high: 8),
        ),
        _ => null,
      },
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (companyRowChip(filters, row.companyId) case final chip when chip.isNotEmpty)
            Row(children: chip),
          _Facts(row: row, isWhole: true),
          decision,
        ],
      ),
    );
  }
}
