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
///
/// The second view is the segmentation, which deliberately does NOT follow the page filter:
/// a segment describes the customer, and "who are my champions" should not change meaning
/// because somebody narrowed the screen to last week. It is a view of this screen rather
/// than a module of its own, because it answers a question about the same list.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/records.dart' hide Page;
import '../../models/segmentation.dart';
import '../../models/ask_about.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/company_chip.dart';
import '../widgets/customer/customer_products_panel.dart';
import '../widgets/metrics.dart';
import '../widgets/primitives.dart';
import '../widgets/standing.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'record_detail_screens.dart';

class CustomersScreen extends StatefulWidget {
  const CustomersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<CustomersScreen> createState() => _CustomersScreenState();
}

class _CustomersScreenState extends State<CustomersScreen> {
  final _list = GlobalKey<PagedListState<CustomerRow>>();
  final _segments = GlobalKey<AsyncViewState<Segmentation>>();
  final _search = TextEditingController();

  String _term = '';
  String _view = 'list';

  /// Which customers the list is about. Every customer the mirror holds by default — not
  /// only those who ordered in the selected period.
  static const _customerViews = [
    'all',
    'active',
    'with_orders',
    'with_invoices',
    'outstanding',
    'dormant',
    'suppliers',
  ];
  String _customerView = 'all';
  String? _chosen;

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

    return Scaffold(
      appBar: AppBar(
        title: ScreenTitle(strings('customers.title')),
        actions: [if (_view == 'list') FilterButton(filters: widget.filters)],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 10, 14, 0),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: _Toggle(
                options: [
                  (id: 'list', label: strings('segments.viewList')),
                  (id: 'segments', label: strings('segments.viewSegments')),
                ],
                selected: _view,
                onSelect: (value) => setState(() => _view = value),
              ),
            ),
          ),
          Expanded(child: _view == 'segments' ? _segmentsView(context) : _listView(context)),
        ],
      ),
    );
  }

  Widget _segmentsView(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return AsyncView<Segmentation>(
      key: _segments,
      load: () => widget.auth.records.customerSegments({
        if (widget.filters.query['company_id'] != null)
          'company_id': widget.filters.query['company_id'],
      }),
      builder: (context, segmentation, state) {
        if (!segmentation.isAvailable) {
          return StateBlock(state: LoadState.empty, body: strings('segments.notPermitted'));
        }

        if (segmentation.coverage.withOrders == 0) {
          return StateBlock(state: LoadState.empty, body: strings('segments.empty'));
        }

        final members = _chosen == null
            ? const <ScoredCustomer>[]
            : segmentation.inSegment(_chosen!);
        final chosenLabel = segmentation.segments
            .where((row) => row.id == _chosen)
            .map((row) => row.labelText(arabic))
            .firstOrNull;

        return ListView(
          padding: const EdgeInsets.fromLTRB(14, 12, 14, 28),
          children: [
            SectionCard(
              // Not "Segments" again: the chip above already says which view this is, and
              // a card headed with the same word tells the reader nothing twice.
              title: strings('segments.distribution'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SegmentBars(
                    segmentation: segmentation,
                    chosen: _chosen,
                    onChoose: (value) => setState(() => _chosen = value),
                  ),
                  SegmentRulesPanel(segmentation: segmentation),
                ],
              ),
            ),
            if (chosenLabel != null) ...[
              const SizedBox(height: 12),
              SectionCard(
                title: strings('segments.inSegment', {'segment': chosenLabel}),
                child: Column(
                  children: [
                    for (final member in members)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 6),
                        child: InkWell(
                          onTap: () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => CustomerDetailScreen(
                                auth: widget.auth,
                                filters: widget.filters,
                                id: member.id,
                                title: member.name ?? '',
                              ),
                            ),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                crossAxisAlignment: CrossAxisAlignment.baseline,
                                textBaseline: TextBaseline.alphabetic,
                                children: [
                                  Expanded(
                                    child: Text(
                                      isolated(member.name ?? '—'),
                                      style: Theme.of(context).textTheme.titleSmall,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                                  const SizedBox(width: 10),
                                  MoneyText(
                                    member.revenue,
                                    currency: member.currency,
                                    decimals: moneyDecimals([member.currencyDecimals]),
                                    style: Theme.of(context).textTheme.bodyMedium,
                                  ),
                                ],
                              ),
                              const SizedBox(height: 2),
                              // The two measurements behind the first two scores. The scores
                              // themselves are not repeated here: three bare digits need a
                              // legend, and the figures they came from do not.
                              Text(
                                formats.facts([
                                  member.daysSinceOrder == 0
                                      ? strings('segments.orderedToday')
                                      : strings.plural('segments.daysAgo', member.daysSinceOrder, {
                                          'count': formats.count(member.daysSinceOrder),
                                        }),
                                  strings.plural('customers.ordersCount', member.orders, {
                                    'count': formats.count(member.orders),
                                  }),
                                ]),
                                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                  color: PremierColors.of(context).muted,
                                  fontSize: 11,
                                ),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ] else
              Padding(
                padding: const EdgeInsets.only(top: 12),
                child: Text(
                  strings('segments.selectHint'),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
          ],
        );
      },
    );
  }

  Widget _listView(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final canSeeBalances = widget.auth.user?.can('finance.view_receivables') ?? false;

    return PagedList<CustomerRow>(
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
                hintMaxLines: 2,
                prefixIcon: const Icon(Icons.search_rounded),
                isDense: true,
              ),
              onSubmitted: _onSearch,
            ),
            const SizedBox(height: 8),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: _Toggle(
                options: [
                  for (final view in _customerViews)
                    (id: view, label: strings('customers.view.$view')),
                ],
                selected: _customerView,
                onSelect: (value) {
                  if (value == _customerView) return;
                  setState(() => _customerView = value);
                  _reload();
                },
              ),
            ),
            const SizedBox(height: 8),
            Text(
              strings('customers.viewNote.$_customerView'),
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
        'view': _customerView,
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
            textDirection: directionOf(customer.name),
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
                  customer.place(formats) ?? '—',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                const SizedBox(height: 4),
                FigureRow(
                  start: MetricText(customer.revenue, strong: true),
                  end: Text(
                    // "1 orders" is not English and "1 طلب" is not Arabic.
                    strings.plural('customers.ordersCount', customer.orders, {
                      'count': formats.count(customer.orders),
                    }),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                  ),
                ),
                if (canSeeBalances && customer.openBalance.isAvailable) ...[
                  const SizedBox(height: 2),
                  FigureRow(
                    start: Text(
                      strings('customers.openBalance'),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
                    ),
                    end: MetricText(customer.openBalance),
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
    );
  }
}

/// Two words and a choice, for a screen that answers two questions about the same list.
class _Toggle extends StatelessWidget {
  const _Toggle({required this.options, required this.selected, required this.onSelect});

  final List<({String id, String label})> options;
  final String selected;
  final void Function(String) onSelect;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 8,
    runSpacing: 6,
    children: [
      for (final option in options)
        ChoiceChip(
          label: Text(option.label),
          selected: option.id == selected,
          onSelected: (_) => onSelect(option.id),
        ),
    ],
  );
}

/// One customer: lifetime beside the period, then where they stand, then aging, then what
/// they last did. The segment and the settlement history both print their own working, so
/// neither is a verdict the reader has to take on faith.
///
/// Note ٣ added two things to this screen, and the first of them was already built.
///
/// **A row opens its document.** "بدي إذا ضغطت يظهرلي الفاتورة نفسها أو الطلب": the order and
/// invoice screens exist, with their lines, their units and their currencies, and the rows here
/// were simply inert — `_Documents` drew a number, a date and an amount and took no tap. So the
/// fix is a tap handler and not a screen, which is the same thing it turned out to be on the web.
/// Payments stay inert deliberately: the owner said so in the same breath — "المدفوعات لا مشكلة" —
/// and a payment is reached from the payments list, which is where a reader who wants one goes.
///
/// **A fourth view, of products.** [CustomerProductsPanel], below the documents.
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

  /// The counterparty identity, `"<connectionId>:<odooId>"` — not a number. See
  /// `CustomerRow.id`.
  final String id;
  final String title;

  static const _agingKeys = [
    'current',
    'overdue_1_30',
    'overdue_31_60',
    'overdue_61_90',
    'overdue_90_plus',
  ];

  /// Opens the document a row stands for, or nothing at all.
  ///
  /// Null — and so a row that does not look tappable and is not — where this reader does not hold
  /// the permission the destination itself is behind: `/orders/{id}` is served on `sales.view` and
  /// `/invoices/{id}` on `finance.view`, while this screen opens on `sales.view_customers`. A
  /// reader holding the customer permission and neither of the other two would otherwise tap a row
  /// and land on a refusal, which reads as a broken app rather than as a permission they were
  /// never given. The same rule, for the same reason, as the web's `rowTo` bindings.
  ///
  /// A row whose `id` is missing is not opened either. The server sends one on every row; a tap
  /// that pushed a screen for record 0 would ask for a document that is not this customer's.
  void Function(Map<String, dynamic> row)? _opener(BuildContext context, RecordKind kind) {
    final permission = kind == RecordKind.invoice ? 'finance.view' : 'sales.view';
    if (!(auth.user?.can(permission) ?? false)) return null;

    return (row) {
      final recordId = row['id'];
      if (recordId is! int) return;

      Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => kind == RecordKind.invoice
              ? RecordDetailScreen.invoice(
                  auth: auth,
                  id: recordId,
                  title: '${row['number'] ?? ''}',
                  filters: filters,
                )
              : RecordDetailScreen.order(
                  auth: auth,
                  id: recordId,
                  title: '${row['number'] ?? ''}',
                  filters: filters,
                ),
        ),
      );
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis),
        actions: [
          AskAboutButton(
            auth: auth,
            filters: filters,
            subject: AskSubject(kind: AskSubject.customer, id: id, label: title),
            compact: true,
          ),
        ],
      ),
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
              if (data['segment'] != null) ...[
                const SizedBox(height: 12),
                SegmentCard(body: (data['segment'] as Map).cast<String, dynamic>()),
              ],
              if (data['payment_behaviour'] != null) ...[
                const SizedBox(height: 12),
                PaymentCard(
                  body: (data['payment_behaviour'] as Map).cast<String, dynamic>(),
                  rangeNote: strings('payment.rangeNote'),
                ),
              ],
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
                                    strings('aging.$key'),
                                    style: Theme.of(context).textTheme.bodySmall,
                                  ),
                                ),
                                MetricText(Metric.from(aging[key])),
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
                filters: filters,
                onTap: _opener(context, RecordKind.order),
              ),
              _Documents(
                title: strings('customers.recentInvoices'),
                rows: (data['recent_invoices'] as List?) ?? const [],
                leading: (row) => '${row['number'] ?? ''}',
                // A credit note with the sign its kind gives it, and said in words beside it.
                //
                // Odoo reports a customer credit note's total as a positive magnitude, so an
                // unapplied credit sat in this card looking exactly like an invoice of the same
                // size — beside an open-balance tile on the same screen that had already netted
                // it off. The handset's own invoice register has read `is_credit_note` since it
                // shipped; this card was not brought along.
                trailingAmount: (row) => row['is_credit_note'] == true
                    ? _negated(row['amount_total'])
                    : row['amount_total'],
                currency: (row) => row['currency'] as String?,
                caption: (row) => row['is_credit_note'] == true
                    ? formats.facts([
                        strings('invoices.creditNote'),
                        formats.date(row['invoice_date'] as String?),
                      ])
                    : formats.date(row['invoice_date'] as String?),
                filters: filters,
                onTap: _opener(context, RecordKind.invoice),
              ),
              if (data['payments_unavailable_reason'] == null)
                _Documents(
                  title: strings('customers.recentPayments'),
                  rows: (data['recent_payments'] as List?) ?? const [],
                  leading: (row) => '${row['reference'] ?? ''}',
                  trailingAmount: (row) => row['amount'],
                  currency: (row) => row['currency'] as String?,
                  caption: (row) => formats.date(row['date'] as String?),
                  filters: filters,
                ),
              // Note ٣'s products, last: the three cards above are documents and this one is a
              // different kind of answer about the same customer.
              CustomerProductsPanel(auth: auth, filters: filters, customerId: id),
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
      // Not the name: the screen is already titled with it, and a card headed with the
      // same words twice tells the reader nothing the second time.
      title: strings('details.title'),
      subtitle: formats.facts([data['city'] as String?, data['country_name'] as String?]),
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
                  // Two to one: an email or a tax number needs the room, and a label
                  // never does. Each value reads in its own direction.
                  Expanded(
                    flex: 2,
                    child: Text(
                      breakable(value!),
                      textAlign: TextAlign.end,
                      textDirection: directionOf(value),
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

/// A document amount with the sign its kind gives it, as a string and never as a double.
///
/// These arrive at the column's stored scale of six, so the sign goes on the text: parsing to a
/// double to negate it would change the figure in its last places on the way.
Object? _negated(Object? amount) {
  if (amount == null) return null;

  final text = amount.toString().trim();

  if (text.isEmpty || text.startsWith('-')) return amount;

  // A nought with a minus in front of it is not an improvement.
  return RegExp(r'^0*([.,]0*)?$').hasMatch(text) ? amount : '-$text';
}

class _Documents extends StatelessWidget {
  const _Documents({
    required this.title,
    required this.rows,
    required this.leading,
    required this.trailingAmount,
    required this.currency,
    required this.caption,
    required this.filters,
    this.onTap,
  });

  final String title;
  final List<dynamic> rows;
  final String Function(Map<String, dynamic> row) leading;
  final Object? Function(Map<String, dynamic> row) trailingAmount;
  final String? Function(Map<String, dynamic> row) currency;
  final String? Function(Map<String, dynamic> row) caption;

  /// The reader's grant, for note 6's company label. Every one of these rows carries the company
  /// that issued it, and a customer's documents genuinely span several: an identity belongs to as
  /// many of the owner's companies as deal with it, which is why its own source block names a list
  /// of them. `companyRowChip` decides whether the label is worth the line.
  final FiltersController filters;

  /// What a tap opens, or null where nothing should. Note ٣'s first request, and the reason a row
  /// shows an arrow at all — a row that cannot be opened must not look as though it can.
  final void Function(Map<String, dynamic> row)? onTap;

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
                        final open = onTap;
                        // Note 6's label, or nothing — and nothing means no gap either, which is
                        // why the leading space is inside this list rather than before it.
                        final chip = companyRowChip(filters, row['company_id'] as int?);
                        final body = Padding(
                          padding: const EdgeInsets.symmetric(vertical: 6),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        Flexible(
                                          child: Text(
                                            leading(row),
                                            style: Theme.of(context).textTheme.bodyMedium,
                                            maxLines: 2,
                                            overflow: TextOverflow.ellipsis,
                                          ),
                                        ),
                                        // Which of the owner's companies issued this document.
                                        // Beside the number rather than under it: the caption
                                        // line below is the date, and a chip there would read as
                                        // part of it.
                                        if (chip.isNotEmpty) ...[const SizedBox(width: 6), ...chip],
                                      ],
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
                                decimals: moneyDecimals([row['currency_decimals']]),
                                style: Theme.of(context).textTheme.bodyMedium,
                              ),
                              // The affordance, drawn only where there is somewhere to go. A row
                              // that cannot be opened carries no chevron and takes no tap, so the
                              // screen never promises a document it would refuse.
                              if (open != null) ...[
                                const SizedBox(width: 2),
                                // A plain `Icon`, as `notifications_screen.dart` draws the same
                                // affordance under the same rule: a chevron is about the reader's
                                // own direction of travel, so it is one of the glyphs that should
                                // be mirrored in an Arabic layout rather than held upright.
                                Icon(
                                  Icons.chevron_right_rounded,
                                  size: 18,
                                  color: PremierColors.of(context).subtle,
                                ),
                              ],
                            ],
                          ),
                        );

                        if (open == null) return body;

                        return InkWell(onTap: () => open(row), child: body);
                      },
                    ),
                ],
              ),
      ),
    );
  }
}
