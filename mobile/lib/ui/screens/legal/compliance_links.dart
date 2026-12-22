/// Where an address under Controls & registers or Digital & technology opens on this phone.
///
/// The server addresses what an alert is about as the web does:
/// `/legal/controls/licences_permits/records/5?entity=1`. Here each of its parts is a page over the
/// one before it, so the last one opens on its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../state/app_state.dart';
import 'compliance_area_screen.dart';
import 'compliance_pieces.dart';
import 'compliance_record_screen.dart';
import 'compliance_requirement_screen.dart';
import 'legal_modules.dart';
import 'of_entity.dart';

/// The page [address] names below one of the two workspaces: an area, an entry or a requirement.
/// Null for the workspace itself, and for an address that names none of these.
Widget? complianceAt(
  Uri address, {
  required AuthController auth,
  required FiltersController filters,
}) {
  final parts = [
    for (final part in address.pathSegments)
      if (part.isNotEmpty) part,
  ];
  if (parts.length < 3 || parts.first != 'legal') return null;

  final workspace = switch (parts[1]) {
    'controls' => LegalModule.controls,
    'technology' => LegalModule.technology,
    _ => null,
  };
  if (workspace == null) return null;
  if (parts.length == 3) {
    return ComplianceAreaScreen(auth: auth, filters: filters, workspace: workspace, area: parts[2]);
  }

  final entity = int.tryParse(address.queryParameters['entity'] ?? '');
  final id = parts.length == 5 ? int.tryParse(parts[4]) : null;
  if (entity == null || id == null) return null;

  final page = switch (parts[3]) {
    'records' => (ComplianceDesk desk) => ComplianceEntryScreen(desk: desk, id: id),
    'requirements' => (ComplianceDesk desk) => ComplianceRequirementScreen(desk: desk, id: id),
    _ => null,
  };

  if (page == null) return null;

  return Builder(
    builder: (context) => OfEntity(
      auth: auth,
      filters: filters,
      entityId: entity,
      title: Strings.of(context)('legal.modules.${workspace.name}'),
      page: (row) =>
          page(ComplianceDesk(auth: auth, filters: filters, workspace: workspace, entity: row)),
    ),
  );
}
