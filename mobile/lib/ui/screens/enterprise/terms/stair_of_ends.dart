/// What still holds as a stair over its days: a strip for each promise from today to its last day, those that end on one
/// day standing together with that day behind them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../legal/company_words.dart' show dayIn;
import 'term_words.dart';

/// The promises that hold, by the day they end on: the first to go first, those without a last day at the end.
List<(String?, List<Json>)> byLastDay(Iterable<Json> holding) {
  final days = <String?, List<Json>>{};
  for (final one in holding) {
    (days[one['last_day'] as String?] ??= []).add(one);
  }

  return [for (final MapEntry(:key, :value) in days.entries) (key, value)]
    ..sort((a, b) => (a.$1 ?? '9999').compareTo(b.$1 ?? '9999'));
}

/// The hue of a promise: goods for what a supplier promised, what is sold for the rest.
HueStep Function(Spectrum hues) hueOfSide(Object? side) =>
    side == 'supply' ? (hues) => hues.amber : (hues) => hues.violet;

class StairOfEnds extends StatelessWidget {
  const StairOfEnds(this.steps, {super.key, required this.chosen, required this.onChoose});

  final List<(String?, List<Json>)> steps;

  /// The step that is read over the drawing.
  final int chosen;
  final ValueChanged<int> onChoose;

  static const _strip = 9.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final now = DateTime.now().toUtc();
    double away(String? day) => day == null
        ? double.infinity
        : (DateTime.parse(day).difference(now).inHours / 24).clamp(0, double.infinity).toDouble();
    final most = steps
        .map((one) => away(one.$1))
        .where((days) => days.isFinite)
        .fold(1.0, (most, days) => days > most ? days : most);
    final style = context.type.bodySmall!;
    String said((String?, List<Json>) step) =>
        step.$1 == null ? termSay(strings, 'noLastDay') : dayIn(strings, step.$1) ?? '';

    return Semantics(
      label: [
        for (final one in steps)
          '${said(one)}: ${one.$2.map((of) => nameOfTerm(strings, of)).join(strings.isArabic ? '، ' : ', ')}',
      ].join('. '),
      excludeSemantics: true,
      // Days run from left to right in both languages.
      child: Directionality(
        textDirection: TextDirection.ltr,
        child: LayoutBuilder(
          builder: (context, room) {
            final words = MediaQuery.textScalerOf(context).scale(104).clamp(0, room.maxWidth * 0.5);
            final wide = room.maxWidth - words - Space.two;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (at, one) in steps.indexed)
                  GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: () => onChoose(at),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 3),
                      child: Row(
                        spacing: Space.two,
                        children: [
                          SizedBox(
                            width: one.$1 == null
                                ? wide
                                : (away(one.$1) / most).clamp(0.03, 1) * wide,
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              spacing: 2,
                              children: [
                                for (final promise in one.$2)
                                  Builder(
                                    builder: (context) => SizedBox(
                                      height: _strip,
                                      child: DecoratedBox(
                                        decoration: BoxDecoration(
                                          color: hueOfSide(promise['of'])(context.hues).hue,
                                          borderRadius: const BorderRadius.horizontal(
                                            right: Radius.circular(Corner.small),
                                          ),
                                        ),
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          Expanded(
                            child: Text(
                              said(one),
                              textDirection: strings.isArabic ? TextDirection.rtl : null,
                              textAlign: TextAlign.left,
                              style: at == chosen
                                  ? style.copyWith(
                                      color: context.shades.text,
                                      fontWeight: FontWeight.w600,
                                    )
                                  : style,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}
