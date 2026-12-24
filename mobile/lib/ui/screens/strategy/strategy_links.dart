/// Where a link into the strategic center opens on this phone: from a notice, a hit of the search, a
/// card of the control tower, a task or a view somebody kept.
///
/// An address names whose page it is (`?entity=7`, or `?entities=3,7` for several beside one another)
/// and what it is narrowed to. It is no permission: which companies are open is asked again before
/// anything is drawn, and the server decides at every request. What else stands in its question, a tab or
/// a record, reaches the page beside what its address leaves open.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import '../../widgets/states.dart' show SectionedPage;
import '../legal/legal_links.dart';
import 'strategy_modules.dart';

/// Opens the page an address leads to, and is done when the reader has come back from it. Null where
/// this app has no such page or it is not the reader's, so the caller draws no tap target at all.
Future<void> Function()? strategyLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme || !'${address.path}/'.startsWith('/strategy/')) {
    return null;
  }

  // The center by itself is the first page of it that is theirs, as long as no page stands there.
  final way = address.path.replaceAll('/', '') == 'strategy' ? wayIntoStrategy(auth.user) : null;
  final found =
      strategyPageAt(address.path) ??
      (way == null ? null : (module: way, at: const <String, String>{}));
  if (found == null || !auth.opensPage(found.module.page)) return null;

  final view = filters.strategy;
  final entity = int.tryParse(address.queryParameters['entity'] ?? '');

  Future<void> open() {
    // Before the page is built, so that it never opens on another company first.
    view.askAgain();
    view.readAddress(address);
    _takeWhatIsTheApps(filters, address.queryParameters);

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) =>
            found.module.opens(auth, filters, {...address.queryParameters, ...found.at}),
      ),
    );
  }

  // Out of a list of several companies only what the link opens is of the one it names.
  return entity != null && view.group.isNotEmpty ? () => view.reading(entity, open) : open;
}

/// The same for something to press on a page of the center, wherever in the app it leads. What was changed
/// on the page that opens can be what this one shows, so this one asks again once its reader is back.
VoidCallback? centerTap(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final open = legalLink(context, link, auth: auth, filters: filters);

  return open == null
      ? null
      : () async {
          await open();
          if (context.mounted) await SectionedPage.refresh(context);
        };
}

/// The days, the tax basis and the currency a link names become the app's, where somebody could have
/// chosen them.
void _takeWhatIsTheApps(FiltersController filters, Map<String, String> said) {
  if (said['basis'] case final basis?
      when basis != filters.taxBasis && const {'excluding_tax', 'including_tax'}.contains(basis)) {
    filters.setTaxBasis(basis);
  }
  if (said['currency'] case final currency?
      when currency != filters.currency && RegExp(r'^[A-Z]{3}$').hasMatch(currency)) {
    filters.setCurrency(currency);
  }
  final range = said['range'];
  if (FiltersController.presets.contains(range) && range != filters.preset) {
    filters.setPreset(range!);
  } else if (range == 'custom') {
    final day = RegExp(r'^\d{4}-\d{2}-\d{2}$');
    if (!day.hasMatch(said['start'] ?? '') || !day.hasMatch(said['end'] ?? '')) return;
    final (start, end) = (DateTime.tryParse(said['start']!), DateTime.tryParse(said['end']!));
    if (start != null && end != null && !end.isBefore(start)) filters.setCustom(start, end);
  }
}
