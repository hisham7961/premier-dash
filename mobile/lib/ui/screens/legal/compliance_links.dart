/// Where an address under Controls & registers or Digital & technology opens on this phone.
///
/// The server addresses what an alert is about as the web does:
/// `/legal/controls/licences_permits/records/5?entity=1`. Here each of its parts is a page over the
/// one before it, so the last one opens on its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'compliance_area_screen.dart';
import 'compliance_pieces.dart';
import 'compliance_record_screen.dart';
import 'compliance_requirement_screen.dart';
import 'legal_modules.dart';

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

  return page == null
      ? null
      : _OfEntity(auth: auth, filters: filters, workspace: workspace, entityId: entity, page: page);
}

/// Finds out what the entity is called before the page about one of its records opens: an address
/// has only its number.
class _OfEntity extends StatefulWidget {
  const _OfEntity({
    required this.auth,
    required this.filters,
    required this.workspace,
    required this.entityId,
    required this.page,
  });

  final AuthController auth;
  final FiltersController filters;
  final LegalModule workspace;
  final int entityId;
  final Widget Function(ComplianceDesk desk) page;

  @override
  State<_OfEntity> createState() => _OfEntityState();
}

class _OfEntityState extends State<_OfEntity> {
  Map<String, dynamic>? _entity;

  @override
  void initState() {
    super.initState();
    _entity = _among(widget.filters.legal.directoryFor(widget.filters.companyIds));
    if (_entity == null) _find();
  }

  Map<String, dynamic>? _among(Map<String, dynamic>? directory) =>
      [for (final row in listOf(directory?['data'])) mapOf(row)]
          .where((row) => row['id'] == widget.entityId)
          .firstOrNull;

  /// Without the list there is still the record, which says itself whether it can be read.
  Future<void> _find() async {
    Map<String, dynamic>? found;
    try {
      found = _among(await LegalRepository(widget.auth.api).entities());
    } on ApiException {
      found = null;
    }
    if (mounted) setState(() => _entity = found ?? {'id': widget.entityId});
  }

  @override
  Widget build(BuildContext context) => switch (_entity) {
    final entity? => widget.page(
      ComplianceDesk(
        auth: widget.auth,
        filters: widget.filters,
        workspace: widget.workspace,
        entity: entity,
      ),
    ),
    null => Scaffold(
      appBar: AppBar(
        title: ScreenTitle(Strings.of(context)('legal.modules.${widget.workspace.name}')),
      ),
      body: const PanelSkeleton(rows: 5, panel: false),
    ),
  };
}
