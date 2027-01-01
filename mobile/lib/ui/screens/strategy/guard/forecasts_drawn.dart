/// What is said of the months of one figure: the forecasts of one length after another, each between its bounds, and
/// where it came in.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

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

/// The forecasts of one length of one figure, one after another. The finger chooses one.
class SaidMonths extends StatelessWidget {
  const SaidMonths(
    this.all, {
    super.key,
    required this.chosen,
    required this.onChoose,
    required this.says,
  });

  final List<Foretold> all;
  final int chosen;
  final ValueChanged<int> onChoose;
  final String says;

  /// Nothing to compare with and no bounds: a line alone is no drawing.
  static bool isFor(List<Foretold> all) =>
      all.any((one) => one.expected?.decimal != null && (one.low?.decimal != null || one.hasCome));

  @override
  Widget build(BuildContext context) => Reaches(
    [
      for (final one in all)
        SaidReach(
          _name(context, one),
          says: [
            one.daysSaid(context),
            if (one.hasCome)
              '${say(context, 'forecasts.actual')} ${one.measure.write(one.told.decimal)}',
            one.expectedSaid(context),
            ?one.stateSaid(context),
          ].join('. '),
          low: one.low?.decimal,
          likely: one.expected?.decimal,
          high: one.high?.decimal,
          came: one.hasCome ? one.actual?.decimal : null,
          isWithin: one.wasWithin != false,
        ),
    ],
    chosen: chosen,
    onChoose: onChoose,
    says: says,
  );

  static String _name(BuildContext context, Foretold one) {
    final formats = formatsOf(context);
    if (one.days.length != 2) return '';
    final [from, to] = [for (final day in one.days) formats.bucketShort(day, 'month')];

    return from == to ? from : '$from – $to';
  }
}
