/// Whether the legal work is running: what is counted every hour, the number somebody is told from
/// and who that is, and the work that gave up after its last try.
///
/// What cannot be counted says so. A nought would say that all is well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/work_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show FirstFew, StateChip;
import 'paper_pieces.dart';

class LegalWorkHealth extends StatelessWidget {
  const LegalWorkHealth({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 5,
    load: WorkRepository(auth.api).health,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final text = Theme.of(context).textTheme;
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
        spacing: 12,
        children: [
          FirstFew(
            count: rows.length,
            most: over.length > 4 ? over.length : 4,
            builder: (context, shown, more) => Panel(
              title: said('title'),
              note: said('subtitle'),
              rows: [for (final row in rows.take(shown)) _Watched(row), ...more],
            ),
          ),
          Panel(
            title: said('gaveUp'),
            note: strings.plural(
              'errors.legalWork.${gaveUp.isEmpty ? 'nobodyGaveUp' : 'gaveUpBody'}',
              days,
            ),
            rows: [
              for (final one in gaveUp)
                PanelRow(
                  children: [
                    Text(saidOf(strings, one['work']) ?? '', style: text.titleMedium),
                    ProseText(
                      '${strings.plural('errors.legalWork.times', idOf(one['times'] ?? 0))}. '
                      '${said('last', {'when': isolated(formats.dateTime(one['last_at'] as String?))})}.',
                      style: text.bodySmall,
                    ),
                  ],
                ),
            ],
          ),
        ],
      );
    },
  );
}

/// One thing that is watched, how much of it there is now, and who is told from which number.
class _Watched extends StatelessWidget {
  const _Watched(this.row);

  final Json row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    String said(String key) => strings('errors.legalWork.$key');
    final count = row['count'] as num?;

    return PanelRow(
      children: [
        FigureRow(
          start: Text(saidOf(strings, row['name']) ?? '', style: text.titleMedium),
          end: count == null
              ? Text(
                  said(row['none_because'] == 'withheld' ? 'withheld' : 'cannotBeCounted'),
                  style: text.bodySmall,
                )
              : Text(
                  isolated(formats.count(count)),
                  style: text.titleMedium?.copyWith(
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
        ),
        ProseText(saidOf(strings, row['counts']) ?? '', style: text.bodySmall),
        if (row['of_your_entities'] == true && row['none_because'] == null)
          ProseText(said('yours'), style: text.bodySmall),
        ProseText(
          together(strings, [
            '${said('from')}: ${isolated(formats.count(row['told_from'] as num?))}',
            '${said('who')}: ${saidOf(strings, row['told_to']) ?? ''}',
          ]),
          style: text.bodySmall,
        ),
        if (row['over'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(said('over'), Signal.danger),
          ),
      ],
    );
  }
}
