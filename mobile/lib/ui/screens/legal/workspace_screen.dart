/// Asking about one legal entity: what can be asked at once runs down into the box one writes in, and where the
/// assistant is switched off, why it is leads and what can be read without it follows. Once something was asked the
/// answers lead, each with what it stands on; what the reader asked before stands beneath. The reviews of the executives and the entity's history are
/// a page of their own each.
///
/// Whoever may not ask the assistant still reads those two, and starts on the reviews.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../data/open_questions.dart';
import '../../../core/api_client.dart';
import '../../../core/voice.dart';
import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/ask_about.dart';
import '../../../models/assistant.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../assistant_screen.dart' show AnswerTurn, AssistantScreen;
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'executive_reviews_screen.dart';
import 'legal_history_screen.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show openAndReturn;
import 'question_streams.dart';
import 'searched_list.dart' show bringIntoView;

class WorkspaceScreen extends StatefulWidget {
  const WorkspaceScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.conversation,
    this.speaker,
  });

  final AuthController auth;
  final FiltersController filters;

  /// One of the reader's own conversations, which is where the history and the words of a review
  /// lead.
  final int? conversation;

  /// The voice an answer is read out with. Null means the phone's own.
  final Speaker? speaker;

  @override
  State<WorkspaceScreen> createState() => _WorkspaceScreenState();
}

class _WorkspaceScreenState extends State<WorkspaceScreen> {
  late int? _conversation = widget.conversation;
  int? _whose;

  /// The conversation the link named, for the entity it was about. Another entity is another
  /// conversation, and coming back to the first begins a new one too.
  int? _linkedFor(int entity) {
    if ((_whose ??= entity) != entity) _conversation = null;

    return _conversation;
  }

  @override
  Widget build(BuildContext context) {
    final (auth, filters) = (widget.auth, widget.filters);
    if (!(auth.user?.can('ai.use') ?? false)) {
      return ExecutiveReviewsScreen(auth: auth, filters: filters);
    }
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.workspace,
      title: strings('legal.workspace.title'),
      auth: auth,
      filters: filters,
      entity: true,
      hasSides: true,
      regions: (context, subject) => [
        _Talk(
          auth: auth,
          filters: filters,
          entity: subject.entity,
          conversation: _linkedFor(subject.entityId),
          speaker: widget.speaker,
        ),
      ],
    );
  }
}

/// What was asked and answered, the questions the server offers about an entity, and the one being
/// written.
class _Talk extends StatefulWidget {
  const _Talk({
    required this.auth,
    required this.filters,
    required this.entity,
    this.conversation,
    this.speaker,
  });

  final AuthController auth;
  final FiltersController filters;
  final Json entity;
  final int? conversation;
  final Speaker? speaker;

  @override
  State<_Talk> createState() => _TalkState();
}

class _TalkState extends State<_Talk> with Acts {
  final _question = TextEditingController();
  final _box = FocusNode();
  final _earlier = GlobalKey<AsyncSectionState<Json>>();

  /// The last thing asked, which is brought to the top of the screen so that its answer is read from
  /// where it begins.
  final _asked = GlobalKey();

  List<ChatMessage> _turns = const [];
  int? _conversation;

  /// Which thread is on screen. What arrives for one that has been left is not drawn.
  int _thread = 0;

  /// Why an earlier conversation is not on screen: it is being fetched, there is none
  /// ([LoadState.empty]), or it could not be had.
  LoadState? _opening;

  /// Null until the server has said whether anything can be asked at all.
  AssistantStatus? _standing;
  AskCapability _offers = AskCapability.none;

  /// Both have answered, or will not: until then the page keeps the place of what leads it.
  bool _isKnown = false;

  Speaker? _speaker;
  bool _speaks = false;
  int? _reading;

  Speaker get _voice => _speaker ??= widget.speaker ?? DeviceSpeaker();
  bool get _closed => _standing?.ready == false;

  AskSubject get _subject =>
      AskSubject(kind: AskSubject.legalEntity, id: '${idOf(widget.entity['id'])}');

  @override
  void initState() {
    super.initState();
    _learn();
    if (widget.conversation case final id?) {
      _goOn(id);
    } else {
      _pickUp();
    }
  }

  @override
  void dispose() {
    // A voice still reading an answer its reader has left is a voice nobody can stop.
    _speaker?.hush();
    _question.dispose();
    _box.dispose();
    super.dispose();
  }

  /// What can be asked here, and whether this phone can read an answer out. What could not be found
  /// out is not offered, and a question can be written all the same.
  Future<void> _learn() async {
    final assistant = widget.auth.assistant;
    final standing = assistant.status().then<AssistantStatus?>(
      (standing) => standing,
      onError: (Object _) => null,
    );

    var speaks = false;
    try {
      final known = await assistant.capabilities();
      if (!mounted) return;
      _offers = known.ask;
      speaks = known.voice.output;
    } on ApiException {
      // The question can be written without them.
    }
    final now = await standing;
    if (!mounted) return;
    setState(() {
      _standing = now;
      _isKnown = true;
    });
    if (!speaks) return;

    final has = await _voice.speaks(Strings.of(context).locale.languageCode);
    if (mounted) setState(() => _speaks = has);
  }

  void _hush() {
    _speaker?.hush();
    _reading = null;
  }

  void _clear([int? conversation, LoadState? opening]) {
    _hush();
    setState(() {
      _thread += 1;
      _turns = const [];
      _conversation = conversation;
      _opening = opening;
      refusals = const [];
    });
  }

  /// Goes on with a conversation had before. What is being written stays.
  Future<void> _goOn(int id) async {
    _clear(id, LoadState.loading);
    final mine = _thread;

    try {
      final earlier = await widget.auth.assistant.conversation(id);
      if (!mounted || mine != _thread) return;
      setState(() {
        _turns = earlier.messages;
        _opening = null;
      });
      _pickUp();
      bringIntoView(_asked);
    } on ApiException catch (cause) {
      if (!mounted || mine != _thread) return;
      setState(
        () => _opening = switch (cause) {
          _ when cause.status == 404 => LoadState.empty,
          _ when cause.isOffline => LoadState.offline,
          _ when cause.isForbidden => LoadState.forbidden,
          _ => LoadState.error,
        },
      );
    }
  }

  void _startAgain() {
    final open = widget.auth.openQuestions;
    (busy ? open.begunAnother : open.noLongerWaits)(_place);
    _question.clear();
    _clear();
  }

  /// Puts what was written, or one of the questions the server offers.
  Future<void> _ask({String? intent}) async {
    final typed = _question.text.trim();
    if (busy || _closed || (intent == null && typed.length < 2)) return;

    setState(() {
      // One that could not be opened is not gone on with.
      if (_opening != null) _conversation = null;
      _opening = null;
      if (intent == null) _question.clear();
    });
    final (assistant, conversation) = (widget.auth.assistant, _conversation);
    final about = askContext(_subject, widget.filters);
    await _follow(
      widget.auth.openQuestions.put(
        _place,
        said: intent == null ? typed : _offers.labelFor(intent),
        typed: intent == null,
        conversation: conversation,
        send: (apart, waitsFor) => assistant.ask(
          question: intent == null ? typed : null,
          intent: intent,
          context: about,
          conversation: conversation,
          apart: apart,
          waitsFor: waitsFor,
        ),
      ),
    );
  }

  /// Where what is asked here is kept while nobody is here.
  String get _place =>
      OpenQuestions.placeOf(askContext(_subject, widget.filters), widget.filters.companyIds);

  /// What was asked here before somebody left, if its answer was not seen.
  void _pickUp() {
    final one = widget.auth.openQuestions.leftAt(_place, _conversation);
    if (one == null) return;
    if (_conversation != null && one.arrivedIn == _conversation) {
      return widget.auth.openQuestions.seen(_place, one);
    }
    // The server has the question already, and the answer not yet.
    if (_turns.isNotEmpty && _turns.last.role == 'user') _turns = [..._turns]..removeLast();
    unawaited(_follow(one));
  }

  /// Shows a question that is being answered, and its answer when it comes.
  Future<void> _follow(OpenQuestion one) async {
    final (mine, place) = (_thread, _place);
    setState(() => _turns = [..._turns, one.pending]);
    bringIntoView(_asked);

    int? joined;
    final answered = await act(() async {
      final reply = await one.answer;
      if (!mounted || mine != _thread) return;
      if (reply.joined) {
        joined = reply.conversation.id;
        return;
      }
      _conversation = reply.conversation.id;
      // The server's own record of the question carries the subject it read and the words it wrote.
      _turns = [..._turns.where((turn) => !turn.pending), reply.question, reply.message];
    });
    if (!mounted) return;
    if (answered) unawaited(_earlier.currentState?.refresh());
    if (mine != _thread) return;
    widget.auth.openQuestions.seen(place, one);

    if (joined case final id?) return _goOn(id);
    if (answered) {
      bringIntoView(_asked);
    } else {
      setState(() => _turns = _turns.where((turn) => !turn.pending).toList());
      if (one.typed) _question.text = one.said;
    }
  }

  /// Reads an answer out, or stops. Nothing leaves the phone for it.
  Future<void> _readOut(ChatMessage answer) async {
    final stop = _reading == answer.id;
    final language = Strings.of(context).locale.languageCode;
    setState(_hush);
    if (stop) return;

    setState(() => _reading = answer.id);
    await _voice.say(spokenText(answer.blocks), language);
  }

  String _said(String key, [Json? values]) =>
      Strings.of(context)('legal.workspace.ask.$key', values);

  @override
  Widget build(BuildContext context) {
    final begins = _turns.isEmpty && _opening == null;

    return Sides([
      if (!begins)
        ..._talk(context)
      else if (!_isKnown)
        ...gripped(context, above: _comingLead, below: _comingBox)
      else if (_closed) ...[
        ...gripped(context, above: _shut, below: _without),
        _about(context),
      ] else ...[
        ...gripped(context, above: _offered, below: _writes),
        _about(context),
      ],
      Aside(
        AsyncSection<Json>(
          key: _earlier,
          load: () => WorkspaceRepository(
            widget.auth.api,
            idOf(widget.entity['id']),
          ).history(kinds: const ['consultation'], perPage: 8),
          builder: _before,
        ),
      ),
      if (!(begins && _isKnown && _closed))
        Aside(RowPanel(children: [..._ways(context), _full(context)]))
      else
        Aside(RowPanel(children: [_full(context)])),
    ]);
  }

  // ─── Before the first question ───

  List<({String intent, String words})> get _questions => [
    for (final intent in _offers.intentsFor(AskSubject.legalEntity))
      (intent: intent, words: _offers.labelFor(intent)),
  ];

  Widget _name(BuildContext context, TextStyle? style) => Semantics(
    header: true,
    child: ProseText(
      _said('title', {'name': named(legalEntityName(Strings.of(context), widget.entity))}),
      style: style,
    ),
  );

  /// What can be asked at once, each running down into the box.
  Widget _offered(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    padding: _questions.isEmpty ? Tile.room : Tile.room.copyWith(bottom: 0),
    child: Builder(
      builder: (context) => _questions.isEmpty
          ? AboveGrip(grip, child: _name(context, context.type.headlineSmall))
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                _name(context, context.type.labelLarge),
                StreamedQuestions(
                  _questions,
                  grip: grip,
                  onAsk: busy ? null : (intent) => _ask(intent: intent),
                ),
              ],
            ),
    ),
  );

  /// The box one writes in, with its act under the thumb.
  Widget _writes(Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: ExcludeSemantics(
              child: Text(Strings.of(context)('assistant.ask'), style: context.type.labelLarge),
            ),
          ),
          if (refusals.isNotEmpty) RefusalNote(refusals),
          _field(context),
          ValueListenableBuilder(
            valueListenable: _question,
            builder: (context, written, _) => Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                Act(
                  Strings.of(context)('assistant.send'),
                  kind: ActKind.main,
                  // Without a word in it the box is what is wanted first.
                  onPressed: written.text.trim().length < 2 ? _box.requestFocus : _ask,
                ),
                if (_turns.isNotEmpty || _opening != null)
                  Act(_said('start'), onPressed: _startAgain),
              ],
            ),
          ),
        ],
      ),
    ),
  );

  Widget _field(BuildContext context) => ValueListenableBuilder(
    valueListenable: _question,
    builder: (context, written, _) {
      final typed = written.text.trim();
      final large = context.type.titleLarge;

      return Semantics(
        label: Strings.of(context)('assistant.ask'),
        child: TextField(
          controller: _question,
          focusNode: _box,
          minLines: 2,
          maxLines: 6,
          style: large,
          cursorColor: context.shades.text,
          textInputAction: TextInputAction.send,
          textDirection: typed.isEmpty ? null : directionOf(typed),
          onSubmitted: (_) => _ask(),
          decoration: InputDecoration(
            hintText: _said('placeholder'),
            hintMaxLines: 6,
            hintStyle: large?.copyWith(color: context.shades.text2),
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            filled: false,
            contentPadding: EdgeInsets.zero,
          ),
        ),
      );
    },
  );

  Widget _about(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
    child: ProseText(_said('body'), style: context.type.bodySmall),
  );

  // ─── While nothing can be asked ───

  Widget _why(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      Semantics(
        header: true,
        child: Text(Strings.of(context)('assistant.notReady'), style: context.type.headlineSmall),
      ),
      for (final blocker in _standing!.blockers) ProseText(blocker, style: context.type.bodyMedium),
    ],
  );

  /// Why, and under it what will run into the box once it is there.
  Widget _shut(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    padding: _questions.isEmpty ? Tile.room : Tile.room.copyWith(bottom: 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _why(context),
          const SizedBox(height: Space.five),
          _name(context, context.type.labelLarge),
          if (_questions.isEmpty)
            AboveGrip(grip)
          else
            StreamedQuestions(_questions, grip: grip, onAsk: null),
        ],
      ),
    ),
  );

  /// What can be read about the company all the same.
  Widget _without(Cuts? grip) => Tile(
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Text(
                Strings.of(context)('legal.workspace.without'),
                style: context.type.labelLarge,
              ),
            ),
          ),
          ..._ways(context),
        ],
      ),
    ),
  );

  // ─── While it is not known which ───

  Widget _comingLead(Cuts? grip) => ExcludeSemantics(
    child: Tile(
      rank: Rank.lead,
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.five,
        children: [
          const Shape(width: 180),
          for (final width in const [200.0, 160.0, 140.0, 220.0, 150.0])
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 64),
              child: Shape(height: 24, width: width),
            ),
          AboveGrip(grip),
        ],
      ),
    ),
  );

  Widget _comingBox(Cuts? grip) => Tile(
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: const Shape(width: 96)),
        const Shape(height: 22),
        const Shape(height: 22, width: 180),
        const Shape(height: 44, width: 88, radius: Corner.inner),
      ],
    ),
  );

  // ─── Once something was asked ───

  /// The turns, or what stands in their place, and after them the box again.
  List<Widget> _talk(BuildContext context) {
    final last = _turns.lastIndexWhere((turn) => turn.isUser);

    return [
      if (_closed)
        Tile(
          rank: Rank.lead,
          child: Builder(builder: _why),
        ),
      Padding(
        padding: const EdgeInsets.fromLTRB(Space.three, Space.two, Space.three, Space.two),
        child: _name(context, context.type.titleSmall),
      ),
      if (_opening case final state?)
        Tile(child: _instead(context, state))
      else
        for (final (index, turn) in _turns.indexed)
          KeyedSubtree(
            key: index == last ? _asked : ValueKey((turn.id, index)),
            child: AnswerTurn(
              message: turn,
              auth: widget.auth,
              filters: widget.filters,
              onRead: !turn.isUser && _speaks && spokenText(turn.blocks).isNotEmpty
                  ? () => _readOut(turn)
                  : null,
              reading: _reading == turn.id,
            ),
          ),
      if (busy) Tile(child: UnderWay(Strings.of(context)('ask.thinking'))),
      if (busy || _closed)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(_said('start'), onPressed: _startAgain),
        )
      else ...[
        if (_opening != LoadState.loading)
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              for (final one in _questions)
                Act(one.words, onPressed: () => _ask(intent: one.intent)),
            ],
          ),
        _writes(null),
      ],
    ];
  }

  Widget _instead(BuildContext context, LoadState state) => state == LoadState.loading
      ? const PanelSkeleton(rows: 4, panel: false, scrollable: false)
      : StateBlock(
          state: state,
          title: state == LoadState.empty ? _said('notHere') : null,
          body: state == LoadState.empty ? _said('notHereBody') : null,
          onRetry: switch (_conversation) {
            final id? when state != LoadState.empty && state.canBeAskedAgain => () => _goOn(id),
            _ => null,
          },
        );

  // ─── Beside it ───

  /// What was asked before, but for what is open.
  Widget _before(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final all = rowsOf(answer['data']);
    if (all.isEmpty) {
      return Padding(
        padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
        child: ProseText(strings('legal.workspace.earlier.none'), style: context.type.bodySmall),
      );
    }
    final rows = [
      for (final one in all)
        if (_conversation == null || _named(one['href']) != _conversation) one,
    ];
    if (rows.isEmpty) return const SizedBox.shrink();

    return RowPanel(
      title: strings('legal.workspace.earlier.title'),
      children: [
        for (final one in rows)
          EntryRow(
            name: saidOf(strings, one['title']) ?? saidOf(strings, one['what']) ?? '',
            about: together(strings, [
              isolated(formats.date(one['on'] as String?)),
              if (saidOf(strings, one['withheld'] == true ? one['note'] : one['state'])
                  case final stands?)
                amidLine(stands),
            ]),
            goesOn: true,
            onTap: _opens(context, one['href'] as String?),
          ),
      ],
    );
  }

  int? _named(Object? href) =>
      int.tryParse(Uri.tryParse('${href ?? ''}')?.queryParameters['conversation'] ?? '');

  VoidCallback? _opens(BuildContext context, String? href) => switch (_named(href)) {
    final conversation? => () => _goOn(conversation),
    _ => legalLink(context, href, auth: widget.auth, filters: widget.filters),
  };

  Widget _full(BuildContext context) => EntryRow(
    name: _said('full'),
    lead: const SignMark(Signs.talk),
    goesOn: true,
    onTap: () =>
        openPage<void>(context, AssistantScreen(auth: widget.auth, filters: widget.filters)),
  );

  List<Widget> _ways(BuildContext context) {
    final strings = Strings.of(context);
    final (auth, filters) = (widget.auth, widget.filters);

    return [
      EntryRow(
        name: strings('legal.workspace.tabs.reviews'),
        lead: const SignMark(Signs.people),
        goesOn: true,
        onTap: () => openAndReturn(context, ExecutiveReviewsScreen(auth: auth, filters: filters)),
      ),
      EntryRow(
        name: strings('legal.workspace.tabs.history'),
        lead: const SignMark(Signs.history),
        goesOn: true,
        onTap: () => openAndReturn(context, LegalHistoryScreen(auth: auth, filters: filters)),
      ),
    ];
  }
}
