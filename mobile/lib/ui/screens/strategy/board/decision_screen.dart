/// One question: what was chosen or what there is to choose from, what comes next or what came of it, what the board said
/// of its options, and folded under them the work, the way it came here and who holds it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../office/brief_points.dart' show PointLight;
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'board_forms.dart';
import 'board_words.dart';
import 'decision_content.dart';
import 'decision_lead.dart';
import 'outcomes.dart';
import 'session_lead.dart' show hueOfMeeting;
import 'session_parts.dart' show GivenWork;

class DecisionScreen extends StatefulWidget {
  const DecisionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// `tab`, where a link leads to one part of it.
  final Map<String, String> at;

  @override
  State<DecisionScreen> createState() => _DecisionScreenState();
}

class _DecisionScreenState extends State<DecisionScreen> {
  /// The part a link leads to: it stands open.
  String? get _part => widget.at['tab'];

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.decision',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => desk.repository.decision(widget.id),
          builder: (context, one) => _whole(
            context,
            desk,
            BoardWords(context),
            saidToTheReader(one, BoardWords(context)('leaveIt')),
          ),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    final outcome = rowsOf(one['outcomes']).firstOrNull;
    final heard = rowsOf(one['sessions'])
        .where((session) => session['state'] == 'heard')
        .firstOrNull;
    // What came of it is known, and nothing more is asked of anybody.
    Widget next([Cuts? grip]) => outcome != null && !mayTellOutcome(desk, one)
        ? DecisionOutcome(outcome, grip: grip)
        : DecisionNext(one, desk: desk, grip: grip);
    Widget content(Json? session, {bool isHeard = false}) => DecisionContent(
      desk: desk,
      version: mapOrNull(one['version']),
      one: one,
      session: session,
      isHeard: isHeard,
    );

    return Sides([
      if (Gripping.isFor(context))
        Gripping(
          above: (grip) => DecisionLead(one, grip: grip),
          below: next,
          share: 0.4,
        )
      else ...[
        DecisionLead(one),
        next(),
      ],
      if (heard == null)
        content(null)
      else
        Later<Json>(
          beside: one,
          load: () => desk.repository.session(idOf(heard['id'])),
          refused: (_) => content(null),
          failed: (_, missed) =>
              BoardParts([Tile(child: missed), content(null)], spacing: Space.two),
          builder: (context, found) {
            final session = found == null ? null : saidToTheReader(found, words('leaveIt'));

            return BoardParts([
              if (session == null)
                const Tile(child: Shape(height: 120, radius: Corner.inner))
              else
                BoardSays(session, desk: desk),
              content(session, isHeard: true),
            ], spacing: Space.two);
          },
        ),
      Aside(_work(context, desk, words, one, outcome)),
      Aside(_came(context, desk, words, one)),
      Aside(
        BehindIt.of(
          'decision',
          widget.id,
          auth: widget.auth,
          filters: widget.filters,
          child: _about(context, desk, words, one, outcome),
        ),
      ),
    ]);
  }

  // ─── What is done about it, what came of it and what was learned ───

  Widget _work(BuildContext context, BoardDesk desk, BoardWords words, Json one, Json? outcome) {
    String word(String key, [Json? args]) => words('work.$key', args);
    final id = idOf(one['id']);
    final prepares = desk.can(mayPrepare);
    final isOver = const {'closed', 'outcome_measured'}.contains(one['state']);
    final outcomes = rowsOf(one['outcomes']);
    final isWithheld = (shareOf(one['outcomes_withheld']) ?? 0) > 0;
    final tasks = rowsOf(one['tasks']);
    final lessons = rowsOf(one['lessons']);
    final give = giveWork(desk, words, (sent) => desk.repository.giveWork(id, sent));
    final write = writeLesson(desk, words, one);
    String? nameOf(Object? said) => said is String ? isolated(said) : words.named(said);

    return RowPanel(
      title: words('decision.tabs.work'),
      children: [
        FoldRow(
          isOpen: _part == 'work',
          name: word('tasks'),
          figureText: tasks.isEmpty ? null : words.count(tasks.length),
          about: tasks.isEmpty ? word('noTasks') : null,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ProseText(word('tasksNote'), style: context.type.bodySmall),
              for (final task in tasks) GivenWork(task, words: words),
              if (prepares && !isOver)
                WordLink.on(give.label, onPressed: () => give.form!(context)),
            ],
          ),
        ),
        for (final plan in rowsOf(one['plans']))
          EntryRow(
            name: nameOf(plan['plan']) ?? '',
            about: beside(words.strings, [
              if (plan['role'] case final String role) word('roles.$role'),
              nameOf(plan['name']),
            ]),
            lead: const SignMark(Signs.layers),
            goesOn: true,
            onTap: desk.tap(context, plan['link'] as String?),
          ),
        // The newest leads the page. What was measured before it stands here.
        for (final earlier in outcomes.skip(1))
          FoldRow(
            isOpen: _part == 'work',
            name: words.named(earlier['outcome_name']),
            lead: PointLight(hueOfOutcome(earlier['outcome'], context.hues)),
            about: words.days(earlier['from'], earlier['to']),
            within: (_) => OutcomeFacts(earlier),
          ),
        if (outcome == null)
          EntryRow(
            name: word('outcome'),
            about: isWithheld
                ? words.strings('strategy.parts.region.withheld')
                : '${word(isOver ? 'notMeasured' : 'notOver')} ${word('outcomeNote')}',
          )
        else if (isWithheld)
          const RegionNotes(isWithheld: true),
        FoldRow(
          isOpen: _part == 'work' && lessons.isNotEmpty,
          name: word('lessons'),
          figureText: lessons.isEmpty ? null : words.count(lessons.length),
          about: lessons.isEmpty ? word('noLessons') : null,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ProseText(word('lessonsNote'), style: context.type.bodySmall),
              LessonRows(lessons, desk: desk),
              if (prepares && isOver)
                WordLink.on(write.label, onPressed: () => write.form!(context)),
            ],
          ),
        ),
        if (isOver && desk.can('workforce.knowledge'))
          if (desk.tap(context, '/workforce/lessons?decision=${one['id']}') case final open?)
            EntryRow(
              name: words.strings('workforce.academy.lessons.fromDecision'),
              goesOn: true,
              onTap: open,
            ),
      ],
    );
  }

  // ─── The meetings about it, its versions, and all that happened ───

  Widget _came(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('hearings.$key', args);
    final sessions = rowsOf(one['sessions']);
    final versions = rowsOf(one['versions']);
    final steps = rowsOf(one['steps']);

    return RowPanel(
      title: words.strings('strategy.phone.decision.way'),
      children: [
        if (sessions.isEmpty)
          EntryRow(name: word('title'), about: word('none'))
        else
          FoldRow(
            isOpen: _part == 'board',
            name: word('title'),
            figureText: words.count(sessions.length),
            within: (context) => ShortList([
              for (final session in sessions)
                EntryRow(
                  name: word('of', {'when': words.moment(session['called_at']) ?? words.notKnown}),
                  lead: PointLight(hueOfMeeting(session, context)),
                  about: words.line([
                    beside(words.strings, [
                      words.named(session['state_name']),
                      words.named(session['because_name']),
                    ]),
                    if (words.person(session['called_by']) case final who?)
                      word('by', {'name': who}),
                    if (session['state'] == 'heard')
                      if (words.moment(session['finished_at']) case final day?)
                        word('until', {'when': day}),
                  ]),
                  goesOn: true,
                  onTap: desk.tap(context, '/strategy/war-room/${session['id']}'),
                ),
            ]),
          ),
        if (versions.isEmpty)
          EntryRow(name: words('versions.title'), about: words('version.nothingWritten'))
        else
          FoldRow(
            isOpen: _part == 'versions',
            name: words('versions.title'),
            figureText: words.count(versions.length),
            within: (_) => _Versions(desk: desk, one: one),
          ),
        if (steps.isNotEmpty)
          FoldRow(
            isOpen: _part == 'history',
            name: words('history.title'),
            figureText: words.count(steps.length),
            about: words('history.subtitle'),
            within: (_) => TimeLine([
              for (final step in steps)
                Happening(
                  words.moment(step['at']) ?? words.notKnown,
                  words.said(step['said']) ?? '',
                  about: words.line([
                    beside(words.strings, [
                      words.person(step['by']) ?? words('history.itself'),
                      if (step['version'] != null)
                        words('versions.of', {'n': words.count(step['version'])}),
                    ]),
                    if (step['note'] case final String note when note.isNotEmpty) isolated(note),
                  ]),
                ),
            ]),
          ),
      ],
    );
  }

  // ─── Who holds it, and what it came from ───

  Widget _about(BuildContext context, BoardDesk desk, BoardWords words, Json one, Json? outcome) {
    String word(String key, [Json? args]) => words('decision.$key', args);
    final isOpen = const {'open', 'draft', 'under_review', 'reopened'}.contains(one['state']);
    final hasChoice = optionName(mapOf(one['version']), mapOf(one['version'])['chosen']) != null;
    final acts = outcome == null || mayTellOutcome(desk, one)
        ? const <PageAct>[]
        : actsOf(desk, words, one);

    return Tile(
      title: words.strings('strategy.phone.decision.about'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Pairs([
            // Before anything is chosen the page is led by it.
            if (hasChoice)
              if (one['why'] case final String why when why.isNotEmpty)
                (word('why'), isolated(why)),
            (word('holder'), words.person(one['holder']) ?? word('nobody')),
            (word('askedBy'), words.person(one['asked_by']) ?? word('byTheCenter')),
            for (final (name, day) in [
              // What is still to be settled has its day beside what comes next.
              if (!isOpen && one['state'] != 'awaiting_approval') ('decideBy', one['decide_by']),
              if (one['state'] != 'deferred') ('deferredUntil', one['deferred_until']),
              ('beganOn', one['began_on']),
              ('closedOn', one['closed_on']),
            ])
              if (words.day(day) case final said?) (word(name), said),
            if (one['closed_note'] case final String note when note.isNotEmpty)
              (words('form.closeNote'), isolated(note)),
          ]),
          if (desk.tap(context, mapOf(one['origin'])['link'] as String?) case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(word('toOrigin'), onPressed: open),
            ),
          if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        ],
      ),
    );
  }
}

/// Every version of a question, two of them beside one another, and whether what it rests on still holds.
class _Versions extends StatefulWidget {
  const _Versions({required this.desk, required this.one});

  final BoardDesk desk;
  final Json one;

  @override
  State<_Versions> createState() => _VersionsState();
}

class _VersionsState extends State<_Versions> {
  /// What somebody chose. Until then the two newest stand beside one another.
  String? _from;
  String? _to;

  /// It reads the books and the law again, so somebody asks for it.
  bool _wants = false;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('versions.$key', args);
    String of(Object? version) => word('of', {'n': words.count(version)});
    final all = rowsOf(widget.one['versions']);
    final numbers = [for (final one in all) '${one['version']}'];
    String standing(String? chosen, int otherwise) =>
        numbers.contains(chosen) ? chosen! : numbers.elementAtOrNull(otherwise) ?? '';
    final (from, to) = (standing(_from, 1), standing(_to, 0));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(word('subtitle'), style: context.type.bodySmall),
        ShortList([
          for (final one in all)
            EntryRow(
              name: of(one['version']),
              lead: PointLight(switch (one['state']) {
                'waiting' => context.hues.amber,
                'approved' => context.hues.teal,
                'refused' || 'void' => context.hues.coral,
                _ => null,
              }),
              about: words.line([
                words('versionStates.${one['state']}'),
                if (words.day(one['submitted_at']) case final day?)
                  word('submitted', {'day': day})
                else
                  word('notSubmitted'),
                if (words.day(one['decided_at']) case final day?)
                  word('decided', {
                    'who': words.person(one['decided_by']) ?? words('history.itself'),
                    'day': day,
                  }),
              ]),
            ),
        ]),
        if (all.length > 1) ...[
          Text(word('compare'), style: context.type.titleSmall),
          ScopeLine([
            for (final (label, value, onChanged) in [
              ('from', from, (String to) => _from = to),
              ('to', to, (String to) => _to = to),
            ])
              ScopePick(
                key: ValueKey(label),
                label: word(label),
                value: of(value),
                onTap: () async {
                  final chosen = await showChoiceSheet<String>(
                    context,
                    title: '${word('compare')}: ${word(label)}',
                    value: value,
                    choices: [for (final one in numbers) (one, of(one), null)],
                  );
                  if (chosen != null && mounted) setState(() => onChanged(chosen));
                },
              ),
          ]),
          if (from == to)
            ProseText(word('same'))
          else
            VersionDifferences(desk: widget.desk, one: widget.one, from: from, to: to),
        ],
        if (rowsOf(widget.one['sessions']).any((session) => session['state'] == 'heard')) ...[
          Text(word('today'), style: context.type.titleSmall),
          ProseText(word('todayNote'), style: context.type.bodySmall),
          if (!_wants)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(word('check'), onPressed: () => setState(() => _wants = true)),
            )
          else
            AsyncSection<Json>(
              load: () => widget.desk.repository.changes(idOf(widget.one['id'])),
              builder: (context, answer) => BoardParts([
                if (answer['withheld'] == true) const RegionNotes(isWithheld: true),
                if (answer['is_the_same'] == true) ProseText(word('isTheSame')),
                SaidLines(answer['changed'], title: word('changed'), isInTheWay: true),
                SaidLines(answer['cannot_be_checked'], title: word('unanswered')),
              ], spacing: 10),
            ),
        ],
      ],
    );
  }
}
