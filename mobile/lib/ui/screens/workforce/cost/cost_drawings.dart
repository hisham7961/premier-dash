/// How the costs of an office are drawn: an amount on a band of its parts, a limit as a bar with today on it, and the
/// one limit nearest its end as a block of its own. What is estimated is hatched, what is held is an outline.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/moments.dart';
import 'cost_words.dart';

/// The parts an amount consists of. They are never told as one.
const costParts = ['charged', 'estimated', 'held'];

/// The hues of a limit by the word of the server: near its end, used up, and otherwise money there is.
HueStep hueOfLimit(Spectrum hues, Object? state) => switch (state) {
  'near' => hues.amber,
  'used_up' => hues.coral,
  _ => hues.azure,
};

/// How much of its month is over, in hundred parts, where the limit opens again with the next one.
double? monthGone(Object? again, [DateTime? now]) {
  final end = DateTime.tryParse('${again ?? ''}');
  final parts = RegExp(r'^(\d{4})-(\d{2})').firstMatch('${again ?? ''}');
  if (end == null || parts == null) return null;
  final days = DateTime.utc(int.parse(parts[1]!), int.parse(parts[2]!), 0).day;
  final share =
      100 -
      end.toUtc().difference((now ?? DateTime.now()).toUtc()).inMinutes / (days * 24 * 60) * 100;

  return share > 0 && share <= 100 ? share : null;
}

/// A limit that is counted against a month and so has a bar with today on it.
bool isOfTheMonth(Json one) =>
    one['window'] == 'month' && one['begins_again'] != null && sizeOf(one['limit']) > 0;

/// An amount on one band of its parts, as long as it is of [most]: full what was charged, hatched what is estimated, an
/// outline what is held. The words beside it say all of it, so whoever hears the page passes it over.
class PartsBar extends StatelessWidget {
  const PartsBar(this.spent, {super.key, required this.most, this.high = 10});

  final Json spent;
  final double most;
  final double high;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: high,
      child: CustomPaint(
        size: Size.infinite,
        painter: _Parts(
          [for (final part in costParts) sizeOf(spent[part])],
          most: most,
          ink: context.hues.coral.hue,
          isReversed: Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    ),
  );
}

class _Parts extends CustomPainter {
  _Parts(this.sizes, {required this.most, required this.ink, required this.isReversed});

  final List<double> sizes;
  final double most;
  final Color ink;
  final bool isReversed;

  @override
  void paint(Canvas canvas, Size size) {
    if (most <= 0) return;
    // The bar grows from where the line begins.
    if (isReversed) {
      canvas
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    var at = 0.0;
    for (final (index, one) in sizes.indexed) {
      if (one <= 0) continue;
      final width = math.max(6.0, one / most * (size.width - 6));
      paintPart(
        canvas,
        RRect.fromRectAndRadius(
          Rect.fromLTWH(at, 0, width, size.height),
          Radius.circular(size.height > 20 ? Corner.small : size.height / 3),
        ),
        index,
        ink,
      );
      at += width + 3;
    }
  }

  @override
  bool shouldRepaint(_Parts old) => old.sizes != sizes || old.most != most || old.ink != ink;
}

/// One part of an amount as it stands in the bar and in what explains it.
void paintPart(Canvas canvas, RRect box, int part, Color ink) {
  if (part == 0) {
    canvas.drawRRect(box, Paint()..color = ink);

    return;
  }
  if (part == 1) hatch(canvas, box, color: ink);
  canvas.drawRRect(
    box.deflate(0.7),
    Paint()
      ..color = ink
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4,
  );
}

class _Key extends CustomPainter {
  const _Key(this.part, this.ink);

  final int part;
  final Color ink;

  @override
  void paint(Canvas canvas, Size size) => paintPart(
    canvas,
    RRect.fromRectAndRadius(Offset.zero & size, const Radius.circular(Corner.mark / 2)),
    part,
    ink,
  );

  @override
  bool shouldRepaint(_Key old) => old.ink != ink || old.part != part;
}

/// The kinds of a [PartsBar] beside each other, each with its mark, its name and, where [spent] is one amount, how
/// much it is. A kind of which there is nothing is left out.
class PartsKey extends StatelessWidget {
  const PartsKey(this.spent, {super.key, this.digits, this.currency = 'USD'});

  final Json spent;

  /// In how many digits the amounts are written. Without it only the names stand.
  final int? digits;
  final String currency;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.five,
    runSpacing: Space.two,
    children: [
      for (final (index, part) in costParts.indexed)
        if (sizeOf(spent[part]) > 0)
          MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    CustomPaint(
                      size: const Size(18, 11),
                      painter: _Key(index, context.hues.coral.hue),
                    ),
                    Flexible(
                      child: Text(
                        costSay(Strings.of(context), 'parts.$part'),
                        style: context.type.bodySmall,
                      ),
                    ),
                  ],
                ),
                if (digits case final places?)
                  MoneyText(
                    spent[part],
                    currency: currency,
                    decimals: places,
                    style: context.type.titleMedium,
                  ),
              ],
            ),
          ),
    ],
  );
}

/// What is used of a limit, and where the month stands: a bar past the line is used faster than the month goes. On a
/// block of colour it takes the ink of the block.
class LimitBar extends StatelessWidget {
  const LimitBar({
    super.key,
    required this.used,
    required this.limit,
    this.estimated,
    this.state,
    this.today,
    this.isNamed = false,
    this.isOnBlock = false,
    this.high = 20,
  });

  final double used;
  final double limit;

  /// How much of [used] nobody has confirmed yet.
  final double? estimated;
  final Object? state;

  /// How much of the month is over, in hundred parts.
  final double? today;

  /// The line of today carries its word: once over several bars.
  final bool isNamed;
  final bool isOnBlock;
  final double high;

  static const double _tag = 24;

  @override
  Widget build(BuildContext context) {
    final hue = isOnBlock ? context.shades.text : hueOfLimit(context.hues, state).hue;
    final full = limit <= 0 ? 0.0 : (used / limit).clamp(0.0, 1.0);
    final open = used <= 0 ? 0.0 : full * ((estimated ?? 0) / used).clamp(0.0, 1.0);
    final corner = BorderRadius.circular(high / 3);
    // The word stands clear of whatever is over the bar, and no letter is cut where it is larger.
    final over = isNamed && today != null
        ? _tag * math.max(1.0, MediaQuery.textScalerOf(context).scale(1))
        : 3.0;

    return ExcludeSemantics(
      child: SizedBox(
        height: high + over + 3,
        child: LayoutBuilder(
          builder: (context, box) {
            final wide = box.maxWidth;
            final (sure, unsure) = (wide * (full - open), wide * open);
            final line = wide * (today ?? 0) / 100;

            return Stack(
              clipBehavior: Clip.none,
              children: [
                PositionedDirectional(
                  start: 0,
                  end: 0,
                  top: over,
                  height: high,
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      color: isOnBlock
                          ? context.shades.text.withValues(alpha: 0.16)
                          : context.hues.track,
                      borderRadius: corner,
                    ),
                  ),
                ),
                if (sure > 0)
                  PositionedDirectional(
                    start: 0,
                    top: over,
                    height: high,
                    width: math.max(6, sure),
                    child: DecoratedBox(
                      decoration: BoxDecoration(color: hue, borderRadius: corner),
                    ),
                  ),
                if (unsure > 0)
                  PositionedDirectional(
                    start: sure,
                    top: over,
                    height: high,
                    width: math.max(6, unsure),
                    child: Hatched(radius: corner, color: hue),
                  ),
                if (today != null) ...[
                  PositionedDirectional(
                    start: line.clamp(0, wide - 2),
                    top: over - 3,
                    height: high + 6,
                    width: 2,
                    child: ColoredBox(color: context.shades.text),
                  ),
                  if (isNamed)
                    PositionedDirectional(
                      top: 0,
                      start: line < wide / 2 ? line : null,
                      end: line < wide / 2 ? null : math.max(0, wide - line - 2),
                      child: DecoratedBox(
                        decoration: BoxDecoration(
                          color: context.shades.text,
                          borderRadius: BorderRadius.circular(Corner.mark),
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: Space.two),
                          child: Text(
                            costSay(Strings.of(context), 'limits.today'),
                            style: context.type.labelSmall?.copyWith(color: context.shades.page),
                          ),
                        ),
                      ),
                    ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}

/// What the hatched end of a bar says, once under all of them.
class EstimatedKey extends StatelessWidget {
  const EstimatedKey({super.key});

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.two,
    children: [
      ExcludeSemantics(
        child: SizedBox(
          width: 22,
          height: 11,
          child: Hatched(
            radius: BorderRadius.circular(Corner.mark / 2),
            color: context.hues.azure.hue,
          ),
        ),
      ),
      Expanded(
        child: Text(
          costSay(Strings.of(context), 'limits.hatched'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
      ),
    ],
  );
}

/// How much of a limit something would take that nobody has allowed yet: hatched, for it did not happen, on the whole
/// of the limit. The words under it say both.
class PlannedBar extends StatelessWidget {
  const PlannedBar(this.amount, {super.key, required this.of, this.high = 28});

  final double amount;
  final double of;
  final double high;

  @override
  Widget build(BuildContext context) {
    final corner = BorderRadius.circular(high / 3);
    final ink = context.shades.text;

    return ExcludeSemantics(
      child: DecoratedBox(
        decoration: BoxDecoration(color: ink.withValues(alpha: 0.12), borderRadius: corner),
        child: SizedBox(
          height: high,
          child: FractionallySizedBox(
            alignment: AlignmentDirectional.centerStart,
            widthFactor: of <= 0 ? 0 : (amount / of).clamp(0.02, 1.0),
            child: DecoratedBox(
              decoration: BoxDecoration(
                borderRadius: corner,
                border: Border.all(color: ink, width: 1.4),
              ),
              child: Hatched(radius: corner, color: ink),
            ),
          ),
        ),
      ),
    );
  }
}

/// The limit that is nearest its end, on a block in the hue of its state: how much of it is used, on its bar with
/// today, and what is left of it. It leads to the budgets.
class NearestLimit extends StatelessWidget {
  const NearestLimit(this.limit, {super.key, this.grip, this.onOpen});

  final Json limit;
  final Cuts? grip;
  final VoidCallback? onOpen;

  /// The one of these with the largest share used, out of those a month is counted for.
  static Json? of(List<Json> limits) {
    Json? nearest;
    for (final one in limits) {
      if (!isOfTheMonth(one) || one['share'] == null) continue;
      if (nearest == null || sizeOf(one['share']) > sizeOf(nearest['share'])) nearest = one;
    }

    return nearest;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => costSay(strings, 'limits.$key', args);

    return Tile(
      block: (hues) => hueOfLimit(hues, limit['state']),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(grip, child: Headline(t('nearest'))),
            NameText(
              isolated(inLanguage(strings, limit['name'], limit['name_ar']) ?? ''),
              style: context.type.titleMedium,
            ),
            Text(
              limit['state'] == 'used_up'
                  ? t('overWord')
                  // The amount and its currency stay on one line, in large letters too.
                  : t('leftWord', {
                      'amount': limitSaid(context, limit, limit['left']).replaceAll(' ', '\u00a0'),
                    }),
              style: FigureSize.high.words(context),
            ),
            LimitBar(
              used: sizeOf(limit['taken']),
              limit: sizeOf(limit['limit']),
              estimated: sizeOf(limit['estimated']),
              today: monthGone(limit['begins_again']),
              isNamed: true,
              isOnBlock: true,
              high: 28,
            ),
            Text(
              [
                '${limitSaid(context, limit, limit['taken'], isBare: true)} '
                    '${t('ofAll', {'limit': limitSaid(context, limit, limit['limit'])})}',
                if (sizeOf(limit['estimated']) > 0) amidLine(t('hatched')),
              ].join(strings.isArabic ? '، ' : ', '),
              style: context.type.bodySmall,
            ),
            if (limit['state'] == 'near') Text(t('near'), style: context.type.bodySmall),
            Text(
              t('opensAgain', {'day': dayOf(context, limit['begins_again'])}),
              style: context.type.bodySmall,
            ),
            if (onOpen case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(t('change'), onPressed: open),
              ),
          ],
        ),
      ),
    );
  }
}
