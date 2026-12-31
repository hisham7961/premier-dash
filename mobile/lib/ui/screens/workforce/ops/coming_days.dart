/// The days ahead as columns, a disc for each time that comes on one, from left to right. The day that is pressed is told
/// beside them, hour by hour.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/dates.dart' show weekdayOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../academy/led_list.dart' show LedPair;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../parts/who.dart';
import 'ops_words.dart';

class ComingDays extends StatefulWidget {
  const ComingDays(
    this.ops, {
    super.key,
    required this.days,
    required this.onDays,
    required this.tap,
  });

  final OpsRepository ops;

  /// How far ahead: 7 or 14.
  final int days;
  final void Function(int days) onDays;
  final Tap tap;

  @override
  State<ComingDays> createState() => _ComingDaysState();
}

class _ComingDaysState extends State<ComingDays> {
  /// The day that was pressed. Null as long as the first on which something comes is told.
  String? _day;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(widget.days),
    called: opsSay(Strings.of(context), 'coming.title'),
    rows: 7,
    panel: true,
    load: () => widget.ops.coming(widget.days),
    builder: (context, answer) {
      final (times, meta) = (rowsOf(answer['data']), mapOf(answer['meta']));
      final until = DateTime.tryParse('${'${meta['until']}'.split('T').first}T00:00:00Z');
      // The days are those of the office. The last of them ends where the answer does.
      final days = [
        if (until != null)
          for (var back = widget.days; back > 0; back--)
            isoDayOf(until.subtract(Duration(days: back))),
      ];
      final by = {
        for (final day in days)
          day: [
            for (final time in times)
              if ('${time['day']}'.startsWith(day)) time,
          ],
      };
      final told = by.containsKey(_day)
          ? _day
          : days.where((day) => by[day]!.isNotEmpty).firstOrNull;
      Widget lead(Cuts? grip) => _Ahead(
        by,
        chosen: told,
        far: widget.days,
        onFar: widget.onDays,
        onDay: (day) => setState(() => _day = day),
        meta: meta,
        isEmpty: times.isEmpty,
        grip: grip,
      );

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          OldNote(answer),
          if (told == null)
            lead(null)
          else
            LedPair(
              isBeside: true,
              above: lead,
              below: (grip) => _OneDay(told, by[told]!, tap: widget.tap, grip: grip),
            ),
        ],
      );
    },
  );
}

class _Ahead extends StatelessWidget {
  const _Ahead(
    this.by, {
    required this.chosen,
    required this.far,
    required this.onFar,
    required this.onDay,
    required this.meta,
    required this.isEmpty,
    this.grip,
  });

  final Map<String, List<Json>> by;
  final String? chosen;
  final int far;
  final void Function(int days) onFar;
  final void Function(String day) onDay;
  final Json meta;
  final bool isEmpty;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: opsSay(Strings.of(context), 'coming.title'),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => opsSay(strings, 'coming.$key');
        final days = by.keys.toList();
        final top = by.values.fold(1, (most, some) => some.length > most ? some.length : most);
        final notes = Text(
          [
            opsSay(strings, 'schedules.clock', {'clock': clockName(strings, meta['clock'])}),
            if (meta['is_all'] == false) t('cut'),
          ].join(' '),
          style: context.type.bodySmall,
        );

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            CenterTabs(
              tabs: [
                for (final days in const [7, 14]) ('$days', t('days.$days')),
              ],
              value: '$far',
              onChanged: (days) => onFar(int.parse(days)),
            ),
            if (isEmpty) ProseText(t('nothing'), style: context.type.titleMedium),
            // Seven beside each other have no room for letters much larger than these.
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.2,
              child: Column(
                spacing: Space.three,
                children: [
                  for (var from = 0; from < days.length; from += 7)
                    Directionality(
                      textDirection: TextDirection.ltr,
                      child: IntrinsicHeight(
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 3,
                          children: [
                            for (final day in days.skip(from).take(7))
                              Expanded(
                                child: _DayColumn(
                                  day,
                                  by[day]!,
                                  way: Directionality.of(context),
                                  top: top,
                                  isChosen: day == chosen,
                                  onTap: () => onDay(day),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ),
            if (grip case final cut?) AboveGrip(cut, child: notes) else notes,
          ],
        );
      },
    ),
  );
}

/// A day: how many times come on it, a disc for each, over its number and its name.
class _DayColumn extends StatelessWidget {
  const _DayColumn(
    this.day,
    this.times, {
    required this.way,
    required this.top,
    required this.isChosen,
    required this.onTap,
  });

  final String day;
  final List<Json> times;
  final TextDirection way;

  /// The most on any of these days.
  final int top;
  final bool isChosen;
  final VoidCallback onTap;

  static const double _disc = 9;

  /// Two discs beside each other, and no more than these over each other.
  static const _most = 12;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final some = times.length;
    final each = (top / (_most * 2)).ceil().clamp(1, 1000);
    final isTwo = top > 6;
    final sky = context.hues.sky;
    final ink = isChosen ? sky.on : (some == 0 ? context.shades.text3 : context.shades.text);
    final weekday = weekdayOf(day, strings.locale.languageCode, short: true);

    return Semantics(
      button: true,
      selected: isChosen,
      label: [
        longDay(strings, day),
        some == 0 ? opsSay(strings, 'coming.none') : '$some',
      ].join(': '),
      onTap: onTap,
      excludeSemantics: true,
      child: Material(
        type: isChosen ? MaterialType.canvas : MaterialType.transparency,
        color: isChosen ? sky.hue : null,
        borderRadius: BorderRadius.circular(Corner.small),
        child: InkWell(
          key: ValueKey('day:$day'),
          borderRadius: BorderRadius.circular(Corner.small),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                Text(
                  some == 0 ? '' : '$some',
                  style: context.type.labelMedium?.copyWith(color: ink),
                ),
                const SizedBox(height: Space.one),
                Container(
                  width: isTwo ? _disc * 2 + 3 : _disc,
                  height: ((top / each).ceil() / (isTwo ? 2 : 1)).ceil() * (_disc + 3),
                  alignment: Alignment.bottomCenter,
                  child: Wrap(
                    spacing: 3,
                    runSpacing: 3,
                    verticalDirection: VerticalDirection.up,
                    children: [
                      for (var n = 0; n < (some / each).ceil(); n++)
                        Container(
                          width: _disc,
                          height: _disc,
                          decoration: bead(context, isChosen ? sky.on : sky.hue),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: Space.two),
                Text(
                  '${int.parse(day.substring(8))}',
                  style: FigureSize.head.style(context).copyWith(color: ink),
                ),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  child: Text(
                    day == todayThere(context) ? opsSay(strings, 'day.today') : weekday,
                    textDirection: way,
                    style: context.type.bodySmall?.copyWith(color: ink),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Everything that comes on one day, each hour once as a figure over those who begin then.
class _OneDay extends StatelessWidget {
  const _OneDay(this.day, this.times, {required this.tap, this.grip});

  final String day;
  final List<Json> times;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: times.isEmpty ? null : (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final hours = <String, List<Json>>{};
        for (final time in times) {
          (hours[hourThere(context, time)] ??= []).add(time);
        }
        final title = Headline(longDay(strings, day));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            if (times.isEmpty)
              ProseText(opsSay(strings, 'coming.none'), style: context.type.bodyMedium),
            for (final MapEntry(key: hour, value: some) in hours.entries) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Text(hour, style: FigureSize.high.style(context)),
              ),
              for (final time in some)
                EntryRow(
                  name: scheduleCalled(strings, time),
                  about: switch (Somebody.from(time['who'])) {
                    final who? => isolated(who.name(strings)),
                    null => opsSay(strings, 'coming.summary'),
                  },
                  lead: switch (Somebody.from(time['who'])) {
                    final who? => WhoFace(who, size: 36, isMarked: false),
                    null => const SignMark(Signs.calendar, size: 36),
                  },
                  onTap: tap('/workforce/schedules/${time['schedule']}'),
                ),
            ],
          ],
        );
      },
    ),
  );
}
