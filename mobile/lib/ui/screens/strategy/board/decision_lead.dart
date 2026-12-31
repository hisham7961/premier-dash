/// What the page of a question opens on: what was chosen or what there is to choose from, how far along its way it is,
/// what comes next or what came of it, and what the board said.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../legal/act_sheet.dart' show FormAsk, NoteBox;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show WhileUnderWay, doesAtOnce;
import '../office/brief_points.dart' show LargeSentence, PointLight, gravitySaid, hueOfGravity;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import 'board_forms.dart';
import 'board_words.dart';
import 'outcomes.dart';
import 'session_lead.dart' show hueOfStage, huesOfOptions;

/// While one of these holds, nothing counts as chosen: what a version says is only what somebody prepares.
const _beforeTheChoice = {'open', 'draft', 'under_review', 'reopened'};

class DecisionLead extends StatelessWidget {
  const DecisionLead(this.one, {super.key, this.grip});

  final Json one;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final version = mapOf(one['version']);
    final chosen = optionName(version, version['chosen']);
    final options = rowsOf(version['options']);
    final gravity = gravitySaid(words.strings, '${one['severity']}');

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: isolated(words.title(one)),
      about: beside(words.strings, [words.said(one['kind_name']), gravity]),
      beside: PointLight(hueOfGravity(one['severity'], context.hues)),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _LooksAgain(one),
            if (chosen != null)
              Text(
                words(
                  _beforeTheChoice.contains(one['state']) ? 'version.chosen' : 'options.chosen',
                ),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            LargeSentence(
              chosen != null
                  ? isolated(chosen)
                  : words(options.isEmpty ? 'version.nothingWritten' : 'version.notChosen'),
              style: chosen != null ? context.type.headlineMedium : context.type.headlineSmall,
            ),
            if (_reason(version, chosen) case final said?) ...[
              const SizedBox(height: Space.two),
              ProseText(isolated(said), style: context.type.bodyMedium),
            ],
            if (chosen == null && options.isNotEmpty) ...[
              const SizedBox(height: Space.three),
              _ToChooseFrom(options),
            ],
            const SizedBox(height: Space.four),
            _Way(one),
          ],
        ),
      ),
    );
  }

  /// Why this one, once it is chosen. Until then why it is asked at all.
  String? _reason(Json version, String? chosen) =>
      switch (chosen == null ? one['why'] : version['because']) {
        final String said when said.isNotEmpty => said,
        _ => null,
      };
}

/// What it rests on has changed: it is read before anything else.
class _LooksAgain extends StatelessWidget {
  const _LooksAgain(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final again = mapOf(one['look_again']);
    if (listOf(again['said']).isEmpty && again['withheld'] != true) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.three),
      child: NoteBox(
        tone: Urgency.danger,
        title: words('decision.lookAgain'),
        lines: [
          ...sentencesOf(words.strings, again['said']),
          if (again['withheld'] == true) words('decision.lookAgainWithheld'),
        ],
      ),
    );
  }
}

/// The options by their names, each with the light it has all over the page.
class _ToChooseFrom extends StatelessWidget {
  const _ToChooseFrom(this.options);

  final List<Json> options;

  @override
  Widget build(BuildContext context) {
    final hues = huesOfOptions(options, context.hues);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final one in options)
          Row(
            spacing: Space.two,
            children: [
              PointLight(hues['${one['key']}']),
              Expanded(child: NameText('${one['name']}', style: context.type.bodyMedium)),
            ],
          ),
      ],
    );
  }
}

/// How far along its way it is: a stretch a step, whole where it is done. One that is open, put off or opened again
/// stands on none of them, and only its state is said.
class _Way extends StatelessWidget {
  const _Way(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    final place = placeInLife(one);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (place != null)
          ExcludeSemantics(
            child: InHue(
              (hues) => place.isStopped ? hues.coral : hues.teal,
              child: WayMarks([
                for (final (at, _) in life.indexed)
                  at < place.at || place.at == life.length - 1 || at == place.at && place.isStopped
                      ? 'done'
                      : at == place.at
                      ? 'now'
                      : 'open',
              ]),
            ),
          ),
        Row(
          spacing: Space.two,
          children: [
            PointLight(hueOfStage('${one['state']}', context.hues)),
            Expanded(
              child: Text(
                beside(strings, [
                  words.named(one['state_name']),
                  if (place != null)
                    strings('strategy.phone.decision.step', {
                      'n': words.count(place.at + 1),
                      'of': words.count(life.length),
                    }),
                ]),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// What the question can become now, and nothing else. The first is what usually comes next.
List<PageAct> actsOf(BoardDesk desk, BoardWords words, Json one) {
  if (!desk.can(mayPrepare)) return const [];
  final version = mapOf(one['version']);
  final state = one['state'];
  final mayBecome = listOf(one['may_become']);
  final isWritten = mayBeWritten(one);
  final sits = rowsOf(one['sessions']).any(isUnderWay);
  final lacks = isWritten ? listOf(version['lacks_for_approval']) : const [];
  final isHeard = state == 'under_review' && !sits;
  final maySend = isHeard && version['state'] == 'draft' && lacks.isEmpty;
  final id = idOf(one['id']);
  final hasOptions = writtenOptions(version).isNotEmpty;
  final mayChoose = isWritten && hasOptions && version['chosen'] == null && !isMoneyHidden(version);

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
    about: danger ? isolated(words.said(one['title']) ?? '') : null,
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
    // The board was heard, so the choice comes next. Before that it can be made as well.
    if (mayChoose && isHeard) chooseOption(desk, words, one),
    if (isWritten && hasOptions && !maySend)
      convokes(desk, words, id, isHeard ? 'convokeAgain' : 'convoke'),
    if (mayChoose && !isHeard) chooseOption(desk, words, one),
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
    if (mayTellOutcome(desk, one)) tellOutcome(desk, words, one),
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
    if (state != 'closed' && state != 'outcome_measured') changeHolder(desk, words, one),
    if (mayBecome.contains('deferred') && !sits)
      turn(
        'defer',
        label: 'defer',
        body: 'deferNote',
        said: 'deferred',
        asks: [dayAsk('until', words('decision.until'), required: true), ...note('note')],
      ),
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

/// Who may not see what an option costs does not write over it.
bool isMoneyHidden(Json version) =>
    rowsOf(version['options']).any((one) => one['money_withheld'] == true);

/// Its days are over and the figure is one no book holds, or one that is to be read now.
bool mayTellOutcome(BoardDesk desk, Json one) =>
    desk.can(mayPrepare) &&
    one['state'] == 'closed' &&
    listOf(one['may_become']).contains('outcome_measured') &&
    one['began_on'] != null &&
    mapOf(one['version'])['measure'] != null;

/// What comes next, with what it still lacks and what can be done: on the signal while this reader can take the step.
class DecisionNext extends StatelessWidget {
  const DecisionNext(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final BoardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('decision.$key', args);
    final version = mapOf(one['version']);
    final state = one['state'];
    final prepares = desk.can(mayPrepare);
    final sits = rowsOf(one['sessions']).any(isUnderWay);
    final isWritten = mayBeWritten(one);
    final lacks = prepares && isWritten ? listOf(version['lacks_for_approval']) : const [];
    final acts = actsOf(desk, words, one);
    final toRequest = state == 'awaiting_approval' && version['approval_id'] != null
        ? desk.tap(context, '/strategy/decisions/requests/${version['approval_id']}')
        : null;
    final nobody = one['holder'] == null && !const {'closed', 'outcome_measured'}.contains(state);
    final hasOptions = writtenOptions(version).isNotEmpty;
    // The options are written on the web. Until then the step this app can take is to give the question to somebody.
    final isNext =
        !sits &&
        (toRequest != null && desk.can('strategy.approve') ||
            acts.isNotEmpty &&
                (isWritten && hasOptions ||
                    isWritten && nobody ||
                    const {'approved', 'in_progress'}.contains(state) ||
                    mayTellOutcome(desk, one)));
    final (day, dayName) = state == 'deferred'
        ? (one['deferred_until'], word('deferredUntil'))
        : (one['decide_by'], word('decideBy'));
    final until =
        _beforeTheChoice.contains(state) || state == 'awaiting_approval' || state == 'deferred'
        ? DateTime.tryParse('$day')
        : null;
    final first = toRequest != null
        ? PageAct.taking(words('phone.toRequest'), (_) async {
            toRequest();

            return null;
          })
        : isNext
        ? acts.first
        : null;
    final others = [
      for (final act in acts)
        if (act != first) act,
    ];

    return Tile(
      rank: isNext ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            WhileUnderWay(isOn: sits),
            BesideGrip(
              grip,
              child: Text(
                until != null ? dayName : words.strings('strategy.phone.decision.next'),
                style: context.type.titleMedium,
              ),
            ),
            if (until != null) _Until(until),
            if (nobody) ProseText(words('work.forNobody')),
            if (sits) ProseText(word('sits')),
            SaidLines(one['waits_for']),
            if (lacks.isNotEmpty && hasOptions) SaidLines(lacks, title: word('lacks')),
            if (prepares && isWritten && !hasOptions) ProseText(word('writeFirst')),
            if (version['decided_note'] case final String note when note.isNotEmpty) ...[
              Text(
                word('decidedNote', {
                  'who': words.person(version['decided_by']) ?? words('history.itself'),
                }),
                style: context.type.bodySmall,
              ),
              QuoteText(note),
            ],
            if (first != null || others.isNotEmpty)
              ActBar(
                firm: first != null,
                first: first ?? others.first,
                others: first == null ? others.sublist(1) : others,
              ),
          ],
        ),
      ),
    );
  }
}

/// The day it has to be settled by or comes back on, large, and how far it is from today.
class _Until extends StatelessWidget {
  const _Until(this.day);

  final DateTime day;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final now = Formats.toBusiness(DateTime.now());
    final left = DateTime.utc(
      day.year,
      day.month,
      day.day,
    ).difference(DateTime.utc(now.year, now.month, now.day)).inDays;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LargeSentence(
          words.day(day.toIso8601String().substring(0, 10)) ?? words.notKnown,
          style: context.type.headlineMedium,
        ),
        Text(switch (left) {
          0 => words.strings('strategy.phone.today'),
          > 0 => atStart(words.strings.plural('legal.compliance.due.inDays', left)),
          _ => words.strings.plural('strategy.phone.decision.ago', -left),
        }, style: context.type.bodyMedium),
      ],
    );
  }
}

/// What came of it, in teal where it came as expected or better and in coral where it did not.
class DecisionOutcome extends StatelessWidget {
  const DecisionOutcome(this.outcome, {super.key, this.grip});

  final Json outcome;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);

    return Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(words('work.outcome'), style: context.type.titleMedium)),
            LargeSentence(words.named(outcome['outcome_name']), style: context.type.headlineSmall),
            OutcomeDrawn(outcome),
            OutcomeFacts(outcome, isWhole: false),
          ],
        ),
      ),
    );
  }
}

/// What the last meeting came to: its recommendation or why there is none, how sure it is, and the way to all of it.
class BoardSays extends StatelessWidget {
  const BoardSays(this.session, {super.key, required this.desk});

  final Json session;
  final BoardDesk desk;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('answer.$key', args);
    final result = mapOrNull(session['result']);
    final open = desk.tap(context, '/strategy/war-room/${session['id']}');
    final why = sentencesOf(words.strings, result?['why']);
    final head = result?['recommended'] != null
        ? word('recommends', {'what': isolated('${result?['recommended_name']}')})
        : word('noRecommendation');
    // Where the reason begins with the same words, it is the sentence itself and is not said twice.
    final came = why.where((line) => line.startsWith(head)).firstOrNull ?? head;

    return Tile(
      block: (hues) => hues.sky,
      title: word('last'),
      onOpen: open == null ? null : (_) => open(),
      openSays: word('open'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (session['result_withheld'] == true)
              ProseText(word('withheld'))
            else if (result == null)
              ProseText(word('none'))
            else ...[
              LargeSentence(came, style: context.type.titleLarge),
              for (final line in why)
                if (line != came) ProseText(line),
              ConfidenceNote(mapOf(result['confidence'])),
              if (session['asks_the_same_still'] == false) ProseText(word('otherQuestion')),
            ],
          ],
        ),
      ),
    );
  }
}
