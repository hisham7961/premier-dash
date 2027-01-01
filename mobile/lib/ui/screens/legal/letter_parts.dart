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
import '../../kit/kit.dart' hide Figure;
import '../../widgets/figure_text.dart';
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
    final opens = open.desk.intoPaper(context, paper['id']);

    return EntryRow(
      name: named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
      goesOn: opens != null,
      onTap: opens,
    );
  }
}

// ─── What it asks for ───

/// What a letter asks for, in its own words, and whether a person agrees that this is what it asks.
class LetterDemand extends LetterPart {
  const LetterDemand(super.open, {super.key, this.grip});

  final Cuts? grip;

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

    return HeldPart(
      grip: grip,
      title: w(context, 'demand.title'),
      about: open.masked
          ? w(context, 'demand.withheld')
          : asked == null
          ? w(context, 'demand.none')
          : reviewed == null
          ? w(context, 'demand.unconfirmed')
          : w(context, 'demand.confirmed', {'when': day(context, reviewed)}),
      children: [
        if (!open.masked && asked != null)
          for (final (line, place) in _lines(strings))
            PaperSlip(line, place: aboutQuote(strings, line, place)),
        if (open.maySettle)
          ActRow([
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
      ],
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

    return HeldPart(
      title: w(context, 'read.title'),
      about: withheld == null
          ? w(context, 'read.subtitle')
          : [w(context, 'read.withheld'), ?saidOf(strings, withheld['withheld_because'])].join(' '),
      children: [
        if (withheld == null)
          for (final row in amounts) ...[
            EntryRow(
              name: strings('legal.document.valueKind.${row['kind']}'),
              figure: Text(
                isolateFigure(valueText(strings, mapOrNull(row['value'])) ?? ''),
                style: EntryRow.figureStyle(context),
              ),
              state: row['state'] == 'confirmed'
                  ? NewsMark(w(context, 'read.onPaper'), news: News.good)
                  : null,
            ),
            if (row['quote'] case final String quote)
              PaperSlip(quote, place: aboutQuote(strings, quote, row)),
            if (open.mayFile)
              ActRow([
                RecordAct(w(context, 'read.record'), () => settle(row)),
                if (row['state'] == 'proposed')
                  RecordAct(w(context, 'read.leave'), () => settle(row, none: true), quiet: true),
              ]),
          ],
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

  static Asked _mark(Json item) => switch (_standing(item)) {
    'satisfied' => Asked.held,
    'missing' => Asked.short,
    _ => Asked.missing,
  };

  static News _news(Json item) => switch (_standing(item)) {
    'satisfied' => News.good,
    _ when item['is_required'] != true => News.calm,
    'missing' => News.critical,
    _ => News.watch,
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

    final next = open.maySettle
        ? items.where((item) => _standing(item) == 'outstanding').firstOrNull
        : null;

    return HeldPart(
      title: w(context, 'checklist.title'),
      about: _progress(context, items),
      // As many marks as the words beside them count: what may be left out has none.
      marks: _progress(context, items) == null || items.isEmpty
          ? null
          : AskedMarks([
              for (final item in items)
                if (item['is_required'] == true) _mark(item),
            ]),
      children: [
        if (items.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final item in items)
                // The first that is still to find stands open, with what finds it.
                _item(context, strings, item, isNext: identical(item, next)),
            ],
          ),
        if (open.maySettle)
          ActRow([
            RecordAct.asking(
              w(context, 'checklist.add'),
              () => addItemSheet(strings, open.desk, letter),
            ),
          ]),
      ],
    );
  }

  Widget _item(BuildContext context, Strings strings, Json item, {required bool isNext}) {
    final state = item['state'];
    final paper = mapOrNull(item['document']);

    Future<Json> decide(String to) =>
        open.desk.papers.decideRequirement(open.id, idOf(item['id']), {'state': to});
    RecordAct choose(String label, {bool quiet = false}) => RecordAct.asking(
      w(context, label),
      () => chooseItemSheet(strings, open.desk, open.words, letter, item),
      quiet: quiet,
    );

    final quote = item['quote'];
    final place = placeOf(strings, item);
    final acts = [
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
    ];
    // The document chosen for it can no longer go with the letter, which is said without opening the line.
    final stale = state == 'satisfied' && item['is_answered'] != true
        ? w(context, paper?['is_privileged'] == true ? 'checklist.privileged' : 'checklist.stale')
        : null;
    final inside = [
      if (quote is String)
        PaperSlip(quote, place: aboutQuote(strings, quote, item))
      else if (item['quote_withheld'] == true)
        ProseText(strings('legal.document.quoteWithheld'), style: context.type.bodySmall)
      else if (place != null)
        ProseText(place, style: context.type.bodySmall),
      if (paper != null) paperLink(context, paper),
      if (item['note'] != null && !open.masked)
        ProseText(named(item['note']), style: context.type.bodyMedium),
      if (item['decided_by'] != null)
        ProseText(
          strings('legal.document.decided', {
            'who': named(item['decided_by']),
            'when': day(context, item['decided_at']),
          }),
          style: context.type.bodySmall,
        ),
      if (acts.isNotEmpty) ActRow(acts),
    ];
    final name = open.masked
        ? w(context, 'checklist.withheld')
        : named(inLanguage(strings, item['title'], item['title_ar']));
    final said = NewsMark(w(context, 'checklist.state.${_standing(item)}'), news: _news(item));
    final about = item['is_required'] == true ? null : w(context, 'checklist.optional');
    final beneath = stale == null ? null : NewsMark(stale, news: News.watch);

    return inside.isEmpty
        ? EntryRow(name: name, about: about, state: said, beneath: beneath)
        : FoldRow(
            name: name,
            about: about,
            state: said,
            beneath: beneath,
            isOpen: isNext,
            within: within(inside),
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
      child: HeldPart(
        title: w(context, 'tasks.title'),
        about: tasks.isEmpty ? w(context, 'tasks.none') : noDeadline,
        children: [
          if (tasks.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final task in tasks) _task(context, strings, task, mayFinish: mayGive),
              ],
            ),
          if (mayGive && !isOver(letter))
            ActRow([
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
            ]),
        ],
      ),
    );
  }

  Widget _task(BuildContext context, Strings strings, Json task, {required bool mayFinish}) {
    final masked = task['masked'] == true;
    final settled = task['is_settled'] == true;
    final name = masked ? w(context, 'tasks.withheld') : named(task['title']);
    final about = together(strings, [
      if (task['assignee_name'] == null)
        w(context, 'tasks.nobody')
      else
        named(task['assignee_name']),
      if (task['completed_at'] != null)
        w(context, 'tasks.done', {'when': day(context, task['completed_at'])}),
    ]);
    final state = NewsMark(
      w(context, 'tasks.state.${task['state']}'),
      news: switch (task['state']) {
        'blocked' => News.watch,
        'done' => News.good,
        _ => News.calm,
      },
    );
    final by = task['target_on'] != null && !settled
        ? Text(
            w(context, 'tasks.by', {'date': day(context, task['target_on'])}),
            style: EntryRow.figureStyle(context),
          )
        : null;
    final late = task['target_misses_the_deadline'] == true
        ? NewsMark(w(context, 'tasks.late'), news: News.watch)
        : null;
    final handing = settled
        ? null
        : handOn(
            strings,
            open.desk.auth,
            task['hand_on'],
            title: masked ? null : '${task['title'] ?? ''}',
          );
    final inside = [
      if (!masked)
        for (final words in [
          task['detail'],
          task['blocked_reason'],
          task['completion_note'],
        ].nonNulls)
          ProseText(named(words), style: context.type.bodyMedium),
      if (!settled && ((mayFinish && !masked) || handing != null))
        ActRow([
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
          handing,
        ], done: (answer) => workDone(context, answer)),
    ];

    return inside.isEmpty
        ? EntryRow(name: name, about: about, state: state, figure: by, beneath: late)
        : FoldRow(
            name: name,
            about: about,
            state: state,
            figure: by,
            beneath: late,
            // Work that is still to be done stands open, with what finishes it.
            isOpen: !settled,
            within: within(inside),
          );
  }
}

// ─── What happened ───

/// Everything that happened in the exchange, the latest first, under the next day somebody is
/// waiting for.
class LetterTimeline extends LetterPart {
  const LetterTimeline(super.open, {super.key, this.grip});

  final Cuts? grip;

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
  String? _proof(BuildContext context, Json event) => switch (event['proof_kind']) {
    'document' => w(context, 'proof.kind.document'),
    'reference' =>
      open.masked
          ? w(context, 'proof.reference')
          : w(context, 'proof.kind.reference', {
              'reference': named(event['proof_reference']),
              'party': named(event['proof_party']),
            }),
    _ => null,
  };

  /// The latest of it in one line, for the page on which it is folded.
  String? latest(BuildContext context) => switch (rowsOf(letter['timeline']).lastOrNull) {
    final event? => together(Strings.of(context), [
      _said(context, event),
      if (event['at'] != null) isolated(day(context, event['at'])),
    ]),
    null => null,
  };

  Widget drawn(BuildContext context) {
    final strings = Strings.of(context);
    final next = mapOf(mapOf(letter['next_deadline'])['deadline']);

    return TimeLine([
      if (next['on'] != null)
        Happening(
          isolated(day(context, next['on'])),
          w(context, 'thread.next'),
          about: answerBy(strings, next, soon: open.words.soon).text,
          isNotYet: true,
          saysSo: true,
        ),
      for (final event in rowsOf(letter['timeline']).reversed)
        Happening(
          event['at'] == null ? '' : isolated(moment(context, event['at'])),
          _said(context, event),
          about: [
            if (event['by'] == null) w(context, 'timeline.byItself') else named(event['by']),
            if (event['kind'] == 'moved') ?_proof(context, event),
            if (event['note'] != null && !open.masked) named(event['note']),
          ].join('\n'),
          onOpen:
              event['kind'] == 'moved' &&
                  event['proof_kind'] == 'document' &&
                  event['proof_document_id'] != null
              ? open.desk.intoPaper(context, event['proof_document_id'])
              : null,
        ),
    ]);
  }

  @override
  Widget build(BuildContext context) => HeldPart(
    grip: grip,
    title: w(context, 'timeline.title'),
    children: [
      if (recordEvent(Strings.of(context), open) case final act?) ActRow([act]),
      drawn(context),
    ],
  );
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
    final withheld = strings('legal.document.file.withheld');
    final reference = letter['authority_reference'];
    final severity = letter['severity'];
    String? on(Object? value) => value == null ? null : isolated(day(context, value));

    final known = <(String, String?)>[
      (
        w(context, 'form.number'),
        reference == null
            ? null
            : open.masked
            ? withheld
            : named(reference),
      ),
      (
        strings('legal.document.field.country'),
        switch (nameOf(strings, letter['jurisdiction'])) {
          final country? => named(country),
          null => null,
        },
      ),
      // Only a letter that came to us has a day it came, an amount it asks for and a grade. On one of ours "not
      // recorded" would read as something still to be filled in.
      if (!open.ours) ...[
        (w(context, 'form.issued'), on(letter['issued_on'])),
        (w(context, 'form.received'), on(letter['received_on'])),
        (
          w(context, 'amount'),
          letter['stated_amount_withheld'] == true
              ? saidOf(strings, letter['stated_amount_withheld_because']) ??
                    w(context, 'amountWithheld')
              : switch (_amount(context, mapOrNull(letter['stated_amount']))) {
                  final said? => [said, ?_readAt(strings)].join('\n'),
                  null => null,
                },
        ),
        (
          w(context, 'severity'),
          severity == null
              ? null
              : [
                  open.words.severity(strings, severity),
                  ?inLanguage(strings, letter['severity_reason'], letter['severity_reason_ar']),
                ].join('\n'),
        ),
      ],
    ];
    final unknown = [
      for (final (name, said) in known)
        if (said == null) name,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Pairs([
          for (final (name, said) in known)
            if (said != null) (name, said),
          if (unknown.isNotEmpty)
            (
              strings('legal.document.field.notRecorded'),
              formatsOf(context)
                  .list([for (final (at, one) in unknown.indexed) at == 0 ? one : amidLine(one)]),
            ),
        ]),
        if (mapOrNull(letter['about']) case final about?)
          EntryRow(
            name: '${w(context, 'case.${about['kind']}')} ${named(about['reference'])}',
            goesOn: linkerOf(context, open.desk)('${about['link']}') != null,
            onTap: linkerOf(context, open.desk)('${about['link']}'),
          ),
        if (open.maySettle)
          ActRow([
            RecordAct.asking(
              strings('app.edit'),
              () => letterDetailsSheet(strings, open.desk, open.words, letter),
            ),
          ]),
      ],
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
    return RowPanel(
      title: w(context, 'thread.title'),
      children: [
        // The one on this page is among them by its place alone: it is what everything above is about.
        for (final other in rowsOf(letter['letters']))
          EntryRow(
            name: named(
              subjectOf(strings, {...other, 'masked': open.masked}) ??
                  w(context, 'subjectWithheld'),
            ),
            about: together(strings, [
              w(context, 'direction.${other['direction']}'),
              open.words.state(strings, other['state']),
            ]),
            state: other['id'] == letter['id'] ? NewsMark(w(context, 'thread.here')) : null,
            goesOn: other['id'] != letter['id'] && open.intoLetter(context, other['id']) != null,
            onTap: other['id'] == letter['id'] ? null : open.intoLetter(context, other['id']),
          ),
      ],
    );
  }
}

/// The papers kept with a letter, and what each is there for.
class LetterPapers extends LetterPart {
  const LetterPapers(super.open, {super.key});

  /// Why a file is still here though its day has passed. Null where there is none of that kind.
  static String? why(Strings strings, Json letter) =>
      rowsOf(letter['evidence']).any(_outlivesItsDay)
      ? strings('legal.letter.evidence.kept')
      : null;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [for (final paper in rowsOf(letter['evidence'])) _KeptPaper(paper, open: open)],
  );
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

    final opens = widget.open.desk.intoPaper(context, paper['id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: EntryRow(
                name: name,
                about: [
                  together(strings, [
                    for (final purpose in listOf(paper['held_as']))
                      strings('legal.letter.evidence.as.$purpose'),
                  ]),
                  if (_outlivesItsDay(paper))
                    strings('legal.letter.evidence.ended', {
                      'date': formatsOf(context).date(paper['retain_until'] as String?),
                    }),
                ].join('\n'),
                // A file nobody could read is said to be so here, because its words will be missing everywhere else.
                state: isUnread(paper)
                    ? NewsMark(
                        strings('legal.document.file.${fileKey(paper)}'),
                        news: fileTone(fileKey(paper)) == Urgency.danger
                            ? News.critical
                            : News.watch,
                      )
                    : null,
                goesOn: opens != null,
                onTap: opens,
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
