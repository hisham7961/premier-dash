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
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'law_pieces.dart' show IfAny;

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
            StateLine([
              Caution(title: strings.plural('legal.twin.toConfirm', waiting), isGrave: true),
            ]),
        ],
      );
    },
  );

  Widget _side(BuildContext context, Json side, {String? note}) {
    final strings = Strings.of(context);
    final observed = mapOf(side['observed']);
    final books = {
      for (final company in rowsOf(observed['companies'])) company['id']: company['name'],
    };
    final metrics = [for (final metric in listOf(observed['metrics'])) '$metric'];
    // Null where the books were not read: what they would have shown is then not known.
    final notStated = listOf(side['seen_and_not_stated']);
    final notSeen = listOf(side['stated_and_not_seen']);
    final rows = rowsOf(observed['rows']);
    bool isStated(Json row) => row['country'] != null && !notStated.contains(row['country']);
    String word(bool stated) =>
        strings(stated ? 'legal.activity.stated' : 'legal.activity.isNotStated');
    // What is true of every country stands once, beside the name of the piece.
    final isOne = rows.isNotEmpty && notSeen.isEmpty && rows.map(isStated).toSet().length == 1;
    NewsMark mark(bool stated) => NewsMark(word(stated), news: stated ? News.calm : News.watch);
    String called(Object? code, {Object? whose}) => together(strings, [
      code == null ? strings('legal.activity.noCountry') : countryIn(strings, '$code'),
      if (whose != null) named(whose),
    ]);
    String counted(String metric, Json row) {
      final figure = Metric.from(mapOf(row['figures'])[metric]);

      return '${strings('legal.activity.metric.$metric')}: '
          '${figure.isAvailable ? formatsOf(context).count(int.tryParse('${figure.raw}') ?? 0) : figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))}';
    }

    return RowPanel(
      title: strings('legal.activity.inBooks', {'what': nameOf(strings, side) ?? ''}),
      about: [
        ?note,
        if (rows.isNotEmpty && metrics.isNotEmpty)
          strings('legal.activity.metric.${metrics.first}'),
      ].join('\n').ifAny,
      children: [
        if (isOne)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: mark(isStated(rows.first)),
            ),
          ),
        if (rows.isEmpty && notSeen.isEmpty)
          SaidInstead(strings('legal.activity.seen.${observed['state']}')),
        if (rows.isNotEmpty && metrics.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: InHue(
              (hues) => hues.sky,
              child: Bars(measure: const Measure(decimals: 0), [
                for (final row in rows)
                  Bar(
                    called(
                      row['country'],
                      whose: books.length > 1 ? books[row['company_id']] : null,
                    ),
                    Metric.from(mapOf(row['figures'])[metrics.first]).decimal,
                    news: isOne || isStated(row) ? null : context.hues.amber.hue,
                    about: together(strings, [
                      if (!isOne) word(isStated(row)),
                      for (final metric in metrics.skip(1))
                        if (mapOf(row['figures'])[metric] != null) counted(metric, row),
                    ]),
                  ),
              ]),
            ),
          ),
        for (final code in notSeen)
          EntryRow(name: called(code), about: strings('legal.activity.notSeen'), state: mark(true)),
      ],
    );
  }
}
