/// A piece of work as every page of the center names it: what it is, whose, by when and how far
/// along, who has it, and giving it to somebody else.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'hand_over.dart';
import 'officer_pieces.dart' show OfficerMark;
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

/// One row of a list of work. On the list of everybody's it says who has it, and what was done.
class WorkWords extends StatelessWidget {
  const WorkWords(
    this.item, {
    super.key,
    required this.whose,
    required this.link,
    this.open,
    this.everybodys = false,
  });

  /// A row of `GET /legal/inbox`, or of everybody's work.
  final Json item;

  /// More than one legal entity is in reach, so each line says whose it is.
  final bool whose;

  /// Opens any address the row names.
  final VoidCallback? Function(String address) link;
  final VoidCallback? open;
  final bool everybodys;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;
    final formats = formatsOf(context);
    String day(Object? value) => isolated(formats.date('$value'));
    final withheld = item['is_title_withheld'] == true;
    final duty = saidOf(strings, item['about']);
    final since = item['since'] == null ? null : day(item['since']);
    final on = item['on'];
    final law = item['statutory_due_on'];
    final state = mapOf(item['state']);
    final over = isSettled(state);
    final finished = mapOrNull(item['finished']);
    final holder = mapOrNull(item['holder']);
    // Still to do, and nobody is doing it.
    final adrift = !over && (holder == null || holder['has_left'] == true);

    return PanelRow(
      onTap: open,
      children: [
        Text(
          withheld
              ? strings('legal.calendar.withheld')
              : isolated(saidOf(strings, item['title']) ?? ''),
          style: withheld ? theme.textTheme.bodyMedium : theme.textTheme.titleMedium,
        ),
        ProseText(
          together(strings, [
            saidOf(strings, item['what'] ?? item['kind']),
            if (duty != null) strings('legal.inbox.forDuty', {'duty': named(duty)}),
            if (item['period_key'] != null) periodName(strings, item['period_key']),
            if (whose && item['entity'] != null) named(nameOf(strings, item['entity'])),
          ]),
          style: small,
        ),
        if (everybodys)
          ProseText(
            holder == null
                ? strings('legal.duty.work.unheld')
                : strings(
                    holder['has_left'] == true
                        ? 'legal.everybody.withSomebodyGone'
                        : 'legal.everybody.with',
                    {'name': named(holder['name'])},
                  ),
            style: theme.textTheme.bodyMedium?.copyWith(
              color: adrift ? colors.warning : colors.text,
              fontWeight: FontWeight.w600,
            ),
          ),
        if (on is String || state['code'] != 'waiting')
          Wrap(
            spacing: 10,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (on is String) ...[
                if (!over)
                  SaidText((
                    text: howFar(strings, idOf(item['days_left'] ?? 0)),
                    tone: mapOf(item['due'])['code'] == 'overdue' ? Urgency.danger : null,
                  )),
                Text(day(on), style: small),
              ],
              if (state['code'] != 'waiting')
                StatusChip(saidOf(strings, state) ?? '', tone: workTone(context, state)),
            ],
          ),
        // The law's day, where the work was given for an earlier one.
        if (law is String && law != on)
          ProseText(strings('legal.inbox.lawSays', {'date': day(law)}), style: small),
        if (item['detail'] case final String words)
          Text(isolated(words), style: theme.textTheme.bodyMedium),
        if (item['blocked_reason'] case final String reason)
          ProseText(
            strings('legal.inbox.stopped', {'reason': quoted(reason)}),
            style: theme.textTheme.bodyMedium,
          ),
        // What the legal officer put there says who and when by its mark, unless somebody handed it on since.
        if (item['from_the_officer'] != null) OfficerMark(item['from_the_officer'], link: link),
        if (item['from'] != null)
          ProseText(
            strings('legal.inbox.from', {
              'name': named(mapOf(item['from'])['name']),
              'date': since ?? '',
            }),
            style: small,
          )
        else if (since != null && item['from_the_officer'] == null)
          ProseText(strings('legal.inbox.since', {'date': since}), style: small),
        if (finished != null) ...[
          ProseText(_ended(strings, finished['by'], day(finished['at'])), style: small),
          if (finished['note'] case final String note)
            Text(isolated(note), style: theme.textTheme.bodyMedium),
        ] else if (noDeadlineOf(strings, item) case final why?)
          Text(why, style: small),
      ],
    );
  }
}

String _ended(Strings strings, Object? by, String date) => by == null
    ? strings('legal.workOn.doneOn', {'date': date})
    : strings('legal.workOn.doneBy', {'name': named(by), 'date': date});

/// The work about the thing a page shows: who was asked and by when, and whether it was done.
///
/// Whoever runs the work gives it to somebody else from here. It is finished where it always was,
/// by whoever has it.
class WorkOn extends StatelessWidget {
  const WorkOn(this.work, {super.key, required this.auth});

  /// Rows of `work` as the server sends them with a record, what is still to do first.
  final List<Json> work;
  final AuthController auth;

  @override
  Widget build(BuildContext context) => work.isEmpty
      ? const SizedBox.shrink()
      : Panel(
          title: Strings.of(context)('legal.workOn.title'),
          rows: [
            for (final row in work) PanelRow(children: [WorkHeld(row, auth: auth)]),
          ],
        );
}

/// One piece of such work, on a page or within the row it is about.
class WorkHeld extends StatelessWidget {
  const WorkHeld(this.row, {super.key, required this.auth, this.bare = false});

  final Json row;
  final AuthController auth;

  /// What has to be done is plain from where it stands, so it is not said again.
  final bool bare;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    String day(Object? value) => isolated(formats.date('$value'));
    final done = mapOf(row['state'])['code'] == 'done';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        FigureRow(
          start: Text(
            row['holder'] == null ? strings('legal.duty.work.unheld') : named(row['holder']),
            style: text.titleSmall,
          ),
          end: StatusChip(
            saidOf(strings, row['state']) ?? '',
            tone: workTone(context, row['state']),
          ),
        ),
        for (final line in [
          if (!bare) saidOf(strings, row['what']),
          together(strings, [
            if (row['target_on'] != null && !done)
              strings('legal.duty.work.by', {'date': day(row['target_on'])}),
            if (row['asked_by'] != null)
              strings('legal.workOn.askedBy', {
                'name': named(row['asked_by']),
                'date': day(row['asked_at']),
              }),
          ]),
        ])
          if (line != null && line.isNotEmpty) ProseText(line, style: text.bodySmall),
        if (row['detail'] case final String words) Text(isolated(words), style: text.bodyMedium),
        if (row['stopped_because'] case final String why)
          ProseText(
            strings('legal.inbox.stopped', {'reason': quoted(why)}),
            style: text.bodyMedium,
          ),
        if (row['done_at'] != null)
          ProseText(_ended(strings, row['done_by'], day(row['done_at'])), style: text.bodySmall),
        if (row['done_note'] case final String note) Text(isolated(note), style: text.bodyMedium),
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
