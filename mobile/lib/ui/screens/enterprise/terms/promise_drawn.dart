/// A promise of a contract as its kind has it: steps that rise, days that run, what grows until it is at its most, a
/// share of a hundred. Nothing here is a figure of its own: lengths of what the term says and of what the server counted.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/market_pieces.dart' show quantityOf;
import '../stretches.dart';
import 'term_words.dart';

/// What comes in is violet, what goes out coral, and teal where neither side is named.
HueStep Function(Spectrum hues) hueOfOwing(Json term) => switch (mapOf(term['owes'])['value']) {
  'they' => (hues) => hues.violet,
  'we' => (hues) => hues.coral,
  _ => (hues) => hues.teal,
};

/// Null where a kind is a word and has nothing to draw.
Widget? promiseDrawn(BuildContext context, Json term) {
  final body = mapOf(term['body']);
  final hue = hueOfOwing(term);
  final period = rowsOf(mapOf(term['reckoning'])['periods']).firstOrNull;
  double? size(Object? value) => double.tryParse('$value');
  final counted = period == null
      ? null
      : size(body['measure'] == 'pieces' ? period['pieces'] : mapOf(period['amount'])['value']);
  Widget line(double share, {double? mark, StretchLook look = StretchLook.whole}) => Stretches(
    [
      (from: 0, to: share.clamp(0.02, 1), look: look, hue: hue),
      if (share < 1) (from: share.clamp(0.02, 1), to: 1, look: StretchLook.outline, hue: hue),
    ],
    high: 20,
    marks: [?mark],
  );

  if (rowsOf(body['steps']) case final steps when steps.isNotEmpty) {
    return _Steps(term, steps, counted: counted, hue: hue);
  }
  final kind = mapOf(term['kind'])['value'];
  final days = size(body['days']);
  if (const {'payment', 'delivery'}.contains(kind) && days != null && days > 0) {
    final early = size(body['early_days']);

    return Stretches(
      [
        if (early != null && early < days)
          (from: 0, to: early / days, look: StretchLook.whole, hue: (hues) => hues.teal),
        (
          from: early == null ? 0 : math.min(1, early / days),
          to: 1,
          look: StretchLook.whole,
          hue: hue,
        ),
      ],
      high: 20,
      isTime: true,
    );
  }
  if (kind == 'least_quantity' && counted != null) {
    final least = size(body['least']) ?? 0;

    return least > 0 ? line(math.min(1, counted / least)) : null;
  }
  final (each, most) = (size(body['percent']), size(body['most_percent']));
  if (kind == 'credit' && body['per'] != 'once' && each != null && most != null && each > 0) {
    return _Grows([
      for (var at = 1; at <= math.min(14, (most / each).ceil()); at++)
        math.min(most, each * at) / most,
    ], hue: hue);
  }
  final (least, highest) = (size(body['least_each']), size(body['most_each']));
  if (least != null && highest != null && highest > least && least > 0) {
    final fixed = each == null ? size(body['fixed']) : null;

    return Stretches(
      [(from: least / highest, to: 1, look: StretchLook.whole, hue: hue)],
      high: 20,
      marks: [if (fixed != null) math.min(1, fixed / highest)],
    );
  }

  return each != null && each >= 1 ? line(math.min(1, each / 100)) : null;
}

/// A length that stands up, from its foot.
Widget _column(double share, {required HueStep Function(Spectrum hues) hue, bool isWhole = true}) =>
    FractionallySizedBox(
      heightFactor: share.clamp(0.06, 1),
      alignment: Alignment.bottomCenter,
      child: RotatedBox(
        quarterTurns: 3,
        child: LayoutBuilder(
          builder: (context, room) => Stretches(
            [(from: 0, to: 1, look: isWhole ? StretchLook.whole : StretchLook.hatched, hue: hue)],
            high: room.maxHeight,
            isTime: true,
          ),
        ),
      ),
    );

/// Each step as high as what it gives, whole once what was counted has reached it and hatched before that.
class _Steps extends StatelessWidget {
  const _Steps(this.term, this.steps, {required this.counted, required this.hue});

  final Json term;
  final List<Json> steps;
  final double? counted;
  final HueStep Function(Spectrum hues) hue;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final body = mapOf(term['body']);
    String number(Object? value) => quantityOf(formatsOf(context), value);
    double says(Json one) => double.tryParse('${one['percent'] ?? one['each'] ?? one['sum']}') ?? 0;
    final most = steps.map(says).fold(0.0, math.max);
    bool isReached(Json one) {
      final from = double.tryParse('${one['from']}') ?? 0;

      if (counted == null) return mapOf(term['state'])['value'] == 'verified';

      return one['is_over'] == true ? counted! > from : counted! >= from;
    }

    return ExcludeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          for (final one in steps)
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  SizedBox(
                    height: 76,
                    child: _column(
                      most == 0 ? 0 : says(one) / most,
                      hue: hue,
                      isWhole: isReached(one),
                    ),
                  ),
                  Text(
                    isolated(
                      one['percent'] != null
                          ? '${number(one['percent'])}%'
                          : number(one['each'] ?? one['sum']),
                    ),
                    style: context.type.titleMedium,
                  ),
                  Text(
                    termSay(strings, one['is_over'] == true ? 'above' : 'fromStep', {
                      'from': isolated(
                        body['measure'] == 'pieces'
                            ? termSay(strings, 'pieces', {'n': number(one['from'])})
                            : number(one['from']),
                      ),
                    }),
                    style: context.type.bodySmall,
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// What is credited for each week or day, until it is at its most.
class _Grows extends StatelessWidget {
  const _Grows(this.heights, {required this.hue});

  final List<double> heights;
  final HueStep Function(Spectrum hues) hue;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    // Weeks run from left to right in both languages.
    child: SizedBox(
      height: 76,
      child: Row(
        textDirection: TextDirection.ltr,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [for (final high in heights) Expanded(child: _column(high, hue: hue))],
      ),
    ),
  );
}
