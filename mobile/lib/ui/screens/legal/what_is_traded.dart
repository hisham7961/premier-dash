/// What an entity sold and bought over the same days: goods, services, subscriptions, imports,
/// purchases whose tax it owes itself, orders and expenses, and its sales by category of products.
///
/// They are the figures a rule is told. It asks for them by itself, because more than a dozen are
/// read for it and the first figure of the page does not wait for them. Where nobody said what some
/// lines were a figure is a span, and under its name stands what would settle it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart' show Decimal;
import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/duties.dart' show wayOut;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'across_border.dart';
import 'area_pieces.dart';
import 'legal_links.dart';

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
      return RowPanel(
        title: said('title'),
        children: [
          SmallWords([why]),
        ],
      );
    }

    String? about(Json row) =>
        row['is_open'] == true && row['is_part'] != true && row['source'] != null
        ? strings('legal.crossBorder.traded.about', {
            'name': labelOf(strings, row['called'], ''),
            'what': labelOf(strings, row['source'], ''),
          })
        : null;
    final isOpen = categories['is_open'] == true && categories['why'] == null;

    return Sides([
      for (final MapEntry(key: side, value: rows) in sides.entries)
        RowPanel(
          title: said(side),
          children: [
            ..._lines(context, side, [
              for (final row in rows)
                if (row['is_open'] == true) row,
            ]),
            AmongRows([
              ...tradedNotes(strings, rows),
              if (side == 'sold' && isOpen && named.isEmpty) said('nothingSold'),
            ]),
            ..._cures(context, rows),
            HowFound([
              if (side == 'sold') inLanguage(strings, meta['note'], meta['note_ar']),
              for (final row in rows) about(row),
            ], name: strings('hint.workedOut')),
          ],
        ),
      if (isOpen && named.isNotEmpty) Aside(_categories(context, named)),
    ]);
  }

  /// The categories, the largest first; those that are left open one press away.
  Widget _categories(BuildContext context, List<Json> rows) {
    final strings = Strings.of(context);
    final notes = tradedNotes(strings, rows);
    final most = [for (final row in rows) sizeOf(Metric.from(row['amount']))].fold(0.0, math.max);

    return RowPanel(
      title: strings('legal.crossBorder.traded.byCategory'),
      foot: notes.isEmpty ? null : AmongRows(notes),
      children: [
        ShortList([
          for (final row in rows)
            EntryRow(
              name: isolated(labelOf(strings, row['called'], '')),
              figure: Figure(Metric.from(row['amount'])),
              beneath: laneOf(context, Metric.from(row['amount']), most, (hues) => hues.violet),
            ),
        ]),
      ],
    );
  }

  /// The whole first and what it is made of under it, each part on the length of the whole. What may be more is hatched
  /// and says what would settle it, once for the lines beside each other it holds for. Those that come to nought stand
  /// in one line, and those nobody can tell in their reason under the rows.
  List<Widget> _lines(BuildContext context, String side, List<Json> rows) {
    final strings = Strings.of(context);
    Metric amount(Json row) => Metric.from(row['amount']);
    String called(Json row) => labelOf(strings, row['called'], '');
    bool isKnown(Json row) => amount(row).isAvailable || amount(row).isRange;
    bool isNought(Json row) =>
        row['is_number'] != true &&
        row['at_least'] != true &&
        amount(row).isAvailable &&
        (Decimal.tryParse('${amount(row).raw}')?.isZero ?? false);
    final told = [
      for (final row in rows)
        if (isKnown(row) && !isNought(row)) row,
    ];
    final nought = rows.where(isNought).toList();
    HueStep hue(Spectrum hues) => side == 'sold' ? hues.violet : hues.coral;

    // What a part is held against: the line over it that is none.
    var whole = 0.0;
    final lines = <Widget>[];
    for (final (index, row) in told.indexed) {
      final isPart = row['is_part'] == true;
      if (!isPart) whole = sizeOf(amount(row));
      final isWhole = !isPart && index + 1 < told.length && told[index + 1]['is_part'] == true;
      final words = _settles(strings, row);
      final isLast = index + 1 == told.length || _settles(strings, told[index + 1]) != words;
      lines.add(
        Padding(
          padding: EdgeInsetsDirectional.only(start: isPart ? Space.four : 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              EntryRow(
                name: isolated(called(row)),
                about: row['at_least'] == true && amount(row).isAvailable
                    ? strings('legal.crossBorder.dealing.atLeast')
                    : null,
                figure: Figure(
                  amount(row),
                  kind: row['is_number'] == true ? MetricKind.count : MetricKind.money,
                  size: isWhole ? FigureSize.head : FigureSize.row,
                ),
                beneath: isPart || isWhole
                    ? laneOf(context, amount(row), whole, hue, high: isWhole ? 14 : 6)
                    : null,
              ),
              if (isLast && words.isNotEmpty) ...[
                SmallWords([words]),
                if (_wayOut(context, row) case (final says, final open)?) LeadsOn(says, open),
              ],
            ],
          ),
        ),
      );
    }

    return [
      ...lines,
      if (nought.isNotEmpty)
        ComesToNought([for (final row in nought) called(row)], amount(nought.first)),
    ];
  }

  /// What would settle the lines nobody can tell, whose reasons stand over it.
  List<Widget> _cures(BuildContext context, List<Json> rows) => [
    for (final row in rows)
      if (Metric.from(row['amount']) case final amount
          when row['is_open'] == true && !amount.isAvailable && !amount.isRange) ...[
        AmongRows([labelOf(Strings.of(context), row['to_do'], '')]),
        if (_wayOut(context, row) case (final says, final open)?) LeadsOn(says, open),
      ],
  ];

  /// Why there may be more of a line, and what would settle that.
  String _settles(Strings strings, Json row) => [
    labelOf(strings, row['because'], ''),
    labelOf(strings, row['to_do'], ''),
  ].where((words) => words.isNotEmpty).join(' ');

  /// The page on which it is settled, where this reader has it.
  (String, VoidCallback)? _wayOut(BuildContext context, Json row) {
    final path = mapOf(row['to_do'])['path'];
    final open = path is String ? legalLink(context, path, auth: auth, filters: filters) : null;

    return open == null ? null : (wayOut(Strings.of(context), '$path'), open);
  }
}
