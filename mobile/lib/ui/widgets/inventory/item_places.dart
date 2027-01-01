/// Where one item's stock is, and how much is left in each place.
///
/// The owner's note, in his own words: *"المخازن والمجموع من الصنف. طريقة ظهور البيانات كأنها
/// جامدة وحادة — لازم يكون عارفين هذا الصنف وين وكم باقي."* The quant list answered that only
/// by being scrolled and added up by eye, and a page boundary in the middle of a product made
/// even that wrong.
///
/// So this is the item's own panel: every warehouse it is held in, in the hue
/// it has in the bar of the row, and the shelves inside it beneath that. The bar is an aid and never the figure —
/// `docs/DESIGN_SYSTEM.md` makes that the rule for every meter in this product, and here it is
/// also a correctness matter: the number printed is the server's own decimal string and the
/// bar is an integer percentage that cannot be mistaken for it.
///
/// The twin of the web's `components/inventory/ItemPlaces.vue`, built to the same decisions.
///
/// ## Three figures, each said rather than implied
///
/// On hand, reserved and free to use are three different answers, and a figure with no
/// statement of which of the three it is was the owner's second complaint. Each is labelled
/// here, and the panel carries the hint bound to the registry ids the server names in
/// `meta.figures` — so the definition a reader opens is the one the query engine computes
/// from, not prose written on the phone.
///
/// ## Absence
///
/// A warehouse this item is not listed under holds no stock position in the mirror. That is
/// not the same claim as "zero on the shelf", so no row is drawn for it. What the panel does
/// instead is say how many of the reader's warehouses it IS naming, so the breakdown cannot be
/// read as exhaustive when it is not. A place whose warehouse the mirror could not resolve is
/// the opposite case — real stock, unknown branch — and it is shown, named as unplaced,
/// because dropping it would make the parts stop adding to the whole.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/stock_items.dart';
import '../../kit/kit.dart';
import '../metric_hint.dart';
import '../primitives.dart' show isolated;
import 'places.dart';

class ItemPlaces extends StatelessWidget {
  const ItemPlaces({super.key, required this.item, this.meta, this.order = const []});

  /// One row of `GET /inventory/by-item`.
  final StockItem item;

  /// That response's `meta`, for the warehouse count and the registry ids. Null where a caller
  /// holds no meta, and the panel then simply says less rather than guessing.
  final Map<String, dynamic>? meta;

  /// The warehouses in view, in the order their hues are given out ([hueOfPlace]).
  final List<int> order;

  /// A quantity as the server wrote it: to two places, and with none where it has none.
  ///
  /// Through [Decimal] and never through a `double`: `quantity` is `numeric(20,6)` and the
  /// panel's whole purpose is that the places beneath a total reconcile against it and against
  /// Odoo.
  static String quantity(Formats formats, String? value) {
    final written = formats.decimal(Decimal.tryParse(value), places: 2);

    return written.contains('.')
        ? written.replaceFirst(RegExp(r'0+$'), '').replaceFirst(RegExp(r'\.$'), '')
        : written;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final held = coverage(item, meta);
    final figures = figureKeys(meta);
    final places = placesOf(item);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    // A row reaches over the whole sheet by itself; what is no row keeps the sides its rows have.
    Widget beside(Widget child) => Padding(
      padding: EdgeInsets.symmetric(horizontal: RowSides.of(context)),
      child: child,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (places.isEmpty)
          // Not an empty state for "no stock": the row only exists because the item has a
          // position, so no places at all means the mirror has no location for any of it.
          // Saying which is the difference between a gap and a figure.
          beside(
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: NewsMark(strings('stock.noPlaces'), news: News.watch),
            ),
          )
        else
          for (final place in places)
            _Place(key: ValueKey(placeKey(place)), place: place, order: order),
        const SizedBox(height: Space.two),
        beside(
          Pairs([
            (strings('stock.onHand'), quantity(formats, item.onHand)),
            (strings('stock.freeToUse'), quantity(formats, item.freeToUse)),
            (strings('stock.reserved'), quantity(formats, item.reserved)),
            // What the stock is worth, where the reader may be told and the server could say. The reason is printed and
            // no nought: stock Odoo never priced, or priced in two currencies, is not stock worth nothing.
            if (item.value case final value?)
              (
                strings('kpi.stock_value'),
                value.isAvailable
                    ? Digits(
                        Decimal.tryParse(value.amount),
                        currency: value.currency,
                        decimals: moneyDecimals([value.currencyDecimals]),
                        style: context.type.titleSmall,
                        mayFold: true,
                      )
                    : strings.or(
                        'stock.value.${value.unavailableReason}',
                        strings('stock.valueHidden'),
                      ),
              ),
          ]),
        ),
        // A value that IS a figure and is also short by the records Odoo did not price: a total that silently omits
        // part of its subject reads as whole.
        if (item.value case final value? when value.isAvailable && value.rowsWithoutValue > 0)
          beside(
            Padding(
              padding: const EdgeInsets.only(top: Space.two),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: NewsMark(
                  strings.plural('stock.valuePartial', value.rowsWithoutValue),
                  news: News.watch,
                ),
              ),
            ),
          ),
        // How much of the breakdown this is. Printed only when the payload says how many
        // warehouses there are; the number of places is not an answer to that question.
        if (held != null)
          beside(
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Text(
                strings('stock.heldInWarehouses', {
                  'named': formats.count(held.named),
                  'total': formats.count(held.total),
                }),
                style: quiet,
              ),
            ),
          ),
        // The registry ids the server named for the three figures above, not a list
        // written here. See `figureKeys`.
        if (figures.isNotEmpty)
          beside(
            Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: Row(
                children: [
                  Flexible(child: Text(strings('stock.whatTheseMean'), style: quiet)),
                  MetricHintGroup(metrics: figures),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

/// One warehouse's holding — or the stock whose warehouse is unknown.
class _Place extends StatelessWidget {
  const _Place({super.key, required this.place, required this.order});

  final StockPlace place;
  final List<int> order;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final unplaced = place.isUnplaced;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    // A place that is all in one shelf names it beside what else is known of it; several are lines of their own.
    final isInOne = place.locations.length == 1;

    return EntryRow(
      lead: HueMark(hueOfPlace(place.warehouseId, order)),
      name: unplaced ? strings('stock.unplaced') : (place.warehouse ?? ''),
      about: formats.facts([
        if (!unplaced && (place.warehouseCode?.isNotEmpty ?? false)) place.warehouseCode!,
        if (isInOne && hasUsefulLocations(place)) isolated(place.locations.first.name!),
        if (Decimal.tryParse(place.reserved)?.isZero == false)
          strings('stock.reservedHere', {'n': ItemPlaces.quantity(formats, place.reserved)}),
        if (place.lotCount > 0) strings('stock.lotsHere', {'n': formats.count(place.lotCount)}),
        if (place.countedAt != null)
          strings('stock.countedOn', {'date': isolated(formats.dayInList(place.countedAt))}),
      ]),
      figureText: ItemPlaces.quantity(formats, place.onHand),
      beneath: !unplaced && (isInOne || !hasUsefulLocations(place))
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                // Why unplaced stock is here at all, said where the reader meets it rather than in a
                // note at the bottom of the screen.
                if (unplaced) Text(strings('stock.unplacedWhy'), style: quiet),
                if (!isInOne && hasUsefulLocations(place))
                  for (final location in place.locations)
                    Row(
                      children: [
                        Expanded(
                          child: NameText(
                            location.name ?? strings('stock.locationUnnamed'),
                            style: quiet,
                          ),
                        ),
                        const SizedBox(width: Space.two),
                        Text(
                          ItemPlaces.quantity(formats, location.onHand),
                          textDirection: TextDirection.ltr,
                          style: quiet,
                        ),
                      ],
                    ),
              ],
            ),
    );
  }
}
