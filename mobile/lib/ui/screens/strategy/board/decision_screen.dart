/// One question: where it stands and what can be done with it now, its options and the choice, the meetings
/// of the board about it, the work and what came of it, its versions and what happened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show WhileUnderWay, doesAtOnce;
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import '../strategy_page.dart';
import '../../workforce/parts/behind_it.dart' show BehindIt;
import 'accountability_screen.dart';
import 'board_forms.dart';
import 'board_parts.dart';
import 'board_words.dart';
import 'decision_content.dart';

const _parts = ['question', 'board', 'work', 'versions', 'history'];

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
  late String _part = _parts.contains(widget.at['tab']) ? widget.at['tab']! : 'question';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.decision',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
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

  Widget _whole(BuildContext context, BoardDesk desk, BoardWords words, Json one) => BoardParts([
    BehindIt.of(
      'decision',
      widget.id,
      auth: widget.auth,
      filters: widget.filters,
      child: _DecisionStanding(desk: desk, one: one),
    ),
    CenterTabs(
      tabs: [for (final part in _parts) (part, words('decision.tabs.$part'))],
      value: _part,
      onChanged: (part) => setState(() => _part = part),
    ),
    ...switch (_part) {
      'board' => _hearings(context, desk, words, one),
      'work' => _work(context, desk, words, one),
      'versions' => [_Versions(desk: desk, one: one)],
      'history' => [_history(words, one)],
      _ => [DecisionContent(desk: desk, version: mapOrNull(one['version']), one: one)],
    },
  ]);

  // ─── The board about it ───

  List<Widget> _hearings(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('hearings.$key', args);
    final sessions = rowsOf(one['sessions']);
    final heard = sessions.where((session) => session['state'] == 'heard').firstOrNull;

    return [
      if (heard != null) _InShort(desk: desk, id: idOf(heard['id'])),
      RowsCard(
        title: word('title'),
        note: word('subtitle'),
        empty: word('none'),
        most: 8,
        rows: [
          for (final session in sessions)
            RowTile(
              title: word('of', {'when': words.moment(session['called_at']) ?? words.notKnown}),
              chips: [stateChip('session', session['state'], words.named(session['state_name']))],
              onTap: desk.tap(context, '/strategy/war-room/${session['id']}'),
              lines: [
                words.named(session['because_name']),
                if (words.person(session['called_by']) case final who?) word('by', {'name': who}),
                if (session['state'] == 'heard')
                  if (words.moment(session['finished_at']) case final day?)
                    word('until', {'when': day}),
              ],
            ),
        ],
      ),
    ];
  }

  // ─── What is done about it and what came of it ───

  List<Widget> _work(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('work.$key', args);
    final id = idOf(one['id']);
    final prepares = desk.can(mayPrepare);
    final isOver = const {'closed', 'outcome_measured'}.contains(one['state']);
    final mayTell =
        prepares &&
        one['state'] == 'closed' &&
        listOf(one['may_become']).contains('outcome_measured') &&
        one['began_on'] != null &&
        mapOf(one['version'])['measure'] != null;
    final outcomes = rowsOf(one['outcomes']);
    final isWithheld = (shareOf(one['outcomes_withheld']) ?? 0) > 0;
    final plans = rowsOf(one['plans']);
    String? nameOf(Object? said) => said is String ? isolated(said) : words.named(said);

    return [
      RowsCard(
        title: word('tasks'),
        note: word('tasksNote'),
        empty: word('noTasks'),
        rows: workRows(words, one['tasks']),
        foot: [
          if (prepares && !isOver)
            _act(giveWork(desk, words, (sent) => desk.repository.giveWork(id, sent))),
        ],
      ),
      if (plans.isNotEmpty)
        RowsCard(
          title: word('plans'),
          rows: [
            for (final plan in plans)
              RowTile(
                title: nameOf(plan['plan']) ?? '',
                onTap: desk.tap(context, plan['link'] as String?),
                lines: [
                  nameOf(plan['name']),
                  if (plan['role'] case final String role) word('roles.$role'),
                ],
              ),
          ],
        ),
      BoardCard(
        title: word('outcome'),
        note: word('outcomeNote'),
        children: [
          if (isWithheld) const RegionNotes(isWithheld: true),
          for (final outcome in outcomes) OutcomeFacts(outcome),
          if (outcomes.isEmpty && !isWithheld)
            ProseText(words.said(one['waits_for']) ?? word(isOver ? 'notMeasured' : 'notOver')),
          if (mayTell) ActBar(firm: false, first: tellOutcome(desk, words, one)),
        ],
      ),
      LessonsCard(
        desk: desk,
        title: word('lessons'),
        note: word('lessonsNote'),
        lessons: rowsOf(one['lessons']),
        none: word('noLessons'),
        foot: prepares && isOver ? _act(writeLesson(desk, words, one)) : null,
      ),
      if (isOver && desk.can('workforce.knowledge'))
        if (desk.tap(context, '/workforce/lessons?decision=${one['id']}') case final open?)
          LinkLine(words.strings('workforce.academy.lessons.fromDecision'), open),
    ];
  }

  Widget _act(PageAct act) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 14),
    child: ActBar(firm: false, first: act),
  );

  // ─── What happened ───

  Widget _history(BoardWords words, Json one) => RowsCard(
    title: words('history.title'),
    note: words('history.subtitle'),
    most: 15,
    rows: [
      for (final step in rowsOf(one['steps']))
        RowTile(
          title: words.said(step['said']) ?? '',
          lines: [
            words('history.by', {
              'who': words.person(step['by']) ?? words('history.itself'),
              'when': words.moment(step['at']) ?? '',
            }),
            if (step['version'] != null) words('versions.of', {'n': words.count(step['version'])}),
          ],
          children: [if (step['note'] case final String note when note.isNotEmpty) QuoteText(note)],
        ),
    ],
  );
}

/// Where a question stands, why it matters, who holds it, and what can be done with it now. What still
/// lacks is said beforehand, and what changed under it stands above everything else.
class _DecisionStanding extends StatelessWidget {
  const _DecisionStanding({required this.desk, required this.one});

  final BoardDesk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('decision.$key', args);
    final version = mapOf(one['version']);
    final prepares = desk.can(mayPrepare);
    final sits = rowsOf(one['sessions']).any(isUnderWay);
    final again = mapOf(one['look_again']);
    final place = placeInLife(one);
    final lacks = mayBeWritten(one) ? listOf(version['lacks_for_approval']) : const [];
    final acts = prepares ? _acts(words, lacks: lacks, sits: sits) : const <PageAct>[];
    final waits = one['state'] == 'awaiting_approval' ? version['approval_id'] : null;

    return SectionCard(
      title: isolated(words.title(one)),
      subtitle: words.said(one['kind_name']),
      child: BoardParts([
        if (listOf(again['said']).isNotEmpty || again['withheld'] == true)
          NoteBox(
            tone: Urgency.danger,
            title: word('lookAgain'),
            lines: [
              ...sentencesOf(words.strings, again['said']),
              if (again['withheld'] == true) word('lookAgainWithheld'),
            ],
          ),
        Wrap(
          spacing: 6,
          runSpacing: 6,
          children: [
            stateChip('decision', one['state'], words.named(one['state_name'])),
            SeverityChip('${one['severity']}'),
          ],
        ),
        WhileUnderWay(isOn: sits),
        if (place != null)
          StageBar(
            steps: [for (final step in life) words('life.$step')],
            at: place.at,
            isStopped: place.isStopped,
          ),
        SaidLines(one['waits_for']),
        BoardFacts([
          // What was chosen and what came of it are read before why it was asked.
          if (!const {'open', 'draft', 'under_review', 'reopened'}.contains(one['state']))
            fact(words('options.chosen'), switch (optionName(version, version['chosen'])) {
              final String name => isolated(name),
              _ => null,
            }),
          fact(word('cameOut'), words.said(rowsOf(one['outcomes']).firstOrNull?['outcome_name'])),
          fact(word('why'), switch (one['why']) {
            final String why when why.isNotEmpty => isolated(why),
            _ => null,
          }),
          fact(word('holder'), words.person(one['holder']) ?? word('nobody')),
          fact(word('decideBy'), words.day(one['decide_by'])),
          fact(word('deferredUntil'), words.day(one['deferred_until'])),
          fact(word('beganOn'), words.day(one['began_on'])),
          fact(word('closedOn'), words.day(one['closed_on']), switch (one['closed_note']) {
            final String note when note.isNotEmpty => isolated(note),
            _ => null,
          }),
          fact(word('askedBy'), words.person(one['asked_by']) ?? word('byTheCenter')),
        ]),
        if (desk.tap(context, mapOf(one['origin'])['link'] as String?) case final open?)
          LinkLine(word('toOrigin'), open),
        if (prepares && lacks.isNotEmpty) SaidLines(lacks, title: word('lacks')),
        if (prepares && mayBeWritten(one) && one['version'] == null) BoardNote(word('writeFirst')),
        if (sits) ProseText(word('sits')),
        if (waits != null)
          if (desk.tap(context, '/strategy/decisions/requests/$waits') case final open?)
            LinkLine(words('phone.toRequest'), open),
        if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1)),
        if (version['decided_note'] case final String note when note.isNotEmpty) ...[
          BoardNote(
            word('decidedNote', {
              'who': words.person(version['decided_by']) ?? words('history.itself'),
            }),
          ),
          QuoteText(note),
        ],
      ], spacing: 10),
    );
  }

  /// What the question can become now, and nothing else. The first is what usually comes next.
  List<PageAct> _acts(BoardWords words, {required List lacks, required bool sits}) {
    final version = mapOf(one['version']);
    final state = one['state'];
    final mayBecome = listOf(one['may_become']);
    final isWritten = mayBeWritten(one);
    final isHeard = state == 'under_review' && !sits;
    final maySend = isHeard && version['state'] == 'draft' && lacks.isEmpty;
    final id = idOf(one['id']);

    PageAct turn(
      String how, {
      required String label,
      required String said,
      String? body,
      List<FormAsk> asks = const [],
      Json also = const {},
      bool danger = false,
    }) => asksAbout(
      words('decision.$label'),
      body: body == null ? null : words('decision.$body'),
      said: words('decision.$said'),
      danger: danger,
      asks: (_) => asks,
      send: (sent) async {
        await desk.repository.turn(id, how, {...sent, ...also});

        return null;
      },
    );
    List<FormAsk> note(String label, {bool isRequired = true}) => [
      noteAsk(words('form.$label'), required: isRequired),
    ];

    return [
      if (maySend)
        turn(
          'submit',
          label: 'submit',
          body: 'submitNote',
          said: 'submitted',
          asks: note('note', isRequired: false),
          also: {'revision': version['revision']},
        ),
      if (isWritten && writtenOptions(version).isNotEmpty && !maySend)
        convokes(desk, words, id, isHeard ? 'convokeAgain' : 'convoke'),
      if (mayBecome.contains('in_progress'))
        turn('begin', label: 'begin', body: 'beginNote', said: 'begun'),
      if (state == 'deferred')
        doesAtOnce(
          words('decision.resume'),
          words('decision.resumed'),
          () => desk.repository.turn(id, 'resume'),
        ),
      if (state == 'in_progress')
        turn(
          'close',
          label: 'closeDone',
          body: 'closeDoneNote',
          said: 'closed',
          asks: note('closeNote'),
        ),
      if (mayBecome.contains('reopened') && state != 'awaiting_approval' && state != 'deferred')
        turn(
          'reopen',
          label: 'reopen',
          body: 'reopenNote',
          said: 'reopened',
          asks: note('reopenWhy'),
        ),
      if (state == 'awaiting_approval')
        turn(
          'withdraw',
          label: 'withdraw',
          body: 'withdrawNote',
          said: 'withdrawn',
          asks: note('note', isRequired: false),
        ),
      if (mayBecome.contains('deferred') && !sits)
        turn(
          'defer',
          label: 'defer',
          body: 'deferNote',
          said: 'deferred',
          asks: [dayAsk('until', words('decision.until'), required: true), ...note('note')],
        ),
      if (state != 'closed' && state != 'outcome_measured') changeHolder(desk, words, one),
      if (mayBecome.contains('closed') && (isWritten || state == 'approved' || state == 'deferred'))
        turn(
          'close',
          label: 'drop',
          body: 'dropNote',
          said: 'dropped',
          asks: note('dropWhy'),
          danger: true,
        ),
    ];
  }
}

/// What the last meeting came to: its recommendation or why there is none, how sure, and what each option
/// may bring or cost.
class _InShort extends StatelessWidget {
  const _InShort({required this.desk, required this.id});

  final BoardDesk desk;
  final int id;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey(id),
    panel: true,
    load: () => desk.repository.session(id),
    builder: (context, asked) {
      final words = BoardWords(context);
      final session = saidToTheReader(asked, words('leaveIt'));
      String word(String key, [Json? args]) => words('answer.$key', args);
      final result = mapOrNull(session['result']);
      final money = result == null ? null : moneyOfOptions(words, session);

      return BoardParts([
        BoardCard(
          title: word('last'),
          note: word('lastNote'),
          children: [
            if (session['result_withheld'] == true)
              const RegionNotes(isWithheld: true)
            else if (result == null)
              ProseText(word('none')),
            if (result != null) ...[
              ProseText(
                result['recommended'] != null
                    ? word('recommends', {'what': isolated('${result['recommended_name']}')})
                    : word('noRecommendation'),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              SaidLines(result['why']),
              ConfidenceNote(mapOf(result['confidence'])),
              if (session['asks_the_same_still'] == false) ProseText(word('otherQuestion')),
            ],
            if (desk.tap(context, '/strategy/war-room/$id') case final open?)
              LinkLine(word('open'), open),
          ],
        ),
        ?money,
      ]);
    },
  );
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

    return BoardParts([
      RowsCard(
        title: word('title'),
        note: word('subtitle'),
        empty: words('version.nothingWritten'),
        rows: [
          for (final one in all)
            RowTile(
              title: of(one['version']),
              chips: [stateChip('version', one['state'], words('versionStates.${one['state']}'))],
              lines: [
                if (words.day(one['submitted_at']) case final day?)
                  word('submitted', {'day': day})
                else
                  word('notSubmitted'),
                if (words.day(one['decided_at']) case final day?)
                  word('decided', {
                    'who': words.person(one['decided_by']) ?? words('history.itself'),
                    'day': day,
                  }),
              ],
            ),
        ],
      ),
      if (all.length > 1)
        BoardCard(
          title: word('compare'),
          children: [
            for (final (label, value, onChanged) in [
              ('from', from, (String to) => _from = to),
              ('to', to, (String to) => _to = to),
            ])
              DropdownButtonFormField<String>(
                key: ValueKey(label),
                initialValue: value,
                isExpanded: true,
                decoration: InputDecoration(labelText: word(label)),
                items: [
                  for (final one in numbers) DropdownMenuItem(value: one, child: Text(of(one))),
                ],
                onChanged: (to) => setState(() => onChanged(to ?? value)),
              ),
            if (from == to)
              ProseText(word('same'))
            else
              VersionDifferences(desk: widget.desk, one: widget.one, from: from, to: to),
          ],
        ),
      if (rowsOf(widget.one['sessions']).any((session) => session['state'] == 'heard'))
        BoardCard(
          title: word('today'),
          note: word('todayNote'),
          children: [
            if (!_wants)
              ActBar(
                firm: false,
                first: PageAct(word('check'), (_) async => setState(() => _wants = true)),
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
        ),
    ]);
  }
}
