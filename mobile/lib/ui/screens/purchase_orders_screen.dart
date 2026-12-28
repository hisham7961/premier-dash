/// Purchase orders: the list and one order in full.
///
/// Every figure here is in the order's own currency, exactly as Odoo recorded it, and the
/// list does not total a column — adding dirhams to dinars down a page is how a purchasing
/// report starts lying. Converted totals live on the supplier and analytics screens, where
/// a rate is applied on purpose and the result can say it is unavailable.
///
/// The list shows confirmed and locked orders by default, which is what the API serves when
/// no state is asked for: a draft is a thought, not a commitment. The one filter on the
/// screen is the operationally useful one — orders that have not arrived yet.
///
/// Unit prices are a separate permission from seeing the order at all. When a role does not
/// hold it the server omits the price fields and says why; the screen prints the reason once
/// rather than a column of dashes.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart' hide Page;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/figure.dart' show Digits;
import '../kit/mark.dart';
import '../kit/page/register.dart' show FindPick;
import '../kit/rows.dart' show EntryRow;
import '../kit/said.dart' show Caution;
import '../kit/segments.dart' show Choice;
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/passage.dart';
import '../kit/signs.dart';
import '../widgets/company_chip.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'list_screens.dart';
import 'record_news.dart';
import 'record_detail_screens.dart';

/// Odoo's own order states, coloured the way the sales list colours its own.
Color purchaseStateTone(BuildContext context, String state) => switch (state) {
  'purchase' || 'done' => PremierColors.of(context).positive,
  'cancel' => PremierColors.of(context).negative,
  'draft' || 'sent' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

Color receiptTone(BuildContext context, String? status) => switch (status) {
  'full' => PremierColors.of(context).positive,
  'partial' => PremierColors.of(context).warning,
  'pending' => PremierColors.of(context).info,
  _ => PremierColors.of(context).info,
};

Color billingTone(BuildContext context, String? status) => switch (status) {
  'invoiced' => PremierColors.of(context).positive,
  'to invoice' => PremierColors.of(context).warning,
  _ => PremierColors.of(context).info,
};

class PurchaseOrdersScreen extends StatefulWidget {
  const PurchaseOrdersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<PurchaseOrdersScreen> createState() => _PurchaseOrdersScreenState();
}

class _PurchaseOrdersScreenState extends State<PurchaseOrdersScreen> {
  final _search = TextEditingController();

  String _term = '';
  bool _awaitingReceipt = false;

  @override
  void initState() {
    super.initState();
    // Re-keys the list when the filter sheet moves the period or the companies, so the first
    // page of the new window replaces the old one instead of the old rows sitting under a
    // chip that now says something else (FLU-01).
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    _search.dispose();
    super.dispose();
  }

  void _reload() {
    if (mounted) setState(() {});
  }

  void _onSearch(String value) {
    final term = value.trim();
    if (term == _term) return;
    setState(() => _term = term);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('purchases.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: PagedList<PurchaseOrderRow>(
        // The key carries the global filters and both local ones, so moving any of them starts the list again
        // from page one rather than appending the new result under the old.
        key: ValueKey('${widget.filters.signature}|$_term|$_awaitingReceipt'),
        emptyText: strings('purchases.empty'),
        counts: (context, total) => strings.plural('purchases.counted', total),
        // What narrows the register says so in words on the register's own line. A lorry in the head bar whose
        // meaning was a tooltip is not a control a reader finds.
        picks: [
          Choice(
            strings('suppliers.awaitingReceipt'),
            isOn: _awaitingReceipt,
            sign: Signs.truck,
            onChange: (now) => setState(() => _awaitingReceipt = now),
          ),
          FindPick(term: _term, says: strings('purchases.searchPlaceholder'), onFind: _onSearch),
        ],
        cautions: (context, meta) => [
          Caution(
            title: strings('purchases.title'),
            body: strings('purchases.basisNote'),
            sign: Signs.info,
          ),
        ],
        fetch: (page) => widget.auth.records.purchaseOrders({
          'page': page,
          'per_page': 25,
          'sort': 'date',
          'direction': 'desc',
          if (_term.isNotEmpty) 'search': _term,
          if (_awaitingReceipt) 'receipt_status': 'pending',
          ...widget.filters.recordQuery,
        }),
        // Whom the business is buying from leads; the number, the day and which of the owner's companies is
        // buying are the quiet line. What has arrived and what has been billed stand under the row in their own
        // words — they were two more coloured chips, and the row then carried three of them.
        itemBuilder: (context, order) => EntryRow(
          name: order.supplier ?? order.name,
          about: formats.facts([
            if (order.supplier != null) order.name,
            formats.date(order.dateOrder),
            ?companyRowWord(widget.filters, order.companyId),
          ]),
          state: purchaseNews(order.state) == News.calm
              ? null
              : NewsMark(
                  strings.or('purchases.state.${order.state}', order.state),
                  news: purchaseNews(order.state),
                ),
          figure: Digits(
            Decimal.tryParse(order.amountTotal),
            currency: order.currency,
            decimals: moneyDecimals([order.currencyDecimals]),
            style: EntryRow.figureStyle(context),
            mayFold: true,
          ),
          beneath: order.receiptStatus == null && order.invoiceStatus == null
              ? null
              : Wrap(
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    if (order.receiptStatus case final arrived?)
                      NewsMark(
                        strings.or('purchases.receipt.$arrived', arrived),
                        news: receiptNews(arrived),
                      ),
                    if (order.invoiceStatus case final billed?)
                      NewsMark(
                        strings.or('purchases.billing.$billed', billed),
                        news: billingNews(billed),
                      ),
                  ],
                ),
          goesOn: true,
          onTap: () => openPage(
            context,
            PurchaseOrderDetailScreen(
              auth: widget.auth,
              id: order.id,
              title: order.name,
              // Only so the header knows whether a company label earns its place.
              filters: widget.filters,
            ),
          ),
        ),
      ),
    );
  }
}

/// One purchase order: what was agreed, how much of it has arrived, how much is billed.
class PurchaseOrderDetailScreen extends StatelessWidget {
  const PurchaseOrderDetailScreen({
    super.key,
    required this.auth,
    required this.id,
    required this.title,
    this.filters,
  });

  final AuthController auth;
  final int id;
  final String title;

  /// Only so the header can decide whether a company label earns its place — the rule in
  /// `company_chip.dart` needs the reader's grant and their current selection, and neither is
  /// on this payload.
  ///
  /// Optional, because this screen is also reached from global search, which holds no filter
  /// controller. Without one the header draws no chip and reads exactly as it did; the company
  /// is still stated in words in the facts block below, which is the record's own statement of
  /// where it is filed and was never the thing that was missing.
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return OwnPage(
      auth: auth,
      page: 'purchase-order',
      child: Scaffold(
        appBar: HeadBar(title: Text(title, maxLines: 1, overflow: TextOverflow.ellipsis)),
        body: AsyncView<Map<String, dynamic>>(
          load: () => auth.records.purchaseOrder(id),
          builder: (context, data, state) {
            if (data.isEmpty) {
              return StateBlock(state: LoadState.empty, body: strings('purchases.empty'));
            }

            final formats = Formats(Localizations.localeOf(context).languageCode);
            final currency = data['currency'] as String?;
            final orderState = '${data['state'] ?? 'unknown'}';
            // A heading or a note between the goods is no line of its own.
            final items = ((data['items'] as List?) ?? const [])
                .whereType<Map>()
                .where((line) => line['is_note'] != true)
                .toList();
            final pricingWithheld = data['pricing_unavailable_reason'] != null;

            final facts = <(String, String?)>[
              // V3 §22's source company and source account, read through the one helper the
              // shared record layouts use, so the two screens cannot drift apart on when the
              // account is worth naming.
              ...recordSourceRows(strings, data),
              (strings('purchases.supplier'), (data['supplier'] as Map?)?['name'] as String?),
              (strings('purchases.reference'), data['supplier_reference'] as String?),
              (strings('purchases.date'), formats.date(data['date_order'] as String?)),
              (strings('purchases.approved'), formats.date(data['approved_at'] as String?)),
              (strings('purchases.expected'), formats.date(data['expected_date'] as String?)),
              (strings('purchases.buyer'), data['buyer'] as String?),
            ].where((fact) => fact.$2 != null && fact.$2!.isNotEmpty).toList();

            return ListView(
              padding: pageRoom(context),
              children: [
                SectionCard(
                  // Not the order number: the screen is already titled with it.
                  title: strings('details.title'),
                  trailing: StatusChip(
                    strings.or('purchases.state.$orderState', orderState),
                    tone: purchaseStateTone(context, orderState),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Wrap(
                        spacing: 6,
                        runSpacing: 4,
                        children: [
                          // Note 6, at the top of the record: whose order this is, in that
                          // company's own colour, before the two statuses. The facts block below
                          // still states it in words — this is the glance, not the statement.
                          ...companyHeaderChips(filters, data),
                          if (data['receipt_status'] != null)
                            StatusChip(
                              '${strings('purchases.receiptStatus')}: '
                              '${strings.or('purchases.receipt.${data['receipt_status']}', '${data['receipt_status']}')}',
                              tone: receiptTone(context, data['receipt_status'] as String?),
                            ),
                          if (data['invoice_status'] != null)
                            StatusChip(
                              '${strings('purchases.invoiceStatus')}: '
                              '${strings.or('purchases.billing.${data['invoice_status']}', '${data['invoice_status']}')}',
                              tone: billingTone(context, data['invoice_status'] as String?),
                            ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      for (final (label, value) in facts) _Fact(label: label, value: value!),
                    ],
                  ),
                ),
                if (!pricingWithheld) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    title: strings('details.totals'),
                    subtitle: currency,
                    child: Column(
                      children: [
                        _Amount(
                          label: strings('purchases.untaxed'),
                          value: data['amount_untaxed'],
                          currency: currency,
                          decimals: data['currency_decimals'] as int?,
                        ),
                        _Amount(
                          label: strings('purchases.tax'),
                          value: data['amount_tax'],
                          currency: currency,
                          decimals: data['currency_decimals'] as int?,
                        ),
                        _Amount(
                          label: strings('purchases.total'),
                          value: data['amount_total'],
                          currency: currency,
                          decimals: data['currency_decimals'] as int?,
                          strong: true,
                        ),
                      ],
                    ),
                  ),
                ],
                if (pricingWithheld) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    child: Text(
                      strings('purchases.pricingForbidden'),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ),
                ],
                if (items.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  SectionCard(
                    title: strings.plural('purchases.lines', items.length),
                    child: Column(
                      children: [
                        for (final line in items)
                          _Line(
                            line: line.cast<String, dynamic>(),
                            currency: currency,
                            decimals: data['currency_decimals'] as int?,
                            pricingWithheld: pricingWithheld,
                          ),
                      ],
                    ),
                  ),
                ],
              ],
            );
          },
        ),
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

    return Padding(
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
              value,
              textAlign: TextAlign.end,
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        ],
      ),
    );
  }
}

class _Amount extends StatelessWidget {
  const _Amount({
    required this.label,
    required this.value,
    this.currency,
    this.decimals,
    this.strong = false,
  });

  final String label;
  final Object? value;
  final String? currency;

  /// How many decimals that currency has, as the server states it.
  final int? decimals;
  final bool strong;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 5),
    child: Row(
      children: [
        Expanded(child: Text(label, style: Theme.of(context).textTheme.bodySmall)),
        MoneyText(
          value,
          currency: currency,
          decimals: moneyDecimals([decimals]),
          style: Theme.of(context).textTheme.bodyLarge?.copyWith(
            fontSize: strong ? 15 : 13.5,
            fontWeight: strong ? FontWeight.w500 : FontWeight.w500,
          ),
        ),
      ],
    ),
  );
}

/// One ordered line: what it is, how much was ordered, and how much of that has arrived and
/// been billed. Quantities are always shown — they are not pricing — and the money beside
/// them appears only for a role that may see supplier prices.
class _Line extends StatelessWidget {
  const _Line({required this.line, required this.pricingWithheld, this.currency, this.decimals});

  final Map<String, dynamic> line;
  final bool pricingWithheld;
  final String? currency;

  /// The document's precision, for a line that does not carry its own.
  final int? decimals;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final quantities = [
      (strings('purchases.quantity'), line['quantity']),
      (strings('purchases.received'), line['received']),
      (strings('purchases.billed'), line['billed']),
    ];

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${line['description'] ?? '—'}',
            style: Theme.of(context).textTheme.bodyLarge?.copyWith(fontSize: TypeStep.one),
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: Wrap(
                  spacing: 10,
                  children: [
                    for (final (label, value) in quantities)
                      Text(
                        '$label ${formats.count(num.tryParse('$value') ?? 0)}',
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                      ),
                  ],
                ),
              ),
              if (!pricingWithheld)
                MoneyText(
                  line['subtotal'],
                  currency: currency,
                  decimals: moneyDecimals([line['currency_decimals'], decimals]),
                  style: Theme.of(context).textTheme.bodyLarge
                      ?.copyWith(fontSize: TypeStep.one, fontWeight: FontWeight.w500),
                ),
            ],
          ),
          if (!pricingWithheld)
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Row(
                children: [
                  Text(
                    '${strings('purchases.unitPrice')} ',
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                  ),
                  MoneyText(
                    line['unit_price'],
                    decimals: moneyDecimals([line['currency_decimals'], decimals]),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
