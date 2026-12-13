/// Customers: the directory and one customer in full.
///
/// A customer here is a commercial partner, so a hospital kept in Odoo as a purchasing
/// office plus three delivery addresses is one entry, named after the office. The id carried
/// between these two screens is the Odoo commercial partner id, not a local key, because the
/// same customer must be one record whichever of the companies it traded with.
///
/// Revenue and the open balance arrive as metrics, not numbers. A customer who buys in
/// dirhams from one company and dinars from another has no total on a day with no rate on
/// file, and the row says so rather than showing a figure that is not true.
library;

import 'package:intl/intl.dart' show Bidi;
import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/records.dart' hide Page;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';

class CustomersScreen extends StatefulWidget {
  const CustomersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends State<CustomersScreen> {
  final _list = GlobalKey<PagedListState<CustomerRow>>();
  final _search = TextEditingController();

  String _term = '';

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    _search.dispose();
    super.dispose();
  }

  void _reload() => _list.currentState?.refresh();

  void _onSearch(String value) {
    final term = value.trim();
    if (term == _term) return;
    setState(() => _term = term);
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final canSeeBalances = widget.auth.user?.can('finance.view_receivables') ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('customers.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: PagedList<CustomerRow>(
        key: _list,
        emptyText: strings('customers.empty'),
        header: Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  hintText: strings('customers.searchPlaceholder'),
                  prefixIcon: const Icon(Icons.search_rounded),
                  isDense: true,
                ),
                onSubmitted: _onSearch,
              ),
              const SizedBox(height: 8),
              Text(
                strings('customers.scopeNote'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
          ),
        ),
        fetch: (page) => widget.auth.records.customers({
          'page': page,
          'per_page': 25,
          'sort': 'revenue',
          'direction': 'desc',
          if (_term.isNotEmpty) 'search': _term,
          ...widget.filters.query,
        }),
        itemBuilder: (context, customer) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            title: Text(
              customer.name,
              // A Latin company name inside an Arabic layout otherwise has its trailing
              // punctuation moved to the other end: "AlNahda Trading Co." reads as
              // ".AlNahda Trading Co". The direction is taken from the name itself.
              textDirection: Bidi.detectRtlDirectionality(customer.name)
                  ? TextDirection.rtl
                  : TextDirection.ltr,
              style: Theme.of(context).textTheme.titleMedium,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    customer.place ?? '—',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      _MetricText(
                        customer.revenue,
                        strong: true,
                        fallback: strings('metric.unavailable'),
                      ),
                      const Spacer(),
                      Text(
                        strings('customers.ordersCount', {'count': formats.count(customer.orders)}),
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                      ),
                    ],
                  ),
                  if (canSeeBalances && customer.openBalance.isAvailable) ...[
                    const SizedBox(height: 2),
                    Row(
                      children: [
                        Text(
                          '${strings('customers.openBalance')} ',
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                        ),
                        _MetricText(customer.openBalance, fallback: strings('metric.unavailable')),
                      ],
                    ),
                  ],
                ],
              ),
            ),
            onTap: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => CustomerDetailScreen(
                  auth: widget.auth,
                  filters: widget.filters,
                  id: customer.id,
                  title: customer.name,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// One customer: lifetime beside the period, then aging, then what they last did.
class CustomerDetailScreen extends StatelessWidget {
  const CustomerDetailScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.title,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final String title;

  static const _agingKeys = [
    'current',
    'overdue_1_30',
    'overdue_31_60',
    'overdue_61_90',
    'overdue_90_plus',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis)),
      body: AsyncView<Map<String, dynamic>>(
        load: () => auth.records.customer(id, filters.query),
        builder: (context, data, state) {
          if (data.isEmpty) {
            return StateBlock(state: LoadState.empty, body: strings('customers.empty'));
          }

          final lifetime = (data['lifetime'] as Map?)?.cast<String, dynamic>() ?? const {};
          final window = (data['window'] as Map?)?.cast<String, dynamic>() ?? const {};
          final aging = (data['aging'] as Map?)?.cast<String, dynamic>();
          final formats = Formats(Localizations.localeOf(context).languageCode);

          return ListView(
            padding: const EdgeInsets.fromLTRB(14, 14, 14, 28),
            children: [
              _Facts(data: data, lifetime: lifetime),
              const SizedBox(height: 12),
              MetricGrid(
                children: [
                  MetricTile(
                    label: strings('customers.lifetimeRevenue'),
                    metric: Metric.from(lifetime['revenue']),
                    dense: true,
                  ),
                  MetricTile(
                    label: strings('customers.periodRevenue'),
                    metric: Metric.from(window['revenue']),
                    dense: true,
                  ),
                  MetricTile(
                    label: strings('customers.periodInvoiced'),
                    metric: Metric.from(window['invoiced']),
                    dense: true,
                  ),
                  MetricTile(
                    label: strings('customers.periodCollected'),
                    metric: Metric.from(window['collected']),
                    dense: true,
                  ),
                  MetricTile(
                    label: strings('customers.openBalance'),
                    metric: Metric.from(data['open_balance']),
                    dense: true,
                  ),
                ],
              ),
              if (aging != null) ...[
                const SizedBox(height: 12),
                SectionCard(
                  title: strings('customers.aging'),
                  child: Column(
                    children: [
                      for (final key in _agingKeys)
                        if (aging[key] != null)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 5),
                            child: Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    strings('customers.aging.$key'),
                                    style: Theme.of(context).textTheme.bodySmall,
                                  ),
                                ),
                                _MetricText(
                                  Metric.from(aging[key]),
                                  fallback: strings('metric.unavailable'),
                                ),
                              ],
                            ),
                          ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 12),
              _Documents(
                title: strings('customers.recentOrders'),
                rows: (data['recent_orders'] as List?) ?? const [],
                leading: (row) => '${row['number'] ?? ''}',
                trailingAmount: (row) => row['amount_total'],
                currency: (row) => row['currency'] as String?,
                caption: (row) => formats.date(row['date'] as String?),
              ),
              _Documents(
                title: strings('customers.recentInvoices'),
                rows: (data['recent_invoices'] as List?) ?? const [],
                leading: (row) => '${row['number'] ?? ''}',
                trailingAmount: (row) => row['amount_total'],
                currency: (row) => row['currency'] as String?,
                caption: (row) => formats.date(row['invoice_date'] as String?),
              ),
              if (data['payments_unavailable_reason'] == null)
                _Documents(
                  title: strings('customers.recentPayments'),
                  rows: (data['recent_payments'] as List?) ?? const [],
                  leading: (row) => '${row['reference'] ?? ''}',
                  trailingAmount: (row) => row['amount'],
                  currency: (row) => row['currency'] as String?,
                  caption: (row) => formats.date(row['date'] as String?),
                ),
            ],
          );
        },
      ),
    );
  }
}

class _Facts extends StatelessWidget {
  const _Facts({required this.data, required this.lifetime});

  final Map<String, dynamic> data;
  final Map<String, dynamic> lifetime;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);

    final facts = <(String, String?)>[
      (strings('customers.email'), data['email'] as String?),
      (strings('customers.phone'), data['phone'] as String?),
      (strings('customers.vat'), data['vat'] as String?),
      (strings('customers.firstOrder'), formats.date(lifetime['first_order_at'] as String?)),
      (strings('customers.lastOrder'), formats.date(lifetime['last_order_at'] as String?)),
      (strings('customers.lifetimeOrders'), formats.count(lifetime['orders'] as int? ?? 0)),
    ].where((fact) => fact.$2 != null && fact.$2!.isNotEmpty).toList();

    return SectionCard(
      title: '${data['name'] ?? ''}',
      subtitle: [
        data['city'],
        data['country_name'],
      ].whereType<String>().where((p) => p.isNotEmpty).join(' · '),
      child: Column(
        children: [
          for (final (label, value) in facts)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Text(
                      label,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      value!,
                      textAlign: TextAlign.end,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _Documents extends StatelessWidget {
  const _Documents({
    required this.title,
    required this.rows,
    required this.leading,
    required this.trailingAmount,
    required this.currency,
    required this.caption,
  });

  final String title;
  final List<dynamic> rows;
  final String Function(Map<String, dynamic> row) leading;
  final Object? Function(Map<String, dynamic> row) trailingAmount;
  final String? Function(Map<String, dynamic> row) currency;
  final String? Function(Map<String, dynamic> row) caption;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: SectionCard(
        title: title,
        child: rows.isEmpty
            ? Text(strings('customers.noDocuments'), style: Theme.of(context).textTheme.bodySmall)
            : Column(
                children: [
                  for (final raw in rows.whereType<Map>())
                    Builder(
                      builder: (context) {
                        final row = raw.cast<String, dynamic>();
                        return Padding(
                          padding: const EdgeInsets.symmetric(vertical: 6),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      leading(row),
                                      style: Theme.of(context).textTheme.bodyMedium,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                    Text(
                                      caption(row) ?? '',
                                      style: Theme.of(context).textTheme.bodySmall,
                                    ),
                                  ],
                                ),
                              ),
                              MoneyText(
                                trailingAmount(row),
                                currency: currency(row),
                                decimals: 3,
                                style: Theme.of(context).textTheme.bodyMedium,
                              ),
                            ],
                          ),
                        );
                      },
                    ),
                ],
              ),
      ),
    );
  }
}

/// A metric printed as money, or as the reason there is no money to print.
class _MetricText extends StatelessWidget {
  const _MetricText(this.metric, {required this.fallback, this.strong = false});

  final Metric metric;
  final String fallback;
  final bool strong;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final style = Theme.of(context).textTheme.bodyMedium
        ?.copyWith(fontSize: 14, fontWeight: strong ? FontWeight.w700 : FontWeight.w500);

    if (!metric.isAvailable) {
      return Text(fallback, style: style?.copyWith(color: colors.muted, fontSize: 12));
    }

    return MoneyText(
      metric.raw,
      currency: metric.currency,
      decimals: metric.decimals ?? 3,
      style: style,
    );
  }
}
