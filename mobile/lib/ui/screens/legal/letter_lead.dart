/// The piece a letter's page begins with, and what grips into it: how long is left to answer or where our own
/// letter stands, and beside it on the signal the one thing to do about it now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'duty_pieces.dart' show linkerOf;
import 'letter_acts.dart';
import 'letter_answer.dart' show LetterReply, approvalOf;
import 'letter_parts.dart';
import 'letter_words.dart';
import 'letter_writing.dart';
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';

/// What grips into the lead of a letter, so that the page does not show it a second time.
enum LetterBelow { day, step, happened, words, demand }

class LetterLead extends StatelessWidget {
  const LetterLead(this.open, {super.key, this.beneath = const []});

  final OpenLetter open;

  /// What follows it, and on a tablet fills the room under the shorter piece.
  final List<Widget> beneath;

  Json get _letter => open.letter;
  Json get _deadline => mapOf(_letter['deadline']);

  /// Its day waits for a person: one was read and nobody confirmed it, or none could be given.
  bool get _dayWaits =>
      !open.ours &&
      open.maySettle &&
      _letter['answered'] != true &&
      _letter['response_due_reviewed_at'] == null &&
      (_deadline['position'] == 'unconfirmed' || _deadline['on'] == null);

  /// Answered already. The answer is read from here, and no step waits.
  bool get _isAnswered => !open.ours && _letter['answered'] == true;

  /// One that has left us waits for the authority, and what it did is the next thing to record.
  static bool hasLeft(Json letter) =>
      isOurs(letter) && !const {'internal_draft', 'approved'}.contains(letter['state']);

  LetterBelow get below => _dayWaits
      ? LetterBelow.day
      : !_isAnswered && nextStep(_letter, mayFile: open.desk.mayFile) != null
      ? LetterBelow.step
      : hasLeft(_letter)
      ? LetterBelow.happened
      : open.ours
      ? LetterBelow.words
      : LetterBelow.demand;

  @override
  Widget build(BuildContext context) {
    final step = _step(context);

    return HeldTogether(
      above: (grip) => _Black(
        open,
        grip: grip,
        // What is on the signal is not offered beside it, and what is not is offered here.
        acts: [if (below != LetterBelow.step) ?step?.act],
      ),
      below: (grip) => switch (below) {
        LetterBelow.day => _day(context, grip),
        LetterBelow.step => HeldPart(
          grip: grip,
          rank: Rank.signal,
          title: Strings.of(context)('legal.folder.nextStep'),
          children: [
            // Its ink is that of the ground it stands on.
            Builder(builder: (context) => ProseText(step!.says, style: context.type.titleMedium)),
            ActRow([step!.act]),
          ],
        ),
        LetterBelow.happened => LetterTimeline(open, grip: grip),
        LetterBelow.words => LetterReply(open, grip: grip),
        LetterBelow.demand => LetterDemand(open, grip: grip),
      },
      beneath: beneath,
    );
  }

  /// The day it has to be answered by, while a person still has to say which it is: the words it was read from, how it
  /// was counted, and the answers.
  Widget _day(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.letter.deadline.$key');
    final isRead = _deadline['on'] != null;
    final how = LetterDay(open);

    return HeldPart(
      grip: grip,
      rank: Rank.signal,
      title: strings('legal.folder.toSettle'),
      children: [
        Builder(builder: (context) => Text(w('title'), style: context.type.titleLarge)),
        ...how.slips(strings),
        for (final line in how.lines(context))
          Builder(
            builder: (context) => ProseText(
              line,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
        ActRow([
          if (isRead)
            RecordAct(
              w('confirm'),
              () => review(open.desk, _letter, 'response_due_at'),
              primary: true,
            ),
          RecordAct.asking(
            w(isRead ? 'change' : 'set'),
            () => answerDaySheet(strings, open.desk, _letter),
            primary: !isRead,
            quiet: isRead,
          ),
          RecordAct(
            w('none'),
            () => review(open.desk, _letter, 'response_due_at', {'none': true}),
            quiet: true,
          ),
        ]),
      ],
    );
  }

  /// The one thing to do next, and what it does. Null where the letter waits for somebody else, or for nothing.
  ({RecordAct act, String says})? _step(BuildContext context) {
    final strings = Strings.of(context);
    final desk = open.desk;
    String w(String key) => strings('legal.letter.$key');
    String does(String key) => strings('legal.folder.does$key');

    return switch (nextStep(_letter, mayFile: desk.mayFile)) {
      LetterStep.open => (
        says: does('Open'),
        act: RecordAct(w('reply.open'), () async {
          await open.openLetter(context, idOf(replyTo(_letter)!['id']));

          return null;
        }, primary: below == LetterBelow.step),
      ),
      LetterStep.prepare => (
        says: does('Prepare'),
        act: RecordAct(
          w('reply.prepare'),
          () => open.act('reply'),
          primary: below == LetterBelow.step,
        ),
      ),
      LetterStep.write => (
        says: does('Write'),
        act: RecordAct(
          w(_letter['replies_to_id'] == null ? 'write.titleOwn' : 'write.title'),
          () => writeAnswer(context, open),
          primary: true,
        ),
      ),
      LetterStep.ask => (
        says: w('send.needsApproval'),
        act: RecordAct.asking(
          w('approval.ask'),
          () => askApprovalSheet(strings, desk, _letter),
          primary: true,
        ),
      ),
      LetterStep.decide => (
        says: does('Decide'),
        act: RecordAct.asking(
          w('approval.decide'),
          () => approvalOf(open, mapOf(_letter['approval'])),
          primary: true,
        ),
      ),
      LetterStep.send => (
        says: does('Send'),
        act: RecordAct.asking(
          w('send.record'),
          () => moveSheet(strings, desk, open.words, _letter, sending: true),
          primary: true,
        ),
      ),
      LetterStep.revise => (
        says: w('reply.reviseBody'),
        act: RecordAct.asking(
          w('reply.revise'),
          () => reviseSheet(strings, desk, _letter),
          primary: true,
        ),
      ),
      null => null,
    };
  }
}

/// What the page says first, on black.
class _Black extends LetterPart {
  const _Black(super.open, {required this.grip, required this.acts});

  final Cuts? grip;
  final List<RecordAct?> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final subject = subjectOf(strings, letter);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final notes = _notes(strings);
          final own = [...acts, ..._quietActs(strings)];

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              RecordName(
                subject ?? strings('legal.letter.subjectWithheld'),
                about: [
                  open.words.kind(strings, letter['classification']),
                  named(nameOf(strings, letter['authority'])),
                  named(open.desk.entityName(strings)),
                ],
              ),
              if (open.ours) ..._ours(context) else ..._theirs(context),
              if (notes.isNotEmpty) StateLine(notes),
              if (letter['from_the_officer'] case final trace?)
                OfficerMark(trace, link: linkerOf(context, open.desk)),
              if (own.isNotEmpty) ActRow(own),
              AboveGrip(
                grip,
                child: ProseText(
                  w(context, 'direction.${letter['direction']}'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  List<RecordAct> _quietActs(Strings strings) {
    final deadline = mapOf(letter['deadline']);

    return [
      if (!open.ours &&
          open.maySettle &&
          letter['answered'] != true &&
          letter['response_due_reviewed_at'] != null)
        RecordAct.asking(
          strings('legal.letter.deadline.${deadline['on'] == null ? 'set' : 'change'}'),
          () => answerDaySheet(strings, open.desk, letter),
        ),
      if (!LetterLead.hasLeft(letter)) ?recordEvent(strings, open),
    ];
  }

  /// How long is left to answer a letter that came to us, or why no day is counted.
  List<Widget> _theirs(BuildContext context) {
    final strings = Strings.of(context);
    final deadline = mapOf(letter['deadline']);
    final days = daysTo(deadline['days_remaining']);
    final on = deadline['on'];
    final said = answerBy(strings, deadline, soon: open.words.soon);
    final counts = days != null && days != 0;
    final reviewed = letter['response_due_reviewed_at'];
    final finished = const {'answered', 'closed'}.contains(deadline['position']);
    final loud = finished ? null : LetterWords.loud(letter['severity']);
    final marks = [
      if (loud == Urgency.danger || loud == Urgency.warning)
        NewsMark(
          '${w(context, 'severity')}: ${open.words.severity(strings, letter['severity'])}',
          news: loud == Urgency.danger ? News.critical : News.watch,
        ),
      if (deadline['position'] == 'unconfirmed') NewsMark(said.text, news: News.watch),
    ];
    final how = LetterDay(open);
    final isAsked = reviewed == null && open.maySettle && letter['answered'] != true && !finished;
    // Beside the words that ask for the day it is told how it was reached. Everywhere else that is one line.
    final lines = isAsked ? const <String>[] : how.lines(context);
    final slips = isAsked ? const <Widget>[] : how.slips(strings);

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Text(
            w(context, switch (days) {
              _ when finished => 'stands',
              null || 0 => 'deadline.title',
              < 0 => 'deadline.late',
              _ => 'deadline.left',
            }),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
          if (counts)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Digits(
                Decimal.tryParse('${days.abs()}'),
                style: FigureSize.hero.style(context),
              ),
            )
          else if (deadline['position'] == 'unconfirmed' || days == 0)
            LeadWord(days == 0 ? said.text : day(context, on))
          else
            Text(said.text, style: FigureSize.high.words(context)),
          if (marks.isNotEmpty) Wrap(spacing: Space.three, runSpacing: Space.one, children: marks),
        ],
      ),
      if (!finished) ?_time(context, on, days),
      if (finished && on != null && reviewed != null)
        ProseText(
          w(context, 'deadline.was', {'date': day(context, on)}),
          style: context.type.bodyMedium,
        ),
      if (slips.isNotEmpty || lines.length > 1)
        FoldRow(
          name: lines.firstOrNull ?? w(context, 'deadline.title'),
          within: within([
            ...slips,
            for (final line in lines.skip(1)) ProseText(line, style: context.type.bodySmall),
          ]),
        )
      else if (lines.firstOrNull case final line?)
        ProseText(line, style: context.type.bodySmall),
    ];
  }

  /// From the day it arrived to the day it has to be answered by, or to today where that has passed.
  Widget? _time(BuildContext context, Object? on, int? days) {
    final due = DateTime.tryParse('$on');
    final came = letter['received_on'] ?? letter['issued_on'];
    final from = DateTime.tryParse('$came');
    if (due == null) return null;
    final by = w(context, 'deadline.by', {'date': day(context, on)});
    if (from == null || !due.isAfter(from)) return ProseText(by, style: context.type.bodyLarge);
    final today = DateTime.now();
    final isLate = due.isBefore(today) && (days ?? 0) < 0;

    return InHue(
      (hues) => !isLate && (days == null || days <= open.words.soon) ? hues.amber : hues.teal,
      // Past its day the line runs on to today, coral from that day on, and the day itself is said under it.
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          LifeLine(
            from: from,
            to: isLate ? today : due,
            starts: '${Strings.of(context)('legal.folder.arrived')} ${day(context, came)}',
            ends: isLate ? Strings.of(context)('legal.when.today') : by,
            on: isLate ? null : today,
            late: isLate ? due : null,
          ),
          if (isLate) ProseText(by, style: context.type.bodyMedium),
        ],
      ),
    );
  }

  /// Where our own letter stands, drawn as the way it goes: written, approved, sent, received.
  ///
  /// What has happened to it is what somebody recorded and showed. Approval is not sending, and the page says which of
  /// the two has been done.
  List<Widget> _ours(BuildContext context) {
    final strings = Strings.of(context);
    final next = mapOrNull(letter['next_deadline']);
    final waiting = next?['correspondence_id'] == letter['id']
        ? null
        : mapOrNull(next?['deadline']);
    final theirs = rowsOf(letter['letters'])
        .where((other) => other['id'] == letter['replies_to_id'])
        .firstOrNull;
    final way = _way;

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Text(
            w(context, 'stands'),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
          Text(open.words.state(strings, letter['state']), style: FigureSize.high.words(context)),
          if (way != null) WayMarks(way),
          if (_why(context) case final why?)
            if (_held)
              NewsMark(why, news: News.watch, size: TypeStep.one)
            else
              ProseText(why, style: context.type.bodyMedium),
        ],
      ),
      if (waiting?['on'] != null)
        EntryRow(
          name: w(context, 'deadline.by', {'date': day(context, waiting!['on'])}),
          state: switch (answerBy(strings, waiting, soon: open.words.soon)) {
            (:final text, tone: Urgency.danger) => NewsMark(text, news: News.critical),
            (:final text, tone: Urgency.warning) => NewsMark(text, news: News.watch),
            (:final text, tone: _) => NewsMark(text),
          },
        ),
      if (theirs != null)
        EntryRow(
          name: named(
            subjectOf(strings, {...theirs, 'masked': open.masked}) ?? w(context, 'subjectWithheld'),
          ),
          about: w(context, 'answers'),
          goesOn: open.intoLetter(context, theirs['id']) != null,
          onTap: open.intoLetter(context, theirs['id']),
        ),
    ];
  }

  /// How far it has come. Null for one that was taken back, which goes no way at all.
  List<String>? get _way {
    final at = switch (letter['state']) {
      'internal_draft' => isWritten(letter) ? 1 : 0,
      'approved' => _held ? 1 : 2,
      'sent' => 3,
      'withdrawn' => null,
      _ => 4,
    };

    return at == null
        ? null
        : [
            for (var step = 0; step < 4; step++)
              step < at
                  ? 'done'
                  : step == at
                  ? 'now'
                  : 'open',
          ];
  }

  /// Approved once, and changed or run out since: whoever reads only this must not send it.
  bool get _held {
    final approval = mapOrNull(letter['approval']);

    return letter['state'] == 'approved' &&
        approval != null &&
        (approval['covers_this_letter'] != true || approval['has_lapsed'] == true);
  }

  String? _why(BuildContext context) {
    final approval = mapOrNull(letter['approval']);

    switch (letter['state']) {
      case 'internal_draft':
        return approval?['status'] == 'pending' && approval?['covers_this_letter'] == true
            ? w(context, 'approval.waiting', {
                'who': named(approval!['requested_by']),
                'when': moment(context, approval['requested_at']),
              })
            // Where asking is the next step the signal says so.
            : nextStep(letter, mayFile: open.desk.mayFile) == LetterStep.ask
            ? null
            : w(context, 'send.needsApproval');
      case 'approved':
        return w(context, _held ? 'send.hold' : 'send.body');
    }

    final last = rowsOf(letter['timeline'])
        .where(
          (event) =>
              event['kind'] == 'moved' &&
              event['correspondence_id'] == letter['id'] &&
              event['to'] == letter['state'],
        )
        .lastOrNull;

    return last == null
        ? null
        : w(context, 'recorded', {'who': named(last['by']), 'when': moment(context, last['at'])});
  }

  /// What changes how everything beneath is read: a letter nobody could read, or one that tried to speak to the
  /// assistant.
  List<Caution> _notes(Strings strings) {
    final paper = mapOrNull(mapOf(letter['paper'])['document']);
    if (paper == null) return const [];

    final file = fileKey(paper);
    final gone = file == 'removed';
    final why = gone || file == 'waiting' ? file : 'unread';

    return [
      if (file != 'extracted')
        Caution(
          title: strings('legal.document.file.$file'),
          body: strings('legal.letter.$why'),
          news: switch (fileTone(file)) {
            Urgency.danger => News.critical,
            Urgency.warning => News.watch,
            _ => News.calm,
          },
        ),
      if (paper['read_from_a_picture'] == true)
        Caution(
          title: strings('legal.document.file.recognised'),
          body: strings('legal.letter.recognised'),
        ),
      if (!gone && listOf(paper['content_flags']).isNotEmpty)
        Caution(
          title: strings('legal.document.file.instructions'),
          body: strings('legal.letter.commands'),
        ),
    ];
  }
}

/// How the day to answer by was reached: the words in the letter, the period counted, and what was passed over.
class LetterDay {
  const LetterDay(this.open);

  final OpenLetter open;

  Json get _letter => open.letter;
  Json get _deadline => mapOf(_letter['deadline']);

  List<Widget> slips(Strings strings) => [
    for (final passage in rowsOf(mapOf(_letter['paper'])['deadlines']))
      if (passage['quote'] case final String quote)
        PaperSlip(quote, place: aboutQuote(strings, quote, passage)),
  ];

  /// One that was answered or closed counts to no day. The one it had is told once somebody confirmed it, and otherwise
  /// neither the day nor how it was reached says anything.
  List<String> lines(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key, [Map<String, Object?>? args]) =>
        strings('legal.letter.deadline.$key', args);
    String day(Object? value) => formatsOf(context).date(value as String?);
    final on = _deadline['on'];
    final reviewed = _letter['response_due_reviewed_at'];
    final finished = const {'answered', 'closed'}.contains(_deadline['position']);
    if (on != null && finished && reviewed == null) return const [];
    final period = mapOrNull(_deadline['counted']);

    // Where the period runs in working days: what counting it passed over, or what nobody has on record yet, and the
    // day it ends on by what is on record now.
    final working = mapOrNull(period?['working']);
    final ends = working?['ends_on'];
    final off = working == null || working['missing'] != null
        ? null
        : together(strings, [
            if (working['weekend_days'] case final int weekend when weekend > 0)
              strings.plural('legal.letter.deadline.weekendDays', weekend),
            for (final one in rowsOf(working['holidays']))
              '${named(inLanguage(strings, one['name'], one['name_ar']) ?? '')} (${day(one['on'])})',
          ]);

    return [
      if (period != null)
        w(period['from'] == null ? 'counted' : 'countedFrom', {
          'period': strings.plural(
            'legal.document.period.${period['day_type']}',
            (period['days'] as num).toInt(),
          ),
          'from': strings('legal.document.runsFrom.${period['runs_from']}'),
          'date': period['from'] == null ? '' : day(period['from']),
        }),
      if (rowsOf(mapOf(_letter['paper'])['deadlines']).length > 1) w('several'),
      if (period?['day_type'] == 'unstated') w('unsure'),
      if (off != null && off.isNotEmpty) w('passedOver', {'days': off}),
      if (mapOrNull(working?['missing']) case final missing?)
        w('missing.${missing['what']}', {
          // The list that is not whole can be that of a place above the letter's own.
          'place': switch (rowsOf(working?['not_whole'])) {
            final lists when missing['what'] == 'holidays' && lists.isNotEmpty => formatsOf(
              context,
            ).list([for (final one in lists) named(nameOf(strings, one) ?? '')]),
            _ => named(nameOf(strings, _letter['jurisdiction']) ?? ''),
          },
          'year': '${missing['year'] ?? ''}',
        }),
      if (!finished && on != null && ends != null && ends != on)
        w('countsOtherwise', {'date': day(ends)}),
      if (on != null && _deadline['zone'] != null)
        w('zone', {'zone': named(nameOf(strings, _letter['jurisdiction']) ?? _deadline['zone'])}),
      if (reviewed != null) w('confirmed', {'when': day(reviewed)}),
    ];
  }
}
