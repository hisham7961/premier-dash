/// Open risks counted by how bad and how likely: a grid to read at a glance on the black piece, what its marks mean, and
/// the same figures as a list for whoever cannot read the grid or whose letters are too large for it.
///
/// The count is printed in every cell, and the shade only repeats it. A cell nothing was recorded in
/// stays blank, because a nought there would say that somebody looked and found nothing.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'law_pieces.dart' show IfAny;
import '../../widgets/primitives.dart';

class RiskGrid extends StatelessWidget {
  const RiskGrid(this.grid, {super.key, required this.onOpen});

  /// `GET /legal/entities/{entity}/risk-heatmap`, its `data`.
  final Json grid;

  /// Given the filters that find exactly the risks a cell counted.
  final ValueChanged<Json> onOpen;

  /// Five columns stop being readable on a handset before the text is this much larger.
  static const _widest = 1.3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    if (rowsOf(grid['cells']).isEmpty) return SmallWords([strings('legal.risk.noneRecorded')]);
    if (MediaQuery.textScalerOf(context).scale(10) > 10 * _widest) {
      return RiskCells(grid, onOpen: onOpen, first: 3);
    }

    return Semantics(
      container: true,
      explicitChildNodes: true,
      label: strings('legal.risk.heat'),
      child: _Cells(grid, onOpen: onOpen),
    );
  }
}

/// What a mark of the grid stands for, and how many there are. What can be asked for on its own is pressed here.
class GridKey extends StatelessWidget {
  const GridKey(this.words, this.count, {super.key, this.isLate = false, this.onTap});

  final String words;
  final String count;
  final bool isLate;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final line = Row(
      mainAxisSize: MainAxisSize.min,
      spacing: Space.two,
      children: [
        SizedBox.square(
          dimension: 14,
          child: DecoratedBox(
            decoration: bead(
              context,
              null,
              corner: Corner.mark,
              edge: isLate ? context.hues.coral.hue : context.shades.text3,
              width: isLate ? 2 : 1,
            ),
          ),
        ),
        Flexible(child: Text(words, style: context.type.bodySmall)),
        Text(count, style: context.type.titleSmall),
        if (onTap != null) Icon(Signs.onward, size: 16, color: context.shades.text2),
      ],
    );
    if (onTap == null) {
      return ConstrainedBox(constraints: const BoxConstraints(minHeight: 32), child: line);
    }

    return Semantics(
      button: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: line),
      ),
    );
  }
}

int _number(Json cell, String key) => (cell[key] as num?)?.toInt() ?? 0;

/// Nothing in the cell but what the assistant proposed and nobody has confirmed.
bool _onlyProposed(Json cell) => _number(cell, 'count') == 0 && _number(cell, 'proposed') > 0;

class _Cells extends StatelessWidget {
  const _Cells(this.grid, {required this.onOpen});

  final Json grid;
  final ValueChanged<Json> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall;
    final cells = {
      for (final cell in rowsOf(grid['cells'])) ('${cell['severity']}', '${cell['axis']}'): cell,
    };
    final across = [for (final one in rowsOf(grid['axis_values'])) '${one['key']}'];
    final down = [
      for (final one in listOf(grid['severities']))
        if (one != 'none' || cells.keys.any((at) => at.$1 == one)) '$one',
    ];
    // Three shades, and never the darkest for one or two risks: there is little to compare.
    final most = cells.values.fold(3, (most, cell) => math.max(most, _number(cell, 'count')));

    Widget square(String severity, String likelihood) {
      final cell = cells[(severity, likelihood)];
      if (cell == null) {
        return Semantics(
          label: strings('legal.risk.heatNothing'),
          child: const _Square(shade: null),
        );
      }

      final (count, late) = (_number(cell, 'count'), _number(cell, 'overdue'));
      final proposed = _onlyProposed(cell) ? _number(cell, 'proposed') : 0;
      final remark = late > 0 ? strings.plural('legal.risk.heatLate', late) : null;

      return Semantics(
        button: true,
        label: [
          strings('legal.risk.severity.$severity'),
          strings('legal.risk.likelihood.$likelihood'),
          proposed > 0 ? strings.plural('legal.risk.heatProposed', proposed) : '$count',
          ?remark,
        ].join(strings.isArabic ? '، ' : ', '),
        excludeSemantics: true,
        onTap: () => onOpen(mapOf(cell['filter'])),
        child: _Square(
          shade: proposed > 0 ? 0 : (count / most * 3).ceil().clamp(1, 3),
          count: formatsOf(context).count(proposed > 0 ? proposed : count),
          isLate: late > 0,
          onTap: () => onOpen(mapOf(cell['filter'])),
        ),
      );
    }

    return Table(
      defaultVerticalAlignment: TableCellVerticalAlignment.middle,
      columnWidths: const {0: IntrinsicColumnWidth()},
      children: [
        TableRow(
          children: [
            const SizedBox.shrink(),
            for (final likelihood in across)
              TableCell(
                verticalAlignment: TableCellVerticalAlignment.bottom,
                child: Padding(
                  padding: const EdgeInsets.only(bottom: Space.one),
                  child: Text(
                    strings('legal.risk.likelihood.$likelihood'),
                    textAlign: TextAlign.center,
                    style: quiet,
                  ),
                ),
              ),
          ],
        ),
        for (final severity in down)
          TableRow(
            children: [
              Padding(
                padding: const EdgeInsetsDirectional.only(end: Space.two),
                child: Text(strings('legal.risk.severity.$severity'), style: quiet),
              ),
              for (final likelihood in across) square(severity, likelihood),
            ],
          ),
      ],
    );
  }
}

/// One to three from few to many, nought for a cell that holds only proposals, and null for one nothing was recorded in.
class _Square extends StatelessWidget {
  const _Square({required this.shade, this.count, this.isLate = false, this.onTap});

  final int? shade;
  final String? count;

  /// One of them is past the day the law gives.
  final bool isLate;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final sky = context.hues.sky;
    final ground = Ground.raised(context);
    final (color, ink) = switch (shade) {
      1 => (Color.lerp(ground, sky.hue, 0.24)!, context.shades.text),
      2 => (Color.lerp(ground, sky.hue, 0.5)!, context.shades.text),
      3 => (sky.hue, sky.on),
      0 => (Colors.transparent, context.shades.text2),
      _ => (Ground.raised(context).withValues(alpha: 0.6), context.shades.text),
    };

    return Padding(
      padding: const EdgeInsets.all(2),
      child: Material(
        color: color,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(Corner.inner),
          side: isLate
              ? BorderSide(color: context.hues.coral.hue, width: 2)
              : shade == 0
              ? BorderSide(color: context.shades.text3)
              : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: SizedBox(
            height: 44,
            child: Center(
              child: count == null
                  ? null
                  : Text(count!, style: context.type.titleMedium?.copyWith(color: ink)),
            ),
          ),
        ),
      ),
    );
  }
}

/// Every cell that counted something, on a line of its own.
class RiskCells extends StatelessWidget {
  const RiskCells(this.grid, {super.key, required this.onOpen, this.first});

  /// How many stand before somebody asks for the rest, where it stands before something else.
  final int? first;

  final Json grid;
  final ValueChanged<Json> onOpen;

  /// How many of them are confirmed, late or only proposed. A nought is left out: the count beside
  /// it says how many there are.
  List<String> _parts(Strings strings, Json cell) => [
    for (final (key, label) in const [
      ('settled', 'legal.risk.confirmed'),
      ('overdue', 'legal.risk.passed'),
      ('proposed', 'legal.risk.proposals'),
    ])
      if (_number(cell, key) case final number when number > 0)
        '${strings(label)}: ${isolated('$number')}',
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final order = [for (final one in listOf(grid['severities'])) '$one'];
    final cells = rowsOf(grid['cells'])
      ..sort(
        (a, b) => order.indexOf('${a['severity']}').compareTo(order.indexOf('${b['severity']}')),
      );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ShortList(first: first ?? cells.length, [
          for (final cell in cells)
            EntryRow(
              name: [
                strings('legal.risk.severity.${cell['severity']}'),
                strings('legal.risk.likelihood.${cell['axis']}'),
              ].join(' / '),
              about: together(strings, _parts(strings, cell)).ifAny,
              figureText: formatsOf(context).count(_number(cell, 'count')),
              onTap: () => onOpen(mapOf(cell['filter'])),
            ),
        ]),
        if (first == null) SmallWords([inLanguage(strings, grid['note'], grid['note_ar'])]),
      ],
    );
  }
}
