/// The way from a register to its own report, which the report centre keeps, saves as a file and
/// delivers regularly.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' show RowPanel;
import '../../widgets/primitives.dart';
import '../reports_screen.dart';
import 'act_sheet.dart' show openPage;
import 'compliance_pieces.dart' show LinkLine;
import 'market_pieces.dart' show Rights;

/// Opens [report], which is what the report centre calls it: `legal_cases`. Null for whoever may not
/// open that centre, and somebody from outside may not.
///
/// The report centre reads the companies chosen at the top, and this centre keeps a choice of its
/// own. Whoever is read here comes into view there first, so that the report is about them: the
/// company [of], or [every] one the reader may open. A company with no Odoo company behind it is in
/// every such report, and nothing has to move. The rules are nobody's own.
///
/// It stands at the foot of the register it speaks of ([isFoot]); after a page of several registers it is a piece of its own.
Widget? reportLine(
  BuildContext context,
  String report, {
  required AuthController auth,
  required FiltersController filters,
  Json? of,
  bool every = false,
  bool isFoot = false,
}) {
  // One that is only planned has nothing in any register, and the report would be about the others.
  if (auth.fromOutside || !auth.opensPage('reports') || of?['kind'] == 'planned') return null;
  final strings = Strings.of(context);

  final line = LinkLine(
    strings('legal.frame.report.open', {'name': isolated(strings('legal.frame.report.$report'))}),
    () {
      if (every) {
        filters.bringAllIntoView();
      } else if (of != null) {
        filters.bringIntoView(_heldOf(of, filters));
      }
      openPage<void>(context, ReportsScreen(auth: auth, filters: filters, opening: report));
    },
    below: auth.may('reports.export')
        ? ProseText(
            strings('legal.frame.report.there'),
            style: Theme.of(context).textTheme.bodySmall,
          )
        : null,
  );

  return isFoot ? line : RowPanel(children: [line]);
}

/// The Odoo companies confirmed as this legal entity's, among those the reader has.
List<int> _heldOf(Json entity, FiltersController filters) => [
  for (final link in rowsOf(entity['company_links']))
    if (link['link_state'] == 'verified' &&
        filters.available.any((company) => company.id == link['company_id']))
      idOf(link['company_id']),
];
