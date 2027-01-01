/// Amounts lying down: names against each other, one against its goal, the parts of a whole, and how far
/// something may go. They grow the way the page is read.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../theme/app_theme.dart';
import '../figure.dart';
import '../light.dart';
import '../rows.dart';
import '../signs.dart';
import 'drawing.dart';

double? _at(Decimal? value) => value == null ? null : double.parse('$value');

/// How much one bar of a list holds.
class Bar {
  const Bar(
    this.name,
    this.value, {
    this.about,
    this.goal,
    this.onTap,
    this.isNotYet = false,
    this.news,
    this.lead,
    this.length,
    this.mark,
    this.moved,
  });

  /// Behind the name: the way to what it means.
  final Widget? mark;

  /// Under the bar, how it moved.
  final Widget? moved;

  /// How long the bar is, where that is a share and not the amount itself.
  final double? length;

  final String name;

  /// Null where it is not known.
  final Decimal? value;
  final String? about;

  /// Where it was to be.
  final Decimal? goal;
  final VoidCallback? onTap;
  final bool isNotYet;

  /// The colour of the bar where it says something by itself: past its day, under its goal.
  final Color? news;
  final Widget? lead;
}

/// Names against each other: each with its figure on the line over its bar, all on one scale.
class Bars extends StatelessWidget {
  const Bars(this.bars, {super.key, this.measure = const Measure(), this.most});

  final List<Bar> bars;
  final Measure measure;

  /// What a full bar is. The largest of them unless it is said.
  final double? most;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final most =
        this.most ??
        [
          0.0,
          for (final one in bars) ...[?_at(one.value)?.abs(), ?_at(one.goal)?.abs()],
        ].reduce(math.max);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in bars)
          MergeSemantics(
            child: RowTouch(
              onTap: one.onTap,
              padding: const EdgeInsets.symmetric(vertical: 7),
              child: Row(
                spacing: 10,
                children: [
                  ?one.lead,
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 6,
                      children: [
                        Wrap(
                          alignment: WrapAlignment.spaceBetween,
                          crossAxisAlignment: WrapCrossAlignment.end,
                          spacing: Space.three,
                          children: [
                            if (one.mark == null)
                              NameText(one.name, style: context.type.bodyMedium)
                            else
                              Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Flexible(
                                    child: NameText(one.name, style: context.type.bodyMedium),
                                  ),
                                  one.mark!,
                                ],
                              ),
                            if (one.value == null)
                              Text(
                                strings('metric.unavailable'),
                                style: context.type.bodySmall?.copyWith(color: shades.text3),
                              )
                            else
                              measure.digits(one.value, size: FigureSize.dense),
                          ],
                        ),
                        Bullet(
                          value: one.length ?? _at(one.value),
                          of: most,
                          goal: _at(one.goal),
                          color: one.news,
                          isNotYet: one.isNotYet,
                        ),
                        if (one.about case final about?)
                          Text(about, style: context.type.bodySmall?.copyWith(color: shades.text2)),
                        ?one.moved,
                      ],
                    ),
                  ),
                  if (one.onTap != null) Icon(Signs.onward, size: 16, color: shades.text3),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

/// One bar against its goal: how far it is, and a mark where it was to be.
class Bullet extends StatelessWidget {
  const Bullet({
    super.key,
    required this.value,
    required this.of,
    this.from = 0,
    this.goal,
    this.gapTo,
    this.color,
    this.high = 12,
    this.isNotYet = false,
    this.isChosen = false,
  });

  final double? value;

  /// Where it begins, for a step that hangs where the one before it ended.
  final double from;

  /// What the whole length is.
  final double of;
  final double? goal;

  /// How far the amount beside it goes, where that is further: what lies between the two is a
  /// thinner band in amber, for it is no amount of this bar.
  final double? gapTo;
  final Color? color;
  final double high;
  final bool isNotYet;
  final bool isChosen;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: SizedBox(
      height: high,
      width: double.infinity,
      child: CustomPaint(
        painter: _Bullet(
          context,
          value: value,
          from: from,
          of: of,
          goal: goal,
          gapTo: gapTo,
          color: color ?? (isChosen ? context.shades.accent : null),
          isNotYet: isNotYet,
          isStart: Directionality.of(context) == TextDirection.rtl,
        ),
      ),
    ),
  );
}

class _Bullet extends Painted {
  _Bullet(
    super.context, {
    required this.value,
    required this.from,
    required this.of,
    required this.goal,
    required this.gapTo,
    required this.color,
    required this.isNotYet,
    required this.isStart,
  });

  final double? value;
  final double from;
  final double of;
  final double? goal;
  final double? gapTo;
  final Color? color;
  final bool isNotYet;
  final bool isStart;

  @override
  List<Object?> get drawn => [value, from, of, goal, gapTo, color, isNotYet, isStart];

  @override
  void paint(Canvas canvas, Size size) {
    final round = Radius.circular(size.height / 2);
    canvas.drawRRect(
      RRect.fromRectAndRadius(Offset.zero & size, round),
      Paint()..color = hues.track,
    );
    if (of <= 0) return;
    Rect until(double value) {
      final wide = (value.abs() / of).clamp(0.0, 1.0) * size.width;

      return Rect.fromLTWH(isStart ? size.width - wide : 0, 0, wide, size.height);
    }

    if (value case final value? when from != 0) {
      final (a, b) = (until(math.min(from, value)), until(math.max(from, value)));
      final wide = math.max(3.0, (b.width - a.width).abs());
      final left = math.min(isStart ? b.left : a.right, size.width - wide);
      final area = RRect.fromRectAndRadius(Rect.fromLTWH(left, 0, wide, size.height), round);
      isNotYet
          ? notYet(canvas, area, color: color)
          : lying(canvas, area, color == null ? own : hueOf(color!), isStart: isStart);
    } else if (value case final value? when value != 0) {
      final box = until(value);
      final least = math.min(size.height, size.width);
      final area = RRect.fromRectAndRadius(
        box.width >= least
            ? box
            : Rect.fromLTWH(isStart ? size.width - least : 0, 0, least, size.height),
        round,
      );
      isNotYet
          ? notYet(canvas, area, color: color)
          : lying(
              canvas,
              area,
              color != null
                  ? hueOf(color!)
                  : value < 0
                  ? hues.coral
                  : own,
              isStart: isStart,
            );
    }
    if (gapTo case final end? when end > (value ?? 0)) {
      final (a, b) = (until(value ?? 0), until(end));
      final apart = a.width == 0 ? 0.0 : 3.0;
      final wide = math.max(3.0, b.width - a.width - apart);
      final left = isStart ? b.left : b.right - wide;
      final area = RRect.fromRectAndRadius(
        Rect.fromLTWH(left, size.height * 0.3, wide, size.height * 0.4),
        round,
      );
      lying(canvas, area, hues.amber, isStart: isStart);
    }
    if (goal case final goal?) {
      final box = until(goal);
      final x = (isStart ? box.left : box.right).clamp(1.5, size.width - 1.5);
      canvas
        ..drawRect(Rect.fromLTWH(x - 3, -4, 6, size.height + 8), Paint()..color = shades.tile)
        ..drawRect(Rect.fromLTWH(x - 1, -4, 2, size.height + 8), Paint()..color = shades.text);
    }
  }
}

/// The parts of one whole in one bar, and each by name and figure under it: ages of what is owed, who
/// holds what. From the first to the last a shade darker; what is past its day has the colour of news.
class Parts extends StatefulWidget {
  const Parts(this.parts, {super.key, required this.says, this.measure = const Measure()});

  /// Each by its name, its amount, and its colour where it says something by itself.
  final List<(String, Decimal?, Color?)> parts;
  final String says;
  final Measure measure;

  @override
  State<Parts> createState() => _PartsState();
}

class _PartsState extends State<Parts> {
  int? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final parts = widget.parts;
    final amounts = [for (final (_, value, _) in parts) math.max(0.0, _at(value) ?? 0)];
    final whole = amounts.fold(0.0, (sum, one) => sum + one);
    final hues = context.hues;
    final own = InHue.of(context);
    // Each part has its own hue; what is folded into the last one is quiet.
    final series = [own, ...hues.series.where((one) => one != own)];
    HueStep tone(int index) => switch (parts[index].$3) {
      final color? => hueFor(shades, hues, color, own),
      null => index < series.length ? series[index] : hues.mute,
    };
    // On a block of colour there is one ink: the first part is written whole, and each after it fainter.
    final isOnBlock = hues.block != null;
    double weight(int index) =>
        !isOnBlock || index == _chosen ? 1 : const [1.0, 0.5, 0.3, 0.2][math.min(index, 3)];

    return Semantics(
      container: true,
      label: widget.says,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          // Parts of a whole only where none of them is below nought: beside a loss the other would fill the bar.
          if (whole > 0 && parts.every((one) => (_at(one.$2) ?? 0) >= 0))
            ExcludeSemantics(
              child: SizedBox(
                height: 46,
                child: Row(
                  spacing: 3,
                  children: [
                    for (final (index, amount) in amounts.indexed)
                      if (amount > 0)
                        Expanded(
                          // A part too small to be seen keeps the width of a mark.
                          flex: math.max(12, (amount / whole * 1000).round()),
                          child: GestureDetector(
                            onTap: () => setState(() => _chosen = _chosen == index ? null : index),
                            child: Opacity(
                              opacity: weight(index),
                              child: DecoratedBox(
                                decoration: Skin.of(
                                  context,
                                  stuff: Stuff.block,
                                  hue: index == _chosen ? hues.lime : tone(index),
                                  isLifted: false,
                                  shape: const RoundedRectangleBorder(
                                    borderRadius: BorderRadius.all(Radius.circular(14)),
                                  ),
                                ),
                                child: const SizedBox.expand(),
                              ),
                            ),
                          ),
                        ),
                  ],
                ),
              ),
            ),
          Column(
            children: [
              for (final (index, (name, value, _)) in parts.indexed)
                MergeSemantics(
                  child: RowTouch(
                    padding: const EdgeInsets.symmetric(vertical: 5),
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(minHeight: 28),
                      child: Row(
                        spacing: 10,
                        children: [
                          Opacity(
                            opacity: weight(index),
                            child: Container(
                              width: 11,
                              height: 11,
                              decoration: BoxDecoration(
                                gradient: (index == _chosen ? hues.lime : tone(index)).run(),
                                borderRadius: BorderRadius.circular(3.5),
                              ),
                            ),
                          ),
                          Expanded(
                            child: Text(
                              name,
                              style: context.type.bodySmall?.copyWith(
                                color: index == _chosen ? shades.text : shades.text2,
                              ),
                            ),
                          ),
                          if (value == null)
                            Text(strings('metric.unavailable'), style: context.type.bodySmall)
                          else
                            widget.measure.digits(value, size: FigureSize.dense),
                        ],
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

/// From where to where something may lie, and where it is most likely: a hatched stretch and one mark. A stretch that was
/// found and is no guess ([isFound]) is whole.
class Reach extends StatelessWidget {
  const Reach({
    super.key,
    required this.low,
    required this.high,
    this.likely,
    this.now,
    this.measure = const Measure(),
    this.says = '',
    this.isFound = false,
    this.tellsLikely = true,
  });

  final Decimal low;
  final Decimal high;
  final Decimal? likely;

  /// Where it stands today.
  final (String, Decimal)? now;
  final Measure measure;
  final String says;
  final bool isFound;

  /// Writes the likely one over its post. Not where it stands large beside the drawing already.
  final bool tellsLikely;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: [
      if (says.isNotEmpty) says,
      Strings.of(context)('metric.rangeSpan', {
        'low': measure.write(low),
        'high': measure.write(high),
      }),
      if (likely != null) measure.write(likely),
      if (now case (final name, final value)) '$name ${measure.write(value)}',
    ].join('. '),
    child: ExcludeSemantics(
      child: Builder(
        builder: (context) {
          final painter = _Reach(this, context);

          return SizedBox(
            height: 28 + 2 * (painter.line + 6),
            width: double.infinity,
            child: CustomPaint(painter: painter),
          );
        },
      ),
    ),
  );
}

class _Reach extends Painted {
  _Reach(this.of, super.context) : isStart = Directionality.of(context) == TextDirection.rtl;

  final Reach of;
  final bool isStart;

  @override
  List<Object?> get drawn => [
    of.low,
    of.high,
    of.likely,
    of.now,
    of.isFound,
    of.tellsLikely,
    isStart,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final (low, high) = (_at(of.low)!, _at(of.high)!);
    final all = [low, high, ?_at(of.likely), ?_at(of.now?.$2)];
    final (least, most) = (all.reduce(math.min), all.reduce(math.max));
    final span = most == least ? 1.0 : most - least;
    double x(double value) {
      final at = 4 + (value - least) / span * (size.width - 8);

      return isStart ? size.width - at : at;
    }

    final top = line + 6;
    canvas.drawRect(Rect.fromLTWH(0, top + 13.5, size.width, 1), Paint()..color = shades.line);
    final (from, to) = (math.min(x(low), x(high)), math.max(x(low), x(high)));
    final stretch = RRect.fromLTRBR(
      from,
      top + 3,
      math.max(to, from + 6),
      top + 25,
      const Radius.circular(8),
    );
    if (of.isFound) {
      canvas.drawRRect(stretch, Paint()..color = own.hue);
    } else {
      notYet(canvas, stretch);
    }
    void name(double at, String words_, double y, {Color? color, bool isStrong = false}) {
      final half = widthOf(words_) / 2 + 2;
      words(
        canvas,
        words_,
        Offset(at.clamp(half, math.max(half, size.width - half)), y),
        color: color,
        isStrong: isStrong,
      );
    }

    if (_at(of.likely) case final likely?) {
      canvas.drawRRect(
        RRect.fromRectAndRadius(Rect.fromLTWH(x(likely) - 2, top, 4, 28), const Radius.circular(2)),
        Paint()..color = shades.bone,
      );
      if (of.tellsLikely) {
        name(x(likely), of.measure.brief(of.likely!), 0, color: shades.text, isStrong: true);
      }
    }
    if (of.now case (final called, final value)) {
      dashes(
        canvas,
        Offset(x(_at(value)!), top - 2),
        Offset(x(_at(value)!), top + 30),
        shades.text2,
      );
      name(
        x(_at(value)!),
        '$called ${of.measure.brief(value)}',
        // Over the line, or under it where the likely one stands there already.
        of.likely != null && (x(_at(value)!) - x(_at(of.likely)!)).abs() < 90 ? top + 34 : 0,
      );
    }
    final (first, second) = (of.measure.brief(of.low), of.measure.brief(of.high));
    if (to - from > widthOf(first) + widthOf(second) + 12) {
      name(x(low), first, top + 34);
      name(x(high), second, top + 34);
    } else {
      name((from + to) / 2, '$first – $second', top + 34);
    }
  }
}
