/// Two records that may be one, drawn: two circles that lie over each other as far as it is sure, and between what both
/// say a thread that is whole where they agree and broken where they do not.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import 'match_parts.dart';

/// How far the circles lie over each other, by what the server calls the sureness. Nothing is measured here: the word stands beside.
const _over = {'certain': 0.72, 'likely': 0.42, 'weak': 0.1};

/// The two circles of a question. One that is not known at all (`sureness` null) stands apart.
class SidesMark extends StatelessWidget {
  const SidesMark(this.sureness, {super.key, this.high = 26, this.isOne = false});

  final Object? sureness;
  final double high;

  /// They were found to be one: a single circle.
  final bool isOne;

  static double _shares(Object? sureness, bool isOne) => isOne ? 1 : _over['$sureness'] ?? 0;

  @override
  Widget build(BuildContext context) => CustomPaint(
    size: Size(high * (2 - _shares(sureness, isOne)), high),
    painter: _Sides(context, _shares(sureness, isOne), Directionality.of(context)),
  );
}

class _Sides extends Painted {
  _Sides(super.context, this.over, this.way);

  final double over;
  final TextDirection way;

  @override
  List<Object?> get drawn => [over, way, hues.teal];

  @override
  void paint(Canvas canvas, Size size) {
    final r = size.height / 2;
    final isRight = way == TextDirection.rtl;
    final (start, end) = (Offset(r, r), Offset(size.width - r, r));
    final (ours, theirs) = isRight ? (end, start) : (start, end);
    canvas
      ..drawCircle(ours, r, Paint()..color = hues.teal.hue)
      ..drawCircle(theirs, r, Paint()..color = hues.sky.hue);
    if (over <= 0 || over >= 1) return;
    // What they share is lit.
    canvas.drawPath(
      Path.combine(
        PathOperation.intersect,
        Path()..addOval(Rect.fromCircle(center: ours, radius: r)),
        Path()..addOval(Rect.fromCircle(center: theirs, radius: r)),
      ),
      Paint()..color = hues.teal.lit,
    );
  }
}

/// What a value is, to be held against the other side's.
String _bare(Json? value) => switch (value?['value']) {
  null => '',
  // The same digits in two currencies are two amounts.
  final Map<dynamic, dynamic> said =>
    '${said['key'] ?? said['value'] ?? said['text']} ${said['currency'] ?? ''}'
        .trim()
        .toLowerCase(),
  final said => '$said'.trim().toLowerCase(),
};

/// What both sides say, line by line: those that differ first, then those they share, then what only one of them says.
class Compared extends StatelessWidget {
  const Compared(this.ours, this.theirs, {super.key});

  final Json ours;
  final Json theirs;

  static List<(String, Json?, Json?)> _lines(Strings strings, Json ours, Json theirs) {
    final (a, b) = (
      {for (final one in rowsOf(ours['values'])) '${one['key']}': one},
      {for (final one in rowsOf(theirs['values'])) '${one['key']}': one},
    );
    int rank((String, Json?, Json?) line) => line.$2 == null || line.$3 == null
        ? 2
        : _bare(line.$2) == _bare(line.$3)
        ? 1
        : 0;
    final lines = [
      for (final key in {...a.keys, ...b.keys})
        // The name stands under the circles.
        if (key != 'name' && !key.endsWith('_name'))
          (saidBy(strings, (a[key] ?? b[key])!['title']) ?? '', a[key], b[key]),
    ];

    return [
      for (final at in const [0, 1, 2]) ...lines.where((line) => rank(line) == at),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final style = context.type.bodyMedium!.copyWith(color: context.shades.text);
    Widget says(Json? value, TextAlign align) => value == null
        ? Text(
            linkSay(strings, 'nothing'),
            textAlign: align,
            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
          )
        : DefaultTextStyle(
            style: style,
            textAlign: align,
            child: Align(
              alignment: align == TextAlign.start
                  ? AlignmentDirectional.centerStart
                  : AlignmentDirectional.centerEnd,
              child: valueOf(context, value),
            ),
          );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final (name, ours, theirs) in _lines(strings, ours, theirs))
          Semantics(
            container: true,
            label: ours != null && theirs != null && _bare(ours) != _bare(theirs)
                ? linkSay(strings, 'differs')
                : null,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  name,
                  textAlign: TextAlign.center,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                if (ours != null && theirs != null && _bare(ours) == _bare(theirs))
                  Row(
                    spacing: Space.two,
                    children: [
                      const Expanded(child: _Thread(ThreadIs.whole)),
                      Flexible(flex: 4, child: says(ours, TextAlign.center)),
                      const Expanded(child: _Thread(ThreadIs.whole, isFromEnd: true)),
                    ],
                  )
                else
                  Row(
                    spacing: Space.two,
                    children: [
                      Expanded(flex: 3, child: says(ours, TextAlign.start)),
                      Expanded(
                        child: _Thread(
                          ours == null || theirs == null ? ThreadIs.begun : ThreadIs.broken,
                          isFromEnd: ours == null,
                        ),
                      ),
                      Expanded(flex: 3, child: says(theirs, TextAlign.end)),
                    ],
                  ),
              ],
            ),
          ),
      ],
    );
  }
}

enum ThreadIs { whole, broken, begun }

/// The thread between two sides: whole, torn in the middle, or begun from the one side that says something.
class _Thread extends StatelessWidget {
  const _Thread(this.its, {this.isFromEnd = false});

  final ThreadIs its;
  final bool isFromEnd;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 14,
    child: CustomPaint(
      painter: _ThreadPainter(
        context,
        its,
        isFromEnd != (Directionality.of(context) == TextDirection.rtl),
      ),
    ),
  );
}

class _ThreadPainter extends Painted {
  _ThreadPainter(super.context, this.its, this.isTurned);

  final ThreadIs its;
  final bool isTurned;

  @override
  List<Object?> get drawn => [its, isTurned, hues.teal];

  @override
  void paint(Canvas canvas, Size size) {
    final y = size.height / 2;
    double x(double at) => isTurned ? size.width - at : at;
    void line(double from, double to, Color color) => canvas.drawLine(
      Offset(x(from), y),
      Offset(x(to), y),
      Paint()
        ..color = color
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 3,
    );
    void end(double at, Color color) =>
        canvas.drawCircle(Offset(x(at), y), 4.5, Paint()..color = color);
    switch (its) {
      case ThreadIs.whole:
        line(4.5, size.width, hues.teal.hue);
        end(4.5, hues.teal.hue);
      case ThreadIs.broken:
        final gap = math.min(9.0, size.width / 5);
        line(4.5, size.width / 2 - gap, hues.coral.hue);
        line(size.width / 2 + gap, size.width - 4.5, hues.coral.hue);
        end(4.5, hues.coral.hue);
        end(size.width - 4.5, hues.coral.hue);
      case ThreadIs.begun:
        line(4.5, size.width * 0.45, shades.text3);
        end(4.5, shades.text3);
    }
  }
}

/// The two sides face to face: the circles, under each its record, and what both say between them.
class FaceToFace extends StatelessWidget {
  const FaceToFace(this.match, {super.key, this.isOne = false});

  final Json match;
  final bool isOne;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (ours, theirs) = (
      rowsOf(match['ours']).firstOrNull ?? const <String, dynamic>{},
      rowsOf(match['theirs']).firstOrNull ?? const <String, dynamic>{},
    );
    final names = namesOf(strings, match);
    final calls = [
      for (final side in [ours, theirs]) saidBy(strings, side['calls']),
    ];
    Widget side(int at, Json part, String? name) => Column(
      crossAxisAlignment: at == 0 ? CrossAxisAlignment.start : CrossAxisAlignment.end,
      spacing: Space.one,
      children: [
        for (final (words, style) in [
          (name, context.type.titleMedium),
          (saidBy(strings, part['origin']), context.type.bodyMedium),
          if (part['hidden'] != true) (calls[at], context.type.bodySmall),
          if (part['is_there'] == false) (linkSay(strings, 'gone'), context.type.bodySmall),
        ])
          if (words != null && words.isNotEmpty)
            Text(
              isolated(words),
              textAlign: at == 0 ? TextAlign.start : TextAlign.end,
              style: style,
            ),
      ],
    );

    // Large letters want the whole line.
    final isBeside = MediaQuery.textScalerOf(context).scale(1) < 1.3;
    Widget mark(double high) => ExcludeSemantics(
      child: SidesMark(mapOf(match['sureness'])['key'], high: high, isOne: isOne),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (names.length == 1) NameText(names.single, style: FigureSize.head.words(context)),
        if (isBeside)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.three,
            children: [
              Expanded(child: side(0, ours, names.length == 1 ? null : names.first)),
              mark(72),
              Expanded(child: side(1, theirs, names.length == 1 ? null : names.last)),
            ],
          )
        else ...[
          Center(child: mark(72)),
          side(0, ours, names.length == 1 ? null : names.first),
          side(1, theirs, names.length == 1 ? null : names.last),
        ],
        Compared(ours, theirs),
      ],
    );
  }
}
