/// What is said of the months of one figure: the forecasts of one length after another, each between its bounds, and
/// where it came in.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show Json, inLanguage;
import '../../../../l10n/strings.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import 'guard_words.dart';

/// One forecast, read.
class Foretold {
  Foretold(this.one);

  final Json one;

  List<String> get days => [for (final day in (one['days'] as List? ?? const [])) '$day'];
  String get saidOn => '${one['made_on'] ?? ''}';
  bool get isOver => one['state'] != 'waiting';
  bool? get wasWithin => one['was_within'] as bool?;

  Metric? _metric(String key) => mapOrNull(one[key]) == null ? null : Metric.from(one[key]);
  Metric? get expected => _metric('expected');
  Metric? get actual => _metric('actual');
  Metric? get low => _metric('low');
  Metric? get high => _metric('high');

  /// What came in where the days are over and it is known, and what was expected otherwise.
  bool get hasCome => isOver && actual?.decimal != null;
  Metric get told => (hasCome ? actual : expected) ?? Metric.from(null);
  MetricKind get kind => kindIn(one['kind'], told);

  /// How many months it reaches over. Only those of one length stand on one scale.
  int get months {
    if (days.length != 2) return 0;
    final (from, to) = (DateTime.tryParse(days.first), DateTime.tryParse(days.last));

    return from == null || to == null
        ? 0
        : math.max(1, ((to.difference(from).inDays + 1) / 30.44).round());
  }

  Measure get measure => Measure(
    currency: kind == MetricKind.money ? expected?.currency ?? told.currency : null,
    decimals: expected?.decimals ?? told.decimals,
    unit: kind == MetricKind.percent ? '%' : '',
  );

  String _written(Metric? metric) => isolated(measure.write(metric?.decimal));

  /// The months where it is of whole months, as the forecasts are, and the two days otherwise.
  String daysSaid(BuildContext context) {
    final [from, to] = switch (days) {
      [final from, final to] => [DateTime.tryParse(from), DateTime.tryParse(to)],
      _ => [null, null],
    };
    final isWhole =
        from != null && to != null && from.day == 1 && to.add(const Duration(days: 1)).day == 1;

    if (isWhole && from.year == to.year && from.month == to.month) {
      return formatsOf(context).bucket(days.first, 'month');
    }

    return isWhole
        ? formatsOf(context).monthRange(days.first.substring(0, 7), days.last.substring(0, 7))
        : spanOf(context, one['days']) ?? notKnown(context);
  }

  /// Between which figures it was expected, or why no bounds are given.
  String rangeSaid(BuildContext context) => low?.decimal == null || high?.decimal == null
      ? say(context, 'forecasts.noRange')
      : Strings.of(context)('metric.rangeSpan', {
          // The currency stands once, behind the second.
          'low': isolated(
            Measure(decimals: measure.decimals, unit: measure.unit).write(low?.decimal),
          ),
          'high': _written(high),
        });

  String expectedSaid(BuildContext context) =>
      '${say(context, 'forecasts.expected')} ${_written(expected)}';

  String? offSaid(BuildContext context) => one['off_percent'] == null
      ? null
      : say(context, 'forecasts.offByOf', {'percent': shareIn(context, one['off_percent'])});

  String? stateSaid(BuildContext context) => switch (wasWithin) {
    true => say(context, 'forecasts.inside'),
    false => say(context, 'forecasts.outside'),
    _ => isOver ? sentence(context, one['state_said']) ?? notKnown(context) : null,
  };

  /// How it was worked out, with the number of that way.
  String? methodSaid(BuildContext context) {
    final said = mapOrNull(one['method_label']);

    return said == null ? null : inLanguage(Strings.of(context), said['en'], said['ar']);
  }

  String madeOnSaid(BuildContext context) =>
      '${say(context, 'forecasts.madeOn')}: '
      '${isolated(dayOf(context, one['made_on']) ?? notKnown(context))}';
}

/// The forecasts of one length of one figure: a hatched reach for where it was expected, a line in it for what was
/// expected, a ball where it came in. The finger chooses one. Days run from left to right in both languages.
class SaidMonths extends StatelessWidget {
  const SaidMonths(
    this.all, {
    super.key,
    required this.chosen,
    required this.onChoose,
    required this.says,
    this.high = 132,
  });

  final List<Foretold> all;
  final int chosen;
  final ValueChanged<int> onChoose;
  final String says;
  final double high;

  /// Nothing to compare with and no bounds: a line alone is no drawing.
  static bool isFor(List<Foretold> all) =>
      all.any((one) => one.expected?.decimal != null && (one.low?.decimal != null || one.hasCome));

  @override
  Widget build(BuildContext context) => Drawing(
    says: says,
    hasTable: false,
    rows: [for (final one in all) (one.daysSaid(context), one.measure.write(one.told.decimal))],
    child: Finger(
      count: all.length,
      chosen: chosen,
      onChoose: onChoose,
      child: Builder(
        builder: (context) {
          final painter = _SaidMonths(
            context,
            all: all,
            chosen: chosen,
            names: [for (final one in all) _name(context, one)],
            heardAs: [
              for (final one in all)
                [
                  one.daysSaid(context),
                  if (one.hasCome)
                    '${say(context, 'forecasts.actual')} ${one.measure.write(one.told.decimal)}',
                  one.expectedSaid(context),
                  ?one.stateSaid(context),
                ].join('. '),
            ],
          );

          return SizedBox(
            height: high + painter.line + 10,
            width: double.infinity,
            child: CustomPaint(painter: painter),
          );
        },
      ),
    ),
  );

  static String _name(BuildContext context, Foretold one) {
    final formats = formatsOf(context);
    if (one.days.length != 2) return '';
    final [from, to] = [for (final day in one.days) formats.bucketShort(day, 'month')];

    return from == to ? from : '$from – $to';
  }
}

class _SaidMonths extends Painted {
  _SaidMonths(
    super.context, {
    required this.all,
    required this.chosen,
    required this.names,
    required this.heardAs,
  });

  final List<Foretold> all;
  final int chosen;
  final List<String> names;
  final List<String> heardAs;

  @override
  List<Object?> get drawn => [...all.map((one) => one.one), chosen, ...names];

  @override
  List<(Rect, String)> heard(Size size) {
    final slot = size.width / all.length;

    return [
      for (final (index, says) in heardAs.indexed)
        (Rect.fromLTWH(index * slot, 0, slot, size.height), says),
    ];
  }

  static double? _at(Decimal? value) => value == null ? null : double.parse('$value');

  @override
  void paint(Canvas canvas, Size size) {
    final high = size.height - line - 10;
    final values = [
      for (final one in all) ...[
        ?_at(one.low?.decimal),
        ?_at(one.high?.decimal),
        ?_at(one.expected?.decimal),
        if (one.hasCome) ?_at(one.actual?.decimal),
      ],
    ];
    if (values.isEmpty) return;
    final (least, most) = (values.reduce(math.min), values.reduce(math.max));
    final span = most == least ? 1.0 : most - least;
    double y(double value) => 9 + (most - value) / span * (high - 18);
    final slot = size.width / all.length;
    final wide = math.min(slot * 0.46, 56.0);

    // Nought is drawn where the bounds reach over it, for to lie under it is news.
    if (least < 0 && most > 0) {
      dashes(canvas, Offset(0, y(0)), Offset(size.width, y(0)), shades.edge);
      words(canvas, '0', Offset(0, y(0) - line - 1), align: TextAlign.left, color: shades.text3);
    }
    for (final (index, one) in all.indexed) {
      final (middle, isChosen) = ((index + 0.5) * slot, index == chosen);
      final (low, top) = (_at(one.low?.decimal), _at(one.high?.decimal));
      if (low != null && top != null) {
        final reach = RRect.fromLTRBR(
          middle - wide / 2,
          y(top) - 2,
          middle + wide / 2,
          y(low) + 2,
          Radius.circular(math.min(wide / 2, 16)),
        );
        if (isChosen) canvas.drawRRect(reach, Paint()..color = own.hue.withValues(alpha: 0.24));
        notYet(canvas, reach, color: isChosen ? own.hue : null);
      }
      if (_at(one.expected?.decimal) case final expected?) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromCenter(center: Offset(middle, y(expected)), width: wide + 10, height: 4),
            const Radius.circular(2),
          ),
          Paint()..color = isChosen ? shades.bone : shades.text2,
        );
      }
      if (one.hasCome) {
        final at = Offset(middle, y(_at(one.actual!.decimal)!));
        canvas
          ..drawCircle(at, 10, Paint()..color = shades.tile)
          ..drawCircle(
            at,
            7.5,
            Paint()..color = one.wasWithin == false ? hues.coral.hue : hues.teal.hue,
          );
      }
      words(
        canvas,
        names[index],
        Offset(middle, size.height - line),
        color: isChosen ? shades.text : shades.text2,
        isStrong: isChosen,
        widest: slot,
      );
    }
  }
}
