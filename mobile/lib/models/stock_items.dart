/// Where one item's stock sits, and what it adds up to — `GET /api/v1/inventory/by-item`.
///
/// The owner's note of this round, in his own words: *"المخزون مو مبين بأي شركة. الكمية
/// المتوفرة شو هي؟ المخازن والمجموع من الصنف. طريقة ظهور البيانات كأنها جامدة وحادة — لازم
/// يكون عارفين هذا الصنف وين وكم باقي، وهكذا."* The handset answered the last of those by
/// being scrolled: `/inventory/balances` is a list of *quants* — one row per product, location
/// and lot — so "how much of this item is left, and where" meant adding rows up by eye, and a
/// page boundary in the middle of a product made even that wrong.
///
/// The endpoint cluster B built answers at the grain the question is asked at, and this file
/// is the reading of it. Nothing here computes a quantity. Every figure is the server's own
/// decimal string, carried as a string and printed as it arrived: `quantity` is
/// `numeric(20,6)` in the mirror, and a warehouse figure re-derived from a Dart `double` is a
/// warehouse figure the owner cannot reconcile against Odoo. The same rule `core/money.dart`
/// states for money, for the same reason.
///
/// ## Two different nothings, kept apart
///
///  - **A warehouse that is not in [StockItem.places].** Odoo writes no `stock.quant` for a
///    product that has never been in a location, and it deletes the quant when the last unit
///    leaves — so a warehouse missing from an item is the mirror having nothing to say about
///    it. It is NOT zero stock. Nothing in this file pads the list out against a warehouse
///    catalogue, and there is deliberately no constructor that could.
///  - **A place whose warehouse the mirror could not name.** The quant exists, the stock is
///    real, and its branch is unknown: [StockPlace.warehouse] is null and
///    [StockItem.hasUnplacedStock] is the flag a collapsed row needs to say so. Dropping it is
///    what `Quality\Checks\MissingWarehouseMappings` calls "the quiet kind of wrong" — the
///    company total counts it and every per-warehouse figure does not — and it would also stop
///    the parts adding to the whole.
library;

import 'json.dart';

/// One item in one company: its total, and the places it is held in.
class StockItem {
  const StockItem({
    required this.companyId,
    required this.productId,
    required this.product,
    required this.onHand,
    required this.reserved,
    required this.freeToUse,
    required this.storageRecords,
    required this.hasUnplacedStock,
    required this.places,
    this.sku,
    this.unit,
    this.countedAt,
    this.value,
  });

  /// The company every figure on this row belongs to.
  ///
  /// One row is one company even where the same product is held by two of them: the server
  /// groups by (company, product) and does not add a company's stock into another's, because
  /// that sum is not a consolidation. It is also the first of the owner's four complaints —
  /// "المخزون مو مبين بأي شركة" — so it is never inferred from whatever filter is set.
  final int companyId;

  final int productId;
  final String product;
  final String? sku;

  /// The unit the figures are counted in, where the mirror records one for the product.
  ///
  /// Null rather than a guessed "unit": pieces, boxes and cartons read differently, and the
  /// unit is half of what "الكمية المتوفرة شو هي؟" is asking. Safe at this grain only — one
  /// product has one default unit in Odoo, so one item's quants add pieces to pieces — which
  /// is why nothing in this app totals a column of these.
  final String? unit;

  /// On hand: everything on the shelf, BEFORE anything reserved against an order comes off.
  final String onHand;

  /// Reserved against orders that have not shipped.
  final String reserved;

  /// On hand less reserved — what is actually free to use. A different figure from [onHand],
  /// and the one the owner's question conflated them with.
  final String freeToUse;

  /// How many storage records the item has, which is NOT how many warehouses hold it: one
  /// warehouse can carry an item on two shelves, or two lots on one shelf. The number of
  /// warehouses is [places], counted there.
  final int storageRecords;

  /// Whether some of this item sits where the mirror cannot name a warehouse. The place
  /// itself is in [places] with a null warehouse; this is what a collapsed row reads.
  final bool hasUnplacedStock;

  final String? countedAt;

  /// Every place the server named, in its order — biggest holding first, unplaced stock last
  /// — and never one more. See the note at the top of this file.
  final List<StockPlace> places;

  /// What the stock is worth, or why that cannot be said. Absent entirely for a reader
  /// without `inventory.view_valuation`.
  final StockItemValue? value;

  factory StockItem.from(Map<String, dynamic> map) {
    final product = mapOf(map['product']);
    final total = mapOf(map['total']);

    return StockItem(
      companyId: idOf(map['company_id']),
      productId: idOf(product['id']),
      product: '${product['name'] ?? ''}',
      sku: product['sku'] as String?,
      unit: map['unit'] as String?,
      // Read as strings, with no fallback to a parsed number anywhere: '0' only where the
      // server itself sent nothing, which this endpoint does not do for a row it has listed.
      onHand: '${total['on_hand'] ?? '0'}',
      reserved: '${total['reserved'] ?? '0'}',
      freeToUse: '${total['free_to_use'] ?? '0'}',
      storageRecords: (map['storage_records'] as num?)?.toInt() ?? 0,
      hasUnplacedStock: map['has_unplaced_stock'] == true,
      countedAt: map['counted_at'] as String?,
      places: listOf(map['places'])
          .whereType<Map>()
          .map((row) => StockPlace.from(row.cast<String, dynamic>()))
          .toList(),
      // `containsKey`, not a null check: the key is absent for a reader who may not see
      // valuation, and present-but-withheld for one who may and whose stock Odoo never
      // priced. The two read differently on screen and must not collapse into one here.
      value: map.containsKey('value') ? StockItemValue.from(mapOf(map['value'])) : null,
    );
  }
}

/// One warehouse's holding of an item — or the stock whose warehouse is unknown.
class StockPlace {
  const StockPlace({
    required this.onHand,
    required this.reserved,
    required this.freeToUse,
    required this.lotCount,
    required this.locations,
    this.warehouseId,
    this.warehouse,
    this.warehouseCode,
    this.countedAt,
  });

  /// Null for the one place per item that the mirror could not resolve a warehouse for. The
  /// screen says so in words; it is not drawn as a warehouse called nothing.
  final int? warehouseId;
  final String? warehouse;
  final String? warehouseCode;

  final String onHand;
  final String reserved;
  final String freeToUse;
  final int lotCount;
  final String? countedAt;

  /// The shelves inside this warehouse, each with its own share of the figure above. The
  /// warehouse's figure IS the sum of these — the server folds them up with exact decimal
  /// arithmetic rather than aggregating twice — so opening a warehouse cannot show children
  /// that add to something else.
  final List<StockLocation> locations;

  /// True where the mirror could not say which warehouse this stock is in.
  bool get isUnplaced => warehouseId == null;

  factory StockPlace.from(Map<String, dynamic> map) {
    final warehouse = mapOrNull(map['warehouse']);

    return StockPlace(
      warehouseId: (warehouse?['id'] as num?)?.toInt(),
      warehouse: warehouse?['name'] as String?,
      warehouseCode: warehouse?['code'] as String?,
      onHand: '${map['on_hand'] ?? '0'}',
      reserved: '${map['reserved'] ?? '0'}',
      freeToUse: '${map['free_to_use'] ?? '0'}',
      lotCount: (map['lot_count'] as num?)?.toInt() ?? 0,
      countedAt: map['counted_at'] as String?,
      locations: listOf(map['locations'])
          .whereType<Map>()
          .map((row) => StockLocation.from(row.cast<String, dynamic>()))
          .toList(),
    );
  }
}

/// One shelf: the full path Odoo records for it, and what is on it.
class StockLocation {
  const StockLocation({
    required this.onHand,
    required this.reserved,
    required this.freeToUse,
    required this.lotCount,
    this.id,
    this.name,
  });

  final int? id;

  /// The complete path — "WH/Stock/Shelf A" — because "Shelf A" on its own says nothing about
  /// where it is. Null where the mirror read the quant before it had the tree to build the
  /// path from, and the screen then says the location is unnamed rather than inventing one.
  final String? name;

  final String onHand;
  final String reserved;
  final String freeToUse;
  final int lotCount;

  factory StockLocation.from(Map<String, dynamic> map) => StockLocation(
    id: (map['id'] as num?)?.toInt(),
    name: map['name'] as String?,
    onHand: '${map['on_hand'] ?? '0'}',
    reserved: '${map['reserved'] ?? '0'}',
    freeToUse: '${map['free_to_use'] ?? '0'}',
    lotCount: (map['lot_count'] as num?)?.toInt() ?? 0,
  );
}

/// What an item's stock is worth, or the named reason it cannot be said.
///
/// Three outcomes, and neither refusal is zero:
///
///  - `not_recorded` — Odoo prices none of these quants. Stock whose worth the platform does
///    not hold is not stock worth nothing.
///  - `mixed_currencies` — the quants were priced in more than one currency. Adding them
///    would be arithmetic across units of account; converting a position is a decision taken
///    at a rate as at a date, which this endpoint does not take.
///  - an amount, with [rowsWithoutValue] beside it where some quants were priced and others
///    were not, because a total that silently omits part of its subject reads as whole.
class StockItemValue {
  const StockItemValue({
    this.amount,
    this.currency,
    this.currencyDecimals,
    this.rowsWithoutValue = 0,
    this.unavailableReason,
  });

  /// The server's own decimal string, never a number. Null when withheld.
  final String? amount;
  final String? currency;

  /// How many decimals that currency takes, as the server states it — namespaced per Odoo
  /// account, because two databases can disagree about a currency's precision. Fed to
  /// `moneyDecimals()`; never a literal.
  final int? currencyDecimals;

  final int rowsWithoutValue;

  /// `not_recorded`, `mixed_currencies`, or `not_permitted` from the response's meta. Null
  /// when there is an amount.
  final String? unavailableReason;

  /// True when there is a figure to print. A reason and an amount are mutually exclusive by
  /// construction on the server, and this reads the amount rather than the reason so a
  /// payload carrying neither is treated as withheld rather than as nought.
  bool get isAvailable => amount != null;

  factory StockItemValue.from(Map<String, dynamic> map) => StockItemValue(
    amount: map['amount']?.toString(),
    currency: map['currency'] as String?,
    currencyDecimals: (map['currency_decimals'] as num?)?.toInt(),
    rowsWithoutValue: (map['rows_without_value'] as num?)?.toInt() ?? 0,
    unavailableReason: map['unavailable_reason'] as String?,
  );
}
