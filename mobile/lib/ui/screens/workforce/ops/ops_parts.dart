/// What the pages of the tower, the day, the schedules and the health share: an old answer that says how old it is,
/// a number that leads to its list, the next times, and a schedule in a line.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show WarnLine, anywhere;
import '../parts/asking.dart' show QuietLine;
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/ways_out.dart';
import '../parts/who.dart' show Somebody, calledWho;
import '../workforce_page.dart';
import 'ops_words.dart';

OpsRepository opsOf(OfficeSubject office, FiltersController filters) =>
    OpsRepository(office.desk, filters.workforce.lastAnswers);

/// What an address opens from the page of one office, and stays in that office.
Tap tapFrom(
  BuildContext context,
  OfficeSubject office, {
  required AuthController auth,
  required FiltersController filters,
}) =>
    (link) => link == null || link.isEmpty
    ? null
    : anywhere(
        context,
        RegExp(r'[?&]office=').hasMatch(link)
            ? link
            : '$link${link.contains('?') ? '&' : '?'}office=${office.desk.office}',
        auth: auth,
        filters: filters,
      );

/// A page of the house that is read again by itself each minute while somebody looks at it.
class EachMinute extends StatelessWidget {
  const EachMinute({super.key});

  @override
  Widget build(BuildContext context) =>
      const WhileUnderWay(isOn: true, every: Duration(minutes: 1));
}

/// How bad a number is that is not nought. Null where it says that something waits and not that anything is wrong.
Signal? toneOfCount(String key) => switch (key) {
  'work.stuck' ||
  'work.late' ||
  'work.failed_today' ||
  'projects.stuck' ||
  'projects.late' ||
  'schedules.stopped' => Signal.danger,
  'schedules.missed' ||
  'schedules.due_and_waiting' ||
  'work.at_risk' ||
  'quality.waiting_long' => Signal.warning,
  _ => null,
};

/// A number, what it counts, how it is worked out, and the way to the list it was counted from.
class CountLine extends StatelessWidget {
  const CountLine(
    this.count,
    this.number, {
    super.key,
    required this.tap,
    this.tone,
    this.how = true,
  });

  /// `work.stuck`.
  final String count;

  /// Null where nobody counted it: that is said, and leads nowhere.
  final int? number;
  final Tap tap;
  final Signal? tone;

  /// Says what the number rests on.
  final bool how;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final number = this.number;

    return RowTile(
      title: number == null
          ? countName(strings, count)
          : asALine(countWords(strings, count, number)),
      figure: Text(
        countOf(context, number),
        style: (number == null ? theme.bodySmall : theme.titleLarge)?.copyWith(
          color: tone == null ? null : signalColor(context, tone!),
          fontFeatures: const [FontFeature.tabularFigures()],
        ),
      ),
      lines: [if (how) opsSay(strings, 'how.$count')],
      onTap: number == null ? null : tap(listOfCount(count)),
    );
  }
}

/// The next times of an office: which schedule, when by the clock of the place, and who does it.
class TimeLine extends StatelessWidget {
  const TimeLine(this.time, {super.key, required this.tap, this.isHour = false});

  /// `{schedule, names, who, at, there}`.
  final Json time;
  final Tap tap;

  /// Under the name of its day.
  final bool isHour;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = mapOrNull(time['who']);

    return RowTile(
      title: scheduleCalled(strings, time),
      lines: [
        isHour ? hourThere(context, time) : momentInRow(context, time['at'], time['there']),
        who == null ? opsSay(strings, 'coming.summary') : calledWho(strings, who),
      ],
      onTap: tap('/workforce/schedules/${time['schedule']}'),
    );
  }
}

/// The next times of one rhythm, asked of the server before anything is kept.
class NextTimes extends StatelessWidget {
  const NextTimes(this.ops, this.rhythm, {super.key, required this.title, required this.clock});

  final OpsRepository ops;

  /// `{every, at, on_day, from_on, priority, schedule}`.
  final Json rhythm;
  final String title;
  final Object? clock;

  @override
  Widget build(BuildContext context) => AsyncSection<List<Json>>(
    key: ValueKey('$rhythm'),
    title: title,
    load: () => ops.when(rhythm),
    builder: (context, times) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        ProseText(title, style: Theme.of(context).textTheme.titleSmall),
        for (final time in times)
          ProseText(
            _withDay(context, time),
            style: Theme.of(context).textTheme.bodyMedium
                ?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
          ),
        QuietLine(
          opsPhone(Strings.of(context), 'times.by', {
            'clock': clockName(Strings.of(context), clock),
          }),
        ),
      ],
    ),
  );

  static String _withDay(BuildContext context, Json time) {
    final strings = Strings.of(context);
    final wall = '${time['there'] ?? ''}';

    return wall.length < 16
        ? momentInRow(context, time['at'])
        : '${longDay(strings, wall.substring(0, 10))}${strings.isArabic ? '،' : ','} '
              '${isolated(wall.substring(11, 16))}';
  }
}

/// What the server reckons the next times of a schedule from.
Json rhythmOfSchedule(Json one) => {
  'every': one['every'],
  'at': one['at'],
  'on_day': one['on_day'],
  'from_on': one['from_on'],
  'priority': one['priority'],
  'schedule': one['id'],
};

/// What came of one time: whether it was begun, why not where it was not, and the work it became.
class CameTo extends StatelessWidget {
  const CameTo(this.time, {super.key, required this.tap});

  /// `{came_to, why, order, project}`. An order and a project are told whole, or by their number alone.
  final Json time;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final order = mapOrNull(time['order']);
    final title = order?['title'] as String?;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: StateMark(StateOf.turn, time['came_to'], why: saidIn(strings, time['why'])),
        ),
        if (order != null && title == null) QuietLine(opsSay(strings, 'list.closed')),
        if (title != null) ...[
          LinkText(isolated(title), onTap: tap(order!['to'] as String?)),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateMark(StateOf.order, order['stage']),
          ),
        ],
        if (mapOrNull(time['project']) case final project?) ...[
          LinkText(isolated('${project['title']}'), onTap: tap(project['to'] as String?)),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateMark(StateOf.project, project['state']),
          ),
        ],
        if (time['project'] case final int id)
          if (tap('/workforce/projects/$id') case final open?)
            LinkText(opsSay(strings, 'schedules.openProject'), onTap: open),
        if (time['order'] case final int id)
          if (tap('/workforce/work/$id') case final open?)
            LinkText(opsSay(strings, 'schedules.openWork'), onTap: open),
      ],
    );
  }
}

/// One schedule in a line: its rhythm as a sentence, how it stands, when it comes next and what came of the last time.
class ScheduleRow extends StatelessWidget {
  const ScheduleRow(this.schedule, {super.key, required this.tap, this.usual});

  /// A line of `GET schedules`.
  final Json schedule;
  final Tap tap;

  /// What the list says once at its foot of how the last time went: a row leaves out each of it that is so here too.
  final LastTime? usual;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stands = standsAs(schedule);
    final last = mapOrNull(schedule['last']);
    final missed = lastTimeOf(context, schedule);
    final isUsual = last != null && usual?.cameTo != null && missed.cameTo == usual?.cameTo;

    return FacedRow(
      name: scheduleCalled(strings, schedule),
      who: Somebody.from(schedule['who']),
      sign: Signs.calendar,
      isQuiet: stands == 'ended',
      onTap: tap('/workforce/schedules/${schedule['id']}'),
      // One that is on is as usual, and says when it comes next.
      states: [if (stands != 'on') StateMark(StateOf.schedule, stands)],
      children: [
        ProseText(rhythmSaid(strings, schedule), style: Theme.of(context).textTheme.bodyMedium),
        if (heldBy(strings, schedule) case final why?) WarnLine(why),
        if (rowsOf(schedule['ways']).isNotEmpty) WaysOut(schedule['ways'], tap: tap),
        if (schedule['next_at'] != null)
          QuietLine(
            '${opsSay(strings, 'schedules.next')}: '
            '${momentInRow(context, schedule['next_at'], schedule['next_there'])}',
          ),
        if (last != null) ...[
          if (missed.day != usual?.day) QuietLine(missed.day!),
          if (!isUsual)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateMark(StateOf.turn, last['came_to'], why: saidIn(strings, last['why'])),
            ),
          if (rowsOf(last['ways']).isNotEmpty) WaysOut(last['ways'], tap: tap),
        ] else if (stands == 'on')
          QuietLine(opsSay(strings, 'schedules.never')),
        if (missed.inARow case final often? when often != usual?.inARow) WarnLine(often),
      ],
    );
  }
}

/// How the last time of a schedule went, in the words of its row: the day, what came of it and why, and how often in a row
/// it was missed.
typedef LastTime = ({String? day, String? cameTo, String? inARow});

LastTime lastTimeOf(BuildContext context, Json schedule) {
  final strings = Strings.of(context);
  final last = mapOrNull(schedule['last']);
  final missed = (schedule['missed_in_a_row'] as num? ?? 0).toInt();
  final state = last == null ? null : stateWord(strings, StateOf.turn, last['came_to']);
  final why = last == null ? null : saidIn(strings, last['why']);

  return (
    day: last == null
        ? null
        : '${opsSay(strings, 'schedules.last')}: ${dayInRow(context, last['slot'])}',
    cameTo: state == null ? null : (why == null ? state : '$state. $why'),
    inARow: missed > 1 ? strings.plural('workforce.ops.schedules.missedInARow', missed) : null,
  );
}

/// What more than half of these schedules say of their last time.
LastTime usualTimeOf(BuildContext context, List<Json> schedules) {
  final all = [for (final one in schedules) lastTimeOf(context, one)];

  return (
    day: usualOf([for (final one in all) one.day]),
    cameTo: usualOf([for (final one in all) one.cameTo]),
    inARow: usualOf([for (final one in all) one.inARow]),
  );
}
