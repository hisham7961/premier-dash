/// What moves the profit of the books to the profit that is taxed: the books as a post, what is put back on one side of it
/// and what is left out on the other, all on one scale.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../kit/kit.dart';
import '../../widgets/primitives.dart';

/// One thing on a side: hatched where it is not settled, and without a size of its own where nobody put an amount to it.
///
/// [without] stands in the place of an amount that is not there.
typedef Moved = ({String name, Object? amount, String? currency, bool isOpen, String without});

typedef OneWay = ({String title, String about, String none, List<Moved> moved, Widget? act});

class EitherWay extends StatelessWidget {
  const EitherWay({super.key, required this.back, required this.out});

  /// Grows out of the books with the reading.
  final OneWay back;

  /// Goes out of them against it.
  final OneWay out;

  /// More than these a side are drawn only as the rows under the piece have them.
  static const _drawn = 5;

  /// A bar whose size nobody knows.
  static const _unknown = .34;

  static double? _sized(Moved one) => double.tryParse('${one.amount ?? ''}')?.abs();

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final most = [
        for (final one in [...back.moved, ...out.moved]) _sized(one) ?? 0.0,
      ].fold(0.0, math.max);
      final isStacked = room.maxWidth / MediaQuery.textScalerOf(context).scale(1) < 270;
      final post = ColoredBox(color: context.shades.text, child: const SizedBox(width: 3));

      Widget side(OneWay way, {required bool isBack}) => Padding(
        padding: EdgeInsetsDirectional.only(
          start: isBack ? Space.three : 0,
          end: isBack ? 0 : Space.three,
        ),
        child: _Side(way, most: most, isBack: isBack),
      );

      if (isStacked) {
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.five,
          children: [
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  post,
                  Expanded(child: side(back, isBack: true)),
                ],
              ),
            ),
            IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(child: side(out, isBack: false)),
                  post,
                ],
              ),
            ),
          ],
        );
      }

      return IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(child: side(out, isBack: false)),
            post,
            Expanded(child: side(back, isBack: true)),
          ],
        ),
      );
    },
  );
}

class _Side extends StatelessWidget {
  const _Side(this.way, {required this.most, required this.isBack});

  final OneWay way;
  final double most;
  final bool isBack;

  @override
  Widget build(BuildContext context) {
    final edge = isBack ? TextAlign.start : TextAlign.end;
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: isBack ? CrossAxisAlignment.start : CrossAxisAlignment.end,
      children: [
        Semantics(
          header: true,
          child: Text(way.title, style: context.type.titleSmall, textAlign: edge),
        ),
        const SizedBox(height: Space.one),
        Text(way.about, style: small, textAlign: edge),
        if (way.moved.isEmpty) ...[
          const SizedBox(height: Space.two),
          Text(way.none, style: small, textAlign: edge),
        ],
        for (final one in way.moved.take(EitherWay._drawn)) ...[
          const SizedBox(height: Space.three),
          MergeSemantics(
            child: Column(
              crossAxisAlignment: isBack ? CrossAxisAlignment.start : CrossAxisAlignment.end,
              children: [
                _Bar(one, most: most, isBack: isBack),
                const SizedBox(height: Space.one),
                Text(isolated(one.name), style: small, textAlign: edge),
                if (one.amount == null)
                  Text(one.without, style: context.type.titleSmall)
                else
                  FittedBox(
                    fit: BoxFit.scaleDown,
                    child: MoneyText(
                      one.amount,
                      currency: one.currency,
                      style: context.type.titleSmall,
                    ),
                  ),
              ],
            ),
          ),
        ],
        if (way.act case final act?) ...[const Spacer(), const SizedBox(height: Space.four), act],
      ],
    );
  }
}

class _Bar extends StatelessWidget {
  const _Bar(this.one, {required this.most, required this.isBack});

  final Moved one;
  final double most;
  final bool isBack;

  @override
  Widget build(BuildContext context) {
    final sized = EitherWay._sized(one);
    final violet = context.hues.violet;
    const flat = Radius.circular(Corner.mark);
    const round = Radius.circular(Corner.small);
    final shape = BorderRadiusDirectional.horizontal(
      start: isBack ? flat : round,
      end: isBack ? round : flat,
    );

    return FractionallySizedBox(
      widthFactor: sized == null || most == 0 ? EitherWay._unknown : (sized / most).clamp(.04, 1.0),
      child: SizedBox(
        height: 32,
        child: one.isOpen
            ? Hatched(color: violet.lit, radius: shape.resolve(Directionality.of(context)))
            : DecoratedBox(
                decoration: BoxDecoration(gradient: violet.run(), borderRadius: shape),
              ),
      ),
    );
  }
}
