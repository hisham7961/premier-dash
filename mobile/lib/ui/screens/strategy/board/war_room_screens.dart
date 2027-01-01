/// The meetings of the board and where their questions stand, and one meeting: how far apart the options are, what is
/// still not known, what each voice says, and what lay before it. Everything here is as it was on that day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../look/look_words.dart' show WhileUnderWay;
import '../office/brief_points.dart' show PointLight;
import '../parts/listing.dart';
import '../parts/nothing_yet.dart';
import '../parts/record.dart';
import '../parts/said.dart' show nothingHere;
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';
import 'decision_content.dart';
import 'session_lead.dart';
import 'session_parts.dart';

/// Which of the questions the board heard are not settled, and where each of the others stands by now.
class WarRoomScreen extends StatefulWidget {
  const WarRoomScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;
  final Map<String, String> at;

  @override
  State<WarRoomScreen> createState() => _WarRoomScreenState();
}

class _WarRoomScreenState extends State<WarRoomScreen> {
  /// The board never met: one piece says so and begins the first question, in place of an empty list.
  bool _hasNone = false;

  @override
  Widget build(BuildContext context) => StrategyPage(
    hasSides: true,
    page: 'strategy.warRoom',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final words = BoardWords(context);
      final desk = BoardDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        Sides([
          AsyncSection<Json>(
            key: const ValueKey('stands'),
            load: () async {
              final answer = await desk.repository.sessions(const {}, 1);
              final hasNone = rowsOf(answer['data']).isEmpty;
              if (mounted && hasNone != _hasNone) setState(() => _hasNone = hasNone);

              return answer;
            },
            shape: const LeadShape(),
            builder: (context, answer) {
              final heard = heardQuestions(rowsOf(answer['data']));
              final open = heard.where(isUnsettled).toList();
              // The way to all questions stands in the piece that leads, and by itself where no question was heard.
              final all = desk.tap(context, '/strategy/decisions?view=decisions');
              if (_hasNone) {
                return NothingYet(
                  words('room.none'),
                  more: words('room.subtitle'),
                  begins: desk.can(mayPrepare) ? beginQuestion(desk, words) : null,
                  act: all == null ? null : Act(words('room.toDecisions'), onPressed: all),
                );
              }
              if (heard.isEmpty) {
                return all == null
                    ? const SizedBox.shrink()
                    : RowPanel(
                        children: [
                          EntryRow(
                            name: words('room.toDecisions'),
                            lead: const SignMark(Signs.scale),
                            goesOn: true,
                            onTap: all,
                          ),
                        ],
                      );
              }
              Widget lead([Cuts? grip]) => _Standing(
                heard,
                desk: desk,
                grip: grip,
                all: all,
                isAll: idOf(mapOf(answer['meta'])['last_page']) <= 1,
              );
              Widget waits([Cuts? grip]) => _Unsettled(open, desk: desk, grip: grip);

              return open.isEmpty
                  ? lead()
                  : Gripping.isFor(context)
                  ? Gripping(above: lead, below: waits, share: 0.5)
                  : Column(spacing: Space.two, children: [lead(), waits()]);
            },
          ),
          if (!_hasNone)
            Aside(
              CenterList(
                title: words('room.list'),
                ask: desk.repository.sessions,
                start: widget.at,
                filters: [
                  FormAsk.choice('state', words('room.state'), [
                    for (final one in sessionStates) (one, words('sessions.$one'), null),
                  ]),
                ],
                head: (rows, _) => WhileUnderWay(isOn: rows.any(isUnderWay)),
                row: (one) => _SessionRow(one, desk: desk),
                none: (_, {required isNarrowed}) => nothingHere(
                  words.strings,
                  isNarrowed: isNarrowed,
                  otherwise: words('room.none'),
                ),
                notes: (_) => [words('room.subtitle'), words('room.listNote')],
              ),
            ),
        ]),
      ];
    },
  );
}

/// A meeting in the list: its question, where that stands by now, who called it and why. Where the meeting itself is not
/// over, or came to nothing, that is said first.
class _SessionRow extends StatelessWidget {
  const _SessionRow(this.one, {required this.desk});

  final Json one;
  final BoardDesk desk;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final decision = mapOf(one['decision']);
    final isHeard = one['state'] == 'heard';

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.four),
      child: EntryRow(
        name: isolated(words.title(decision)),
        about: words.line([
          beside(words.strings, [
            if (!isHeard) words.named(one['state_name']),
            words.named(decision['state_name']),
            words.said(decision['kind_name']),
          ]),
          '${words('room.called')}: ${beside(words.strings, [words.person(one['called_by']), words.moment(one['called_at']) ?? words.notKnown])}',
          if (one['because_name'] case final why?) '${words('room.why')}: ${words.named(why)}',
        ]),
        lead: PointLight(
          isHeard ? hueOfStage('${decision['state']}', context.hues) : hueOfMeeting(one, context),
        ),
        goesOn: true,
        onTap: desk.tap(context, '/strategy/war-room/${one['id']}'),
      ),
    );
  }
}

/// How many questions the board heard, each a piece in the hue of where it stands now, and one press for each stage. The
/// questions of the stage that is pressed stand under it by name.
class _Standing extends StatefulWidget {
  const _Standing(this.heard, {required this.desk, required this.isAll, this.all, this.grip});

  final List<Json> heard;
  final BoardDesk desk;
  final bool isAll;

  /// Opens the page of all questions, for whom it is.
  final VoidCallback? all;
  final Cuts? grip;

  @override
  State<_Standing> createState() => _StandingState();
}

class _StandingState extends State<_Standing> {
  String? _open;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final (:heard, :desk, :grip) = (heard: widget.heard, desk: widget.desk, grip: widget.grip);
    final stages = {for (final one in heard) '${one['state']}'}.toList()
      ..sort((a, b) => stagesInOrder.indexOf(a).compareTo(stagesInOrder.indexOf(b)));
    List<Json> at(String stage) => [
      for (final one in heard)
        if ('${one['state']}' == stage) one,
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words.strings('strategy.phone.room.stand'),
      about: widget.isAll ? null : words.strings('strategy.phone.room.latest'),
      // What grips in is met by the foot, and by nothing of what stands over it.
      padding: Tile.room.copyWith(
        bottom: grip == null || widget.all != null ? null : 62 + Space.three,
      ),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Digits(Decimal.tryParse(heard.length), style: FigureSize.lead.style(context)),
            ),
            ExcludeSemantics(
              child: Row(
                spacing: Space.one,
                children: [
                  for (final stage in stages)
                    for (final _ in at(stage)) Expanded(child: _Piece(stage)),
                ],
              ),
            ),
            LayoutBuilder(
              builder: (context, room) {
                // As many beside each other as leave a stage its name in whole words.
                final least = MediaQuery.textScalerOf(context).scale(132);
                final most = (room.maxWidth / least).floor().clamp(1, 4);
                final beside = stages.length < most ? stages.length : most;
                final wide = (room.maxWidth - Space.one * (beside - 1)) / beside;

                return Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  children: [
                    for (final stage in stages)
                      SizedBox(
                        width: wide,
                        child: _Stage(
                          stage,
                          name: words.named(at(stage).first['state_name']),
                          count: words.count(at(stage).length),
                          isOpen: stage == _open,
                          onTap: () => setState(() => _open = stage == _open ? null : stage),
                        ),
                      ),
                  ],
                );
              },
            ),
            if (_open case final stage?)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in at(stage))
                    EntryRow(
                      name: isolated(words.title(one)),
                      about: words.said(one['kind_name']),
                      goesOn: true,
                      onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
                    ),
                ],
              ),
            if (widget.all case final all?)
              Padding(
                padding: EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0),
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: LinkLine(words('room.toDecisions'), all),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One question. What nobody works on by now is an outline and never a full piece.
class _Piece extends StatelessWidget {
  const _Piece(this.stage);

  final String stage;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfStage(stage, context.hues);

    return Container(
      height: Space.seven,
      decoration: hue == null
          ? bead(context, null, corner: Corner.inner, edge: context.shades.text3, width: 1.5)
          : BoxDecoration(
              borderRadius: BorderRadius.circular(Corner.inner),
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [hue.from, hue.to],
              ),
            ),
    );
  }
}

/// A stage with how many questions stand there. It opens on them, and what it opens stands under all of the stages.
class _Stage extends StatelessWidget {
  const _Stage(
    this.stage, {
    required this.name,
    required this.count,
    required this.isOpen,
    required this.onTap,
  });

  final String stage;
  final String name;
  final String count;
  final bool isOpen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    final ink = isOpen ? shades.onBone : shades.text;

    return Semantics(
      button: true,
      expanded: isOpen,
      label: '$name: $count',
      excludeSemantics: true,
      onTap: onTap,
      child: Material(
        color: isOpen ? shades.bone : shades.up,
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onTap,
          child: Container(
            constraints: const BoxConstraints(minHeight: 48),
            alignment: AlignmentDirectional.centerStart,
            padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
            child: Row(
              spacing: Space.two,
              children: [
                PointLight(hueOfStage(stage, context.hues), size: Space.two),
                Expanded(
                  child: Text(name, style: context.type.labelMedium?.copyWith(color: ink)),
                ),
                Text(count, style: context.type.titleSmall?.copyWith(color: ink)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The questions that were heard and are not settled, one at a time, the one with the nearest day first.
class _Unsettled extends StatelessWidget {
  const _Unsettled(this.open, {required this.desk, this.grip});

  final List<Json> open;
  final BoardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final all = [...open]
      ..sort((a, b) => '${a['decide_by'] ?? '9'}'.compareTo('${b['decide_by'] ?? '9'}'));

    return Matters(
      [
        for (final one in all)
          Matter(
            key: '${one['id']}',
            what: isolated(words.title(one)),
            kind: words.named(one['state_name']),
            why: one['why'] is String ? isolated('${one['why']}') : null,
            due: switch (words.day(one['decide_by'])) {
              final day? => '${words('decision.decideBy')} $day',
              null => null,
            },
            onOpen: desk.tap(context, '/strategy/decisions/${one['id']}'),
          ),
      ],
      title: words.strings('strategy.phone.room.unsettled'),
      emptySays: words.strings('strategy.phone.room.settled'),
      grip: grip,
      allSays: words.strings('statistics.showAll', {'n': '${all.length}'}),
      onAll: () => openSheet<void>(
        context,
        title: words.strings('strategy.phone.room.unsettled'),
        builder: (sheet) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in all)
              EntryRow(
                name: isolated(words.title(one)),
                about: beside(words.strings, [
                  words.named(one['state_name']),
                  if (words.day(one['decide_by']) case final day?)
                    '${words('decision.decideBy')} $day',
                ]),
                lead: PointLight(hueOfStage('${one['state']}', sheet.hues)),
                goesOn: true,
                onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
              ),
          ],
        ),
      ),
    );
  }
}

class SessionScreen extends StatelessWidget {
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

  /// `tab`, where a link leads to one part of it: that part is open. It counts once the board was heard.
  final Map<String, String> at;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.boardSession',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        RecordSection(
          shape: const LeadShape(),
          load: () => desk.repository.session(id),
          builder: (context, one) =>
              _whole(context, desk, saidToTheReader(one, BoardWords(context)('leaveIt'))),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, BoardDesk desk, Json one) {
    final isHeard = one['state'] == 'heard';
    final next = nextOf(context, desk, one);
    Widget lead([Cuts? grip]) => SessionLead(one, desk: desk, grip: grip);
    final part = at['tab'];

    return Sides([
      if (next == null)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: next, share: 0.5)
      else ...[
        lead(),
        next(null),
      ],
      // What lay before the board, its voices and its answer are written once it was heard. Until then there is only
      // the question.
      if (!isHeard)
        DecisionContent(desk: desk, version: mapOrNull(one['version']))
      else ...[
        if (mapOrNull(one['result']) case final result?) JudgedBy(result),
        MoneyOfEach(one),
        VoicesPanel(one, desk: desk, isOpen: part == 'voices'),
        Aside(OpenPoints(one, desk: desk, isOpen: part == 'open')),
        Aside(
          BeforeIt(one, desk: desk, isOpen: part == 'facts', isQuestionOpen: part == 'question'),
        ),
      ],
      Aside(AboutSession(one, desk: desk)),
    ]);
  }
}
