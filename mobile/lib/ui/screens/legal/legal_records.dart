/// The page of one record, by the address the web gives it, for an alert or a search hit that
/// names one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../state/app_state.dart';
import 'product_cases_screen.dart';
import 'product_file_screen.dart';
import 'product_markets_screen.dart';

final _numbered = RegExp(r'^(/legal/.+)/(\d+)$');

/// Null where no page of this phone is about a record at that address.
Widget? legalRecord(String path, AuthController auth, FiltersController filters) {
  final match = _numbered.firstMatch(path);
  if (match == null) return null;
  final id = int.parse(match[2]!);

  return switch (match[1]) {
    '/legal/products' => ProductMarketsScreen(auth: auth, filters: filters, id: id),
    '/legal/products/files' => ProductFileScreen(auth: auth, filters: filters, id: id),
    '/legal/products/recalls' => ProductRecallScreen(auth: auth, filters: filters, id: id),
    '/legal/products/reports' => ProductReportScreen(auth: auth, filters: filters, id: id),
    _ => null,
  };
}
