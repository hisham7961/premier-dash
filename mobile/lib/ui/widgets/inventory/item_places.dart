/// Where one item's stock is, and how much is left in each place.
///
/// The owner's note, in his own words: *"المخازن والمجموع من الصنف. طريقة ظهور البيانات كأنها
/// جامدة وحادة — لازم يكون عارفين هذا الصنف وين وكم باقي."* The quant list answered that only
/// by being scrolled and added up by eye, and a page boundary in the middle of a product made
/// even that wrong.
///
/// So this is the item's own panel: every warehouse it is held in, with a bar for its share of
/// the total and the shelves inside it beneath that. The bar is an aid and never the figure —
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
import '../../../theme/app_theme.dart';
import '../metric_hint.dart';
import '../primitives.dart';
import 'places.dart';

class ItemPlaces extends StatelessWidget {
  const ItemPlaces({super.key, required this.item, this.meta});

  /// One row of `GET /inventory/by-item`.
  final StockItem item;

  /// That response's `meta`, for the warehouse count and the registry ids. Null where a caller
  /// holds no meta, and the panel then simply says less rather than guessing.
  final Map<String, dynamic>? meta;

  /// A quantity as the server wrote it, to two places.
  ///
  /// Through [Decimal] and never through a `double`: `quantity` is `numeric(20,6)` and the
  /// panel's whole purpose is that the places beneath a total reconcile against it and against
  /// Odoo. Two places because that is what the web prints, so the same holding does not read
  /// as two slightly different numbers on the two surfaces.
  static String quantity(Formats formats, String? value) =>
      formats.decimal(Decimal.tryParse(value), places: 2);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final held = coverage(item, meta);
    final figures = figureKeys(meta);
    final places = placesOf(item);

    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      decoration: BoxDecoration(
        color: colors.subtle.withValues(alpha: 0.06),
        borderRadius: BorderRadius.circular(Corner.inner),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // The item's total, first and largest: it is the figure the places decompose.
          FigureRow(
            start: Row(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Text(
                  quantity(formats, item.onHand),
                  textDirection: TextDirection.ltr,
                  style: theme.textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w500,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
                if (item.unit != null) ...[
                  const SizedBox(width: 6),
                  Text(
                    item.unit!,
                    textDirection: directionOf(item.unit!),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ],
              ],
            ),
            end: Wrap(
              spacing: 16,
              runSpacing: 4,
              children: [
                // On hand is repeated here under its own name, beside the two figures it is
                // confused with. The big number above says how much; this row says which of
                // the three questions it answers.
                _Split(label: strings('stock.onHand'), value: quantity(formats, item.onHand)),
                _Split(label: strings('stock.reserved'), value: quantity(formats, item.reserved)),
                _Split(label: strings('stock.freeToUse'), value: quantity(formats, item.freeToUse)),
              ],
            ),
          ),

          // How much of the breakdown this is. Printed only when the payload says how many
          // warehouses there are; the number of places is not an answer to that question.
          if (held != null) ...[
            const SizedBox(height: 10),
            Text(
              strings('stock.heldInWarehouses', {
                'named': formats.count(held.named),
                'total': formats.count(held.total),
              }),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle, height: 1.6),
            ),
          ],

          const SizedBox(height: 12),

          if (places.isEmpty)
            // Not an empty state for "no stock": the row only exists because the item has a
            // position, so no places at all means the mirror has no location for any of it.
            // Saying which is the difference between a gap and a figure.
            StatusChip(strings('stock.noPlaces'), tone: colors.warning)
          else
            for (final place in places)
              Padding(
                key: ValueKey(placeKey(place)),
                padding: const EdgeInsets.only(bottom: 12),
                child: _Place(item: item, place: place),
              ),

          if (figures.isNotEmpty) ...[
            const Divider(height: 20),
            Row(
              children: [
                Expanded(
                  child: Text(
                    strings('stock.whatTheseMean'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                  ),
                ),
                // The registry ids the server named for the three figures above, not a list
                // written here. See `figureKeys`.
                MetricHintGroup(metrics: figures, size: 16),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// One of the three quantities, with its name above it.
class _Split extends StatelessWidget {
  const _Split({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: theme.textTheme.labelSmall?.copyWith(color: colors.muted)),
        const SizedBox(height: 1),
        Text(
          value,
          textDirection: TextDirection.ltr,
          style: theme.textTheme.bodyMedium?.copyWith(
            fontWeight: FontWeight.w500,
            fontFeatures: const [FontFeature.tabularFigures()],
          ),
        ),
      ],
    );
  }
}

/// One warehouse's holding — or the stock whose warehouse is unknown.
class _Place extends StatelessWidget {
  const _Place({required this.item, required this.place});

  final StockItem item;
  final StockPlace place;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final unplaced = place.isUnplaced;
    final name = unplaced ? strings('stock.unplaced') : (place.warehouse ?? '');

    final notes = [
      if (Decimal.tryParse(place.reserved)?.isZero == false)
        strings('stock.reservedHere', {'n': ItemPlaces.quantity(formats, place.reserved)}),
      if (place.lotCount > 0) strings('stock.lotsHere', {'n': formats.count(place.lotCount)}),
      if (place.countedAt != null)
        strings('stock.countedOn', {'date': isolated(formats.date(place.countedAt))}),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Flexible(
              child: Text(
                name,
                textAlign: readersEdge(context),
                textDirection: directionOf(name),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
              ),
            ),
            if (!unplaced && (place.warehouseCode?.isNotEmpty ?? false)) ...[
              const SizedBox(width: 6),
              Text(
                place.warehouseCode!,
                textDirection: TextDirection.ltr,
                style: theme.textTheme.bodySmall?.copyWith(
                  fontSize: TypeStep.zero,
                  color: colors.subtle,
                ),
              ),
            ],
            const SizedBox(width: 10),
            Text(
              ItemPlaces.quantity(formats, place.onHand),
              textDirection: TextDirection.ltr,
              style: theme.textTheme.bodyMedium?.copyWith(
                fontWeight: FontWeight.w500,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ],
        ),
        const SizedBox(height: 5),
        ProgressBar(
          percent: shareOf(place.onHand, item.onHand),
          tone: unplaced ? colors.warning : null,
          height: 6,
        ),
        if (notes.isNotEmpty) ...[
          const SizedBox(height: 5),
          FactsLine(
            notes,
            style: theme.textTheme.bodySmall?.copyWith(
              fontSize: TypeStep.zero,
              color: colors.subtle,
            ),
          ),
        ],

        // Why unplaced stock is here at all, said where the reader meets it rather than in a
        // note at the bottom of the screen.
        if (unplaced) ...[
          const SizedBox(height: 4),
          Text(
            strings('stock.unplacedWhy'),
            style: theme.textTheme.bodySmall?.copyWith(
              fontSize: TypeStep.zero,
              height: 1.7,
              color: colors.warning,
            ),
          ),
        ],

        if (hasUsefulLocations(place))
          Padding(
            padding: const EdgeInsetsDirectional.only(start: 12, top: 6),
            child: Column(
              children: [
                for (final location in place.locations)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 2),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            location.name ?? strings('stock.locationUnnamed'),
                            textAlign: readersEdge(context),
                            textDirection: directionOf(location.name ?? ''),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodySmall?.copyWith(
                              fontSize: TypeStep.zero,
                              color: colors.muted,
                            ),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Text(
                          ItemPlaces.quantity(formats, location.onHand),
                          textDirection: TextDirection.ltr,
                          style: theme.textTheme.bodySmall?.copyWith(
                            fontSize: TypeStep.zero,
                            color: colors.muted,
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
