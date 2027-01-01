/// What the pages about competitors draw: how near each of them stands to us, and how far their prices lie
/// from ours.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../parts/said.dart' show shareOf;
import '../parts/charts.dart' show Near;
import 'rival_words.dart';

/// Those whose closeness was worked out, the nearest first.
List<Near> nearestOf(List<Json> rivals) {
  final some = [
    for (final one in rivals)
      if (shareOf(mapOf(one['fit'])['value']) case final value?) (one, value.toDouble()),
  ]..sort((a, b) => b.$2.compareTo(a.$2));

  return [for (final (at, (one, score)) in some.indexed) (place: at + 1, rival: one, score: score)];
}

/// The number a competitor has in the drawing, before their row.
class PlaceMark extends StatelessWidget {
  const PlaceMark(this.place, {super.key});

  final int place;

  @override
  Widget build(BuildContext context) => Container(
    width: 38,
    height: 38,
    alignment: Alignment.center,
    decoration: BoxDecoration(shape: BoxShape.circle, color: context.hues.sky.hue),
    child: Text(
      '$place',
      style: context.type.titleSmall?.copyWith(color: context.hues.sky.on),
      textScaler: MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.2),
    ),
  );
}

/// One price of theirs as far from ours as it lies: ours is the line in the middle, what is cheaper lies
/// before it in the way the page is read and what is dearer behind.
class FromOurs extends StatelessWidget {
  const FromOurs(this.percent, {super.key, required this.widest, this.isUnsure = false});

  final double percent;

  /// The farthest of all that are drawn on this scale.
  final double widest;

  /// Nobody has checked that the two are the same: the mark is paler.
  final bool isUnsure;

  @override
  Widget build(BuildContext context) {
    final hue = percent < 0 ? context.hues.coral : context.hues.teal;
    final part = widest == 0 ? 0.0 : (percent.abs() / widest).clamp(0.04, 1.0).toDouble();
    Widget half({required bool isBefore}) => Expanded(
      child: percent == 0 || (percent < 0) != isBefore
          ? const SizedBox(height: 14)
          : FractionallySizedBox(
              alignment: isBefore
                  ? AlignmentDirectional.centerEnd
                  : AlignmentDirectional.centerStart,
              widthFactor: part,
              child: Container(
                height: 14,
                decoration: BoxDecoration(
                  color: isUnsure ? hue.hue.withValues(alpha: 0.4) : hue.hue,
                  borderRadius: BorderRadiusDirectional.horizontal(
                    start: isBefore ? const Radius.circular(Corner.mark) : Radius.zero,
                    end: isBefore ? Radius.zero : const Radius.circular(Corner.mark),
                  ),
                ),
              ),
            ),
    );

    return ExcludeSemantics(
      child: Container(
        decoration: BoxDecoration(
          color: context.hues.track,
          borderRadius: BorderRadius.circular(Corner.pill),
        ),
        child: Row(
          children: [
            half(isBefore: true),
            Container(width: 3, height: 26, color: context.shades.text),
            half(isBefore: false),
          ],
        ),
      ),
    );
  }
}

/// `27.2% below ours`, in the words of the page.
String farFromOurs(BuildContext context, Object? percent) =>
    rivalSays(context, 'compare.${wayOf(percent)}', {'share': distanceOf(percent)});

/// What a price was and what it is, where a change moved one. Null for every other change.
class PriceMoved extends StatelessWidget {
  const PriceMoved._(this.was, this.now, this.names);

  static PriceMoved? of(BuildContext context, Json change) {
    final (was, now) = (mapOrNull(change['was']), mapOrNull(change['is']));
    if (shareOf(was?['amount']) == null || shareOf(now?['amount']) == null) return null;
    if (was!['currency'] != now!['currency']) return null;
    final strings = Strings.of(context);
    String name(Json price, String other) => was['price_kind'] == now['price_kind']
        ? strings('strategy.phone.rivals.$other')
        : rivalSays(context, 'words.price_kinds.${price['price_kind']}');

    return PriceMoved._(was, now, (name(now, 'now'), name(was, 'before')));
  }

  final Json was;
  final Json now;
  final (String, String) names;

  @override
  Widget build(BuildContext context) => WasNow(
    now: shareOf(now['amount'])!.toDouble(),
    was: shareOf(was['amount'])!.toDouble(),
    nowSays: moneyOf(now) ?? '',
    wasSays: moneyOf(was) ?? '',
    names: names,
  );
}
