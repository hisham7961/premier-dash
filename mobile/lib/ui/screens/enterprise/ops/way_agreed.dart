/// How a piece of work is meant to go: its steps as one road that turns at the edge of the page, and along it the time
/// that was agreed, as a light under the part it is for. A stretch between two steps is full where it is work and
/// barred where it is waiting; where nobody said which, it is a thread.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import 'agreed_work.dart' show whole;
import 'process_acts.dart';

/// What a step is, beside being one of them.
enum StepRole { usual, starts, ends, exits, fails, optional }

typedef WayStep = ({String key, String name, StepRole role});

/// A time that was agreed, from one step to another by their places on the road.
typedef AgreedTime = ({int from, int to, String hours, bool isWorking, bool isWhole});

class AgreedWay {
  const AgreedWay(this.steps, this.between, this.times);

  /// Without a [version] they are the steps its cases show, and nothing is said of what may pass.
  factory AgreedWay.of(Strings strings, Json process, Json? version) {
    final its = mapOrNull(version?['definition']) ?? const {};
    final names = {
      for (final step in rowsOf(process['steps'])) '${step['key']}': saidIn(strings, step['title']),
    };
    List<String> words(Object? list) => [
      for (final one in list is Iterable ? list : const <Object?>[]) '$one',
    ];
    final told = words(its['steps']);
    final keys = told.isEmpty ? names.keys.toList() : told;
    final ends = {
      for (final some in its['ends'] is Iterable ? its['ends'] as Iterable : const <Object?>[])
        ...words(some),
    };
    StepRole role(String key) => switch (key) {
      _ when words(its['starts']).contains(key) => StepRole.starts,
      _ when ends.contains(key) => StepRole.ends,
      _ when words(its['exits']).contains(key) => StepRole.exits,
      _ when words(its['fails']).contains(key) => StepRole.fails,
      _ when words(its['optional']).contains(key) => StepRole.optional,
      _ => StepRole.usual,
    };
    final passes = mapOf(its['is'] ?? const {});

    return AgreedWay(
      [for (final key in keys) (key: key, name: names[key] ?? key, role: role(key))],
      [for (var at = 0; at + 1 < keys.length; at++) passes['${keys[at]}>${keys[at + 1]}']],
      [
        for (final one in rowsOf(its['agreed']))
          if (one['from'] == whole ||
              keys.contains(one['from']) && (one['to'] == whole || keys.contains(one['to'])))
            (
              from: one['from'] == whole ? 0 : keys.indexOf('${one['from']}'),
              to: one['from'] == whole || one['to'] == whole
                  ? keys.length - 1
                  : keys.indexOf('${one['to']}'),
              hours: '${one['hours']}',
              isWorking: one['in'] == 'working_hours',
              isWhole: one['from'] == whole,
            ),
      ]..sort((a, b) => (b.to - b.from).abs() - (a.to - a.from).abs()),
    );
  }

  final List<WayStep> steps;

  /// `work`, `wait` or nothing, after each step but the last.
  final List<Object?> between;

  /// The longest of them first.
  final List<AgreedTime> times;

  /// What an agreed time is for, in words.
  String spanOf(Strings strings, AgreedTime time) => time.isWhole
      ? workSay(strings, 'agree.whole')
      : '${workSay(strings, 'agree.from')} ${isolated(steps[time.from].name)} '
            '${amidLine(workSay(strings, 'agree.to'))} ${isolated(steps[time.to].name)}';
}

/// So many hours, as many places as were told.
String hoursSaid(BuildContext context, String told) {
  final strings = Strings.of(context);
  const word = 'enterprise.ground.unit.hours';
  final hours = Decimal.tryParse(told);
  if (hours == null) return isolated(told);
  final even = int.tryParse('$hours'.replaceFirst(RegExp(r'\.0+$'), ''));

  return even != null
      ? strings.plural(word, even)
      : strings(word, {
          'n': isolated(formatsOf(context).decimal(hours, places: '$hours'.split('.').last.length)),
        });
}

class WayAgreed extends StatelessWidget {
  const WayAgreed(this.way, {super.key, required this.holds, this.lit, this.onStep});

  final AgreedWay way;

  /// False while a second person has not approved it: its steps are open.
  final bool holds;

  /// The time that is looked at.
  final AgreedTime? lit;

  /// A press on a step, by its place.
  final ValueChanged<int>? onStep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final scale = MediaQuery.textScalerOf(context).scale(1);
    final type = context.type.labelMedium!.copyWith(height: 1.25);
    final small = context.type.bodySmall!.copyWith(height: 1.25);
    final steps = way.steps;

    return LayoutBuilder(
      builder: (context, room) {
        final wide = room.maxWidth;
        final most = (wide / (100 * math.min(scale, 1.7))).floor().clamp(2, 6);
        // A last line of one step alone is shared out, where fewer beside each other need no more lines.
        var beside = math.max(1, math.min(most, steps.length));
        while (beside > 2 &&
            (steps.length / (beside - 1)).ceil() == (steps.length / beside).ceil()) {
          beside--;
        }
        final own = wide / beside;
        final radius = 13.0 * math.min(scale, 1.3);

        /// What a step leaves free on each side of its words: more where the road turns around them to the next line.
        double free(int at) => at % beside == beside - 1 && at + 1 < steps.length
            ? math.max(Space.five / 2, math.min(radius * 1.6, own / 5))
            : Space.five / 2;
        double tall(int at, String words, TextStyle style) {
          final painter = TextPainter(
            text: TextSpan(text: words, style: style),
            textDirection: Directionality.of(context),
            textScaler: MediaQuery.textScalerOf(context),
          )..layout(maxWidth: own - 2 * free(at));
          final high = painter.height;
          painter.dispose();

          return high;
        }

        String? role(int at) => switch (steps[at].role) {
          StepRole.usual => null,
          StepRole.starts when at == 0 => null,
          StepRole.ends when at == steps.length - 1 => null,
          final one => workSay(strings, 'roles.${one.name}'),
        };

        final tops = <double>[];
        var top = 0.0;
        for (var first = 0; first < steps.length; first += beside) {
          tops.add(top);
          var most = 0.0;
          for (var at = first; at < math.min(first + beside, steps.length); at++) {
            most = math.max(
              most,
              tall(at, steps[at].name, type) + (role(at) == null ? 0 : tall(at, role(at)!, small)),
            );
          }
          top += 2 * radius + 8 + most + Space.three;
        }
        final isTurned = Directionality.of(context) == TextDirection.rtl;

        /// By the way of reading: the second line comes back from where the first one ended.
        Offset place(int at) {
          final (line, along) = (at ~/ beside, at % beside);
          final column = line.isEven ? along : beside - 1 - along;
          final x = (column + 0.5) * own;

          return Offset(isTurned ? wide - x : x, tops[line] + radius + 4);
        }

        final places = [for (var at = 0; at < steps.length; at++) place(at)];

        return SizedBox(
          height: top - Space.three + 4,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned.fill(
                child: ExcludeSemantics(
                  child: CustomPaint(
                    painter: _Road(
                      context,
                      places,
                      way,
                      radius: radius,
                      bulge: own / 2 - radius * 0.6,
                      holds: holds,
                      lit: lit,
                    ),
                  ),
                ),
              ),
              for (final (at, step) in steps.indexed)
                Positioned(
                  left: places[at].dx - own / 2,
                  width: own,
                  top: places[at].dy - radius - 4,
                  child: MergeSemantics(
                    child: Semantics(
                      label: '${at + 1}',
                      hint: at < way.between.length && way.between[at] != null
                          ? workSay(strings, 'agree.is.${way.between[at]}')
                          : null,
                      child: GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        excludeFromSemantics: true,
                        onTap: onStep == null ? null : () => onStep!(at),
                        child: Padding(
                          padding: EdgeInsets.fromLTRB(free(at), 2 * radius + 8, free(at), 0),
                          child: Column(
                            children: [
                              Text(step.name, style: type, textAlign: TextAlign.center),
                              if (role(at) case final said?)
                                Text(
                                  said,
                                  style: small.copyWith(color: context.shades.text3),
                                  textAlign: TextAlign.center,
                                ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }
}

/// What full and barred say of the stretches, where somebody said it of any.
class WhatPasses extends StatelessWidget {
  const WhatPasses(this.way, {super.key});

  final AgreedWay way;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.four,
    runSpacing: Space.one,
    children: [
      for (final is_ in const ['work', 'wait'])
        if (way.between.contains(is_))
          Row(
            mainAxisSize: MainAxisSize.min,
            spacing: Space.two,
            children: [
              ExcludeSemantics(
                child: CustomPaint(
                  size: const Size(26, 10),
                  painter: _Passes(context, isWait: is_ == 'wait'),
                ),
              ),
              Flexible(
                child: Text(
                  workSay(Strings.of(context), 'agree.is.$is_'),
                  style: context.type.bodySmall,
                ),
              ),
            ],
          ),
    ],
  );
}

void _stretch(Canvas canvas, Path way, HueStep hue, {required Object? passes}) {
  final line = Paint()
    ..style = PaintingStyle.stroke
    ..color = hue.hue;
  switch (passes) {
    case 'work':
      canvas.drawPath(way, line..strokeWidth = 9);
    case 'wait':
      canvas.drawPath(
        way,
        line
          ..strokeWidth = 9
          ..color = hue.hue.withValues(alpha: 0.22),
      );
      final bar = Paint()
        ..color = hue.hue
        ..strokeWidth = 1.6;
      for (final part in way.computeMetrics()) {
        for (var at = 2.0; at < part.length; at += 6) {
          final here = part.getTangentForOffset(at)!;
          final side = Offset(-here.vector.dy, here.vector.dx) * 4.5 + here.vector * 2.5;
          canvas.drawLine(here.position - side, here.position + side, bar);
        }
      }
    default:
      canvas.drawPath(way, line..strokeWidth = 2.5);
  }
}

class _Passes extends Painted {
  _Passes(super.context, {required this.isWait});

  final bool isWait;

  @override
  List<Object?> get drawn => [isWait];

  @override
  void paint(Canvas canvas, Size size) => _stretch(
    canvas,
    Path()
      ..moveTo(0, size.height / 2)
      ..lineTo(size.width, size.height / 2),
    hues.teal,
    passes: isWait ? 'wait' : 'work',
  );
}

class _Road extends Painted {
  _Road(
    super.context,
    this.places,
    this.way, {
    required this.radius,
    required this.bulge,
    required this.holds,
    required this.lit,
  });

  final List<Offset> places;
  final AgreedWay way;
  final double radius;

  /// How far a turn may go out beside the last step of its line.
  final double bulge;
  final bool holds;
  final AgreedTime? lit;

  @override
  List<Object?> get drawn => [...places, ...way.steps, ...way.between, radius, bulge, holds, lit];

  Path _from(int at) {
    final (a, b) = (places[at], places[at + 1]);
    final path = Path()..moveTo(a.dx, a.dy);
    if (a.dy == b.dy) return path..lineTo(b.dx, b.dy);
    // It turns on the side it was going to: away from the step before it.
    final before = at == 0 ? null : places[at - 1];
    final out = before != null && before.dy == a.dy
        ? (a.dx - before.dx).sign
        : (a.dx <= b.dx && at == 0 ? 1.0 : -1.0);
    final round = math.min(bulge, (b.dy - a.dy) / 2);
    final edge = a.dx + out * bulge;

    return path
      ..lineTo(edge - out * round, a.dy)
      ..arcToPoint(Offset(edge, a.dy + round), radius: Radius.circular(round), clockwise: out > 0)
      ..lineTo(edge, b.dy - round)
      ..arcToPoint(
        Offset(edge - out * round, b.dy),
        radius: Radius.circular(round),
        clockwise: out > 0,
      )
      ..lineTo(b.dx, b.dy);
  }

  @override
  void paint(Canvas canvas, Size size) {
    if (lit case final time?) {
      final (from, to) = (math.min(time.from, time.to), math.max(time.from, time.to));
      final light = Path();
      for (var at = from; at < to; at++) {
        light.extendWithPath(_from(at), Offset.zero);
      }
      if (from == to) light.addOval(Rect.fromCircle(center: places[from], radius: 0.5));
      // One stroke over the whole of it, so that it is as light where two stretches meet.
      canvas.drawPath(
        light,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2 * radius + 8
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round
          ..color = Color.alphaBlend(hues.teal.hue.withValues(alpha: 0.26), shades.tile),
      );
    }
    for (var at = 0; at + 1 < places.length; at++) {
      _stretch(canvas, _from(at), hues.teal, passes: way.between[at]);
    }
    for (final (at, middle) in places.indexed) {
      final role = way.steps[at].role;
      final isOver = role == StepRole.exits || role == StepRole.fails;
      final isOpen = !holds || isOver || role == StepRole.optional;
      final hue = isOver ? hues.coral : hues.teal;
      canvas.drawCircle(middle, radius, Paint()..color = isOpen ? shades.tile : hue.hue);
      if (isOpen) {
        canvas.drawCircle(
          middle,
          radius - 1,
          Paint()
            ..color = hue.hue
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2,
        );
      }
      words(
        canvas,
        '${at + 1}',
        middle.translate(0, -line / 2),
        color: isOpen ? shades.text : hue.on,
        isStrong: true,
      );
    }
  }
}
