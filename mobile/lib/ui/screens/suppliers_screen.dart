/// Suppliers: the directory and one supplier in full.
///
/// A supplier here is a commercial partner, so a distributor kept in Odoo as a head office
/// plus two branch accounts is one entry. The id carried between these two screens is the
/// Odoo commercial partner id, not a local key, because the same supplier must be one record
/// whichever of the companies bought from it.
///
/// The headline figure is what has been *committed* — the value of confirmed purchase orders
/// — and the screen says so in as many words. Committed is not spent: the money leaves on a
/// posted bill and a payment, which are the two sections further down. Reading a commitment
/// as an expense is the single easiest way to misread a purchasing page, so the note is not
/// optional furniture.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/records.dart' hide Page;
import '../../models/ask_about.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../kit/signs.dart';
import '../widgets/company_chip.dart';
import '../widgets/metrics.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'purchase_orders_screen.dart';

class SuppliersScreen extends StatefulWidget {
  const SuppliersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SuppliersScreen> createState() => _SuppliersScreenState();
}

class _SuppliersScreenState extends State<SuppliersScreen> {
  final _list = GlobalKey<PagedListState<SupplierRow>>();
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
    final canSeePayables = widget.auth.user?.can('finance.view_payables') ?? false;

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('suppliers.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: PagedList<SupplierRow>(
        key: _list,
        emptyText: strings('suppliers.empty'),
        header: Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  hintText: strings('suppliers.searchPlaceholder'),
                  hintMaxLines: 2,
                  prefixIcon: const Icon(Signs.search),
                  isDense: true,
                ),
                onSubmitted: _onSearch,
              ),
              const SizedBox(height: 8),
              Text(
                strings('suppliers.scopeNote'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 4),
              Text(
                strings('suppliers.committedNote'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
          ),
        ),
        fetch: (page) => widget.auth.records.suppliers({
          'page': page,
          'per_page': 25,
          'sort': 'committed',
          'direction': 'desc',
          if (_term.isNotEmpty) 'search': _term,
          ...widget.filters.query,
        }),
        itemBuilder: (context, supplier) => Card(
          child: ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            title: Text(
              supplier.name,
              // A Latin company name inside an Arabic layout otherwise has its trailing
              // punctuation moved to the other end. The direction comes from the name itself.
              textDirection: directionOf(supplier.name),
              style: Theme.of(context).textTheme.titleMedium,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            subtitle: Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // A list of chips, not one: a supplier is a counterparty rather than a
                  // document, and the same supplier commonly sells to several of the owner's
                  // companies, so there is no single company this row belongs to. Capped at
                  // three with a count for the rest, because a supplier who deals with every
                  // company would otherwise push the card's own facts off the bottom.
                  if (companyChipsVisible(widget.filters.available, widget.filters.companyIds) &&
                      supplier.companyIds.isNotEmpty) ...[
                    Wrap(
                      spacing: 6,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        for (final id in supplier.companyIds.take(3))
                          CompanyChip(
                            companyId: id,
                            companies: widget.filters.available,
                            dense: true,
                            labelled: false,
                          ),
                        if (supplier.companyIds.length > 3)
                          Text(
                            '+${supplier.companyIds.length - 3}',
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(fontSize: TypeStep.zero),
                          ),
                      ],
                    ),
                    const SizedBox(height: 4),
                  ],
                  Text(
                    supplier.place(formats) ?? '—',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  FigureRow(
                    start: MetricText(supplier.committed, strong: true),
                    end: Text(
                      strings('suppliers.ordersCount', {'count': formats.count(supplier.orders)}),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: TypeStep.zero),
                    ),
                  ),
                  if (canSeePayables && supplier.openPayable.isAvailable) ...[
                    const SizedBox(height: 2),
                    FigureRow(
                      start: Text(
                        strings('suppliers.openPayable'),
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: TypeStep.zero),
                      ),
                      end: MetricText(supplier.openPayable),
                    ),
                  ],
                ],
              ),
            ),
            onTap: () => openPage(
              context,
              SupplierDetailScreen(
                auth: widget.auth,
                filters: widget.filters,
                id: supplier.id,
                title: supplier.name,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// One supplier: committed to date beside the period, then what is still open, then the
/// documents that make up the figures.
class SupplierDetailScreen extends StatelessWidget {
  const SupplierDetailScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.title,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The counterparty identity, `"<connectionId>:<odooId>"` — not a number. See
  /// `SupplierRow.id`.
  final String id;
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

    return OwnPage(
      auth: auth,
      page: 'supplier',
      child: Scaffold(
        appBar: HeadBar(
          title: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis),
          actions: [
            AskAboutButton(
              auth: auth,
              filters: filters,
              subject: AskSubject(kind: AskSubject.supplier, id: id, label: title),
              compact: true,
            ),
          ],
        ),
        body: AsyncView<Map<String, dynamic>>(
          load: () => auth.records.supplier(id, filters.query),
          builder: (context, data, state) {
            if (data.isEmpty) {
              return StateBlock(state: LoadState.empty, body: strings('suppliers.empty'));
            }

            final lifetime = (data['lifetime'] as Map?)?.cast<String, dynamic>() ?? const {};
            final window = (data['window'] as Map?)?.cast<String, dynamic>() ?? const {};
            final aging = (data['aging'] as Map?)?.cast<String, dynamic>();
            final open = (data['open_commitments'] as Map?)?.cast<String, dynamic>();
            final formats = Formats(Localizations.localeOf(context).languageCode);

            return ListView(
              padding: pageRoom(context),
              children: [
                _Facts(data: data, lifetime: lifetime, filters: filters),
                const SizedBox(height: 12),
                MetricGrid(
                  children: [
                    MetricTile(
                      label: strings('suppliers.lifetimeCommitted'),
                      metric: Metric.from(lifetime['committed']),
                      dense: true,
                    ),
                    MetricTile(
                      label: strings('suppliers.periodCommitted'),
                      metric: Metric.from(window['committed']),
                      dense: true,
                    ),
                    MetricTile(
                      label: strings('suppliers.periodBilled'),
                      metric: Metric.from(window['billed']),
                      dense: true,
                    ),
                    MetricTile(
                      label: strings('suppliers.periodPaid'),
                      metric: Metric.from(window['paid']),
                      dense: true,
                    ),
                    MetricTile(
                      label: strings('suppliers.openPayable'),
                      metric: Metric.from(data['open_payable']),
                      dense: true,
                    ),
                  ],
                ),
                if (open != null) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    title: strings('suppliers.openCommitments'),
                    subtitle: strings('suppliers.committedNote'),
                    child: Column(
                      children: [
                        _OpenLine(
                          label: strings('suppliers.awaitingReceipt'),
                          caption: strings('suppliers.ordersCount', {
                            'count': formats.count(open['orders_awaiting_receipt'] as int? ?? 0),
                          }),
                          metric: Metric.from(open['awaiting_receipt']),
                        ),
                        _OpenLine(
                          label: strings('suppliers.awaitingBill'),
                          caption: strings('suppliers.ordersCount', {
                            'count': formats.count(open['orders_awaiting_bill'] as int? ?? 0),
                          }),
                          metric: Metric.from(open['awaiting_bill']),
                        ),
                      ],
                    ),
                  ),
                ],
                if (aging != null) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    title: strings('suppliers.aging'),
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
                  title: strings('suppliers.recentOrders'),
                  rows: (data['recent_orders'] as List?) ?? const [],
                  leading: (row) => '${row['number'] ?? ''}',
                  trailingAmount: (row) => row['amount_total'],
                  currency: (row) => row['currency'] as String?,
                  caption: (row) => formats.date(row['date'] as String?),
                  onTap: (row) => row['id'] is int
                      ? () => openPage(
                          context,
                          PurchaseOrderDetailScreen(
                            auth: auth,
                            id: row['id'] as int,
                            title: '${row['number'] ?? ''}',
                            // Only so the header knows whether a company label earns its place.
                            filters: filters,
                          ),
                        )
                      : null,
                ),
                _Documents(
                  title: strings('suppliers.recentBills'),
                  rows: (data['recent_bills'] as List?) ?? const [],
                  leading: (row) => '${row['number'] ?? ''}',
                  trailingAmount: (row) => row['amount_total'],
                  currency: (row) => row['currency'] as String?,
                  caption: (row) => formats.date(row['invoice_date'] as String?),
                ),
                if (data['payables_unavailable_reason'] == null)
                  _Documents(
                    title: strings('suppliers.recentPayments'),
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
      ),
    );
  }
}

/// One open-commitment line: a figure, and how many orders are behind it.
class _OpenLine extends StatelessWidget {
  const _OpenLine({required this.label, required this.caption, required this.metric});

  final String label;
  final String caption;
  final Metric metric;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: Theme.of(context).textTheme.bodyMedium),
                Text(
                  caption,
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
            ),
          ),
          MetricText(metric),
        ],
      ),
    );
  }
}

class _Facts extends StatelessWidget {
  const _Facts({required this.data, required this.lifetime, required this.filters});

  final Map<String, dynamic> data;
  final Map<String, dynamic> lifetime;

  /// Only so the card can decide whether a company label earns its place — the rule in
  /// `company_chip.dart` needs the reader's grant and their current selection.
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);

    final chips = companyHeaderChips(filters, data);
    final contacts = data['contacts'] as int? ?? 0;
    final facts = <(String, String?)>[
      (strings('suppliers.email'), data['email'] as String?),
      (strings('suppliers.phone'), data['phone'] as String?),
      (strings('suppliers.vat'), data['vat'] as String?),
      // Only worth a line when there is more than the head contact: "1" tells a reader
      // nothing they did not already assume.
      (strings('suppliers.contacts'), contacts > 1 ? formats.count(contacts) : null),
      (strings('suppliers.firstOrder'), formats.date(lifetime['first_order_at'] as String?)),
      (strings('suppliers.lastOrder'), formats.date(lifetime['last_order_at'] as String?)),
      (strings('suppliers.lifetimeOrders'), formats.count(lifetime['orders'] as int? ?? 0)),
    ].where((fact) => fact.$2 != null && fact.$2!.isNotEmpty).toList();

    return SectionCard(
      // Not the name: the screen is already titled with it, and a card headed with the
      // same words twice tells the reader nothing the second time.
      title: strings('details.title'),
      subtitle: formats.facts([data['city'] as String?, data['country_name'] as String?]),
      child: Column(
        children: [
          /*
           * Note 6, at the top of the record. A supplier is a commercial identity rather than a
           * row, so it has as many companies as deal with it — a distributor that supplies two
           * of the owner's companies is one supplier with two chips, which is §25's "which of my
           * companies buy from this supplier" said as a glance rather than as a sentence.
           *
           * The company is NOT also listed in the facts above: this card's facts are the
           * supplier's own particulars — its email, its tax number, when it first sold to the
           * business — and `recordSourceRows` is not called here, so without these chips this
           * screen named no company at all.
           */
          if (chips.isNotEmpty) ...[
            // Aligned rather than given the whole `Column` a cross-axis alignment: the fact
            // rows below have laid out under the default for as long as this card has existed,
            // and nothing about a row of chips is worth re-laying them out for.
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Wrap(spacing: 6, runSpacing: 4, children: chips),
            ),
            const SizedBox(height: 10),
          ],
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

/// A list of documents under a heading. Each row carries its own currency code: the tiles
/// above are converted to one reporting currency and these are not, so a 1.3M dirham bill
/// sitting under a 640K dinar total has to say which is which.
class _Documents extends StatelessWidget {
  const _Documents({
    required this.title,
    required this.rows,
    required this.leading,
    required this.trailingAmount,
    required this.currency,
    required this.caption,
    this.onTap,
  });

  final String title;
  final List<dynamic> rows;
  final String Function(Map<String, dynamic> row) leading;
  final Object? Function(Map<String, dynamic> row) trailingAmount;
  final String? Function(Map<String, dynamic> row) currency;
  final String? Function(Map<String, dynamic> row) caption;
  final VoidCallback? Function(Map<String, dynamic> row)? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: SectionCard(
        title: title,
        child: rows.isEmpty
            ? Text(strings('suppliers.noDocuments'), style: Theme.of(context).textTheme.bodySmall)
            : Column(
                children: [
                  for (final raw in rows.whereType<Map>())
                    Builder(
                      builder: (context) {
                        final row = raw.cast<String, dynamic>();
                        final tap = onTap?.call(row);
                        final body = Padding(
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
                            ],
                          ),
                        );

                        return tap == null
                            ? body
                            : InkWell(
                                onTap: tap,
                                borderRadius: BorderRadius.circular(Corner.mark),
                                child: body,
                              );
                      },
                    ),
                ],
              ),
      ),
    );
  }
}
