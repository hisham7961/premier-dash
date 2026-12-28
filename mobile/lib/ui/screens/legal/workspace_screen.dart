/// Asking about one legal entity: the questions and their answers, each with what it stands on, and
/// what the reader asked about it before. The reviews of the executives and the entity's history are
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
import '../../../models/compliance.dart' show Signal;
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../assistant_screen.dart' show AnswerTurn, AssistantScreen;
import 'act_sheet.dart';
import 'executive_reviews_screen.dart';
import 'legal_history_screen.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show NothingYet, RecordRow, WaysOn;
import 'paper_pieces.dart';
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
      regions: (context, subject) => [
        _Workspace(
          auth: auth,
          filters: filters,
          entity: subject.entity,
          conversation: _linkedFor(subject.entityId),
          speaker: widget.speaker,
        ),
        WaysOn([
          (
            title: strings('legal.workspace.tabs.reviews'),
            figure: null,
            signal: Signal.none,
            page: () => ExecutiveReviewsScreen(auth: auth, filters: filters),
          ),
          (
            title: strings('legal.workspace.tabs.history'),
            figure: null,
            signal: Signal.none,
            page: () => LegalHistoryScreen(auth: auth, filters: filters),
          ),
        ]),
      ],
    );
  }
}

/// The conversation, over what was asked before. One of those opens in its place.
class _Workspace extends StatefulWidget {
  const _Workspace({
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
  State<_Workspace> createState() => _WorkspaceState();
}

class _WorkspaceState extends State<_Workspace> {
  final _talk = GlobalKey<_TalkState>();
  final _earlier = GlobalKey<AsyncSectionState<Json>>();

  void _open(int conversation) {
    _talk.currentState?._goOn(conversation);
    bringIntoView(_talk);
  }

  @override
  Widget build(BuildContext context) {
    final api = WorkspaceRepository(widget.auth.api, idOf(widget.entity['id']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Talk(
          key: _talk,
          auth: widget.auth,
          filters: widget.filters,
          entity: widget.entity,
          conversation: widget.conversation,
          speaker: widget.speaker,
          answered: () => _earlier.currentState?.refresh(),
        ),
        AsyncSection<Json>(
          key: _earlier,
          load: () => api.history(kinds: const ['consultation'], perPage: 8),
          builder: _before,
        ),
      ],
    );
  }

  Widget _before(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final rows = rowsOf(answer['data']);

    return Panel(
      title: strings('legal.workspace.earlier.title'),
      rows: [
        if (rows.isEmpty) NothingYet(strings('legal.workspace.earlier.none')),
        for (final one in rows)
          RecordRow(
            title: saidOf(strings, one['title']) ?? saidOf(strings, one['what']) ?? '',
            quiet: one['withheld'] == true,
            lines: [
              isolated(formats.date(one['on'] as String?)),
              saidOf(strings, one['withheld'] == true ? one['note'] : one['state']),
            ],
            onTap: _opens(context, one['href'] as String?),
          ),
      ],
    );
  }

  VoidCallback? _opens(BuildContext context, String? href) {
    final conversation = int.tryParse(
      Uri.tryParse(href ?? '')?.queryParameters['conversation'] ?? '',
    );

    return conversation == null
        ? legalLink(context, href, auth: widget.auth, filters: widget.filters)
        : () => _open(conversation);
  }
}

/// What was asked and answered, the questions the server offers about an entity, and the one being
/// written.
class _Talk extends StatefulWidget {
  const _Talk({
    super.key,
    required this.auth,
    required this.filters,
    required this.entity,
    required this.answered,
    this.conversation,
    this.speaker,
  });

  final AuthController auth;
  final FiltersController filters;
  final Json entity;

  /// Told once something was answered.
  final VoidCallback answered;
  final int? conversation;
  final Speaker? speaker;

  @override
  State<_Talk> createState() => _TalkState();
}

class _TalkState extends State<_Talk> with Acts {
  final _question = TextEditingController();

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
    super.dispose();
  }

  /// What can be asked here, and whether this phone can read an answer out. What could not be found
  /// out is not offered, and a question can be written all the same.
  Future<void> _learn() async {
    final assistant = widget.auth.assistant;
    unawaited(
      assistant.status().then((standing) {
        if (mounted) setState(() => _standing = standing);
      }, onError: (Object _) {}),
    );

    try {
      final known = await assistant.capabilities();
      if (!mounted) return;
      setState(() => _offers = known.ask);
      if (!known.voice.output) return;

      final speaks = await _voice.speaks(Strings.of(context).locale.languageCode);
      if (mounted) setState(() => _speaks = speaks);
    } on ApiException {
      return;
    }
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
    if (answered) widget.answered();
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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final offered = _offers.intentsFor(AskSubject.legalEntity);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_closed)
          NoteBox(
            tone: Urgency.warning,
            title: strings('assistant.notReady'),
            lines: _standing!.blockers,
          ),
        Card(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ..._shown(context),
                if (busy)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 14),
                    child: Semantics(
                      liveRegion: true,
                      child: Text(
                        strings('ask.thinking'),
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ),
                  ),
                if (offered.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 14),
                    child: Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        for (final intent in offered)
                          ActionChip(
                            label: Text(_offers.labelFor(intent)),
                            onPressed: busy || _closed ? null : () => _ask(intent: intent),
                          ),
                      ],
                    ),
                  ),
                const Divider(),
                const SizedBox(height: 14),
                if (refusals.isNotEmpty) ...[RefusalNote(refusals), const SizedBox(height: 12)],
                _composer(context),
                const SizedBox(height: 4),
                if (_turns.isNotEmpty || _opening != null)
                  LinkText(strings('legal.workspace.ask.start'), onTap: _startAgain),
                LinkText(
                  strings('legal.workspace.ask.full'),
                  onTap: () => openPage<void>(
                    context,
                    AssistantScreen(auth: widget.auth, filters: widget.filters),
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  /// The turns, or what stands in their place while there are none.
  List<Widget> _shown(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    String said(String key, [Json? values]) => strings('legal.workspace.ask.$key', values);

    if (_opening case final state?) {
      return [
        if (state == LoadState.loading)
          const PanelSkeleton(rows: 4, panel: false, scrollable: false)
        else
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 20),
            child: StateBlock(
              state: state,
              title: state == LoadState.empty ? said('notHere') : null,
              body: state == LoadState.empty ? said('notHereBody') : null,
              onRetry: switch (_conversation) {
                final id? when state != LoadState.empty && state.canBeAskedAgain => () => _goOn(id),
                _ => null,
              },
            ),
          ),
        const SizedBox(height: 14),
      ];
    }

    if (_turns.isEmpty) {
      final name = legalEntityName(strings, widget.entity);

      return [
        Semantics(
          header: true,
          child: ProseText(said('title', {'name': named(name)}), style: text.titleLarge),
        ),
        const SizedBox(height: 4),
        ProseText(said('body'), style: text.bodyMedium),
        const SizedBox(height: 16),
      ];
    }

    final last = _turns.lastIndexWhere((turn) => turn.isUser);

    return [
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
    ];
  }

  Widget _composer(BuildContext context) {
    final strings = Strings.of(context);

    return ValueListenableBuilder(
      valueListenable: _question,
      builder: (context, written, _) {
        final typed = written.text.trim();

        return Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Expanded(
              child: TextField(
                controller: _question,
                enabled: !busy && !_closed,
                minLines: 1,
                maxLines: 5,
                textInputAction: TextInputAction.send,
                textDirection: typed.isEmpty ? null : directionOf(typed),
                onSubmitted: (_) => _ask(),
                decoration: InputDecoration(
                  labelText: strings('assistant.ask'),
                  hintText: strings('legal.workspace.ask.placeholder'),
                  hintMaxLines: 6,
                ),
              ),
            ),
            const SizedBox(width: 8),
            FilledButton(
              // Beside a field the theme's full width would leave it none.
              style: FilledButton.styleFrom(
                minimumSize: const Size(64, 50),
                padding: const EdgeInsets.symmetric(horizontal: 14),
              ),
              onPressed: busy || _closed || typed.length < 2 ? null : _ask,
              child: busy ? const PressedMark(size: 16) : Text(strings('assistant.send')),
            ),
          ],
        );
      },
    );
  }
}
