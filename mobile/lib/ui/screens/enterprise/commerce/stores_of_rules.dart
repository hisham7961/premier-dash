/// What a company says of its prices, store by store: its least prices as dots, and how far a price may differ along one
/// line. Every figure is one of a rule; full holds, an outline is only asked for.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json;
import '../../../widgets/figure_text.dart' show figureRun;
import '../../../kit/kit.dart';

/// The three states a reader tells apart: it waits, it holds, it is over.
String standingOf(Json one) => switch ('${mapOf(one['state'])['value']}') {
  final its && ('proposed' || 'holds') => its,
  _ => 'over',
};

typedef Lane = ({String store, String? name, int floors, int asked, List<(double, bool)> differs});

/// Those that hold or wait, by the store they are about. What is said of every store stands first.
List<Lane> lanesOf(List<Json> rules) {
  final lanes = <String, List<Json>>{};
  for (final one in rules) {
    if (standingOf(one) == 'over') continue;
    lanes.putIfAbsent(storeOf(one), () => []).add(one);
  }
  int count(List<Json> its, String standing) =>
      its.where((one) => one['percent'] == null && standingOf(one) == standing).length;

  return [
    for (final MapEntry(:key, value: its) in lanes.entries)
      (
        store: key,
        name: mapOf(its.first['store'])['name'] as String?,
        floors: count(its, 'holds'),
        asked: count(its, 'proposed'),
        differs: [
          for (final one in its)
            if (double.tryParse('${one['percent']}') case final percent?)
              (percent, standingOf(one) == 'proposed'),
        ]..sort((a, b) => a.$1.compareTo(b.$1)),
      ),
  ]..sort((a, b) => (a.store.isEmpty ? 0 : 1).compareTo(b.store.isEmpty ? 0 : 1));
}

/// The store a rule is about, by its number. Nothing where it is about every one.
String storeOf(Json rule) => rule['store'] == null ? '' : '${mapOf(rule['store'])['id']}';

String percentIn(num percent) => figureRun(
  percent == percent.roundToDouble() ? '${percent.round()}' : '$percent',
  percent: true,
);

class StoresOfRules extends StatelessWidget {
  const StoresOfRules(this.rules, {super.key, required this.chosen, required this.onChoose});

  final List<Json> rules;
  final String? chosen;
  final ValueChanged<String> onChoose;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.commerce.$key', args);
    final lanes = lanesOf(rules);
    final most = [
      for (final lane in lanes)
        for (final (percent, _) in lane.differs) percent,
    ].fold(0.0, math.max);
    // The next round five over the largest.
    final reach = math.max(5, (most / 5).ceil() * 5);
    final small = context.type.bodySmall;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ExcludeSemantics(
          child: Row(
            spacing: Space.three,
            children: [
              if (most > 0)
                Expanded(child: Text(t('mayDifferBy'), style: small))
              else
                const Spacer(),
              if (lanes.any((one) => one.floors + one.asked > 0))
                Text(t('leastPrices'), style: small),
            ],
          ),
        ),
        for (final lane in lanes)
          Semantics(
            button: true,
            selected: chosen == lane.store,
            excludeSemantics: true,
            label: [
              lane.name ?? t('everyStore'),
              if (lane.floors + lane.asked case final n when n > 0)
                strings.plural('enterprise.commerce.leasts', n),
              if (lane.differs.isNotEmpty)
                t('mayDiffer', {
                  'percent': [for (final (percent, _) in lane.differs) percentIn(percent)]
                      .join(strings.isArabic ? '، ' : ', '),
                }),
            ].join('. '),
            onTap: () => onChoose(lane.store),
            child: InkWell(
              key: ValueKey('store:${lane.store}'),
              borderRadius: BorderRadius.circular(Corner.small),
              onTap: () => onChoose(lane.store),
              child: AnimatedOpacity(
                duration: Time.quick,
                opacity: chosen == null || chosen == lane.store ? 1 : 0.45,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 48),
                  child: _lane(context, lane, reach.toDouble(), t('everyStore')),
                ),
              ),
            ),
          ),
      ],
    );
  }

  static Widget _lane(BuildContext context, Lane lane, double reach, String everyStore) {
    final teal = context.hues.teal.hue;
    final all = lane.floors + lane.asked;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Row(
          spacing: Space.two,
          children: [
            Expanded(child: NameText(lane.name ?? everyStore, style: context.type.labelLarge)),
            // So many can be told apart; of more the figure alone says it.
            if (all > 8)
              Text('$all', style: context.type.labelLarge)
            else
              for (var at = 0; at < all; at++)
                Container(
                  width: 12,
                  height: 12,
                  decoration: at < lane.floors
                      ? bead(context, teal)
                      : bead(context, null, edge: teal, width: 2),
                ),
          ],
        ),
        if (lane.differs.isNotEmpty)
          CustomPaint(
            painter: _Reach(
              context,
              lane.differs,
              reach,
              isTurned: Directionality.of(context) == TextDirection.rtl,
            ),
            size: Size(
              double.infinity,
              MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.4).scale(TypeStep.zero) *
                      1.2 +
                  24,
            ),
          ),
      ],
    );
  }
}

/// The line of what may differ, from nought to [reach], with a mark for each rule and its share over it.
class _Reach extends Painted {
  _Reach(super.context, this.differs, this.reach, {required this.isTurned});

  final List<(double, bool)> differs;
  final double reach;
  final bool isTurned;

  @override
  List<Object?> get drawn => [...differs, reach, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    const bead = 7.0;
    final violet = hues.violet.hue;
    final y = size.height - bead - 3;
    double at(double percent) {
      final share = percent / reach * (size.width - 2 * bead) + bead;

      return isTurned ? size.width - share : share;
    }

    void stroke(double to, Paint paint) =>
        canvas.drawLine(Offset(at(0), y), Offset(at(to), y), paint);
    stroke(
      reach,
      Paint()
        ..color = shades.edge
        ..strokeWidth = 2,
    );
    for (final isAsked in [true, false]) {
      final far = [
        for (final (percent, asked) in differs)
          if (asked == isAsked) percent,
      ].fold(0.0, math.max);
      if (far == 0) continue;
      stroke(
        far,
        Paint()
          ..color = isAsked ? violet.withValues(alpha: 0.4) : violet
          ..strokeWidth = 4
          ..strokeCap = StrokeCap.round,
      );
    }
    var said = double.infinity;
    for (final (percent, isAsked) in differs.reversed) {
      final x = at(percent);
      canvas
        ..drawCircle(Offset(x, y), bead, Paint()..color = isAsked ? shades.tile : violet)
        ..drawCircle(
          Offset(x, y),
          bead,
          Paint()
            ..color = violet
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2.5,
        );
      // Two shares next to each other are read in the rows.
      if ((said - x).abs() < 40) continue;
      said = x;
      words(
        canvas,
        percentIn(percent),
        Offset(x.clamp(16, size.width - 16), y - bead - line - 3),
        color: shades.text,
        isStrong: true,
      );
    }
  }
}
