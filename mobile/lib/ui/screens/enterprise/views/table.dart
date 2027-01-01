/// Rows with columns of one kind each, as a list: what each is called, what its page puts first, and the rest once it
/// is opened. Order and page are the server's, for a phone that sorted what it holds would put twenty-five rows out
/// of a thousand in order.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../kit/kit.dart';
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'figures.dart';
import 'opening_of.dart' show hueOfFigure;
import 'view_block.dart' show Drawn, drawn;
import 'view_scope.dart';

/// A cell in words. Null where it is a figure or a state, which are drawn, or there is nothing in it.
String? cellSaid(BuildContext context, ColumnOf column, Object? cell) {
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
  final small = context.type.bodySmall;
  final ask = scope.askForRows;
  final canSort = ask != null && block.columns.any((one) => one.sort != null);
  final look = RegisterLook.of(context, block);
  // Where no row differs the column is empty, and a name over it would be over nothing.
  final isColumnSaid = switch (look.figure) {
    final column? => block.rows.any(
      (row) => look.usual[column] != saidOrNot(context, column, row.cells[column.key]),
    ),
    null => false,
  };
  final isEstimateSaid =
      isColumnSaid &&
      look.figure!.type == 'figure' &&
      areEstimates([for (final row in block.rows) figureOf(row.cells[look.figure!.key])]);
  final usual = [
    for (final MapEntry(:key, :value) in look.usual.entries) '${key.title.of(strings)}: $value',
  ].joinedIn(strings);

  return drawn(
    head: [
      if (note != null) ProseText(note, style: small),
      if (block.rows.isEmpty) ProseText(groundSay(strings, 'pastTheEnd')),
      // Before the rows, or a row that says nothing of it would be a riddle until the last.
      if (usual.isNotEmpty)
        ProseText(phoneSay(strings, 'unlessSaid', {'what': usual}), style: small),
      if (canSort || isColumnSaid && block.rows.length > 1)
        Row(
          spacing: Space.three,
          mainAxisAlignment: canSort ? MainAxisAlignment.spaceBetween : MainAxisAlignment.end,
          children: [
            if (canSort)
              Flexible(
                flex: 2,
                child: _Order(block, sort: scope.sort, ask: ask),
              ),
            // Over the column of figures what they are, once: every row says it again to whoever only hears it.
            if (look.figure case final column? when isColumnSaid)
              Flexible(
                child: ExcludeSemantics(
                  child: Wrap(
                    spacing: Space.two,
                    alignment: WrapAlignment.end,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(column.title.of(strings), style: small, textAlign: TextAlign.end),
                      if (isEstimateSaid) EstimateMark(strings('metric.estimate')),
                    ],
                  ),
                ),
              ),
          ],
        ),
    ],
    rows: [
      for (final row in block.rows)
        isEstimateSaid
            ? EstimateSaid(
                key: ValueKey(row.key),
                child: TableRowTile(block.columns, row, look: look),
              )
            : TableRowTile(block.columns, row, look: look, key: ValueKey(row.key)),
    ],
    foot: [
      for (final column in block.columns)
        if (block.sums[column.key] case final sum?)
          EntryRow(
            name: '${groundSay(strings, 'sum')}: ${column.title.of(strings)}',
            figure: ViewFigure(sum),
          ),
      ...whyLine(context, [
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

/// How the rows of one register are told: the figure at their end, what stands under their names, what nearly all of
/// them agree on and says itself once, and whether their order is that of their figures.
class RegisterLook {
  const RegisterLook._({
    this.figure,
    this.told = const [],
    this.kept = const [],
    this.usual = const {},
    this.longest,
  });

  factory RegisterLook.of(BuildContext context, TableBlock block) {
    final others = block.columns.skip(1).toList();
    // Where a page puts nothing first, its first two are.
    final main = switch (others.where((one) => one.isMain).toList()) {
      [] => others.take(2).toList(),
      final chosen => chosen,
    };
    // A figure most of the rows do not have tells them apart by nothing: the next that they do have ends them.
    bool isKnown(ColumnOf column) =>
        block.rows.where((row) {
              final one = figureOf(row.cells[column.key]);
              return one != null && (one.isAvailable || one.isRange);
            }).length *
            3 >
        block.rows.length;
    final figures = [
      ...main.where((one) => one.type == 'figure'),
      if (main.any((one) => one.type == 'figure'))
        ...others.where((one) => one.type == 'figure' && !main.contains(one)),
    ];
    final figure =
        figures.where(isKnown).firstOrNull ??
        figures.firstOrNull ??
        main.where((one) => one.type == 'day').firstOrNull;
    final rest = others.where((one) => !main.contains(one) && one != figure).toList();
    // Where the rows open, a whole paragraph in each of them waits there: a list of names is looked through first.
    bool isParagraph(ColumnOf column) {
      if (rest.isEmpty || column.type != 'words') return false;
      final lengths = [
        for (final row in block.rows) ?cellSaid(context, column, row.cells[column.key])?.length,
      ];

      return lengths.isNotEmpty && lengths.fold(0, (sum, one) => sum + one) > lengths.length * 140;
    }

    final long = main.where((one) => one != figure && isParagraph(one)).toList();
    rest.insertAll(0, long);
    // One thing alone is not hidden behind a press.
    final told = [
      ...main.where((one) => one != figure && !long.contains(one)),
      if (rest.length == 1) rest.first,
    ];

    return RegisterLook._(
      figure: figure,
      told: told,
      kept: rest.length > 1 ? rest : const [],
      usual: {
        for (final column in [?figure, ...told]) column: ?_usualOf(context, block, column),
      },
      longest: figure == null || block.page > 1 ? null : _ranked(block, figure),
    );
  }

  final ColumnOf? figure;
  final List<ColumnOf> told;
  final List<ColumnOf> kept;
  final Map<ColumnOf, String> usual;

  /// The longest of the figures, where the server ranks its rows by them. Prices of different things have no bars.
  final double? longest;

  static String? _usualOf(BuildContext context, TableBlock block, ColumnOf column) {
    if (block.rows.length < 4) return null;
    final times = <String, int>{};
    for (final row in block.rows) {
      final said = saidOrNot(context, column, row.cells[column.key]);
      times[said] = (times[said] ?? 0) + 1;
    }
    final most = times.entries.reduce((one, other) => other.value > one.value ? other : one);

    return most.value * 3 >= block.rows.length * 2 ? most.key : null;
  }

  static double? _ranked(TableBlock block, ColumnOf column) {
    final figures = [
      for (final row in block.rows)
        if (figureOf(row.cells[column.key]) case final one? when one.isAvailable) one,
    ];
    if (figures.length < 3 || figures.length * 2 < block.rows.length) return null;
    if ({for (final one in figures) one.currency ?? one.meta['unit']}.length > 1) return null;
    final places = [for (final one in figures) placeOf(one) ?? -1];
    for (final (at, place) in places.indexed) {
      if (place < 0 || at > 0 && place > places[at - 1]) return null;
    }

    return places.first > places.last ? places.first : null;
  }
}

/// A cell in words, also where there is nothing in it.
String saidOrNot(BuildContext context, ColumnOf column, Object? cell) =>
    cellSaid(context, column, cell) ?? groundSay(Strings.of(context), 'notKnown');

String _inTotal(BuildContext context, TableBlock block) =>
    phoneSay(Strings.of(context), 'inTotal', {'n': isolated(formatsOf(context).count(block.all))});

/// A row is called by its first cell, or by what it is where the server names nobody: a stroke stands there then.
ColumnOf _namedBy(BuildContext context, List<ColumnOf> columns, RowOf row) =>
    columns
        .where((one) => one == columns.first || one.type == 'words')
        .where((one) => !const {null, '-'}.contains(cellSaid(context, one, row.cells[one.key])))
        .firstOrNull ??
    columns.first;

String _nameOf(BuildContext context, List<ColumnOf> columns, RowOf row) {
  final column = _namedBy(context, columns, row);

  return cellSaid(context, column, row.cells[column.key]) ??
      groundSay(Strings.of(context), 'unnamed');
}

class TableRowTile extends StatelessWidget {
  const TableRowTile(this.columns, this.row, {super.key, required this.look});

  final List<ColumnOf> columns;
  final RowOf row;
  final RegisterLook look;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(ColumnOf column) => saidOrNot(context, column, row.cells[column.key]);
    bool isUsual(ColumnOf column) => look.usual[column] == said(column);
    final states = look.told.where((one) => one.type == 'state' && row.cells[one.key] != null);
    // What wants a hand has its colour, what stands as it should is a word.
    final marked = states.where((one) => _toneOf(one) != null && !isUsual(one)).firstOrNull;
    final called = _namedBy(context, columns, row);
    final told = [
      for (final column in look.told)
        if (column != marked && column != called && !isUsual(column))
          column.type == 'state' && row.cells[column.key] != null
              ? said(column)
              : '${column.title.of(strings)}: ${said(column)}',
    ].joinedIn(strings);
    final figure = look.figure;
    final value = figure == null || isUsual(figure) ? null : row.cells[figure.key];
    final hasEnd = figure != null && !isUsual(figure);
    final isLong = figure?.type == 'figure' && figureSaid(strings, figureOf(value)).length > 22;
    final end = !hasEnd
        ? null
        : Semantics(
            label: figure.title.of(strings),
            child: figure.type == 'figure'
                ? ViewFigure(figureOf(value))
                : Text(said(figure), style: context.type.bodyMedium),
          );
    // A state in the same tone says it already, with its word.
    final tone = row.tone != null && !states.any((one) => _toneOf(one) == row.tone)
        ? row.tone
        : null;
    final state = marked != null
        ? NewsMark(said(marked), news: newsOfTone(_toneOf(marked)))
        : tone == null || newsOfTone(tone) == News.calm
        ? null
        : NewsMark(groundSay(strings, 'tone.$tone'), news: newsOfTone(tone));
    final bar = switch (look.longest) {
      final longest? when figureOf(value)?.isAvailable ?? false => LengthBar.of(
        figureOf(value)!,
        longest,
        color: hueOfFigure(figure!.key)(context.hues).hue,
      ),
      _ => null,
    };
    final beneath = isLong && end != null
        ? Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.one,
            children: [end, ?bar],
          )
        : bar;
    final opens = context.opens(row.link);
    final name = _nameOf(context, columns, row);

    return look.kept.isEmpty
        ? EntryRow(
            name: name,
            about: told.isEmpty ? null : told,
            state: state,
            figure: isLong ? null : end,
            beneath: beneath,
            goesOn: opens != null,
            onTap: opens,
          )
        : FoldRow(
            name: name,
            about: told.isEmpty ? null : told,
            state: state,
            figure: isLong ? null : end,
            beneath: beneath,
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final column in look.kept)
                  MergeSemantics(
                    child: FigureRow(
                      start: Text(column.title.of(strings), style: context.type.bodySmall),
                      end: column.type == 'figure'
                          ? ViewFigure(figureOf(row.cells[column.key]))
                          : ProseText(said(column), style: context.type.bodyMedium),
                    ),
                  ),
                if (opens != null)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Act(strings('kit.open'), onPressed: opens),
                  ),
              ],
            ),
          );
  }

  String? _toneOf(ColumnOf column) => switch (mapOf(row.cells[column.key])['tone']) {
    final String tone when newsOfTone(tone) != News.calm => tone,
    _ => null,
  };
}

/// A tone as the kit tells it. What is good is the usual, and has no colour in a list.
News newsOfTone(String? tone) => switch (tone) {
  'act' => News.critical,
  'watch' => News.watch,
  _ => News.calm,
};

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

    return ScopePick(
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

extension on List<String> {
  /// One line of them. A sentence another follows gives up its full stop, or it would stand before the comma.
  String joinedIn(Strings strings) => [
    for (final (at, one) in indexed)
      at == length - 1 ? one : one.replaceFirst(RegExp(r'(?<!\.)\.$'), ''),
  ].join(strings.isArabic ? '، ' : ', ');
}
