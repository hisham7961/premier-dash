/// How something is done, as a road walked from its first step to its last. Where a source tells of cases the road is as
/// full as they followed it, and around a step that was left out runs a way in coral, as broad as its share of the cases.
/// Told of by nobody it is hatched, and an outline where the version does not hold. A step that may be left out has an
/// open number.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../links/match_parts.dart' show saidBy;
import '../stretches.dart' show StretchLook;
import 'keep_parts.dart';

/// What the source tells of one step: how often it was left out or came in another order.
List<Json> toldOf(Json step, Json followed) =>
    followed['is_known'] != true || step['activity'] == null
    ? const []
    : [
        for (final one in rowsOf(followed['steps']))
          if (one['activity'] == step['activity']) one,
      ];

class RoadOfSteps extends StatefulWidget {
  const RoadOfSteps(
    this.steps, {
    super.key,
    this.followed = const {},
    this.holds = false,
    this.isSmall = false,
  });

  final List<Json> steps;

  /// How the cases went, where these are the steps they were held against.
  final Json followed;
  final bool holds;

  /// Under a row, where the page has its one large road already.
  final bool isSmall;

  @override
  State<RoadOfSteps> createState() => _RoadOfStepsState();
}

class _RoadOfStepsState extends State<RoadOfSteps> {
  /// Of a long road the first part stands open, unless the cases left it further on.
  static const (int, int) _long = (7, 5);
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final RoadOfSteps(:steps, :followed, :holds, :isSmall) = widget;
    final cases = idOf(followed['cases'] ?? 0);
    final isTold = holds && followed['is_known'] == true;
    final silent = {for (final one in followed['not_measured'] as List? ?? const []) '$one'};
    double around(Json step) {
      final left = toldOf(step, followed).where((one) => one['how'] == 'skipped').firstOrNull;

      return !isTold || left == null || cases == 0 ? 0 : (idOf(left['count']) / cases).clamp(0, 1);
    }

    final isLong =
        steps.length > _long.$1 &&
        !steps.skip(_long.$2).any((step) => toldOf(step, followed).isNotEmpty);
    final shown = isLong && !_isWhole ? [...steps.take(_long.$2)] : steps;
    final goesAround = steps.any((step) => around(step) > 0);
    final scale = MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(1);
    final broad = (isSmall ? 22.0 : 28.0) * scale;
    final lane = goesAround ? broad * 2.1 : broad;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, step) in shown.indexed)
          MergeSemantics(
            child: Stack(
              children: [
                PositionedDirectional(
                  start: 0,
                  top: 0,
                  bottom: 0,
                  width: lane,
                  child: ExcludeSemantics(
                    child: CustomPaint(
                      painter: _Stage(
                        context,
                        number: '${at + 1}',
                        broad: broad,
                        around: around(step),
                        look: !holds
                            ? StretchLook.outline
                            : isTold && !silent.contains('${step['text']}')
                            ? StretchLook.whole
                            : StretchLook.hatched,
                        isMust: step['is_must'] != false,
                        isFirst: at == 0,
                        isLast: at == shown.length - 1,
                        isTurned: Directionality.of(context) == TextDirection.rtl,
                      ),
                    ),
                  ),
                ),
                Container(
                  constraints: BoxConstraints(minHeight: (isSmall ? 44 : 64) * scale),
                  padding: EdgeInsetsDirectional.only(
                    start: lane + Space.four,
                    top: isSmall ? Space.two : Space.three,
                    bottom: isSmall ? Space.two : Space.three,
                  ),
                  alignment: AlignmentDirectional.centerStart,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      ProseText(
                        '${step['text']}',
                        style: isSmall ? context.type.bodyLarge : context.type.titleMedium,
                      ),
                      if (step['is_must'] == false)
                        Text(keepSay(strings, 'maySkip'), style: context.type.bodyMedium),
                      if (isTold) ...[
                        for (final one in toldOf(step, followed))
                          Text(
                            '${saidBy(strings, one['title'])}: ${isolated('${one['count']}')}',
                            style: context.type.labelLarge!.copyWith(
                              color:
                                  (one['how'] == 'skipped'
                                          ? context.hues.coral
                                          : context.hues.amber)
                                      .ink,
                            ),
                          ),
                        if (silent.contains('${step['text']}'))
                          Text(keepSay(strings, 'nobodyTells'), style: context.type.bodyMedium),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
        if (isLong)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.folds(
              strings('legal.inbox.showAll'),
              isOpen: _isWhole,
              onPressed: () => setState(() => _isWhole = !_isWhole),
            ),
          ),
      ],
    );
  }
}

/// The road along one step, with its number on it, and the way around it.
class _Stage extends Painted {
  _Stage(
    super.context, {
    required this.number,
    required this.broad,
    required this.around,
    required this.look,
    required this.isMust,
    required this.isFirst,
    required this.isLast,
    required this.isTurned,
  });

  final String number;
  final double broad;
  final double around;
  final StretchLook look;
  final bool isMust;
  final bool isFirst;
  final bool isLast;
  final bool isTurned;

  @override
  List<Object?> get drawn => [number, broad, around, look, isMust, isFirst, isLast, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    final tall = size.height;
    if (isTurned) {
      canvas
        ..save()
        ..translate(size.width, 0)
        ..scale(-1, 1);
    }
    final from = size.width - broad;
    final aside = around == 0 ? 0.0 : (around * broad).clamp(3.0, broad);
    final teal = hues.teal;
    const round = Radius.circular(Corner.small);
    if (aside < broad) {
      final way = RRect.fromLTRBAndCorners(
        from + aside,
        0,
        size.width,
        tall,
        topLeft: isFirst ? round : Radius.zero,
        topRight: isFirst ? round : Radius.zero,
        bottomLeft: isLast ? round : Radius.zero,
        bottomRight: isLast ? round : Radius.zero,
      );
      switch (look) {
        case StretchLook.whole:
          canvas.drawRRect(way, Paint()..color = teal.hue);
        case StretchLook.hatched:
          canvas.drawRRect(way, Paint()..color = teal.hue.withValues(alpha: 0.22));
          hatch(canvas, way, color: teal.hue);
        case StretchLook.outline:
          canvas.drawRRect(
            way.deflate(0.75),
            Paint()
              ..color = teal.hue
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5,
          );
      }
    }
    if (aside > 0) {
      final (inner, outer) = (from + aside / 2, aside / 2 + 1);
      canvas.drawPath(
        Path()
          ..moveTo(inner, 0)
          ..cubicTo(inner, tall * 0.18, outer, tall * 0.12, outer, tall * 0.34)
          ..lineTo(outer, tall * 0.66)
          ..cubicTo(outer, tall * 0.88, inner, tall * 0.82, inner, tall),
        Paint()
          ..color = hues.coral.hue
          ..style = PaintingStyle.stroke
          ..strokeWidth = aside,
      );
    }
    final at = Offset(from + aside + (broad - aside) / 2, tall / 2);
    if (isTurned) canvas.restore();
    final middle = isTurned ? Offset(size.width - at.dx, at.dy) : at;
    final isOpen = !isMust || look == StretchLook.outline;
    final reach = broad * 0.44;
    canvas
      ..drawCircle(middle, reach + 2.5, Paint()..color = shades.tile)
      ..drawCircle(middle, reach, Paint()..color = isOpen ? shades.tile : teal.hue);
    if (isOpen) {
      canvas.drawCircle(
        middle,
        reach - 0.75,
        Paint()
          ..color = teal.hue
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5,
      );
    }
    words(
      canvas,
      number,
      middle.translate(0, -line / 2),
      color: isOpen ? shades.text : teal.on,
      isStrong: true,
    );
  }
}
