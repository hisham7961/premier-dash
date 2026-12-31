/// What the pages about competitors draw: how near each of them stands to us, and how far their prices lie
/// from ours.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../parts/said.dart' show shareOf;
import 'rival_words.dart';

/// A competitor with how close they stand, by the place they have among all whose closeness was worked out.
typedef Near = ({int place, Json rival, double score});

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

/// We in the middle of the ground line, and round us whoever competes: the nearer a ball, the more both have
/// in common. A finger on a ball chooses it.
class NearUs extends StatelessWidget {
  const NearUs(
    this.all, {
    super.key,
    required this.us,
    required this.chosen,
    required this.onChoose,
    required this.nameOf,
    this.high = 148,
  });

  final List<Near> all;
  final String us;
  final int chosen;
  final ValueChanged<int> onChoose;
  final String Function(Near one) nameOf;
  final double high;

  static const _ball = 15.0;
  static const _own = 24.0;

  /// Where a ball lies. A hundred of a hundred touches us, nought lies on the outer line.
  static Offset at(int index, int count, double score, Size size) {
    final middle = Offset(size.width / 2, size.height - _own);
    final turn = math.pi * (0.88 - 0.76 * (count == 1 ? 0.5 : index / (count - 1)));
    // On the outer line, whose half is as high as the drawing and wider than that.
    final (wide, tall) = (size.width / 2 - _ball, size.height - _own - _ball);
    final (across, up) = (tall * math.cos(turn), wide * math.sin(turn));
    final far = wide * tall / math.sqrt(across * across + up * up);
    final way = _own + _ball + 4 + (far - _own - _ball - 4) * (1 - score.clamp(0, 100) / 100);

    return middle + Offset(math.cos(turn) * way, -math.sin(turn) * way);
  }

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final size = Size(room.maxWidth, high);

      return GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (press) {
          var (best, least) = (chosen, double.infinity);
          for (final (index, one) in all.indexed) {
            final far = (at(index, all.length, one.score, size) - press.localPosition).distance;
            if (far < least) (best, least) = (index, far);
          }
          if (least < 44) onChoose(best);
        },
        child: CustomPaint(size: size, painter: _Near(this, context)),
      );
    },
  );
}

class _Near extends Painted {
  _Near(this.of, super.context);

  final NearUs of;

  @override
  List<Object?> get drawn => [of.chosen, of.us, for (final one in of.all) one.score];

  @override
  List<(Rect, String)> heard(Size size) => [
    for (final (index, one) in of.all.indexed)
      (
        Rect.fromCircle(
          center: NearUs.at(index, of.all.length, one.score, size),
          radius: NearUs._ball + 6,
        ),
        of.nameOf(one),
      ),
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final middle = Offset(size.width / 2, size.height - NearUs._own);
    canvas
      ..save()
      ..clipRect(Offset.zero & size);
    for (final (index, part) in const [1.0, 0.72, 0.44].indexed) {
      canvas.drawArc(
        Rect.fromCenter(
          center: middle,
          width: size.width * part,
          height: (size.height - NearUs._own) * 2 * part,
        ),
        math.pi,
        math.pi,
        false,
        Paint()
          ..style = index == 0 ? PaintingStyle.fill : PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = index == 0 ? hues.track : shades.text3.withValues(alpha: 0.35),
      );
    }
    for (final (index, one) in of.all.indexed) {
      final (at, isChosen) = (NearUs.at(index, of.all.length, one.score, size), index == of.chosen);
      final hue = hues.sky;
      canvas.drawLine(
        middle,
        at,
        Paint()
          ..strokeWidth = isChosen ? 3 : 1.5
          ..color = hue.hue.withValues(alpha: isChosen ? 1 : 0.4),
      );
      canvas.drawCircle(at, NearUs._ball + 3, Paint()..color = shades.tile);
      canvas.drawCircle(
        at,
        NearUs._ball,
        Paint()..color = isChosen ? hue.hue : hue.behind(shades.tile, 0.45).hue,
      );
      words(
        canvas,
        '${one.place}',
        at - Offset(0, line / 2),
        color: isChosen ? hue.on : shades.text,
        isStrong: true,
      );
    }
    canvas
      ..drawCircle(middle, NearUs._own, Paint()..color = shades.text)
      ..restore();
    words(canvas, of.us, middle - Offset(0, line / 2), color: shades.tile, isStrong: true);
  }
}

/// One price of theirs as far from ours as it lies: ours is the line in the middle, what is cheaper lies
/// before it in the way the page is read and what is dearer behind.
class FromOurs extends StatelessWidget {
  const FromOurs(this.percent, {super.key, required this.widest, this.isUnsure = false});

  final double percent;

  /// The farthest of all that are drawn on this scale.
  final double widest;

  /// Nobody has checked that the two are the same: the mark is an outline.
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
                  color: isUnsure ? hue.hue.withValues(alpha: 0.28) : hue.hue,
                  border: isUnsure ? Border.all(color: hue.hue, width: 1.5) : null,
                  borderRadius: BorderRadiusDirectional.horizontal(
                    start: isBefore ? const Radius.circular(7) : Radius.zero,
                    end: isBefore ? Radius.zero : const Radius.circular(7),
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
