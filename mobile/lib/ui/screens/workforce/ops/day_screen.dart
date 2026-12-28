/// One day of an office, told from its records and by its own clock: a sentence first, then what was finished, what
/// failed, what is open and what the next day brings. The day before and the one after are a press away.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show DayField;
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show calledWho;
import '../workforce_page.dart';
import 'ops_parts.dart';
import 'ops_words.dart';

/// So far back a day can be told.
const _daysBack = 31;

class DayScreen extends StatefulWidget {
  const DayScreen({super.key, required this.auth, required this.filters, this.on});

  final AuthController auth;
  final FiltersController filters;

  /// `2026-12-20`, as a link named it. Today otherwise.
  final String? on;

  @override
  State<DayScreen> createState() => _DayScreenState();
}

class _DayScreenState extends State<DayScreen> {
  /// Null is today, which is another day once it is over.
  late String? _on = RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(widget.on ?? '') ? widget.on : null;

  /// A day chosen is held between the first that can be told and today, by the calendar of the office.
  void _go(String? day, String today) => setState(() {
    final first = dayFrom(today, -_daysBack);
    _on = day == null || day.compareTo(today) >= 0
        ? null
        : day.compareTo(first) < 0
        ? first
        : day;
  });

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.day',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final OpsRepository ops = opsOf(office, widget.filters);

      return [
        AsyncSection<Json>(
          key: ValueKey(_on),
          rows: 8,
          panel: true,
          load: () => ops.day(_on),
          builder: (context, answer) => _Day(
            answer,
            go: _go,
            tap: tapFrom(context, office, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ];
    },
  );
}

class _Day extends StatelessWidget {
  const _Day(this.answer, {required this.go, required this.tap});

  final Json answer;
  final void Function(String? day, String today) go;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'day.$key');
    final day = mapOf(answer['data']);
    final counts = mapOf(day['counts']);
    final (on, today) = ('${day['day']}', '${day['today'] ?? day['day']}');
    final isToday = on == today;
    final next = mapOrNull(day['tomorrow']);
    final [times, due] = [rowsOf(next?['schedules']), rowsOf(next?['due'])];
    int many(String key) => (counts[key] as num? ?? 0).toInt();
    // Only of today a number of the tower is the number of the day.
    String? listOf(String count) => isToday ? listOfCount(count) : null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isToday) const EachMinute(),
        OldNote(answer),
        _Which(on, today: today, go: (day) => go(day, today)),
        SectionCard(
          title: longDay(strings, on),
          subtitle: t(day['is_over'] == true ? 'over' : 'soFar'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              ProseText(
                saidIn(strings, day['sentence']) ?? '',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              QuietLine(opsPhone(strings, 'countedAt', {'when': momentOf(context, day['as_of'])})),
              QuietLine(
                opsSay(strings, 'schedules.clock', {'clock': clockName(strings, day['clock'])}),
              ),
            ],
          ),
        ),
        _DayPart(
          t('finished'),
          rowsOf(day['finished']),
          count: many('finished'),
          empty: t('noFinished'),
          all: listOf('work.done_today'),
          tap: tap,
          says: (row) => [
            if (row['result'] == null)
              QuietLine(t('noResult'))
            else if (tap('/workforce/results/${row['result']}') case final open?)
              LinkLine(t('result'), open),
          ],
        ),
        if (many('failed') > 0)
          _DayPart(
            t('failed'),
            rowsOf(day['failed']),
            count: many('failed'),
            empty: t('noFailed'),
            all: listOf('work.failed_today'),
            tap: tap,
            says: (row) => [
              StateMark(StateOf.order, 'failed', why: saidIn(strings, row['why'])),
              // What was done about it, which stays beside the failure of its day.
              if (mapOrNull(row['since']) case final since?) ...[
                QuietLine(isolated(saidIn(strings, since) ?? '')),
                StateMark(StateOf.order, since['stage']),
              ],
            ],
          ),
        _DayPart(
          t('open'),
          note: day['is_over'] == true ? t('openNote') : null,
          rowsOf(day['open']),
          count: many('open'),
          empty: t('noOpen'),
          all: listOfCount('work.open'),
          tap: tap,
          says: (row) => [
            StateMark(StateOf.order, row['stage']),
            if (row['due_on'] != null)
              QuietLine(
                strings('workforce.parts.order.due', {'day': dayOf(context, row['due_on'])}),
              ),
          ],
        ),
        RowsCard(
          title: t(isToday ? 'tomorrow' : 'next'),
          empty: saidIn(strings, day['why_no_tomorrow']) ?? t('noTomorrow'),
          rows: [
            for (final time in times) TimeLine(time, tap: tap),
            for (final row in due) _DayRow(row, tap: tap, children: [QuietLine(t('due'))]),
          ],
          foot: [
            if (many('due_tomorrow') > due.length)
              QuietLine(
                strings.plural('workforce.ops.list.more', many('due_tomorrow') - due.length),
              ),
          ],
        ),
      ],
    );
  }
}

/// Which day it is, with the one before and the one after.
class _Which extends StatelessWidget {
  const _Which(this.day, {required this.today, required this.go});

  final String day;
  final String today;
  final ValueChanged<String?> go;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => opsSay(strings, 'day.$key');
    final first = dayFrom(today, -_daysBack);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        DayField(
          label: t('which'),
          value: day,
          required: true,
          from: DateTime.parse('${first}T00:00:00Z'),
          to: DateTime.parse('${today}T00:00:00Z'),
          onChanged: go,
        ),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            OutlinedButton(
              onPressed: day.compareTo(first) <= 0 ? null : () => go(dayFrom(day, -1)),
              child: Text(t('before')),
            ),
            OutlinedButton(
              onPressed: day == today ? null : () => go(dayFrom(day, 1)),
              child: Text(t('after')),
            ),
            if (day != today) TextButton(onPressed: () => go(null), child: Text(t('today'))),
          ],
        ),
      ],
    );
  }
}

/// A part of the day: the rows that are told, and how many more there are.
class _DayPart extends StatelessWidget {
  const _DayPart(
    this.title,
    this.rows, {
    required this.count,
    required this.empty,
    required this.all,
    required this.tap,
    required this.says,
    this.note,
  });

  final String title;
  final String? note;
  final List<Json> rows;
  final int count;
  final String empty;

  /// The list all of them stand in. Null where a list would count another day.
  final String? all;
  final Tap tap;
  final List<Widget> Function(Json row) says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: count == 0 ? title : '$title: ${isolated('$count')}',
      note: note,
      empty: empty,
      most: 5,
      rows: [for (final row in rows) _DayRow(row, tap: tap, children: says(row))],
      foot: [
        if (count > rows.length)
          QuietLine(strings.plural('workforce.ops.list.more', count - rows.length)),
        if (count > 0)
          if (tap(all) case final open?) LinkLine(opsSay(strings, 'list.all'), open),
      ],
    );
  }
}

class _DayRow extends StatelessWidget {
  const _DayRow(this.row, {required this.tap, required this.children});

  /// `{order, title, to, who}`. Work that is not for this reader is counted, and not named.
  final Json row;
  final Tap tap;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final title = row['title'] as String?;

    return RowTile(
      title: title == null ? opsSay(strings, 'list.closed') : isolated(title),
      lines: [if (mapOrNull(row['who']) != null) calledWho(strings, row['who'])],
      onTap: title == null ? null : tap(row['to'] as String?),
      children: [
        for (final child in title == null ? const <Widget>[] : children)
          Align(alignment: AlignmentDirectional.centerStart, child: child),
      ],
    );
  }
}
