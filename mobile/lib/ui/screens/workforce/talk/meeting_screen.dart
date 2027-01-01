/// One meeting. Its page is its minutes, drawn from what was recorded and nothing else: what is open, who said or
/// found what with which source, where they disagree, what was decided and by whom, and who does what by when.
/// While it runs, it writes itself on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/record.dart' show RecordSection;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'meeting_acts.dart';
import 'meeting_parts.dart';
import 'meeting_table.dart';
import 'message_parts.dart';
import 'talk_words.dart';

class MeetingScreen extends StatefulWidget {
  const MeetingScreen(this.meeting, {super.key, required this.auth, required this.filters});

  final int meeting;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<MeetingScreen> createState() => _MeetingScreenState();
}

class _MeetingScreenState extends State<MeetingScreen> {
  final _foot = FootActs();

  /// The meeting as it was read last. A form that is still open goes on from there.
  Json _now = const {};

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.meetings.one',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    foot: FootBar(_foot),
    regions: (context, office) {
      final talk = TalkRepository(office.desk);

      return [
        RecordSection(
          missing: talkSay(Strings.of(context), 'meeting.notThere'),
          load: () => talk.meeting(widget.meeting),
          builder: (context, meeting) {
            _now = meeting;

            return SaysItsActs(
              _foot,
              acts: meetingActs(
                Strings.of(context),
                talk,
                meeting,
                now: () => _now,
                clock: OfficeTime.of(context),
              ),
              child: Sides(
                _parts(
                  context,
                  office,
                  InMeeting(
                    meeting,
                    talk: talk,
                    now: () => _now,
                    reader: 'u${widget.auth.user?.id}',
                    tap: (link) =>
                        anywhere(context, link, auth: widget.auth, filters: widget.filters),
                  ),
                ),
              ),
            );
          },
        ),
      ];
    },
  );

  List<Widget> _parts(BuildContext context, OfficeSubject office, InMeeting its) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'meeting.$key');
    final (meeting, minutes) = (its.meeting, its.minutes);
    final hasBegun = const {'open', 'ended'}.contains(meeting['state']);
    final works = rowsOf(minutes['employees'])
        .any((one) => const ['works_on_it', 'waits_for_somebody'].contains(one['did']));
    final withheld = (minutes['withheld'] as num? ?? 0).toInt();
    final papers = papersOf(minutes);
    final agenda = [for (final line in listOf(meeting['agenda'])) isolated('$line')];
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    // What waits for this reader to say yes or no; what is decided in another center is not decided here.
    bool waits(Json one) => one['belongs_to'] == 'here' && listOfActs(one).contains('decide');
    bool isAsked(Json one) => one['state'] == 'open';
    final decisions = onTheirOwn(minutes, 'decisions');
    final questions = onTheirOwn(minutes, 'questions');
    final asksMe = decisions.where(waits).toList();
    final short = mapOrNull(meeting['in_short']);
    final open = asksMe.isEmpty && its.isOpen ? questions.where(isAsked).toList() : const <Json>[];

    // One piece holds on to the table: what this reader decides, what came of it, what is asked and not answered yet,
    // or what a meeting still to come will speak of. It is told there and not again further down.
    final Widget Function([Cuts? grip])? holds = asksMe.isNotEmpty
        ? ([grip]) => PointsCard(
            asksMe,
            kind: 'decision',
            its: its,
            note: t('decisionsNote'),
            rank: Rank.signal,
            isLeading: true,
            grip: grip,
          )
        : short != null
        ? ([grip]) => _InShort(short, its: its, grip: grip)
        : open.isNotEmpty
        ? ([grip]) => PointsCard(open, kind: 'question', its: its, isLeading: true, grip: grip)
        : !hasBegun && agenda.isNotEmpty
        ? ([grip]) =>
              OnTheTableEdge(title: t('parts.agenda'), grip: grip, children: [_Agenda(agenda)])
        : null;

    final parts = [
      (
        'decision',
        [
          for (final one in decisions)
            if (!waits(one)) one,
        ],
        decisions,
        'decisions',
      ),
      ('action', onTheirOwn(minutes, 'actions'), null, 'actions'),
      (
        'question',
        [
          // What is still open stands first.
          for (final first in const [true, false])
            for (final one in questions)
              if (isAsked(one) == first && !open.contains(one)) one,
        ],
        questions,
        'questions',
      ),
      ('disagreement', onTheirOwn(minutes, 'disagreements'), null, 'disagreements'),
      if (onTheirOwn(minutes, 'options') case final options when options.isNotEmpty)
        ('option', options, null, 'options'),
    ];
    final hasRecord = recordOf(minutes).isNotEmpty;
    final missing = [
      for (final (kind, rows, all, empty) in parts)
        if ((all ?? rows).isEmpty) (t('parts.$kind'), t('none.$empty')),
      if (!hasRecord) (t('parts.record'), t(its.isOpen ? 'none.recordYet' : 'none.record')),
    ];

    return [
      // Employees give their part at their own pace, also after it ended, and others write while it runs.
      WhileUnderWay(isOn: its.isOpen || works),
      if (holds == null)
        MeetingLead(its)
      else if (!isWide && Gripping.isFor(context))
        Gripping(
          above: (grip) => MeetingLead(its, grip: grip),
          below: holds,
        )
      else ...[
        MeetingLead(its),
        Aside(holds()),
      ],
      if (asksMe.isNotEmpty && short != null) Aside(_InShort(short, its: its)),
      if (its.isOpen &&
          listOfActs(meeting).contains('join') &&
          !listOfActs(meeting).contains('write'))
        QuietLine(t('joinToWrite')),
      if (hasBegun) ...[
        for (final (kind, rows, _, _) in parts)
          if (rows.isNotEmpty)
            PointsCard(
              rows,
              kind: kind,
              its: its,
              note: kind == 'decision' && asksMe.isEmpty ? t('decisionsNote') : null,
            ),
        if (hasRecord) RecordCard(its),
        if (missing.isNotEmpty)
          RowPanel(
            title: t('parts.empty'),
            children: [for (final (name, says) in missing) EntryRow(name: name, about: says)],
          ),
        if (withheld > 0) QuietLine(strings.plural('workforce.talk.meeting.withheld', withheld)),
      ],
      if (WhoTookPart.isFor(its)) Aside(WhoTookPart(its)),
      // Before it began the agenda grips into the table, unless something else does.
      if (agenda.isNotEmpty && (hasBegun || asksMe.isNotEmpty || short != null))
        Aside(Tile(title: t('parts.agenda'), child: _Agenda(agenda))),
      if (papers.isNotEmpty)
        Aside(
          Tile(
            title: t('parts.papers'),
            child: RefLines(papers, tap: its.tap),
          ),
        ),
      if (hasBegun)
        MessagesAbout(
          {'kind': 'meeting', 'id': meeting['id'], 'name': meeting['subject']},
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      Aside(
        Tile(
          title: t('parts.privacy'),
          child: ProseText(
            '${t(meeting['keeps_words'] == true ? 'keeps' : 'keepsNot')} ${t('noRecording')}',
          ),
        ),
      ),
    ];
  }
}

/// What it speaks of, in its order.
class _Agenda extends StatelessWidget {
  const _Agenda(this.lines);

  final List<String> lines;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.three,
    children: [
      for (final (index, line) in lines.indexed)
        Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          spacing: Space.three,
          children: [
            Text(isolated('${index + 1}'), style: FigureSize.head.style(context)),
            Expanded(child: NameText(line, style: context.type.titleMedium)),
          ],
        ),
    ],
  );
}

/// What it is about and for on the table, how it stands and since when, with whoever was asked in round it.
class MeetingLead extends StatelessWidget {
  const MeetingLead(this.its, {super.key, this.grip});

  final InMeeting its;
  final Cuts? grip;

  static const _came = {'joined', 'left', 'gave'};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meeting = its.meeting;
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'meeting.$key', args);
    String? at(String key, Object? moment) =>
        moment == null ? null : t(key, {'when': momentOf(context, moment)});
    final state = meeting['state'];
    final confirmed = mapOrNull(its.minutes['confirmed']);
    final about = mapOrNull(meeting['about']);
    Widget person(String words, Json who) =>
        LinkText('$words ${calledWho(strings, who)}', onTap: its.tap(Somebody.from(who)?.to));
    final (asked, called) = (mapOrNull(meeting['asked_by']), mapOrNull(meeting['called_by']));
    final seats = [
      for (final part in const ['people', 'employees']) ...rowsOf(its.minutes[part]),
    ];
    // What all of them did is said once, and nobody can have joined or stayed away while it is still to come.
    final isTold = meeting['opened_at'] != null || state == 'called_off';
    final isAlike = seats.length > 1 && seats.every((one) => one['did'] == seats.first['did']);
    final usual = isTold && isAlike
        ? stateWord(strings, StateOf.attendance, seats.first['did'])
        : null;

    final foot = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        for (final line in [
          if (seats.isEmpty) '${t('parts.who')}: ${strings('workforce.parts.nobody')}',
          ?usual,
          if (meeting['outcome'] == 'went_quiet') t('wentQuiet'),
          if (confirmed != null)
            t(confirmed['still'] == true ? 'confirmed' : 'confirmedBefore', {
              'name': isolated('${confirmed['by']}'),
              'when': momentOf(context, confirmed['at']),
            })
          else if (state == 'ended')
            t('notConfirmed'),
          if (meeting['why'] case final String why when why.isNotEmpty)
            '${t('because')} ${isolated(why)}',
        ].nonNulls)
          QuietLine(line),
        if (about != null)
          LinkText(
            '${t('isAbout')} ${isolated(inLanguage(strings, about['title'], about['title_ar']) ?? talkSay(strings, 'refs.${about['kind']}'))}',
            onTap: its.tap(about['to'] as String?),
          ),
        if (asked ?? called case final who?) person(t(asked == null ? 'calledBy' : 'askedBy'), who),
        if (asked != null && called != null) person(t('answersFor'), called),
      ],
    );

    return Tile(
      rank: Rank.lead,
      title: talkSay(strings, 'meetingKinds.${meeting['kind']}'),
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            MeetingTable(
              seats: [
                for (final one in seats)
                  if (Somebody.from(one['who']) case final who?)
                    (
                      who: who,
                      came: _came.contains(one['did']),
                      did: isTold && !isAlike
                          ? stateWord(strings, StateOf.attendance, one['did'])
                          : null,
                      onTap: its.tap(who.to),
                    ),
              ],
              top: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    NameText('${meeting['subject'] ?? ''}', style: context.type.titleLarge),
                    NameText('${meeting['aim'] ?? ''}', style: context.type.bodyMedium),
                    // The day it is planned for says it as well.
                    if (state != 'planned' || meeting['starts_at'] == null)
                      StateMark(StateOf.meeting, state),
                    for (final line in [
                      if (meeting['opened_at'] == null)
                        at(state == 'asked' ? 'wishedFor' : 'plannedFor', meeting['starts_at']),
                      at('begunAt', meeting['opened_at']),
                      at(state == 'ended' ? 'endedAt' : 'closedAt', meeting['ended_at']),
                    ].nonNulls)
                      Text(line, style: context.type.bodySmall),
                  ],
                ),
              ),
            ),
            if (grip case final cut?) AboveGrip(cut, child: foot) else foot,
          ],
        ),
      ),
    );
  }
}

/// What somebody who was away has to know of it once it ended. What of it is theirs to do comes first.
class _InShort extends StatelessWidget {
  const _InShort(this.short, {required this.its, this.grip});

  final Json short;
  final InMeeting its;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'meeting.$key', args);
    final lines = [for (final one in rowsOf(short['lines'])) ?saidOf(strings, one)];
    final yours = rowsOf(short['yours']);

    return OnTheTableEdge(
      title: t('parts.short'),
      grip: grip,
      note: short['was_there'] == true ? null : t('wasAway'),
      children: [
        if (yours.isNotEmpty) Text(t('yours'), style: context.type.labelLarge),
        for (final one in yours) ...[
          ProseText(
            one['words'] == null ? t('wordsGone') : isolated('${one['words']}'),
            style: context.type.titleMedium,
          ),
          if (one['due_on'] != null) QuietLine(t('dueOn', {'day': dayOf(context, one['due_on'])})),
          if (its.tap(mapOf(one['order'])['to'] as String?) case final open?)
            LinkLine(talkSay(strings, 'came.openWork'), open),
        ],
        FirstFew(
          count: lines.length,
          most: 10,
          builder: (context, shown, more) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [for (final line in lines.take(shown)) ProseText(line), ...more],
          ),
        ),
      ],
    );
  }
}
