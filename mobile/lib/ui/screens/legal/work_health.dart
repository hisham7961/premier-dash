/// Whether the legal work is running: what is counted every hour, the number somebody is told from
/// and who that is, and the work that gave up after its last try.
///
/// What cannot be counted says so. A nought would say that all is well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/work_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'compliance_pieces.dart' show FirstFew;

class LegalWorkHealth extends StatelessWidget {
  const LegalWorkHealth({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 5,
    called: Strings.of(context)('errors.legalWork.title'),
    load: WorkRepository(auth.api).health,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      String said(String key, [Json? values]) => strings('errors.legalWork.$key', values);
      final days = idOf(mapOf(answer['meta'])['days'] ?? 0);
      final gaveUp = rowsOf(answer['gave_up']);
      // What has reached its limit is what the page was opened for.
      final watched = rowsOf(answer['data']);
      final over = watched.where((row) => row['over'] == true).toList();
      final rows = [...over, ...watched.where((row) => row['over'] != true)];

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          FirstFew(
            count: rows.length,
            most: over.length > 4 ? over.length : 4,
            builder: (context, shown, more) => RowPanel(
              title: said('title'),
              about: said('subtitle'),
              children: [for (final row in rows.take(shown)) _Watched(row), ...more],
            ),
          ),
          RowPanel(
            title: said('gaveUp'),
            about: strings.plural(
              'errors.legalWork.${gaveUp.isEmpty ? 'nobodyGaveUp' : 'gaveUpBody'}',
              days,
            ),
            children: [
              for (final one in gaveUp)
                EntryRow(
                  name: saidOf(strings, one['work']) ?? '',
                  about:
                      '${strings.plural('errors.legalWork.times', idOf(one['times'] ?? 0))}. '
                      '${said('last', {'when': isolated(formats.dateTime(one['last_at'] as String?))})}.',
                ),
            ],
          ),
        ],
      );
    },
  );
}

/// One thing that is watched and how much of it there is now. From which number somebody is told, and who, is the same
/// for most of them and lies under the row.
class _Watched extends StatelessWidget {
  const _Watched(this.row);

  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('errors.legalWork.$key');
    final count = row['count'] as num?;

    return FoldRow(
      name: saidOf(strings, row['name']) ?? '',
      about: saidOf(strings, row['counts']),
      state: row['over'] == true ? NewsMark(said('over'), news: News.critical) : null,
      figureText: count == null ? null : isolated(formats.count(count)),
      under: count == null
          ? said(row['none_because'] == 'withheld' ? 'withheld' : 'cannotBeCounted')
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          for (final line in [
            '${said('from')}: ${isolated(formats.count(row['told_from'] as num?))}',
            '${said('who')}: ${saidOf(strings, row['told_to']) ?? ''}',
            if (row['of_your_entities'] == true && row['none_because'] == null) said('yours'),
          ])
            ProseText(line, style: context.type.bodySmall),
        ],
      ),
    );
  }
}
