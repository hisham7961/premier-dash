/// Where a link into the connectivity center opens on this phone: from a notice, a task or another page.
///
/// An address names whose page it is (`?entity=7`, or `?entities=3,7` for several beside one another). It is
/// no permission: which companies are open is asked again before anything is drawn, and the server decides at
/// every request. What else stands in its question reaches the page beside what its address leaves open.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'enterprise_modules.dart';

/// Opens the page an address leads to, and is done when the reader has come back from it. Null where
/// this app has no such page or it is not the reader's, so the caller draws no tap target at all.
Future<void> Function()? enterpriseLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme || !'${address.path}/'.startsWith('/enterprise/')) {
    return null;
  }

  final found = enterprisePageAt(address.path);
  if (found == null || !auth.opensPage(found.module.page)) return null;

  final view = filters.enterprise;
  final said = address.queryParameters;
  final entity = int.tryParse(said['entity'] ?? '');

  Future<void> open() {
    // Before the page is built, so that it never opens on another company first.
    view.askAgain();
    view.readAddress(address);
    filters.follow({...said}..remove('companies'));
    _takeTheMoney(filters, said);

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => found.module.opens(auth, filters, {...said, ...found.at}),
      ),
    );
  }

  // Out of a list of several companies only what the link opens is of the one it names.
  return entity != null && view.group.isNotEmpty ? () => view.reading(entity, open) : open;
}

/// The currency and the tax a link names are the whole app's, like its days. `own` is every amount in the currency it
/// is in; a link that says nothing of it leaves it to its reader.
void _takeTheMoney(FiltersController filters, Map<String, String> said) {
  final currency = said['currency'];
  if (currency != null && RegExp(r'^([A-Z]{3}|own)$').hasMatch(currency)) {
    final chosen = currency == 'own' ? null : currency;
    if (chosen != filters.currency) filters.setCurrency(chosen);
  }
  final tax = said['tax_basis'];
  if (const {'excluding_tax', 'including_tax'}.contains(tax) && tax != filters.taxBasis) {
    filters.setTaxBasis(tax!);
  }
}
