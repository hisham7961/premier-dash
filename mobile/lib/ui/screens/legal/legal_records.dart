/// The page of one record, by the address the web gives it, for an alert or a search hit that
/// names one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'duty_screen.dart';
import 'guardrail_decision_screen.dart';
import 'guardrail_pieces.dart';
import 'guardrail_policy_screen.dart';
import 'inbox_screen.dart';
import 'legal_modules.dart';
import 'paper_pieces.dart';
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_markets_screen.dart';

final _numbered = RegExp(r'^(/legal/.+)/(\d+)$');

/// Null where no page of this phone is about a record at that address.
Widget? legalRecord(Uri address, AuthController auth, FiltersController filters) {
  int? asked(String name) => int.tryParse(address.queryParameters[name] ?? '');

  // A list that opens on the one row the link was about.
  if (asked('task') case final task? when address.path == LegalModule.inbox.address) {
    return InboxScreen(auth: auth, filters: filters, task: task);
  }

  final match = _numbered.firstMatch(address.path);
  if (match == null) return null;
  final id = int.parse(match[2]!);

  return switch (match[1]) {
    '/legal/status' => DutyScreen(
      desk: Desk(auth: auth, filters: filters, entity: {'id': asked('entity')}),
      id: id,
    ),
    '/legal/guardrails/decisions' => GuardrailDecisionScreen(
      desk: GuardrailDesk(auth: auth, filters: filters),
      id: id,
    ),
    '/legal/guardrails/policies' => GuardrailPolicyScreen(
      desk: GuardrailDesk(auth: auth, filters: filters),
      id: id,
    ),
    '/legal/products' => ProductMarketsScreen(auth: auth, filters: filters, id: id),
    '/legal/products/files' => ProductFileScreen(auth: auth, filters: filters, id: id),
    '/legal/products/recalls' => ProductRecallScreen(auth: auth, filters: filters, id: id),
    '/legal/products/reports' => ProductReportScreen(auth: auth, filters: filters, id: id),
    _ => null,
  };
}
