/// The events that were read as dots over their days: how many, how grave each of them is, and whether something came of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import 'hub_parts.dart';

/// The hue of how grave an event is.
HueStep Function(Spectrum hues) hueOfSeverity(Object? severity) => switch (codeOf(severity)) {
  'critical' => (hues) => hues.coral,
  'warning' => (hues) => hues.amber,
  'notice' => (hues) => hues.sky,
  _ => (hues) => hues.mute,
};

/// Nothing came of it yet, or somebody has to help.
bool isUnsettled(Json event) => rowsOf(event['turns']).any(
  (turn) => const {'waiting', 'working', 'held_back', 'set_aside'}.contains(codeOf(turn['state'])),
);

/// The events of one day, in the order they stand in.
typedef EventsOfDay = ({String day, String iso, List<Json> events});

/// [events] under their days, by the clock of the business. [at] names the moment each of them has.
List<EventsOfDay> byDay(BuildContext context, List<Json> events, {String at = 'occurred_at'}) {
  final formats = formatsOf(context);
  final days = <String, List<Json>>{};
  for (final one in events) {
    (days[formats.dayInList('${one[at]}')] ??= []).add(one);
  }

  return [
    for (final MapEntry(key: day, value: all) in days.entries)
      (day: day, iso: '${all.first[at]}', events: all),
  ];
}

/// What more than half of [all] say, and a list says once at its foot. Null where they differ.
String? usualOf(Iterable<String> all) {
  final counts = <String, int>{};
  for (final one in all) {
    counts[one] = (counts[one] ?? 0) + 1;
  }

  return counts.entries
      .where((one) => one.value > 1 && one.value * 2 > all.length)
      .firstOrNull
      ?.key;
}

/// What came, in one piece: each day over its rows, and at the foot what most of the rows agree on.
class RowsByDay extends StatelessWidget {
  const RowsByDay(
    this.all, {
    super.key,
    required this.row,
    required this.usual,
    this.line,
    this.title,
    this.at = 'occurred_at',
  });

  final List<Json> all;
  final Widget Function(Json one) row;

  /// What is agreed on, each with its label. One without a value is left out.
  final List<(String label, String? value)> usual;

  /// What the list is narrowed by, and how many it holds.
  final Widget? line;

  /// What the list is called, where the page does not say it.
  final String? title;

  /// The name of the moment each of them has.
  final String at;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final said = [
      for (final (label, value) in usual)
        if (value != null) strings('enterprise.ground.usualRow', {'label': label, 'value': value}),
    ];

    return Tile(
      title: title,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ?line,
            for (final day in byDay(context, all, at: at)) ...[
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: Text(
                  day.day,
                  style: context.type.labelMedium?.copyWith(color: context.shades.text2),
                ),
              ),
              for (final one in day.events) row(one),
            ],
            if (said.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Text(said.join('\n'), style: context.type.bodySmall),
              ),
          ],
        ),
      ),
    );
  }
}

/// A column of dots for each day on which something happened, the latest at the right. The finger reads whose they were.
class EventDays extends StatefulWidget {
  const EventDays(this.events, {super.key, this.onDay, this.notes, this.grip});

  /// The latest first, as they are read.
  final List<Json> events;

  /// Keeps to the events of one day. Null where the list is of one day already.
  final ValueChanged<String>? onDay;

  /// Between the drawing and what the finger reads.
  final Widget? notes;

  /// What the finger reads stands beside the corner that is taken out for the next piece.
  final Cuts? grip;

  @override
  State<EventDays> createState() => _EventDaysState();
}

class _EventDaysState extends State<EventDays> {
  static const double _high = 104;
  static const _grave = ['critical', 'warning', 'notice', 'info'];
  String? _chosen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = byDay(context, widget.events).reversed.toList();
    final found = days.indexWhere((one) => one.day == _chosen);
    final at = found < 0 ? days.length - 1 : found;
    final day = days[at];
    final sources = <String, int>{};
    for (final one in day.events) {
      final name = switch (mapOf(one['source'])['name']) {
        final Object name => isolated('$name'),
        _ => hubSay(strings, 'field.noSource'),
      };
      sources[name] = (sources[name] ?? 0) + 1;
    }
    String many(EventsOfDay one) =>
        strings.plural('enterprise.hub.field.events', one.events.length);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Semantics(
          container: true,
          label: [for (final one in days) '${one.day}: ${many(one)}']
              .join(strings.isArabic ? '، ' : ', '),
          child: ExcludeSemantics(
            child: Finger(
              count: days.length,
              chosen: at,
              onChoose: (to) => setState(() => _chosen = days[to].day),
              child: LayoutBuilder(
                builder: (context, room) => _drawing(context, days, at, room.maxWidth),
              ),
            ),
          ),
        ),
        ?widget.notes,
        AboveGrip(
          widget.grip,
          child: Semantics(
            liveRegion: true,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Wrap(
                  spacing: Space.two,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    Text(day.day, style: context.type.titleSmall),
                    if (widget.onDay case final go? when days.length > 1)
                      WordLink.on(
                        many(day),
                        key: const ValueKey('events.day'),
                        onPressed: () => go(day.iso),
                      )
                    else
                      Text(many(day), style: context.type.bodySmall),
                  ],
                ),
                for (final MapEntry(key: name, value: n) in sources.entries)
                  Text('$name $n', style: context.type.bodySmall),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _drawing(BuildContext context, List<EventsOfDay> days, int at, double wide) {
    final slot = wide / days.length;
    final most = days
        .map((one) => one.events.length)
        .reduce((one, other) => one > other ? one : other);
    // As many beside each other as keep the fullest day under the height, and as large as both leave them.
    var across = 1;
    while ((most / across).ceil() * Space.four > _high && (across + 1) * Space.two <= slot) {
      across += 1;
    }
    final pitch = [
      Space.four.toDouble(),
      slot / across,
      _high / (most / across).ceil(),
    ].reduce((one, other) => one < other ? one : other);
    final isNamed = slot >= Space.six;

    return Row(
      textDirection: TextDirection.ltr,
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        for (final (index, one) in days.indexed)
          Expanded(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one,
              children: [
                SizedBox(
                  width: pitch * (one.events.length < across ? one.events.length : across),
                  child: Wrap(
                    textDirection: TextDirection.ltr,
                    verticalDirection: VerticalDirection.up,
                    children: [
                      for (final event
                          in [...one.events]..sort(
                            (one, other) =>
                                _grave.indexOf(codeOf(one['severity'])) -
                                _grave.indexOf(codeOf(other['severity'])),
                          ))
                        _dot(context, event, pitch),
                    ],
                  ),
                ),
                SizedBox(
                  height: 2,
                  width: slot - Space.one,
                  child: ColoredBox(color: index == at ? context.shades.text : context.shades.line),
                ),
                if (isNamed || days.length == 1)
                  _name(context, one, index == 0 ? null : days[index - 1], isChosen: index == at),
              ],
            ),
          ),
      ],
    );
  }

  /// The number of the day, and its month where another begins.
  Widget _name(
    BuildContext context,
    EventsOfDay one,
    EventsOfDay? before, {
    required bool isChosen,
  }) {
    List<String> parts(EventsOfDay of) => formatsOf(context).dateShort(of.iso).split(' ');
    final now = parts(one);
    final isNew = before == null || parts(before).skip(1).join() != now.skip(1).join();
    final style = context.type.labelSmall?.copyWith(
      color: isChosen ? context.shades.text : context.shades.text2,
    );

    return Column(
      children: [
        Text(now.first, style: style),
        // As high under every day, so that the days stand on one line.
        SizedBox(
          height: MediaQuery.textScalerOf(context).scale(Space.five),
          child: isNew
              ? FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.topCenter,
                  child: Padding(
                    // Two months beside each other are not read as one name.
                    padding: const EdgeInsets.symmetric(horizontal: Space.one),
                    child: Text(now.skip(1).join(' '), style: style, maxLines: 1),
                  ),
                )
              : null,
        ),
      ],
    );
  }

  Widget _dot(BuildContext context, Json event, double pitch) {
    final hue = hueOfSeverity(event['severity'])(context.hues).hue;

    return SizedBox.square(
      dimension: pitch,
      child: Padding(
        padding: EdgeInsets.all(pitch / 8),
        child: DecoratedBox(
          decoration: isUnsettled(event)
              ? bead(context, null, edge: hue, width: 2)
              : bead(context, hue),
        ),
      ),
    );
  }
}
