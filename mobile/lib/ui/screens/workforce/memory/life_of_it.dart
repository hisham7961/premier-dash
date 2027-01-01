/// The days something remembered held, each version as a band on one line of days: what a correction replaced thin and
/// quiet, the one that is read broad. One that waits for approval, or was refused, never held and is an outline.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../ops/ops_words.dart' show todayThere;
import '../parts/moments.dart' show dayOf;
import 'memory_words.dart';

class LifeOfIt extends StatelessWidget {
  const LifeOfIt(this.item, {super.key});

  final Json item;

  /// The last day it held: the one agreed on, or the one it was ended, replaced or removed on.
  static Object? _until(Json one) =>
      mapOrNull(one['ended'])?['at'] ?? mapOrNull(one['forgotten'])?['at'] ?? one['valid_until'];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    DateTime? lies(Object? at) => DateTime.tryParse(formats.dayOn(at));
    final seen = lies(item['observed_on']);
    if (seen == null) return const SizedBox.shrink();
    final today = lies(todayThere(context)) ?? seen;
    final before = [
      for (final one in rowsOf(item['history']))
        if (one['id'] != item['id'])
          if (lies(one['observed_on']) case final day? when !day.isAfter(seen)) (one, day),
    ];
    final until = lies(_until(item));
    final from = before.fold(seen, (first, one) => one.$2.isBefore(first) ? one.$2 : first);
    final end = [today, ?until, seen].reduce((a, b) => a.isAfter(b) ? a : b);
    final span = end.difference(from).inDays;
    double at(DateTime day) => span == 0 ? 0 : (day.difference(from).inDays / span).clamp(0, 1);
    final never = const {'proposed', 'refused'}.contains(item['state']);
    final way = Directionality.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    Widget band(DateTime start, DateTime? stop, {Color? color, required double high}) =>
        LayoutBuilder(
          builder: (context, room) {
            final least = high.clamp(0, room.maxWidth);
            final left = (at(start) * room.maxWidth).clamp(0.0, room.maxWidth - least);
            final right = stop == null ? room.maxWidth : at(stop) * room.maxWidth;

            return Align(
              alignment: Alignment.centerLeft,
              child: Container(
                margin: EdgeInsets.only(left: left),
                width: (right - left).clamp(least.toDouble(), room.maxWidth - left),
                height: high,
                decoration: bead(
                  context,
                  color,
                  corner: Corner.small,
                  edge: color == null ? context.hues.sky.hue : null,
                  width: 2,
                ),
              ),
            );
          },
        );
    Widget edge(String name, String said, TextAlign to) => Expanded(
      child: Column(
        textDirection: TextDirection.ltr,
        crossAxisAlignment: to == TextAlign.left
            ? CrossAxisAlignment.start
            : CrossAxisAlignment.end,
        children: [
          Text(memorySay(strings, 'item.$name'), style: quiet, textDirection: way),
          Text(said, style: context.type.titleSmall, textAlign: to, textDirection: way),
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final (one, day) in before) ...[
          ProseText(
            one['withheld'] == null
                ? isolated('${one['text'] ?? ''}')
                : memorySay(strings, 'withheld.${one['withheld']}'),
            style: quiet,
          ),
          ExcludeSemantics(
            child: band(day, lies(_until(one)) ?? seen, color: context.shades.text3, high: 10),
          ),
        ],
        ExcludeSemantics(
          child: band(seen, until, color: never ? null : context.hues.sky.hue, high: 40),
        ),
        // Time runs from left to right in both languages.
        Row(
          textDirection: TextDirection.ltr,
          spacing: Space.three,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            edge('observed', dayOf(context, item['observed_on']), TextAlign.left),
            edge(
              'validUntil',
              item['valid_until'] == null
                  ? memorySay(strings, 'item.noEnd')
                  : dayOf(context, item['valid_until']),
              TextAlign.right,
            ),
          ],
        ),
      ],
    );
  }
}
