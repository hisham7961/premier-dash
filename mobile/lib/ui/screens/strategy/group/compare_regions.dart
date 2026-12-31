/// Where each of several companies sold, book by book: its countries as one length, a country in the same hue at all
/// of them, and under a press what each of them came to.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/figures.dart' show figureNotes;
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/charts.dart' show Lengths, hueOfPart;
import '../parts/said.dart';
import 'group_words.dart';

/// Those a part has nothing of: the ones with one reason together, and the reason once.
List<Widget> rowsWithout(List<(String, String)> of, BuildContext context) => [
  for (final why in {for (final one in of) one.$2})
    EntryRow(
      name: formatsOf(context).list([
        for (final one in of)
          if (one.$2 == why) one.$1,
      ]),
      about: why,
    ),
];

class WhereTheySell extends StatelessWidget {
  const WhereTheySell(this.answer, {super.key, this.company});

  final Json answer;

  /// The one that stands open. The first of them where none is said.
  final Object? company;

  /// As many countries have a hue of their own. Those after them share the quiet one.
  static const _most = 5;

  static Metric _sold(Json row) => Metric.from(mapOf(row['metrics'])['invoiced_revenue']);

  static String _keyOf(Json row) => '${mapOf(row['keys'])['country'] ?? ''}';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final called = calledIn(context, answer.scope['companies']);
    final all = rowsOf(answer['data']);
    final open = company ?? all.where((one) => one['state'] == 'told').firstOrNull?['company_id'];
    final names = <String, String>{};
    for (final one in all) {
      for (final book in rowsOf(one['books'])) {
        for (final row in rowsOf(book['rows'])) {
          names.putIfAbsent(_keyOf(row), () => _nameOf(context, row));
        }
      }
    }
    final order = names.keys.toList();

    return RowPanel(
      title: told(context, 'compare.regions'),
      about: told(context, 'compare.regionsNote'),
      children: [
        if (order.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ExcludeSemantics(
              child: Wrap(
                spacing: Space.three,
                runSpacing: Space.one,
                children: [
                  for (final key in order.take(_most))
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      spacing: 6,
                      children: [
                        HueMark((_) => _hueOf(context, order, key)),
                        Flexible(child: Text(names[key]!, style: context.type.bodySmall)),
                      ],
                    ),
                ],
              ),
            ),
          ),
        for (final one in all)
          if (one['state'] == 'told')
            for (final book in rowsOf(one['books']))
              _book(
                context,
                book,
                order,
                name: called(one['company_id']),
                isOpen: one['company_id'] == open,
              ),
        ...rowsWithout([
          for (final one in all)
            if (one['state'] != 'told')
              (called(one['company_id']), sentenceOf(strings, one['said']) ?? notKnown(context)),
        ], context),
      ],
    );
  }

  HueStep _hueOf(BuildContext context, List<String> order, String key) {
    final place = order.indexOf(key);

    return place < _most ? hueOfPart(place, context.hues) : context.hues.mute;
  }

  String _nameOf(BuildContext context, Json row) => isolated(
    countryName(Strings.of(context), mapOf(row['keys'])['country']) ??
        '${mapOf(row['labels'])['country'] ?? told(context, 'compare.noCountry')}',
  );

  Widget _book(
    BuildContext context,
    Json book,
    List<String> order, {
    required String name,
    required bool isOpen,
  }) {
    final formats = formatsOf(context);
    final rows = rowsOf(book['rows']);
    final all = shareOf(book['countries_in_all']) ?? rows.length;
    final total = Metric.from(book['total']);
    // What was given back can be more than what was sold, and is no share of anything.
    double sold(Json row) => (shareOf(_sold(row).raw) ?? 0).toDouble().clamp(0, double.infinity);

    return FoldRow(
      key: ValueKey(('sells', name, book['name'], isOpen)),
      name: name,
      about: isolated('${book['name'] ?? ''}'),
      figure: MetricText(total, strong: true),
      isOpen: isOpen,
      beneath: rows.isEmpty
          ? null
          : ExcludeSemantics(
              child: Lengths(
                [
                  [for (final row in rows) (sold(row), _hueOf(context, order, _keyOf(row)))],
                ],
                most: total.isAvailable ? shareOf(total.raw)?.toDouble() : null,
                high: 18,
              ),
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SaidLines([
            for (final note in figureNotes([('', total)], Strings.of(context), basis: true))
              note.text,
          ], isQuiet: true),
          if (rows.isEmpty) ProseText(told(context, 'compare.noSales')),
          for (final row in rows)
            EntryRow(
              name: _nameOf(context, row),
              lead: HueMark((_) => _hueOf(context, order, _keyOf(row))),
              figure: MetricText(_sold(row)),
            ),
          if (all > rows.length)
            ProseText(
              told(context, 'compare.firstOf', {
                'n': formats.count(rows.length),
                'of': formats.count(all),
              }),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
        ],
      ),
    );
  }
}
