/// Where a company's books in Odoo show it trading, beside where somebody says it does.
///
/// Neither changes the other. An order from a country is not a decision to sell there, and a market
/// on record may have no order in it yet. Two Odoo companies are two sets of books: their rows stand
/// apart and are never added.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'paper_pieces.dart';

class BooksFootprint extends StatelessWidget {
  const BooksFootprint(this.desk, {super.key});

  final CompanyDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: desk.record.footprint,
    builder: (context, seen) {
      final strings = Strings.of(context);
      final waiting = (mapOf(seen['books'])['to_confirm'] as num? ?? 0).toInt();
      final between = strings('legal.activity.seenBetween', {
        'span': formatsOf(context).range('${seen['from']}', '${seen['to']}'),
      });

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          for (final (at, side) in rowsOf(seen['sides']).indexed)
            _side(context, side, note: at == 0 ? between : null),
          if (waiting > 0)
            ProseText(
              strings.plural('legal.twin.toConfirm', waiting),
              style: Theme.of(context).textTheme.bodySmall,
            ),
        ],
      );
    },
  );

  Widget _side(BuildContext context, Json side, {String? note}) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final observed = mapOf(side['observed']);
    final books = {
      for (final company in rowsOf(observed['companies'])) company['id']: company['name'],
    };
    final metrics = [for (final metric in listOf(observed['metrics'])) '$metric'];
    // Null where the books were not read: what they would have shown is then not known.
    final notStated = listOf(side['seen_and_not_stated']);
    final notSeen = listOf(side['stated_and_not_seen']);
    final rows = rowsOf(observed['rows']);

    Widget country(Object? code, {Object? whose, required bool stated}) => FigureRow(
      start: Text(
        together(strings, [
          code == null ? strings('legal.activity.noCountry') : countryIn(strings, '$code'),
          if (whose != null) named(whose),
        ]),
        style: text.labelLarge,
      ),
      end: Text(
        strings(stated ? 'legal.activity.stated' : 'legal.activity.isNotStated'),
        style: text.bodySmall,
      ),
    );

    return Panel(
      title: strings('legal.activity.inBooks', {'what': nameOf(strings, side) ?? ''}),
      note: note,
      rows: [
        if (rows.isEmpty && notSeen.isEmpty)
          PanelRow(children: [ProseText(strings('legal.activity.seen.${observed['state']}'))]),
        for (final row in rows)
          PanelRow(
            children: [
              country(
                row['country'],
                whose: books.length > 1 ? books[row['company_id']] : null,
                stated: row['country'] != null && !notStated.contains(row['country']),
              ),
              for (final metric in metrics)
                if (mapOf(row['figures'])[metric] case final figure?)
                  FigureRow(
                    start: Text(strings('legal.activity.metric.$metric'), style: text.bodyMedium),
                    end: MetricText(Metric.from(figure), kind: MetricKind.count),
                  ),
            ],
          ),
        for (final code in notSeen)
          PanelRow(
            children: [
              country(code, stated: true),
              Text(strings('legal.activity.notSeen'), style: text.bodySmall),
            ],
          ),
      ],
    );
  }
}
