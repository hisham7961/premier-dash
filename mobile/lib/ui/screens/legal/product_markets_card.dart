/// Where one product stands in each market, on the product's own page beside its sales and stock.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/product_files_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/tokens.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';
import 'product_file_screen.dart';
import 'product_markets_screen.dart';
import 'product_trade.dart';

class ProductMarketsCard extends StatefulWidget {
  const ProductMarketsCard({
    super.key,
    required this.auth,
    required this.filters,
    required this.product,
  });

  final AuthController auth;
  final FiltersController filters;
  final int product;

  @override
  State<ProductMarketsCard> createState() => _ProductMarketsCardState();
}

class _ProductMarketsCardState extends State<ProductMarketsCard> {
  final _files = GlobalKey<AsyncSectionState<Json>>();

  /// The page behind it may have changed what stands here.
  Future<void> _open(Widget page) async {
    await openPage<void>(context, page);
    await _files.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (:auth, :filters, :product) = (
      auth: widget.auth,
      filters: widget.filters,
      product: widget.product,
    );

    return Panel(
      title: strings('legal.products.one.markets'),
      rows: [
        AsyncSection<Json>(
          key: _files,
          load: () => ProductFilesRepository(auth.api).product(product),
          rows: 2,
          builder: (context, known) {
            final files = rowsOf(known['files']);
            final sold = soldWithoutLine(strings, mapOf(known['trade'])['countries']);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (sold != null) ...[
                  PanelRow(children: [SaidText((text: sold, tone: Urgency.warning))]),
                  const Divider(),
                ],
                if (files.isEmpty)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                    child: ProseText(
                      strings('legal.products.card.none'),
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                  ),
                for (final (index, file) in files.indexed) ...[
                  if (index > 0) const SizedBox(height: Space.two),
                  MarketRow(
                    file,
                    entity: false,
                    onTap: () => _open(
                      ProductFileScreen(auth: auth, filters: filters, id: idOf(file['id'])),
                    ),
                  ),
                ],
              ],
            );
          },
        ),
      ],
      foot: LinkText(
        strings('legal.products.card.open'),
        onTap: () => _open(ProductMarketsScreen(auth: auth, filters: filters, id: product)),
      ),
    );
  }
}
