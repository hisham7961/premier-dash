/// The way of the money of a company, from what its shop sold to what reached the bank: each stage as long as its
/// amount, whole as far as it is tied, with the money running from one into the next.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../links/match_parts.dart' show saidBy;
import 'money_parts.dart';

/// The stages in the order the money takes, and what leaves the way or goes beside it, each in the hue of its matter.
/// Which of them there are is what the server tells.
final Map<String, HueStep Function(Spectrum hues)> _stages = {
  'orders': (hues) => hues.violet,
  'charges': (hues) => hues.azure,
  'payouts': (hues) => hues.teal,
  'movements': (hues) => hues.azure,
};
final Map<String, HueStep Function(Spectrum hues)> _beside = {
  'refunds': (hues) => hues.coral,
  'disputes': (hues) => hues.coral,
  'returns': (hues) => hues.amber,
  'parcels': (hues) => hues.amber,
};

/// How many the server counts of something; nothing where it does not say.
int countOf(Object? told) => int.tryParse('${told ?? 0}') ?? 0;

Object? _keyOf(Json one) => mapOf(one['dataset'])['key'];
bool isOnTheWay(Json one) => _stages.containsKey(_keyOf(one));
String currencyOf(Json one) => '${mapOf(one['amount'])['currency'] ?? one['currency'] ?? ''}';

/// The stages of one currency in the order the money takes.
List<Json> stagesOf(List<Json> told, String currency) => [
  for (final key in _stages.keys)
    for (final one in told)
      if (_keyOf(one) == key && currencyOf(one) == currency) one,
];

double? _worth(Object? amount) =>
    amount == null ? null : double.tryParse('${mapOf(amount)['value']}')?.abs();

/// How much of a kind is tied, how much is not yet, and how much cannot be, as shares of it: of its money where its
/// amounts are told, and of its records where they are not.
({double tied, double open, double cannot}) _sharesOf(Json one) {
  final all = _worth(one['amount']);
  double of(String amount, String count) => all == null || all == 0
      ? countOf(one[count]) / math.max(1, countOf(one['count']))
      : (_worth(one[amount]) ?? 0) / all;
  final tied = of('tied_amount', 'tied').clamp(0.0, 1.0);
  final cannot = of('cannot_amount', 'cannot').clamp(0.0, 1.0 - tied);

  return (tied: tied, open: 1 - tied - cannot, cannot: cannot);
}

/// How many of a kind are tied, and what is left of them, in words.
String howFar(BuildContext context, Json one) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final (all, tied, cannot, asked) = (
    countOf(one['count']),
    countOf(one['tied']),
    countOf(one['cannot']),
    countOf(one['asked']),
  );
  final open = all - tied - cannot;

  return [
    if (tied != all && one['amount'] != null)
      '${moneySay(strings, 'ofAll')} ${amountSaid(strings, one['amount'])}',
    together(strings, [
      if (tied == all)
        strings.plural('enterprise.ties.allTied', all)
      else
        moneySay(strings, 'tiedOf', {
          'tied': isolated(formats.count(tied)),
          'all': isolated(formats.count(all)),
        }),
      if (open > 0) strings.plural('enterprise.ties.notYetTied', open),
      if (asked > 0) strings.plural('enterprise.ties.askedTied', asked),
    ]),
  ].join('\n');
}

/// The stages of one currency under one another on one scale.
class WayToBank extends StatelessWidget {
  const WayToBank(this.stages, {super.key});

  final List<Json> stages;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = stages.map((one) => _worth(one['amount']) ?? 0).fold(0.0, math.max);
    double wide(Json one) =>
        most == 0 || _worth(one['amount']) == null ? 1 : _worth(one['amount'])! / most;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, one) in stages.indexed)
          CustomPaint(
            painter: _Stage(
              context,
              shares: _sharesOf(one),
              wide: wide(one),
              before: at == 0 ? null : wide(stages[at - 1]) * _sharesOf(stages[at - 1]).tied,
              hue: _stages[_keyOf(one)]!(context.hues),
              from: at == 0 ? null : _stages[_keyOf(stages[at - 1])]!(context.hues),
              isTurned: Directionality.of(context) == TextDirection.rtl,
            ),
            child: Padding(
              padding: EdgeInsets.only(
                top: at == 0 ? 0 : Space.two,
                bottom: _Stage.high + Space.one,
                left: Space.two,
                right: Space.two,
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    spacing: Space.two,
                    crossAxisAlignment: CrossAxisAlignment.baseline,
                    textBaseline: TextBaseline.alphabetic,
                    children: [
                      Expanded(
                        child: Text(
                          titleIn(strings, one['dataset']),
                          style: context.type.titleSmall,
                        ),
                      ),
                      if (one['tied_amount'] != null) Figure(Metric.from(one['tied_amount'])),
                    ],
                  ),
                  Text(howFar(context, one), style: context.type.bodySmall),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

class _Stage extends Painted {
  _Stage(
    super.context, {
    required this.shares,
    required this.wide,
    required this.before,
    required this.hue,
    required this.from,
    required this.isTurned,
  });

  static const high = 20.0;

  final ({double tied, double open, double cannot}) shares;
  final double wide;

  /// How far the stage before it is tied, on the same scale.
  final double? before;
  final HueStep hue;
  final HueStep? from;
  final bool isTurned;

  @override
  List<Object?> get drawn => [shares, wide, before, hue, from, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    double x(double share) => (isTurned ? 1 - share : share) * size.width;
    final top = math.max(0.0, size.height - high);
    if (before case final last?) {
      final (a, b, middle) = (x(last), x(wide * shares.tied), top / 2);
      canvas.drawPath(
        Path()
          ..moveTo(x(0), -2)
          ..lineTo(a, -2)
          ..cubicTo(a, middle, b, middle, b, top + 2)
          ..lineTo(x(0), top + 2)
          ..close(),
        Paint()
          ..shader = LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [from!.hue.withValues(alpha: 0.42), hue.hue.withValues(alpha: 0.18)],
          ).createShader(Rect.fromLTWH(0, 0, size.width, top)),
      );
    }
    RRect lane(double from, double to) {
      final (a, b) = (x(from * wide), x(to * wide));

      return RRect.fromLTRBR(
        math.min(a, b),
        top,
        math.max(math.max(a, b), math.min(a, b) + 3),
        size.height,
        const Radius.circular(Corner.mark),
      );
    }

    final gap = 2 / size.width;
    final (tied, open) = (shares.tied, shares.tied + shares.open);
    if (tied > 0) canvas.drawRRect(lane(0, tied), Paint()..color = hue.hue);
    if (shares.open > 0.0005) hatch(canvas, lane(math.min(tied + gap, open), open), color: hue.hue);
    if (shares.cannot > 0.0005) {
      canvas.drawRRect(
        lane(math.min(open + gap, 1), 1).deflate(0.75),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = shades.text2,
      );
    }
  }
}

/// What leaves the way or goes beside it: a row for each kind and currency, with how far it is tied under it.
class BesideTheWay extends StatelessWidget {
  const BesideTheWay(this.told, {super.key});

  final List<Json> told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: moneySay(strings, 'besideTitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          for (final one in told)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Row(
                  spacing: Space.two,
                  children: [
                    Expanded(
                      child: Text(titleIn(strings, one['dataset']), style: context.type.titleSmall),
                    ),
                    if (one['tied_amount'] != null) Figure(Metric.from(one['tied_amount'])),
                  ],
                ),
                // What is tied whole is as it should be and says so in words alone.
                if (one['tied'] != one['count'])
                  CustomPaint(
                    painter: _Stage(
                      context,
                      shares: _sharesOf(one),
                      wide: 1,
                      before: null,
                      hue: (_beside[_keyOf(one)] ?? (hues) => hues.sky)(context.hues),
                      from: null,
                      isTurned: Directionality.of(context) == TextDirection.rtl,
                    ),
                    size: const Size(double.infinity, 12),
                  ),
                Text(howFar(context, one), style: context.type.bodySmall),
              ],
            ),
        ],
      ),
    );
  }
}

/// What nothing could be tied to, and why. No waiting will change it, so it stands by itself.
class CannotBeTied extends StatelessWidget {
  const CannotBeTied(this.told, {super.key});

  final List<Json> told;

  @override
  Widget build(BuildContext context) => Tile(
    title: moneySay(Strings.of(context), 'cannotBe'),
    block: (hues) => hues.amber,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            for (final one in told)
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (one['cannot_amount'] != null)
                    Figure(Metric.from(one['cannot_amount']), size: FigureSize.head),
                  Text(
                    together(strings, [
                      titleIn(strings, one['dataset']),
                      strings.plural('enterprise.ties.cannotOf', countOf(one['cannot'])),
                    ]),
                    style: context.type.titleSmall,
                  ),
                  if (one['why'] != null) Text(saidBy(strings, one['why']) ?? ''),
                ],
              ),
          ],
        );
      },
    ),
  );
}
