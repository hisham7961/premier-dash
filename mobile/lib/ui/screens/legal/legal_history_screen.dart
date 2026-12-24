/// What happened to one legal entity, in one line of days: what was asked, written, decided, filed
/// and put on file, each read from the record that holds it.
///
/// A line the reader may no longer read keeps its day and its kind and says so. Left out, it would
/// read as a day on which nothing happened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show FindList, RecordRow, inTurn;

class LegalHistoryScreen extends StatelessWidget {
  const LegalHistoryScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.workspace.history.$key');

    return LegalPage(
      module: LegalModule.workspace,
      page: 'legal.legalHistory',
      title: strings('legal.workspace.tabs.history'),
      auth: auth,
      filters: filters,
      entity: true,
      regions: (context, subject) => [
        ProseText(said('body'), style: Theme.of(context).textTheme.bodyMedium),
        FindList(
          filters: (meta) => [
            FormAsk.choice('kind', said('show'), [
              for (final kind in rowsOf(meta['kinds']))
                (
                  '${kind['key']}',
                  countedOf(strings, saidOf(strings, kind), formats.count(kind['count'] as num?)),
                  null,
                ),
            ]),
            FormAsk.day('from', said('from')),
            FormAsk.day('to', said('to')),
          ],
          said: (name, value, meta) => switch (name) {
            'kind' => saidOf(
              strings,
              rowsOf(meta['kinds']).where((kind) => kind['key'] == value).firstOrNull,
            ),
            _ => countedOf(strings, said(name), formats.date(value)),
          },
          ask: (query) => WorkspaceRepository(auth.api, subject.entityId).history(
            kinds: [if (query['kind'] case final kind?) '$kind'],
            from: query['from'] as String?,
            to: query['to'] as String?,
            page: idOf(query['page']),
          ),
          row: (row, _) => _line(context, row),
          none: (narrowed) =>
              narrowed.isEmpty ? inTurn([said('none'), said('noneBody')]) : said('noneOfThese'),
          notes: (meta) => [
            if (idOf(meta['withheld'] ?? 0) case final kept when kept > 0)
              strings.plural('legal.workspace.history.withheld', kept),
            ?saidOf(strings, meta['consultations_are']),
            ?saidOf(strings, meta['statement']),
          ],
        ),
      ],
    );
  }

  Widget _line(BuildContext context, Json row) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.workspace.history.$key');
    final isWithheld = row['withheld'] == true;
    final isMasked = row['masked'] == true;
    final title = saidOf(strings, row['title']);
    final by = row['by'];

    return RecordRow(
      // What it is about, or why there is no name to read.
      title: switch (title) {
        _ when isWithheld => saidOf(strings, row['note']) ?? '',
        _ when isMasked => said('masked'),
        final name? => isolated(name),
        null => said('untitled'),
      },
      quiet: isWithheld || isMasked || title == null,
      lines: [
        saidOf(strings, row['what']),
        inTurn([
          isolated(formatsOf(context).date(row['on'] as String?)),
          if (row['day_is'] == 'recorded') said('entered'),
        ]),
        saidOf(strings, row['detail']),
        if (saidOf(strings, row['state']) case final state?)
          countedOf(strings, said('state'), state),
        if (by is String) countedOf(strings, said('by'), by),
      ],
      onTap: isWithheld
          ? null
          : legalLink(context, row['href'] as String?, auth: auth, filters: filters),
    );
  }
}
