/// One item in the stock list: whose it is, how much there is, and — on opening — where.
///
/// This is the row the owner's note asks for. Four things were missing from the quant list and
/// three of them are here:
///
///  - **Whose stock this is.** `CompanyChip` carries the company's name in the colour the
///    owner chose for it, so a reading that spans several companies says whose each figure is
///    instead of leaving two identically named products looking like duplicates of one
///    another. The decision of whether to draw it at all is `companyRowChip`'s, which every
///    list in this app asks, rather than this row's own reading of the page.
///  - **What the number means.** The headline is on hand, and free to use sits beside it in
///    words, because the two are different answers and a bare figure cannot say which it is.
///    The full definitions are in the panel below, bound to the server's own registry ids.
///  - **Where it is.** The row opens into [ItemPlaces].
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
///
/// An `ExpansionTile` rather than a managed open flag, which is the precedent
/// `definitions_screen.dart` and `data_quality_screen.dart` already set: the disclosure
/// affordance, the keyboard behaviour and the screen-reader semantics are the framework's, and
/// a container with a tap handler reimplements all three badly.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/stock_items.dart';
import '../../../state/app_state.dart' show FiltersController;
import '../../../theme/app_theme.dart';
import '../company_chip.dart';
import '../primitives.dart';
import 'item_places.dart';

class StockItemRow extends StatelessWidget {
  const StockItemRow({super.key, required this.item, this.meta, this.filters});

  final StockItem item;
  final Map<String, dynamic>? meta;

  /// The reader's grant and current selection, for the company label. Null where the screen
  /// holding this row was given no filter controller; no chip is drawn then, and the row reads
  /// as it did before the label existed. See the handoff in this cluster's report.
  final FiltersController? filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final value = item.value;

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ExpansionTile(
        shape: const Border(),
        collapsedShape: const Border(),
        // Stretched, not centred: an `ExpansionTile` centres its children by default, which
        // would set the panel's bars adrift in the middle of a card they are meant to span.
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        tilePadding: const EdgeInsets.symmetric(horizontal: 14),
        childrenPadding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
        title: Text(
          item.product.isEmpty ? '—' : item.product,
          // A product's name is the business's own text, laid out the way it was typed, so an
          // English name in an Arabic list is not trimmed from the wrong end.
          textAlign: readersEdge(context),
          textDirection: directionOf(item.product),
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
          style: theme.textTheme.titleSmall,
        ),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  // The company first. A `Row` and not a `Wrap`: the chip has a ceiling of its
                  // own and the code takes what is left, so a long SKU ellipsises instead of
                  // pushing the chip off the card.
                  if (filters case final controller?) ...companyRowChip(controller, item.companyId),
                  if (item.sku?.isNotEmpty ?? false)
                    Expanded(
                      child: Text(
                        item.sku!,
                        textDirection: TextDirection.ltr,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 6),
              // The two figures that are confused with one another, each under its own name.
              // A `Wrap`, not a `Row` with a `Spacer`: four digits of stock beside eight of
              // valuation is wider than a handset, and a `Row` answers that by clipping the
              // end of the line — a clipped figure is not a smaller figure, it is a different
              // one.
              Wrap(
                spacing: Space.two,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  _Figure(
                    label: strings('stock.onHand'),
                    value: ItemPlaces.quantity(formats, item.onHand),
                    unit: item.unit,
                    emphasis: true,
                  ),
                  _Figure(
                    label: strings('stock.freeToUse'),
                    value: ItemPlaces.quantity(formats, item.freeToUse),
                  ),
                  // What the stock is worth, where the reader may be told and the server could
                  // say. `unavailable_reason` is printed rather than a zero: stock Odoo never
                  // priced, or priced in two currencies, is not stock worth nothing.
                  if (value != null)
                    value.isAvailable
                        ? _Figure.money(
                            label: strings('kpi.stock_value'),
                            child: MoneyText(
                              value.amount,
                              currency: value.currency,
                              decimals: moneyDecimals([value.currencyDecimals]),
                              style: theme.textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
                            ),
                          )
                        : _Figure(
                            label: strings('kpi.stock_value'),
                            value: strings.or(
                              'stock.value.${value.unavailableReason}',
                              strings('stock.valueHidden'),
                            ),
                            muted: true,
                          ),
                ],
              ),
              // A value that IS a figure and is also short by the records Odoo did not price.
              // Said beside it, because a total that silently omits part of its subject reads
              // as whole — the same reason the two refusals above are words and not a zero.
              if (value != null && value.isAvailable && value.rowsWithoutValue > 0)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    strings.plural('stock.valuePartial', value.rowsWithoutValue),
                    style: theme.textTheme.bodySmall?.copyWith(
                      fontSize: TypeStep.zero,
                      color: colors.warning,
                    ),
                  ),
                ),
              const SizedBox(height: 6),
              Row(
                children: [
                  if (item.hasUnplacedStock) ...[
                    StatusChip(strings('stock.someUnplaced'), tone: colors.warning),
                    const SizedBox(width: 8),
                  ],
                  Expanded(
                    child: Text(
                      // Counted from the payload, including the place whose warehouse the
                      // mirror could not name: a row promising two warehouses and opening on
                      // three lines would be the breakdown contradicting its own summary.
                      strings('stock.placesCount', {'n': formats.count(item.places.length)}),
                      style: theme.textTheme.bodySmall?.copyWith(
                        fontSize: TypeStep.zero,
                        color: colors.subtle,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        children: [ItemPlaces(item: item, meta: meta)],
      ),
    );
  }
}

/// A figure with its name above it: the shape the summary line is read in.
class _Figure extends StatelessWidget {
  const _Figure({
    required this.label,
    required this.value,
    this.unit,
    this.emphasis = false,
    this.muted = false,
  }) : child = null;

  const _Figure.money({required this.label, required this.child})
    : value = null,
      unit = null,
      emphasis = false,
      muted = false;

  final String label;
  final String? value;
  final String? unit;
  final bool emphasis;
  final bool muted;

  /// A money widget in place of a plain figure, so an amount keeps its currency and the
  /// precision the server stated for it rather than being formatted here.
  final Widget? child;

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
        if (child case final widget?)
          widget
        else
          Row(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.baseline,
            textBaseline: TextBaseline.alphabetic,
            children: [
              Text(
                value!,
                // A figure is set left to right whichever way the line runs, with tabular
                // digits so a column of them lines up.
                textDirection: muted ? directionOf(value!) : TextDirection.ltr,
                style: (emphasis ? theme.textTheme.bodyLarge : theme.textTheme.bodyMedium)
                    ?.copyWith(
                      fontSize: emphasis ? 15 : 13.5,
                      fontWeight: emphasis ? FontWeight.w500 : FontWeight.w500,
                      color: muted ? colors.subtle : null,
                      fontFeatures: muted ? null : const [FontFeature.tabularFigures()],
                    ),
              ),
              if (unit != null) ...[
                const SizedBox(width: 4),
                Text(
                  unit!,
                  textDirection: directionOf(unit!),
                  style: theme.textTheme.bodySmall?.copyWith(
                    fontSize: TypeStep.zero,
                    color: colors.subtle,
                  ),
                ),
              ],
            ],
          ),
      ],
    );
  }
}
