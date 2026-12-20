/// What one customer actually takes, grouped by product — note ٣'s fourth view.
///
/// The owner's own words for why this exists: "بدي تضيفلي خيار المنتجات ... كل المنتجات اللي
/// بياخذها بفواتيره". The customer screen could answer "how much did they buy" six ways over and
/// "what did they buy" not at all, so the answer had to be assembled by opening invoices one at a
/// time.
///
/// Everything here is read, nothing is computed. The server's `CustomerProducts` aggregate ranks
/// the products, converts the money, decides the unit a quantity is honestly in and works out each
/// product's share of the customer's spend; this file keeps those answers in the shape they
/// arrived in so the handset and the browser cannot drift apart over any of them.
///
/// Three of those answers are easy to flatten into a lie and are deliberately not flattened:
///
///  - [CustomerProducts.products] is **null and not zero** where the aggregation was refused. "No
///    products" and "the products were not counted" are different statements about a business.
///  - [CustomerProductLine.value] and [CustomerProductLine.quantity] are [Metric]s, so a value
///    with no exchange rate on file and a quantity that mixes pieces with kilograms arrive as the
///    refusals they are rather than as figures.
///  - [CustomerProductLine.sharePercent] is a string that may be null, because a share of a total
///    that is itself unavailable — or of a spend of nothing, which a customer whose credit notes
///    cancel their invoices genuinely has — has no answer, and nought per cent is an answer.
library;

import 'json.dart';
import 'metric.dart';

/// One product this customer has bought, with everything the tab says about it.
class CustomerProductLine {
  const CustomerProductLine({
    required this.productId,
    required this.name,
    required this.sku,
    required this.companyIds,
    required this.quantity,
    required this.value,
    required this.invoices,
    required this.lines,
    required this.firstInvoiceDate,
    required this.lastInvoiceDate,
    required this.sharePercent,
  });

  final int productId;

  /// The product's own name, or how the invoice line described it where the mirror has no
  /// product row yet. The server has already made that choice; the handset does not re-make it.
  final String name;

  final String? sku;

  /// Which of the owner's companies billed this product to this customer — note 6's label. A
  /// hospital that buys the same dressing from two of them reads as two ids, and the row carries
  /// both rather than claiming one.
  final List<int> companyIds;

  /// How much of it they took, in a unit it is honestly in. Unavailable where the lines mix units
  /// that do not convert into one another, with those units named in the metric's own meta.
  final Metric quantity;

  /// What it came to, in the reporting currency. Unavailable rather than partial where a day had
  /// no exchange rate on file.
  final Metric value;

  /// How many invoices it appeared on, and how many lines. Sent by the server and not yet drawn:
  /// the owner has an open question about which columns he wants, and the payload carries these
  /// so answering it is a change to one widget rather than to the server.
  final int invoices;
  final int lines;

  final String? firstInvoiceDate;
  final String? lastInvoiceDate;

  /// This product's share of the customer's spend, as a percentage and already multiplied by a
  /// hundred on the server — four decimal places, of which the screen prints one. A decimal
  /// string, never a double: this is the one arithmetic the clients in this codebase do not do.
  final String? sharePercent;

  factory CustomerProductLine.from(Map<String, dynamic> row) => CustomerProductLine(
    productId: idOf(row['product_id']),
    name: (row['name'] as String?)?.trim().isNotEmpty == true
        ? (row['name'] as String).trim()
        : '—',
    sku: (row['sku'] as String?)?.trim().isNotEmpty == true ? (row['sku'] as String).trim() : null,
    companyIds: [
      for (final id in listOf(row['company_ids']))
        if (id is int) id else if (id is num) id.toInt(),
    ],
    quantity: Metric.from(row['quantity']),
    value: Metric.from(row['value']),
    invoices: (row['invoices'] as num?)?.toInt() ?? 0,
    lines: (row['lines'] as num?)?.toInt() ?? 0,
    firstInvoiceDate: row['first_invoice_date'] as String?,
    lastInvoiceDate: row['last_invoice_date'] as String?,
    // A decimal string as sent. `as String?` would throw the day the server emits an integral
    // share as a number, and the figure is only ever printed, never compared.
    sharePercent: row['share_percent'] == null ? null : '${row['share_percent']}',
  );

  /// The units this quantity is counted in, where the server named any.
  ///
  /// One name on an available quantity ("box"), and several on a refused one — which is the whole
  /// of why it was refused, so the screen can say which units it declined to add together.
  List<String> get units => [
    for (final unit in listOf(quantity.meta['units']))
      if (unit is String && unit.trim().isNotEmpty) unit.trim(),
  ];
}

/// One answer from `GET /api/v1/customers/{customer}/products`.
class CustomerProducts {
  const CustomerProducts({
    required this.rows,
    required this.currency,
    required this.currencyDecimals,
    required this.basis,
    required this.taxBasis,
    required this.total,
    required this.products,
    required this.shown,
    required this.linesWithoutProduct,
    required this.unavailableReason,
    required this.ceiling,
  });

  final List<CustomerProductLine> rows;

  /// The reporting currency every value on this tab is stated in, named once rather than on every
  /// row, and its precision — which is the server's, never a literal.
  final String? currency;
  final int? currencyDecimals;

  /// `all_time` or `period`, as the server resolved it. Read from the answer and not from the
  /// control that asked for it: a list that said one thing and showed the other would be read as
  /// whichever the reader expected.
  final String basis;

  /// `excluding_tax` or `including_tax` — the page's own tax basis, so this tab adds up to the
  /// invoiced figure above it on the same basis.
  final String taxBasis;

  /// The exact decimal sum of the rows on screen, so a reader adding up the column agrees with
  /// it. Unavailable the moment any one product's value is, rather than a partial sum.
  final Metric total;

  /// How many products this customer has bought in all, against [shown]. **Null where the
  /// aggregation was refused** — see the note at the top of this file.
  final int? products;

  final int shown;

  /// Lines on these invoices that no product accounts for: a delivery charge typed in by hand, or
  /// a product the mirror has not got a row for yet. Stated on screen, because a reader comparing
  /// this tab against an invoice total would otherwise hunt for a discrepancy that is explained.
  final int linesWithoutProduct;

  /// The one refusal this endpoint answers with — `result_too_large` — or null.
  final String? unavailableReason;

  /// The ceiling that refusal ran into, where there was one.
  final int? ceiling;

  /// True only where the list was actually cut. A null [products] is not a cut list: it is no
  /// list at all, and saying "the top 0 of nothing" would dress a refusal up as an answer.
  bool get isTruncated => products != null && products! > shown;

  bool get isRefused => unavailableReason != null;

  factory CustomerProducts.from(Map<String, dynamic> body) {
    final meta = mapOf(body['meta']);

    return CustomerProducts(
      rows: [
        for (final row in listOf(body['data']))
          if (row is Map) CustomerProductLine.from(row.cast<String, dynamic>()),
      ],
      currency: meta['currency'] as String?,
      currencyDecimals: meta['currency_decimals'] is int ? meta['currency_decimals'] as int : null,
      basis: meta['basis'] == 'period' ? 'period' : 'all_time',
      taxBasis: meta['tax_basis'] == 'including_tax' ? 'including_tax' : 'excluding_tax',
      total: Metric.from(meta['total']),
      // Not `?? 0`. The server sends null to say the products were not counted, and the only way
      // to keep saying that is to carry the null.
      products: (meta['products'] as num?)?.toInt(),
      shown: (meta['shown'] as num?)?.toInt() ?? 0,
      linesWithoutProduct: (meta['lines_without_product'] as num?)?.toInt() ?? 0,
      unavailableReason: meta['unavailable_reason'] as String?,
      ceiling: (meta['ceiling'] as num?)?.toInt(),
    );
  }
}
