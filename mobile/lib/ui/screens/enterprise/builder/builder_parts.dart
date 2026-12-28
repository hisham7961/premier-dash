/// What the pages of connectors written here share.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../state/app_state.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_links.dart' show enterpriseLink;

/// Where a request of the center is answered: among all requests for whoever may open that page, and for anybody else
/// what waits for them in the tower, which has nothing to do with the legal center. Null where neither is theirs.
Future<void> Function()? approvalsLink(
  BuildContext context,
  Object? company, {
  required AuthController auth,
  required FiltersController filters,
}) =>
    legalLink(context, '/legal/approvals', auth: auth, filters: filters) ??
    enterpriseLink(
      context,
      '/enterprise?view=tower.decisions&entity=$company',
      auth: auth,
      filters: filters,
    );
