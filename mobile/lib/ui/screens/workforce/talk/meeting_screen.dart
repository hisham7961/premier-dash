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
import '../../../../theme/app_theme.dart';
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
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: _parts(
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
    final questions = onTheirOwn(minutes, 'questions');
    final (options, decisions) = (onTheirOwn(minutes, 'options'), onTheirOwn(minutes, 'decisions'));
    final papers = papersOf(minutes);
    final agenda = [for (final line in listOf(meeting['agenda'])) isolated('$line')];
    PointsCard points(String kind, List<Json> points, String empty, {String? note}) =>
        PointsCard(points, kind: kind, its: its, empty: t('none.$empty'), note: note);

    return [
      // Employees give their part at their own pace, also after it ended, and others write while it runs.
      WhileUnderWay(isOn: its.isOpen || works),
      _stands(context, its),
      if (mapOrNull(meeting['in_short']) case final short?) _inShort(context, its, short),
      if (its.isOpen &&
          listOfActs(meeting).contains('join') &&
          !listOfActs(meeting).contains('write'))
        QuietLine(t('joinToWrite')),
      if (hasBegun) ...[
        points('question', [
          // What is still open stands first.
          for (final isOpen in const [true, false])
            for (final one in questions)
              if ((one['state'] == 'open') == isOpen) one,
        ], 'questions'),
        RecordCard(its, empty: t(its.isOpen ? 'none.recordYet' : 'none.record')),
        points('disagreement', onTheirOwn(minutes, 'disagreements'), 'disagreements'),
        if (options.isNotEmpty) points('option', options, 'options'),
        points(
          'decision',
          decisions,
          'decisions',
          note: decisions.isEmpty ? null : t('decisionsNote'),
        ),
        points('action', onTheirOwn(minutes, 'actions'), 'actions'),
        if (withheld > 0) QuietLine(strings.plural('workforce.talk.meeting.withheld', withheld)),
      ],
      if (agenda.isNotEmpty)
        SectionCard(
          title: t('parts.agenda'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              for (final (index, line) in agenda.indexed)
                ProseText('${isolated('${index + 1}.')} $line'),
            ],
          ),
        ),
      WhoTookPart(its),
      if (papers.isNotEmpty)
        SectionCard(
          title: t('parts.papers'),
          child: RefLines(papers, tap: its.tap),
        ),
      if (hasBegun)
        MessagesAbout(
          {'kind': 'meeting', 'id': meeting['id'], 'name': meeting['subject']},
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      SectionCard(
        title: t('parts.privacy'),
        child: ProseText(
          '${t(meeting['keeps_words'] == true ? 'keeps' : 'keepsNot')} ${t('noRecording')}',
        ),
      ),
    ];
  }

  /// Where it stands and since when, what it is for, and who called or asked for it.
  Widget _stands(BuildContext context, InMeeting its) {
    final strings = Strings.of(context);
    final meeting = its.meeting;
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'meeting.$key', args);
    String? at(String key, Object? moment) =>
        moment == null ? null : t(key, {'when': momentOf(context, moment)});
    final state = meeting['state'];
    final confirmed = mapOrNull(its.minutes['confirmed']);
    final about = mapOrNull(meeting['about']);
    Widget person(String words, Object? who) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        QuietLine(words),
        WhoLine(who, size: 36, onTap: its.tap(Somebody.from(who)?.to)),
      ],
    );

    return SectionCard(
      title: isolated('${meeting['subject'] ?? ''}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          Wrap(
            spacing: 10,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              StateMark(StateOf.meeting, state),
              Text(
                talkSay(strings, 'meetingKinds.${meeting['kind']}'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
          for (final line in [
            if (meeting['opened_at'] == null)
              at(state == 'asked' ? 'wishedFor' : 'plannedFor', meeting['starts_at']),
            at('begunAt', meeting['opened_at']),
            at(state == 'ended' ? 'endedAt' : 'closedAt', meeting['ended_at']),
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
          ProseText(isolated('${meeting['aim'] ?? ''}')),
          if (about != null)
            LinkText(
              '${t('isAbout')} ${isolated(inLanguage(strings, about['title'], about['title_ar']) ?? talkSay(strings, 'refs.${about['kind']}'))}',
              onTap: its.tap(about['to'] as String?),
            ),
          person(
            t(meeting['asked_by'] == null ? 'calledBy' : 'askedBy'),
            meeting['asked_by'] ?? meeting['called_by'],
          ),
          if (meeting['asked_by'] != null && meeting['called_by'] != null)
            person(t('answersFor'), meeting['called_by']),
        ],
      ),
    );
  }

  /// What somebody who was away has to know of it once it ended, and what of it is theirs to do.
  Widget _inShort(BuildContext context, InMeeting its, Json short) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'meeting.$key', args);
    final lines = [for (final one in rowsOf(short['lines'])) ?saidOf(strings, one)];
    final yours = rowsOf(short['yours']);

    return SectionCard(
      title: t('parts.short'),
      subtitle: short['was_there'] == true ? null : t('wasAway'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          FirstFew(
            count: lines.length,
            most: 10,
            builder: (context, shown, more) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [for (final line in lines.take(shown)) ProseText(line), ...more],
            ),
          ),
          if (yours.isNotEmpty) ...[
            const Divider(),
            ProseText(t('yours'), style: Theme.of(context).textTheme.titleSmall),
            for (final one in yours) ...[
              ProseText(one['words'] == null ? t('wordsGone') : isolated('${one['words']}')),
              if (one['due_on'] != null)
                QuietLine(t('dueOn', {'day': dayOf(context, one['due_on'])})),
              if (its.tap(mapOf(one['order'])['to'] as String?) case final open?)
                LinkLine(talkSay(strings, 'came.openWork'), open),
            ],
          ],
        ],
      ),
    );
  }
}
