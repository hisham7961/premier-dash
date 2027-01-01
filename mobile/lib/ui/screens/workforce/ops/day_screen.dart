/// One day of an office, told from its records and by its own clock: a sentence first with the open work over the days it is
/// due, what the next day brings gripping into it, then what failed, what was finished, and what is open by its state. The day before and the one after are a press away.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/figure_text.dart' show isolateFiguresInProse;
import '../../../widgets/old_note.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import '../parts/faced_row.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../parts/work.dart' show OrderRow;
import '../workforce_page.dart';
import 'ops_drawings.dart';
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
    hasSides: true,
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
    final day = mapOf(answer['data']);
    final counts = mapOf(day['counts']);
    final (on, today) = ('${day['day']}', '${day['today'] ?? day['day']}');
    final isToday = on == today;
    int many(String key) => (counts[key] as num? ?? 0).toInt();
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final grips = !isWide && Gripping.isFor(context);

    Widget lead([Cuts? grip]) => _Told(day, go: (day) => go(day, today), grip: grip);
    Widget next([Cuts? grip]) => _Next(day, isToday: isToday, tap: tap, grip: grip);
    Widget failed([Cuts? grip]) => _Failed(day, isToday: isToday, tap: tap, grip: grip);
    // That nothing was finished stands in the sentence of the day.
    Widget finished([Cuts? grip]) => _Finished(day, isToday: isToday, tap: tap, grip: grip);
    final after = mapOrNull(day['tomorrow']);
    final hasNext =
        isToday || rowsOf(after?['schedules']).isNotEmpty || rowsOf(after?['due']).isNotEmpty;
    // Of a day that is over nothing is kept of the day after it, so what came of it is the first thing under it.
    final [held, ...rest] = [
      if (hasNext) next,
      if (many('failed') > 0) failed,
      if (many('finished') > 0) finished,
      ([Cuts? grip]) => _OpenNow(day, tap: tap, grip: grip),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isToday) const EachMinute(),
        OldNote(answer),
        Sides([
          if (grips) Gripping(above: lead, below: held) else ...[lead(), held()],
          for (final part in rest) Aside(part()),
        ]),
        Padding(
          padding: const EdgeInsets.fromLTRB(Space.five, Space.three, Space.five, 0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (!hasNext)
                QuietLine(
                  '${opsSay(strings, 'day.next')}: '
                  '${amidLine(saidIn(strings, day['why_no_tomorrow']) ?? opsSay(strings, 'day.noTomorrow'))}',
                ),
              QuietLine(opsPhone(strings, 'countedAt', {'when': momentOf(context, day['as_of'])})),
              QuietLine(
                opsSay(strings, 'schedules.clock', {'clock': clockName(strings, day['clock'])}),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

// ─── The day in one sentence, and the open work by its days ───

class _Told extends StatelessWidget {
  const _Told(this.day, {required this.go, this.grip});

  final Json day;

  /// Null is today.
  final ValueChanged<String?> go;
  final Cuts? grip;

  @override
  Widget build(BuildContext page) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => opsSay(strings, 'day.$key');
        final (on, today) = ('${day['day']}', '${day['today'] ?? day['day']}');
        final first = dayFrom(today, -_daysBack);
        final open = rowsOf(day['open']);
        final due = [
          for (final row in open)
            if (row['due_on'] case final String on) on,
        ];
        // A part of them would draw another picture than all of them.
        final isWhole = open.length == (mapOf(day['counts'])['open'] as num? ?? 0);
        final makers = <Object?, Somebody>{
          for (final row in rowsOf(day['finished']))
            mapOf(row['who'])['id']: ?Somebody.from(row['who']),
        }.values.toList();
        final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

        final said = [
          if (due.isNotEmpty && isWhole && open.length > due.length)
            strings.plural('workforce.ops.day.noDay', open.length - due.length),
          if (on != today) t('openNote'),
        ];
        final foot = said.isEmpty && on == today
            ? null
            : Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  if (said.isNotEmpty) Text(said.join('\n'), style: small),
                  if (on != today) Act(t('today'), onPressed: () => go(null)),
                ],
              );

        Future<void> choose() async {
          // From the page and not from the ink it stands on, so that the calendar is as light as the page is.
          final chosen = await pickDay(
            page,
            title: t('which'),
            opensOn: DateTime.parse('${on}T00:00:00Z'),
            first: DateTime.parse('${first}T00:00:00Z'),
            last: DateTime.parse('${today}T00:00:00Z'),
          );
          if (chosen != null) go(isoDayOf(chosen));
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // The days under it run from left to right in both languages, and so do the two ways through them.
            Directionality(
              textDirection: TextDirection.ltr,
              child: Row(
                spacing: Space.two,
                children: [
                  RoundAct(
                    Signs.back,
                    says: t('before'),
                    onPressed: on.compareTo(first) <= 0 ? null : () => go(dayFrom(on, -1)),
                  ),
                  Expanded(
                    child: Directionality(
                      textDirection: Directionality.of(context),
                      child: Semantics(
                        button: true,
                        label: t('which'),
                        child: InkWell(
                          onTap: choose,
                          borderRadius: BorderRadius.circular(Corner.inner),
                          child: ConstrainedBox(
                            constraints: const BoxConstraints(minHeight: 44),
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Text(
                                  longDay(strings, on),
                                  textAlign: TextAlign.center,
                                  style: context.type.titleSmall,
                                ),
                                Text(
                                  t(day['is_over'] == true ? 'over' : 'soFar'),
                                  textAlign: TextAlign.center,
                                  style: small,
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                  RoundAct(
                    Signs.onward,
                    says: t('after'),
                    onPressed: on == today ? null : () => go(dayFrom(on, 1)),
                  ),
                ],
              ),
            ),
            Text(
              strings.isArabic
                  ? isolateFiguresInProse(saidIn(strings, day['sentence']) ?? '')
                  : saidIn(strings, day['sentence']) ?? '',
              style: context.type.titleLarge,
            ),
            if (makers.isNotEmpty)
              Wrap(
                spacing: Space.one,
                runSpacing: Space.one,
                children: [
                  for (final who in makers)
                    Semantics(
                      label: who.name(strings),
                      child: WhoFace(who, size: 34, isMarked: false),
                    ),
                ],
              ),
            if (due.isNotEmpty && isWhole) ...[
              const SizedBox(height: Space.one),
              Text(t('byDue'), style: context.type.titleSmall),
              DueWay(due, today: today),
            ],
            if (grip case final cut?) AboveGrip(cut, child: foot) else ?foot,
          ],
        );
      },
    ),
  );
}

// ─── What the day after brings ───

class _Next extends StatelessWidget {
  const _Next(this.day, {required this.isToday, required this.tap, this.grip});

  final Json day;
  final bool isToday;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        String t(String key) => opsSay(strings, 'day.$key');
        final next = mapOrNull(day['tomorrow']);
        final (times, due) = (rowsOf(next?['schedules']), rowsOf(next?['due']));
        final beyond = (mapOf(day['counts'])['due_tomorrow'] as num? ?? 0).toInt() - due.length;
        final name = Headline(t(isToday ? 'tomorrow' : 'next'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            if (times.isEmpty && due.isEmpty)
              Text(
                saidIn(strings, day['why_no_tomorrow']) ?? t('noTomorrow'),
                style: context.type.bodyMedium,
              ),
            if (times.isNotEmpty) TimesAhead(times, tap: tap, isOfOneDay: true),
            if (due.isNotEmpty) ...[
              Text(t('due'), style: context.type.titleSmall),
              Column(children: [for (final row in due) _row(context, row, tap: tap)]),
            ],
            if (beyond > 0) Text(strings.plural('workforce.ops.list.more', beyond)),
          ],
        );
      },
    ),
  );
}

// ─── What failed, what was finished, what is open ───

/// `{order, title, to, who}`. Work that is not for this reader is counted, and not named.
FacedRow _row(
  BuildContext context,
  Json row, {
  required Tap tap,
  List<String?> lines = const [],
  Widget? end,
}) {
  final strings = Strings.of(context);
  final title = row['title'] as String?;
  final who = Somebody.from(row['who']);

  return FacedRow(
    name: title == null ? opsSay(strings, 'list.closed') : isolated(title),
    who: who,
    onTap: title == null ? null : tap(row['to'] as String?),
    lines: [if (who != null) isolated(who.name(strings)), if (title != null) ...lines],
    end: title == null ? null : end,
  );
}

class _Failed extends StatelessWidget {
  const _Failed(this.day, {required this.isToday, required this.tap, this.grip});

  final Json day;
  final bool isToday;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.coral,
    grip: grip,
    title: grip == null ? opsSay(Strings.of(context), 'day.failed') : null,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final rows = rowsOf(day['failed']);
        final beyond = (mapOf(day['counts'])['failed'] as num? ?? 0).toInt() - rows.length;
        final all = isToday ? tap(listOfCount('work.failed_today')) : null;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip case final cut?)
              BesideGrip(cut, child: Headline(opsSay(strings, 'day.failed'))),
            for (final row in rows)
              _row(
                context,
                row,
                tap: tap,
                lines: [
                  saidIn(strings, row['why']),
                  // What was done about it, which stays beside the failure of its day.
                  if (mapOrNull(row['since']) case final since?)
                    [
                      isolated(saidIn(strings, since) ?? ''),
                      stateWord(strings, StateOf.order, since['stage']),
                    ].join(' '),
                ],
              ),
            if (beyond > 0) Text(strings.plural('workforce.ops.list.more', beyond)),
            if (all != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(opsSay(strings, 'list.all'), onPressed: all),
              ),
          ],
        );
      },
    ),
  );
}

class _Finished extends StatelessWidget {
  const _Finished(this.day, {required this.isToday, required this.tap, this.grip});

  final Json day;
  final bool isToday;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(day['finished']);

    return _Part(
      opsSay(strings, 'day.finished'),
      grip: grip,
      beyond: (mapOf(day['counts'])['finished'] as num? ?? 0).toInt() - rows.length,
      // Only of today a number of the tower is the number of the day.
      all: isToday ? tap(listOfCount('work.done_today')) : null,
      children: [
        for (final row in rows)
          _row(
            context,
            row,
            tap: tap,
            lines: [if (row['result'] == null) opsSay(strings, 'day.noResult')],
            end: switch (row['result'] == null
                ? null
                : tap('/workforce/results/${row['result']}')) {
              final open? => RoundAct(
                Signs.paper,
                says: opsSay(strings, 'day.result'),
                onPressed: open,
                ground: context.shades.up,
              ),
              _ => null,
            },
          ),
      ],
    );
  }
}

/// The open work by its state, the state with the most of it first and open where it is the only one. A row under a
/// state says who has it and until when, for the state stands over it.
class _OpenNow extends StatelessWidget {
  const _OpenNow(this.day, {required this.tap, this.grip});

  final Json day;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final rows = rowsOf(day['open']);
    final by = <String, List<Json>>{};
    for (final row in rows) {
      (by['${row['stage']}'] ??= []).add(row);
    }
    int weight(String stage) => switch (stateLook(StateOf.order, stage).$1) {
      Signal.danger => 0,
      Signal.warning => 1,
      Signal.info => 2,
      _ => 3,
    };
    final groups = by.entries.toList()
      ..sort((one, other) {
        final heavy = weight(one.key).compareTo(weight(other.key));

        return heavy != 0 ? heavy : other.value.length.compareTo(one.value.length);
      });

    Widget row(Json row) => OrderRow(
      {...row, 'title': row['title'] ?? opsSay(strings, 'list.closed'), 'due': row['due_on']},
      usualStage: row['stage'],
      tap: (link) => row['title'] == null ? null : tap(link),
    );

    return _Part(
      opsSay(strings, 'day.open'),
      grip: grip,
      beyond: (mapOf(day['counts'])['open'] as num? ?? 0).toInt() - rows.length,
      all: rows.isEmpty ? null : tap(listOfCount('work.open')),
      children: [
        if (groups.isEmpty)
          Blank(room: Room.row, sign: Signs.check, title: opsSay(strings, 'day.noOpen')),
        for (final MapEntry(key: stage, value: its) in groups)
          FoldRow(
            key: ValueKey(stage),
            name: stateWord(strings, StateOf.order, stage),
            figureText: '${its.length}',
            lead: SignMark(
              stateLook(StateOf.order, stage).$2,
              hue: switch (stateLook(StateOf.order, stage).$1) {
                Signal.danger => (hues) => hues.coral,
                Signal.warning => (hues) => hues.amber,
                Signal.info => (hues) => hues.sky,
                _ => null,
              },
            ),
            isOpen: groups.length == 1,
            within: (_) => Column(children: [for (final one in its) row(one)]),
          ),
      ],
    );
  }
}

/// A part of the day: the rows that are told, how many more there are, and the way to all of them.
class _Part extends StatelessWidget {
  const _Part(
    this.title, {
    required this.beyond,
    required this.all,
    required this.children,
    this.grip,
  });

  final String title;
  final int beyond;

  /// The list all of them stand in. Null where a list would count another day.
  final VoidCallback? all;
  final List<Widget> children;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final foot = beyond <= 0 && all == null
        ? null
        : Wrap(
            spacing: Space.three,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (beyond > 0) Text(strings.plural('workforce.ops.list.more', beyond)),
              if (all case final open?) WordLink(opsSay(strings, 'list.all'), onPressed: open),
            ],
          );

    return switch (grip) {
      final cut? => Tile(
        grip: cut,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(cut, child: Headline(title)),
            ...children,
            ?foot,
          ],
        ),
      ),
      _ => RowPanel(title: title, foot: foot, children: children),
    };
  }
}
