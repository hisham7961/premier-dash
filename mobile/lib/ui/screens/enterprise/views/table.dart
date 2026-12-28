/// Rows with columns of one kind each, as a list: what each is called, what its page puts first, and the rest once it
/// is opened. Order and page are the server's, for a phone that sorted what it holds would put twenty-five rows out
/// of a thousand in order.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../kit/signs.dart';
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show PressField, formatsOf;
import '../../legal/compliance_pieces.dart';
import 'figures.dart';
import 'view_block.dart' show Drawn, drawn;
import 'view_scope.dart';

/// A cell in words. Null where it is a figure or a state, which are drawn, or there is nothing in it.
String? _cellSaid(BuildContext context, ColumnOf column, Object? cell) {
  if (cell == null) return null;
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return switch (column.type) {
    'day' => formats.date('$cell'),
    'moment' => formats.dateTime('$cell'),
    'figure' => figureSaid(strings, figureOf(cell)),
    'state' => Told.from(mapOf(cell)['said'])?.of(strings),
    _ => switch (Told.from(cell)) {
      Told(isName: true, :final en?) => isolated(en),
      final said? => said.of(strings),
      null => cell is num ? isolated('$cell') : null,
    },
  };
}

Drawn tableDrawn(BuildContext context, TableBlock block, {String? note}) {
  final strings = Strings.of(context);
  final scope = ViewScope.of(context);
  final small = Theme.of(context).textTheme.bodySmall;
  final ask = scope.askForRows;
  final canSort = ask != null && block.columns.any((one) => one.sort != null);

  return drawn(
    head: [
      if (note != null) ProseText(note, style: small),
      if (canSort) _Order(block, sort: scope.sort, ask: ask),
      if (block.rows.isEmpty) ProseText(groundSay(strings, 'pastTheEnd')),
    ],
    rows: [for (final row in block.rows) TableRowTile(block.columns, row, key: ValueKey(row.key))],
    foot: [
      for (final column in block.columns)
        if (block.sums[column.key] case final sum?)
          FactRow(
            '${groundSay(strings, 'sum')}: ${column.title.of(strings)}',
            child: ViewFigure(sum),
          ),
      ...whyMissing(context, [
        for (final column in block.columns)
          if (column.type == 'figure')
            for (final row in block.rows)
              (_nameOf(context, block.columns, row), figureOf(row.cells[column.key])),
      ]),
      if (block.pages > 1 || block.page > 1)
        if (ask == null)
          ProseText('${groundSay(strings, 'firstOnly')} ${_inTotal(context, block)}', style: small)
        else
          _Pages(block, ask: ask),
    ],
  );
}

String _inTotal(BuildContext context, TableBlock block) =>
    phoneSay(Strings.of(context), 'inTotal', {'n': isolated(formatsOf(context).count(block.all))});

/// A row is called by its first cell.
String _nameOf(BuildContext context, List<ColumnOf> columns, RowOf row) =>
    _cellSaid(context, columns.first, row.cells[columns.first.key]) ??
    groundSay(Strings.of(context), 'unnamed');

class TableRowTile extends StatefulWidget {
  const TableRowTile(this.columns, this.row, {super.key});

  final List<ColumnOf> columns;
  final RowOf row;

  @override
  State<TableRowTile> createState() => _TableRowTileState();
}

class _TableRowTileState extends State<TableRowTile> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final row = widget.row;
    final others = widget.columns.skip(1).toList();
    // Where a page puts nothing first, its first two are.
    final main = switch (others.where((one) => one.isMain).toList()) {
      [] => others.take(2).toList(),
      final chosen => chosen,
    };
    final rest = others.where((one) => !main.contains(one)).toList();
    final seen = _isOpen ? others : main;
    final states = seen.where((one) => one.type == 'state' && row.cells[one.key] != null);

    return RowTile(
      title: _nameOf(context, widget.columns, row),
      onTap: context.opens(row.link),
      chips: [
        // A state in the same tone says it already, with its word.
        if (row.tone != null && !states.any((one) => mapOf(row.cells[one.key])['tone'] == row.tone))
          ToneMark(row.tone),
        for (final column in states)
          StateChip(
            _cellSaid(context, column, row.cells[column.key]) ?? groundSay(strings, 'notKnown'),
            signalOf(mapOf(row.cells[column.key])['tone'] as String?),
          ),
      ],
      children: [
        for (final column in seen)
          if (!states.contains(column))
            MergeSemantics(
              child: FigureRow(
                start: Text(column.title.of(strings), style: Theme.of(context).textTheme.bodySmall),
                end: column.type == 'figure'
                    ? ViewFigure(figureOf(row.cells[column.key]))
                    : ProseText(
                        _cellSaid(context, column, row.cells[column.key]) ??
                            groundSay(strings, 'notKnown'),
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
              ),
            ),
        if (rest.isNotEmpty)
          FootButton(
            phoneSay(strings, _isOpen ? 'less' : 'more'),
            () => setState(() => _isOpen = !_isOpen),
          ),
      ],
    );
  }
}

class _Order extends StatelessWidget {
  const _Order(this.block, {required this.sort, required this.ask});

  final TableBlock block;
  final String? sort;
  final AskForRows ask;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final usual = phoneSay(strings, 'sortUsual');
    final choices = [
      ('', usual, null as String?),
      for (final column in block.columns)
        if (column.sort case final key?)
          for (final sort in [key, '-$key'])
            (
              sort,
              phoneSay(strings, _orderOf(column.type, sort.startsWith('-')), {
                'column': column.title.of(strings),
              }),
              null as String?,
            ),
    ];

    return PressField(
      label: phoneSay(strings, 'sortBy'),
      value: choices.where((one) => one.$1 == (sort ?? '')).firstOrNull?.$2 ?? usual,
      onTap: () async {
        final chosen = await showChoiceSheet<String>(
          context,
          title: phoneSay(strings, 'sortBy'),
          value: sort ?? '',
          choices: choices,
        );
        if (chosen != null && chosen != (sort ?? '')) ask(sort: chosen);
      },
    );
  }

  /// A sort is named as it is usual for its column, figures and days from the top, and with a minus turned round.
  static String _orderOf(String type, bool isTurned) => switch (type) {
    'figure' => isTurned ? 'sortUp' : 'sortDown',
    'day' || 'moment' => isTurned ? 'sortOldest' : 'sortNewest',
    _ => isTurned ? 'sortZtoA' : 'sortAtoZ',
  };
}

class _Pages extends StatelessWidget {
  const _Pages(this.block, {required this.ask});

  final TableBlock block;
  final AskForRows ask;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final page = block.page;

    return Row(
      children: [
        IconButton(
          // Back from beyond the last page is to the last one.
          onPressed: page <= 1 ? null : () => ask(page: (page - 1).clamp(1, block.pages)),
          tooltip: phoneSay(strings, 'rowsBefore'),
          icon: const Icon(Signs.back),
        ),
        Expanded(
          child: Text(
            [
              phoneSay(strings, 'rows', {
                'page': isolated(formats.count(page)),
                'pages': isolated(formats.count(block.pages)),
              }),
              _inTotal(context, block),
            ].join('\n'),
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ),
        IconButton(
          onPressed: page >= block.pages ? null : () => ask(page: page + 1),
          tooltip: phoneSay(strings, 'rowsAfter'),
          icon: const Icon(Signs.onward),
        ),
      ],
    );
  }
}
