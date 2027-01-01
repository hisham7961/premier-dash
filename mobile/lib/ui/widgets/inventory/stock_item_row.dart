/// One item in the stock list: whose it is, how much there is, and — on opening — where.
///
/// This is the row the owner's note asks for. Four things were missing from the quant list and
/// three of them are here:
///
///  - **Whose stock this is.** The company's name stands on the quiet line wherever the reading
///    spans several, by the rule every list in this app asks ([companyRowWord]).
///  - **What the number means.** The figure is the one the list is ordered by, and what is free to
///    use, or on hand, stands under it in words. The full definitions are in the panel below, bound
///    to the server's own registry ids.
///  - **Where it is.** One bar cut by warehouse, each in the hue its shelf has at the head of the page, what is
///    reserved of it hatched. The row opens into [ItemPlaces].
///
/// The twin of the web's `components/inventory/StockItemRow.vue`.
///
/// ## Why the row expands rather than pushing a page
///
/// "وين وكم باقي" is a question about THIS item while reading a list of items. A page per item
/// would answer it one product at a time and lose the comparison, which is what the list is
/// for. Opening in place keeps both — and because the whole page's breakdown arrives in the
/// same response, opening a row is not a request: a reader can open five in a second and the
/// phone does not go and fetch five times.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/stock_items.dart';
import '../../../state/app_state.dart' show FiltersController;
import '../company_chip.dart';
import '../primitives.dart' show isolated;
import '../../kit/kit.dart';
import 'item_places.dart';
import 'places.dart';

class StockItemRow extends StatelessWidget {
  const StockItemRow({
    super.key,
    required this.item,
    this.meta,
    this.filters,
    this.order = const [],
    this.byFree = false,
    this.isInOne = false,
  });

  final StockItem item;
  final Map<String, dynamic>? meta;

  /// The reader's grant and current selection, for the company's name. Null where the screen
  /// holding this row was given no filter controller; no company is named then.
  final FiltersController? filters;

  /// The warehouses in view, in the order their hues are given out ([hueOfPlace]).
  final List<int> order;

  /// Whether the list is ordered by what is free to use: then that is the figure of the row.
  final bool byFree;

  /// Whether the list is of one warehouse: then a bar would say the same in every row.
  final bool isInOne;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final onHand = ItemPlaces.quantity(formats, item.onHand);
    final free = ItemPlaces.quantity(formats, item.freeToUse);

    return FoldRow(
      name: item.product.isEmpty ? '—' : item.product,
      about: formats.facts([
        if (item.sku?.isNotEmpty ?? false) isolated(item.sku!),
        ?item.unit,
        if (filters case final controller?) ?companyRowWord(controller, item.companyId),
        // Counted from the payload, including the place whose warehouse the mirror could not name: a row promising
        // two warehouses and opening on three lines would be the breakdown contradicting its own summary.
        if (item.places.length != 1)
          strings('stock.placesCount', {'n': formats.count(item.places.length)}),
      ]),
      state: item.hasUnplacedStock
          ? NewsMark(strings('stock.someUnplaced'), news: News.watch)
          : null,
      figureText: byFree ? free : onHand,
      under: free == onHand
          ? null
          : byFree
          ? strings('stock.onHandIs', {'n': onHand})
          : strings('stock.freeIs', {'n': free}),
      beneath: isInOne ? null : _HeldWhere(item, order: order),
      within: (context) => ItemPlaces(item: item, meta: meta, order: order),
    );
  }
}

/// The whole of one item as one bar, cut where one warehouse ends and the next begins.
class _HeldWhere extends StatelessWidget {
  const _HeldWhere(this.item, {required this.order});

  final StockItem item;
  final List<int> order;

  @override
  Widget build(BuildContext context) {
    // How long each part is, and never a figure: the quantities themselves stay as the server wrote them.
    final parts = [
      for (final place in placesOf(item))
        if (shareOf(place.onHand, item.onHand) case final share when share > 0) (place, share),
    ];
    if (parts.isEmpty) return const SizedBox.shrink();

    // What it draws is told in words by the row and by what lies in it.
    return ExcludeSemantics(
      child: SizedBox(
        height: Space.two,
        child: Row(
          spacing: 2,
          children: [
            for (final (place, share) in parts)
              Expanded(
                flex: share.round().clamp(2, 100),
                child: _Part(
                  hueOfPlace(place.warehouseId, order)(context.hues),
                  reserved: shareOf(place.reserved, place.onHand).round(),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _Part extends StatelessWidget {
  const _Part(this.hue, {required this.reserved});

  final HueStep hue;

  /// Of a hundred.
  final int reserved;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(Corner.mark),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (reserved < 100)
          Expanded(
            flex: 100 - reserved,
            child: ColoredBox(color: hue.hue),
          ),
        if (reserved > 0)
          Expanded(
            flex: reserved,
            child: Hatched(step: 4, color: hue.hue),
          ),
      ],
    ),
  );
}
