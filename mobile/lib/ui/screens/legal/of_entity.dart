/// Whose records an address is about, brought into view before the page about them opens.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart' show idOf;
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

/// Opens [page] once the legal entity an address names is among those on show.
///
/// The center shows the entities behind the companies chosen at the top. A link can be about another
/// one, and its page would open on somebody else's records, or say that a record the reader holds
/// does not exist. One of its companies comes into view instead, as it does when a notice is opened.
/// Where the reader cannot open it at all, nothing of another company stands in its place.
class OfEntity extends StatefulWidget {
  const OfEntity({
    super.key,
    required this.auth,
    required this.filters,
    required this.entityId,
    this.booksOf,
    required this.title,
    required this.page,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The number of the entity, or null where the address names only the company whose books it is about.
  final int? entityId;
  final int? booksOf;

  /// Over the page while it waits.
  final String title;

  /// Given the row of `GET /legal/entities`.
  final Widget Function(Json entity) page;

  @override
  State<OfEntity> createState() => _OfEntityState();
}

class _OfEntityState extends State<OfEntity> {
  Json? _entity;
  bool _isOutOfReach = false;

  LegalScope get _scope => widget.filters.legal;

  @override
  void initState() {
    super.initState();
    _entity = _among(_scope.directoryFor(widget.filters.companyIds));
    if (_entity == null) _find();
  }

  Json? _among(Json? directory) => rowsOf(directory?['data'])
      .where(
        (row) => widget.entityId == null
            ? keepsBooksOf(row, widget.booksOf)
            : row['id'] == widget.entityId,
      )
      .firstOrNull;

  Future<Json> _directory() async {
    final companies = {...widget.filters.companyIds};
    final answer = await LegalRepository(widget.auth.api).entities();
    _scope.remember(companies, answer);

    return answer;
  }

  /// The reader's own companies that show it, or null where it is not theirs to open.
  Future<List<int>?> _companiesBehind() async {
    bool holds(Object? id) => widget.filters.available.any((company) => company.id == id);
    final (id, books) = (widget.entityId, widget.booksOf);
    if (id == null) return holds(books) ? [books!] : null;

    final row = _among(await LegalRepository(widget.auth.api).entities(only: id));
    if (row == null) return null;
    final own = [
      for (final link in rowsOf(row['company_links']))
        if (link['link_state'] == 'verified' && holds(link['company_id'])) idOf(link['company_id']),
    ];

    return own.contains(books) ? [books!] : own;
  }

  Future<void> _find() async {
    Json? found;
    try {
      found = _among(_scope.directoryFor(widget.filters.companyIds) ?? await _directory());

      if (found == null) {
        final companies = await _companiesBehind();
        if (!mounted) return;

        if (companies != null) {
          final strings = Strings.of(context);
          final shown = widget.filters.bringIntoView(companies);
          if (shown != null) {
            final name = named(shown.displayName);
            sayDone(context, strings('notifications.nowShowing', {'company': name}));
          }
          // Where no company had to move, it was recorded after the list was read.
          found = _among(await _directory());
        }
      }
    } on ApiException {
      // Without the list there is still the record, which says itself whether it can be read.
      found = {'id': ?widget.entityId};
    }

    if (!mounted) return;
    setState(() {
      _entity = found;
      _isOutOfReach = found == null;
    });
  }

  @override
  Widget build(BuildContext context) => switch (_entity) {
    final entity? => widget.page(entity),
    null => Scaffold(
      appBar: AppBar(title: ScreenTitle(widget.title)),
      body: _isOutOfReach
          ? StateBlock(
              state: LoadState.forbidden,
              title: Strings.of(context)('legal.frame.outOfReach'),
              body: Strings.of(context)('legal.frame.outOfReachBody'),
            )
          : const PanelSkeleton(rows: 5, panel: false),
    ),
  };
}
