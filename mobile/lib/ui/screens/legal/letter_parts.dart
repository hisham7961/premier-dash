/// What a letter's page says of any letter: the day it has to be answered by, what it asks for, what
/// has to go with the answer, who is working on it, what happened to it, and the papers kept with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/work.dart';
import '../../../theme/app_theme.dart';
import '../../kit/signs.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../workforce/parts/behind_it.dart' show BehindIt;
import 'act_sheet.dart';
import 'duty_pieces.dart' show linkerOf;
import 'finish_work.dart';
import 'letter_acts.dart';
import 'letter_screen.dart';
import 'letter_words.dart';
import 'paper_pieces.dart';
import 'work_pieces.dart';

/// One letter while its page is open, and what its reader may do there.
class OpenLetter {
  const OpenLetter(this.desk, this.letter, this.words);

  final Desk desk;
  final Json letter;
  final LetterWords words;

  int get id => idOf(letter['id']);
  bool get masked => letter['masked'] == true;
  bool get ours => isOurs(letter);

  /// What became of it may be recorded by this reader.
  bool get mayRecord => desk.mayFile && !masked;

  /// Its papers and its answer may be worked on by this reader.
  bool get mayFile => mayRecord && letter['may_be_written'] != false;

  /// What it says and what it needs may still be settled.
  bool get maySettle => mayFile && mayChange(letter);

  Future<Json> act(String name, [Json body = const {}]) => desk.papers.onLetter(id, name, body);

  /// Opens another letter of the same exchange, and reads this one again afterwards: what was done
  /// to that one can have changed what is said here.
  Future<void> openLetter(BuildContext context, int other) async {
    final page = RecordPage.of(context);
    await openPage<void>(context, LetterScreen(desk: desk, id: other));
    if (page.mounted) await page.again();
  }

  /// The way there, for whoever may open that one.
  VoidCallback? intoLetter(BuildContext context, Object? other) =>
      desk.intoRecord('legal.letter', other, () => openLetter(context, idOf(other)));
}

/// A part of the page. Each is given the letter and says one thing about it.
abstract class LetterPart extends StatelessWidget {
  const LetterPart(this.open, {super.key});

  final OpenLetter open;

  Json get letter => open.letter;

  String w(BuildContext context, String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.letter.$key', args);

  String day(BuildContext context, Object? value) => formatsOf(context).date(value as String?);
  String moment(BuildContext context, Object? value) =>
      formatsOf(context).dateTime(value as String?);

  /// The name of a paper, which opens it.
  Widget paperLink(BuildContext context, Json paper) {
    final strings = Strings.of(context);

    return LinkText(
      named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
      onTap: open.desk.intoPaper(context, paper['id']),
    );
  }
}

// ─── The day, and what it asks for ───

/// The day a letter has to be answered by, or what stands in the way of saying which it is.
///
/// Days are counted to a day somebody confirmed. One the platform read is shown as the day it read,
/// beside the words it was read from, with the button that settles it.
class LetterDeadline extends LetterPart {
  const LetterDeadline(super.open, {super.key});

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final deadline = mapOf(letter['deadline']);
    final days = daysTo(deadline['days_remaining']);
    final on = deadline['on'];
    final said = answerBy(strings, deadline, soon: open.words.soon);
    final unconfirmed = deadline['position'] == 'unconfirmed';
    final reviewed = letter['response_due_reviewed_at'];
    final period = mapOrNull(deadline['counted']);
    final passages = rowsOf(mapOf(letter['paper'])['deadlines']);
    final counts = days != null && days != 0;
    // One that was answered or closed counts to no day. The one it had is told once somebody
    // confirmed it, and otherwise neither the day nor how it was reached says anything.
    final finished = const {'answered', 'closed'}.contains(deadline['position']);
    final told = on != null && !(finished && reviewed == null);

    String from(Json period) =>
        w(context, period['from'] == null ? 'deadline.counted' : 'deadline.countedFrom', {
          'period': strings.plural(
            'legal.document.period.${period['day_type']}',
            (period['days'] as num).toInt(),
          ),
          'from': strings('legal.document.runsFrom.${period['runs_from']}'),
          'date': period['from'] == null ? '' : day(context, period['from']),
        });

    // Where the period runs in working days: what counting it passed over, or what nobody has on record
    // yet, and the day it ends on by what is on record now.
    final working = mapOrNull(period?['working']);
    final ends = working?['ends_on'];

    String? offDays(Json? working) => working == null || working['missing'] != null
        ? null
        : together(strings, [
            if (working['weekend_days'] case final int weekend when weekend > 0)
              strings.plural('legal.letter.deadline.weekendDays', weekend),
            for (final off in rowsOf(working['holidays']))
              '${named(inLanguage(strings, off['name'], off['name_ar']) ?? '')} (${day(context, off['on'])})',
          ]);

    return LeadFigure(
      label: w(context, switch (days) {
        null || 0 => 'deadline.title',
        < 0 => 'deadline.late',
        _ => 'deadline.left',
      }),
      metric: counted(counts ? days.abs() : null),
      kind: MetricKind.count,
      statement: counts
          ? null
          : unconfirmed
          ? isolated(day(context, on))
          : said.text,
      answer: [
        if (days != null)
          ProseText(
            w(context, 'deadline.by', {'date': day(context, on)}),
            style: Theme.of(context).textTheme.bodyLarge,
          )
        else if (unconfirmed)
          SaidText(said)
        else if (finished && told)
          ProseText(
            w(context, 'deadline.was', {'date': day(context, on)}),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        if (open.maySettle && letter['answered'] != true)
          ActRow([
            if (unconfirmed)
              RecordAct(
                w(context, 'deadline.confirm'),
                () => review(open.desk, letter, 'response_due_at'),
              ),
            RecordAct.asking(
              w(context, on == null ? 'deadline.set' : 'deadline.change'),
              () => answerDaySheet(strings, open.desk, letter),
              quiet: on != null,
            ),
            if (reviewed == null)
              RecordAct(
                w(context, 'deadline.none'),
                () => review(open.desk, letter, 'response_due_at', {'none': true}),
                quiet: true,
              ),
          ]),
      ],
      scope: [
        for (final passage in passages)
          if (passage['quote'] case final String quote)
            QuoteText(quote, place: aboutQuote(strings, quote, passage)),
        if (on == null || told)
          for (final line in [
            if (passages.length > 1) w(context, 'deadline.several'),
            if (period != null) from(period),
            if (period?['day_type'] == 'unstated') w(context, 'deadline.unsure'),
            if (offDays(working) case final days? when days.isNotEmpty)
              w(context, 'deadline.passedOver', {'days': days}),
            if (mapOrNull(working?['missing']) case final missing?)
              w(context, 'deadline.missing.${missing['what']}', {
                // The list that is not whole can be that of a place above the letter's own.
                'place': switch (rowsOf(working?['not_whole'])) {
                  final lists when missing['what'] == 'holidays' && lists.isNotEmpty => formatsOf(
                    context,
                  ).list([for (final one in lists) named(nameOf(strings, one) ?? '')]),
                  _ => named(nameOf(strings, letter['jurisdiction']) ?? ''),
                },
                'year': '${missing['year'] ?? ''}',
              }),
            if (!finished && on != null && ends != null && ends != on)
              w(context, 'deadline.countsOtherwise', {'date': day(context, ends)}),
            if (on != null && deadline['zone'] != null)
              w(context, 'deadline.zone', {
                'zone': named(nameOf(strings, letter['jurisdiction']) ?? deadline['zone']),
              }),
            if (reviewed != null)
              w(context, 'deadline.confirmed', {'when': day(context, reviewed)}),
          ])
            ProseText(line, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }
}

/// What a letter asks for, in its own words, and whether a person agrees that this is what it asks.
class LetterDemand extends LetterPart {
  const LetterDemand(super.open, {super.key});

  /// Each line beside the place in the letter it came from, where there is one for each.
  List<(String, Json)> _lines(Strings strings) {
    final said = strings.isArabic && letter['requested_action_ar'] != null
        ? '${letter['requested_action_ar']}'
        : '${letter['requested_action'] ?? ''}';
    final lines = said.split('\n').where((line) => line.trim().isNotEmpty).toList();
    final places = rowsOf(letter['requested_action_places']);

    return [
      for (final (at, line) in lines.indexed)
        (
          line,
          places.length == lines.length
              ? {'cited_page': places[at]['page'], 'cited_line': places[at]['line']}
              : const {},
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final asked = letter['requested_action'];
    final reviewed = letter['requested_action_reviewed_at'];

    return Panel(
      title: w(context, 'demand.title'),
      note: open.masked
          ? w(context, 'demand.withheld')
          : asked == null
          ? null
          : reviewed == null
          ? w(context, 'demand.unconfirmed')
          : w(context, 'demand.confirmed', {'when': day(context, reviewed)}),
      rows: [
        if (!open.masked)
          PanelRow(
            children: [
              if (asked == null)
                ProseText(w(context, 'demand.none'), style: Theme.of(context).textTheme.bodyMedium)
              else
                for (final (line, place) in _lines(strings))
                  QuoteText(line, place: aboutQuote(strings, line, place)),
            ],
          ),
      ],
      foot: !open.maySettle
          ? null
          : ActRow([
              if (asked != null && reviewed == null)
                RecordAct(
                  w(context, 'demand.confirm'),
                  () => review(open.desk, letter, 'requested_action'),
                ),
              RecordAct.asking(
                w(context, asked == null ? 'demand.note' : 'demand.edit'),
                () => demandSheet(strings, open.desk, letter),
                quiet: asked != null,
              ),
            ]),
    );
  }
}

/// The amounts of money read in a letter, each with the words it was read from, until one of them is
/// recorded as what the letter wants.
///
/// How serious a letter is counts an amount that is recorded, so none of these does anything before
/// somebody takes one over. The same button settles it on the document.
class LetterAmounts extends LetterPart {
  const LetterAmounts(super.open, {super.key});

  /// Nothing waits on a letter whose amount is recorded, or that is finished with.
  static bool waitsOn(Json letter) =>
      letter['stated_amount'] == null &&
      letter['stated_amount_withheld'] != true &&
      mayChange(letter) &&
      rowsOf(mapOf(letter['paper'])['amounts']).isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amounts = rowsOf(mapOf(letter['paper'])['amounts']);
    // Withheld together or not at all: they are figures of one letter.
    final withheld = amounts.where((row) => row['masked'] == true).firstOrNull;
    Future<Json> settle(Json row, {bool none = false}) => open.act('extraction-review', {
      'field': 'stated_amount',
      'saw_value': row['value_sha256'],
      if (none) 'none': true,
    });

    return Panel(
      title: w(context, 'read.title'),
      note: withheld == null
          ? w(context, 'read.subtitle')
          : [w(context, 'read.withheld'), ?saidOf(strings, withheld['withheld_because'])].join(' '),
      rows: [
        if (withheld == null)
          for (final row in amounts)
            ReadRow(
              name: strings('legal.document.valueKind.${row['kind']}'),
              passage: row,
              value: isolateFigure(valueText(strings, mapOrNull(row['value'])) ?? ''),
              marks: [
                if (row['state'] == 'confirmed')
                  StatusChip(w(context, 'read.onPaper'), tone: PremierColors.of(context).positive),
              ],
              acts: [
                if (open.mayFile) ...[
                  RecordAct(w(context, 'read.record'), () => settle(row)),
                  if (row['state'] == 'proposed')
                    RecordAct(w(context, 'read.leave'), () => settle(row, none: true), quiet: true),
                ],
              ],
            ),
      ],
    );
  }
}

// ─── What has to go with the answer ───

class LetterChecklist extends LetterPart {
  const LetterChecklist(super.open, {super.key});

  /// An item marked found whose paper is no longer in use is not found any more.
  static String _standing(Json item) => item['state'] == 'satisfied' && item['is_answered'] != true
      ? 'outstanding'
      : '${item['state']}';

  Color? _tone(PremierColors colors, Json item) => switch (_standing(item)) {
    'satisfied' => colors.positive,
    _ when item['is_required'] != true => null,
    'missing' => colors.negative,
    _ => colors.warning,
  };

  String? _progress(BuildContext context, List<Json> items) {
    final checklist = mapOf(letter['checklist']);
    final formats = formatsOf(context);
    if (items.isEmpty) return w(context, 'checklist.none');
    if (checklist['required'] == 0) return null;

    return checklist['complete'] == true
        ? w(context, 'checklist.complete')
        : w(context, 'checklist.progress', {
            'done': formats.count(checklist['satisfied'] as num?),
            'total': formats.count(checklist['required'] as num?),
          });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final items = rowsOf(letter['requirements']);

    return Panel(
      title: w(context, 'checklist.title'),
      note: _progress(context, items),
      rows: [for (final item in items) _item(context, strings, item)],
      foot: open.maySettle
          ? ActRow([
              RecordAct.asking(
                w(context, 'checklist.add'),
                () => addItemSheet(strings, open.desk, letter),
              ),
            ])
          : null,
    );
  }

  Widget _item(BuildContext context, Strings strings, Json item) {
    final state = item['state'];
    final paper = mapOrNull(item['document']);

    Future<Json> decide(String to) =>
        open.desk.papers.decideRequirement(open.id, idOf(item['id']), {'state': to});
    RecordAct choose(String label, {bool quiet = false}) => RecordAct.asking(
      w(context, label),
      () => chooseItemSheet(strings, open.desk, open.words, letter, item),
      quiet: quiet,
    );

    return ReadRow(
      name: open.masked
          ? w(context, 'checklist.withheld')
          : named(inLanguage(strings, item['title'], item['title_ar'])),
      passage: item,
      marks: [
        StatusChip(
          w(context, 'checklist.state.${_standing(item)}'),
          tone: _tone(PremierColors.of(context), item),
        ),
        if (item['is_required'] != true)
          Text(w(context, 'checklist.optional'), style: Theme.of(context).textTheme.bodySmall),
      ],
      more: [
        if (paper != null) paperLink(context, paper),
        if (state == 'satisfied' && item['is_answered'] != true)
          SaidText((
            text: w(
              context,
              paper?['is_privileged'] == true ? 'checklist.privileged' : 'checklist.stale',
            ),
            tone: Urgency.warning,
          )),
      ],
      lines: [
        if (item['note'] != null && !open.masked) named(item['note']),
        if (item['decided_by'] != null)
          strings('legal.document.decided', {
            'who': named(item['decided_by']),
            'when': day(context, item['decided_at']),
          }),
      ],
      acts: [
        if (open.maySettle) ...[
          if (state == 'outstanding') ...[
            choose('checklist.choose'),
            RecordAct(w(context, 'checklist.missing'), () => decide('missing'), quiet: true),
            RecordAct(
              w(context, 'checklist.remove'),
              () => open.desk.papers.removeRequirement(open.id, idOf(item['id'])),
              quiet: true,
            ),
          ] else ...[
            if (state == 'satisfied') choose('checklist.change', quiet: true),
            RecordAct(w(context, 'checklist.reopen'), () => decide('outstanding'), quiet: true),
          ],
        ],
      ],
    );
  }
}

// ─── Work somebody was given ───

class LetterTasks extends LetterPart {
  const LetterTasks(super.open, {super.key});

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tasks = rowsOf(letter['tasks']);
    final mayGive = open.desk.mayOblige && !open.masked;

    // They are all about this letter, so why it gives no day is said once.
    final noDeadline = [
      for (final task in tasks)
        if (task['is_settled'] != true) ?noDeadlineOf(strings, task),
    ].firstOrNull;

    return BehindIt.tasks(
      tasks,
      auth: open.desk.auth,
      filters: open.desk.filters,
      child: Panel(
        title: w(context, 'tasks.title'),
        note: tasks.isEmpty ? w(context, 'tasks.none') : noDeadline,
        rows: [for (final task in tasks) _task(context, strings, task, mayFinish: mayGive)],
        foot: mayGive && !isOver(letter)
            ? ActRow([
                // Who may be given it is asked when somebody is about to give it.
                RecordAct(w(context, 'tasks.add'), () async {
                  final people = await open.desk.holders(
                    'correspondence_action',
                    company: letter['company_id'],
                    letter: letter['id'],
                  );
                  if (!context.mounted) return null;

                  return showSheet<Object>(
                    context,
                    giveTaskSheet(strings, open.desk, letter, people),
                  );
                }),
              ])
            : null,
      ),
    );
  }

  Widget _task(BuildContext context, Strings strings, Json task, {required bool mayFinish}) {
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final masked = task['masked'] == true;
    final settled = task['is_settled'] == true;

    return PanelRow(
      children: [
        FigureRow(
          start: Text(
            masked ? w(context, 'tasks.withheld') : named(task['title']),
            style: theme.textTheme.labelLarge,
          ),
          end: StatusChip(
            w(context, 'tasks.state.${task['state']}'),
            tone: switch (task['state']) {
              'open' || 'in_progress' => colors.info,
              'blocked' => colors.warning,
              'done' => colors.positive,
              _ => null,
            },
          ),
        ),
        for (final line in [
          if (task['assignee_name'] == null)
            w(context, 'tasks.nobody')
          else
            named(task['assignee_name']),
          if (task['target_on'] != null && !settled)
            w(context, 'tasks.by', {'date': day(context, task['target_on'])}),
          if (task['completed_at'] != null)
            w(context, 'tasks.done', {'when': day(context, task['completed_at'])}),
        ])
          ProseText(line, style: theme.textTheme.bodyMedium),
        if (task['target_misses_the_deadline'] == true)
          SaidText((text: w(context, 'tasks.late'), tone: Urgency.warning)),
        if (!masked)
          for (final words in [
            task['detail'],
            task['blocked_reason'],
            task['completion_note'],
          ].nonNulls)
            Text(named(words), style: theme.textTheme.bodyMedium),
        if (!settled)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: ActRow([
              if (mayFinish && !masked)
                RecordAct.asking(
                  w(context, 'tasks.finish'),
                  () => finishWorkSheet(
                    strings,
                    title: w(context, 'tasks.finish'),
                    body: w(context, 'tasks.finishBody'),
                    action: w(context, 'tasks.finish'),
                    desk: open.desk,
                    words: open.words.papers,
                    needed: true,
                    send: (told) => open.desk.papers.finishTask(open.id, idOf(task['id']), told),
                  ),
                ),
              handOn(
                strings,
                open.desk.auth,
                task['hand_on'],
                title: masked ? null : '${task['title'] ?? ''}',
              ),
            ], done: (answer) => workDone(context, answer)),
          ),
      ],
    );
  }
}

// ─── What happened ───

/// Everything that happened in the exchange, the latest first, under the next day somebody is
/// waiting for.
class LetterTimeline extends LetterPart {
  const LetterTimeline(super.open, {super.key, this.records = true});

  /// Whether what happened next is recorded from here, and not from the foot of the page.
  final bool records;

  bool _ourLetter(Object? id) =>
      rowsOf(letter['letters'])
          .any((other) => other['id'] == id && other['direction'] == 'outgoing');

  String _said(BuildContext context, Json event) {
    final strings = Strings.of(context);
    final kind = event['kind'];

    if (kind == 'moved') {
      final to = event['to'];

      return w(
        context,
        'timeline.moved.${to == 'received' && _ourLetter(event['correspondence_id']) ? 'received_ours' : to}',
      );
    }
    if (kind == 'deadline_settled') {
      return event['on'] == null
          ? w(context, 'timeline.deadline_none')
          : w(context, 'timeline.deadline_settled', {'date': day(context, event['on'])});
    }

    final said = strings.or('legal.letter.timeline.$kind', w(context, 'timeline.other'));

    return said
        .replaceAll(
          '{title}',
          open.masked
              ? w(context, 'timeline.withheld')
              : named(inLanguage(strings, event['title'], event['title_ar'])),
        )
        .replaceAll('{n}', formatsOf(context).count(event['version'] as num?));
  }

  /// What shows it: a paper to open, or a receipt by its number.
  Widget? _proof(BuildContext context, Json event) {
    final small = Theme.of(context).textTheme.bodySmall;

    return switch (event['proof_kind']) {
      'document' when event['proof_document_id'] != null => LinkText(
        w(context, 'proof.kind.document'),
        onTap: open.desk.intoPaper(context, event['proof_document_id']),
      ),
      'document' => ProseText(w(context, 'proof.kind.document'), style: small),
      'reference' => ProseText(
        open.masked
            ? w(context, 'proof.reference')
            : w(context, 'proof.kind.reference', {
                'reference': named(event['proof_reference']),
                'party': named(event['proof_party']),
              }),
        style: small,
      ),
      _ => null,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final next = mapOf(mapOf(letter['next_deadline'])['deadline']);

    return Panel(
      title: w(context, 'timeline.title'),
      rows: [
        if (next['on'] != null)
          PanelRow(
            children: [
              Text(w(context, 'thread.next'), style: theme.textTheme.labelLarge),
              Wrap(
                spacing: 12,
                runSpacing: 2,
                children: [
                  Text(isolated(day(context, next['on'])), style: theme.textTheme.bodyLarge),
                  SaidText(answerBy(strings, next, soon: open.words.soon)),
                ],
              ),
            ],
          ),
        for (final event in rowsOf(letter['timeline']).reversed)
          PanelRow(
            children: [
              ProseText(_said(context, event), style: theme.textTheme.labelLarge),
              ProseText(
                together(strings, [
                  if (event['at'] != null) moment(context, event['at']),
                  if (event['by'] == null) w(context, 'timeline.byItself') else named(event['by']),
                ]),
                style: theme.textTheme.bodySmall,
              ),
              if (event['kind'] == 'moved') ?_proof(context, event),
              if (event['note'] != null && !open.masked)
                Text(named(event['note']), style: theme.textTheme.bodyMedium),
            ],
          ),
      ],
      foot: records
          ? switch (recordEvent(strings, open)) {
              final act? => ActRow([act]),
              null => null,
            }
          : null,
    );
  }
}

/// Recording what became of a letter: received, refused, accepted, closed or withdrawn. Null where
/// there is nothing of the kind to record, or no authority to.
RecordAct? recordEvent(Strings strings, OpenLetter open) {
  final events = open.mayRecord ? eventsOf(open.letter) : const <String>[];
  if (events.isEmpty) return null;

  return RecordAct.asking(
    strings(
      events.length == 1 ? 'legal.letter.move.to.${events.single}' : 'legal.letter.move.title',
    ),
    () => moveSheet(strings, open.desk, open.words, open.letter),
  );
}

// ─── What is recorded about it ───

class LetterDetails extends LetterPart {
  const LetterDetails(super.open, {super.key});

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final none = strings('legal.document.field.notRecorded');
    final withheld = strings('legal.document.file.withheld');
    final reference = letter['authority_reference'];
    final severity = letter['severity'];

    Fact fact(String label, String? value, {bool quiet = false, String? note}) =>
        Fact(label, value ?? none, quiet: quiet || value == null, note: note);
    Fact on(String key, Object? value) =>
        fact(w(context, key), value == null ? null : isolated(day(context, value)));

    return Panel(
      title: w(context, 'about'),
      rows: [
        PanelRow(
          children: [
            fact(w(context, 'direction.label'), w(context, 'direction.${letter['direction']}')),
            fact(
              w(context, 'form.number'),
              reference == null
                  ? null
                  : open.masked
                  ? withheld
                  : named(reference),
              quiet: open.masked,
            ),
            fact(strings('legal.document.field.country'), switch (nameOf(
              strings,
              letter['jurisdiction'],
            )) {
              final country? => named(country),
              null => null,
            }),
            if (mapOrNull(letter['about']) case final about?)
              LinkText(
                '${w(context, 'case.${about['kind']}')} ${named(about['reference'])}',
                onTap: linkerOf(context, open.desk)('${about['link']}'),
              ),
            // Only a letter that came to us has a day it came, an amount it asks for and a grade. On
            // one of ours "not recorded" would read as something still to be filled in.
            if (!open.ours) ...[
              on('form.issued', letter['issued_on']),
              on('form.received', letter['received_on']),
              fact(
                w(context, 'amount'),
                letter['stated_amount_withheld'] == true
                    ? saidOf(strings, letter['stated_amount_withheld_because']) ??
                          w(context, 'amountWithheld')
                    : _amount(context, mapOrNull(letter['stated_amount'])),
                quiet: letter['stated_amount_withheld'] == true,
                note: _readAt(strings),
              ),
              fact(
                w(context, 'severity'),
                severity == null ? null : open.words.severity(strings, severity),
                note: severity == null
                    ? null
                    : inLanguage(strings, letter['severity_reason'], letter['severity_reason_ar']),
              ),
            ],
          ],
        ),
      ],
      foot: open.maySettle
          ? ActRow([
              RecordAct.asking(
                strings('app.edit'),
                () => letterDetailsSheet(strings, open.desk, open.words, letter),
              ),
            ])
          : null,
    );
  }

  /// Where the letter gives the recorded amount, once somebody took it over from there.
  String? _readAt(Strings strings) {
    final stated = mapOrNull(letter['stated_amount']);
    if (stated == null) return null;

    for (final row in rowsOf(mapOf(letter['paper'])['amounts'])) {
      final value = mapOf(row['value']);
      if (row['state'] == 'confirmed' &&
          value['amount'] == stated['amount'] &&
          value['currency'] == stated['currency']) {
        return placeOf(strings, row);
      }
    }

    return null;
  }

  /// The figure as the letter gives it, with the places its currency carries.
  String? _amount(BuildContext context, Json? stated) {
    final amount = Decimal.tryParse(stated?['amount']);
    if (amount == null) return null;

    final figure = formatsOf(context)
        .money(amount, decimals: moneyDecimals([(stated?['decimals'] as num?)?.toInt()]));

    return isolateFigure('$figure ${stated?['currency'] ?? ''}'.trim());
  }
}

/// The letters of one exchange, in order: what they asked, what we answered, and what came back.
class LetterExchange extends LetterPart {
  const LetterExchange(super.open, {super.key});

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Panel(
      title: w(context, 'thread.title'),
      rows: [
        for (final other in rowsOf(letter['letters']))
          PanelRow(
            onTap: other['id'] == letter['id'] ? null : open.intoLetter(context, other['id']),
            children: [
              Text(
                named(
                  subjectOf(strings, {...other, 'masked': open.masked}) ??
                      w(context, 'subjectWithheld'),
                ),
                style: theme.textTheme.labelLarge,
              ),
              ProseText(
                together(strings, [
                  w(context, 'direction.${other['direction']}'),
                  open.words.state(strings, other['state']),
                  if (other['id'] == letter['id']) w(context, 'thread.here'),
                ]),
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
      ],
    );
  }
}

/// The papers kept with a letter, and what each is there for.
class LetterPapers extends LetterPart {
  const LetterPapers(super.open, {super.key});

  @override
  Widget build(BuildContext context) {
    final papers = rowsOf(letter['evidence']);

    return Panel(
      title: w(context, 'evidence.title'),
      note: papers.isEmpty
          ? w(context, 'evidence.none')
          : papers.any(_outlivesItsDay)
          ? w(context, 'evidence.kept')
          : null,
      rows: [for (final paper in papers) _KeptPaper(paper, open: open)],
    );
  }
}

/// Its day has passed, and only a letter somebody still has to finish with keeps it.
bool _outlivesItsDay(Json paper) => paper['removal_waits_for'] == 'letter';

class _KeptPaper extends StatefulWidget {
  const _KeptPaper(this.paper, {required this.open});

  final Json paper;
  final OpenLetter open;

  @override
  State<_KeptPaper> createState() => _KeptPaperState();
}

class _KeptPaperState extends State<_KeptPaper> with Acts {
  Future<void> _take() async {
    final (:open, :paper) = (open: widget.open, paper: widget.paper);

    await act(
      () => shareFile(
        context,
        open.desk,
        open.desk.fromOutside
            ? open.desk.fileOf(idOf(paper['id']))
            : open.desk.papers.letterFile(open.id, idOf(paper['id'])),
        '${paper['original_name'] ?? 'document-${paper['id']}'}',
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final paper = widget.paper;
    final name = named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld'));

    return PanelRow(
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  LinkText(name, onTap: widget.open.desk.intoPaper(context, paper['id'])),
                  ProseText(
                    together(strings, [
                      for (final purpose in listOf(paper['held_as']))
                        strings('legal.letter.evidence.as.$purpose'),
                    ]),
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  // A file nobody could read is said to be so here, because its words will be
                  // missing everywhere else.
                  if (isUnread(paper))
                    SaidText((
                      text: strings('legal.document.file.${fileKey(paper)}'),
                      tone: fileTone(fileKey(paper)),
                    )),
                  if (_outlivesItsDay(paper))
                    ProseText(
                      strings('legal.letter.evidence.ended', {
                        'date': formatsOf(context).date(paper['retain_until'] as String?),
                      }),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                ],
              ),
            ),
            if (paper['may_download'] == true && widget.open.desk.mayTakeCopies)
              IconButton(
                onPressed: busy ? null : _take,
                tooltip: '${strings('legal.document.download')}: $name',
                icon: const Icon(Signs.download),
              ),
          ],
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
      ],
    );
  }
}
