/// What one period may be closed without: what is missing, why the business goes on without it, until
/// when, and the two approvers who accept that.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'paper_pieces.dart';

/// Left out where nothing was asked and this reader has nothing to ask about.
class ClosingExceptions extends StatelessWidget {
  const ClosingExceptions({super.key, required this.desk, required this.one});

  static bool isThere(Json one) =>
      rowsOf(mapOf(one['readiness'])['exceptions']).isNotEmpty || mayGoWithout(one).isNotEmpty;

  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = ClosingActs(context, desk, one);
    final rows = rowsOf(mapOf(one['readiness'])['exceptions']);
    final askable = mayGoWithout(one);

    return RowPanel(
      title: strings('legal.closing.exceptions.title'),
      about: [
        strings('legal.closing.exceptions.note'),
        if (rows.isEmpty) strings('legal.closing.exceptions.none'),
      ].join('\n'),
      foot: askable.isEmpty ? null : ActRow([acts.askException(askable)]),
      children: [for (final row in rows) _exception(context, strings, acts, row)],
    );
  }

  Widget _exception(BuildContext context, Strings strings, ClosingActs acts, Json row) {
    String said(String key, [Json? args]) => strings('legal.closing.exceptions.$key', args);
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));
    final accepted = rowsOf(row['accepted_by']);
    final standing = accepted.where((who) => who['taken_back'] == null);
    final undone = accepted.map((who) => mapOrNull(who['taken_back'])).nonNulls.firstOrNull;
    final waiting = mapOrNull(row['waiting']);
    final state = '${row['state']}';

    final because = '${row['because'] ?? ''}'.trim();
    final can = acts.answers(row);

    return EntryRow(
      name: inLanguage(strings, row['missing'], row['missing_ar']) ?? '',
      state: NewsMark(
        said('state.$state'),
        news: switch (state) {
          'asked' => News.watch,
          'ran_out' => News.critical,
          _ => News.calm,
        },
      ),
      about: [
        said('asked', {
          'name': named(row['asked_by']),
          'date': day(row['asked_at']),
          'until': day(row['until']),
        }),
        if (row['accepted_at'] != null && standing.isNotEmpty)
          said('accepted', {
            'names': someOf(strings, [for (final who in standing) who['name']]),
            'until': day(row['until']),
          }),
        if (waiting != null) ..._answers(strings, waiting),
        if (row['refused_because'] case final why?) said('refused', {'reason': written('$why')}),
        if (undone != null)
          strings('legal.closing.signing.takenBack', {
            'name': named(undone['by']),
            'date': day(undone['at']),
            'reason': written('${undone['why'] ?? ''}'),
          }),
        if ((state == 'asked' || state == 'accepted') && row['still_missing'] == false)
          said('doneSince'),
      ].nonNulls.join('\n'),
      beneath: because.isEmpty && can.isEmpty
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (because.isNotEmpty) QuoteText(because),
                if (can.isNotEmpty) ActRow(can),
              ],
            ),
    );
  }

  /// Who has said yes, who still can, and why this reader cannot.
  List<String?> _answers(Strings strings, Json waiting) {
    String said(String key, [Json? args]) => strings('legal.closing.exceptions.$key', args);
    final first = mapOrNull(waiting['first_signed']);
    final who = listOf(waiting['who']);
    final why = waiting['may_decide'] == true ? null : mapOrNull(waiting['why_not']);

    return [
      if (first != null) said('first', {'name': named(first['by'])}),
      who.isEmpty ? said('nobody') : said('waits', {'names': someOf(strings, who)}),
      inLanguage(strings, why?['en'], why?['ar']),
    ];
  }
}
