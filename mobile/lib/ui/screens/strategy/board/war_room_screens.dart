/// The meetings of the board, and one of them: what it came to, what each voice says, what lay before it and
/// what is still open. Everything here is as it was on that day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show WhileUnderWay, doesAtOnce;
import '../parts/facts.dart';
import '../parts/figures.dart' show daysTold;
import '../parts/listing.dart';
import '../parts/project.dart' show amountSaid;
import '../parts/record.dart';
import '../parts/said.dart';
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_parts.dart';
import 'board_words.dart';
import 'decision_content.dart';

class WarRoomScreen extends StatelessWidget {
  const WarRoomScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.warRoom',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        ProseText(words('room.subtitle')),
        CenterList(
          title: words('room.list'),
          ask: desk.repository.sessions,
          start: at,
          filters: [
            FormAsk.choice('state', words('room.state'), [
              for (final one in sessionStates) (one, words('sessions.$one'), null),
            ]),
          ],
          head: (rows, _) => WhileUnderWay(isOn: rows.any(isUnderWay)),
          row: (one) => RowTile(
            title: isolated(words.title(one['decision'])),
            chips: [stateChip('session', one['state'], words.named(one['state_name']))],
            onTap: desk.tap(context, '/strategy/war-room/${one['id']}'),
            lines: [
              words.said(mapOf(one['decision'])['kind_name']),
              '${words('room.why')}: ${words.named(one['because_name'])}',
              '${words('room.called')}: '
                  '${words.line([words.person(one['called_by']), words.moment(one['called_at']) ?? words.notKnown])}',
              if (mapOrNull(one['decision'])?['state_name'] case final state?)
                '${words('room.decision')}: ${words.named(state)}',
            ],
          ),
          none: (_, {required isNarrowed}) =>
              nothingHere(words.strings, isNarrowed: isNarrowed, otherwise: words('room.none')),
          notes: (_) => [words('room.listNote')],
        ),
        if (desk.tap(context, '/strategy/decisions?view=decisions') case final open?)
          LinkLine(words('room.toDecisions'), open),
      ];
    },
  );
}

const _parts = ['answer', 'voices', 'facts', 'open', 'question'];

class SessionScreen extends StatefulWidget {
  const SessionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    this.at = const {},
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;

  /// `tab`, where a link leads to one part of it. It counts once the board was heard.
  final Map<String, String> at;

  @override
  State<SessionScreen> createState() => _SessionScreenState();
}

class _SessionScreenState extends State<SessionScreen> {
  late String _part = _parts.contains(widget.at['tab']) ? widget.at['tab']! : 'answer';

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.boardSession',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        RecordSection(
          load: () => desk.repository.session(widget.id),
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
    final isHeard = one['state'] == 'heard';
    final isOlder = isHeard && one['asks_the_same_still'] == false;
    final decision = mapOf(one['decision']);

    final called = BoardFacts([
      fact(words('session.because'), words.named(one['because_name'])),
      fact(
        words('session.called'),
        words('session.calledBy', {
          'who': words.person(one['called_by']) ?? words('decision.byTheCenter'),
          'when': words.moment(one['called_at']) ?? '',
        }),
      ),
      if (isHeard) fact(words('session.finished'), words.moment(one['finished_at'])),
    ]);

    return BoardParts([
      if (isUnderWay(one))
        NoteBox(title: words('session.underWay'), lines: [words('session.underWayBody')])
      else if (one['state'] == 'failed')
        NoteBox(
          tone: Urgency.danger,
          title: words('session.failed'),
          lines: [words('session.failedBody')],
        )
      else if (isOlder)
        NoteBox(
          tone: Urgency.warning,
          title: words('session.older'),
          lines: [words('session.olderBody')],
        ),
      BoardCard(
        title: isolated(words.title(decision)),
        children: [
          Wrap(
            children: [
              stateChip('session', one['state'], words.named(one['state_name'])),
              WhileUnderWay(isOn: isUnderWay(one)),
            ],
          ),
          if (!isHeard) called,
          if (desk.tap(context, '/strategy/decisions/${one['decision_id']}') case final open?)
            LinkLine(words('answer.toDecision'), open),
          if (desk.can(mayPrepare) &&
              decision['state'] == 'under_review' &&
              (one['state'] == 'failed' || isOlder))
            ActBar(first: convokes(desk, words, idOf(one['decision_id']), 'convokeAgain')),
        ],
      ),
      if (isHeard)
        CenterTabs(
          tabs: [for (final part in _parts) (part, words('session.tabs.$part'))],
          value: _part,
          onChanged: (part) => setState(() => _part = part),
        ),
      // What lay before the board, its voices and its answer are written once it was heard. Until then
      // there is only the question.
      ...switch (isHeard ? _part : 'question') {
        'voices' => _voices(desk, words, one),
        'facts' => _facts(context, desk, words, one),
        'open' => _open(context, desk, words, one),
        'question' => [DecisionContent(desk: desk, version: mapOrNull(one['version']))],
        _ => _answer(context, desk, words, one),
      },
      // What it came to is read first, and who called it when below.
      if (isHeard) BoardCard(title: words('session.about'), children: [called]),
    ]);
  }

  // ─── What it came to ───

  List<Widget> _answer(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('answer.$key', args);
    final result = mapOrNull(one['result']);
    final isWithheld = one['result_withheld'] == true;
    if (result == null) {
      return [
        BoardCard(
          title: word('title'),
          children: [ProseText(word(isWithheld ? 'withheld' : 'none'))],
        ),
      ];
    }

    final confidence = mapOf(result['confidence']);
    final repeated = {for (final said in listOf(confidence['because'])) mapOf(said)['text']};
    final hasRecommended = result['recommended'] != null;
    final next = switch (one) {
      {'asks_the_same_still': false} => 'nextAskAgain',
      _ when mapOf(one['decision'])['state'] != 'under_review' => null,
      _ => hasRecommended ? 'nextChoose' : 'nextSettle',
    };
    final money = moneyOfOptions(words, one, isWhole: true);

    return [
      BoardCard(
        title: word('title'),
        children: [
          Wrap(
            children: [
              StateChip(
                word(hasRecommended ? 'recommended' : 'notRecommended'),
                hasRecommended ? Signal.positive : Signal.warning,
              ),
            ],
          ),
          ProseText(
            hasRecommended
                ? word('recommends', {'what': isolated('${result['recommended_name']}')})
                : word('noRecommendation'),
            style: Theme.of(context).textTheme.titleMedium,
          ),
          SaidLines([
            for (final said in listOf(result['why']))
              if (!repeated.contains(mapOf(said)['text'])) said,
          ]),
          if (confidence.isNotEmpty) ConfidenceNote(confidence),
          SaidLines(one['agreement_note'], isQuiet: true),
          if (next != null) ProseText(word(next)),
          if (listOf(result['gaps']).isNotEmpty)
            LinkLine(word('toOpen'), () => setState(() => _part = 'open')),
        ],
      ),
      SectionCard(title: words('matrix.title'), child: BoardNote(words('matrix.subtitle'))),
      OptionsJudged(result),
      if (money != null) ...[
        SectionCard(title: words('money.title'), child: BoardNote(words('money.subtitle'))),
        money,
      ],
      _turns(words, rowsOf(result['sensitivity'])),
      BoardCard(
        title: words('words.title'),
        note: words('words.subtitle'),
        children: [InWords(desk: desk, session: one)],
      ),
      if (!isWithheld) _marks(desk, words, one),
    ];
  }

  /// Which option would lead if one criterion counted for nothing, for half or for twice as much.
  Widget _turns(BoardWords words, List<Json> turns) {
    const how = ['none', 'half', 'twice'];
    String word(String key, [Json? args]) => words('turns.$key', args);
    String? weightOf(Object? weight) => switch (shareOf(weight)) {
      0 => 'none',
      0.5 => 'half',
      2 => 'twice',
      _ => null,
    };
    final turning = {
      for (final one in turns)
        if (one['turns'] == true) '${one['criterion']}',
    };

    return RowsCard(
      title: word('title'),
      note: word('subtitle'),
      head: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
          child: ProseText(
            turning.isEmpty
                ? word('nothing')
                : word('some', {
                    'of': words.list([for (final one in turning) words('criteria.$one')]),
                  }),
          ),
        ),
      ],
      rows: [
        for (final criterion in turning)
          RowTile(
            title: words('criteria.$criterion'),
            children: [
              for (final weight in how)
                if (turns
                        .where(
                          (one) =>
                              one['criterion'] == criterion && weightOf(one['weight']) == weight,
                        )
                        .firstOrNull
                    case final one?)
                  FactRow(
                    word(weight),
                    value: words.line([
                      switch (one['first_name']) {
                        final String name when name.isNotEmpty => isolated(name),
                        _ => word('nobody'),
                      },
                      if (one['turns'] == true) word('turned'),
                    ]),
                  ),
            ],
          ),
      ],
    );
  }

  static const _marksInOrder = ['useful', 'incomplete', 'irrelevant', 'wrong'];

  /// What people made of it, one mark a person.
  Widget _marks(BoardDesk desk, BoardWords words, Json one) {
    String word(String key) => words('marks.$key');
    final marks = rowsOf(one['marks']);
    final mine = marks.where((mark) => mark['is_yours'] == true).firstOrNull;
    final id = idOf(one['id']);

    return RowsCard(
      title: word('title'),
      note: word('subtitle'),
      empty: word('none'),
      rows: [
        for (final mark in marks)
          RowTile(
            title: mark['is_yours'] == true
                ? word('you')
                : words.person(mark['by']) ?? word('somebody'),
            chips: [stateChip('mark', mark['mark'], word('of.${mark['mark']}'))],
            lines: [words.day(mark['at'])],
            children: [
              if (mark['because'] case final String because when because.isNotEmpty)
                QuoteText(because),
            ],
          ),
      ],
      foot: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 14),
          child: ActBar(
            firm: false,
            first: asksAbout(
              word(mine == null ? 'mark' : 'change'),
              title: word('mark'),
              said: word('marked'),
              held: {'mark': mine?['mark'], 'because': mine?['because']},
              asks: (_) => [
                FormAsk.choice('mark', word('what'), [
                  for (final mark in _marksInOrder) (mark, word('of.$mark'), null),
                ], required: true),
                FormAsk.words('because', word('because'), lines: 3),
              ],
              send: (sent) async {
                await desk.repository.judge(id, sent);

                return null;
              },
            ),
            others: [
              if (mine != null)
                doesAtOnce(
                  word('takeBack'),
                  word('takenBack'),
                  () => desk.repository.takeJudgingBack(id),
                ),
            ],
          ),
        ),
      ],
    );
  }

  // ─── The voices ───

  /// They are rules over the same facts and are never called people.
  List<Widget> _voices(BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('voices.$key', args);
    final version = mapOf(one['version']);
    final isWithheld = one['voices_withheld'] == true;
    final disagree = one['do_they_disagree'] == true;
    String named(Object? key) => isolated(optionName(version, key) ?? '$key');
    final facts = {for (final fact in rowsOf(one['facts'])) fact['key']: fact['said']};

    return [
      SectionCard(
        title: word('title'),
        subtitle: word('subtitle'),
        child: BoardParts([
          if (isWithheld) const RegionNotes(isWithheld: true),
          Wrap(
            children: [
              // Of voices this reader may not hear, nobody can say that they agree.
              StateChip(
                word(switch (one['do_they_disagree']) {
                  true => 'disagree',
                  false when !isWithheld => 'agree',
                  _ => 'cannotTell',
                }),
                disagree ? Signal.warning : Signal.none,
              ),
            ],
          ),
          SaidLines(one['agreement_note']),
        ], spacing: 10),
      ),
      for (final voice in rowsOf(one['voices']))
        BoardCard(
          title: words.named(voice['name']),
          note: words.named(voice['answers_for']),
          children: [
            if (voice['withheld'] == true)
              ProseText(word('withheld'))
            else ...[
              if (voice['position'] != null)
                ProseText(switch (voice['position']) {
                  'for' => word('for', {'what': named(voice['option'])}),
                  'failed' => word('failed'),
                  _ => word('abstains'),
                }),
              if (listOf(voice['against']) case final against when against.isNotEmpty)
                ProseText(word('against', {'what': words.list(against.map(named))})),
              SaidLines(voice['reasons'], title: word('reasons')),
              SaidLines(voice['challenges'], title: word('challenges')),
              SaidLines(voice['alternatives'], title: word('alternatives')),
              if (mapOrNull(voice['confidence']) case final confidence?) ConfidenceNote(confidence),
              if ([for (final key in listOf(voice['rests_on'])) ?facts[key]] case final rests
                  when rests.isNotEmpty)
                Folded(bare: true, title: word('rests'), children: [SaidLines(rests)]),
              if (voice['position'] != null && voice['position'] != 'failed')
                InWords(desk: desk, session: one, voice: '${voice['voice']}'),
            ],
            if (words.named(mapOf(voice['seat'])['name']) case final seat when seat.isNotEmpty)
              BoardNote(word('seat', {'name': isolated(seat)})),
          ],
        ),
    ];
  }

  // ─── What lay before it ───

  static const _sections = [
    'goal',
    'profile',
    'figures',
    'forecast',
    'money',
    'whatif',
    'law',
    'evidence',
    'assumptions',
    'lessons',
    'other',
  ];

  static String _sectionOf(Json fact) =>
      _sections.contains(fact['section']) ? '${fact['section']}' : _sections.last;

  /// Each fact with how far it can be relied on and the days it is about, frozen as it was.
  List<Widget> _facts(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('facts.$key', args);
    final isWithheld = one['facts_withheld'] == true;
    final all = rowsOf(one['facts']);
    final rows = [
      for (final section in _sections) ...all.where((fact) => _sectionOf(fact) == section),
    ];
    final missing = [for (final part in rowsOf(one['missing'])) part['said']];

    return [
      RowsCard(
        title: word('title'),
        note: word('subtitle'),
        most: 12,
        head: [
          if (isWithheld)
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 0, 16, 14),
              child: RegionNotes(isWithheld: true),
            ),
        ],
        empty: isWithheld ? '' : word('none'),
        rows: [
          for (final fact in rows)
            RowTile(
              title: words.said(fact['said']) ?? '',
              chips: [StandingChip('${fact['standing']}')],
              onTap: desk.tap(context, fact['link'] as String?),
              lines: [word('sections.${_sectionOf(fact)}')],
              children: [
                _valueOf(words, fact),
                BoardNote(
                  daysTold(
                        words.strings,
                        fact['on'] ??
                            (fact['from'] == null && fact['to'] == null
                                ? null
                                : {
                                    'start': fact['from'] ?? fact['to'],
                                    'end': fact['to'] ?? fact['from'],
                                  }),
                      ) ??
                      word('noDays'),
                ),
              ],
            ),
        ],
      ),
      if (missing.isNotEmpty)
        BoardCard(
          title: word('missing'),
          note: word('missingNote'),
          children: [SaidLines(missing, isInTheWay: true)],
        ),
    ];
  }

  Widget _valueOf(BoardWords words, Json fact) {
    if (mapOrNull(fact['figure']) case final figure?) {
      return FactValue({
        'figure': {'metric': figure, 'kind': figure['currency'] == null ? 'count' : 'money'},
      });
    }
    final more = mapOf(fact['more']);

    return switch (fact['section'] == 'money'
        ? amountSaid(words.strings, more['base'], more['currency'])
        : null) {
      final amount? => ProseText(words('facts.likely', {'amount': amount})),
      null => BoardNote(words(fact['is_known'] == true ? 'facts.asSaid' : 'facts.unknown')),
    };
  }

  // ─── What is not settled ───

  List<Widget> _open(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('open.$key', args);
    final result = mapOrNull(one['result']);
    final isWithheld = one['result_withheld'] == true;
    final id = idOf(one['id']);
    final gives = desk.can(mayPrepare);
    final version = mapOf(one['version']);

    PageAct give([String? title]) => giveWork(
      desk,
      words,
      (sent) => desk.repository.settle(id, sent),
      label: title == null ? null : word('give'),
      title: title,
    );

    return [
      RowsCard(
        title: word('title'),
        note: word('subtitle'),
        most: 12,
        empty: isWithheld
            ? words.strings('strategy.parts.region.withheld')
            : result == null
            ? words('voices.notHeard')
            : word('none'),
        rows: [
          for (final gap in rowsOf(result?['gaps']))
            RowTile(
              title: words.said(gap['said']) ?? '',
              lines: [
                if (optionName(version, gap['option']) case final name?)
                  word('ofOption', {'name': isolated(name)}),
                if (gap['part'] case final String part
                    when words.strings.or('strategy.board.criteria.$part', '').isNotEmpty)
                  words('criteria.$part'),
              ],
              children: [
                if (gives) ActBar(firm: false, first: give(words.said(gap['said']) ?? '')),
              ],
            ),
        ],
        foot: [
          if (desk.tap(context, '/strategy/research') case final open?)
            LinkLine(word('research'), open),
        ],
      ),
      if (result != null) ...[
        BoardCard(
          title: word('checks'),
          note: word('checksNote'),
          children: [
            if (result['checks_withheld'] == true) const RegionNotes(isWithheld: true),
            SaidLines(result['checks']),
          ],
        ),
        RowsCard(
          title: word('work'),
          empty: word('noWork'),
          rows: workRows(words, one['work_to_settle']),
          foot: [
            if (gives)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 14),
                child: ActBar(firm: false, first: give()),
              ),
          ],
        ),
      ],
    ];
  }
}
