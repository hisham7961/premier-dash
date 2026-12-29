/// An entry of a group: what it is for, what shows that it is right, and its lines, which come to
/// the same on both sides.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'group_pieces.dart';

class EntryBody extends StatelessWidget {
  const EntryBody(this.entry, {super.key});

  final Json entry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.entry.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Tile(
          title: word('lines'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final line in rowsOf(entry['lines'])) _line(context, line)],
          ),
        ),
        Tile(
          title: word('about'),
          child: Pairs([
            (word('kind'), said(strings, entry['kind'])),
            (word('reason'), isolated('${entry['reason']}')),
            (word('evidence'), isolated('${entry['evidence']}')),
          ]),
        ),
      ],
    );
  }

  Widget _line(BuildContext context, Json line) {
    final strings = Strings.of(context);
    String word(String key) => strings('consolidation.entry.$key');
    final side = line['debit'] == null ? 'credit' : 'debit';

    return EntryRow(
      name: accountIn({
        'code': line['account_code'],
        'name': inLanguage(strings, line['account_name'], line['account_name_ar']),
      }),
      about: together(strings, [
        mapOrNull(line['company']) == null
            ? word('wholeGroup')
            : companyIn(strings, line['company']),
        if (line['description'] case final words?) isolated('$words'),
      ]),
      figure: Figure(Metric.from(line[side]), marked: false, style: EntryRow.figureStyle(context)),
      under: word(side),
    );
  }
}
