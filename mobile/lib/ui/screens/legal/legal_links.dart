/// Where a link into the Legal & Compliance Center opens on this phone.
///
/// The server addresses a legal record by the page it is on and the legal entity it belongs to:
/// `/legal/cases?entity=7&record=12`. The pages here are the web's under the same addresses, so the
/// link is read once, for a search hit and for an alert alike.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'legal_modules.dart';
import 'legal_records.dart';

/// Opens the page a link names, on the entity it names. Null where this phone has no such page or
/// the reader may not open it, so the caller can draw no tap target at all.
VoidCallback? legalLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
  LegalModule? otherwise,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme) return null;
  if (!'${address.path}/'.startsWith('/legal/')) return null;

  final record = legalRecord(address, auth, filters);
  // A record is open to whoever may open the page it is listed on.
  final module = record == null
      ? LegalModule.at(address.path) ?? otherwise
      : LegalModule.values.where((page) => '${address.path}/'.startsWith('${page.address}/')).last;
  if (module == null) return null;
  if (!module.permissions.every((permission) => auth.user?.can(permission) ?? false)) return null;

  final entity = int.tryParse(address.queryParameters['entity'] ?? '');

  return () {
    // Before the page is built, so that it never opens on another entity first.
    if (entity != null) filters.legal.chooseEntity(entity);
    Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => record ?? module.screen(auth, filters)));
  };
}
