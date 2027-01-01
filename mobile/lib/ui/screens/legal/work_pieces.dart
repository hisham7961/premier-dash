/// A piece of work as every page of the center names it: what it is, whose, by when and how far
/// along, who has it, and giving it to somebody else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show daysUntil;
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show CalmLine, SmallWords;
import 'hand_over.dart';
import 'paper_pieces.dart';

/// The color each state of a piece of work is said in.
Color? workTone(BuildContext context, Object? state) {
  final colors = PremierColors.of(context);

  return switch (mapOf(state)['code']) {
    'in_progress' => colors.info,
    'blocked' => colors.warning,
    'done' => colors.positive,
    _ => null,
  };
}

/// Giving a piece of work to somebody else, from wherever the work is shown.
///
/// [work] is `hand_on` as the server sends it: whether the reader may is its answer, so nothing is
/// offered that would only be refused. [title] is null where the words are withheld.
RecordAct? handOn(
  Strings strings,
  AuthController auth,
  Object? work, {
  required String? title,
  bool quiet = true,
}) {
  final held = mapOrNull(work);
  if (held == null) return null;

  return RecordAct.asking(
    strings(
      !(held['is_held'] as bool? ?? held['holder'] != null)
          ? 'legal.duty.work.give'
          : 'legal.handOver.act',
    ),
    () => handOverSheet(
      strings,
      auth,
      task: held['id'],
      kind: held['kind'],
      title: title,
      holder: held['holder'],
      entity: held['entity'],
      company: held['company'],
    ),
    quiet: quiet,
  );
}

/// Says what was done where the act has words for it, and reads the page again. On the page of one
/// record an act may answer with the record as it then stands, and the page takes it.
Future<void> workDone(BuildContext context, Object answer) {
  if (answer is Json) return RecordPage.of(context).take(answer);
  if (answer is String) sayDone(context, answer);

  return SectionedPage.refresh(context);
}

String _ended(Strings strings, Object? by, String date) => by == null
    ? strings('legal.workOn.doneOn', {'date': date})
    : strings('legal.workOn.doneBy', {'name': named(by), 'date': date});

/// The work about the thing a page shows: who was asked and by when, and whether it was done.
///
/// Whoever runs the work gives it to somebody else from here. It is finished where it always was,
/// by whoever has it. What was done lies in one line under what is still to do.
class WorkOn extends StatelessWidget {
  const WorkOn(this.work, {super.key, required this.auth});

  /// Rows of `work` as the server sends them with a record, what is still to do first.
  final List<Json> work;
  final AuthController auth;

  static bool _isDone(Json row) => mapOf(row['state'])['code'] == 'done';

  @override
  Widget build(BuildContext context) {
    if (work.isEmpty) return const SizedBox.shrink();
    final strings = Strings.of(context);
    final done = work.where(_isDone).toList();
    final open = work.where((row) => !_isDone(row)).toList();

    return Tile(
      title: strings('legal.workOn.title'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          for (final row in open.isEmpty ? done : open) WorkHeld(row, auth: auth),
          if (open.isNotEmpty && done.isNotEmpty)
            CalmLine(
              saidOf(strings, done.first['state']) ?? '',
              [for (final row in done) row['done_by'] == null ? null : named(row['done_by'])],
              [for (final row in done) WorkHeld(row, auth: auth)],
            ),
        ],
      ),
    );
  }
}

/// One piece of such work, on a page or within the row it is about: who has it and how far off its day is, the days it
/// was asked and is wanted by on one lane with today between them, and what is in its way.
class WorkHeld extends StatelessWidget {
  const WorkHeld(this.row, {super.key, required this.auth, this.bare = false});

  final Json row;
  final AuthController auth;

  /// What has to be done is plain from where it stands, so it is not said again. A row inside another list draws
  /// nothing either.
  final bool bare;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String day(Object? value) => isolated(formats.date('$value'));
    final isDone = mapOf(row['state'])['code'] == 'done';
    final target = isDone ? null : row['target_on'] as String?;
    final left = target == null ? null : daysUntil(target);
    final wanted = target == null ? null : strings('legal.duty.work.by', {'date': day(target)});
    final asked = row['asked_by'] == null
        ? null
        : strings('legal.workOn.askedBy', {
            'name': named(row['asked_by']),
            'date': day(row['asked_at']),
          });
    final ended = row['done_at'] == null
        ? null
        : _ended(strings, row['done_by'], day(row['done_at']));
    final from = DateTime.tryParse('${row['asked_at']}');
    final to = DateTime.tryParse('$target');
    final now = DateTime.now();
    // Asked and wanted on one day, there is no way between the two to draw.
    final isDrawn =
        !bare && asked != null && from != null && to != null && to.difference(from).inDays > 0;
    final what = bare ? null : saidOf(strings, row['what']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        FigureRow(
          // Work that is done is told by who did it.
          start: Text(
            isDone && ended != null
                ? ended
                : row['holder'] == null
                ? strings('legal.duty.work.unheld')
                : named(row['holder']),
            style: context.type.titleSmall,
          ),
          end: NewsMark(
            together(strings, [
              saidOf(strings, row['state']),
              if (left != null) amidLine(howFar(strings, left)),
            ]),
            news: switch (mapOf(row['state'])['code']) {
              'done' => News.good,
              _ when left != null && left < 0 => News.critical,
              'blocked' => News.watch,
              _ => News.calm,
            },
          ),
        ),
        SmallWords([
          what,
          if (!isDrawn) together(strings, [wanted, asked]),
          // The line of what is late ends with today, so its day is said here.
          if (isDrawn && left! < 0) wanted,
          if (ended != null && !isDone) ended,
        ]),
        if (row['detail'] case final String words)
          Text(isolated(words), style: context.type.bodyMedium),
        if (isDrawn)
          InHue(
            (hues) => hues.teal,
            child: LifeLine(
              from: from,
              to: left! < 0 ? now : to,
              starts: asked,
              ends: left < 0 ? strings('legal.when.today') : wanted!,
              on: left < 0 ? null : now,
              late: left < 0 ? to : null,
            ),
          ),
        if (row['stopped_because'] case final String why)
          ProseText(
            strings('legal.inbox.stopped', {'reason': quoted(why)}),
            style: context.type.bodyMedium,
          ),
        if (row['done_note'] case final String note)
          Text(isolated(note), style: context.type.bodyMedium),
        ActRow([
          handOn(
            strings,
            auth,
            row['hand_on'],
            title: row['is_title_withheld'] == true ? null : saidOf(strings, row['title']),
          ),
        ], done: (answer) => workDone(context, answer)),
      ],
    );
  }
}
