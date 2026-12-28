/// An entry of a group: what it is for, what shows that it is right, and its lines, which come to
/// the same on both sides.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../legal/paper_pieces.dart' show Panel, PanelRow;
import 'group_pieces.dart';

class EntryBody extends StatelessWidget {
  const EntryBody(this.entry, {super.key});

  final Json entry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    String word(String key) => strings('consolidation.entry.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          title: word('about'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 10,
            children: [
              for (final (what, words) in [
                ('kind', said(strings, entry['kind'])),
                ('reason', isolated('${entry['reason']}')),
                ('evidence', isolated('${entry['evidence']}')),
              ])
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 1,
                  children: [
                    Text(word(what), style: theme.bodySmall),
                    ProseText(words, style: theme.bodyLarge),
                  ],
                ),
            ],
          ),
        ),
        Panel(
          title: word('lines'),
          rows: [for (final line in rowsOf(entry['lines'])) _line(context, line)],
          foot: AmountRow(word('total'), Metric.from(entry['total'])),
        ),
      ],
    );
  }

  Widget _line(BuildContext context, Json line) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    String word(String key) => strings('consolidation.entry.$key');
    final side = line['debit'] == null ? 'credit' : 'debit';

    return PanelRow(
      children: [
        FigureRow(
          start: ProseText(
            accountIn({
              'code': line['account_code'],
              'name': inLanguage(strings, line['account_name'], line['account_name_ar']),
            }),
            style: theme.bodyLarge,
          ),
          end: MetricText(Metric.from(line[side]), strong: true),
        ),
        ProseText(
          together(strings, [
            word(side),
            mapOrNull(line['company']) == null
                ? word('wholeGroup')
                : companyIn(strings, line['company']),
          ]),
          style: theme.bodySmall,
        ),
        if (line['description'] case final words?)
          ProseText(isolated('$words'), style: theme.bodySmall),
      ],
    );
  }
}
