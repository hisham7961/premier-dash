/// Where a link into the Legal & Compliance Center opens on this phone.
///
/// The server addresses a legal record by the page it is on and the legal entity it belongs to:
/// `/legal/cases?entity=7&record=12`. The pages here are the web's under the same addresses, so the
/// link is read once, for a search hit and for an alert alike.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'change_screen.dart';
import 'duty_screen.dart';
import 'inbox_screen.dart';
import 'legal_modules.dart';
import 'monitoring_screen.dart';
import 'paper_pieces.dart';
import 'source_screen.dart';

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

  final named = _namedAt(address, auth, filters);
  final module = LegalModule.at(address.path) ?? otherwise;
  if (named == null && module == null) return null;

  final needed = named == null ? module!.permissions : const ['legal.view'];
  if (!needed.every((permission) => auth.user?.can(permission) ?? false)) return null;

  final entity = int.tryParse(address.queryParameters['entity'] ?? '');

  return () {
    // Before the page is built, so that it never opens on another entity first.
    if (entity != null) filters.legal.chooseEntity(entity);
    Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => named ?? module!.screen(auth, filters)));
  };
}

/// The page of one record, or a list on the row a link was about, where the address names one and
/// this phone has a page for its kind.
Widget? _namedAt(Uri address, AuthController auth, FiltersController filters) {
  final task = int.tryParse(address.queryParameters['task'] ?? '');
  if (address.path == LegalModule.inbox.address && task != null) {
    return InboxScreen(auth: auth, filters: filters, task: task);
  }

  final desk = Desk(
    auth: auth,
    filters: filters,
    entity: {'id': int.tryParse(address.queryParameters['entity'] ?? '')},
  );
  // What was looked at belongs to one entity, so without its name there is only the list.
  final subject = address.queryParameters['subject'] ?? '';
  if (address.path == LegalModule.monitoring.address && subject.isNotEmpty) {
    return desk.entity['id'] == null ? null : SubjectScreen(desk: desk, subject: subject);
  }

  final named = RegExp(r'^(/legal/.+)/(\d+)$').firstMatch(address.path);
  if (named == null) return null;

  final id = int.parse(named[2]!);

  return switch (named[1]) {
    '/legal/status' => DutyScreen(desk: desk, id: id),
    '/legal/sources' => SourceScreen(desk: desk, id: id),
    '/legal/sources/changes' => ChangeScreen(desk: desk, id: id),
    _ => null,
  };
}
