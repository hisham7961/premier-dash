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
import '../../kit/head.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';

/// The row of `GET /legal/entities` that an address names, once it is among those on show: where none
/// of its companies was chosen, one of them comes into view, and the reader is told. Null where this
/// reader cannot open it.
///
/// What only one company has, as the closing of its books, is read with that company in view
/// ([ofOneCompany]), and not with another of the same entity.
Future<Json?> broughtIntoView(
  BuildContext context, {
  required AuthController auth,
  required FiltersController filters,
  int? entityId,
  int? booksOf,
  bool ofOneCompany = false,
}) async {
  final (scope, api) = (filters.legal, LegalRepository(auth.api));

  Future<Json> directory() async {
    final companies = {...filters.companyIds};
    final answer = await api.entities();
    scope.remember(companies, answer);

    return answer;
  }

  bool holds(Object? id) => filters.available.any((company) => company.id == id);
  final isOfOne = ofOneCompany && holds(booksOf);

  /// The reader's own companies that show it, or null where it is not theirs to open.
  Future<List<int>?> companiesBehind() async {
    if (entityId == null || isOfOne) return holds(booksOf) ? [booksOf!] : null;

    final row = entityAmong(await api.entities(only: entityId), entityId, booksOf);
    if (row == null) return null;
    final own = [
      for (final link in rowsOf(row['company_links']))
        if (link['link_state'] == 'verified' && holds(link['company_id'])) idOf(link['company_id']),
    ];

    return own.contains(booksOf) ? [booksOf!] : own;
  }

  final found = entityAmong(
    scope.directoryFor(filters.companyIds) ?? await directory(),
    entityId,
    booksOf,
  );
  final isInView = !isOfOne || filters.companyIds.contains(booksOf);
  // The books of a company can be closed before anybody said which entity they are of.
  if (found != null && isInView) return found;
  if (isOfOne && isInView) return {'id': ?entityId};

  final companies = await companiesBehind();
  if (companies == null || !context.mounted) return null;

  final strings = Strings.of(context);
  final shown = filters.bringIntoView(companies);
  if (shown != null) {
    sayDone(context, strings('notifications.nowShowing', {'company': named(shown.displayName)}));
  }

  // Where no company had to move, it was recorded after the list was read.
  return entityAmong(await directory(), entityId, booksOf) ?? (isOfOne ? {'id': ?entityId} : null);
}

/// The entity with this number in a list of them, or the one that answers for these books where only
/// the company is named.
Json? entityAmong(Json? directory, int? entityId, int? booksOf) =>
    rowsOf(directory?['data'])
        .where((row) => entityId == null ? keepsBooksOf(row, booksOf) : row['id'] == entityId)
        .firstOrNull;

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
    this.ofOneCompany = false,
    required this.title,
    required this.page,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The number of the entity, or null where the address names only the company whose books it is about.
  final int? entityId;
  final int? booksOf;

  /// As in [broughtIntoView].
  final bool ofOneCompany;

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

  @override
  void initState() {
    super.initState();
    final filters = widget.filters;
    final books = widget.booksOf;
    if (!widget.ofOneCompany || books == null || filters.companyIds.contains(books)) {
      _entity = entityAmong(
        filters.legal.directoryFor(filters.companyIds),
        widget.entityId,
        widget.booksOf,
      );
    }
    if (_entity == null) _find();
  }

  Future<void> _find() async {
    Json? found;
    try {
      found = await broughtIntoView(
        context,
        auth: widget.auth,
        filters: widget.filters,
        entityId: widget.entityId,
        booksOf: widget.booksOf,
        ofOneCompany: widget.ofOneCompany,
      );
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
      appBar: HeadBar(title: ScreenTitle(widget.title)),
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
