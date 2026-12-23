/// What advisers from outside asked for that a period waits for.
///
/// It is asked and answered under the engagement of the adviser. The adviser says which period it is
/// for, or whoever prepares the period says that it waits for a question that is open already.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'adviser_pieces.dart' show wantedBy;
import 'closing_acts.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_links.dart';
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';
import 'work_pieces.dart';

class ClosingAdvice extends StatelessWidget {
  const ClosingAdvice({super.key, required this.desk, required this.one});

  final Desk desk;
  final Json one;

  static List<Json> _asked(Json one) => rowsOf(mapOf(one['readiness'])['adviser_requests']);
  static List<Json> _offered(Json one) =>
      rowsOf(mapOf(one['readiness'])['adviser_requests_to_tie']);

  /// Whether the period waits for one, did, or could be made to.
  static bool isThere(Json one) => _asked(one).isNotEmpty || _offered(one).isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = ClosingActs(context, desk, one);
    final (rows, offered) = (_asked(one), _offered(one));
    String said(String key) => strings('legal.closing.advice.$key');

    return Panel(
      title: said('title'),
      note: rows.any((row) => row['state'] == 'open')
          ? said('note')
          : rows.isEmpty
          ? said('none')
          : null,
      rows: [for (final row in rows) _request(context, strings, acts, row)],
      foot: offered.isEmpty ? null : ActRow([acts.awaitRequest(offered)]),
    );
  }

  Widget _request(BuildContext context, Strings strings, ClosingActs acts, Json row) {
    final waits = row['state'] == 'open';
    final needed = row['needed_on'];

    return RecordRow(
      title: acts.calledRequest(row),
      quiet: row['is_title_withheld'] == true,
      end: StateChip(
        waits
            ? strings('legal.closing.missing.holds')
            : saidOf(strings, row['state_said']) ?? '${row['state']}',
        switch (row['state']) {
          'open' => Signal.danger,
          'withdrawn' => Signal.none,
          _ => Signal.positive,
        },
      ),
      lines: [
        acts.askedByAdviser(row),
        if (row['is_title_withheld'] == true) strings('legal.closing.advice.withheld'),
        if (row['answered_by'] != null)
          strings('legal.adviser.answeredBy', {
            'who': named(row['answered_by']),
            'date': isolated(formatsOf(context).date('${row['answered_at'] ?? ''}')),
          }),
      ],
      onTap: legalLink(context, row['link'] as String?, auth: desk.auth, filters: desk.filters),
      children: [
        if (waits && needed != null)
          wantedBy(context, 'legal.adviser.neededOn', needed as Object, waits: true),
        if (mapOrNull(row['work']) case final work?) WorkHeld(work, auth: desk.auth, bare: true),
        if (row['may_untie'] == true) ActRow([acts.awaitNoLonger(row)]),
      ],
    );
  }
}
