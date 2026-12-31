/// When the business trades — every day of the period as one square, weeks across, weekdays
/// down.
///
/// A trend line says the shape of a year. It cannot say that Thursdays carry a fifth of the
/// week, or that the last three days of a month carry a third of it, because at a monthly
/// grain those days are inside a point. That is what this answers, and it is the one drawing
/// in the app where the reader is looking for a pattern rather than a figure — so the busiest
/// and quietest trading days are still named in words underneath, with their amounts.
///
/// The series is its own question at a daily grain, asked of the same engine as everything
/// else. Beyond a period the eye can read as a calendar it is not drawn at all, and the panel
/// says why rather than squeezing four years into a strip.
library;

import 'dart:math' as math;

import 'dart:async';

// intl exports a TextDirection of its own, which would shadow the framework's.
import 'package:intl/intl.dart' hide TextDirection;
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import 'primitives.dart';
import 'reading.dart';
import 'states.dart';

/// One day of the period: the date, and the figure where there was one.
typedef _Day = ({DateTime date, String iso, double? value, Metric metric});

/// Days of history before a weekday share is worth drawing. Four turns of the week: below
/// that each column rests on one or two days and the drawing would dress noise up as a
/// pattern.
const _minimumForWeekdays = 28;

class TradingCalendar extends StatefulWidget {
  const TradingCalendar({
    super.key,
    required this.auth,
    required this.filters,
    this.metric = 'revenue',
    this.title,
    this.maximumDays = 400,
  });

  final AuthController auth;
  final FiltersController filters;
  final String metric;
  final String? title;

  /// Beyond this many days a calendar stops being readable as one.
  final int maximumDays;

  @override
  State<TradingCalendar> createState() => _TradingCalendarState();
}

class _TradingCalendarState extends State<TradingCalendar> with FollowsReading<TradingCalendar> {
  AnalysisResult? _result;
  ApiException? _error;
  bool _loading = true;
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
    unawaited(_run());
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => unawaited(_run());

  @override
  Future<void> refresh() => _run();

  @override
  void forgetAnswer() {
    _asked++;
    _result = null;
    _error = null;
    _loading = true;
  }

  Future<void> _run() async {
    final another = asksAnother();
    final ticket = ++_asked;
    setState(() {
      if (another) _result = null;
      _loading = true;
      _error = null;
    });

    try {
      final result = await widget.auth.intelligence.query({
        ...widget.filters.query,
        'metrics': [widget.metric],
        'dimensions': <String>[],
        'grain': 'day',
        'limit': 500,
        'totals': false,
        'sort': 'time',
        'direction': 'asc',
      });
      if (!mounted || ticket != _asked) return;
      setState(() {
        _result = result;
        _loading = false;
      });
    } catch (cause) {
      if (!mounted || ticket != _asked) return;
      setState(() {
        _error = cause is ApiException
            ? cause
            : ApiException(status: 500, code: 'client', message: '$cause');
        _loading = false;
      });
    }
  }

  List<_Day> get _days {
    final rows = _result?.rows ?? const <AnalysisRow>[];
    final out = <_Day>[];
    for (final row in rows) {
      final bucket = row.bucket;
      if (bucket == null) continue;
      final iso = bucket.length >= 10 ? bucket.substring(0, 10) : bucket;
      final date = DateTime.tryParse('${iso}T00:00:00Z');
      if (date == null) continue;
      final metric = row.metrics[widget.metric] ?? Metric.missing;
      final value = metric.isAvailable ? double.tryParse('${metric.raw}') : null;
      out.add((date: date.toUtc(), iso: iso, value: value, metric: metric));
    }
    return out;
  }

  /// Five steps, cut at quantiles of the days that traded rather than at fifths of the
  /// largest. A single exceptional day would otherwise push every ordinary one into the
  /// palest step and the calendar would read as a business that trades once a year.
  List<double> _steps(List<_Day> days) {
    final traded = [
      for (final day in days)
        if ((day.value ?? 0) > 0) day.value!,
    ]..sort();
    if (traded.isEmpty) return const [];
    return [
      for (final q in [0.2, 0.4, 0.6, 0.8])
        traded[(q * traded.length).floor().clamp(0, traded.length - 1)],
    ];
  }

  int _level(_Day day, List<double> steps) {
    if (day.value == null) return -1;
    if (day.value! <= 0) return 0;
    if (steps.isEmpty) return 1;
    return steps.where((cut) => day.value! > cut).length + 1;
  }

  /// How many weeks still lie under one another, a day in each place.
  static const _month = 7;

  /// Columns of seven, Sunday first, with the first week padded to its weekday.
  List<List<_Day?>> _weeks(List<_Day> days) {
    if (days.isEmpty) return const [];
    final out = <List<_Day?>>[];
    // Dart counts Monday as 1 and Sunday as 7; the business week starts on Sunday.
    var column = List<_Day?>.filled(days.first.date.weekday % 7, null, growable: true);

    for (final day in days) {
      column.add(day);
      if (column.length == 7) {
        out.add(column);
        column = [];
      }
    }
    if (column.isNotEmpty) {
      out.add([...column, ...List<_Day?>.filled(7 - column.length, null)]);
    }
    return out;
  }

  /// What each weekday carries across the period.
  ///
  /// This is the question the calendar exists for and cannot answer on its own: a reader can
  /// see that some squares are darker, not that Thursday takes a fifth of the week.
  ///
  /// Only the share is printed, never a total. These are Dart doubles added together for a
  /// proportion; the engine remains the authority on every amount, and a figure this app
  /// arrived at by summing floats is not put in front of the owner as money.
  List<({int index, double share, double height})> _weekdays(List<_Day> days) {
    if (days.length < _minimumForWeekdays) return const [];

    final totals = List<double>.filled(7, 0);
    var whole = 0.0;
    for (final day in days) {
      if ((day.value ?? 0) <= 0) continue;
      totals[day.date.weekday % 7] += day.value!;
      whole += day.value!;
    }
    if (whole <= 0) return const [];

    final largest = totals.reduce((a, b) => a > b ? a : b);
    return [
      for (var i = 0; i < 7; i++)
        (
          index: i,
          share: totals[i] / whole,
          // Drawn against the busiest weekday, so the quiet ones stay visible.
          height: largest > 0 ? (totals[i] / largest).clamp(0.03, 1.0) : 0.0,
        ),
    ];
  }

  /// From the ground up to the colour of what is counted.
  Color? _colour(BuildContext context, int level) {
    // A day with no trade is drawn as an empty outline rather than a filled square. Any
    // fill has to be quieter than the quietest step of the scale in both themes, and a grey
    // that manages it on white is lighter than a dark indigo on black — which would say a
    // day of no trade was busier than a day of some.
    if (level <= 0) return null;
    const steps = [0.22, 0.46, 0.74, 1.0];
    return Color.lerp(
      context.shades.tile,
      InHue.of(context).hue,
      steps[(level - 1).clamp(0, steps.length - 1)],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final formats = Formats(arabic ? 'ar' : 'en');
    final days = _days;

    Widget body;
    if (_error != null) {
      body = StateBlock(state: LoadState.error, body: _error!.message, onRetry: _run);
    } else if (_result == null && _loading) {
      body = const Skeleton(height: 110);
    } else if (days.length > widget.maximumDays) {
      body = StateBlock(
        state: LoadState.empty,
        body: strings('heatmap.tooLong', {'days': formats.count(days.length)}),
      );
    } else if (days.isEmpty) {
      body = StateBlock(state: LoadState.empty, body: strings('metric.noData'));
    } else {
      final steps = _steps(days);
      final weeks = _weeks(days);
      final cell = switch (weeks.length) {
        <= 7 => 30.0,
        <= 14 => 22.0,
        <= 27 => 16.0,
        _ => 12.0,
      };
      final gap = cell >= 22 ? 4.0 : 3.0;
      final traded = [
        for (final day in days)
          if ((day.value ?? 0) > 0) day,
      ];
      final busiest = traded.isEmpty
          ? null
          : traded.reduce((best, day) => day.value! > best.value! ? day : best);
      final quietest = traded.isEmpty
          ? null
          : traded.reduce((worst, day) => day.value! < worst.value! ? day : worst);
      final silent = days.where((day) => day.value != null && day.value! <= 0).length;
      final profile = _weekdays(days);
      final small = context.type.bodySmall!.copyWith(fontSize: TypeStep.zero, height: 1);
      double wideOf(String words) {
        final line = TextPainter(
          text: TextSpan(text: words, style: small),
          textDirection: TextDirection.ltr,
          textScaler: MediaQuery.textScalerOf(context),
        )..layout();
        final width = line.width.ceilToDouble();
        line.dispose();
        return width;
      }

      final weekdayNames = [
        // 4 January 1970 was a Sunday, which is where the business week starts here.
        for (var i = 0; i < 7; i++)
          DateFormat('E', arabic ? 'ar' : 'en').format(DateTime.utc(1970, 1, 4 + i)),
      ];

      // The names beside the days take the room that the longest of them needs, in either language.
      final beside = weekdayNames.map(wideOf).reduce(math.max);

      // Up to a month or so the weeks lie under one another, each day under the name of its weekday, so that what a
      // weekday carries stands over the days it is made of. A longer period lies along its weeks.
      final isMonth = weeks.length <= _month;
      final shares = profile.isEmpty
          ? null
          : WeekShares([
              for (final day in profile)
                WeekShare(
                  weekdayNames[day.index],
                  strings('weekday.short.${day.index}'),
                  // One numeral system to a screen: every figure in this app is written in Latin digits.
                  (NumberFormat.percentPattern('en')..maximumFractionDigits = 0).format(day.share),
                  day.height,
                ),
            ], says: strings('heatmap.byWeekday'));

      body = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (isMonth) ...[
            if (shares != null) ...[shares, const SizedBox(height: Space.two)],
            Semantics(
              label: strings('heatmap.title'),
              child: _MonthOfDays(
                weeks: weeks,
                levelOf: (day) => _level(day, steps),
                colourOf: (level) => _colour(context, level),
                named: shares != null
                    ? null
                    : [for (var i = 0; i < 7; i++) strings('weekday.short.$i')],
              ),
            ),
          ] else
            // Time runs left to right in both languages, as it does on every axis in this
            // app: a calendar is read as a calendar, not mirrored with the interface.
            Directionality(
              textDirection: TextDirection.ltr,
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                // The days that were are reached with the finger; the last of them is seen first.
                reverse: true,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _Months(
                      weeks: weeks,
                      cell: cell,
                      gap: gap,
                      arabic: arabic,
                      from: beside + 6,
                      wideOf: wideOf,
                    ),
                    const SizedBox(height: 4),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        _WeekdayLabels(names: weekdayNames, cell: cell, gap: gap, wide: beside),
                        const SizedBox(width: 6),
                        Semantics(
                          label: strings('heatmap.title'),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              for (var w = 0; w < weeks.length; w++)
                                Padding(
                                  padding: EdgeInsets.only(right: w == weeks.length - 1 ? 0 : gap),
                                  child: Column(
                                    children: [
                                      for (var d = 0; d < 7; d++)
                                        Padding(
                                          padding: EdgeInsets.only(bottom: d == 6 ? 0 : gap),
                                          child: _Cell(
                                            size: cell,
                                            colour: weeks[w][d] == null
                                                ? null
                                                : _colour(context, _level(weeks[w][d]!, steps)),
                                            outlined:
                                                weeks[w][d] != null &&
                                                _level(weeks[w][d]!, steps) <= 0,
                                            border: colors.subtle.withValues(alpha: 0.35),
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          const SizedBox(height: 12),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              // Shrink-wrapped, so the ambient direction places the legend at the same edge
              // as the calendar above it rather than at the opposite one.
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  strings('heatmap.less'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
                ),
                const SizedBox(width: 6),
                for (var level = 0; level < 5; level++)
                  Padding(
                    padding: const EdgeInsets.only(right: 3),
                    child: _Cell(
                      size: 12,
                      colour: _colour(context, level),
                      outlined: level == 0,
                      border: colors.subtle.withValues(alpha: 0.35),
                    ),
                  ),
                const SizedBox(width: 3),
                Text(
                  strings('heatmap.more'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          if (busiest != null)
            _Reading(
              label: strings('heatmap.busiest'),
              date: formats.date(busiest.iso),
              metric: busiest.metric,
            ),
          if (quietest != null && traded.length > 1)
            _Reading(
              label: strings('heatmap.quietest'),
              date: formats.date(quietest.iso),
              metric: quietest.metric,
            ),
          _Reading(label: strings('heatmap.silent'), date: formats.count(silent)),
          if (!isMonth && shares != null) ...[
            const SizedBox(height: 14),
            Text(
              strings('heatmap.byWeekday'),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
            const SizedBox(height: 8),
            shares,
          ],
          if (_result?.conditions.currency != null) ...[
            const SizedBox(height: 12),
            Text(
              strings('heatmap.note', {'currency': _result!.conditions.currency}),
              style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
            ),
          ],
        ],
      );
    }

    return Tile(
      title: widget.title ?? strings('heatmap.title'),
      about: _weekdays(days).isNotEmpty && _weeks(days).length <= _month
          ? strings('heatmap.byWeekday')
          : null,
      child: body,
    );
  }
}

/// The days of a month or so, a week to a line and each under its weekday, with the number of the day in it.
class _MonthOfDays extends StatelessWidget {
  const _MonthOfDays({
    required this.weeks,
    required this.levelOf,
    required this.colourOf,
    this.named,
  });

  final List<List<_Day?>> weeks;
  final int Function(_Day day) levelOf;
  final Color? Function(int level) colourOf;

  /// The weekdays, where nothing over the days names them.
  final List<String>? named;

  /// Of the two inks the one that is read best on a step of the colour.
  static Color _inkOn(BuildContext context, Color? ground) {
    if (ground == null) return context.shades.text2;
    double against(Color ink) {
      final (one, other) = (ink.computeLuminance() + 0.05, ground.computeLuminance() + 0.05);

      return one > other ? one / other : other / one;
    }

    final (own, usual) = (InHue.of(context).on, context.shades.text);

    return against(own) > against(usual) ? own : usual;
  }

  @override
  Widget build(BuildContext context) {
    final style = context.type.labelSmall!.copyWith(fontFeatures: tabular, height: 1);
    Widget line(List<Widget> seven) => Row(
      children: [
        for (final one in seven)
          Expanded(
            child: Padding(padding: const EdgeInsets.symmetric(horizontal: 2), child: one),
          ),
      ],
    );

    return Directionality(
      // Time runs from left to right in both languages.
      textDirection: TextDirection.ltr,
      child: Column(
        spacing: Space.one,
        children: [
          if (named case final names?)
            line([
              for (final name in names)
                Text(
                  name,
                  textAlign: TextAlign.center,
                  style: style.copyWith(color: context.shades.text2),
                ),
            ]),
          for (final week in weeks)
            line([
              for (final day in week)
                Container(
                  height: MediaQuery.textScalerOf(context).scale(32),
                  alignment: Alignment.center,
                  decoration: day == null
                      ? null
                      : BoxDecoration(
                          color: colourOf(levelOf(day)),
                          borderRadius: BorderRadius.circular(Corner.mark),
                          border: levelOf(day) > 0 ? null : Border.all(color: context.shades.edge),
                        ),
                  child: day == null
                      ? null
                      : Text(
                          '${day.date.day}',
                          style: style.copyWith(color: _inkOn(context, colourOf(levelOf(day)))),
                        ),
                ),
            ]),
        ],
      ),
    );
  }
}

/// The month a column belongs to, printed once where the month changes.
class _Months extends StatelessWidget {
  const _Months({
    required this.weeks,
    required this.cell,
    required this.gap,
    required this.arabic,
    required this.from,
    required this.wideOf,
  });

  /// Where the first column begins, and how wide a name is.
  final double from;
  final double Function(String) wideOf;

  final List<List<_Day?>> weeks;
  final double cell;
  final double gap;
  final bool arabic;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    final format = DateFormat('MMM', arabic ? 'ar' : 'en');
    final names = <int, String>{};
    var last = -1;
    for (final (at, week) in weeks.indexed) {
      final first = week.nonNulls.firstOrNull;
      if (first == null || first.date.month == last) continue;
      last = first.date.month;
      names[at] = format.format(first.date);
    }
    // A month of which only the end is on show gives way to the next where both do not fit.
    names.removeWhere((at, name) {
      final next = names.keys.where((other) => other > at).firstOrNull;
      return next != null && (next - at) * (cell + gap) < wideOf(name) + 4;
    });

    return Padding(
      padding: EdgeInsets.only(left: from),
      child: Row(
        children: [
          for (var w = 0; w < weeks.length; w++)
            Padding(
              padding: EdgeInsets.only(right: w == weeks.length - 1 ? 0 : gap),
              child: SizedBox(
                width: cell,
                child: names[w] == null
                    ? null
                    : Text(
                        names[w]!,
                        maxLines: 1,
                        overflow: TextOverflow.visible,
                        softWrap: false,
                        style: context.type.bodySmall?.copyWith(
                          fontSize: TypeStep.zero,
                          color: colors.subtle,
                        ),
                      ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Monday, Wednesday and Friday named; the rest left to the eye, as a week is read.
class _WeekdayLabels extends StatelessWidget {
  const _WeekdayLabels({
    required this.names,
    required this.cell,
    required this.gap,
    required this.wide,
  });

  final double wide;

  final List<String> names;
  final double cell;
  final double gap;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);
    return SizedBox(
      width: wide,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          for (var d = 0; d < 7; d++)
            Padding(
              padding: EdgeInsets.only(bottom: d == 6 ? 0 : gap),
              child: SizedBox(
                height: cell,
                child: d.isOdd
                    ? Text(
                        names[d],
                        maxLines: 1,
                        overflow: TextOverflow.clip,
                        softWrap: false,
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(fontSize: TypeStep.zero, height: 1, color: colors.subtle),
                      )
                    : const SizedBox.shrink(),
              ),
            ),
        ],
      ),
    );
  }
}

class _Cell extends StatelessWidget {
  const _Cell({
    required this.size,
    required this.colour,
    required this.border,
    this.outlined = false,
  });

  final double size;
  final Color? colour;
  final Color border;
  final bool outlined;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      color: colour,
      borderRadius: BorderRadius.circular(3),
      // A day with no trade is a reading, not a gap. Against a dark card the sunken
      // surface is all but the card itself, so the step is given a hairline and stays
      // countable.
      border: outlined ? Border.all(color: border, width: 0.8) : null,
    ),
  );
}

/// One named reading: a label, then a date or a count, and an amount where there is one.
class _Reading extends StatelessWidget {
  const _Reading({required this.label, required this.date, this.metric});

  final String label;
  final String date;
  final Metric? metric;

  @override
  Widget build(BuildContext context) => EntryRow(
    name: label,
    about: metric == null ? null : date,
    figure: metric == null ? Text(date, style: EntryRow.figureStyle(context)) : Figure(metric!),
  );
}
