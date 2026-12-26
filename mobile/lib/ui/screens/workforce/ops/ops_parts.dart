/// What the pages of the tower, the day, the schedules and the health share: an old answer that says how old it is,
/// a number that leads to its list, the next times, and a schedule in a line.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/workforce/last_answers.dart';
import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show WarnLine, anywhere;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show calledWho;
import '../workforce_page.dart';
import 'ops_words.dart';
import '../parts/ways_out.dart';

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

/// Over an answer that is the last one the phone had and not what is so now: since when, and how long ago that is.
/// Nothing where the answer is new.
class OldNote extends StatelessWidget {
  const OldNote(this.answer, {super.key});

  final Object? answer;

  @override
  Widget build(BuildContext context) {
    final at = LastAnswers.heardAt(answer);
    if (at == null) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final (unit, amount) = Formats.age(
      LastAnswers.now().difference(at).inSeconds.clamp(0, 1 << 40),
    );

    return Semantics(
      liveRegion: true,
      child: NoteBox(
        tone: Urgency.warning,
        lines: [
          opsPhone(strings, 'old', {
            'age': unit == 'second'
                ? opsPhone(strings, 'justNow')
                : strings.plural('freshness.${unit}sAgo', amount),
            'when': momentOf(context, at.toUtc().toIso8601String()),
          }),
        ],
        action: LinkLine(strings('app.retry'), () {
          context.findAncestorStateOfType<AsyncSectionState<dynamic>>()?.refresh();
        }),
      ),
    );
  }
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
        isHour ? hourThere(context, time) : thereOf(context, time['there'], time['at']),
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
        ? momentOf(context, time['at'])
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
  const ScheduleRow(this.schedule, {super.key, required this.tap});

  /// A line of `GET schedules`.
  final Json schedule;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stands = standsAs(schedule);
    final last = mapOrNull(schedule['last']);
    final missed = (schedule['missed_in_a_row'] as num? ?? 0).toInt();

    return RowTile(
      title: scheduleCalled(strings, schedule),
      quiet: stands == 'ended',
      onTap: tap('/workforce/schedules/${schedule['id']}'),
      chips: [StateMark(StateOf.schedule, stands)],
      children: [
        ProseText(rhythmSaid(strings, schedule), style: Theme.of(context).textTheme.bodyMedium),
        if (heldBy(strings, schedule) case final why?) WarnLine(why),
        if (rowsOf(schedule['ways']).isNotEmpty) WaysOut(schedule['ways'], tap: tap),
        if (schedule['next_at'] != null)
          QuietLine(
            '${opsSay(strings, 'schedules.next')}: '
            '${thereOf(context, schedule['next_there'], schedule['next_at'])}',
          ),
        if (last != null) ...[
          QuietLine('${opsSay(strings, 'schedules.last')}: ${dayOf(context, last['slot'])}'),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateMark(StateOf.turn, last['came_to'], why: saidIn(strings, last['why'])),
          ),
          if (rowsOf(last['ways']).isNotEmpty) WaysOut(last['ways'], tap: tap),
        ] else if (stands == 'on')
          QuietLine(opsSay(strings, 'schedules.never')),
        if (missed > 1) WarnLine(strings.plural('workforce.ops.schedules.missedInARow', missed)),
      ],
    );
  }
}
