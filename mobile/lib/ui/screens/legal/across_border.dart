/// What crossed the border of a country: the drawing that leads the page of an entity's dealings, and the lines every
/// row of that page is made of.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart' show amidLines, named, together;
import '../../kit/kit.dart';
import 'area_pieces.dart';

/// On which side of the border a part of an amount lies.
enum Lies { abroad, unplaced, home }

/// One country's part of an amount.
class Crossed {
  const Crossed({
    required this.name,
    required this.side,
    required this.amount,
    required this.counts,
    required this.open,
  });

  final String name;
  final Lies side;
  final Metric amount;

  /// What it was added up from, counted.
  final String counts;

  /// Opens the records it was added up from.
  final VoidCallback open;

  double get size => sizeOf(amount);
}

/// How long an amount is drawn: a span as far as it may reach.
double sizeOf(Metric? metric) => switch (metric) {
  null => 0,
  final one when one.isRange => double.tryParse('${one.high}') ?? 0,
  final one when one.isAvailable => double.tryParse('${one.raw}') ?? 0,
  _ => 0,
};

/// All of an amount as one stretch, first what went over the border; and out of that part it widens into the countries
/// it went to. What nobody can place is hatched, and what stayed at home is pale. A part that is touched is read under
/// the drawing, where one press opens its records.
class AcrossBorder extends StatefulWidget {
  const AcrossBorder(this.parts, {super.key});

  final List<Crossed> parts;

  /// Where it can be drawn: something went somewhere, and nothing took more back than it brought.
  static bool tells(List<Crossed> parts) =>
      parts.any((one) => one.size > 0) &&
      parts.every((one) => (one.amount.isAvailable || one.amount.isRange) && one.size >= 0);

  @override
  State<AcrossBorder> createState() => _AcrossBorderState();
}

class _AcrossBorderState extends State<AcrossBorder> {
  static const double _whole = 44;
  static const double _neck = 34;
  static const double _countries = 52;

  int? _touched;

  @override
  Widget build(BuildContext context) {
    final drawn = [
      for (final side in Lies.values)
        for (final one in widget.parts)
          if (one.side == side && one.size > 0) one,
    ];
    final abroad = [
      for (final one in drawn)
        if (one.side == Lies.abroad) one,
    ];
    final widens = abroad.isNotEmpty;
    final read = drawn[_touched ?? 0];
    final sky = context.hues.sky;
    final shades = context.shades;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LayoutBuilder(
          builder: (context, room) {
            final wide = room.maxWidth;
            final above = _spread(drawn, wide);
            final below = _spread(abroad, wide);
            final isTurned = Directionality.of(context) == TextDirection.rtl;

            final named = _isHomeLong(drawn)
                ? drawn.indexWhere((one) => one.side == Lies.home)
                : null;

            void touch(Offset at) {
              final along = isTurned ? wide - at.dx : at.dx;
              final (parts, spans) = widens && at.dy > _whole + _neck / 2
                  ? (abroad, below)
                  : (drawn, above);
              var hit = spans.indexWhere((span) => along <= span.$2);
              if (hit < 0) hit = spans.length - 1;
              final index = drawn.indexOf(parts[hit]);
              if (index != _touched) setState(() => _touched = index);
            }

            return GestureDetector(
              key: const ValueKey('across.border'),
              behavior: HitTestBehavior.opaque,
              onTapDown: (details) => touch(details.localPosition),
              onHorizontalDragUpdate: (details) => touch(details.localPosition),
              child: ExcludeSemantics(
                child: SizedBox(
                  height: _whole + (widens ? _neck + _countries : 0),
                  child: CustomPaint(
                    painter: _Border(
                      drawn: drawn,
                      abroad: abroad,
                      above: above,
                      below: below,
                      touched: _touched == null ? null : read,
                      isTurned: isTurned,
                      sky: sky,
                      unplaced: context.hues.amber.hue,
                      home: shades.text.withValues(alpha: .2),
                      water: shades.text,
                    ),
                    child: named == null
                        ? null
                        : Stack(
                            children: [
                              PositionedDirectional(
                                start: above[named].$1 + Space.three,
                                width: above[named].$2 - above[named].$1 - Space.three * 2,
                                top: 0,
                                height: _whole,
                                child: Align(
                                  alignment: AlignmentDirectional.centerStart,
                                  child: MediaQuery.withClampedTextScaling(
                                    maxScaleFactor: 1.25,
                                    child: Text(
                                      drawn[named].name,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: context.type.bodySmall?.copyWith(color: shades.text),
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ),
                  ),
                ),
              ),
            );
          },
        ),
        const SizedBox(height: Space.two),
        Wrap(
          spacing: Space.four,
          children: [
            for (final (index, one) in drawn.indexed)
              // What stayed at home has its name on its own part, unless that is too short for it.
              if (one.side != Lies.home || !_isHomeLong(drawn))
                _Name(
                  one,
                  shade: one.side == Lies.abroad ? shadeOf(abroad.indexOf(one)) : 1,
                  isRead: _touched == index,
                  onTap: () => setState(() => _touched = index),
                ),
          ],
        ),
        EntryRow(
          key: const ValueKey('across.read'),
          name: named(read.name),
          about: read.counts,
          figure: Figure(read.amount),
          goesOn: true,
          onTap: read.open,
        ),
      ],
    );
  }

  /// More than half of all there is stayed at home.
  bool _isHomeLong(List<Crossed> drawn) {
    final whole = drawn.fold(0.0, (sum, one) => sum + one.size);

    return drawn.any((one) => one.side == Lies.home && one.size * 2 > whole);
  }

  /// Where each part begins and ends. None is so thin that nobody sees it, and together they fill the width.
  List<(double, double)> _spread(List<Crossed> parts, double wide) {
    const gap = 3.0;
    const least = 5.0;
    final whole = parts.fold(0.0, (sum, one) => sum + one.size);
    final room = wide - gap * math.max(0, parts.length - 1);
    final raw = [for (final one in parts) math.max(least, room * one.size / whole)];
    final sum = raw.fold(0.0, (a, b) => a + b);
    // What the thin ones were given comes off the widest.
    final widest = raw.isEmpty ? 0 : raw.indexOf(raw.reduce(math.max));
    var at = 0.0;

    return [
      for (final (index, one) in raw.indexed)
        () {
          final from = at;
          final to = from + (index == widest ? one - (sum - room) : one);
          at = to + gap;

          return (from, to);
        }(),
    ];
  }
}

/// How strongly the hue of the world outside stands in each country's part, from the first to the last.
double shadeOf(int index) => const [1.0, .7, .48, .34][math.min(index, 3)];

/// A part by its name, which a finger may press where the part itself is thin.
class _Name extends StatelessWidget {
  const _Name(this.part, {required this.shade, required this.isRead, required this.onTap});

  final Crossed part;
  final double shade;
  final bool isRead;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    selected: isRead,
    button: true,
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(Corner.inner),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 44),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.two,
          children: [
            SizedBox.square(
              dimension: HueMark.usual,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(HueMark.usual * .34),
                child: switch (part.side) {
                  Lies.abroad => ColoredBox(color: context.hues.sky.hue.withValues(alpha: shade)),
                  Lies.unplaced => Hatched(color: context.hues.amber.hue),
                  Lies.home => ColoredBox(color: context.shades.text.withValues(alpha: .2)),
                },
              ),
            ),
            Flexible(
              child: NameText(
                part.name,
                style: context.type.bodySmall?.copyWith(
                  color: isRead ? context.shades.text : context.shades.text2,
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _Border extends CustomPainter {
  const _Border({
    required this.drawn,
    required this.abroad,
    required this.above,
    required this.below,
    required this.touched,
    required this.isTurned,
    required this.sky,
    required this.unplaced,
    required this.home,
    required this.water,
  });

  final List<Crossed> drawn;
  final List<Crossed> abroad;
  final List<(double, double)> above;
  final List<(double, double)> below;
  final Crossed? touched;
  final bool isTurned;
  final HueStep sky;
  final Color unplaced;
  final Color home;
  final Color water;

  /// The parts beside the one that is read step back.
  double _strength(Crossed one) => touched == null || identical(touched, one) ? 1 : .38;

  @override
  void paint(Canvas canvas, Size size) {
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    const whole = _AcrossBorderState._whole;
    const neck = _AcrossBorderState._neck;

    for (final (index, one) in drawn.indexed) {
      final (from, to) = above[index];
      final area = RRect.fromLTRBR(
        from,
        0,
        to,
        whole,
        Radius.circular(math.min(12, (to - from) / 2)),
      );
      final color = switch (one.side) {
        Lies.abroad => sky.hue.withValues(alpha: shadeOf(abroad.indexOf(one))),
        Lies.unplaced => unplaced,
        Lies.home => home,
      };
      if (one.side == Lies.unplaced) {
        hatch(canvas, area, color: color.withValues(alpha: _strength(one)));
      } else {
        canvas.drawRRect(area, Paint()..color = color.withValues(alpha: color.a * _strength(one)));
      }
    }
    if (abroad.isEmpty) return;

    // Out of what went over the border into the countries, each its own water.
    const top = whole + 3;
    const foot = whole + neck - 3;
    const middle = (top + foot) / 2;
    for (final (index, one) in abroad.indexed) {
      final (a, b) = above[index];
      final (from, to) = below[index];
      final flow = Path()
        ..moveTo(a, top)
        ..cubicTo(a, middle, from, middle, from, foot)
        ..lineTo(to, foot)
        ..cubicTo(to, middle, b, middle, b, top)
        ..close();
      final strength = shadeOf(index) * _strength(one);
      canvas.drawPath(
        flow,
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [
              sky.hue.withValues(alpha: .7 * strength),
              sky.hue.withValues(alpha: .16 * strength),
            ],
          ).createShader(Rect.fromLTRB(0, top, size.width, foot)),
      );
      final threads = math.min(5, (to - from) ~/ 26);
      for (var thread = 1; thread <= threads; thread++) {
        final share = thread / (threads + 1);
        final (start, end) = (a + (b - a) * share, from + (to - from) * share);
        canvas.drawPath(
          Path()
            ..moveTo(start, top)
            ..cubicTo(start, middle, end, middle, end, foot),
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 1
            ..color = water.withValues(alpha: .3 * _strength(one)),
        );
      }
      canvas.drawRRect(
        RRect.fromLTRBR(
          from,
          whole + neck,
          to,
          size.height,
          Radius.circular(math.min(14, (to - from) / 2)),
        ),
        Paint()..color = sky.hue.withValues(alpha: strength),
      );
    }
  }

  @override
  bool shouldRepaint(_Border old) =>
      old.touched != touched ||
      old.drawn.length != drawn.length ||
      old.isTurned != isTurned ||
      old.sky != sky ||
      old.home != home;
}

/// One way something went, by its name and figure over its length.
class WayLane extends StatelessWidget {
  const WayLane(this.name, this.amount, {super.key, required this.most, required this.hue});

  final String name;
  final Metric amount;

  /// The longest of all lanes beside it; nought where they are not held against each other.
  final double most;
  final HueStep Function(Spectrum hues) hue;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      Wrap(
        alignment: WrapAlignment.spaceBetween,
        spacing: Space.three,
        children: [
          Text(name, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
          Figure(amount, size: FigureSize.dense),
        ],
      ),
      ?laneOf(context, amount, most, hue),
    ],
  );
}

/// The length of an amount beside the longest, hatched as far as it is not known; nothing where there is none to draw.
Widget? laneOf(
  BuildContext context,
  Metric amount,
  double most,
  HueStep Function(Spectrum hues) hue, {
  double high = 6,
}) {
  final size = sizeOf(amount);
  if (most <= 0 || size <= 0) return null;

  return Bullet(
    from: amount.isRange ? double.tryParse('${amount.low}') ?? 0 : 0,
    value: size,
    of: most,
    color: hue(context.hues).hue,
    high: high,
    isNotYet: amount.isRange || amount.isEstimate,
  );
}

/// Everything that came to nought in one line, by its names.
class ComesToNought extends StatelessWidget {
  const ComesToNought(this.names, this.amount, {super.key, this.about});

  final List<String> names;

  /// The nought itself, as the server sent it.
  final Metric amount;
  final String? about;

  @override
  Widget build(BuildContext context) => names.length < 3
      ? EntryRow(
          name: together(Strings.of(context), amidLines(names)),
          about: about,
          figure: Figure(amount),
        )
      : Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: Row(
            spacing: Space.four,
            children: [
              Expanded(child: SmallWords([together(Strings.of(context), amidLines(names)), about])),
              Figure(amount),
            ],
          ),
        );
}

/// Words that stand among the rows of a piece, or at its foot, with the room of a row about them.
class AmongRows extends StatelessWidget {
  const AmongRows(this.lines, {super.key});

  final List<String?> lines;

  @override
  Widget build(BuildContext context) => lines.nonNulls.every((line) => line.isEmpty)
      ? const SizedBox.shrink()
      : Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: SmallWords(lines),
        );
}

/// How the figures of a piece were found, folded at its own foot. A repeated sentence is said once.
class HowFound extends StatelessWidget {
  const HowFound(this.notes, {super.key, required this.name});

  final List<String?> notes;
  final String name;

  @override
  Widget build(BuildContext context) {
    final said = {
      for (final note in notes.nonNulls)
        if (note.isNotEmpty) note,
    };

    return said.isEmpty
        ? const SizedBox.shrink()
        : FoldRow(name: name, within: (_) => SmallWords([...said]));
  }
}
