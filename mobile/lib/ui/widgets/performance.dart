/// How a product sells — the same panels the web shows, in a column a thumb can reach.
///
/// One question is being asked: is this product earning? So revenue is set alone and large,
/// the three figures that qualify it sit under it behind a rule, and the margin figures
/// follow. Returns are a sentence, because for most products the sentence is "none" and
/// three tiles reading zero are three tiles wasted.
///
/// Labels come from the server's metric registry, so this file holds no second catalogue of
/// what a metric is called; adding one to the page is a server change.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../theme/app_theme.dart';
import 'figure_text.dart';
import 'metrics.dart';
import 'primitives.dart';
import 'states.dart';

/// A metric as the registry declares it: what it is called, and what kind of figure it is.
class MetricNote {
  const MetricNote({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.valueType,
    required this.higherIsBetter,
  });

  factory MetricNote.from(Map<String, dynamic> node) => MetricNote(
    id: '${node['id'] ?? ''}',
    label: '${node['label'] ?? node['id'] ?? ''}',
    labelAr: '${node['label_ar'] ?? node['label'] ?? ''}',
    valueType: '${node['value_type'] ?? 'count'}',
    higherIsBetter: node['higher_is_better'] != false,
  );

  final String id;
  final String label;
  final String labelAr;
  final String valueType;
  final bool higherIsBetter;

  String name(bool arabic) => arabic ? labelAr : label;

  bool get isMoney => valueType == 'money';

  bool get isPercent => valueType == 'percent' || valueType == 'ratio';
}

/// Everything the product endpoint says about how one product has sold.
class Performance {
  const Performance({
    required this.state,
    required this.reason,
    required this.period,
    required this.change,
    required this.notes,
    required this.comparison,
    required this.trend,
    required this.partialBuckets,
    required this.trendGrain,
    required this.customers,
    required this.customerTotal,
    required this.customersAvailable,
    required this.warehouses,
    required this.warehouseTotals,
    required this.warehousesAvailable,
    required this.stockNote,
    required this.stockNoteAr,
  });

  factory Performance.from(Object? node) {
    final map = node is Map ? node.cast<String, dynamic>() : const <String, dynamic>{};
    final comparison = (map['comparison'] as Map?)?.cast<String, dynamic>() ?? const {};
    final trend = (map['trend'] as Map?)?.cast<String, dynamic>() ?? const {};
    final customers = (map['customers'] as Map?)?.cast<String, dynamic>() ?? const {};
    final warehouses = (map['warehouses'] as Map?)?.cast<String, dynamic>() ?? const {};

    return Performance(
      state: '${map['state'] ?? 'unavailable'}',
      reason: map['reason'] as String?,
      period: (map['period'] as Map?)?.cast<String, dynamic>() ?? const {},
      change: (map['change'] as Map?)?.cast<String, dynamic>() ?? const {},
      notes: [
        for (final definition in (map['definitions'] as List?) ?? const [])
          if (definition is Map) MetricNote.from(definition.cast<String, dynamic>()),
      ],
      comparison: comparison,
      trend: [
        for (final point in (trend['points'] as List?) ?? const [])
          if (point is Map) point.cast<String, dynamic>(),
      ],
      partialBuckets: [
        for (final index in (trend['partial_buckets'] as List?) ?? const [])
          if (index is int) index,
      ],
      trendGrain: trend['grain'] as String?,
      customers: [
        for (final row in (customers['rows'] as List?) ?? const [])
          if (row is Map) row.cast<String, dynamic>(),
      ],
      customerTotal: customers['total'] is int ? customers['total'] as int : 0,
      customersAvailable: customers['available'] == true,
      warehouses: [
        for (final row in (warehouses['rows'] as List?) ?? const [])
          if (row is Map) row.cast<String, dynamic>(),
      ],
      warehouseTotals: (warehouses['totals'] as Map?)?.cast<String, dynamic>() ?? const {},
      warehousesAvailable: warehouses['available'] == true,
      stockNote: warehouses['note'] as String?,
      stockNoteAr: warehouses['note_ar'] as String?,
    );
  }

  final String state;
  final String? reason;
  final Map<String, dynamic> period;
  final Map<String, dynamic> change;
  final List<MetricNote> notes;
  final Map<String, dynamic> comparison;
  final List<Map<String, dynamic>> trend;
  final List<int> partialBuckets;
  final String? trendGrain;
  final List<Map<String, dynamic>> customers;
  final int customerTotal;
  final bool customersAvailable;
  final List<Map<String, dynamic>> warehouses;
  final Map<String, dynamic> warehouseTotals;
  final bool warehousesAvailable;
  final String? stockNote;
  final String? stockNoteAr;

  bool get isAvailable => state == 'ok';

  bool get isForbidden => reason == 'not_permitted';

  MetricNote? note(String id) {
    for (final candidate in notes) {
      if (candidate.id == id) return candidate;
    }
    return null;
  }

  Metric figure(String id) => Metric.from(period[id]);

  /// Thirty days set against twelve of the month before gives a percentage that means
  /// nothing, so one is only offered where the two periods are the same length.
  bool get comparable => comparison['comparable_length'] == true;

  /// A metric's movement, or null where there is none to state.
  ///
  /// Gated on either change channel, not on `percent`: this page shows margin and return rate
  /// among its figures, and a percentage metric's movement arrives as points — asking only about
  /// `percent` would have left those badges saying "not available" over a real movement.
  ({Metric percent, Metric points, String? direction, bool? favourable})? movement(String id) {
    if (!comparable) return null;
    final row = (change[id] as Map?)?.cast<String, dynamic>();
    if (row == null) return null;
    final percent = Metric.from(row['percent']);
    final points = Metric.from(row['points']);
    if (!percent.isAvailable && !points.isAvailable) return null;
    return (
      percent: percent,
      points: points,
      direction: row['direction'] as String?,
      favourable: row['favourable'] as bool?,
    );
  }

  /// The index the trend stops covering in full, where that is its last bucket.
  int? get partialFrom {
    final last = trend.length - 1;
    return partialBuckets.contains(last) ? last : null;
  }
}

/// The panels, in the order the question is asked.
List<Widget> productPerformance(
  BuildContext context,
  Performance performance,
  String? currency, {
  int? decimals,
}) {
  final strings = Strings.of(context);

  if (performance.isForbidden) {
    return [StateBlock(state: LoadState.forbidden, body: strings('products.performanceForbidden'))];
  }

  if (!performance.isAvailable) return const [];

  return [
    _Headline(performance: performance),
    const SizedBox(height: 14),
    _Earnings(performance: performance),
    if (performance.trend.length > 1) ...[
      const SizedBox(height: 14),
      _Trend(performance: performance, currency: currency, decimals: decimals),
    ],
    if (performance.customersAvailable && performance.customers.isNotEmpty) ...[
      const SizedBox(height: 14),
      _Buyers(performance: performance, currency: currency, decimals: decimals),
    ],
    if (performance.warehousesAvailable && performance.warehouses.isNotEmpty) ...[
      const SizedBox(height: 14),
      _Stock(performance: performance),
    ],
    const SizedBox(height: 14),
  ];
}

/// Revenue, alone, and the three facts that qualify it.
class _Headline extends StatelessWidget {
  const _Headline({required this.performance});

  final Performance performance;

  static const _qualifiers = ['qty_delivered', 'order_count', 'customer_count'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final arabic = Localizations.localeOf(context).languageCode == 'ar';
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final revenue = performance.figure('revenue');
    final movement = performance.movement('revenue');
    final note = performance.note('revenue');
    final facts = _qualifiers.where((id) => performance.note(id) != null).toList();

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            note?.name(arabic) ?? strings('products.performance'),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 4),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: MoneyText(
              revenue.decimal,
              currency: revenue.currency,
              decimals: revenue.displayDecimals ?? 3,
              style: theme.textTheme.headlineMedium?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
          const SizedBox(height: 6),
          if (movement != null)
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 7,
              runSpacing: 2,
              children: [
                ChangeBadge(
                  movement.percent,
                  points: movement.points,
                  direction: movement.direction,
                  favourable: movement.favourable,
                ),
                Text(
                  strings('products.against', {'period': _modeLabel(arabic) ?? ''}),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
                if (_dates(formats) case final String dates)
                  Text(
                    isolated(dates),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
              ],
            )
          else
            Text(
              strings('products.notComparable'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          if (facts.isNotEmpty) ...[
            const SizedBox(height: 12),
            const Divider(height: 1),
            const SizedBox(height: 12),
            _Facts(performance: performance, ids: facts),
          ],
        ],
      ),
    );
  }

  String? _modeLabel(bool arabic) {
    final label = (performance.comparison['mode_label'] as Map?)?.cast<String, dynamic>();
    if (label == null) return null;
    return '${(arabic ? label['ar'] : label['en']) ?? label['en'] ?? ''}';
  }

  String? _dates(Formats formats) {
    final range = (performance.comparison['range'] as Map?)?.cast<String, dynamic>();
    final start = range?['start'] as String?;
    final end = range?['end'] as String?;
    if (start == null || end == null) return null;
    return '${formats.date(start)} – ${formats.date(end)}';
  }
}

/// The qualifying figures — how much moved, how often, to how many — read across.
///
/// Laid out as a table rather than three columns side by side, because the labels come
/// from the server's registry and are not the same length: "Delivered quantity" wraps
/// where "Orders" does not, and in three independent columns that pushes each figure to
/// its own height. A row of figures a reader scans across has to sit on one line.
class _Facts extends StatelessWidget {
  const _Facts({required this.performance, required this.ids});

  final Performance performance;
  final List<String> ids;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final arabic = Localizations.localeOf(context).languageCode == 'ar';
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    Widget cell(Widget child, {double top = 0}) => Padding(
      padding: EdgeInsetsDirectional.only(top: top, end: 10),
      child: child,
    );

    List<Widget> row(Widget Function(String id) build, {double top = 0}) => [
      for (final id in ids) cell(build(id), top: top),
    ];

    /// Every unit the product sold in over the period. Odoo records one per order line,
    /// so where a product moved in more than one the units are named rather than a single
    /// one being assumed for the total.
    List<String> unitsOf(String id) => [
      for (final unit in (performance.figure(id).meta['units'] as List?) ?? const []) '$unit',
    ];

    /// Where several units of one category were added, the units they came from. The figure
    /// itself is already in the category's reference unit, converted with Odoo's own ratios.
    List<String> convertedFrom(String id) => [
      for (final unit in (performance.figure(id).meta['converted_from'] as List?) ?? const [])
        '$unit',
    ];

    final hasUnits = ids.any((id) => unitsOf(id).isNotEmpty);
    final hasMovement = ids.any((id) => performance.movement(id) != null);

    return Table(
      defaultColumnWidth: const FlexColumnWidth(),
      children: [
        TableRow(
          children: row(
            (id) => Text(
              performance.note(id)?.name(arabic) ?? id,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11.5),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ),
        TableRow(
          children: row(top: 3, (id) {
            final metric = performance.figure(id);
            return Text(
              metric.isAvailable ? formats.count(metric.count ?? 0) : strings('metric.unavailable'),
              style: theme.textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            );
          }),
        ),
        if (hasUnits)
          TableRow(
            children: row((id) {
              final units = unitsOf(id);
              if (units.isEmpty) return const SizedBox.shrink();
              final from = convertedFrom(id);
              return Text(
                units.length > 1
                    ? strings('products.mixedUnits', {'units': units.join('، ')})
                    : from.length > 1
                    ? strings('products.convertedUnits', {
                        'to': units.first,
                        'from': from.join('، '),
                      })
                    : units.first,
                style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11),
              );
            }),
          ),
        if (hasMovement)
          TableRow(
            children: row(top: 3, (id) {
              final movement = performance.movement(id);
              if (movement == null) return const SizedBox.shrink();
              return Align(
                alignment: AlignmentDirectional.centerStart,
                child: ChangeBadge(
                  movement.percent,
                  points: movement.points,
                  direction: movement.direction,
                  favourable: movement.favourable,
                  inverted: performance.note(id)?.higherIsBetter == false,
                  compact: true,
                ),
              );
            }),
          ),
      ],
    );
  }
}

/// What is left of the revenue once cost and discount are taken off it.
class _Earnings extends StatelessWidget {
  const _Earnings({required this.performance});

  final Performance performance;

  static const _ids = [
    'gross_profit',
    'margin_percent',
    'average_selling_price',
    'discount_amount',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final arabic = Localizations.localeOf(context).languageCode == 'ar';
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final shown = _ids
        .where((id) => performance.note(id) != null && performance.figure(id).isAvailable)
        .toList();

    if (shown.isEmpty) return const SizedBox.shrink();

    return SectionCard(
      title: strings('products.earns'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (var i = 0; i < shown.length; i += 2) ...[
            if (i > 0) const SizedBox(height: 14),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: _Earning(performance: performance, id: shown[i]),
                ),
                if (i + 1 < shown.length)
                  Expanded(
                    child: _Earning(performance: performance, id: shown[i + 1]),
                  )
                else
                  const Spacer(),
              ],
            ),
          ],
          if (_coverage(strings, formats) case final String line) ...[
            const SizedBox(height: 14),
            Text(
              line,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 12),
            ),
          ],
          if (_returns(strings, formats, arabic) case final String line) ...[
            const SizedBox(height: 4),
            Text(
              line,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 12),
            ),
          ],
        ],
      ),
    );
  }

  /// Profit is earned on the lines whose cost Odoo recorded at the time of sale. Where some
  /// carry none, the figure covers less than the period and must say so: a margin quoted
  /// over an unknown share of trade is worse than no margin at all.
  String? _coverage(Strings strings, Formats formats) {
    final meta = performance.figure('gross_profit').meta;
    final withCost = meta['lines_with_cost'];
    if (withCost is! int) return null;
    final without = meta['lines_without_cost'] is int ? meta['lines_without_cost'] as int : 0;
    if (without == 0) return strings('products.costAll');
    return strings('products.costSome', {
      'with': formats.count(withCost),
      'total': formats.count(withCost + without),
    });
  }

  String? _returns(Strings strings, Formats formats, bool arabic) {
    final quantity = performance.figure('returned_qty');
    final value = performance.figure('returned_value');
    final rate = performance.figure('return_rate');

    if (!quantity.isAvailable && !value.isAvailable) return null;

    final returned = quantity.count ?? 0;
    final amount = value.decimal;

    if (returned == 0 && (amount == null || amount.isZero)) return strings('products.noReturns');

    // Both figures go into an Arabic sentence, so each is isolated where it is built: a
    // bare one loses its currency code or its per-cent sign to the far end of the digits.
    return strings('products.returnedLine', {
      'qty': formats.count(returned),
      'value': figureRun(
        formats.money(amount, decimals: value.displayDecimals ?? 3),
        currency: value.currency,
      ),
      'rate': rate.isAvailable
          ? figureRun(formats.decimal(rate.decimal, places: 2), percent: true)
          : '—',
    });
  }
}

/// One of the four margin figures, with its own movement.
class _Earning extends StatelessWidget {
  const _Earning({required this.performance, required this.id});

  final Performance performance;
  final String id;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final arabic = Localizations.localeOf(context).languageCode == 'ar';

    final note = performance.note(id);
    final metric = performance.figure(id);
    final movement = performance.movement(id);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          note?.name(arabic) ?? id,
          style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11.5),
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
        const SizedBox(height: 3),
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: AlignmentDirectional.centerStart,
          child: note?.isPercent == true
              ? MoneyText(
                  metric.decimal,
                  decimals: 2,
                  percent: true,
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                )
              : MoneyText(
                  metric.decimal,
                  currency: metric.currency,
                  decimals: metric.displayDecimals ?? 3,
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
        ),
        if (movement != null) ...[
          const SizedBox(height: 3),
          ChangeBadge(
            movement.percent,
            points: movement.points,
            direction: movement.direction,
            favourable: movement.favourable,
            inverted: note?.higherIsBetter == false,
            compact: true,
          ),
        ],
      ],
    );
  }
}

/// Revenue by bucket, with whatever the period does not cover in full named in words.
class _Trend extends StatelessWidget {
  const _Trend({required this.performance, required this.currency, this.decimals});

  final Performance performance;
  final String? currency;

  /// How many decimals that currency has, as the server states it.
  final int? decimals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return SectionCard(
      title: strings('products.trend'),
      subtitle: currency,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TrendChart(
            points: [
              for (final point in performance.trend)
                {'bucket': point['bucket'], 'value': Metric.from(point['revenue']).raw},
            ],
            currency: currency,
            decimals: decimals,
            partialFrom: performance.partialFrom,
            grain: performance.trendGrain,
          ),
          if (_shortBuckets(formats) case final String buckets) ...[
            const SizedBox(height: 8),
            Text(
              strings('products.shortBuckets', {'buckets': buckets}),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 12),
            ),
          ],
        ],
      ),
    );
  }

  String? _shortBuckets(Formats formats) {
    if (performance.partialBuckets.isEmpty) return null;

    final names = <String>[
      for (final index in performance.partialBuckets)
        if (index >= 0 && index < performance.trend.length)
          formats.bucket('${performance.trend[index]['bucket']}', performance.trendGrain),
    ];

    return names.isEmpty ? null : formats.list(names);
  }
}

/// Who buys it, biggest first, with how many there were in all.
class _Buyers extends StatelessWidget {
  const _Buyers({required this.performance, required this.currency, this.decimals});

  final Performance performance;
  final String? currency;

  /// How many decimals that currency has, as the server states it.
  final int? decimals;

  /// How many went to this buyer, as a counted noun — Arabic names one, two, a few and
  /// many differently, so the whole phrase comes from the dictionary.
  String? _sold(Strings strings, Formats formats, Object? metric) {
    final quantity = Metric.from(metric);
    if (!quantity.isAvailable) return null;
    final count = quantity.count ?? 0;
    return strings.plural('products.unitsSold', count, {'n': formats.count(count)});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    final all = strings('products.ofCustomers', {
      'count': formats.count(performance.customerTotal),
    });

    return SectionCard(
      title: strings('products.buyers'),
      subtitle: currency == null
          ? all
          : strings('app.inCurrency', {'label': all, 'currency': currency}),
      child: BarList(
        rows: [
          for (final row in performance.customers)
            {
              'label': isolated('${(row['labels'] as Map?)?['customer'] ?? '—'}'),
              'value': Metric.from((row['metrics'] as Map?)?['revenue']).raw,
              'sold': _sold(strings, formats, (row['metrics'] as Map?)?['qty_delivered']),
            },
        ],
        currency: currency,
        decimals: moneyDecimals([decimals]),
        secondaryKey: 'sold',
      ),
    );
  }
}

/// Where the stock is now — a reading taken today, not a total over the period.
class _Stock extends StatelessWidget {
  const _Stock({required this.performance});

  final Performance performance;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final arabic = Localizations.localeOf(context).languageCode == 'ar';

    Widget row(String name, Object? free, Object? held, {bool total = false}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 7),
      child: Row(
        children: [
          Expanded(
            child: Text(
              isolated(name),
              style: theme.textTheme.bodyMedium?.copyWith(
                fontSize: 13.5,
                fontWeight: total ? FontWeight.w700 : FontWeight.w600,
              ),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
          Text(
            formats.count(Metric.from(free).count ?? 0),
            style: theme.textTheme.bodySmall?.copyWith(
              color: colors.muted,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
          SizedBox(
            width: 78,
            child: Text(
              formats.count(Metric.from(held).count ?? 0),
              textAlign: TextAlign.end,
              style: theme.textTheme.bodyMedium?.copyWith(
                fontSize: 13.5,
                fontWeight: FontWeight.w700,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
        ],
      ),
    );

    return SectionCard(
      title: strings('products.byWarehouse'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  strings('stock.warehouse'),
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11),
                ),
              ),
              Text(
                strings('stock.available'),
                style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11),
              ),
              SizedBox(
                width: 78,
                child: Text(
                  strings('products.onHand'),
                  textAlign: TextAlign.end,
                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, fontSize: 11),
                ),
              ),
            ],
          ),
          const Divider(height: 9),
          for (final warehouse in performance.warehouses) ...[
            row(
              '${(warehouse['labels'] as Map?)?['warehouse'] ?? '—'}',
              (warehouse['metrics'] as Map?)?['available_quantity'],
              (warehouse['metrics'] as Map?)?['stock_quantity'],
            ),
            const Divider(height: 1),
          ],
          if (performance.warehouseTotals.isNotEmpty)
            row(
              strings('stock.allWarehouses'),
              performance.warehouseTotals['available_quantity'],
              performance.warehouseTotals['stock_quantity'],
              total: true,
            ),
          if ((arabic ? performance.stockNoteAr : performance.stockNote) case final note?) ...[
            const SizedBox(height: 8),
            Text(
              note,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, fontSize: 11.5),
            ),
          ],
        ],
      ),
    );
  }
}
