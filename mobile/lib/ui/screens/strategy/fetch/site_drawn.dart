/// What the pages about one site and one page of it draw: each visit on its day, and the course of a page from its
/// first reading to the last visit.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';

/// What came of a visit: the page was read, it could not be, or it was not asked for at all.
enum Came { read, failed, unasked }

Came cameOf(Object? state) => switch (state) {
  'read' || 'unchanged' => Came.read,
  'paused' || 'over_budget' => Came.unasked,
  _ => Came.failed,
};

/// Every visit as a stone on its day, from the first day to the last: full where the page was read, coral where it
/// was not, an empty outline where nothing was asked. The day under the finger says what came of it.
class VisitsByDay extends StatefulWidget {
  const VisitsByDay(this.visits, {super.key});

  final List<Json> visits;

  @override
  State<VisitsByDay> createState() => _VisitsByDayState();
}

class _VisitsByDayState extends State<VisitsByDay> {
  String? _day;

  /// The oldest day first. As many of the last as have room beside each other.
  static const int _most = 12;

  Map<String, List<Json>> get _days {
    final found = <String, List<Json>>{};
    for (final one in widget.visits) {
      if (one['at'] case final String at) found.putIfAbsent(at.substring(0, 10), () => []).add(one);
    }
    final keys = found.keys.toList()..sort();

    return {for (final key in keys.skip(math.max(0, keys.length - _most))) key: found[key]!};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final days = _days;
    if (days.isEmpty) return const SizedBox.shrink();
    final chosen = days.containsKey(_day) ? _day! : days.keys.last;
    final high = days.values.map((all) => all.length).reduce(math.max);
    String told(String day) {
      final counts = <String, int>{};
      for (final one in days[day]!) {
        final what = saidOf(strings, one['state']) ?? '';
        counts[what] = (counts[what] ?? 0) + 1;
      }

      return [
        for (final MapEntry(:key, :value) in counts.entries)
          value == 1 ? key : '$key (${formats.count(value)})',
      ].join(strings.isArabic ? '، ' : ', ');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LayoutBuilder(
          builder: (context, box) {
            final wide = math.min(box.maxWidth / days.length, 64.0);
            final stone = math.min(wide - 6, high > 4 ? 132 / high - 3 : 26.0).clamp(8.0, 26.0);

            // Time runs from left to right in both languages.
            return Row(
              textDirection: TextDirection.ltr,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (final day in days.keys)
                  Semantics(
                    button: true,
                    selected: day == chosen,
                    label: '${formats.date(day)}: ${told(day)}',
                    excludeSemantics: true,
                    child: InkWell(
                      onTap: () => setState(() => _day = day),
                      borderRadius: BorderRadius.circular(Corner.mark),
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(minHeight: 48),
                        child: SizedBox(
                          width: wide,
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            mainAxisAlignment: MainAxisAlignment.end,
                            spacing: 3,
                            children: [
                              for (final one in days[day]!) _stone(context, one, stone),
                              const SizedBox(height: 1),
                              Container(
                                width: wide - 6,
                                height: 3,
                                decoration: BoxDecoration(
                                  color: day == chosen ? context.shades.text : context.shades.edge,
                                  borderRadius: BorderRadius.circular(2),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
              ],
            );
          },
        ),
        ProseText('${formats.date(chosen)}: ${told(chosen)}', style: context.type.bodySmall),
      ],
    );
  }

  static Widget _stone(BuildContext context, Json one, double side) {
    final came = cameOf(mapOf(one['state'])['code']);
    final hue = switch (came) {
      Came.read => context.hues.teal,
      Came.failed => context.hues.coral,
      Came.unasked => context.hues.mute,
    };

    return Container(
      width: math.max(side, 14),
      height: side,
      decoration: BoxDecoration(
        gradient: came == Came.unasked ? null : hue.run(),
        border: came == Came.unasked ? Border.all(color: hue.hue, width: 1.5) : null,
        borderRadius: BorderRadius.circular(math.min(side / 3, 7)),
      ),
    );
  }
}

/// From the first reading of a page to our last visit: a knot for each version, solid as long as it could be read,
/// hatched where the last visits found nothing. Left to right in both languages.
class PageCourse extends StatelessWidget {
  const PageCourse({
    super.key,
    required this.versions,
    required this.readTo,
    required this.seenTo,
    required this.says,
  });

  final List<DateTime> versions;
  final DateTime readTo;
  final DateTime seenTo;
  final String says;

  @override
  Widget build(BuildContext context) => Semantics(
    label: says,
    child: CustomPaint(
      painter: _Course(versions, readTo, seenTo, context),
      child: const SizedBox(height: 34, width: double.infinity),
    ),
  );
}

class _Course extends Painted {
  _Course(this.versions, this.readTo, this.seenTo, super.context);

  final List<DateTime> versions;
  final DateTime readTo;
  final DateTime seenTo;

  @override
  List<Object?> get drawn => [...versions, readTo, seenTo];

  @override
  void paint(Canvas canvas, Size size) {
    final from = versions.reduce((a, b) => a.isBefore(b) ? a : b);
    final all = math.max(1, seenTo.difference(from).inHours);
    const edge = 13.0;
    double at(DateTime day) =>
        edge + (size.width - edge * 2) * (day.difference(from).inHours / all).clamp(0, 1);
    final middle = size.height / 2;
    RRect run(double a, double b) => RRect.fromRectAndRadius(
      Rect.fromLTRB(a, middle - 7, b, middle + 7),
      const Radius.circular(7),
    );
    final (first, read, seen) = (at(from), at(readTo), at(seenTo));
    if (seen - read > 14) notYet(canvas, run(read - 7, seen + 7));
    canvas.drawRRect(
      run(first - 7, math.max(read, first) + 7),
      Paint()
        ..shader = LinearGradient(colors: [hues.teal.deep, hues.teal.hue])
            .createShader(Rect.fromLTRB(first, 0, math.max(read, first + 1), size.height)),
    );
    for (final day in versions) {
      canvas
        ..drawCircle(Offset(at(day), middle), 12, Paint()..color = hues.teal.lit)
        ..drawCircle(Offset(at(day), middle), 5, Paint()..color = hues.teal.deep);
    }
    // Our last visit.
    canvas
      ..drawCircle(Offset(seen, middle), 9, Paint()..color = shades.tile)
      ..drawCircle(
        Offset(seen, middle),
        9,
        Paint()
          ..color = shades.text
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3,
      );
  }
}
