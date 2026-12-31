/// The meetings of an office among each other: the table of one with a seat for everybody asked in, and the others under
/// the number of their day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../ops/ops_drawings.dart' show DayEdge;
import '../ops/ops_words.dart' show asALine, isoDayOf;
import '../parts/faced_row.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import 'talk_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'meetings.$key', args);

/// When a meeting is or was, and the word that says which of the two.
(String, Object?) whenOf(Json meeting) => switch (meeting['state']) {
  'open' => ('since', meeting['opened_at']),
  'ended' => ('ended', meeting['ended_at']),
  'called_off' || 'declined' => ('closedAt', meeting['ended_at']),
  _ => ('starts', meeting['starts_at']),
};

/// The day of the office a meeting stands under, `2026-12-28`.
String? dayOfMeeting(BuildContext context, Json meeting) =>
    switch (DateTime.tryParse('${whenOf(meeting).$2 ?? ''}')) {
      final at? => isoDayOf(OfficeTime.of(context).there(at)),
      null => null,
    };

/// Who asked for it, and else who called it.
String? calledBy(Strings strings, Json meeting) {
  final (asked, called) = (mapOrNull(meeting['asked_by']), mapOrNull(meeting['called_by']));

  return asked != null
      ? _t(strings, 'askedBy', {'name': calledWho(strings, asked)})
      : called != null
      ? _t(strings, 'calledBy', {'name': calledWho(strings, called)})
      : null;
}

/// How many are asked in, people and employees each for themselves.
String askedIn(Strings strings, Json meeting) => together(strings, [
  for (final (count, key) in [(meeting['persons'], 'people'), (meeting['employees'], 'employees')])
    if (count case final num n when n > 0)
      strings.plural('workforce.talk.meetings.$key', n.toInt()),
]);

String kindOfMeeting(Strings strings, Json meeting) =>
    talkSay(strings, 'meetingKinds.${meeting['kind']}');

/// A seat for everybody who is asked in, round for a colleague and square for an AI employee: whole while the meeting is
/// on or was held, a ring while it is still to come.
class Seats extends StatelessWidget {
  const Seats(this.meeting, {super.key, this.size = 12, this.most = 24});

  final Json meeting;
  final double size;

  /// No more than this; how many there are is said in words beside it.
  final int most;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Wrap(
      spacing: size / 3,
      runSpacing: size / 3,
      children: seatsOf(context, meeting, size).take(most).toList(),
    ),
  );
}

/// The same with their number in words beside them.
class SeatsInWords extends StatelessWidget {
  const SeatsInWords(this.meeting, {super.key});

  final Json meeting;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.two,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      Seats(meeting),
      Text(
        asALine(askedIn(Strings.of(context), meeting)),
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      ),
    ],
  );
}

List<Widget> seatsOf(BuildContext context, Json meeting, double size) {
  final isHeld = const {'open', 'ended'}.contains(meeting['state']);

  return [
    for (final (count, isAi) in [(meeting['persons'], false), (meeting['employees'], true)])
      for (var one = 0; one < (count is num ? count : 0); one++)
        Container(
          width: size,
          height: size,
          decoration: bead(
            context,
            isHeld ? (isAi ? context.hues.aqua : context.hues.orchid).hue : null,
            corner: isAi ? size * 0.3 : Corner.pill,
            edge: context.shades.text2,
            width: 1.5,
          ),
        ),
  ];
}

/// The table of a meeting whose people are not named here: the seats look out from under its two long sides.
class TableOfSeats extends StatelessWidget {
  const TableOfSeats(this.meeting, {super.key, required this.child});

  final Json meeting;

  /// What lies on it.
  final Widget child;

  static const double _seat = 34;

  /// So much of a seat is seen.
  static const double _out = 20;
  static const int _most = 7;

  @override
  Widget build(BuildContext context) {
    final seats = seatsOf(context, meeting, _seat);
    final shown = seats.take(2 * _most).toList();
    final half = (shown.length / 2).ceil();
    Widget side(List<Widget> of) => ExcludeSemantics(
      child: Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: of),
    );

    return Stack(
      children: [
        if (shown.isNotEmpty)
          Positioned(
            top: 0,
            left: Space.four,
            right: Space.four,
            child: side(shown.sublist(0, half)),
          ),
        if (shown.length > half)
          Positioned(
            bottom: 0,
            left: Space.four,
            right: Space.four,
            child: side(shown.sublist(half)),
          ),
        Padding(
          padding: EdgeInsets.only(
            top: shown.isEmpty ? 0 : _out,
            bottom: shown.length > half ? _out : 0,
          ),
          child: Tile(
            block: (hues) => hues.sky,
            child: SizedBox(width: double.infinity, child: child),
          ),
        ),
      ],
    );
  }
}

/// Meetings under the number of their day: what each is about, how it stands where that is news, and who is asked in.
/// What nearly all of them agree on is said once beneath.
class MeetingDays extends StatelessWidget {
  const MeetingDays(this.meetings, {super.key, required this.tap, this.usualState});

  final List<Json> meetings;
  final Tap tap;

  /// How a meeting of this list stands where nothing is said of it.
  final String? usualState;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final today = isoDayOf(OfficeTime.of(context).there(DateTime.now()));
    final usual = usualOf(meetings.map((one) => calledBy(strings, one)));
    String? before;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        for (final one in meetings)
          () {
            final day = dayOfMeeting(context, one);
            final isFirst = day != before;
            before = day;

            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: MediaQuery.textScalerOf(context).scale(58),
                  child: day != null && isFirst ? DayEdge(day, isToday: day == today) : null,
                ),
                Expanded(child: _row(context, strings, one, usual)),
              ],
            );
          }(),
        UsualLine([usual]),
      ],
    );
  }

  Widget _row(BuildContext context, Strings strings, Json one, String? usual) {
    final (key, at) = whenOf(one);
    final by = calledBy(strings, one);

    return FacedRow(
      sign: null,
      name: '${one['subject'] ?? ''}',
      isQuiet: const {'called_off', 'declined'}.contains(one['state']),
      states: [if (one['state'] != usualState) StateMark(StateOf.meeting, one['state'])],
      lines: [
        together(strings, [
          kindOfMeeting(strings, one),
          at == null ? _t(strings, 'noTime') : hourOf(context, at),
        ]),
        if (by != usual) by,
      ],
      onTap: tap('${one['to']}'),
      children: [
        Padding(
          padding: const EdgeInsets.only(top: Space.one),
          child: SeatsInWords(one),
        ),
      ],
    );
  }
}
