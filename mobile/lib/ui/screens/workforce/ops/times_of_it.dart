/// The times a schedule came, from the oldest to the latest, up to the one that comes next: whole where the work was begun,
/// lower where that was later than its hour, hatched where nothing came of it. The one that is pressed is told under them, at
/// first the latest.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../parts/faced_row.dart' show usualOf;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import 'hours_of_day.dart' show nextDaySaid;
import 'ops_parts.dart' show CameTo, overGrip;
import 'ops_words.dart';

/// What came of one time. One that was finished and became no work of its own is the summary that was told.
Object? turnOf(Json schedule, Json time) =>
    time['came_to'] ??
    (time['state'] == 'finished' && schedule['does'] == 'day_end' ? 'told' : null);

/// How a time is drawn.
enum _Form {
  whole(1),
  late(0.66),
  out(0.38),
  next(1);

  const _Form(this.high);

  final double high;
}

_Form _formOf(Object? turn) => switch (turn) {
  'given' || 'told' => _Form.whole,
  'made_up' => _Form.late,
  _ => _Form.out,
};

HueStep _hueOf(Spectrum hues, Object? turn) => switch (stateLook(StateOf.turn, turn).$1) {
  Signal.positive => hues.teal,
  Signal.warning => hues.amber,
  Signal.danger => hues.coral,
  _ => hues.mute,
};

class TimesOfIt extends StatefulWidget {
  const TimesOfIt(this.schedule, {super.key, required this.tap, this.grip});

  /// `GET schedules/{id}`, with the times `before`, the latest first.
  final Json schedule;
  final Tap tap;

  /// The corner that is out of the piece it stands at the foot of.
  final Cuts? grip;

  @override
  State<TimesOfIt> createState() => _TimesOfItState();
}

class _TimesOfItState extends State<TimesOfIt> {
  /// The day of the time that is told. Null is the latest.
  String? _chosen;

  static const _high = 84.0;

  /// As narrow as a day may stand, before the letters grow.
  static const _slot = 25.0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = widget.schedule;
    final all = rowsOf(one['before']);
    final next = switch (one['next_there']) {
      final String there when there.length >= 16 => there,
      _ => null,
    };
    final told = all.where((time) => time['slot'] == _chosen).firstOrNull ?? all.first;
    // Of the last time its work is told by name.
    final last = mapOrNull(one['last']);
    final isLast = last != null && last['slot'] == told['slot'];
    final missed = (one['missed_in_a_row'] as num? ?? 0).toInt();

    final ways = isLast && rowsOf(last['ways']).isNotEmpty;
    final isAgain = isLast && missed > 1;
    final tells = <Widget>[
      Text(dayOf(context, told['slot']), style: context.type.titleSmall),
      CameTo(
        {
          ...told,
          'came_to': turnOf(one, told),
          if (isLast) ...{
            'why': told['why'] ?? last['why'],
            'order': last['order'] ?? told['order'],
            'project': last['project'] ?? told['project'],
          },
        },
        tap: widget.tap,
        grip: ways || isAgain ? null : widget.grip,
      ),
      if (ways) WaysOut(last['ways'], tap: widget.tap),
      if (isAgain)
        Text(
          strings.plural('workforce.ops.schedules.missedInARow', missed),
          style: context.type.titleSmall,
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(opsSay(strings, 'schedule.times'), style: context.type.bodySmall),
        LayoutBuilder(
          builder: (context, room) {
            final slot = MediaQuery.textScalerOf(context).scale(_slot);
            final most = math.max(1, room.maxWidth ~/ slot - (next == null ? 0 : 1));
            final times = [...all.take(most)].reversed.toList();

            return _drawn(context, times, told, next);
          },
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: overGrip(ways || isAgain ? widget.grip : null, tells),
        ),
      ],
    );
  }

  Widget _drawn(BuildContext context, List<Json> times, Json told, String? next) {
    final strings = Strings.of(context);
    final hues = context.hues;
    final small = context.type.labelSmall!.copyWith(fontSize: TypeStep.zero);
    final marks = [
      for (final time in times)
        (_formOf(turnOf(widget.schedule, time)), _hueOf(hues, turnOf(widget.schedule, time))),
      if (next != null) (_Form.next, hues.sky),
    ];
    String day(String of) => isolated('${int.tryParse(of.substring(8, 10)) ?? ''}');

    return Directionality(
      // Days run from left to right in both languages.
      textDirection: TextDirection.ltr,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          ExcludeSemantics(
            child: Finger(
              count: marks.length,
              chosen: times.indexOf(told),
              // What comes next is told by the piece beside this one.
              onChoose: (at) {
                if (at < times.length) setState(() => _chosen = '${times[at]['slot']}');
              },
              child: CustomPaint(
                painter: _Times(context, marks, times.indexOf(told)),
                size: const Size(double.infinity, _high),
              ),
            ),
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final time in times)
                Expanded(
                  child: Semantics(
                    button: true,
                    selected: time == told,
                    label: together(strings, [
                      dayOf(context, time['slot']),
                      stateWord(strings, StateOf.turn, turnOf(widget.schedule, time)),
                    ]),
                    onTap: () => setState(() => _chosen = '${time['slot']}'),
                    excludeSemantics: true,
                    child: GestureDetector(
                      behavior: HitTestBehavior.opaque,
                      onTap: () => setState(() => _chosen = '${time['slot']}'),
                      child: Text(
                        day('${time['slot']}'),
                        key: ValueKey('time:${time['slot']}'),
                        textAlign: TextAlign.center,
                        maxLines: 1,
                        softWrap: false,
                        overflow: TextOverflow.visible,
                        style: small.copyWith(
                          color: time == told ? context.shades.text : context.shades.text3,
                        ),
                      ),
                    ),
                  ),
                ),
              if (next != null)
                Expanded(
                  child: Semantics(
                    label: '${opsSay(strings, 'schedules.next')}: ${nextDaySaid(context, next)}',
                    excludeSemantics: true,
                    child: Text(
                      day(next),
                      textAlign: TextAlign.center,
                      maxLines: 1,
                      softWrap: false,
                      overflow: TextOverflow.visible,
                      style: small.copyWith(color: hues.sky.ink),
                    ),
                  ),
                ),
            ],
          ),
          ExcludeSemantics(
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    monthOf(context, '${times.first['slot']}'),
                    textDirection: strings.isArabic ? TextDirection.rtl : TextDirection.ltr,
                    textAlign: TextAlign.left,
                    style: small.copyWith(color: context.shades.text3),
                  ),
                ),
                if (next != null)
                  Text(
                    opsSay(strings, 'schedules.next'),
                    textDirection: strings.isArabic ? TextDirection.rtl : TextDirection.ltr,
                    style: small.copyWith(color: hues.sky.ink),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Times extends Painted {
  _Times(super.context, this.marks, this.chosen);

  final List<(_Form, HueStep)> marks;
  final int chosen;

  @override
  List<Object?> get drawn => [...marks, chosen];

  @override
  void paint(Canvas canvas, Size size) {
    final slot = size.width / marks.length;
    final wide = math.min(slot - 6, 34.0);
    for (final (at, (form, hue)) in marks.indexed) {
      final middle = (at + 0.5) * slot;
      if (at == chosen) {
        canvas.drawRRect(
          RRect.fromRectAndRadius(
            Rect.fromLTRB(middle - wide / 2 - 3, 0, middle + wide / 2 + 3, size.height),
            const Radius.circular(Corner.mark * 2),
          ),
          Paint()..color = hues.mute.hue.withValues(alpha: 0.22),
        );
      }
      final area = RRect.fromRectAndRadius(
        Rect.fromLTRB(
          middle - wide / 2,
          size.height - 4 - (size.height - 8) * form.high,
          middle + wide / 2,
          size.height - 4,
        ),
        const Radius.circular(Corner.mark * 1.5),
      );
      switch (form) {
        case _Form.whole || _Form.late:
          canvas.drawRRect(area, Paint()..color = hue.hue);
        case _Form.out:
          notYet(canvas, area, color: hue.hue);
        case _Form.next:
          canvas.drawRRect(
            area.deflate(0.75),
            Paint()
              ..color = hue.hue
              ..style = PaintingStyle.stroke
              ..strokeWidth = 1.5,
          );
      }
    }
  }
}

/// Every time it came, the latest first. Why most of them came to nothing is said once under them.
class EveryTime extends StatelessWidget {
  const EveryTime(this.schedule, {super.key, required this.tap});

  final Json schedule;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final times = rowsOf(schedule['before']);
    final usual = usualOf([for (final time in times) saidIn(strings, time['why'])]);

    return RowPanel(
      children: [
        FoldRow(
          name: opsSay(strings, 'schedule.all'),
          figureText: '${times.length}',
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final time in times) _row(context, strings, time, usual),
              if (usual != null) ProseText(usual, style: context.type.bodySmall),
            ],
          ),
        ),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json time, String? usual) {
    final turn = turnOf(schedule, time);
    final why = saidIn(strings, time['why']);
    final (signal, sign) = stateLook(StateOf.turn, turn);
    final open = switch ((time['order'], time['project'])) {
      (final int id, _) => tap('/workforce/work/$id'),
      (_, final int id) => tap('/workforce/projects/$id'),
      _ => null,
    };

    return EntryRow(
      name: dayOf(context, time['slot']),
      about: why == usual ? null : why,
      state: NewsMark(
        stateWord(strings, StateOf.turn, turn),
        sign: sign,
        news: switch (signal) {
          Signal.positive => News.good,
          Signal.warning => News.watch,
          Signal.danger => News.critical,
          _ => News.calm,
        },
      ),
      under: open == null
          ? null
          : opsSay(strings, 'schedules.${time['order'] is int ? 'openWork' : 'openProject'}'),
      onTap: open,
      goesOn: open != null,
    );
  }
}
