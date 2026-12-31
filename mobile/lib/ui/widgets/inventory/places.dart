/// Reading an item's places — the arithmetic-free half of the stock breakdown.
///
/// The twin of `backend/resources/js/components/inventory/places.js`, and held to the same
/// rule: every figure on the breakdown is the server's own decimal string, printed as it
/// arrived. What is computed here is the width of a bar and the wording around it, which is
/// presentation. A quantity is `numeric(20,6)` in the mirror, and `40.5 + 12.25` worked out on
/// a phone is a figure nobody can reconcile against Odoo — `core/money.dart` says the same
/// thing about money and this is its counterpart for quantities. Nothing in this file, and
/// nothing in the widgets that use it, adds a quantity up.
///
/// ## Why absence has its own vocabulary
///
/// Two different nothings reach these functions and they must not read alike:
///
///  - **A warehouse that is not listed.** Odoo writes no `stock.quant` for a product that has
///    never been in a location and deletes the quant when the last unit leaves, so a warehouse
///    absent from an item's places is the mirror having nothing to say about it. It is NOT
///    zero stock, and nothing here invents a row for it: [placesOf] returns exactly what the
///    server sent, and there is deliberately no function that pads it out against a warehouse
///    list.
///  - **A place whose warehouse the mirror could not name.** The quant exists, the stock is
///    real, and its branch is unknown. `StockPlace.isUnplaced` finds it so the screen can say
///    so, because the alternative — dropping it — is what
///    `Quality\Checks\MissingWarehouseMappings` calls "the quiet kind of wrong": the company
///    total counts it and every per-warehouse figure does not.
library;

import '../../../models/stock_items.dart';
import '../../../theme/app_theme.dart';

/// The places the server sent for an item, and never one more.
List<StockPlace> placesOf(StockItem item) => item.places;

/// A stable key for a place inside a list of them.
///
/// The unplaced bucket has no id to be keyed by and there is at most one of it per item, so it
/// is keyed by what it is.
String placeKey(StockPlace place) => place.isUnplaced ? 'unplaced' : 'w${place.warehouseId}';

/// How wide a place's bar should be, as a percentage of the item's total.
///
/// Presentation only, and defensive on purpose: a decimal string, a null, an empty string and
/// a total of nought all have to produce a bar rather than a NaN, which `ProgressBar` would
/// clamp into a bar of zero width — the one reading this breakdown must never offer by
/// accident, since "none of it is here" is a claim about stock.
///
/// A negative holding — a stock correction posted against one branch — gets no bar at all. A
/// bar cannot be drawn backwards, and clamping it to a sliver would read as "a little in
/// stock" for a figure the row prints as negative beside it.
///
/// `double.tryParse` is the one place a quantity meets a float in this feature, and it is
/// confined to the bar: the width of a few pixels of paint does not have to be exact, and the
/// figure beside it is never derived from this.
double shareOf(String? value, String? total) {
  final part = double.tryParse(value ?? '');
  final whole = double.tryParse(total ?? '');

  if (part == null || whole == null) return 0;
  if (!part.isFinite || !whole.isFinite || whole <= 0 || part <= 0) return 0;

  // At least a hairline, so a real holding is never invisible, and never past full.
  return ((part / whole) * 100).clamp(1, 100).roundToDouble();
}

/// "Held in 2 of 7 warehouses" — or nothing at all.
///
/// Null rather than a guess whenever the payload does not carry `warehouses_in_scope`: the
/// fallback a caller would reach for is the number of places, and "held in 2 of 2" is a claim
/// that the breakdown is exhaustive — exactly the claim that cannot be made from the places
/// alone. An older response, or one from a surface that does not publish the count, says
/// nothing.
({int named, int total})? coverage(StockItem item, Map<String, dynamic>? meta) {
  final total = (meta?['warehouses_in_scope'] as num?)?.toInt();
  if (total == null || total <= 0) return null;

  final named = item.places.where((place) => !place.isUnplaced).length;

  return (named: named, total: total);
}

/// Whether a place's locations are worth showing under it.
///
/// One location under a warehouse repeats the line above it with a longer name; two or more
/// are the answer to "where in the store". The unplaced bucket has no location to show either,
/// since what is unknown about it is exactly where it is.
bool hasUsefulLocations(StockPlace place) =>
    place.locations.length > 1 ||
    (place.locations.length == 1 && (place.locations.first.name?.isNotEmpty ?? false));

/// The registry ids the server names for its three quantities, in reading order.
///
/// Read off `meta.figures` rather than written here, so the explanation under a panel is bound
/// to the figures above it: `GET /inventory/by-item` maps `on_hand`, `reserved` and
/// `free_to_use` onto the ids the query engine computes from, and a disclosure listing ids of
/// its own would be this client's opinion about what it is showing. A payload that does not
/// carry them — an older response — yields an empty list, and the hint then draws nothing
/// rather than a guessed explanation.
List<String> figureKeys(Map<String, dynamic>? meta) {
  final named = (meta?['figures'] as Map?)?.cast<String, dynamic>();
  if (named == null) return const [];

  return [
    named['on_hand'],
    named['reserved'],
    named['free_to_use'],
  ].whereType<String>().where((key) => key.isNotEmpty).toList();
}

/// The hue a warehouse has on its shelf and in every row that lies in it, by its place among [order]: the first five are
/// told apart, the others and what lies nowhere known share the grey of the rest.
HueStep Function(Spectrum hues) hueOfPlace(int? warehouse, List<int> order) =>
    switch (warehouse == null
    ? -1
    : order.isEmpty
    ? 0
    : order.indexOf(warehouse)) {
      0 => (hues) => hues.amber,
      1 => (hues) => hues.teal,
      2 => (hues) => hues.sky,
      3 => (hues) => hues.orchid,
      4 => (hues) => hues.violet,
      _ => (hues) => hues.mute,
    };
