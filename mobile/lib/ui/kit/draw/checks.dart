/// What a set of checks said, each as one column.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// What became of one check. Finding nothing, having nothing to look at and not being able to look are three answers.
enum CheckIs {
  urgent,
  notable,
  informational,
  clean,
  nothing,
  notMade,
  notReached;

  bool get hasFound => index < clean.index;
}

/// One check: what it is called, what became of it, how much it found, and that in words.
class CheckColumn {
  const CheckColumn(this.name, this.how, this.says, {this.found = 0});

  final String name;
  final CheckIs how;
  final String says;
  final int found;
}

/// Every check beside the others, as high as what it found, in the hue of how much it presses. One that found nothing is a
/// low block, one with nothing of its kind to look at a lower, paler one, and one that could not be made is hatched: it has
/// not found nothing. They stand in the order they are given, from the side the page is read from.
class CheckSkyline extends StatefulWidget {
  const CheckSkyline(
    this.checks, {
    super.key,
    required this.says,
    required this.names,
    this.atRest,
    this.high = 84,
  });

  final List<CheckColumn> checks;
  final String says;

  /// What each kind is called in the key. Only those there are stand in it.
  final Map<CheckIs, String> names;
  final Widget? atRest;
  final double high;

  @override
  State<CheckSkyline> createState() => _CheckSkylineState();
}

class _CheckSkylineState extends State<CheckSkyline> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final isTurned = Directionality.of(context) == TextDirection.rtl;
    final checks = isTurned ? widget.checks.reversed.toList() : widget.checks;
    final at = _at == null || _at! >= checks.length ? null : _at;

    return Drawing(
      says: widget.says,
      rows: [for (final one in widget.checks) (one.name, one.says)],
      readout: at == null
          ? widget.atRest
          : Readout(checks[at].name, Text(checks[at].says, style: context.type.titleSmall)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Finger(
            count: checks.length,
            chosen: at,
            onChoose: (index) => setState(() => _at = index),
            child: CustomPaint(
              painter: _Skyline(context, checks, at),
              size: Size(double.infinity, widget.high),
            ),
          ),
          DrawingKey([
            for (final how in CheckIs.values)
              if (checks.any((one) => one.how == how))
                (
                  widget.names[how] ?? '',
                  how == CheckIs.notMade ? null : _inkOf(how, context.hues, context.shades),
                ),
          ]),
        ],
      ),
    );
  }
}

Color _inkOf(CheckIs how, Spectrum hues, Shades shades) => switch (how) {
  CheckIs.urgent => hues.coral.hue,
  CheckIs.notable => hues.amber.hue,
  CheckIs.informational => hues.sky.hue,
  CheckIs.clean => hues.teal.hue,
  CheckIs.nothing => shades.text.withValues(alpha: 0.28),
  CheckIs.notMade => hues.hatch,
  CheckIs.notReached => shades.text.withValues(alpha: 0.14),
};

class _Skyline extends Painted {
  _Skyline(super.context, this.checks, this.at);

  final List<CheckColumn> checks;
  final int? at;

  @override
  List<Object?> get drawn => [
    at,
    for (final one in checks) ...[one.name, one.how, one.found],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (checks.isEmpty) return;
    final most = checks.map((one) => one.found).reduce(math.max);
    final wide = size.width / checks.length;
    final gap = checks.length > 24 ? 2.0 : 4.0;
    for (final (index, one) in checks.indexed) {
      final tall = switch (one.how) {
        _ when one.how.hasFound && one.found > 0 => math.max(18.0, size.height * one.found / most),
        CheckIs.nothing || CheckIs.notReached => 6.0,
        CheckIs.notMade => 18.0,
        _ => 10.0,
      };
      final column = RRect.fromRectAndRadius(
        Rect.fromLTWH(index * wide + gap / 2, size.height - tall, wide - gap, tall),
        Radius.circular(math.min(4, (wide - gap) / 2)),
      );
      final ink = _inkOf(one.how, hues, shades);
      final said = ink.withValues(alpha: ink.a * (at != null && at != index ? 0.4 : 1));
      if (one.how == CheckIs.notMade) {
        hatch(canvas, column, color: said, step: 4);
      } else {
        canvas.drawRRect(column, Paint()..color = said);
      }
    }
  }
}
