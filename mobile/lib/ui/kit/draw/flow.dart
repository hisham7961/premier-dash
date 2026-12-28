/// What goes where, from the top down: bands as thick as what they carry. Only what is recorded has a
/// band; what nobody knows the end of runs into hatching.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../touch.dart';
import 'drawing.dart';

/// One band: from which of the upper names to which of the lower ones, and how much.
class Band {
  const Band(this.from, this.to, this.value, {this.isNotYet = false});

  final String from;
  final String to;
  final Decimal value;
  final bool isNotYet;
}

class FlowDown extends StatefulWidget {
  const FlowDown(
    this.bands, {
    super.key,
    required this.says,
    this.measure = const Measure(),
    this.high = 190,
  });

  final List<Band> bands;
  final String says;
  final Measure measure;
  final double high;

  @override
  State<FlowDown> createState() => _FlowState();
}

class _FlowState extends State<FlowDown> {
  /// The name that is chosen, above or below. Its bands are bone, the others stand back.
  (bool, String)? _chosen;

  @override
  Widget build(BuildContext context) {
    final bands = widget.bands;
    final chosen = _chosen;

    return Drawing(
      says: widget.says,
      rows: [
        for (final one in bands)
          (
            '${one.from} ${Strings.of(context).isArabic ? '←' : '→'} ${one.to}',
            widget.measure.write(one.value),
          ),
      ],
      readout: Readout(
        chosen?.$2 ?? Strings.of(context)('kit.whole'),
        widget.measure.digits(
          sumOf([
            for (final one in bands)
              if (chosen == null || (chosen.$1 ? one.from : one.to) == chosen.$2) one.value,
          ]),
        ),
      ),
      child: LayoutBuilder(
        builder: (context, room) {
          final painter = _Flow(
            context,
            bands: bands,
            chosen: chosen,
            measure: widget.measure,
            isStart: Directionality.of(context) == TextDirection.rtl,
          );
          final size = Size(room.maxWidth, widget.high + 4 * painter.line + 24);

          return GestureDetector(
            excludeFromSemantics: true,
            onTapDown: (press) {
              final hit = painter.at(press.localPosition, size);
              if (hit == null) return;
              Feel.choose();
              setState(() => _chosen = hit == chosen ? null : hit);
            },
            child: CustomPaint(size: size, painter: painter),
          );
        },
      ),
    );
  }
}

/// The sum of amounts, digit by digit and at the places of the finest of them.
Decimal? sumOf(List<Decimal> amounts) {
  if (amounts.isEmpty) return null;
  final places = amounts.map((one) => one.scale).reduce(math.max);
  final sum = amounts.fold(BigInt.zero, (sum, one) {
    final whole = BigInt.parse(one.roundTo(places).digits);

    return one.negative ? sum - whole : sum + whole;
  });
  final digits = '${sum.abs()}'.padLeft(places + 1, '0');
  final cut = digits.length - places;

  return Decimal.tryParse(
    '${sum.isNegative ? '-' : ''}${digits.substring(0, cut)}'
    '${places == 0 ? '' : '.${digits.substring(cut)}'}',
  );
}

class _Flow extends Painted {
  _Flow(
    super.context, {
    required this.bands,
    required this.chosen,
    required this.measure,
    required this.isStart,
  });

  final List<Band> bands;
  final (bool, String)? chosen;
  final Measure measure;
  final bool isStart;

  static const double _gap = 8;

  @override
  List<Object?> get drawn => [...bands, chosen, isStart];

  /// The names of one side, each from where to where, in the order they first come.
  Map<String, (double, double)> _side(bool isAbove, Size size) {
    final amounts = <String, double>{};
    for (final one in bands) {
      final name = isAbove ? one.from : one.to;
      amounts[name] = (amounts[name] ?? 0) + double.parse('${one.value}').abs();
    }
    final whole = amounts.values.fold(0.0, (sum, one) => sum + one);
    final room = size.width - _gap * (amounts.length - 1);
    var at = 0.0;

    return {
      for (final MapEntry(key: name, value: amount) in amounts.entries)
        name: () {
          final wide = whole == 0 ? 0.0 : amount / whole * room;
          final from = at;
          at += wide + _gap;

          return isStart ? (size.width - from - wide, size.width - from) : (from, from + wide);
        }(),
    };
  }

  (bool, String)? at(Offset place, Size size) {
    final isAbove = place.dy < size.height / 2;
    for (final MapEntry(key: name, value: (from, to)) in _side(isAbove, size).entries) {
      if (place.dx >= from - _gap / 2 && place.dx <= to + _gap / 2) return (isAbove, name);
    }

    return null;
  }

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in bands.indexed)
      (
        Rect.fromLTWH(
          0,
          index * size.height / bands.length,
          size.width,
          size.height / bands.length,
        ),
        '${one.from}, ${one.to}: ${measure.write(one.value)}',
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final head = 2 * line + 10;
    final foot = size.height - 2 * line - 10;
    final (above, below) = (_side(true, size), _side(false, size));
    final whole = bands.fold(0.0, (sum, one) => sum + double.parse('${one.value}').abs());
    if (whole == 0) return;
    final given = {
      for (final MapEntry(:key, value: (from, to)) in above.entries) key: isStart ? to : from,
    };
    final taken = {
      for (final MapEntry(:key, value: (from, to)) in below.entries) key: isStart ? to : from,
    };
    final sums = (
      {for (final MapEntry(:key) in above.entries) key: _amount(key, true)},
      {for (final MapEntry(:key) in below.entries) key: _amount(key, false)},
    );

    for (final one in bands) {
      final amount = double.parse('${one.value}').abs();
      final (up, down) = (above[one.from]!, below[one.to]!);
      final wideUp = (up.$2 - up.$1) * amount / sums.$1[one.from]!;
      final wideDown = (down.$2 - down.$1) * amount / sums.$2[one.to]!;
      final way = isStart ? -1 : 1;
      final (a, b) = (given[one.from]!, taken[one.to]!);
      given[one.from] = a + way * wideUp;
      taken[one.to] = b + way * wideDown;
      final (a2, b2, middle) = (a + way * wideUp, b + way * wideDown, (head + foot) / 2);
      final path = Path()
        ..moveTo(a, head + 5)
        ..cubicTo(a, middle, b, middle, b, foot - 5)
        ..lineTo(b2, foot - 5)
        ..cubicTo(b2, middle, a2, middle, a2, head + 5)
        ..close();
      final isChosen =
          chosen != null && (chosen!.$1 ? one.from == chosen!.$2 : one.to == chosen!.$2);
      if (one.isNotYet) {
        canvas
          ..save()
          ..clipPath(path);
        final box = path.getBounds();
        final ink = Paint()
          ..color = isChosen ? shades.accentInk : hues.hatch
          ..strokeWidth = 1.4;
        for (var x = box.left - box.height; x < box.right; x += 7) {
          canvas.drawLine(Offset(x, box.bottom), Offset(x + box.height, box.top), ink);
        }
        canvas.restore();
      } else {
        canvas.drawPath(
          path,
          Paint()
            ..shader = (isChosen ? hues.lime : own.behind(shades.tile, chosen == null ? 0.9 : 0.35))
                .run()
                .createShader(path.getBounds()),
        );
      }
    }
    for (final (side, y, isAbove) in [(above, head, true), (below, foot - 5, false)]) {
      for (final MapEntry(key: name, value: (from, to)) in side.entries) {
        final isChosen = chosen == (isAbove, name);
        canvas.drawRRect(
          RRect.fromLTRBR(from, y, to, y + 5, const Radius.circular(2.5)),
          Paint()..color = isChosen ? shades.bone : shades.text2,
        );
        final wide = to - from;
        if (wide < 26) continue;
        final figure = measure.brief(Decimal.tryParse(_amount(name, isAbove).toStringAsFixed(3))!);
        final top = isAbove ? 0.0 : foot + 8;
        words(
          canvas,
          name,
          Offset((from + to) / 2, top),
          widest: wide,
          color: isChosen ? shades.text : null,
        );
        words(
          canvas,
          figure,
          Offset((from + to) / 2, top + line + 1),
          widest: wide,
          color: shades.text,
          isStrong: true,
        );
      }
    }
  }

  double _amount(String name, bool isAbove) => bands
      .where((one) => (isAbove ? one.from : one.to) == name)
      .fold(0.0, (sum, one) => sum + double.parse('${one.value}').abs());
}
