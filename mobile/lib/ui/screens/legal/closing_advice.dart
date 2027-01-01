/// What advisers from outside asked for that a period waits for.
///
/// It is asked and answered under the engagement of the adviser. The adviser says which period it is
/// for, or whoever prepares the period says that it waits for a question that is open already.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show inOwnOrder;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'common_asks.dart' show today;
import 'legal_links.dart';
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

    return RowPanel(
      title: said('title'),
      about: rows.any((row) => row['state'] == 'open')
          ? said('note')
          : rows.isEmpty
          ? said('none')
          : null,
      foot: offered.isEmpty ? null : ActRow([acts.awaitRequest(offered)]),
      children: [for (final row in rows) _request(context, strings, acts, row)],
    );
  }

  Widget _request(BuildContext context, Strings strings, ClosingActs acts, Json row) {
    final waits = row['state'] == 'open';
    final needed = row['needed_on'];

    final open = legalLink(context, row['link'] as String?, auth: desk.auth, filters: desk.filters);
    final late = needed != null && '$needed'.compareTo(today) < 0;
    final work = mapOrNull(row['work']);

    return EntryRow(
      name: acts.calledRequest(row),
      state: NewsMark(
        waits
            ? strings('legal.closing.missing.holds')
            : saidOf(strings, row['state_said']) ?? '${row['state']}',
        news: switch (row['state']) {
          'open' => News.critical,
          'withdrawn' => News.calm,
          _ => News.good,
        },
      ),
      // The day an open one is needed by is its figure, as it is of what others were asked for.
      figure: waits && needed != null
          ? Text(
              inOwnOrder(isolated(formatsOf(context).date('$needed'))),
              style: EntryRow.figureStyle(context)
                  ?.copyWith(color: late ? context.hues.coral.ink : null),
            )
          : null,
      under: waits && needed != null
          ? strings(late ? 'legal.lifecycle.late' : 'legal.closing.missing.due')
          : null,
      about: [
        acts.askedByAdviser(row),
        if (row['is_title_withheld'] == true) strings('legal.closing.advice.withheld'),
        if (row['answered_by'] != null)
          strings('legal.adviser.answeredBy', {
            'who': named(row['answered_by']),
            'date': isolated(formatsOf(context).date('${row['answered_at'] ?? ''}')),
          }),
      ].join('\n'),
      goesOn: open != null,
      onTap: open,
      beneath: work == null && row['may_untie'] != true
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (work != null) WorkHeld(work, auth: desk.auth, bare: true),
                if (row['may_untie'] == true) ActRow([acts.awaitNoLonger(row)]),
              ],
            ),
    );
  }
}
