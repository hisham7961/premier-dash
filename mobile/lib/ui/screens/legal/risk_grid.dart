/// Open risks counted by how bad and how likely: a grid to read at a glance, and the same figures as
/// a list beneath it.
///
/// The count is printed in every cell, and the shade only repeats it. A cell nothing was recorded in
/// stays blank, because a nought there would say that somebody looked and found nothing.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'paper_pieces.dart';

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
    final small = Theme.of(context).textTheme.bodySmall;
    final list = _CellList(grid, onOpen: onOpen);
    final note = inLanguage(strings, grid['note'], grid['note_ar']);
    final large = MediaQuery.textScalerOf(context).scale(10) > 10 * _widest;
    const inside = EdgeInsets.fromLTRB(16, 14, 16, 14);

    return Panel(
      title: strings('legal.risk.heat'),
      rows: [
        if (rowsOf(grid['cells']).isEmpty)
          Padding(
            padding: inside,
            child: Text(strings('legal.risk.noneRecorded'), style: small),
          )
        else if (large)
          Padding(padding: inside, child: list)
        else ...[
          Padding(
            padding: inside,
            child: _Cells(grid, onOpen: onOpen),
          ),
          FoldedPart(
            title: strings('legal.risk.asTable'),
            children: [
              list,
              if (note != null) ...[const SizedBox(height: 8), ProseText(note, style: small)],
            ],
          ),
        ],
      ],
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
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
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
        ].join(', '),
        excludeSemantics: true,
        child: _Square(
          shade: proposed > 0 ? 0 : (count / most * 3).ceil().clamp(1, 3),
          count: formatsOf(context).count(proposed > 0 ? proposed : count),
          remark: remark,
          onTap: () => onOpen(mapOf(cell['filter'])),
        ),
      );
    }

    final table = Table(
      defaultVerticalAlignment: TableCellVerticalAlignment.middle,
      columnWidths: const {0: FixedColumnWidth(62)},
      children: [
        TableRow(
          children: [
            const SizedBox.shrink(),
            for (final likelihood in across)
              TableCell(
                verticalAlignment: TableCellVerticalAlignment.bottom,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(1, 0, 1, 6),
                  child: Text(
                    strings('legal.risk.likelihood.$likelihood'),
                    textAlign: TextAlign.center,
                    style: theme.textTheme.labelSmall?.copyWith(color: colors.muted, height: 1.25),
                  ),
                ),
              ),
          ],
        ),
        for (final severity in down)
          TableRow(
            children: [
              Text(
                strings('legal.risk.severity.$severity'),
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: colors.text,
                  fontWeight: FontWeight.w500,
                ),
              ),
              for (final likelihood in across) square(severity, likelihood),
            ],
          ),
      ],
    );
    if (!cells.values.any(_onlyProposed)) return table;

    // The word for it is wider than a cell, so the outline is explained beneath.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        table,
        Row(
          spacing: 8,
          children: [
            SizedBox.square(
              dimension: 16,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  border: Border.all(color: colors.muted),
                  borderRadius: BorderRadius.circular(Corner.mark),
                ),
              ),
            ),
            Expanded(
              child: Text(strings('legal.risk.proposals'), style: theme.textTheme.bodySmall),
            ),
          ],
        ),
      ],
    );
  }
}

class _Square extends StatelessWidget {
  const _Square({required this.shade, this.count, this.remark, this.onTap});

  /// One to three from few to many, nought for a cell that holds only proposals, and null for one
  /// nothing was recorded in.
  final int? shade;
  final String? count;
  final String? remark;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final (ground, ink) = switch (shade) {
      1 => (colors.heat[0], colors.text),
      2 => (colors.heat[1], colors.text),
      // The page's own ground as the ink: white on the deep step by day, dark on the pale one by night.
      3 => (colors.heat[3], theme.colorScheme.surfaceContainer),
      0 => (Colors.transparent, colors.muted),
      _ => (colors.subtle.withValues(alpha: 0.08), colors.text),
    };

    return Padding(
      padding: const EdgeInsets.all(1.5),
      child: Material(
        color: ground,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(Corner.mark),
          side: shade == 0 ? BorderSide(color: colors.muted) : BorderSide.none,
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 50),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 4),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  if (count case final figure?)
                    Text(
                      figure,
                      style: theme.textTheme.titleMedium?.copyWith(
                        color: ink,
                        fontWeight: FontWeight.w500,
                        height: 1.2,
                      ),
                    ),
                  if (remark case final words?)
                    Text(
                      words,
                      textAlign: TextAlign.center,
                      style: theme.textTheme.labelSmall?.copyWith(
                        color: ink,
                        fontWeight: FontWeight.w500,
                        height: 1.2,
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Every cell that counted something, on a line of its own.
class _CellList extends StatelessWidget {
  const _CellList(this.grid, {required this.onOpen});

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
    final theme = Theme.of(context);
    final formats = formatsOf(context);
    final order = [for (final one in listOf(grid['severities'])) '$one'];
    final cells = rowsOf(grid['cells'])
      ..sort(
        (a, b) => order.indexOf('${a['severity']}').compareTo(order.indexOf('${b['severity']}')),
      );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (index, cell) in cells.indexed) ...[
          if (index > 0) const Divider(),
          Semantics(
            button: true,
            child: InkWell(
              onTap: () => onOpen(mapOf(cell['filter'])),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    FigureRow(
                      start: Text(
                        [
                          strings('legal.risk.severity.${cell['severity']}'),
                          strings('legal.risk.likelihood.${cell['axis']}'),
                        ].join(' / '),
                        style: theme.textTheme.bodyMedium,
                      ),
                      end: Text(
                        formats.count(_number(cell, 'count')),
                        style: theme.textTheme.bodyLarge?.copyWith(fontWeight: FontWeight.w500),
                      ),
                    ),
                    if (_parts(strings, cell) case final parts when parts.isNotEmpty)
                      Text(together(strings, parts), style: theme.textTheme.bodySmall),
                  ],
                ),
              ),
            ),
          ),
        ],
      ],
    );
  }
}
