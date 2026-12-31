/// What the tower and the day draw: the way of the open work with whoever stands on it, numbers that each open the list
/// they were counted from, and the times that come along the edge of their days.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/dates.dart' show weekdayOf;
import '../../../../models/json.dart' show mapOf;
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/office_time.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show signalColor;
import '../parts/moments.dart' show dayOf;
import '../parts/who.dart';
import 'ops_parts.dart' show toneOfCount;
import 'ops_words.dart';

// ─── The way of the work ───

/// The stations of the work of an office in their order, the hue of each, and which states of an employee stand there.
/// The same table as `lib/workforce/way.js` of the web.
final List<(String, HueStep Function(Spectrum hues), List<String>)> _stations = [
  ('work.queued', (hues) => hues.mute, ['queued']),
  ('work.waiting', (hues) => hues.mute, []),
  ('work.running', (hues) => hues.teal, ['working', 'stopping']),
  ('work.needs_answer', (hues) => hues.amber, ['waiting_answer']),
  ('work.needs_approval', (hues) => hues.amber, ['waiting_approval']),
  ('work.in_review', (hues) => hues.sky, ['reviewing']),
  ('work.stuck', (hues) => hues.coral, ['failed', 'blocked']),
  ('work.done_today', (hues) => hues.teal, ['done']),
];

/// How many pieces of work one disc is, the same at every station.
const _each = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000];

/// Where the open work stands: a line for each station that holds some, a disc a piece, and at its end the employees
/// that stand there now. Nothing is added up here, and a station nobody counted is left out.
class WorkWay extends StatelessWidget {
  const WorkWay(this.counts, {super.key, this.figures = const [], required this.tap});

  /// `counts` of `GET tower`.
  final Json counts;

  /// `figures` of `GET now`; none where that is not open to this reader.
  final List<Json> figures;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final standing = [
      for (final (key, hue, states) in _stations)
        if (countIn(counts, key) case final count?)
          (
            key: key,
            hue: hue,
            count: count,
            who: [
              for (final one in figures)
                if (one['being'] == 'ai' && states.contains(one['state'])) ?Somebody.from(one),
            ],
          ),
    ].where((one) => one.count > 0 || one.who.isNotEmpty).toList();
    if (standing.isEmpty) return const SizedBox.shrink();
    final top = standing.map((one) => one.count).reduce((a, b) => a > b ? a : b);
    final each = _each.firstWhere((n) => top / n <= 30, orElse: () => _each.last);

    return Semantics(
      container: true,
      label: opsSay(strings, 'tower.way'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in standing)
            _Station(
              opsSay(strings, 'tower.station.${one.key}'),
              count: one.count,
              discs: one.count == 0 ? 0 : (one.count / each).round().clamp(1, 60),
              hue: one.hue(context.hues),
              who: one.who,
              onTap: tap(listOfCount(one.key)),
            ),
          if (each > 1)
            Text(strings('workforce.phone.ops.disc', {'n': each}), style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// The open work of several offices, a line for each on one scale: a disc a piece, in the colours of the stations it stands
/// at, so that the office with most of it and the one where it lies wrong are seen before a number is read.
class OfficesWay extends StatelessWidget {
  const OfficesWay(this.offices, {super.key, required this.open});

  /// `offices` of `GET mine/tower` whose numbers are known.
  final List<Json> offices;

  /// Leads to the tower of one.
  final VoidCallback? Function(Json office) open;

  /// The open work whose station the answer over all offices leaves out: what is queued, waits for other work or is under
  /// way. A piece of work stands at one station, so the open ones that stand at none of those told are these.
  static const _rest = 'rest';

  static int _of(Json office, String key) {
    final counts = mapOf(office['counts']);
    if (key != _rest) return countIn(counts, key) ?? 0;
    final open = countIn(counts, 'work.open');
    final told = {
      for (final (key, _, _) in _stations)
        if (key != 'work.done_today') key: countIn(counts, key),
    };
    const ends = ['work.needs_answer', 'work.needs_approval', 'work.in_review', 'work.stuck'];
    if (open == null || ends.any((end) => told[end] == null)) return 0;
    final rest = open - told.values.nonNulls.fold<int>(0, (sum, one) => sum + one);

    return rest > 0 ? rest : 0;
  }

  static String _called(Strings strings, String key) =>
      key == _rest ? opsPhone(strings, 'underWay') : opsSay(strings, 'tower.station.$key');

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stations = [
      for (final one in _stations)
        if (one.$1 != 'work.done_today') one,
      (_rest, (Spectrum hues) => hues.mute, const <String>[]),
    ];
    final top = [
      for (final office in offices) stations.fold(0, (sum, one) => sum + _of(office, one.$1)),
    ].fold(0, (a, b) => a > b ? a : b);
    final each = _each.firstWhere((n) => top / n <= 60, orElse: () => _each.last);
    final standing = [
      for (final one in stations)
        if (offices.any((office) => _of(office, one.$1) > 0)) one,
    ];
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final office in offices)
          MergeSemantics(
            child: InkWell(
              onTap: open(office),
              borderRadius: BorderRadius.circular(Corner.small),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.three,
                  children: [
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        minWidth: MediaQuery.textScalerOf(context).scale(34),
                      ),
                      child: Text(
                        '${_of(office, 'work.open')}',
                        style: FigureSize.high.style(context),
                      ),
                    ),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        spacing: Space.one,
                        children: [
                          Text(
                            isolated(inLanguage(strings, office['name'], office['name_ar']) ?? ''),
                            style: context.type.titleSmall,
                          ),
                          Wrap(
                            spacing: 3,
                            runSpacing: 3,
                            children: [
                              for (final (key, hue, _) in stations)
                                if (_of(office, key) case final count when count > 0)
                                  for (var n = 0; n < (count / each).round().clamp(1, 60); n++)
                                    _Disc(hue(context.hues).hue),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        if (standing.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final (key, hue, _) in standing)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    spacing: 5,
                    children: [
                      _Disc(hue(context.hues).hue),
                      Flexible(child: Text(_called(strings, key), style: small)),
                    ],
                  ),
              ],
            ),
          ),
        if (each > 1) Text(opsPhone(strings, 'disc', {'n': '$each'}), style: small),
      ],
    );
  }
}

class _Disc extends StatelessWidget {
  const _Disc(this.color);

  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    width: 8,
    height: 8,
    decoration: BoxDecoration(color: color, shape: BoxShape.circle),
  );
}

class _Station extends StatelessWidget {
  const _Station(
    this.name, {
    required this.count,
    required this.discs,
    required this.hue,
    required this.who,
    required this.onTap,
  });

  final String name;
  final int count;
  final int discs;
  final HueStep hue;
  final List<Somebody> who;
  final VoidCallback? onTap;

  static const double _face = 28;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Beside a wide window the discs grow with the room they have.
    final disc = MediaQuery.sizeOf(context).width >= Sides.window ? 13.0 : 8.0;
    final few = who.take(who.length > 4 ? 3 : 4).toList();

    return Semantics(
      button: onTap != null,
      label: together(strings, [
        '$name: $count',
        for (final one in who) isolated(one.name(strings)),
      ]),
      onTap: onTap,
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Row(
            spacing: Space.three,
            children: [
              ConstrainedBox(
                constraints: BoxConstraints(minWidth: MediaQuery.textScalerOf(context).scale(30)),
                child: Text('$count', style: FigureSize.head.style(context)),
              ),
              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.one,
                  children: [
                    Text(
                      name,
                      style: context.type.bodySmall?.copyWith(
                        color: context.shades.text2,
                        height: 1.3,
                      ),
                    ),
                    if (discs > 0)
                      Wrap(
                        spacing: 3,
                        runSpacing: 3,
                        children: [
                          for (var n = 0; n < discs; n++)
                            Container(
                              width: disc,
                              height: disc,
                              decoration: BoxDecoration(color: hue.hue, shape: BoxShape.circle),
                            ),
                        ],
                      ),
                  ],
                ),
              ),
              if (few.isNotEmpty)
                SizedBox(
                  width: _face + (few.length - 1) * _face * 0.72,
                  height: _face,
                  child: Stack(
                    clipBehavior: Clip.none,
                    children: [
                      for (final (at, one) in few.indexed)
                        PositionedDirectional(
                          start: at * _face * 0.72,
                          child: WhoFace(one, size: _face, isMarked: false),
                        ),
                    ],
                  ),
                ),
              if (who.length > few.length)
                Text(
                  '+${who.length - few.length}',
                  textDirection: TextDirection.ltr,
                  style: context.type.bodySmall,
                ),
            ],
          ),
        ),
      ),
    );
  }
}

// ─── Numbers that lead to their lists ───

/// Numbers of one matter beside each other, each over what it counts and each the way to its list.
class CountGrid extends StatelessWidget {
  const CountGrid(this.keys, this.counts, {super.key, required this.tap, this.isToned = false});

  final List<String> keys;
  final Json counts;
  final Tap tap;

  /// What is wrong or late stands in its colour, on a ground that has not said so itself.
  final bool isToned;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final strings = Strings.of(context);
      final least = MediaQuery.textScalerOf(context).scale(128);
      final across = keys.length == 1 ? 1 : (room.maxWidth / least).floor().clamp(1, 4);
      final wide = (room.maxWidth - (across - 1) * Space.three) / across;

      return Wrap(
        spacing: Space.three,
        runSpacing: Space.two,
        children: [
          for (final key in keys)
            if (countIn(counts, key) case final count?)
              SizedBox(
                width: wide,
                child: MergeSemantics(
                  child: InkWell(
                    onTap: tap(listOfCount(key)),
                    borderRadius: BorderRadius.circular(Corner.small),
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(minHeight: 56),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            '$count',
                            style: FigureSize.high
                                .style(context)
                                .copyWith(
                                  color: isToned && count > 0
                                      ? signalColor(context, toneOfCount(key) ?? Signal.none)
                                      : null,
                                ),
                          ),
                          Text(
                            atStart(countWords(strings, key, count)),
                            style: context.type.bodyMedium,
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
        ],
      );
    },
  );
}

// ─── Since when it lies ───

/// How long each of several things has waited: the days from the first of them to now run from left to right, and on every
/// day stands a disc for each that began to wait on it. Where the days are too many for a column each, one column holds
/// several of them.
class WaitsSince extends StatelessWidget {
  const WaitsSince(
    this.since, {
    super.key,
    required this.now,
    required this.starts,
    required this.hue,
  });

  /// In their order, the oldest first.
  final List<DateTime> since;
  final DateTime now;

  /// The first day, in words.
  final String starts;
  final HueStep hue;

  static const double _gap = 3;

  @override
  Widget build(BuildContext context) {
    final small = context.type.bodySmall?.copyWith(color: context.shades.text3);
    // The days are those of the office.
    final clock = OfficeTime.of(context);
    final first = clock.there(since.first);
    int at(DateTime day) =>
        DateTime(
          day.year,
          day.month,
          day.day,
        ).difference(DateTime.utc(first.year, first.month, first.day)).inHours ~/
        24;
    final days = at(clock.there(now)) + 1;

    return LayoutBuilder(
      builder: (context, room) {
        final most = (room.maxWidth / (12 + _gap)).floor().clamp(4, 31);
        final perColumn = (days / most).ceil();
        final columns = (days / perColumn).ceil();
        final heights = List.filled(columns, 0);
        for (final one in since) {
          heights[(at(clock.there(one)) ~/ perColumn).clamp(0, columns - 1)]++;
        }
        final top = heights.reduce((a, b) => a > b ? a : b);
        final each = _each.firstWhere((n) => top / n <= 12, orElse: () => _each.last);
        final wide = ((room.maxWidth - (columns - 1) * _gap) / columns).clamp(4.0, 12.0);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              textDirection: TextDirection.ltr,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (final count in heights)
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      spacing: _gap,
                      children: [
                        for (
                          var n = 0;
                          n < (count == 0 ? 0 : (count / each).round().clamp(1, 12));
                          n++
                        )
                          Container(
                            width: wide,
                            height: wide,
                            decoration: BoxDecoration(color: hue.hue, shape: BoxShape.circle),
                          ),
                        Container(
                          height: 3,
                          margin: const EdgeInsets.symmetric(horizontal: 1),
                          decoration: BoxDecoration(
                            color: count > 0 ? hue.hue : context.shades.edge,
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
            Row(
              textDirection: TextDirection.ltr,
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              spacing: Space.three,
              children: [
                Flexible(child: Text(starts, style: small)),
                Flexible(child: Text(Strings.of(context)('legal.when.today'), style: small)),
              ],
            ),
            if (each > 1) Text(opsPhone(Strings.of(context), 'disc', {'n': '$each'}), style: small),
          ],
        );
      },
    );
  }
}

// ─── Until when it is due ───

/// Open work by the day it is due, from left to right: a disc a piece over its day, what is past its day in coral, and today
/// marked under them.
class DueWay extends StatelessWidget {
  const DueWay(this.days, {super.key, required this.today});

  /// The day of each piece that has one, `2026-12-31`, in any order.
  final List<String> days;
  final String today;

  static const double _gap = 3;

  /// The least between two days written beside each other.
  static const double _apart = Space.two;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final sorted = [...days, today]..sort();
    DateTime at(String day) => DateTime.parse('${day}T00:00:00Z');
    int between(String from, String to) => at(to).difference(at(from)).inDays;
    final (first, last) = (sorted.first, sorted.last);

    return LayoutBuilder(
      builder: (context, room) {
        final most = (room.maxWidth / (11 + _gap)).floor().clamp(5, 45);
        final perColumn = ((between(first, last) + 1) / most).ceil();
        // Today begins a column of its own, so that nothing late stands beside what is not.
        final before = (between(first, today) / perColumn).ceil();
        final columns = before + between(today, last) ~/ perColumn + 1;
        int column(String day) => day.compareTo(today) < 0
            ? before - 1 - (between(day, today) - 1) ~/ perColumn
            : before + between(today, day) ~/ perColumn;
        final heights = List.filled(columns, 0);
        for (final day in days) {
          heights[column(day)]++;
        }
        final top = heights.reduce((a, b) => a > b ? a : b);
        final each = _each.firstWhere((n) => top / n <= 10, orElse: () => _each.last);
        final wide = ((room.maxWidth - (columns - 1) * _gap) / columns).clamp(4.0, 13.0);
        final where = columns == 1 ? 0.0 : before / (columns - 1);
        final (from, to) = (dayOf(context, first), dayOf(context, last));
        final now = strings('legal.when.today');
        final (hasFirst, hasLast) = (where > 0.3, where < 0.7 && last != today);
        double wideOf(String words) {
          final written = TextPainter(
            text: TextSpan(text: words, style: small),
            textDirection: Directionality.of(context),
            textScaler: MediaQuery.textScalerOf(context),
          )..layout();
          final width = written.width;
          written.dispose();

          return width;
        }

        double stand(String words) => (room.maxWidth - wideOf(words)) * where;
        final marked = Align(
          alignment: Alignment(where * 2 - 1, -1),
          child: Text(now, style: small?.copyWith(color: context.shades.text)),
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              textDirection: TextDirection.ltr,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                for (final (index, count) in heights.indexed)
                  Expanded(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      spacing: _gap,
                      children: [
                        for (
                          var n = 0;
                          n < (count == 0 ? 0 : (count / each).round().clamp(1, 10));
                          n++
                        )
                          Container(
                            width: wide,
                            height: wide,
                            decoration: BoxDecoration(
                              color: index < before ? context.hues.coral.hue : context.hues.sky.hue,
                              shape: BoxShape.circle,
                            ),
                          ),
                        Container(
                          height: index == before ? 7 : 3,
                          margin: const EdgeInsets.symmetric(horizontal: 1),
                          decoration: BoxDecoration(
                            color: index == before ? context.shades.text : context.shades.edge,
                            borderRadius: BorderRadius.circular(2),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
            // The two ends stand beside today where all of them have room, and under it with large letters.
            if (stand(now) - _apart >= (hasFirst ? wideOf(from) : 0) &&
                stand(now) + wideOf(now) + _apart <= room.maxWidth - (hasLast ? wideOf(to) : 0))
              Stack(
                children: [
                  if (hasFirst)
                    Align(
                      alignment: Alignment.topLeft,
                      child: Text(from, style: small),
                    ),
                  marked,
                  if (hasLast)
                    Align(
                      alignment: Alignment.topRight,
                      child: Text(to, style: small),
                    ),
                ],
              )
            else ...[
              marked,
              Row(
                textDirection: TextDirection.ltr,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  if (first != today) Text(from, style: small) else const SizedBox.shrink(),
                  if (last != today) Text(to, style: small),
                ],
              ),
            ],
            if (each > 1) Text(opsPhone(strings, 'disc', {'n': '$each'}), style: small),
          ],
        );
      },
    );
  }
}

// ─── What comes, day by day ───

/// Times in their order: the number of a day once, over its weekday, and beside it everything that comes on it by its
/// hour, with the face of whoever does it.
class TimesAhead extends StatelessWidget {
  const TimesAhead(this.times, {super.key, required this.tap, this.today, this.isOfOneDay = false});

  /// `[{schedule, names, who, at, there}]`.
  final List<Json> times;
  final Tap tap;

  /// The day of the office as it is now, `2026-12-31`.
  final String? today;

  /// Their day stands over them already.
  final bool isOfOneDay;

  static String _dayOf(Json time) => '${time['there'] ?? time['at']}'.substring(0, 10);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? before;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final time in times)
          Builder(
            builder: (context) {
              final day = _dayOf(time);
              final isFirst = day != before;
              before = day;
              final who = Somebody.from(time['who']);

              return Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (!isOfOneDay)
                    SizedBox(
                      width: MediaQuery.textScalerOf(context).scale(52),
                      child: isFirst ? DayEdge(day, isToday: day == today) : null,
                    ),
                  Expanded(
                    child: EntryRow(
                      name: scheduleCalled(strings, time),
                      about: together(strings, [
                        hourThere(context, time),
                        who == null
                            ? opsSay(strings, 'coming.summary')
                            : isolated(who.name(strings)),
                      ]),
                      lead: who == null
                          ? const SignMark(Signs.calendar)
                          : WhoFace(who, size: 36, isMarked: false),
                      onTap: tap('/workforce/schedules/${time['schedule']}'),
                    ),
                  ),
                ],
              );
            },
          ),
      ],
    );
  }
}

/// The number of a day over its weekday, at the edge of what falls on it. It is heard as the date it is.
class DayEdge extends StatelessWidget {
  const DayEdge(this.day, {super.key, this.isToday = false});

  final String day;
  final bool isToday;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Semantics(
      label: formatsOf(context).date(day),
      excludeSemantics: true,
      child: Padding(
        padding: const EdgeInsets.only(top: Space.two),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${int.parse(day.substring(8))}', style: FigureSize.head.style(context)),
            Text(
              isToday
                  ? strings('legal.when.today')
                  : weekdayOf(day, strings.locale.languageCode, short: true),
              style: context.type.bodySmall?.copyWith(
                color: isToday ? context.shades.text : context.shades.text2,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
