/// The assistant, over the screen — the handset's half of §33 and §42.
///
/// On the web the contextual assistant is a column beside the page. On a phone there is no
/// beside: a 420-pixel panel on a 390-pixel screen is the screen. So it is a sheet, which is
/// where this app already puts a question about what is behind it — the filter sheet works the
/// same way, and for the same reason. §43 asks that the AI entry point not obstruct the
/// financial content, and a sheet the reader drags away is the version of that which does not
/// cost a navigation. It is as high as its questions until one is asked, so the figure stays in sight.
///
/// It is thinner than [ConversationScreen] on purpose. No conversation list, no file tray, no
/// recording: a reader who wants those is one tap from the full screen, and a sheet that
/// reproduced them would be a second assistant to hold in step with the first. What it has is
/// the part that only works here — the subject, and the actions that subject offers.
///
/// Answers are drawn by [AnswerTurn], the same widget the full screen uses. There is one
/// renderer for the block vocabulary and it is not this file.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/open_questions.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart';
import '../../models/assistant.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import 'assistant_screen.dart';
import 'legal/act_sheet.dart' show RefusalNote, UnderWay;

/*
 * The capability report, fetched once and shared.
 *
 * A detail screen may hold more than one of these buttons, and the report does not change
 * while a reader is signed in. Nothing here is a permission check: the server re-authorises
 * every question whatever this says.
 *
 * It is kept against the id of the reader it was fetched for, so it cannot outlive them. Two
 * people signing in on one handset without a restart would otherwise share a copy, and the
 * second would briefly be shown the buttons the first was entitled to — every one of which
 * the server refuses, but the row of them says which modules the first reader could open.
 *
 * And against the language it was fetched in: the action labels and the word for each kind
 * are composed by the server in the reader's own language, so a copy taken in one language
 * is wrong prose in the other. Switching language mid-session kept Arabic buttons on an
 * English screen until the app was restarted.
 */
AskCapability? _cached;
String? _cachedFor;
Future<AskCapability>? _inflight;

String _key(AuthController auth) => '${auth.user?.id}:${auth.apiLocale}';

Future<AskCapability> askCapability(AuthController auth) {
  final reader = _key(auth);
  final ready = _cached;

  if (ready != null && _cachedFor == reader) return Future.value(ready);
  if (_cachedFor != reader) forgetAskCapability();

  _cachedFor = reader;

  return _inflight ??= auth.assistant
      .askCapability()
      .then((value) {
        // Only if this is still the reader it was fetched for. A sign-out mid-flight would
        // otherwise land one reader's report under the next reader's id.
        if (_cachedFor == reader) _cached = value;

        return value;
      })
      .catchError((Object _) {
        /*
         * A failure draws no buttons and says nothing. The reader opened this screen to read
         * a record; an error about an assistant they had not asked for would be noise over
         * the figures they did.
         */
        if (_cachedFor == reader) _cached = AskCapability.none;

        return AskCapability.none;
      })
      .whenComplete(() {
        _inflight = null;
      });
}

/// Forget it, so the next reader asks again.
void forgetAskCapability() {
  _cached = null;
  _cachedFor = null;
  _inflight = null;
}

/// "Ask about this" — the entry to the assistant from inside a module.
///
/// Absent, not disabled, where the server did not offer this kind: a control that is always
/// there and always refuses teaches the reader to stop reading the row it sits in.
class AskAboutButton extends StatefulWidget {
  const AskAboutButton({
    super.key,
    required this.auth,
    required this.filters,
    required this.subject,
    this.compact = false,
  });

  final AuthController auth;
  final FiltersController filters;
  final AskSubject subject;

  /// An icon alone, for an app bar. The labelled form is for a screen's own action row.
  final bool compact;

  @override
  State<AskAboutButton> createState() => _AskAboutButtonState();
}

class _AskAboutButtonState extends State<AskAboutButton> {
  AskCapability _capability = AskCapability.none;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (!(widget.auth.user?.opens('assistant') ?? false)) return;

    final capability = await askCapability(widget.auth);

    if (mounted) setState(() => _capability = capability);
  }

  @override
  void didUpdateWidget(AskAboutButton old) {
    super.didUpdateWidget(old);
    _load();
  }

  @override
  Widget build(BuildContext context) {
    if (!_capability.offers(widget.subject.kind)) return const SizedBox.shrink();

    final strings = Strings.of(context);

    void open() => showAskSheet(
      context,
      auth: widget.auth,
      filters: widget.filters,
      subject: widget.subject,
      capability: _capability,
    );

    if (widget.compact) {
      return IconButton(
        key: const Key('ask.open'),
        icon: const Icon(Signs.sparkle),
        tooltip: strings('ask.open'),
        onPressed: open,
      );
    }

    return OutlinedButton.icon(
      key: const Key('ask.open'),
      icon: const UprightIcon(Signs.sparkle, size: 18),
      label: Text(strings('ask.open')),
      onPressed: open,
    );
  }
}

/// Open the assistant over this screen, about one record.
Future<void> showAskSheet(
  BuildContext context, {
  required AuthController auth,
  required FiltersController filters,
  required AskSubject subject,
  required AskCapability capability,
}) => openBareSheet<void>(
  context: context,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (_) => _AskSheet(auth: auth, filters: filters, subject: subject, capability: capability),
);

class _AskSheet extends StatefulWidget {
  const _AskSheet({
    required this.auth,
    required this.filters,
    required this.subject,
    required this.capability,
  });

  final AuthController auth;
  final FiltersController filters;
  final AskSubject subject;
  final AskCapability capability;

  @override
  State<_AskSheet> createState() => _AskSheetState();
}

class _AskSheetState extends State<_AskSheet> {
  final _messages = <ChatMessage>[];
  final _composer = TextEditingController();
  final _scroll = ScrollController();

  Conversation? _conversation;
  bool _sending = false;

  /// Why the last question was not taken. It is said over the box, for a word at the foot of the page behind would lie
  /// under this sheet.
  String? _refused;

  /// The question asked last, where its answer is read from.
  final _asked = GlobalKey();
  final _answered = GlobalKey();

  @override
  void dispose() {
    _composer.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _ask({String? intent}) async {
    if (_sending) return;

    final typed = _composer.text.trim();

    if (intent == null && typed.length < 2) return;

    if (intent == null) _composer.clear();
    final (assistant, conversation) = (widget.auth.assistant, _conversation?.id);
    final about = askContext(widget.subject, widget.filters);
    await _follow(
      widget.auth.openQuestions.put(
        _place,
        said: intent == null ? typed : widget.capability.labelFor(intent),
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

  /// Where what is asked here is kept while the sheet is closed.
  String get _place =>
      OpenQuestions.placeOf(askContext(widget.subject, widget.filters), widget.filters.companyIds);

  @override
  void initState() {
    super.initState();
    // What was asked here before the sheet was closed, if its answer was not seen.
    final one = widget.auth.openQuestions.leftAt(_place, null);
    if (one != null) _follow(one);
  }

  /// Shows a question that is being answered, and its answer when it comes.
  Future<void> _follow(OpenQuestion one) async {
    final place = _place;
    setState(() {
      _sending = true;
      _refused = null;
      _messages.add(one.pending);
    });
    _toEnd();

    try {
      final reply = await one.answer;
      if (reply.joined) {
        // It went into a conversation begun before, and what was said in it is not on the sheet.
        final whole = await widget.auth.assistant.conversation(reply.conversation.id);
        if (!mounted) return;
        widget.auth.openQuestions.seen(place, one);
        setState(() {
          _conversation = reply.conversation;
          _messages
            ..clear()
            ..addAll(whole.messages);
        });

        return _toAnswer();
      }

      if (!mounted) return;
      widget.auth.openQuestions.seen(place, one);

      setState(() {
        _conversation = reply.conversation;
        _messages
          ..removeWhere((message) => message.pending)
          // The server's own record of both halves. The question carries the subject it
          // resolved and the wording it composed, neither of which exists on this handset.
          ..add(reply.question)
          ..add(reply.message);
      });
      _toAnswer();
    } on ApiException catch (error) {
      if (!mounted) return;

      widget.auth.openQuestions.seen(place, one);
      final strings = Strings.of(context);
      setState(() {
        _messages.removeWhere((message) => message.pending);
        if (one.typed) _composer.text = one.said;
        // The server's own sentence about why. A subject this reader may not open is refused
        // with one message for every reason it could be refused for, which is deliberate: a
        // wording that distinguished them would say which record ids exist.
        _refused =
            error.fieldError('context') ??
            error.fieldError('intent') ??
            (error.message.isEmpty ? strings('assistant.failed') : error.message);
      });
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  void _toEnd() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && _scroll.hasClients) {
        _scroll.glideTo(context, _scroll.position.maxScrollExtent, within: Time.base);
      }
    });
  }

  /// To the head of what was asked last, so that its answer is read from where it begins. A question the server wrote
  /// may be long, and in large letters it fills the sheet: then to the answer itself.
  void _toAnswer() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final asked = _asked.currentContext;
      if (!mounted || asked == null || !_scroll.hasClients) return;
      final isLong = (asked.size?.height ?? 0) > _scroll.position.viewportDimension * 0.45;
      Scrollable.ensureVisible(
        (isLong ? _answered.currentContext : null) ?? asked,
        duration: glide(context, Time.base),
        curve: spring,
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final intents = widget.capability.intentsFor(widget.subject.kind);
    final begun = _messages.isNotEmpty || _sending;
    final last = _messages.lastIndexWhere((message) => message.isUser);

    final head = Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(18, 0, 10, Space.two),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  strings('ask.title'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                Semantics(
                  header: true,
                  child: Text(
                    widget.subject.label,
                    style: context.type.titleLarge,
                    textDirection: directionOf(widget.subject.label),
                  ),
                ),
              ],
            ),
          ),
          // The way out to the full conversation. A sheet is the right place for one question; a thread, its files
          // and its history belong on the screen that keeps them.
          RoundAct(
            Signs.talk,
            key: const Key('ask.full'),
            says: strings('ask.openFull'),
            ground: context.shades.up,
            onPressed: () {
              Navigator.of(context).pop();
              openPage<void>(context, AssistantScreen(auth: widget.auth, filters: widget.filters));
            },
          ),
        ],
      ),
    );

    // Before anything is asked the questions this subject offers are the sheet: whole rows directly over the box, where
    // the thumb is, and under them what an answer covers. Each is a sentence the server will write.
    final offered = SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final intent in intents)
            EntryRow(
              name: widget.capability.labelFor(intent),
              goesOn: true,
              onTap: () => _ask(intent: intent),
            ),
          const SizedBox(height: Space.two),
          Text(strings('ask.emptyTitle'), style: context.type.labelLarge),
          ProseText(
            strings('ask.emptyBody'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ],
      ),
    );

    final said = SingleChildScrollView(
      controller: _scroll,
      padding: const EdgeInsets.fromLTRB(16, Space.two, 16, Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (at, message) in _messages.indexed)
            AnswerTurn(
              key: at == last
                  ? _asked
                  : at == last + 1
                  ? _answered
                  : null,
              message: message,
              auth: widget.auth,
              filters: widget.filters,
            ),
          if (_sending)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.two),
              child: UnderWay(strings('ask.thinking')),
            ),
        ],
      ),
    );

    // The same questions once more, in one line over the box: what else may be asked of the same thing.
    final further = MoreAside(
      child: SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(16, Space.one, 16, 0),
        child: Row(
          spacing: Space.two,
          children: [
            for (final intent in intents)
              Act(
                widget.capability.labelFor(intent),
                onPressed: _sending ? null : () => _ask(intent: intent),
              ),
          ],
        ),
      ),
    );

    // As high as what it holds until something is asked: the figure behind stays in sight. An answer gets most of the
    // screen, but not all of it, so that the head of the record is still read over it.
    return AboveKeys(
      child: ConstrainedBox(
        constraints: BoxConstraints(
          minHeight: begun ? MediaQuery.sizeOf(context).height * 0.8 : 0,
          maxHeight: MediaQuery.sizeOf(context).height * 0.8,
        ),
        child: Column(
          mainAxisSize: begun ? MainAxisSize.max : MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            head,
            if (begun) Expanded(child: said) else Flexible(child: offered),
            if (begun && intents.isNotEmpty) further,
            if (_refused case final why?)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, Space.two, 16, 0),
                child: RefusalNote([why]),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, Space.three),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                spacing: Space.two,
                children: [
                  Expanded(
                    child: TextField(
                      controller: _composer,
                      enabled: !_sending,
                      minLines: 1,
                      maxLines: 3,
                      textInputAction: TextInputAction.send,
                      decoration: InputDecoration(
                        isDense: true,
                        hintText: strings('ask.placeholder'),
                      ),
                      onSubmitted: (_) => _ask(),
                    ),
                  ),
                  RoundAct(
                    Signs.send,
                    says: strings('assistant.send'),
                    size: 52,
                    ground: _sending ? context.shades.up : context.hues.lime.hue,
                    ink: _sending ? context.shades.text2 : context.hues.lime.on,
                    onPressed: _sending ? null : () => _ask(),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
