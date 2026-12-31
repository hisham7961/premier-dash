/// The calls of a month on its days: each stands on the day it was made and is as high as what it came to, in the
/// texture of its kind. A finger on a day puts it in the readout and narrows the rows under the drawing to it.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import 'cost_drawings.dart';
import 'cost_words.dart';

/// The day of the month a call was made on, by the clock of its office.
int? dayOfCall(BuildContext context, Json call) =>
    switch (DateTime.tryParse('${call['at'] ?? ''}')) {
      final at? => OfficeTime.of(context).there(at).day,
      null => null,
    };

class CallsOfMonth extends StatelessWidget {
  const CallsOfMonth(
    this.calls, {
    super.key,
    required this.month,
    this.day,
    required this.onDay,
    this.high = 132,
  });

  final List<Json> calls;

  /// `2026-12`.
  final String month;

  /// The day the rows are narrowed to.
  final int? day;
  final ValueChanged<int?> onDay;
  final double high;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final [year, its] = [for (final part in month.split('-')) int.parse(part)];
    final days = DateTime.utc(year, its + 1, 0).day;
    final byDay = <int, List<Json>>{};
    for (final one in calls) {
      if (dayOfCall(context, one) case final on?) (byDay[on] ??= []).add(one);
    }
    final quiet = context.type.labelSmall?.copyWith(color: context.shades.text3);

    void press(double at, double wide) {
      final near = (at / wide * days).floor() + 1;
      // The nearest day on which there was a call: a day is a tenth of a finger.
      final on =
          (byDay.keys.toList()..sort((a, b) => (a - near).abs() - (b - near).abs())).firstOrNull;
      if (on != null) onDay(on == day ? null : on);
    }

    return Semantics(
      label: [
        costSay(strings, 'lines.days'),
        for (final MapEntry(key: on, value: its) in byDay.entries)
          '$on: ${strings.plural('workforce.cost.lines.calls', its.length)}',
      ].join(strings.isArabic ? '، ' : ', '),
      child: ExcludeSemantics(
        // Time runs from left to right in both languages.
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              LayoutBuilder(
                builder: (context, box) => GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTapUp: (at) => press(at.localPosition.dx, box.maxWidth),
                  child: SizedBox(
                    height: high,
                    child: CustomPaint(
                      size: Size.infinite,
                      painter: _Calls(
                        byDay,
                        days: days,
                        day: day,
                        ink: context.hues.coral.hue,
                        ground: context.hues.track,
                        now: context.shades.text,
                      ),
                    ),
                  ),
                ),
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  for (final on in [1, 8, 15, 22, days]) Text('$on', style: quiet),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Calls extends CustomPainter {
  _Calls(
    this.byDay, {
    required this.days,
    required this.day,
    required this.ink,
    required this.ground,
    required this.now,
  });

  final Map<int, List<Json>> byDay;
  final int days;
  final int? day;
  final Color ink;
  final Color ground;
  final Color now;

  @override
  void paint(Canvas canvas, Size size) {
    final step = size.width / days;
    final wide = step - 3;
    double sum(List<Json> its) => its.fold(0, (all, one) => all + sizeOf(one['amount']));
    final most = byDay.values.map(sum).fold(0.0, math.max);
    final foot = size.height;

    for (var on = 1; on <= days; on++) {
      final left = (on - 1) * step + 1.5;
      final its = byDay[on];
      if (its == null) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(Rect.fromLTWH(left, foot - 4, wide, 4), const Radius.circular(2)),
          Paint()..color = ground,
        );
        continue;
      }
      // The rest steps back where one day is looked at.
      final color = day == null || day == on ? ink : ink.withValues(alpha: 0.4);
      var at = foot;
      for (final one in its) {
        final tall = math.max(
          6.0,
          most <= 0 ? 0.0 : sizeOf(one['amount']) / most * (size.height - 6 - 2 * its.length),
        );
        paintPart(
          canvas,
          RRect.fromRectAndRadius(
            Rect.fromLTWH(left, math.max(0, at - tall), wide, tall),
            const Radius.circular(2),
          ),
          math.max(0, costParts.indexOf('${one['state']}')),
          color,
        );
        at -= tall + 2;
      }
      if (day == on) {
        canvas.drawCircle(Offset(left + wide / 2, math.max(3, at - 3)), 2.5, Paint()..color = now);
      }
    }
  }

  @override
  bool shouldRepaint(_Calls old) => old.byDay != byDay || old.day != day || old.ink != ink;
}
