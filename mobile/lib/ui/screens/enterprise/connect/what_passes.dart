/// What passes from a provider through one account to the company: a thread for each kind of data that was chosen, from
/// where it comes to where it goes. What came whole runs through. What is late or misses days goes on in dashes behind the
/// account, what broke off or is not read ends before it, and what never came is an outline.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'connect_parts.dart';

enum _Look { whole, late, gaps, cut, never }

typedef _Kind = ({String key, HueStep Function(Spectrum hues) hue, _Look look, int count});

class WhatPasses extends StatelessWidget {
  const WhatPasses(this.its, {super.key, required this.from, required this.to});

  /// `evidence` of `GET accounts/{account}/health`.
  final Json its;
  final String from;
  final String to;

  List<_Kind> get _kinds {
    int n(String key) => its[key] == null ? 0 : idOf(its[key]);
    final never = math.max(
      0,
      n('streams') - n('well') - n('late') - n('with_holes') - n('broken') - n('halted'),
    );

    return [
      (key: 'well', hue: (Spectrum hues) => hues.teal, look: _Look.whole, count: n('well')),
      (key: 'late', hue: (Spectrum hues) => hues.amber, look: _Look.late, count: n('late')),
      (
        key: 'with_holes',
        hue: (Spectrum hues) => hues.amber,
        look: _Look.gaps,
        count: n('with_holes'),
      ),
      (key: 'broken', hue: (Spectrum hues) => hues.coral, look: _Look.cut, count: n('broken')),
      (key: 'halted', hue: (Spectrum hues) => hues.amber, look: _Look.cut, count: n('halted')),
      (key: 'never', hue: (Spectrum hues) => hues.mute, look: _Look.never, count: never),
    ].where((one) => one.count > 0).toList();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final kinds = _kinds;
    final threads = kinds.fold(0, (sum, one) => sum + one.count);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          crossAxisAlignment: CrossAxisAlignment.end,
          spacing: Space.four,
          children: [
            Flexible(flex: 2, child: Text(from, style: quiet)),
            Flexible(
              flex: 3,
              child: Text(to, style: quiet, textAlign: TextAlign.end),
            ),
          ],
        ),
        ExcludeSemantics(
          child: SizedBox(
            height: threads > 6 ? 112 : 76,
            child: CustomPaint(
              painter: _Passing(
                [
                  for (final one in kinds)
                    for (var nth = 0; nth < one.count; nth++) (one.look, one.hue(context.hues).hue),
                ],
                ink: context.shades.text,
                faint: context.shades.text3,
                isTurned: Directionality.of(context) == TextDirection.rtl,
              ),
            ),
          ),
        ),
        if (kinds.isNotEmpty)
          Semantics(
            container: true,
            label: centerSay(strings, 'account.passes.kinds'),
            child: Wrap(
              spacing: Space.four,
              runSpacing: Space.one,
              children: [
                for (final one in kinds)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: Space.two,
                    children: [
                      // As its thread is drawn, for three of them share one hue.
                      ExcludeSemantics(
                        child: CustomPaint(
                          size: const Size(Space.six, Space.three),
                          painter: _Piece(
                            one.look,
                            one.hue(context.hues).hue,
                            faint: context.shades.text3,
                            isTurned: Directionality.of(context) == TextDirection.rtl,
                          ),
                        ),
                      ),
                      Flexible(
                        child: Text(
                          centerSay(strings, 'account.passes.${one.key}'),
                          style: context.type.bodySmall,
                        ),
                      ),
                      Text(isolated(formats.count(one.count)), style: context.type.titleSmall),
                    ],
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

void _broken(Canvas canvas, Path path, Paint pen, double on, double off) {
  for (final part in path.computeMetrics()) {
    for (var at = 0.0; at < part.length; at += on + off) {
      canvas.drawPath(part.extractPath(at, math.min(at + on, part.length)), pen);
    }
  }
}

/// A piece of one thread in front of its word: whole, in dots, with a gap, ended half way or an outline.
class _Piece extends CustomPainter {
  const _Piece(this.look, this.colour, {required this.faint, required this.isTurned});

  final _Look look;
  final Color colour;
  final Color faint;
  final bool isTurned;

  @override
  void paint(Canvas canvas, Size size) {
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    Paint pen(Color colour, double width) => Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = width
      ..color = colour;
    Path way(double from, double to) => Path()
      ..moveTo(from, size.height / 2)
      ..lineTo(to, size.height / 2);
    final all = way(2, size.width - 2);
    final strong = pen(colour, 4);
    switch (look) {
      case _Look.whole:
        canvas.drawPath(all, strong);
      case _Look.late:
        _broken(canvas, all, strong, 0.5, 6);
      case _Look.gaps:
        _broken(canvas, all, strong, 6.5, 7);
      case _Look.cut:
        canvas.drawPath(way(2, size.width * 0.4), strong);
        _broken(canvas, way(size.width * 0.4 + 6, size.width - 1), pen(faint, 2), 2, 4);
      case _Look.never:
        _broken(canvas, all, pen(faint, 2), 3, 5);
    }
  }

  @override
  bool shouldRepaint(_Piece old) =>
      old.look != look || old.colour != colour || old.faint != faint || old.isTurned != isTurned;
}

class _Passing extends CustomPainter {
  const _Passing(this.threads, {required this.ink, required this.faint, required this.isTurned});

  final List<(_Look, Color)> threads;
  final Color ink;
  final Color faint;

  /// It passes with the reading: from the provider, where a line begins.
  final bool isTurned;

  static const _ring = 18.0;
  static const _room = 8.0;

  bool _isCut(_Look look) => look == _Look.cut || look == _Look.never;

  @override
  void paint(Canvas canvas, Size size) {
    if (isTurned) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final (middle, half) = (size.width / 2, size.height / 2);
    final count = threads.length;
    final thick = count > 12
        ? 2.5
        : count > 5
        ? 4.0
        : 6.0;
    final reach = math.min(18.0, (size.height - 16) / math.max(1, count - 1));
    final close = math.min(6.0, (2 * _ring - 12) / math.max(1, count - 1));
    Paint pen(Color colour, double width) => Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = width
      ..color = colour;
    final (before, after) = (middle - _ring - _room, middle + _ring + _room);

    if (count == 0) {
      _broken(
        canvas,
        Path()
          ..moveTo(0, half)
          ..lineTo(before, half),
        pen(faint, 2),
        5,
        7,
      );
      _broken(
        canvas,
        Path()
          ..moveTo(after, half)
          ..lineTo(size.width, half),
        pen(faint, 2),
        5,
        7,
      );
    }
    for (final (nth, (look, colour)) in threads.indexed) {
      final off = nth - (count - 1) / 2;
      final (far, near) = (half + off * reach, half + off * close);
      final comes = Path()
        ..moveTo(thick / 2, far)
        ..cubicTo(middle * 0.5, far, middle * 0.55, near, before, near);
      final goes = Path()
        ..moveTo(after, near)
        ..cubicTo(middle * 1.45, near, middle * 1.5, far, size.width - thick / 2, far);
      look == _Look.never
          ? _broken(canvas, comes, pen(faint, 2), 5, 7)
          : canvas.drawPath(comes, pen(colour, thick));
      switch (look) {
        case _Look.whole:
          canvas.drawPath(goes, pen(colour, thick));
        case _Look.late:
          _broken(canvas, goes, pen(colour, thick), 1, 12);
        case _Look.gaps:
          _broken(canvas, goes, pen(colour, thick), 24, 13);
        case _Look.cut || _Look.never:
          _broken(canvas, goes, pen(faint, 2), 5, 7);
      }
    }

    final at = Offset(middle, half);
    if (threads.every((one) => _isCut(one.$1))) {
      _broken(
        canvas,
        Path()..addOval(Rect.fromCircle(center: at, radius: _ring)),
        pen(ink, 3),
        5,
        7,
      );
      if (count > 0) canvas.drawLine(at - const Offset(7, 0), at + const Offset(7, 0), pen(ink, 3));
    } else {
      canvas
        ..drawCircle(at, _ring, pen(ink, 3))
        ..drawCircle(at, 5, Paint()..color = ink);
    }
  }

  @override
  bool shouldRepaint(_Passing old) =>
      old.threads.toString() != threads.toString() ||
      old.ink != ink ||
      old.faint != faint ||
      old.isTurned != isTurned;
}
