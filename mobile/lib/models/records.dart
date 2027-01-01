/// The list and detail records the app reads: orders, invoices, products, stock, users.
///
/// Each one keeps money as the string the API sent. There is no `double amount` anywhere in
/// this file, deliberately.
library;

import '../core/formats.dart';
import 'metric.dart';
import 'json.dart';
import 'reader_pages.dart';

class Company {
  const Company({
    required this.id,
    required this.name,
    required this.displayName,
    this.currency,
    this.color,
    this.connectionId,
    this.connectionName,
  });

  final int id;
  final String name;
  final String displayName;
  final String? currency;
  final String? color;

  /// The connected Odoo account this company was mirrored out of — V3 §7's "one Odoo
  /// connection". The filter sheet groups its companies under [connectionName] and the filter
  /// button names the active one, so a reader with companies in two accounts can tell which
  /// account they are reading. Nothing is sent back: no endpoint takes a connection.
  ///
  /// Both are null against a server that sends no `odoo_connection`, and the sheet then draws
  /// the flat list of chips it drew before. A name is never invented from the id.
  final int? connectionId;
  final String? connectionName;

  /// Parses `CompanySummaryResource`, which is what both `/api/v1/me` and `/api/v1/companies`
  /// send. Three of the five keys were read under names the API has never used — `display_name`,
  /// `currency` and `color` against `name`, `currency_code` and `accent_color` — so `currency`
  /// and `color` were null for every company on every path. Nothing looked broken, because
  /// `displayName` fell back to `name` and the accent colour is decorative, but the handset's
  /// reporting-currency control reads `currency` to decide whether more than one currency is in
  /// play, so it could never appear. The resource sends the owner's display override as `name`
  /// and Odoo's own as `odoo_name`.
  factory Company.from(Map<String, dynamic> map) {
    final connection = mapOrNull(map['odoo_connection']);
    final account = connection?['name'];

    return Company(
      id: map['id'] as int,
      name: '${map['odoo_name'] ?? map['name']}',
      displayName: '${map['name'] ?? map['odoo_name']}',
      currency: map['currency_code'] as String?,
      color: map['accent_color'] as String?,
      connectionId: (connection?['id'] as num?)?.toInt(),
      // Interpolated only when there is something to interpolate: `'${null}'` is the four
      // letters n-u-l-l, which would read as an account called "null" rather than as no
      // account at all.
      connectionName: account == null || '$account'.isEmpty ? null : '$account',
    );
  }
}

class OrderRow {
  const OrderRow({
    required this.id,
    required this.name,
    required this.state,
    this.partner,
    this.dateOrder,
    this.amountTotal,
    this.amountUntaxed,
    this.currency,
    this.currencyDecimals,
    this.companyId,
    this.companyName,
    this.lineCount,
    this.invoiceStatus,
    this.deliveryStatus,
  });

  final int id;
  final String name;
  final String state;
  final String? partner;
  final String? dateOrder;
  final String? amountTotal;
  final String? amountUntaxed;
  final String? currency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? currencyDecimals;
  final int? companyId;
  final String? companyName;
  final int? lineCount;

  /// How far it is on its way to the money and to the customer, in the words of the books. Null where nothing was said.
  final String? invoiceStatus;
  final String? deliveryStatus;

  factory OrderRow.from(Map<String, dynamic> map) => OrderRow(
    id: map['id'] as int,
    name: '${map['number'] ?? map['id']}',
    state: '${map['state'] ?? 'unknown'}',
    partner: mapOf(map['customer'])['name'] as String?,
    dateOrder: map['date_order'] as String?,
    amountTotal: map['amount_total']?.toString(),
    amountUntaxed: map['amount_untaxed']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: map['currency_decimals'] as int?,
    companyId: map['company_id'] as int?,
    companyName: map['salesperson'] as String?,
    lineCount: map['item_count'] as int?,
    invoiceStatus: map['invoice_status'] as String?,
    deliveryStatus: map['delivery_status'] as String?,
  );
}

class InvoiceRow {
  const InvoiceRow({
    required this.id,
    required this.name,
    required this.state,
    this.paymentState,
    this.partner,
    this.invoiceDate,
    this.dueDate,
    this.amountTotal,
    this.amountResidual,
    this.currency,
    this.currencyDecimals,
    this.companyId,
    this.companyName,
    this.daysOverdue,
    this.isCreditNote = false,
  });

  final int id;
  final String name;
  final String state;
  final String? paymentState;
  final String? partner;
  final String? invoiceDate;
  final String? dueDate;
  final String? amountTotal;
  final String? amountResidual;
  final String? currency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? currencyDecimals;

  /// Which of the owner's companies issued this document, for note 6's label.
  ///
  /// The API has sent `company_id` on every invoice row since the register shipped and the
  /// handset parsed none of them, so a reader looking at several companies at once read a
  /// list of documents with nothing to say whose they were.
  ///
  /// Not to be confused with [companyName] below, which despite its name is parsed from
  /// `reference` and is not a company name at all. The chip resolves this id against the
  /// reader's grant rather than trusting a label on the row.
  final int? companyId;
  final String? companyName;
  final int? daysOverdue;

  /// Whether this document is a credit note rather than an invoice.
  ///
  /// The API has sent this since the register shipped (`is_credit_note`) and neither client
  /// read it. It matters because Odoo reports a credit note's residual as a positive
  /// magnitude, so an unapplied credit sat in the overdue register with a red "N days
  /// overdue" chip and a positive outstanding figure, indistinguishable from a debt — and
  /// the owner reading that list is reading it in order to chase late payers.
  final bool isCreditNote;

  factory InvoiceRow.from(Map<String, dynamic> map) => InvoiceRow(
    id: map['id'] as int,
    name: '${map['number'] ?? map['id']}',
    state: '${map['state'] ?? 'unknown'}',
    paymentState: map['payment_state'] as String?,
    partner: mapOf(map['customer'])['name'] as String?,
    invoiceDate: map['invoice_date'] as String?,
    dueDate: map['due_date'] as String?,
    // The document's own currency and its own total; the company-currency figures sit
    // beside them under *_signed_company and are never mixed into the same column.
    amountTotal: map['amount_total']?.toString(),
    amountResidual: map['amount_outstanding']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: map['currency_decimals'] as int?,
    companyId: map['company_id'] as int?,
    companyName: map['reference'] as String?,
    daysOverdue: map['days_overdue'] as int?,
    isCreditNote: map['is_credit_note'] == true,
  );
}

class ProductRow {
  const ProductRow({
    required this.id,
    required this.name,
    this.sku,
    this.category,
    this.brand,
    this.quantityOnHand,
    this.uom,
    this.listPrice,
    this.currency,
    this.currencyDecimals,
    this.companyId,
    this.stockState,
    this.lowStockThreshold,
    this.cost,
    this.costCurrency,
    this.costCurrencyDecimals,
  });

  final int id;
  final String name;
  final String? sku;
  final String? category;
  final String? brand;
  final String? quantityOnHand;
  final String? uom;
  final String? listPrice;
  final String? currency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? currencyDecimals;

  /// Which of the owner's companies this product is pinned to, if any.
  ///
  /// Usually null, and that is correct rather than missing: Odoo keeps a product once per
  /// database and shares it between the companies of that database, so only a product
  /// genuinely restricted to one company carries an id here. A column of these would be a
  /// column of dashes, which is why the label goes inside the name cell on both clients.
  final int? companyId;

  /// 'healthy' | 'low' | 'out' | 'not_configured' — the last one means no threshold was
  /// ever set for this product, which is not the same as healthy and must not read as it.
  final String? stockState;
  final String? lowStockThreshold;

  /// What it costs, for a reader who may see it. Null for the others, and where the companies in view disagree.
  final String? cost;
  final String? costCurrency;
  final int? costCurrencyDecimals;

  factory ProductRow.from(Map<String, dynamic> map) => ProductRow(
    id: map['id'] as int,
    name: '${map['name'] ?? map['id']}',
    sku: map['sku'] as String?,
    category: map['type'] as String?,
    brand: mapOf(map['brand'])['name'] as String?,
    quantityOnHand: map['quantity_on_hand']?.toString(),
    uom: map['unit'] as String?,
    listPrice: map['list_price']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: map['currency_decimals'] as int?,
    companyId: map['company_id'] as int?,
    stockState: map['stock_state'] as String?,
    lowStockThreshold: map['low_stock_threshold']?.toString(),
    cost: map['cost']?.toString(),
    costCurrency: map['cost_currency'] as String?,
    costCurrencyDecimals: map['cost_currency_decimals'] as int?,
  );
}

/// A payment, as the list shows it.
///
/// There is deliberately no converted amount here. The mirror holds none for a payment, and
/// a field that is always null would be shown as a zero sooner or later. Every figure on
/// this row is in [currency], the currency the payment was actually made in.
class PaymentRow {
  const PaymentRow({
    required this.id,
    required this.name,
    required this.paymentType,
    required this.state,
    required this.isInternalTransfer,
    this.partner,
    this.date,
    this.amount,
    this.currency,
    this.currencyDecimals,
    this.isReconciled = false,
  });

  final int id;
  final String name;

  /// 'inbound' (received) or 'outbound' (paid out). Not a filter but a disclosure: the two
  /// are permitted separately on the server.
  final String paymentType;
  final String state;

  /// Whether this is the business moving money between its own accounts — `null` when Odoo
  /// never said.
  ///
  /// Three states, not two. Odoo 18 removed the field this was read from, so against the
  /// database this product targets a payment can arrive unclassified, and the server now
  /// publishes that as null rather than flattening it to "no". Reading it back as a plain
  /// `bool` here would re-tell the same lie one layer further out, on the screen where
  /// somebody reads it.
  final bool? isInternalTransfer;
  final String? partner;
  final String? date;
  final String? amount;
  final String? currency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? currencyDecimals;
  final bool isReconciled;

  bool get isInbound => paymentType == 'inbound';

  factory PaymentRow.from(Map<String, dynamic> map) => PaymentRow(
    id: map['id'] as int,
    name: '${map['number'] ?? map['id']}',
    paymentType: '${map['payment_type'] ?? 'inbound'}',
    state: '${map['state'] ?? 'unknown'}',
    isInternalTransfer: map['is_internal_transfer'] is bool
        ? map['is_internal_transfer'] as bool
        : null,
    partner: mapOf(map['partner'])['name'] as String?,
    date: map['date'] as String?,
    amount: map['amount']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: map['currency_decimals'] as int?,
    isReconciled: map['is_reconciled'] == true,
  );
}

/// A stock movement: a delivery out, a receipt in, or an internal transfer.
///
/// [scheduledAt] is when it was meant to happen and is the only date a pending movement
/// has; [completedAt] is when it actually did and is null until then. Both are kept, because
/// a screen that shows one of them and filters on the other is how last month's deliveries
/// turn up in this month's list.
class DeliveryRow {
  const DeliveryRow({
    required this.id,
    required this.name,
    required this.kind,
    required this.state,
    required this.isLate,
    this.partner,
    this.scheduledAt,
    this.completedAt,
    this.daysLate,
    this.sourceDocument,
  });

  final int id;
  final String name;

  /// 'outgoing' | 'incoming' | 'internal'.
  final String kind;
  final String state;
  final bool isLate;
  final String? partner;
  final String? scheduledAt;
  final String? completedAt;
  final int? daysLate;
  final String? sourceDocument;

  factory DeliveryRow.from(Map<String, dynamic> map) => DeliveryRow(
    id: map['id'] as int,
    name: '${map['number'] ?? map['id']}',
    kind: '${map['kind'] ?? 'outgoing'}',
    state: '${map['state'] ?? 'unknown'}',
    isLate: map['is_late'] == true,
    partner: mapOf(map['partner'])['name'] as String?,
    scheduledAt: map['scheduled_at'] as String?,
    completedAt: map['completed_at'] as String?,
    daysLate: map['days_late'] as int?,
    sourceDocument: map['source_document'] as String?,
  );
}

/// One stock position: a product in a warehouse, optionally in a batch.
class StockRow {
  const StockRow({
    required this.id,
    required this.product,
    required this.quantity,
    this.sku,
    this.warehouse,
    this.lot,
    this.reserved,
    this.available,
    this.value,
    this.valueCurrency,
    this.valueCurrencyDecimals,
    this.companyId,
  });

  final int id;
  final String product;
  final String quantity;
  final String? sku;
  final String? warehouse;
  final String? lot;
  final String? reserved;
  final String? available;

  /// Absent when the reader has no permission to see valuation. Null is "not shown to you",
  /// not "worth nothing", and the screen must say so in words rather than print a zero.
  final String? value;
  final String? valueCurrency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? valueCurrencyDecimals;
  final int? companyId;

  factory StockRow.from(Map<String, dynamic> map) {
    final product = mapOf(map['product']);

    return StockRow(
      id: map['id'] as int,
      product: '${product['name'] ?? ''}',
      sku: product['sku'] as String?,
      quantity: '${map['quantity'] ?? '0'}',
      warehouse: map['warehouse'] as String?,
      lot: map['lot'] as String?,
      reserved: map['reserved']?.toString(),
      available: map['available']?.toString(),
      value: map['value']?.toString(),
      valueCurrency: map['value_currency'] as String?,
      valueCurrencyDecimals: map['value_currency_decimals'] as int?,
      companyId: map['company_id'] as int?,
    );
  }
}

/// A warehouse the stock filter may offer. Only ones that hold a position are returned, so
/// the picker cannot offer a choice that is certain to come back empty.
class WarehouseOption {
  const WarehouseOption({required this.id, required this.name, this.code, this.companyId});

  final int id;
  final String name;
  final String? code;
  final int? companyId;

  factory WarehouseOption.from(Map<String, dynamic> map) => WarehouseOption(
    id: map['id'] as int,
    name: '${map['name'] ?? ''}',
    code: map['code'] as String?,
    companyId: map['company_id'] as int?,
  );
}

/// A page of rows plus the API's own pagination block. The totals shown under a list come
/// from `meta`, never from counting what this page happens to hold.
/// One customer in the directory: a commercial partner, not a contact row.
///
/// Revenue and the open balance are metrics rather than plain strings, because a customer
/// trading in two currencies on a day with no rate on file has no honest total and the row
/// must say so rather than show one.
class CustomerRow {
  const CustomerRow({
    required this.id,
    required this.name,
    required this.isCompany,
    required this.revenue,
    required this.openBalance,
    required this.orders,
    this.city,
    this.country,
    this.email,
    this.phone,
    this.lastOrderAt,
  });

  /// The counterparty's identity, which is a token and not a number.
  ///
  /// `"<connectionId>:<odooId>"` — `"2:901"`. Two connected Odoo accounts both number their
  /// partners from 1, so a bare Odoo id merged two unrelated businesses into one customer;
  /// the identity is the pair. Read as a string because that is what it is: an `as int` on
  /// this threw and the customers list stopped parsing altogether.
  final String id;
  final String name;
  final bool isCompany;
  final Metric revenue;
  final Metric openBalance;
  final int orders;
  final String? city;
  final String? country;
  final String? email;
  final String? phone;
  final String? lastOrderAt;

  /// Where the customer is, in one line, with whichever of the two parts exists.
  String? place(Formats formats) {
    final place = formats.facts([city, country]);
    return place.isEmpty ? null : place;
  }

  factory CustomerRow.from(Map<String, dynamic> map) => CustomerRow(
    id: identityOf(map['id']),
    name: '${map['name'] ?? ''}',
    isCompany: map['is_company'] == true,
    revenue: Metric.from(map['revenue']),
    openBalance: Metric.from(map['open_balance']),
    orders: map['orders'] as int? ?? 0,
    city: map['city'] as String?,
    country: map['country'] as String? ?? map['country_name'] as String?,
    email: map['email'] as String?,
    phone: map['phone'] as String?,
    lastOrderAt: map['last_order_at'] as String?,
  );
}

/// A supplier, as the directory lists it.
///
/// Identity works exactly as it does for a customer — the id is the Odoo commercial partner
/// id, so a supplier's head office and its three branch accounts are one entry.
///
/// `committed` is the value of confirmed purchase orders, not money spent. The two are
/// different numbers and the screen says which one this is, because a reader who takes a
/// commitment for an expense has read the business backwards.
class SupplierRow {
  const SupplierRow({
    required this.id,
    required this.name,
    required this.isCompany,
    required this.committed,
    required this.openPayable,
    required this.orders,
    this.city,
    this.country,
    this.email,
    this.phone,
    this.firstOrderAt,
    this.lastOrderAt,
    this.companyIds = const [],
  });

  /// The counterparty's identity: `"<connectionId>:<odooId>"`. See [CustomerRow.id].
  final String id;
  final String name;
  final bool isCompany;
  final Metric committed;
  final Metric openPayable;
  final int orders;
  final String? city;
  final String? country;
  final String? email;
  final String? phone;
  final String? firstOrderAt;
  final String? lastOrderAt;

  /// Which of the owner's companies buy from this supplier — a list, not one id.
  ///
  /// A supplier is a counterparty rather than a document, and the same counterparty
  /// commonly supplies several of the owner's companies, so there is no single company this
  /// row belongs to. The server has always sent `company_ids` for that reason.
  final List<int> companyIds;

  /// Where the supplier is, in one line, with whichever of the two parts exists.
  String? place(Formats formats) {
    final place = formats.facts([city, country]);
    return place.isEmpty ? null : place;
  }

  factory SupplierRow.from(Map<String, dynamic> map) => SupplierRow(
    id: identityOf(map['id']),
    name: '${map['name'] ?? ''}',
    isCompany: map['is_company'] == true,
    committed: Metric.from(map['committed']),
    openPayable: Metric.from(map['open_payable']),
    orders: map['orders'] as int? ?? 0,
    city: map['city'] as String?,
    country: map['country'] as String? ?? map['country_name'] as String?,
    email: map['email'] as String?,
    phone: map['phone'] as String?,
    firstOrderAt: map['first_order_at'] as String?,
    lastOrderAt: map['last_order_at'] as String?,
    companyIds: ((map['company_ids'] as List?) ?? const [])
        .whereType<num>()
        .map((id) => id.toInt())
        .toList(),
  );
}

/// One purchase order in a list.
///
/// Carries its own currency rather than a converted figure: these are documents, and a
/// document is worth what it says it is worth. `receiptStatus` and `invoiceStatus` are
/// Odoo's own, not derived here.
class PurchaseOrderRow {
  const PurchaseOrderRow({
    required this.id,
    required this.name,
    required this.state,
    this.supplier,
    this.dateOrder,
    this.expectedDate,
    this.amountTotal,
    this.amountUntaxed,
    this.currency,
    this.currencyDecimals,
    this.companyId,
    this.receiptStatus,
    this.invoiceStatus,
    this.supplierReference,
  });

  final int id;
  final String name;
  final String state;
  final String? supplier;
  final String? dateOrder;
  final String? expectedDate;
  final String? amountTotal;
  final String? amountUntaxed;
  final String? currency;

  /// How many decimals that currency has, as the server states it. Hard-coded three
  /// before, which is the dinar's and not a dirham's.
  final int? currencyDecimals;
  final int? companyId;
  final String? receiptStatus;
  final String? invoiceStatus;
  final String? supplierReference;

  factory PurchaseOrderRow.from(Map<String, dynamic> map) => PurchaseOrderRow(
    id: map['id'] as int,
    name: '${map['number'] ?? map['id']}',
    state: '${map['state'] ?? 'unknown'}',
    supplier: mapOf(map['supplier'])['name'] as String?,
    dateOrder: map['date_order'] as String?,
    expectedDate: map['expected_date'] as String?,
    amountTotal: map['amount_total']?.toString(),
    amountUntaxed: map['amount_untaxed']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: map['currency_decimals'] as int?,
    companyId: map['company_id'] as int?,
    receiptStatus: map['receipt_status'] as String?,
    invoiceStatus: map['invoice_status'] as String?,
    supplierReference: map['supplier_reference'] as String?,
  );
}

class Page<T> {
  const Page({
    required this.rows,
    required this.total,
    required this.page,
    required this.lastPage,
    this.meta = const {},
  });

  final List<T> rows;
  final int total;
  final int page;
  final int lastPage;
  final Map<String, dynamic> meta;

  bool get hasMore => page < lastPage;

  static Page<T> from<T>(Map<String, dynamic> body, T Function(Map<String, dynamic>) item) {
    final meta = mapOrNull(body['meta']) ?? const <String, dynamic>{};
    return Page<T>(
      rows: ((body['data'] as List?) ?? const [])
          .whereType<Map>()
          .map((row) => item(row.cast<String, dynamic>()))
          .toList(),
      total: meta['total'] as int? ?? 0,
      page: meta['current_page'] as int? ?? meta['page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      meta: meta,
    );
  }
}

class SessionUser {
  const SessionUser({
    required this.id,
    required this.name,
    required this.email,
    required this.username,
    this.signInIdentifier,
    required this.permissions,
    this.givenFor = const {},
    this.givenAt = const {},
    this.onShow,
    required this.companies,
    this.selectedCompanyIds = const [],
    this.companiesKeptTwice = const [],
    required this.mustChangePassword,
    required this.twoFactorEnabled,
    this.recoveryCodesLeft,
    this.passwordMinLength = 4,
    this.locale,
    this.roleName,
    this.roleNameAr,
    this.partsOff = const [],
    this.partsResting = const [],
    this.pages,
    this.authority,
    this.isOwner = false,
    this.legalWaiting,
    this.reportingCurrency,
    this.fromOutside = false,
    this.engagements = const [],
    this.engagement,
  });

  final int id;
  final String name;

  /// Nullable since the owner began creating accounts by hand and handing them over: an
  /// account may have a username and no address at all.
  ///
  /// It was a non-nullable `String` built with `'${user['email']}'`, which interpolates a
  /// missing value into the four characters `null` — so such a person read the literal word
  /// under their own name in Settings. A type that cannot be absent does not stop the value
  /// being absent; it only stops the code saying so.
  final String? email;

  /// The other half of the same identity. Exactly one of the two is always present, which
  /// the server enforces with a check constraint rather than leaving to convention.
  final String? username;

  /// What to show when this account must be named, and what they type to sign in.
  ///
  /// The server states it (`sign_in_identifier`) rather than leaving the client to pick
  /// between the two fields, so that the two surfaces cannot disagree about what a person
  /// is called. The fallback is for an older server that does not send it yet.
  final String? signInIdentifier;

  String get signInName => signInIdentifier ?? email ?? username ?? '';

  /// What they may do in every company they reach.
  final Set<String> permissions;

  /// What was given to them for named companies and not for every one: the companies, by permission.
  final Map<String, Set<int>> givenFor;

  /// The same for the books a legal entity keeps here: the entities, by permission.
  final Map<String, Set<int>> givenAt;

  /// The companies on the screen at the moment it is asked, once for each way they are on it: those
  /// chosen, and those behind the legal entity being read.
  final List<Set<int>> Function()? onShow;

  /// The companies this reader may choose between.
  final List<Company> companies;

  /// The ones a request that names no company is answered for: the reader's last choice, or
  /// their first company. Empty from a server too old to say.
  final List<int> selectedCompanyIds;

  /// Pairs of [companies] that look like one business kept in two Odoo accounts. Shown together, its
  /// figures are counted twice.
  final List<({int one, int other})> companiesKeptTwice;
  final bool mustChangePassword;
  final bool twoFactorEnabled;

  /// How many of the recovery codes are not used up. Null without a second factor.
  final int? recoveryCodesLeft;

  /// How short a password this installation accepts, as the server states it.
  ///
  /// Read rather than assumed, so that the screen which asks for a password and the server
  /// which judges it cannot disagree: the owner set the minimum to four, and a number typed
  /// into the handset would be a second copy of a decision that lives in one place.
  final int passwordMinLength;
  final String? locale;
  final String? roleName;

  /// The role's Arabic name, when the server has one. The chip in Settings reads this on an
  /// Arabic screen, so the owner is not labelled "Owner" in the middle of an Arabic page.
  final String? roleNameAr;

  /// The parts of the Legal & Compliance Center that are turned off for every company this reader
  /// can open, by the names `LegalModule` has for them.
  final List<String> partsOff;

  /// The tax registers among them, which are read while they are off: what is recorded in one is
  /// owed all the same.
  final List<String> partsResting;

  /// The pages that are theirs, by the id both clients know a page by. One that is closed is not named.
  /// Null from a server of the release before, which says nothing of pages: see [askedBefore].
  final Map<String, OpenPage>? pages;

  /// A mark of what they may see and do now. It changes with a role, a permission, a company or an
  /// engagement, and stands on every answer of the server as well.
  final String? authority;

  /// Whoever owns the installation may say yes to what they wrote themselves.
  final bool isOwner;

  /// How much waits for this reader in the Legal & Compliance Center, in every company they may
  /// open. Null where the center is not theirs or the server could not say.
  final int? legalWaiting;

  /// The currency this reader's figures are shown in, for a limit that names none of its own.
  final String? reportingCurrency;

  /// An accountant, a lawyer, an auditor or another adviser from outside the business. They open
  /// what an engagement opened to them and no other page of this app.
  final bool fromOutside;

  /// What they are engaged for: a row for each business, ended ones too.
  final List<Map<String, dynamic>> engagements;

  /// The one of [engagements] their pages are read under. What one business opened is not open in
  /// the next, so they work for one at a time.
  final Map<String, dynamic>? engagement;

  /// The business of that engagement.
  int? get engagedBy => (mapOf(engagement?['entity'])['id'] as num?)?.toInt();

  /// The parts of the legal center it opens. Null for whoever works here, whom no engagement holds.
  List<String>? get engagedFor =>
      fromOutside ? [for (final area in listOf(engagement?['areas'])) '$area'] : null;

  /// The pages about the whole entity that were given to them by name, `report:` before a report's.
  /// The parts name what may be given, and open none of these. Null for whoever works here, and from a
  /// server of the release before, where the part opened them all.
  List<String>? get givenPages => fromOutside && (pages != null || engagement?['pages'] != null)
      ? [for (final page in listOf(engagement?['pages'])) '$page']
      : null;

  /// Whether a page about the whole entity is theirs to read as far as an engagement goes.
  bool opensWhole(String page) => givenPages?.contains(page) ?? true;

  /// The reports they may ask for by name. Null for whoever works here, who is offered them all.
  List<String>? get givenReports => fromOutside && !engagedIn('reports')
      ? const []
      : givenPages
            ?.where((page) => page.startsWith('report:'))
            .map((page) => page.substring(7))
            .toList();

  /// Whether a report is theirs to take away as a file, as far as an engagement goes.
  bool mayTakeReport(String report) =>
      !fromOutside || listOf(engagement?['pages_to_take']).contains('report:$report');

  /// Whether a part of the center is theirs to open as far as an engagement goes.
  bool engagedIn(String area) => engagedFor?.contains(area) ?? true;

  /// The same person at work for [entity]: only what its engagement opened, and nothing of what
  /// another one did. Without a number it is the first that stands, else the last there was.
  SessionUser under(int? entity) {
    if (!fromOutside) return this;

    Map<String, dynamic>? first(bool Function(Map<String, dynamic> row) test) =>
        engagements.where(test).firstOrNull;
    final chosen =
        first((row) => mapOf(row['entity'])['id'] == entity) ??
        first((row) => row['state'] == 'standing') ??
        engagements.firstOrNull;

    return SessionUser(
      id: id,
      name: name,
      email: email,
      username: username,
      signInIdentifier: signInIdentifier,
      permissions: {for (final key in listOf(chosen?['permissions'])) '$key'},
      companies: companies,
      selectedCompanyIds: selectedCompanyIds,
      companiesKeptTwice: companiesKeptTwice,
      mustChangePassword: mustChangePassword,
      twoFactorEnabled: twoFactorEnabled,
      recoveryCodesLeft: recoveryCodesLeft,
      passwordMinLength: passwordMinLength,
      locale: locale,
      roleName: roleName,
      roleNameAr: roleNameAr,
      partsOff: partsOff,
      partsResting: partsResting,
      pages: pages,
      authority: authority,
      isOwner: isOwner,
      legalWaiting: legalWaiting,
      reportingCurrency: reportingCurrency,
      fromOutside: true,
      engagements: engagements,
      engagement: chosen,
    );
  }

  /// Whether they may, with what is on the screen. What was given for named companies counts while
  /// every company chosen is one of them, or every company behind the legal entity being read. The
  /// server asks again about the record itself.
  bool can(String permission) {
    if (permissions.contains(permission) || permissions.contains('*')) return true;
    final given = givenFor[permission] ?? const <int>{};

    return given.isNotEmpty &&
        (onShow?.call() ?? const []).any(
          (companies) => companies.isNotEmpty && given.containsAll(companies),
        );
  }

  /// Whether they may in the books this one legal entity keeps here.
  bool canAt(String permission, int entity) =>
      can(permission) || (givenAt[permission]?.contains(entity) ?? false);

  /// What the server said of a page, or null where it is not theirs. For an adviser it is one of the
  /// engagement they are working under: what one business opened is not open in the next.
  OpenPage? pageOf(String id) {
    final said = pages;
    if (said == null) return _pageBefore(id);
    final entities = said[id]?.entities;

    return entities == null || entities.contains(engagedBy) ? said[id] : null;
  }

  /// Whether a page can be offered: it is theirs, for one company at least, and it is turned on.
  bool opens(String id) => !(pageOf(id)?.isOff ?? true);

  /// The pages about one record that is given by its number, and the kind it is given as.
  static const _givenAs = {
    'legal.duty': 'obligation',
    'legal.filing': 'filing',
    'legal.document': 'document',
    'legal.letter': 'letter',
    'legal.case': 'case',
    'legal.risk': 'risk',
    'legal.rule': 'rule_version',
  };

  /// Whether [page] can be opened on the record of this number. What an engagement opens one by one
  /// comes with it.
  bool opensRecord(String page, int id) {
    if (!opens(page)) return false;
    final kind = _givenAs[page];

    // Whoever was given the law reads every rule of it.
    return !fromOutside ||
        kind == null ||
        (page == 'legal.rule' && opensWhole('law')) ||
        hasRecord(kind, id);
  }

  /// Whether the record of this kind and number is one their engagement opens. A server of the release
  /// before names none, and refuses by itself.
  bool hasRecord(String kind, int id) {
    final given = engagement?['open_records'];

    return given == null || listOf(mapOf(given)[kind]).contains(id);
  }

  /// Whether a page is in a part they are engaged for, and was not given to them.
  bool isNotGiven(String id) => listOf(engagement?['closed_pages']).contains(id);

  /// The section of a page that stays closed for what is on the screen, or null where it is open. It is
  /// asked before the server is: a section is not asked for in order to be refused.
  ClosedPart? closedPart(String page, String part) {
    if (pages == null) {
      return (askedOfAPartBefore[(page, part)] ?? const []).every(can) ? null : ClosedPart(part);
    }
    final closed = pageOf(page)?.parts.where((one) => one.part == part).firstOrNull;
    final openFor = closed?.openFor;
    final isCovered =
        openFor != null &&
        (onShow?.call() ?? const []).any(
          (companies) => companies.isNotEmpty && openFor.containsAll(companies),
        );

    return isCovered ? null : closed;
  }

  /// The same judged by this app, for a server that does not say it.
  OpenPage? _pageBefore(String id) {
    final asked = askedOfBefore(id);
    if (asked == null || !asked.asks.every(canSomewhere)) return null;
    final isTheirs = !fromOutside || const {'notifications', 'settings'}.contains(id);
    if (!isTheirs && !(engagedFor?.contains(asked.area) ?? false)) return null;
    final part = capabilityOf(id);

    return OpenPage(
      state: partsOff.contains(part) ? OpenPage.off : OpenPage.open,
      resting: partsResting.contains(part),
    );
  }

  /// Whether they may anywhere at all, which is what opens a page. The page says for which company
  /// it stays closed.
  bool canSomewhere(String permission) =>
      can(permission) || (givenFor[permission]?.isNotEmpty ?? false);

  /// `/auth/me` answers `{user, server_time, demo_mode}`, and `/auth/login` answers
  /// `{token, user, ...}`. Both wrap the person under `user`; reading only `data` or the
  /// body root found no `id` at all and threw before the first screen could draw, so the
  /// app could not get past sign-in against a real server.
  factory SessionUser.from(Map<String, dynamic> body, {List<Set<int>> Function()? onShow}) {
    final user = mapOrNull(body['user']) ?? mapOrNull(body['data']) ?? body;
    final security = mapOf(user['security']);
    return SessionUser(
      // Read, not asserted. `user['id'] as int` threw a `_TypeError` — which is not an
      // `ApiException`, and `ApiException` is the only failure `AuthController` catches — for
      // any answer that omitted the field or sent it as a string, so one such answer escaped
      // `bootstrap()` and left the splash spinner as the app's last state. An identity cannot
      // be invented, so a payload that names nobody is still a refusal; it is now the refusal
      // this layer declares. See test/contract_check_test.dart.
      id: idOf(user['id']),
      name: '${user['name']}',
      email: user['email'] as String?,
      username: user['username'] as String?,
      signInIdentifier: user['sign_in_identifier'] as String?,
      permissions: ((user['permissions'] as List?) ?? const []).map((p) => '$p').toSet(),
      givenFor: {
        for (final MapEntry(:key, :value) in mapOf(user['company_permissions']).entries)
          key: {for (final id in listOf(value)) idOf(id)},
      },
      givenAt: {
        for (final MapEntry(:key, :value) in mapOf(user['entity_permissions']).entries)
          key: {for (final id in listOf(value)) idOf(id)},
      },
      onShow: onShow,
      companies: ((user['companies'] as List?) ?? const [])
          .whereType<Map>()
          .map((c) => Company.from(c.cast<String, dynamic>()))
          .toList(),
      selectedCompanyIds: ((user['selected_company_ids'] as List?) ?? const [])
          .whereType<int>()
          .toList(),
      companiesKeptTwice: [
        for (final pair in listOf(user['companies_kept_twice']).map(mapOf))
          (one: idOf(pair['company_id']), other: idOf(pair['other_company_id'])),
      ],
      mustChangePassword: security['must_change_password'] == true,
      twoFactorEnabled: security['two_factor_enabled'] == true,
      recoveryCodesLeft: (security['recovery_codes_left'] as num?)?.toInt(),
      passwordMinLength: (mapOf(security['password_policy'])['min_length'] as num?)?.toInt() ?? 4,
      // The account's language lives under `preferences`, which is where the server puts it.
      locale: (mapOf(user['preferences'])['locale'] ?? user['locale']) as String?,
      roleName: mapOf(user['role'])['name'] as String?,
      roleNameAr: mapOf(user['role'])['name_ar'] as String?,
      partsOff: [for (final part in listOf(user['legal_parts_off'])) '$part'],
      partsResting: [for (final part in listOf(user['legal_parts_resting'])) '$part'],
      // Without a page of theirs PHP writes an empty list. A server of the release before writes none.
      pages: user.containsKey('pages')
          ? {
              for (final MapEntry(:key, :value) in mapOf(user['pages']).entries)
                key: OpenPage.from(mapOf(value)),
            }
          : null,
      authority: user['authority'] as String?,
      isOwner: user['is_owner'] == true,
      legalWaiting: (user['legal_waiting'] as num?)?.toInt(),
      reportingCurrency: mapOf(user['preferences'])['reporting_currency'] as String?,
      fromOutside: user['from_outside'] == true,
      engagements: [
        for (final row in listOf(user['engagements']).whereType<Map<dynamic, dynamic>>())
          row.cast<String, dynamic>(),
      ],
    ).under(null);
  }
}

/// One answer from the global search box.
///
/// No money on it, on purpose: the API does not send an amount with a search hit, and the
/// phone must not invent one. A hit is enough to recognise a record and open it; the figure
/// belongs on the screen that guards it.
class SearchHit {
  const SearchHit({
    required this.id,
    required this.identity,
    required this.title,
    this.subtitle,
    this.date,
    this.status,
    this.companyId,
    this.link,
  });

  final int id;

  /// The same id as the server sent it, as text.
  ///
  /// A hit on an order, an invoice, a product or a purchase order is a row id and a number.
  /// A hit on a customer or a supplier is a counterparty identity —
  /// `"<connectionId>:<odooId>"` — because two connected Odoo accounts both number their
  /// partners from 1. Both arrive in the same `id` field, so the kind decides which of these
  /// two readings is the right one, and [id] is nought for a hit that is not a number.
  final String identity;

  final String title;
  final String? subtitle;
  final String? date;
  final String? status;
  final int? companyId;

  /// Where the server says the record opens. Sent for a legal record, whose register is a page about
  /// one legal entity and not a list with a page behind each row.
  final String? link;

  static SearchHit from(Map<String, dynamic> row) => SearchHit(
    id: row['id'] is int ? row['id'] as int : int.tryParse('${row['id']}') ?? 0,
    identity: row['id'] == null ? '' : '${row['id']}',
    title: '${row['title'] ?? ''}',
    subtitle: row['subtitle'] as String?,
    date: row['date'] as String?,
    status: row['status'] as String?,
    companyId: row['company_id'] as int?,
    link: row['to'] as String?,
  );
}

/// The hits of one kind, and how many there were in total.
///
/// [total] is the count in the mirror, not the length of [hits]: the server returns the first
/// few of each kind, and a reader who sees "Orders 3" against three rows knows they are
/// looking at all of them, while "Orders 48" tells them to narrow the term.
class SearchGroup {
  const SearchGroup({
    required this.type,
    required this.route,
    required this.total,
    required this.hits,
    this.label,
  });

  final String type;
  final String route;

  /// What the server calls the kind, `{en, ar}`, where no word of this app does.
  final ({String en, String ar})? label;
  final int total;
  final List<SearchHit> hits;

  bool get isComplete => hits.length >= total;

  static SearchGroup from(Map<String, dynamic> row) => SearchGroup(
    type: '${row['type'] ?? ''}',
    route: '${row['route'] ?? ''}',
    label: row['label'] == null
        ? null
        : (en: '${row['label']}', ar: '${row['label_ar'] ?? row['label']}'),
    total: row['total'] as int? ?? 0,
    hits: ((row['results'] as List?) ?? const [])
        .whereType<Map>()
        .map((hit) => SearchHit.from(hit.cast<String, dynamic>()))
        .toList(),
  );
}

/// A kind that was not searched, and why.
///
/// The reason is the server's word, not the phone's guess: today it is always
/// `not_permitted`, and a second reason added later must not silently read as that one.
class SearchSkip {
  const SearchSkip({required this.type, required this.reason});

  final String type;
  final String reason;

  static SearchSkip from(Map<String, dynamic> row) =>
      SearchSkip(type: '${row['type'] ?? ''}', reason: '${row['reason'] ?? ''}');
}

/// A page that only the server has a name for: where it is, what it is called and what it stands under.
typedef PageHit = ({String to, String title, String? within});

/// A whole answer: what was found, and what was not looked at.
///
/// [skipped] carries the kinds this reader has no permission to open. They were never
/// queried, and naming them is the difference between "you may not see customers" and the
/// silent gap that reads as "there is no customer by that name".
class SearchAnswer {
  const SearchAnswer({
    required this.groups,
    required this.searched,
    required this.skipped,
    this.pages = const [],
  });

  /// The pages called by the words, which come before the records.
  final List<PageHit> pages;

  final List<SearchGroup> groups;
  final List<String> searched;
  final List<SearchSkip> skipped;

  bool get isEmpty => groups.isEmpty;

  static SearchAnswer from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);

    return SearchAnswer(
      pages: [
        for (final page in ((data['pages'] as List?) ?? const []).whereType<Map>())
          (to: '${page['to']}', title: '${page['title']}', within: page['within'] as String?),
      ],
      groups: ((data['groups'] as List?) ?? const [])
          .whereType<Map>()
          .map((group) => SearchGroup.from(group.cast<String, dynamic>()))
          .toList(),
      searched: ((meta['searched'] as List?) ?? const []).map((t) => '$t').toList(),
      // `{type, reason}` objects, not bare strings: the reason is part of the answer.
      skipped: ((meta['skipped'] as List?) ?? const [])
          .whereType<Map>()
          .map((row) => SearchSkip.from(row.cast<String, dynamic>()))
          .toList(),
    );
  }
}

/// One batch of stock and how long it has left.
///
/// [daysRemaining] is signed on purpose. A negative value is stock that passed its date and
/// is still on a shelf somewhere, which is exactly the case worth seeing; clamping it to
/// zero would turn the only urgent row on the screen into an ordinary one.
class LotRow {
  const LotRow({
    required this.id,
    required this.lot,
    required this.quantity,
    this.product,
    this.sku,
    this.expiryDate,
    this.daysRemaining,
    this.removalDate,
    this.companyId,
  });

  final int id;
  final String lot;
  final String quantity;
  final String? product;
  final String? sku;
  final DateTime? expiryDate;
  final int? daysRemaining;
  final DateTime? removalDate;
  final int? companyId;

  bool get expired => daysRemaining != null && daysRemaining! < 0;

  factory LotRow.from(Map<String, dynamic> map) {
    final product = mapOrNull(map['product']);

    return LotRow(
      id: map['id'] as int,
      lot: '${map['lot'] ?? ''}',
      quantity: '${map['quantity'] ?? '0'}',
      product: product?['name'] as String?,
      sku: product?['sku'] as String?,
      expiryDate: DateTime.tryParse('${map['expiry_date'] ?? ''}'),
      daysRemaining: map['days_remaining'] as int?,
      removalDate: DateTime.tryParse('${map['removal_date'] ?? ''}'),
      companyId: map['company_id'] as int?,
    );
  }
}
