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

/// What a set of checks said about one year, counted. [isUnheld] where nothing of that year is held at all.
class CheckYear {
  const CheckYear(this.name, this.counts, {this.isUnheld = false});

  final String name;
  final Map<CheckIs, int> counts;
  final bool isUnheld;
}

/// The same checks over the years, each year one column of all of them: what was found at the foot, by how much it presses, so
/// that the years are compared on one line, and over it what was in order, had nothing to look at or could not be made. A year
/// nothing is held for is a low hatched stump. The years run from left to right in both languages.
class CheckYears extends StatefulWidget {
  const CheckYears(
    this.years, {
    super.key,
    required this.says,
    required this.names,
    required this.reads,
    required this.ends,
    this.atRest,
    this.high = 120,
  });

  /// The earliest first.
  final List<CheckYear> years;
  final String says;
  final Map<CheckIs, String> names;

  /// What a year says, in words.
  final String Function(CheckYear year) reads;

  /// The first and the last day, under the two ends.
  final (String, String) ends;
  final Widget? atRest;
  final double high;

  @override
  State<CheckYears> createState() => _CheckYearsState();
}

class _CheckYearsState extends State<CheckYears> {
  int? _at;

  @override
  Widget build(BuildContext context) {
    final years = widget.years;
    final at = _at == null || _at! >= years.length ? null : _at;
    final quiet = context.type.bodySmall;

    return Drawing(
      says: widget.says,
      rows: [for (final year in years) (year.name, widget.reads(year))],
      readout: at == null
          ? widget.atRest
          : Semantics(
              liveRegion: true,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(years[at].name, style: context.type.titleSmall),
                  Text(widget.reads(years[at]), style: quiet),
                ],
              ),
            ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Finger(
            count: years.length,
            chosen: at,
            onChoose: (index) => setState(() => _at = index),
            child: CustomPaint(
              painter: _Years(context, years, at),
              size: Size(double.infinity, widget.high),
            ),
          ),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                for (final day in [widget.ends.$1, widget.ends.$2])
                  Text(day, style: quiet, textDirection: Directionality.of(context)),
              ],
            ),
          ),
          DrawingKey([
            for (final how in CheckIs.values)
              if (years.any((year) => (year.counts[how] ?? 0) > 0))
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

class _Years extends Painted {
  _Years(super.context, this.years, this.at);

  final List<CheckYear> years;
  final int? at;

  @override
  List<Object?> get drawn => [
    at,
    for (final year in years) ...[year.name, year.isUnheld, ...year.counts.values],
  ];

  @override
  void paint(Canvas canvas, Size size) {
    if (years.isEmpty) return;
    final wide = size.width / years.length;
    final gap = years.length > 24 ? 2.0 : 5.0;
    final most = years
        .map((year) => year.counts.values.fold(0, (sum, count) => sum + count))
        .reduce(math.max);
    for (final (index, year) in years.indexed) {
      final shown = at != null && at != index ? 0.4 : 1.0;
      RRect piece(double top, double tall) => RRect.fromRectAndRadius(
        Rect.fromLTWH(index * wide + gap / 2, top, math.min(wide - gap, 64), tall),
        Radius.circular(math.min(5, math.min(tall, wide - gap) / 2)),
      );
      if (year.isUnheld || most == 0) {
        final ink = hues.hatch;
        hatch(
          canvas,
          piece(size.height - 18, 18),
          color: ink.withValues(alpha: ink.a * shown),
          step: 4,
        );
        continue;
      }
      var foot = size.height;
      for (final how in CheckIs.values) {
        final count = year.counts[how] ?? 0;
        if (count == 0) continue;
        final tall = size.height * count / most;
        final ink = _inkOf(how, hues, shades);
        final said = ink.withValues(alpha: ink.a * shown);
        final drawn = piece(foot - tall, math.max(1, tall - 2));
        if (how == CheckIs.notMade) {
          hatch(canvas, drawn, color: said, step: 4);
        } else {
          canvas.drawRRect(drawn, Paint()..color = said);
        }
        foot -= tall;
      }
    }
  }
}
