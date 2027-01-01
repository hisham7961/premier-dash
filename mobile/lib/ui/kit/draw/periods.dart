/// Past periods beside each other: what is on record of each against what the rules of its own days give, and what was asked
/// for in each, a cell for every duty.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../widgets/primitives.dart' show isolated;
import '../kit.dart';

/// What became of one period: it was held against its rules, it could not be, or nobody has reached it yet.
enum PeriodIs { compared, notCompared, waits }

/// One period: what it is called, what became of it, the two amounts where they lie apart, and all of that in words.
class PastPeriod {
  const PastPeriod(this.name, this.how, {this.says = '', this.pairs = const []});

  final String name;
  final PeriodIs how;
  final String says;

  /// What is on record and what the rule gives, once for each difference found in it.
  final List<(double recorded, double byRule)> pairs;
}

/// Past periods from left to right, in both languages. One that differs has two columns on the scale of all of them: what is on
/// record, whole, and what its rule gives, hatched, for it was worked out. One that agrees is a low block, one that could not
/// be compared a hatched one, and one still to come a pale one.
class PastPeriods extends StatefulWidget {
  const PastPeriods(
    this.periods, {
    super.key,
    required this.says,
    required this.names,
    this.sides = ('', ''),
    this.atRest,
    this.high = 132,
  });

  /// The earliest first.
  final List<PastPeriod> periods;
  final String says;

  /// What each kind is called in the key. Only those there are stand in it.
  final Map<PeriodIs, String> names;

  /// What is on record, and what the rule gives.
  final (String, String) sides;
  final Widget? atRest;
  final double high;

  @override
  State<PastPeriods> createState() => _PastPeriodsState();
}

class _PastPeriodsState extends State<PastPeriods> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final isNamed = widget.periods.any((one) => one.name.isNotEmpty);
    // Blocks without a name are no course of time: they are counted from the side the page is read from.
    final periods = !isNamed && Directionality.of(context) == TextDirection.rtl
        ? widget.periods.reversed.toList()
        : widget.periods;
    final at = _at == null || _at! >= periods.length ? null : _at;
    final hasPairs = periods.any((one) => one.pairs.isNotEmpty);
    final painted = CustomPaint(
      painter: _Periods(context, periods, at),
      size: Size(
        double.infinity,
        hasPairs ? widget.high + (isNamed ? _Periods.roomFor(context) : 0) : 48,
      ),
    );
    final key = DrawingKey([
      if (hasPairs) ...[
        (widget.sides.$1, InHue.of(context).hue),
        (widget.sides.$2, null),
      ] else
        for (final how in PeriodIs.values)
          if (periods.any((one) => one.how == how))
            (
              widget.names[how] ?? '',
              switch (how) {
                PeriodIs.compared => InHue.of(context).hue,
                PeriodIs.notCompared => null,
                PeriodIs.waits => context.shades.text.withValues(alpha: 0.28),
              },
            ),
    ]);
    // Counts alone have no names to read under a finger: the words beside the drawing say them.
    if (!isNamed) {
      return Semantics(
        image: true,
        label: widget.says,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ExcludeSemantics(child: painted),
            key,
          ],
        ),
      );
    }

    return Drawing(
      says: widget.says,
      rows: [for (final one in periods) (one.name, one.says)],
      readout: at == null
          ? widget.atRest
          : Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(periods[at].name, style: context.type.titleSmall),
                  Text(periods[at].says, style: context.type.bodySmall),
                ],
              ),
            ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Finger(
            count: periods.length,
            chosen: at,
            onChoose: (index) => setState(() => _at = index),
            child: painted,
          ),
          key,
        ],
      ),
    );
  }
}

/// How many names there is room for under [count] columns: every one, or each second, or fewer.
int _everyName(double wide, Iterable<double> names) {
  final widest = names.fold<double>(0, math.max) + Space.two;

  return math.max(1, (widest / wide).ceil());
}

class _Periods extends Painted {
  _Periods(super.context, this.periods, this.at);

  final List<PastPeriod> periods;
  final int? at;

  /// What the names under the columns take.
  static double roomFor(BuildContext context) =>
      MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero) * 1.2 +
      Space.two;

  @override
  List<Object?> get drawn => [
    at,
    for (final one in periods) ...[one.name, one.how, ...one.pairs],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (periods.isEmpty) return;
    final isNamed = periods.any((one) => one.name.isNotEmpty);
    final most = [
      for (final one in periods)
        for (final pair in one.pairs) math.max(pair.$1, pair.$2),
    ].fold<double>(0, math.max);
    final floor = size.height - (isNamed ? line + Space.two : 0);
    final wide = size.width / periods.length;
    final gap = periods.length > 24 ? 2.0 : Space.one + 1;
    final low = most > 0 ? 18.0 : floor;
    final every = isNamed ? _everyName(wide, periods.map((one) => widthOf(one.name))) : 1;

    RRect piece(double from, double across, double tall) => RRect.fromRectAndRadius(
      Rect.fromLTWH(from, floor - tall, across, tall),
      Radius.circular(math.min(5, math.min(tall, across) / 2)),
    );

    for (final (index, one) in periods.indexed) {
      final shown = at != null && at != index ? 0.4 : 1.0;
      Color faint(Color ink) => ink.withValues(alpha: ink.a * shown);
      final from = index * wide + gap / 2;
      final across = wide - gap;
      if (one.pairs.isNotEmpty && most > 0) {
        final each = across / (one.pairs.length * 2);
        for (final (place, (recorded, byRule)) in one.pairs.indexed) {
          final start = from + place * 2 * each;
          canvas.drawRRect(
            piece(start, each - 1, math.max(3, floor * recorded / most)),
            Paint()..color = faint(own.hue),
          );
          hatch(
            canvas,
            piece(start + each, each - 1, math.max(3, floor * byRule / most)),
            color: faint(hues.hatch),
            step: 4,
          );
        }
      } else {
        final block = piece(from, across, low);
        switch (one.how) {
          case PeriodIs.compared:
            canvas.drawRRect(block, Paint()..color = faint(own.hue));
          case PeriodIs.notCompared:
            hatch(canvas, block, color: faint(hues.hatch), step: 4);
          case PeriodIs.waits:
            canvas.drawRRect(block, Paint()..color = faint(shades.text.withValues(alpha: 0.28)));
        }
      }
      if (isNamed && (at == null ? index % every == 0 : at == index)) {
        nameUnder(
          canvas,
          one.name,
          from + across / 2,
          floor + Space.two,
          size.width,
          isNow: at == index,
        );
      }
    }
  }
}

extension on Painted {
  /// A name under its column, moved inward at the two ends of the drawing.
  void nameUnder(
    Canvas canvas,
    String name,
    double middle,
    double top,
    double widest, {
    required bool isNow,
  }) {
    final half = widthOf(name) / 2;
    words(
      canvas,
      name,
      Offset(middle.clamp(math.min(half, widest / 2), math.max(widest - half, widest / 2)), top),
      color: isNow ? shades.text : null,
      isStrong: isNow,
    );
  }
}

/// One kind of cell: what it is called, and how it is filled. Hatched is not known.
class CellKind {
  const CellKind(this.name, {this.fill, this.isHatched = false});

  final String name;

  /// Of none: a quiet cell.
  final Color Function(Spectrum hues)? fill;
  final bool isHatched;
}

/// One column of cells. [cells] says how many of each kind, in the order of the kinds.
class CellColumn {
  const CellColumn(this.name, this.cells, {this.isUnknown = false, this.isApart = false});

  final String name;
  final List<int> cells;

  /// Nothing can be said of it: a low hatched block in place of its cells.
  final bool isUnknown;

  /// It is no part of the course the others make, and stands off from them.
  final bool isApart;

  int get count => cells.fold(0, (sum, one) => sum + one);
}

/// Things one can count, a cell each, stacked in the column of their time: what wants a look first stands at the foot, where the
/// columns are compared. The time runs from left to right in both languages. What each fill means stands under them with how
/// many there are.
class CellStacks extends StatefulWidget {
  const CellStacks(
    this.columns,
    this.kinds, {
    super.key,
    required this.says,
    required this.unknown,
    required this.counts,
    this.most = 32,
  });

  final List<CellColumn> columns;
  final List<CellKind> kinds;
  final String says;

  /// What is said of a column nothing is known of.
  final String unknown;

  /// A count as this reader writes it.
  final String Function(int count) counts;

  /// How many cells stand over one another at most; of more, one cell stands for several.
  final int most;

  @override
  State<CellStacks> createState() => _CellStacksState();
}

class _CellStacksState extends State<CellStacks> {
  int? _at;

  String _reads(CellColumn column) => column.isUnknown
      ? widget.unknown
      : [
          for (final (index, count) in column.cells.indexed)
            if (count > 0) '${widget.kinds[index].name} ${isolated(widget.counts(count))}',
        ].join(Directionality.of(context) == TextDirection.rtl ? '، ' : ', ');

  @override
  Widget build(BuildContext context) {
    final columns = widget.columns;
    final at = _at == null || _at! >= columns.length ? null : _at;
    final tallest = columns.fold(1, (most, one) => math.max(most, one.count));
    final per = (tallest / widget.most).ceil();
    final rows = (tallest / per).ceil();

    return Drawing(
      says: widget.says,
      rows: [
        for (final one in columns)
          if (one.isUnknown || one.count > 0) (one.name, _reads(one)),
      ],
      readout: at == null
          ? null
          : Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(columns[at].name, style: context.type.titleSmall),
                  Text(
                    columns[at].count == 0 && !columns[at].isUnknown
                        ? widget.counts(0)
                        : _reads(columns[at]),
                    style: context.type.bodySmall,
                  ),
                ],
              ),
            ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Finger(
            count: columns.length,
            chosen: at,
            onChoose: (index) => setState(() => _at = index),
            child: CustomPaint(
              painter: _Cells(context, columns, widget.kinds, at, per, _Cells.eachOf(rows)),
              size: Size(
                double.infinity,
                math.max(28, rows * _Cells.eachOf(rows)) + _Periods.roomFor(context),
              ),
            ),
          ),
          DrawingKey([
            for (final (index, kind) in widget.kinds.indexed)
              if (columns.fold(0, (sum, one) => sum + one.cells.elementAtOrNull(index).orNought)
                  case final all when all > 0)
                (
                  '${kind.name} ${isolated(widget.counts(all))}',
                  kind.isHatched ? null : _Cells.fillOf(kind, context.hues, context.shades),
                ),
          ]),
        ],
      ),
    );
  }
}

extension on int? {
  int get orNought => this ?? 0;
}

class _Cells extends Painted {
  _Cells(super.context, this.columns, this.kinds, this.at, this.per, this.each);

  final List<CellColumn> columns;
  final List<CellKind> kinds;
  final int? at;
  final int per;

  /// How high one cell stands with the room over it.
  final double each;

  static double eachOf(int rows) => (144 / rows).clamp(4.5, 16.0);

  static Color fillOf(CellKind kind, Spectrum hues, Shades shades) =>
      kind.fill?.call(hues) ?? shades.text.withValues(alpha: 0.28);

  @override
  List<Object?> get drawn => [
    at,
    per,
    for (final one in columns) ...[one.name, one.isUnknown, ...one.cells],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (columns.isEmpty) return;
    final floor = size.height - line - Space.two;
    final wide = size.width / columns.length;
    final gap = columns.length > 24 ? 2.0 : Space.one + 1;
    final course = [
      for (final one in columns)
        if (!one.isApart) one.name,
    ];
    final every = _everyName(wide, course.map(widthOf));

    for (final (index, one) in columns.indexed) {
      final shown = at != null && at != index ? 0.4 : 1.0;
      Color faint(Color ink) => ink.withValues(alpha: ink.a * shown);
      final from = index * wide + gap / 2;
      final across = math.min(wide - gap, 72.0);
      RRect cell(double foot, double tall) => RRect.fromRectAndRadius(
        Rect.fromLTWH(from, foot - tall, across, tall),
        const Radius.circular(Corner.mark),
      );

      if (one.isUnknown) {
        hatch(canvas, cell(floor, 28), color: faint(hues.hatch), step: 4);
      } else if (one.count == 0) {
        canvas.drawRRect(
          cell(floor, 2),
          Paint()..color = faint(shades.text.withValues(alpha: 0.2)),
        );
      }
      var foot = floor;
      for (final (place, count) in one.cells.indexed) {
        for (var n = 0; n < (count / per).ceil(); n++) {
          final block = cell(foot, each - (each < 8 ? 1.5 : 3));
          if (kinds[place].isHatched) {
            hatch(canvas, block, color: faint(hues.hatch), step: 4);
          } else {
            canvas.drawRRect(block, Paint()..color = faint(fillOf(kinds[place], hues, shades)));
          }
          foot -= each;
        }
      }
      final isNamed = one.isApart
          ? at == null
          : at == null && index % every == 0 && !_runsInto(index, every, course.length);
      if (isNamed || at == index) {
        nameUnder(
          canvas,
          one.name,
          from + across / 2,
          floor + Space.two,
          size.width,
          isNow: at == index,
        );
      }
    }
  }

  /// The last name of the course gives way where a column that stands apart is named right behind it.
  bool _runsInto(int index, int every, int course) =>
      columns.any((one) => one.isApart) && every > 1 && index + every > course;
}

/// What one of the cells stands for, by its name: the fill it has in the drawing, before the words.
class CellName extends StatelessWidget {
  const CellName(this.kind, {super.key});

  final CellKind kind;

  @override
  Widget build(BuildContext context) => DrawingKey([
    (kind.name, kind.isHatched ? null : _Cells.fillOf(kind, context.hues, context.shades)),
  ]);
}
