/// What an entity sold and bought over the same days: goods, services, subscriptions, imports,
/// purchases whose tax it owes itself, orders and expenses, and its sales by category of products.
///
/// They are the figures a rule is told. It asks for them by itself, because more than a dozen are
/// read for it and the first figure of the page does not wait for them. Where nobody said what some
/// lines were a figure is a span, and under its name stands what would settle it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/duties.dart' show wayOut;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'legal_links.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

class WhatIsTraded extends StatelessWidget {
  const WhatIsTraded({
    super.key,
    required this.auth,
    required this.filters,
    required this.entity,
    required this.about,
  });

  final AuthController auth;
  final FiltersController filters;
  final int entity;

  /// Over which days, and out of whose books.
  final Json about;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: Strings.of(context)('legal.crossBorder.traded.title'),
    load: () => CrossBorderRepository(auth.api, entity).traded(about),
    builder: _shown,
  );

  Widget _shown(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    String said(String key) => strings('legal.crossBorder.traded.$key');
    final data = mapOf(answer['data']);
    final meta = mapOf(answer['meta']);
    final sides = {
      for (final side in const ['sold', 'bought']) side: rowsOf(data[side]),
    };
    final lines = [for (final rows in sides.values) ...rows];
    final categories = mapOf(data['categories']);
    final named = categoryRows(strings, categories);

    if (whyNothingIsTraded(strings, lines) case final why?) {
      return Panel(title: said('title'), rows: [NothingYet(why)]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final MapEntry(key: side, value: rows) in sides.entries)
          _panel(context, said(side), [
            for (final row in rows)
              if (row['is_open'] == true) _line(context, row),
          ], tradedNotes(strings, rows)),
        if (categories['is_open'] == true && categories['why'] == null)
          _panel(context, said('byCategory'), [
            if (named.isEmpty) NothingYet(said('nothingSold')),
            for (final row in named) _line(context, row),
          ], tradedNotes(strings, named)),
        ExplainNotes([
          inLanguage(strings, meta['note'], meta['note_ar']),
          for (final row in lines)
            if (row['is_open'] == true && row['is_part'] != true && row['source'] != null)
              strings('legal.crossBorder.traded.about', {
                'name': labelOf(strings, row['called'], ''),
                'what': labelOf(strings, row['source'], ''),
              }),
        ]),
      ],
    );
  }

  Widget _panel(BuildContext context, String title, List<Widget> rows, List<String> notes) => Panel(
    title: title,
    rows: [
      ...rows,
      for (final note in notes)
        PanelRow(children: [ProseText(note, style: Theme.of(context).textTheme.bodySmall)]),
    ],
  );

  /// One figure, and under it why there may be more and what would settle that. Why there is none at
  /// all stands under the rows, once for all it holds for.
  Widget _line(BuildContext context, Json row) {
    final strings = Strings.of(context);
    final amount = Metric.from(row['amount']);
    final cure = mapOf(row['to_do']);
    final path = cure['path'];
    final open = path is String ? legalLink(context, path, auth: auth, filters: filters) : null;

    return Padding(
      padding: EdgeInsetsDirectional.only(start: row['is_part'] == true ? 16 : 0),
      child: RecordRow(
        title: isolated(labelOf(strings, row['called'], '')),
        end: MetricText(
          amount,
          kind: row['is_number'] == true ? MetricKind.count : MetricKind.money,
        ),
        lines: [
          if (row['at_least'] == true && amount.isAvailable)
            strings('legal.crossBorder.dealing.atLeast'),
          [
            if (amount.isAvailable || amount.isRange) labelOf(strings, row['because'], ''),
            labelOf(strings, cure, ''),
          ].where((words) => words.isNotEmpty).join(' '),
        ],
        children: [if (open != null) LinkText(wayOut(strings, '$path'), onTap: open)],
      ),
    );
  }
}
