/// Where a link into the Legal & Compliance Center opens on this phone.
///
/// The server addresses a legal record by the page it is on and the legal entity it belongs to:
/// `/legal/cases?entity=7&record=12`. The pages here are the web's under the same addresses, so the
/// link is read once, for a search hit and for an alert alike.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'duty_screen.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';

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

  final record = _recordAt(address, auth, filters);
  final module = LegalModule.at(address.path) ?? otherwise;
  if (record == null && module == null) return null;

  final needed = record == null ? module!.permissions : const ['legal.view'];
  if (!needed.every((permission) => auth.user?.can(permission) ?? false)) return null;

  final entity = int.tryParse(address.queryParameters['entity'] ?? '');

  return () {
    // Before the page is built, so that it never opens on another entity first.
    if (entity != null) filters.legal.chooseEntity(entity);
    Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => record ?? module!.screen(auth, filters)));
  };
}

/// The page of one record, where the address names one and this phone has a page for its kind.
Widget? _recordAt(Uri address, AuthController auth, FiltersController filters) {
  final named = RegExp(r'^(/legal/.+)/(\d+)$').firstMatch(address.path);
  if (named == null) return null;

  final id = int.parse(named[2]!);
  final desk = Desk(
    auth: auth,
    filters: filters,
    entity: {'id': int.tryParse(address.queryParameters['entity'] ?? '')},
  );

  return switch (named[1]) {
    '/legal/status' => DutyScreen(desk: desk, id: id),
    _ => null,
  };
}
