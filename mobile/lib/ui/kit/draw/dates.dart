/// Many things that each have a day of their own, on one line of days.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../kit.dart';

/// One of [DueDays]: what it is, how far off its day is, and that in words.
class DueDay {
  const DueDay(this.name, this.days, {required this.says});

  final String name;

  /// From today: below nought where the day has passed.
  final int days;
  final String says;
}

/// A bead for everything that has a day, stood on each other where the days are the same: what has passed on coral left of
/// today, what comes within a month on amber, and what is further off quiet. The finger names those of a day; before it is
/// there the next one is named, or, called that, the last that passed where nothing is still to come.
class DueDays extends StatefulWidget {
  const DueDays(
    this.each, {
    super.key,
    required this.says,
    required this.today,
    required this.starts,
    required this.ends,
    this.least = 30,
    this.leads = true,
    this.tells,
  });

  final List<DueDay> each;

  /// What is drawn, for whoever hears the page.
  final String says;
  final String today;

  /// The names of the first and the last day of the line, by their distance from today.
  final String Function(int days) starts;
  final String Function(int days) ends;

  /// How many days ahead the line reaches at least.
  final int least;

  /// Whether the day that is named is what the piece leads with. Under another answer it is one quiet line.
  final bool leads;

  /// What is said of the day that is named, where a page has more to say of it than its name and how far off it is.
  final Widget Function(BuildContext context, List<DueDay> named)? tells;

  @override
  State<DueDays> createState() => _DueDaysState();
}

class _DueDaysState extends State<DueDays> {
  static const _room = 14.0;

  int? _chosen;

  @override
  Widget build(BuildContext context) {
    if (widget.each.isEmpty) return const SizedBox.shrink();
    final from = widget.each.fold(0, (least, one) => math.min(least, one.days));
    final to = widget.each.fold(widget.least, (most, one) => math.max(most, one.days));
    final type = context.type;
    final way = Directionality.of(context);
    final isRight = way == TextDirection.rtl;

    return Semantics(
      container: true,
      label: widget.says,
      child: LayoutBuilder(
        builder: (context, room) {
          final count = math.max(2, (room.maxWidth / _room).floor());
          // Today has a place of its own, so that nothing that has passed stands over what is to come.
          final now = from == 0
              ? 0
              : (-from / (to - from) * (count - 1)).round().clamp(1, count - 2);
          int placeOf(int days) => days < 0
              ? ((days - from) / -from * (now - 1)).round().clamp(0, now - 1)
              : days == 0
              ? now
              : now + (days / to * (count - 1 - now)).ceil().clamp(1, count - 1 - now);
          final places = <int, List<DueDay>>{};
          for (final one in [...widget.each]..sort((a, b) => a.days - b.days)) {
            (places[placeOf(one.days)] ??= []).add(one);
          }
          final taken = places.keys.toList()..sort();
          final rest = taken.firstWhere((at) => at >= now, orElse: () => taken.last);
          final at = places.containsKey(_chosen) ? _chosen! : rest;
          final named = places[at]!;
          final when =
              '${named.first.says.characters.first.toUpperCase()}'
              '${named.first.says.characters.skip(1)}';
          // Under another answer, days that all have passed are not read as how late the whole is.
          final isLast = !widget.leads && !places.containsKey(_chosen) && at < now;
          final high = places.values.fold(1, (most, one) => math.max(most, one.length));

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Semantics(
                liveRegion: _chosen != null,
                child:
                    widget.tells?.call(context, named) ??
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          // As the first word of the piece, it begins as a sentence does.
                          isLast
                              ? Strings.of(context)('kit.lastDue', {'when': named.first.says})
                              : when,
                          style: widget.leads ? FigureSize.high.words(context) : type.titleSmall,
                        ),
                        Text(
                          [
                            for (final one in named)
                              // Days that are drawn at one place each say their own where they differ.
                              one.days == named.first.days
                                  ? one.name
                                  : '${one.name}${isRight ? '،' : ','} ${one.says}',
                          ].join('\n'),
                          // Two that share a place, and one of them over two lines, are read to their end.
                          maxLines: 3,
                          overflow: TextOverflow.ellipsis,
                          style: widget.leads ? type.bodyMedium : type.bodySmall,
                        ),
                      ],
                    ),
              ),
              Finger(
                count: count,
                chosen: at,
                onChoose: (place) => setState(
                  () => _chosen = taken.reduce(
                    (near, one) => (one - place).abs() < (near - place).abs() ? one : near,
                  ),
                ),
                child: CustomPaint(
                  painter: _Beads(
                    context,
                    {
                      for (final MapEntry(:key, :value) in places.entries)
                        key: value.map((one) => one.days).toList(),
                    },
                    count: count,
                    now: now,
                    chosen: _chosen == null ? null : at,
                    today: widget.today,
                  ),
                  size: Size(
                    double.infinity,
                    30 +
                        math.min(high, 7) * _Beads.step +
                        MediaQuery.textScalerOf(context).scale(6),
                  ),
                ),
              ),
              Directionality(
                textDirection: TextDirection.ltr,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    for (final words in [from < 0 ? widget.starts(from) : '', widget.ends(to)])
                      Text(
                        words,
                        textDirection: way,
                        style: type.labelSmall?.copyWith(color: context.shades.text2),
                      ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _Beads extends Painted {
  _Beads(
    super.context,
    this.places, {
    required this.count,
    required this.now,
    required this.chosen,
    required this.today,
  });

  static const step = 13.0;

  /// The days of those that stand at each place, from the foot up.
  final Map<int, List<int>> places;
  final int count;
  final int now;
  final int? chosen;
  final String today;

  @override
  List<Object?> get drawn => [
    for (final MapEntry(:key, :value) in places.entries) ...[key, ...value],
    count,
    now,
    chosen,
    today,
  ];

  @override
  void paint(Canvas canvas, Size size) {
    final wide = size.width / count;
    double middle(int place) => (place + 0.5) * wide;
    final foot = size.height - 5;
    const high = 5.0;
    void line(double from, double to, Color color) => canvas.drawRRect(
      RRect.fromLTRBR(from, foot - high, to, foot, const Radius.circular(high / 2)),
      Paint()..color = color,
    );
    final lit = middle(now);
    line(0, size.width, shades.text.withValues(alpha: 0.14));
    if (places.keys.any((at) => at < now)) line(middle(0) - 5, lit, hues.coral.deep);

    final free = foot - high - 26;
    for (final MapEntry(key: at, value: days) in places.entries) {
      // Where more stand on each other than there is room for, they move together.
      final apart = math.min(step, free / days.length);
      for (final (index, day) in days.indexed) {
        final hue = day < 0
            ? hues.coral.hue
            : day <= 30
            ? hues.amber.hue
            : hues.mute.hue;
        canvas.drawCircle(
          Offset(middle(at), foot - high - 7 - index * apart),
          5.5,
          Paint()..color = hue.withValues(alpha: chosen == null || chosen == at ? 1 : 0.4),
        );
      }
    }
    bubble(canvas, today, Offset(lit, foot - high / 2), widest: size.width, clear: 24);
  }
}
