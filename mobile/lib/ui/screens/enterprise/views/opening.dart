/// The first window of a page told by the server: the figure that answers it, drawn beside what is counted in the
/// same measure, and what waits for somebody gripping into it. What stands where is decided by `opening_of.dart`.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'course.dart';
import 'figures.dart';
import 'opening_of.dart';
import 'table.dart' show cellSaid, namedBy, newsOfTone;
import 'view_block.dart' show aroundTile, figureRows;
import 'view_scope.dart';

class ViewOpening extends StatelessWidget {
  const ViewOpening(this.opening, {super.key});

  final Opening opening;

  @override
  Widget build(BuildContext context) {
    if (!opening.waits) return _lead(context, null);

    return Gripping.isFor(context)
        ? Gripping(above: (grip) => _lead(context, grip), below: (grip) => _waiting(context, grip))
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(context, null), _waiting(context, null)],
          );
  }

  // ─── What answers ───

  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final (String title, List<Widget> Function(BuildContext context) parts) = switch (opening) {
      Opening(:final lead?) => (
        _isPlain ? lead.title.of(strings) : opening.figures!.title.of(strings),
        (context) => _figure(context, lead),
      ),
      Opening(beside: (_, final question)?) => (
        question.title.of(strings),
        (context) => [_BesideEachOther(opening.beside!)],
      ),
      Opening(by: (final column, final rows)?) => (
        column.title.of(strings),
        (context) => [_ByRow(opening.register!, column, rows)],
      ),
      Opening(:final register?) => (
        register.title.of(strings),
        (context) => _register(context, register),
      ),
      Opening(:final said?) => (said.title.of(strings), (context) => _sentences(context, said)),
      _ => (opening.figures!.title.of(strings), _unknown),
    };
    final opens = context.opens(opening.lead?.link);

    return Tile(
      title: title,
      rank: Rank.lead,
      grip: grip,
      // The corner that is gripped into has no room for a second one.
      onOpen: grip == null && opens != null ? (_) => opens() : null,
      child: Builder(
        builder: (context) {
          final says = _says(strings);
          final link = grip != null && opens != null
              ? WordLink(strings('kit.open'), onPressed: opens)
              : null;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ...parts(context),
              if (opening.lead != null) ...whyEstimated(context, opening),
              for (final one in says.take(math.max(0, says.length - 1)))
                ProseText(one, style: context.type.bodySmall),
              // The last words alone stand beside what grips in: what is over them keeps the whole width.
              if (says.isNotEmpty || grip != null)
                AboveGrip(
                  grip,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (says.lastOrNull case final one?)
                        ProseText(one, style: context.type.bodySmall),
                      ?link,
                    ],
                  ),
                ),
            ],
          );
        },
      ),
    );
  }

  /// What is said of the answer, under it.
  List<String> _says(Strings strings) => [
    for (final one in [
      if (!_isSaidAtOnce) opening.lead?.says,
      if (opening.lead != null) opening.figures?.says,
      // Where a column of it leads, what is said of the register stands at its own head.
      if (opening.by == null) opening.register?.says,
      opening.said?.says,
      opening.saysOf(opening.beside?.$1),
    ])
      if (one?.of(strings) case final says? when says.isNotEmpty) says,
  ];

  /// What is said of the figure stands right under it where other figures or a course follow: at the foot it would be
  /// read as said of the last of them.
  bool get _isSaidAtOnce =>
      opening.lead != null && (opening.course != null || opening.alike.isNotEmpty);

  /// Whether the figures are only called what every page calls them, or the one that leads is none of them: then the piece
  /// has the name of its figure.
  bool get _isPlain =>
      opening.isEnd ||
      switch (opening.figures?.title) {
        Told(en: 'At a glance') => true,
        _ => false,
      };

  List<Widget> _figure(BuildContext context, TileOf lead) {
    final strings = Strings.of(context);
    final share = lead.value.isAvailable && lead.value.meta['unit'] == 'percent'
        ? placeOf(lead.value)
        : null;
    final around = aroundTile(context, lead, isNoted: false);

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!_isPlain) Text(lead.title.of(strings), style: context.type.bodyMedium),
          if (isTold(lead.value))
            _Large(lead.value)
          else ...[
            Text(groundSay(strings, 'notKnown'), style: context.type.headlineMedium),
            const SizedBox(height: Space.one),
            ...whyMissing(context, [(lead.title.of(strings), lead.value)]),
          ],
        ],
      ),
      if (around.isNotEmpty || _isSaidAtOnce && (lead.says?.of(strings) ?? '').isNotEmpty)
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ...around,
            if (_isSaidAtOnce)
              if (lead.says?.of(strings) case final says? when says.isNotEmpty)
                ProseText(says, style: context.type.bodySmall),
          ],
        ),
      if (opening.course case final course?) ...[
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Text(course.title.of(strings), style: context.type.titleSmall),
            if (course.says?.of(strings) case final says?)
              ProseText(says, style: context.type.bodySmall),
            CoursePart(course),
            ...courseFoot(context, course),
          ],
        ),
      ] else if (opening.alike.isNotEmpty)
        _OnOneScale([lead, ...opening.alike])
      else if (share != null && share >= 0 && share <= 100)
        InHue(
          hueOfTile(lead),
          child: ShareDots(
            share,
            says: '${lead.title.of(strings)}: ${figureSaid(strings, lead.value)}',
            isEstimate: lead.value.isEstimate,
          ),
        ),
    ];
  }

  /// How many there are, and how those that came stand.
  List<Widget> _register(BuildContext context, TableBlock table) {
    final strings = Strings.of(context);
    final count = formatsOf(context).count(table.all > 0 ? table.all : table.rows.length);
    final tones = [for (final row in table.rows) toneOfRow(table, row)];
    int of(String tone) => tones.where((one) => one == tone).length;
    final kinds = <(String, int, HueStep Function(Spectrum hues))>[
      for (final (tone, hue) in <(String, HueStep Function(Spectrum hues))>[
        ('act', (hues) => hues.coral),
        ('watch', (hues) => hues.amber),
        ('good', (hues) => hues.teal),
      ])
        if (of(tone) > 0) (groundSay(strings, 'tone.$tone'), of(tone), hue),
    ];
    final other = tones.length - kinds.fold<int>(0, (sum, one) => sum + one.$2);
    final isWhole = table.pages < 2;
    final said = [
      for (final (word, number, _) in kinds)
        // One kind alone is all of them, and its number stands above it.
        kinds.length == 1 && other == 0
            ? word
            : '$word ${isolated(formatsOf(context).count(number))}',
    ].join(strings.isArabic ? '، ' : ', ');

    return [
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: Digits(
          Decimal.tryParse('${table.all > 0 ? table.all : table.rows.length}'),
          written: count,
          style: FigureSize.hero.style(context),
        ),
      ),
      // Of a register of many pages only the first rows are known, and a drawing would pass them off as all.
      if (isWhole && kinds.isNotEmpty) ...[
        CountDots([
          ...kinds,
          if (other > 0) (groundSay(strings, 'notKnown'), other, (hues) => hues.mute),
        ], says: said),
        Text(said, style: context.type.bodySmall),
      ],
    ];
  }

  List<Widget> _sentences(BuildContext context, SaidBlock said) {
    final strings = Strings.of(context);

    return [
      for (final (at, one) in said.sentences.indexed)
        _Told(
          open: context.opens(one.link),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.two,
            children: [
              if (one.tone != null) ToneMark(one.tone),
              Expanded(
                child: ProseText(
                  one.said.of(strings),
                  style: at == 0 && one.said.of(strings).length < 120
                      ? context.type.titleLarge
                      : context.type.bodyMedium,
                ),
              ),
            ],
          ),
        ),
    ];
  }

  /// What the page would tell, each over an empty place, and once why it cannot.
  List<Widget> _unknown(BuildContext context) {
    final strings = Strings.of(context);
    final tiles = opening.figures!.tiles;
    final meanings = [
      for (final tile in tiles)
        if (tile.says?.of(strings) case final says? when says.isNotEmpty)
          '${tile.title.of(strings)}: $says',
    ];

    return [
      Text(groundSay(strings, 'notKnown'), style: context.type.headlineMedium),
      Wrap(
        spacing: Space.three,
        runSpacing: Space.three,
        children: [
          for (final tile in tiles)
            ConstrainedBox(
              constraints: const BoxConstraints(minWidth: 96, maxWidth: 148),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.one,
                children: [
                  ExcludeSemantics(
                    child: SizedBox(
                      width: 72,
                      height: 14,
                      child: Hatched(
                        radius: BorderRadius.circular(Corner.mark),
                        step: 5,
                        color: context.shades.text3,
                      ),
                    ),
                  ),
                  Text(tile.title.of(strings), style: context.type.bodySmall),
                ],
              ),
            ),
        ],
      ),
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          ...whyMissing(context, [for (final tile in tiles) (tile.title.of(strings), tile.value)]),
          // More than two are a page of their own, and the step that brings the figures would stand under it.
          if (meanings.length > 2)
            StateLine([
              Caution(
                title: phoneSay(strings, 'meanings'),
                points: meanings,
                news: News.calm,
                sign: Signs.help,
              ),
            ], isInPiece: true)
          else
            for (final one in meanings) ProseText(one, style: context.type.bodySmall),
          if (opening.figures?.says?.of(strings) case final says? when says.isNotEmpty)
            ProseText(says, style: context.type.bodySmall),
        ],
      ),
    ];
  }

  // ─── What waits ───

  /// What is said of the part the matter was taken from, where nothing of that part is left beneath. Of a register that
  /// leads with its count it stands there.
  Told? get _saysOfIt => opening.saysOf(switch (opening) {
    Opening(:final matter?) =>
      opening.by == null && matter.$1.key == opening.register?.key ? null : matter.$1,
    Opening(:final sentence?) => sentence.$1,
    Opening(:final way?) => way.$1,
    _ => null,
  });

  Widget _waiting(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final signal = opening.signal;
    final matter = opening.matter;
    final link = switch (opening) {
      Opening(:final matter?) => matter.$2.link,
      Opening(:final sentence?) => sentence.$2.link,
      Opening(:final way?) => way.$2.link,
      _ => signal?.link,
    };
    final opens = context.opens(link);
    final tells = matter != null && signal == null && matter.$1.key == opening.register?.key
        ? _tells(matter.$1, matter.$2)
        : null;
    // Beside what it grips into there is room for a count, and none for a sum of money or an estimate.
    final isShort =
        signal != null &&
        signal.value.isAvailable &&
        !signal.value.isEstimate &&
        signal.value.currency == null &&
        figureSaid(strings, signal.value).length < 9;
    // The lime is for a step this reader can take.
    final rank = opens == null ? Rank.usual : Rank.signal;

    return Tile(
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: signal == null
                  ? switch (opening) {
                      Opening(:final matter?) => switch (tells) {
                        // The day it begins or what it comes to, where the lead has said the name of the register.
                        final column? when column.type == 'figure' => NameAndFigure(
                          least: 0,
                          way: Directionality.of(context),
                          children: [
                            Headline(column.title.of(strings)),
                            ViewFigure(
                              figureOf(matter.$2.cells[column.key]),
                              style: FigureSize.head.style(context),
                            ),
                          ],
                        ),
                        final column? => Headline(
                          cellSaid(context, column, matter.$2.cells[column.key]) ?? '',
                        ),
                        null => Headline(matter.$1.title.of(strings)),
                      },
                      Opening(:final sentence?) => Headline(sentence.$1.title.of(strings)),
                      Opening(:final way?) => Headline(way.$1.title.of(strings)),
                      _ => const SizedBox.shrink(),
                    }
                  : Headline(
                      signal.title.of(strings),
                      beside: isShort
                          ? ViewFigure(signal.value, style: FigureSize.high.style(context))
                          : null,
                    ),
            ),
            if (signal != null && !isShort)
              ViewFigure(signal.value, style: FigureSize.high.style(context)),
            if (signal != null) ...aroundTile(context, signal),
            if (matter case (final table, final row)) _Matter(table, row, told: tells),
            if (opening.sentence case (_, final one)?)
              ProseText(one.said.of(strings), style: context.type.titleMedium),
            if (opening.way case (_, final one)?) ...[
              Text(one.title.of(strings), style: context.type.titleLarge),
              if (one.says?.of(strings) case final says?) ProseText(says),
            ],
            if (_saysOfIt?.of(strings) case final says? when says.isNotEmpty)
              ProseText(says, style: context.type.bodySmall),
            if (opens != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(strings('kit.open'), onPressed: opens, kind: ActKind.main),
              ),
          ],
        ),
      ),
    );
  }
}

/// How the one that waits stands, in the word of the server.
/// The one thing of a row that stands over its name: how it stands, else its day, else its figure.
ColumnOf? _tells(TableBlock table, RowOf row) => [
  for (final type in const ['state', 'day', 'figure'])
    for (final column in table.columns.skip(1))
      if (column.type == type &&
          (type == 'state'
              ? Told.from(mapOf(row.cells[column.key])['said']) != null
              : type == 'figure'
              ? figureOf(row.cells[column.key])?.isAvailable ?? false
              : row.cells[column.key] != null))
        column,
].firstOrNull;

/// One column of a register as the answer. Counts lie on one scale. Money does not: each currency is a strip of its
/// own, divided by what it is for, with the largest of it in figures. Nothing is added up.
class _ByRow extends StatelessWidget {
  const _ByRow(this.table, this.column, this.rows);

  final TableBlock table;
  final ColumnOf column;
  final List<RowOf> rows;

  static final _order = <HueStep Function(Spectrum hues)>[
    (hues) => hues.coral,
    (hues) => hues.amber,
    (hues) => hues.sky,
    (hues) => hues.violet,
    (hues) => hues.teal,
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final name = table.columns.first;
    Metric valueOf(RowOf row) => figureOf(row.cells[column.key])!;
    String nameOf(RowOf row) => cellSaid(context, name, row.cells[name.key]) ?? '';
    final currencies = {for (final row in rows) ?valueOf(row).currency};
    if (currencies.isEmpty) {
      return InHue(
        (hues) => hues.coral,
        child: Bars([
          for (final row in rows)
            Bar(nameOf(row), valueOf(row).decimal, onTap: context.opens(row.link)),
        ]),
      );
    }
    final kinds = {for (final row in rows) nameOf(row)}.toList();
    HueStep Function(Spectrum hues) hueOf(String kind) =>
        _order[kinds.indexOf(kind) % _order.length];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final currency in currencies)
          _strip(context, [
            for (final row in rows)
              if (valueOf(row).currency == currency)
                (name: nameOf(row), value: valueOf(row), hue: hueOf(nameOf(row))(context.hues).hue),
          ]),
        if (kinds.length > 1)
          Wrap(
            spacing: Space.three,
            runSpacing: Space.one,
            children: [
              for (final kind in kinds)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.one,
                  children: [
                    HueMark(hueOf(kind)),
                    Flexible(child: Text(kind, style: context.type.bodySmall)),
                  ],
                ),
            ],
          ),
        // Said once for whoever wonders why there is no single figure.
        ProseText(groundSay(strings, 'eachItsOwn'), style: context.type.bodySmall),
      ],
    );
  }

  Widget _strip(BuildContext context, List<({String name, Metric value, Color hue})> parts) {
    final strings = Strings.of(context);
    final largest = parts.reduce((a, b) => placeOf(a.value)! >= placeOf(b.value)! ? a : b);
    final whole = parts.fold<double>(0, (sum, one) => sum + placeOf(one.value)!);

    return Semantics(
      label: [for (final one in parts) '${one.name}: ${figureSaid(strings, one.value)}']
          .join(strings.isArabic ? '، ' : ', '),
      excludeSemantics: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          NameAndFigure(
            least: 0,
            way: Directionality.of(context),
            children: [
              Text(largest.name, style: context.type.bodySmall),
              ViewFigure(largest.value, style: FigureSize.head.style(context)),
            ],
          ),
          Row(
            spacing: 2,
            children: [
              for (final one in parts)
                Expanded(
                  // What is there is seen, however little of the whole it is.
                  flex: math.max(8, (placeOf(one.value)! / whole * 1000).round()),
                  child: SizedBox(
                    height: 14,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        color: one.hue,
                        borderRadius: BorderRadius.circular(Corner.mark),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _Large extends StatelessWidget {
  const _Large(this.value);

  final Metric value;

  @override
  Widget build(BuildContext context) {
    final style = _sizeFor(context, value, const [
      FigureSize.hero,
      FigureSize.lead,
      FigureSize.high,
    ]).style(context);
    // Digits alone stand at the edge of their piece in both directions.
    final plain = value.isAvailable && !value.isEstimate && value.currency == null
        ? valueSaid(Strings.of(context), value.raw, value).replaceAll(RegExp('[\u2066-\u2069]'), '')
        : '';

    return RegExp(r'^[\d.,]+$').hasMatch(plain)
        ? Align(
            alignment: AlignmentDirectional.centerStart,
            child: Digits(value.decimal, written: plain, style: style),
          )
        : ViewFigure(value, style: style);
  }
}

/// The largest of three sizes a figure has the room for: a sum of money is longer than a count.
FigureSize _sizeFor(BuildContext context, Metric value, List<FigureSize> sizes) =>
    switch (figureSaid(Strings.of(context), value).length) {
      < 12 => sizes[0],
      < 22 => sizes[1],
      _ => sizes[2],
    };

/// The lead among what is counted in the same measure: each by name, its length and its figure. What the lead was
/// told with stands over them.
class _OnOneScale extends StatelessWidget {
  const _OnOneScale(this.tiles);

  final List<TileOf> tiles;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final longest = longestOf([for (final one in tiles) one.value]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final (at, one) in tiles.indexed)
          _Told(
            open: at == 0 ? null : context.opens(one.link),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                // The figure of the lead stands above it, large.
                if (at > 0)
                  NameAndFigure(
                    least: 0,
                    way: Directionality.of(context),
                    children: [
                      Text(one.title.of(strings), style: context.type.bodyMedium),
                      ViewFigure(one.value),
                    ],
                  ),
                LengthBar.of(one.value, longest, color: hueOfTile(one)(context.hues).hue),
                if (at > 0) ...aroundTile(context, one),
              ],
            ),
          ),
      ],
    );
  }
}

/// One question and the answer of each, large, on one scale.
class _BesideEachOther extends StatelessWidget {
  const _BesideEachOther(this.told);

  final (BesideBlock, QuestionOf) told;

  @override
  Widget build(BuildContext context) {
    final (block, question) = told;
    final hues = huesOf([
      for (final one in block.things) TileOf({'key': one.key}),
    ]);
    final longest = longestOf([for (final one in block.things) ?question.values[one.key]]);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final (at, one) in block.things.indexed)
          _Told(
            open: context.opens(one.link),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(one.title.of(Strings.of(context)), style: context.type.bodyMedium),
                Wrap(
                  spacing: Space.two,
                  runSpacing: Space.one,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    ViewFigure(question.values[one.key], style: FigureSize.high.style(context)),
                    if (question.better == one.key)
                      NewsMark(groundSay(Strings.of(context), 'better'), news: News.good),
                  ],
                ),
                if (question.values[one.key] case final value?)
                  LengthBar.of(value, longest, color: hues[at](context.hues).hue),
              ],
            ),
          ),
        // What lies beneath is without this question, and so are its reasons.
        ...whyLine(context, [
          for (final one in block.things)
            (one.title.of(Strings.of(context)), question.values[one.key]),
        ]),
      ],
    );
  }
}

/// All that a register knows of the one that waits.
class _Matter extends StatelessWidget {
  const _Matter(this.table, this.row, {this.told});

  /// What the head of the piece has said of it.
  final ColumnOf? told;

  final TableBlock table;
  final RowOf row;

  /// Longer than this a cell is a sentence and stands by itself.
  static const _short = 40;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final short = <String>[];
    final long = <String>[];
    final states = <Widget>[];
    final called = namedBy(context, table.columns, row);
    final tones = {
      for (final column in table.columns)
        if (column.type == 'state') mapOf(row.cells[column.key])['tone'],
    };
    for (final column in table.columns.skip(1)) {
      final cell = row.cells[column.key];
      if (column == told || column == called) continue;
      final said = cellSaid(context, column, cell);
      if (said == null) {
        // What nobody knows of it is named, as it is in every row beneath.
        short.add('${column.title.of(strings)}: ${groundSay(strings, 'notKnown')}');
      } else if (column.type == 'state') {
        states.add(StateMark(said, mapOf(cell)['tone'] as String?));
      } else if (column.type == 'figure') {
        short.add('${column.title.of(strings)}: $said');
      } else {
        said.length > _short
            ? long.add(said)
            : short.add('${column.title.of(strings)}: ${said.replaceFirst(RegExp(r'\.$'), '')}');
      }
    }

    // How the row itself stands, where no state of it says so.
    if (row.tone case final tone? when newsOfTone(tone) != News.calm && !tones.contains(tone)) {
      states.insert(0, StateMark(groundSay(strings, 'tone.$tone'), tone));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(
          cellSaid(context, called, row.cells[called.key]) ?? groundSay(strings, 'unnamed'),
          style: context.type.titleLarge,
        ),
        if (states.isNotEmpty) Wrap(spacing: Space.three, runSpacing: Space.one, children: states),
        for (final said in long) ProseText(said),
        if (short.isNotEmpty)
          ProseText(short.join(groundSay(strings, 'apart')), style: context.type.bodySmall),
        // The register beneath is without this row, and its foot without the reasons of it.
        ...whyLine(context, [
          for (final column in table.columns.skip(1))
            if (column.type == 'figure')
              (column.title.of(strings), figureOf(row.cells[column.key])),
        ]),
      ],
    );
  }
}

/// A state in the ink of the block it stands on: its shape and its word.
class StateMark extends StatelessWidget {
  const StateMark(this.words, this.tone, {super.key});

  final String words;
  final String? tone;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.one,
    children: [
      if (signOf(tone) case final sign?) Icon(sign, size: 16, color: context.shades.text),
      Flexible(child: Text(words, style: context.type.labelLarge)),
    ],
  );
}

class _Told extends StatelessWidget {
  const _Told({required this.open, required this.child});

  final VoidCallback? open;
  final Widget child;

  @override
  Widget build(BuildContext context) => open == null
      ? child
      : Semantics(
          button: true,
          child: InkWell(
            onTap: open,
            child: ConstrainedBox(constraints: const BoxConstraints(minHeight: 48), child: child),
          ),
        );
}

/// What the figures of an answer rest on that are estimates, and what a range is, in one line that opens. It stands on the piece of the
/// figure that leads and speaks for all of them by name; where no figure leads it stands under the figures themselves.
/// Why one is not known lies with its name.
List<Widget> whyEstimated(BuildContext context, Opening opening) => whyLine(context, [
  for (final one in [?opening.lead, ...opening.alike, ?opening.signal, ...opening.others])
    if (one.value.isEstimate || one.value.isRange) (one.title.of(Strings.of(context)), one.value),
]);

/// The figures that do not lead: those that are known in the colour of their matter, two to a line, and folded by
/// name what is not known, with why.
class OtherFigures extends StatelessWidget {
  const OtherFigures(this.opening, {super.key});

  final Opening opening;

  static bool isFor(Opening opening) =>
      opening.others.isNotEmpty || (opening.unknown.isNotEmpty && !opening.isOfUnknown);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final others = opening.others;
    // Two in colour, and what is more than that in rows: twelve equal cells say nothing.
    final counted = [
      for (final one in others)
        if ((placeOf(one.value) ?? 1) != 0) one,
    ];
    // A nought is no block of colour.
    final blocks = counted.length < 2 ? <TileOf>[] : counted.take(2).toList();
    final rows = [
      for (final one in others)
        if (!blocks.contains(one)) one,
    ];
    final hues = huesOf(blocks);
    final names = [for (final one in opening.unknown) one.title.of(strings)];
    final isFolded = names.isNotEmpty && !opening.isOfUnknown;
    // Where a figure leads, its piece says both for all of them.
    final foot = [
      if (opening.lead == null) ...[
        ...whyEstimated(context, opening),
        if (!opening.isOfUnknown)
          if (opening.figures?.says?.of(strings) case final says? when says.isNotEmpty)
            ProseText(says, style: context.type.bodySmall),
      ],
    ];

    final figures = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (blocks.isNotEmpty)
          Bento([
            for (final (at, one) in blocks.indexed)
              Span(Wide.pair, child: _block(context, one, hues[at])),
          ]),
        if (rows.isNotEmpty || foot.isNotEmpty || isFolded)
          RowPanel(
            foot: foot.isEmpty
                ? null
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: foot,
                  ),
            children: [
              ...figureRows(context, rows),
              if (isFolded)
                FoldRow(
                  name: strings('metric.unavailable'),
                  about: names.join(strings.isArabic ? '، ' : ', '),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      for (final one in opening.unknown)
                        if (one.says?.of(strings) case final says? when says.isNotEmpty)
                          ProseText(
                            '${one.title.of(strings)}: $says',
                            style: context.type.bodySmall,
                          ),
                      ...whyMissing(context, [
                        for (final one in opening.unknown) (one.title.of(strings), one.value),
                      ]),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );

    // The lead has said the word beside its mark.
    return opening.lead?.value.isEstimate ?? false ? EstimateSaid(child: figures) : figures;
  }

  Widget _block(BuildContext context, TileOf one, HueStep Function(Spectrum hues) hue) {
    final opens = context.opens(one.link);

    return Tile(
      title: one.title.of(Strings.of(context)),
      block: hue,
      onOpen: opens == null ? null : (_) => opens(),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ViewFigure(
              one.value,
              style: _sizeFor(context, one.value, const [
                FigureSize.high,
                FigureSize.head,
                FigureSize.head,
              ]).style(context),
            ),
            ...aroundTile(context, one),
          ],
        ),
      ),
    );
  }
}
