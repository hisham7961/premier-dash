/// Changes that were asked for and hold nothing yet, on the page of what they would change: what each
/// would make different, who asked, and whose decision it is. A decision is taken in the request
/// itself, where what is decided is read in full.
///
/// The rules are the web's (`WaitingChanges.vue`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import 'approval_sheet.dart';
import 'legal_links.dart';
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';
import 'request_words.dart';

class WaitingChanges extends StatelessWidget {
  const WaitingChanges(
    this.changes, {
    super.key,
    required this.desk,
    required this.onDecided,
    this.at,
  });

  /// The `waiting` of the answer the page was drawn from.
  final List<Json> changes;

  /// Whose they are.
  final Desk desk;
  final Future<void> Function() onDecided;

  /// Where they are decided, for those that are not decided among the center's own requests.
  final String? at;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (changes.isEmpty) return const SizedBox.shrink();

    return Panel(
      title: strings('legal.approval.changes.title'),
      note: strings('legal.approval.changes.note'),
      rows: [for (final one in changes) _change(context, strings, one)],
    );
  }

  Widget _change(BuildContext context, Strings strings, Json one) {
    final mayDecide = one['may_decide'] == true;

    return RecordRow(
      title: labelOf(strings, one['operation_label'], '${one['operation']}'),
      lines: requestHistory(strings, one),
      children: [
        if (one['request_note'] case final note?) QuoteText('$note'),
        for (final line in rowsOf(one['summary']))
          RequestLine(line, auth: desk.auth, filters: desk.filters),
        if (!mayDecide)
          ProseText(
            saidOf(strings, one['why_not_yours']) ??
                strings(
                  one['needs_somebody_else'] == true
                      ? 'legal.approval.needsSomebodyElse'
                      : 'legal.approval.notYours',
                ),
            style: Theme.of(context).textTheme.bodySmall,
          ),
        // An engagement opens what waits to be read, and never the request itself.
        if (!desk.auth.fromOutside)
          ActRow(
            [
              RecordAct.asking(
                strings(mayDecide ? 'legal.approval.decide' : 'legal.approval.look'),
                () => ApprovalSheet(
                  auth: desk.auth,
                  filters: desk.filters,
                  id: idOf(one['id']),
                  desk: desk,
                  at: at,
                ),
                primary: mayDecide,
              ),
            ],
            done: (answer) async {
              if (answer is String && context.mounted) {
                await legalLink(context, answer, auth: desk.auth, filters: desk.filters)?.call();
              }
              await onDecided();
            },
          ),
      ],
    );
  }
}
