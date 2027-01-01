/// People and what each of them may do: the signatures something takes, and who holds which part.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../kit.dart';

/// One disc for everybody who may sign, and an empty ring for every signature there is nobody for. A short line under the first
/// [enough] says how many it takes.
class Signers extends StatelessWidget {
  const Signers(this.count, {super.key, required this.enough, this.most = 14});

  final int count;
  final int enough;

  /// How many are drawn at most; the figure beside them says the whole number.
  final int most;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      painter: _Signers(context, count, enough, most),
      size: const Size(double.infinity, 18),
    ),
  );
}

class _Signers extends Painted {
  _Signers(super.context, this.count, this.enough, this.most)
    : isTurned = Directionality.of(context) == TextDirection.rtl;

  final int count;
  final int enough;
  final int most;
  final bool isTurned;

  @override
  List<Object?> get drawn => [count, enough, most, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    const wide = 12.0;
    const step = 17.0;
    final places = math.min(math.max(count, enough), most);
    double at(double along) => isTurned ? size.width - along : along;
    for (var index = 0; index < places; index++) {
      final middle = Offset(at(index * step + wide / 2), wide / 2);
      if (index < count) {
        canvas.drawCircle(middle, wide / 2, Paint()..color = own.hue);
      } else {
        canvas.drawCircle(
          middle,
          wide / 2 - 1,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2
            ..color = hues.coral.hue,
        );
      }
    }
    final end = (enough - 1) * step + wide;
    canvas.drawLine(
      Offset(at(1), size.height - 1),
      Offset(at(end - 1), size.height - 1),
      Paint()
        ..strokeWidth = 2
        ..strokeCap = StrokeCap.round
        ..color = count < enough ? hues.coral.hue : shades.text.withValues(alpha: 0.35),
    );
  }
}

/// Somebody and the parts they hold, by their places in the head of [PartsHeld].
class Holder {
  const Holder(this.name, this.holds, {this.about, required this.says});

  final String name;
  final Set<int> holds;

  /// What sets them apart from the others, under the name.
  final String? about;

  /// The parts in words, for whoever hears the page and where the letters leave no room for columns.
  final String says;
}

/// Who holds which part: every person once, and a disc under each part that is theirs. With large letters the parts stand as
/// words under the name.
class PartsHeld extends StatelessWidget {
  const PartsHeld(this.holders, {super.key, required this.parts, required this.nobody});

  final List<Holder> holders;
  final List<String> parts;

  /// Said where a part is held by nobody.
  final String nobody;

  static const _column = 58.0;

  @override
  Widget build(BuildContext context) {
    final type = context.type;
    final quiet = type.labelMedium?.copyWith(color: context.shades.text2);
    final isWide = MediaQuery.textScalerOf(context).scale(1) < 1.2;
    final empty = [
      for (final (index, part) in parts.indexed)
        if (!holders.any((one) => one.holds.contains(index))) part,
    ];
    Widget columns(Widget Function(int index) child) => Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var index = 0; index < parts.length; index++)
          SizedBox(
            width: _column,
            child: Center(child: child(index)),
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isWide && holders.isNotEmpty)
          ExcludeSemantics(
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              child: columns((index) => Text(parts[index], style: quiet)),
            ),
          ),
        for (final one in holders)
          Semantics(
            container: true,
            label: [one.name, one.says, ?one.about].join('. '),
            excludeSemantics: true,
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      NameText(one.name, style: type.bodyMedium),
                      for (final line in [if (!isWide) one.says, ?one.about])
                        Text(
                          line,
                          style: type.bodySmall?.copyWith(color: context.shades.text2),
                        ),
                    ],
                  ),
                ),
                if (isWide)
                  columns(
                    (index) => one.holds.contains(index)
                        ? SizedBox.square(
                            dimension: 12,
                            child: DecoratedBox(decoration: bead(context, InHue.of(context).hue)),
                          )
                        : Container(
                            width: 6,
                            height: 2,
                            decoration: bead(context, context.shades.text.withValues(alpha: 0.25)),
                          ),
                  ),
              ],
            ),
          ),
        for (final part in empty) Text('$part: $nobody', style: type.bodyMedium),
      ],
    );
  }
}
