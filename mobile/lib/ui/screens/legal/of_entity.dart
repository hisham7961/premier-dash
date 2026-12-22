/// A page about one entity's record that was opened from an address.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/repositories.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';

/// Finds out what the entity is called before the page about one of its records opens: an address
/// has only its number.
class OfEntity extends StatefulWidget {
  const OfEntity({
    super.key,
    required this.auth,
    required this.filters,
    required this.entityId,
    required this.title,
    required this.page,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entityId;

  /// Over the page while it waits.
  final String title;

  /// Given the row of `GET /legal/entities`.
  final Widget Function(Json entity) page;

  @override
  State<OfEntity> createState() => _OfEntityState();
}

class _OfEntityState extends State<OfEntity> {
  Json? _entity;

  @override
  void initState() {
    super.initState();
    _entity = _among(widget.filters.legal.directoryFor(widget.filters.companyIds));
    if (_entity == null) _find();
  }

  Json? _among(Json? directory) =>
      rowsOf(directory?['data']).where((row) => row['id'] == widget.entityId).firstOrNull;

  /// Without the list there is still the record, which says itself whether it can be read.
  Future<void> _find() async {
    Json? found;
    try {
      found = _among(await LegalRepository(widget.auth.api).entities());
    } on ApiException {
      found = null;
    }
    if (mounted) setState(() => _entity = found ?? {'id': widget.entityId});
  }

  @override
  Widget build(BuildContext context) => switch (_entity) {
    final entity? => widget.page(entity),
    null => Scaffold(
      appBar: AppBar(title: ScreenTitle(widget.title)),
      body: const PanelSkeleton(rows: 5, panel: false),
    ),
  };
}
