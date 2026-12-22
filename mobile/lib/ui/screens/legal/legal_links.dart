/// Where a link into the Legal & Compliance Center opens on this phone.
///
/// The server addresses a legal record by the page it is on and the legal entity it belongs to:
/// `/legal/cases?entity=7&record=12`. The pages here are the web's under the same addresses, so the
/// link is read once, for a search hit and for an alert alike.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import 'legal_modules.dart';
import 'legal_records.dart';
import 'of_entity.dart';

/// Opens the page a link names, on the entity it names, and is done when the reader has come back
/// from it. Null where this phone has no such page or the reader may not open it, so the caller can
/// draw no tap target at all.
Future<void> Function()? legalLink(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
  LegalModule? otherwise,
}) {
  final address = Uri.tryParse(link ?? '');
  if (address == null || address.hasScheme) return null;
  if (!'${address.path}/'.startsWith('/legal/')) return null;

  // A record is open to whoever may open the page it is listed on, and opens that page where this
  // phone has none of its own for it.
  final record = legalRecord(address, auth, filters);
  final module = LegalModule.at(address.path) ?? otherwise;
  if (module == null) return null;
  if (!module.permissions.every((permission) => auth.user?.can(permission) ?? false)) return null;

  // A company's own page is at its number, and every other page says whose it opens on.
  final entity = int.tryParse(
    address.queryParameters['entity'] ??
        RegExp(r'^/legal/entities/(\d+)').firstMatch(address.path)?[1] ??
        '',
  );
  final books = int.tryParse(address.queryParameters['company'] ?? '');
  final place = int.tryParse(address.queryParameters['jurisdiction_id'] ?? '');

  return () {
    // Before the page is built, so that it never opens on another entity or other books first.
    if (entity != null) filters.legal.chooseEntity(entity);
    if (books != null) {
      entity == null ? filters.legal.openBooks(books) : filters.legal.chooseBooks(books);
    }
    // The place a link names becomes the center's own, as it does on the web.
    if (place != null) {
      final view = filters.legal;
      view.setView(place: place, activity: view.activity, asOf: view.asOf);
    }
    final page = record ?? module.screen(auth, filters);

    return Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (context) => entity == null && books == null
            ? page
            : OfEntity(
                auth: auth,
                filters: filters,
                entityId: entity,
                booksOf: books,
                title: Strings.of(context)('legal.modules.${module.name}'),
                page: (_) => page,
              ),
      ),
    );
  };
}
