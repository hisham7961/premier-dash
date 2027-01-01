/// The budgets of a company over the months they are for, a lane each on one line of time with today across all of them.
/// Whole is what holds, hatched what nobody approved yet; a lane is cut into the periods its budget is said in.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/metric.dart';
import '../../../kit/kit.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../keep/back_in_time.dart' show TimeRings;
import '../stretches.dart';
import 'plan_parts.dart';

typedef BudgetLane = ({
  String name,
  String? says,
  Metric amount,
  bool isEarned,
  bool holds,
  List<(String, String)> periods,
  VoidCallback? onOpen,
});

int _monthOf(String month) => switch (month.split('-')) {
  [final year, final month, ...] => int.parse(year) * 12 + int.parse(month) - 1,
  _ => 0,
};

class BudgetYears extends StatelessWidget {
  const BudgetYears(this.lanes, {super.key, required this.today});

  final List<BudgetLane> lanes;

  /// As a day of the calendar: 2026-12-31.
  final String today;

  /// How near to each other two names may stand on the line of time.
  static const _least = 0.16;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final from = lanes.map((one) => _monthOf(one.periods.first.$1)).reduce((a, b) => a < b ? a : b);
    final until =
        lanes.map((one) => _monthOf(one.periods.last.$2)).reduce((a, b) => a > b ? a : b) + 1;
    double placeOf(num month) => (month - from) / (until - from);
    final at = placeOf(_monthOf(today) + (int.parse(today.substring(8, 10)) - 1) / 31);
    final now = at >= 0 && at <= 1 ? at : null;
    final starts = [
      for (var month = from; month < until; month++)
        if (month == from || month % 12 == 0)
          if (placeOf(month) case final place
              when (month == from || place > _least && place < 1 - _least) &&
                  (now == null || (place - now).abs() > _least))
            (
              formats.bucketShort(
                '${month ~/ 12}-${'${month % 12 + 1}'.padLeft(2, '0')}-01',
                'month',
              ),
              place,
            ),
    ];
    final rings = [...starts, if (now != null) (planWord(strings, 'today'), now)]
      ..sort((a, b) => a.$2.compareTo(b.$2));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in lanes)
          Semantics(
            button: one.onOpen != null,
            child: InkWell(
              onTap: one.onOpen,
              borderRadius: BorderRadius.circular(Corner.small),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    NameAndFigure(
                      least: 0,
                      way: Directionality.of(context),
                      children: [
                        Text.rich(
                          TextSpan(
                            text: one.name,
                            children: [
                              if (one.says case final says?)
                                TextSpan(
                                  text: '\u2002${says.replaceAll(' ', '\u00A0')}',
                                  style: context.type.bodySmall,
                                ),
                            ],
                          ),
                          style: context.type.titleSmall,
                        ),
                        Figure(one.amount, size: FigureSize.row),
                      ],
                    ),
                    Stretches(
                      [
                        for (final (first, last) in one.periods)
                          (
                            from: placeOf(_monthOf(first) + 0.08),
                            to: placeOf(_monthOf(last) + 0.92),
                            look: one.holds ? StretchLook.whole : StretchLook.hatched,
                            hue: one.isEarned ? (hues) => hues.violet : (hues) => hues.coral,
                          ),
                      ],
                      high: 17,
                      isTime: true,
                      marks: [?now],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ExcludeSemantics(
          child: CustomPaint(
            painter: TimeRings(context, rings),
            size: Size(double.infinity, MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 2),
          ),
        ),
      ],
    );
  }
}
