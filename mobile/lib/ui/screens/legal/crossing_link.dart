/// From an invoice to what is recorded about the border it crossed.
///
/// The center lists documents with a party abroad, so this is the way to a sale at home whose goods
/// were sent somewhere else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import 'common_asks.dart' show entitiesInView;
import 'crossing_screen.dart';
import 'market_pieces.dart';

class CrossingLink extends StatefulWidget {
  const CrossingLink({super.key, required this.auth, required this.filters, required this.invoice});

  final AuthController auth;
  final FiltersController filters;
  final Json invoice;

  @override
  State<CrossingLink> createState() => _CrossingLinkState();
}

class _CrossingLinkState extends State<CrossingLink> {
  List<Json> _holders = const [];

  /// Only a posted document has crossed anything.
  @override
  void initState() {
    super.initState();
    if (widget.invoice['state'] == 'posted') _find();
  }

  /// The entities whose books this invoice is in, by a link somebody verified. The invoice reads as
  /// well without them, so a list that does not arrive only leaves the way there out.
  Future<void> _find() async {
    final List<Json> entities;
    try {
      entities = await entitiesInView(widget.auth, widget.filters);
    } on ApiException {
      return;
    }
    if (!mounted) return;

    setState(() {
      _holders = [
        for (final entity in entities)
          if (rowsOf(entity['company_links']).any(
            (link) =>
                link['company_id'] == widget.invoice['company_id'] &&
                link['link_state'] == 'verified',
          ))
            entity,
      ];
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (_holders.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(top: 14),
      child: WaysOn([
        for (final entity in _holders)
          (
            title: _holders.length == 1
                ? strings('legal.crossBorder.supply.fromInvoice')
                : strings('legal.crossBorder.supply.fromInvoiceOf', {
                    'who': named(nameOf(strings, entity)),
                  }),
            figure: null,
            signal: Signal.none,
            page: () => CrossingScreen(
              auth: widget.auth,
              entity: idOf(entity['id']),
              about: 'documents',
              id: idOf(widget.invoice['id']),
            ),
          ),
      ]),
    );
  }
}
