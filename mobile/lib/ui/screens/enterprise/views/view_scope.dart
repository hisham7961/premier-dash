/// What every part of a page told by the server is drawn with: whose it is, where its links lead, and the way to ask
/// for other rows of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/enterprise_view.dart';
import '../../../../models/papers.dart' show Json;
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show openPage;
import '../../legal/legal_links.dart';
import '../../notice_pieces.dart' show followNotice;
import '../../reports_screen.dart';
import '../whatif/business_questions.dart' show questionAt;

/// Asks for other rows of a page, or for the same ones in another order.
typedef AskForRows = void Function({int? page, String? sort});

class ViewScope extends InheritedWidget {
  const ViewScope({
    super.key,
    required this.auth,
    required this.filters,
    required this.companies,
    this.sort,
    this.askForRows,
    this.quiet = false,
    required super.child,
  });

  final AuthController auth;
  final FiltersController filters;

  /// Those of the answer, each with its name.
  final List<Json> companies;

  /// The order that was asked for, null for the usual one of the page.
  final String? sort;

  /// Null where a part stands by itself, on a dashboard for instance, and shows its first rows alone.
  final AskForRows? askForRows;

  /// What is around it has said its name already.
  final bool quiet;

  static ViewScope of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<ViewScope>()!;

  @override
  bool updateShouldNotify(ViewScope old) =>
      sort != old.sort || quiet != old.quiet || companies != old.companies;
}

/// Opens what a row, a sentence or a lead names. Null where this app has no such page or it is not this reader's, so
/// that nothing is drawn as if it could be pressed.
Future<void> Function()? opensAt(
  BuildContext context,
  String? link, {
  required AuthController auth,
  required FiltersController filters,
}) {
  if (link == null) return null;
  if (legalLink(context, link, auth: auth, filters: filters) case final open?) return open;
  if (questionAt(Uri.tryParse(link) ?? Uri(), auth, filters) case final question?) {
    return () => openPage<void>(context, question);
  }
  if (Uri.tryParse(link)?.path == '/reports' && auth.opensPage('reports')) {
    return () => openPage<void>(context, ReportsScreen(auth: auth, filters: filters));
  }

  return followNotice(context, {'deep_link': link}, auth: auth, filters: filters);
}

extension OpensFromHere on BuildContext {
  Future<void> Function()? opens(String? link) {
    final scope = ViewScope.of(this);

    return opensAt(this, link, auth: scope.auth, filters: scope.filters);
  }
}

/// The name of a company in the answer, null where only one is in view.
String? whoseIs(BuildContext context, Covered source) {
  final companies = ViewScope.of(context).companies;
  if (companies.length < 2) return null;
  final row = companies.where((one) => one['id'] == source.company).firstOrNull;

  return row == null
      ? null
      : (Directionality.of(context) == TextDirection.rtl ? row['name_ar'] : null) as String? ??
            row['name'] as String?;
}
