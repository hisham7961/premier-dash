/// What the pages about one site and one page of it draw: each visit on its day, and the course of a page from its
/// first reading to the last visit.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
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
/// was not, low and grey where nothing was asked. The day under the finger says what came of it.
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

  Map<String, List<Json>> _daysBy(Formats formats) {
    final found = <String, List<Json>>{};
    for (final one in widget.visits) {
      if (one['at'] case final String at) found.putIfAbsent(formats.dayOn(at), () => []).add(one);
    }
    final keys = found.keys.toList()..sort();
    if (keys.isEmpty) return const {};
    // A few days keep those between them on which nobody came, so that the distance is seen.
    final (first, last) = (
      DateTime.parse('${keys.first}T00:00Z'),
      DateTime.parse('${keys.last}T00:00Z'),
    );
    final span = last.difference(first).inDays + 1;
    if (span <= _most) {
      return {
        for (var at = 0; at < span; at++)
          if (first.add(Duration(days: at)).toIso8601String().substring(0, 10) case final key)
            key: found[key] ?? const [],
      };
    }

    return {for (final key in keys.skip(math.max(0, keys.length - _most))) key: found[key]!};
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final days = _daysBy(formats);
    if (days.isEmpty) return const SizedBox.shrink();
    final chosen = days[_day]?.isNotEmpty ?? false ? _day! : days.keys.last;
    final high = days.values.map((all) => all.length).reduce(math.max);
    String told(String day) {
      final counts = <String, int>{};
      for (final one in days[day]!) {
        final what = saidOf(strings, one['state']) ?? '';
        counts[what] = (counts[what] ?? 0) + 1;
      }

      return [
        for (final (at, MapEntry(:key, :value)) in counts.entries.indexed)
          '${at == 0 ? key : amidLine(key)}${value == 1 ? '' : ' (${formats.count(value)})'}',
      ].join(strings.isArabic ? '، ' : ', ');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LayoutBuilder(
          builder: (context, box) {
            final wide = box.maxWidth / math.max(days.length, 5);
            final stone = math.min(wide - 6, high > 4 ? 132 / high - 3 : 26.0).clamp(8.0, 26.0);

            // Time runs from left to right in both languages.
            return Row(
              textDirection: TextDirection.ltr,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (final day in days.keys)
                  if (days[day]!.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 3),
                      child: Container(
                        width: wide - 6,
                        height: 3,
                        decoration: bead(context, context.hues.track),
                      ),
                    )
                  else
                    Semantics(
                      button: true,
                      selected: day == chosen,
                      label: '${formats.date(day)}: ${told(day)}',
                      excludeSemantics: true,
                      onTap: () => setState(() => _day = day),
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
                                for (final one in days[day]!) _stone(context, one, stone, wide),
                                const SizedBox(height: 1),
                                Container(
                                  width: wide - 6,
                                  height: 3,
                                  decoration: BoxDecoration(
                                    color: day == chosen
                                        ? context.shades.text
                                        : context.shades.edge,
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

  static Widget _stone(BuildContext context, Json one, double side, double wide) {
    final came = cameOf(mapOf(one['state'])['code']);
    final isAsked = came != Came.unasked;

    return Container(
      width: math.max(side, wide * 0.6),
      height: isAsked ? side : side / 3,
      decoration: BoxDecoration(
        color: isAsked ? null : context.shades.text3,
        gradient: isAsked
            ? (came == Came.read ? context.hues.teal : context.hues.coral).run()
            : null,
        borderRadius: BorderRadius.circular(math.min(side / 3, 7)),
      ),
    );
  }
}
