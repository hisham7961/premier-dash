/// What comes by itself in an office, on the day it comes on: each hour with the faces of those who have something then,
/// from left to right, and over it the hour that comes next or the one that has come and was not begun.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/states.dart';
import '../parts/who.dart';
import 'ops_words.dart';

/// Where the middle of each of [minutes] stands on a line of [room], for things of these [widths]: in their order, half
/// by their distance and half evenly, and never nearer to each other than what stands on them has room for. The same as
/// `lib/workforce/alongTheDay.js` of the web.
List<double> placesOf(List<int> minutes, List<double> widths, double room) {
  if (minutes.length < 2) return [for (final _ in minutes) room / 2];
  final first = widths.first / 2;
  final needed = [for (var n = 1; n < widths.length; n++) (widths[n - 1] + widths[n]) / 2];
  final spare = (room - first - widths.last / 2 - needed.fold(0.0, (sum, one) => sum + one)).clamp(
    0.0,
    double.infinity,
  );
  final whole = minutes.last - minutes.first;
  final places = [first];
  for (final (n, need) in needed.indexed) {
    final share = (minutes[n + 1] - minutes[n]) / whole;
    places.add(places.last + need + spare * (share * 0.5 + 0.5 / needed.length));
  }

  return places;
}

int _minutesOf(String hour) => switch (hour.split(':')) {
  [final hours, final minutes] => (int.tryParse(hours) ?? 0) * 60 + (int.tryParse(minutes) ?? 0),
  _ => 0,
};

/// What sets a schedule apart from one that runs as it should. Null for the usual one.
(StateOf, String)? apartOf(Json one) => switch ((standsAs(one), mapOf(one['last'])['came_to'])) {
  ('on', 'missed') => (StateOf.turn, 'missed'),
  ('on', 'refused') => (StateOf.turn, 'refused'),
  ('on', _) => null,
  (final stands, _) => (StateOf.schedule, stands),
};

HueStep _hueApart(Spectrum hues, (StateOf, String) apart) => switch (apart.$2) {
  'missed' || 'refused' || 'stopped' => hues.coral,
  'paused' => hues.amber,
  'proposed' => hues.sky,
  _ => hues.mute,
};

/// An hour as the figure, what it is over it and its day under it.
class HourThatComes extends StatelessWidget {
  const HourThatComes(
    this.one, {
    super.key,
    required this.says,
    this.size = FigureSize.lead,
    this.ink,
  });

  /// A schedule with `next_there`.
  final Json one;
  final String says;
  final FigureSize size;
  final Color? ink;

  @override
  Widget build(BuildContext context) {
    final there = '${one['next_there']}';

    return MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(says, style: context.type.bodySmall?.copyWith(color: ink)),
          Text(
            isolated(there.substring(11, 16)),
            style: size
                .style(context)
                .copyWith(color: size == FigureSize.lead ? null : context.shades.text2),
          ),
          Text(nextDaySaid(context, there), style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// `Today`, or the day with its name.
String nextDaySaid(BuildContext context, String there) {
  final strings = Strings.of(context);
  final day = there.substring(0, 10);

  return day == todayThere(context)
      ? opsSay(strings, 'day.today')
      : together(strings, [
          opsSay(strings, 'every.names.${DateTime.parse('${day}T00:00:00Z').weekday}'),
          isolated(formatsOf(context).dateShort(day)),
        ]);
}

/// The hours of a day with a face for each schedule. Pressed, an hour tells who has something then and what.
class HoursOfDay extends StatelessWidget {
  const HoursOfDay(this.schedules, {super.key, required this.onHour});

  /// Lines of `GET schedules`.
  final List<Json> schedules;
  final void Function(String hour, List<Json> some) onHour;

  static const double _cell = 37;
  static const double _face = 32;
  static const double _least = 46;

  /// More than these at one hour are a number.
  static const _most = 15;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final hours = <String, List<Json>>{};
    for (final one in schedules) {
      (hours['${one['at']}'] ??= []).add(one);
    }
    final all = hours.keys.toList()..sort();
    if (all.isEmpty) return const SizedBox.shrink();
    int many(String hour) => hours[hour]!.length.clamp(1, _most);
    String heard(String hour) => [
      isolated(hour),
      for (final one in hours[hour]!)
        together(strings, [
          scheduleCalled(strings, one),
          if (apartOf(one) case (final of, final state)) stateWord(strings, of, state),
        ]),
    ].join('. ');
    Widget pressed(String hour, Widget child) => Semantics(
      button: true,
      label: heard(hour),
      onTap: () => onHour(hour, hours[hour]!),
      excludeSemantics: true,
      child: InkWell(
        key: ValueKey('hour:$hour'),
        borderRadius: BorderRadius.circular(Corner.small),
        onTap: () => onHour(hour, hours[hour]!),
        child: child,
      ),
    );
    List<Widget> faces(String hour) {
      final some = hours[hour]!;
      final isCut = some.length > _most;

      return [
        for (final one in some.take(isCut ? _most - 1 : _most)) _FaceAt(one, size: _face),
        if (isCut)
          SizedBox.square(
            dimension: _face,
            child: Center(
              child: Text(
                isolated('+${some.length - _most + 1}'),
                textScaler: TextScaler.noScaling,
                style: context.type.labelMedium,
              ),
            ),
          ),
      ];
    }

    return LayoutBuilder(
      builder: (context, room) {
        final least = MediaQuery.textScalerOf(context).scale(_least);
        // As low as the width allows: three faces over each other, up to five.
        var high = 3;
        List<double> widths() => [
          for (final hour in all)
            ((many(hour) / high).ceil() * _cell).clamp(least, double.infinity).toDouble(),
        ];
        bool fits() => widths().fold(0.0, (sum, one) => sum + one) <= room.maxWidth;
        while (!fits() && high < 5) {
          high++;
        }

        if (!fits()) {
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final hour in all)
                pressed(
                  hour,
                  ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: 48),
                    child: Row(
                      spacing: Space.three,
                      children: [
                        Text(isolated(hour), style: FigureSize.row.style(context)),
                        Expanded(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(vertical: Space.one),
                            child: Wrap(spacing: 5, runSpacing: 5, children: faces(hour)),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          );
        }

        final wide = widths();
        final places = placesOf([for (final hour in all) _minutesOf(hour)], wide, room.maxWidth);
        final top = [for (final hour in all) many(hour)].fold(1, (a, b) => a > b ? a : b);
        final stack = top.clamp(1, high) * _cell;
        final label = MediaQuery.textScalerOf(context).scale(TypeStep.zero) * 1.7;

        return SizedBox(
          height: stack + 18 + label,
          child: Stack(
            children: [
              PositionedDirectional(
                start: 0,
                end: 0,
                top: stack + 7,
                child: Container(height: 2, color: context.shades.edge),
              ),
              for (final (at, hour) in all.indexed)
                Positioned(
                  left: places[at] - wide[at] / 2,
                  width: wide[at],
                  top: 0,
                  bottom: 0,
                  child: pressed(
                    hour,
                    Column(
                      children: [
                        SizedBox(
                          height: stack,
                          child: Align(
                            alignment: Alignment.bottomCenter,
                            child: SizedBox(
                              width: (many(hour) / high).ceil() * _cell,
                              child: Wrap(
                                alignment: WrapAlignment.center,
                                spacing: _cell - _face,
                                runSpacing: _cell - _face,
                                // From the ground up: what is short of a whole row stands on top.
                                verticalDirection: VerticalDirection.up,
                                children: faces(hour),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: 4),
                        Container(
                          width: 8,
                          height: 8,
                          decoration: bead(context, context.hues.sky.hue),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          isolated(hour),
                          softWrap: false,
                          style: context.type.labelMedium?.copyWith(
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }
}

/// What the marks at the faces say, for those that are there.
class ApartKey extends StatelessWidget {
  const ApartKey(this.schedules, {super.key});

  final List<Json> schedules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final apart = {for (final one in schedules) ?apartOf(one)};

    return ExcludeSemantics(
      child: Wrap(
        spacing: Space.three,
        runSpacing: Space.one,
        children: [
          for (final one in apart)
            Row(
              mainAxisSize: MainAxisSize.min,
              spacing: Space.one + 2,
              children: [
                _Apart(one, size: 16),
                Flexible(
                  child: Text(stateWord(strings, one.$1, one.$2), style: context.type.bodySmall),
                ),
              ],
            ),
        ],
      ),
    );
  }
}

class _Apart extends StatelessWidget {
  const _Apart(this.apart, {required this.size});

  final (StateOf, String) apart;
  final double size;

  @override
  Widget build(BuildContext context) {
    final hue = _hueApart(context.hues, apart);

    return Container(
      width: size,
      height: size,
      decoration: bead(context, hue.hue),
      child: Icon(stateLook(apart.$1, apart.$2).$2, size: size * 0.72, color: hue.on),
    );
  }
}

class _FaceAt extends StatelessWidget {
  const _FaceAt(this.one, {required this.size});

  final Json one;
  final double size;

  @override
  Widget build(BuildContext context) {
    final who = Somebody.from(one['who'] ?? one['for']);
    final apart = apartOf(one);
    final isIdle = standsAs(one) != 'on';

    return SizedBox.square(
      dimension: size,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Opacity(
            opacity: isIdle ? 0.5 : 1,
            child: who == null
                ? SignMark(Signs.calendar, size: size)
                : WhoFace(who, size: size, isMarked: false),
          ),
          if (apart != null)
            PositionedDirectional(top: -4, end: -4, child: _Apart(apart, size: 15)),
        ],
      ),
    );
  }
}
