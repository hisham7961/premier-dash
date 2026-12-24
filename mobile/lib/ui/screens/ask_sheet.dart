/// The assistant, over the screen — the handset's half of §33 and §42.
///
/// On the web the contextual assistant is a column beside the page. On a phone there is no
/// beside: a 420-pixel panel on a 390-pixel screen is the screen. So it is a sheet, which is
/// where this app already puts a question about what is behind it — the filter sheet works the
/// same way, and for the same reason. §43 asks that the AI entry point not obstruct the
/// financial content, and a sheet the reader drags away is the version of that which does not
/// cost a navigation.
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

import '../../data/open_questions.dart';
import '../../l10n/strings.dart';
import '../../core/api_client.dart';
import '../../models/ask_about.dart';
import '../../models/assistant.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'assistant_screen.dart';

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
        icon: const Icon(Icons.auto_awesome_outlined),
        tooltip: strings('ask.open'),
        onPressed: open,
      );
    }

    return OutlinedButton.icon(
      icon: const UprightIcon(Icons.auto_awesome_outlined, size: 18),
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
}) => showModalBottomSheet<void>(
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

        return _toEnd();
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
      _toEnd();
    } on ApiException catch (error) {
      if (!mounted) return;

      widget.auth.openQuestions.seen(place, one);
      final strings = Strings.of(context);
      setState(() {
        _messages.removeWhere((message) => message.pending);
        if (one.typed) _composer.text = one.said;
      });
      // The server's own sentence about why. A subject this reader may not open is refused
      // with one message for every reason it could be refused for, which is deliberate: a
      // wording that distinguished them would say which record ids exist.
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            error.fieldError('context') ??
                error.fieldError('intent') ??
                (error.message.isEmpty ? strings('assistant.failed') : error.message),
          ),
        ),
      );
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  void _toEnd() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.animateTo(
          _scroll.position.maxScrollExtent,
          duration: const Duration(milliseconds: 220),
          curve: Curves.easeOut,
        );
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final intents = widget.capability.intentsFor(widget.subject.kind);

    return Padding(
      // The keyboard. Without this the composer is behind it the moment it is tapped.
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SizedBox(
        // Most of the screen, but not all of it: the heading of the record behind stays
        // visible, so the reader can see what the answer is about while reading it.
        height: MediaQuery.sizeOf(context).height * 0.82,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings('ask.title'),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    widget.subject.label,
                    style: theme.textTheme.titleMedium,
                    textDirection: directionOf(widget.subject.label),
                  ),
                ],
              ),
            ),

            // The actions this subject offers, as the server listed them. Text chips in a
            // row: each is a sentence the server will write, so the label is the whole
            // affordance and an icon beside it would be decoration.
            if (intents.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final intent in intents)
                      ActionChip(
                        label: Text(widget.capability.labelFor(intent)),
                        onPressed: _sending ? null : () => _ask(intent: intent),
                      ),
                  ],
                ),
              ),

            const Divider(height: 1),

            Expanded(
              child: _messages.isEmpty && !_sending
                  ? StateBlock(
                      state: LoadState.empty,
                      title: strings('ask.emptyTitle'),
                      body: strings('ask.emptyBody'),
                    )
                  : ListView(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
                      children: [
                        for (final message in _messages)
                          AnswerTurn(message: message, auth: widget.auth, filters: widget.filters),
                        if (_sending)
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Text(
                              strings('ask.thinking'),
                              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                            ),
                          ),
                      ],
                    ),
            ),

            const Divider(height: 1),

            Padding(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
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
                        border: const OutlineInputBorder(),
                        hintText: strings('ask.placeholder'),
                      ),
                      onSubmitted: (_) => _ask(),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    onPressed: _sending ? null : () => _ask(),
                    tooltip: strings('assistant.send'),
                    icon: const UprightIcon(Icons.send_rounded, size: 18),
                  ),
                ],
              ),
            ),

            // The way out to the full conversation. A sheet is the right place for one
            // question; a thread, its files and its history belong on the screen that keeps
            // them.
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
              child: TextButton.icon(
                icon: const UprightIcon(Icons.forum_outlined, size: 16),
                label: Text(strings('ask.openFull')),
                onPressed: () {
                  Navigator.of(context).pop();
                  Navigator.of(context).push(
                    MaterialPageRoute<void>(
                      builder: (_) => AssistantScreen(auth: widget.auth, filters: widget.filters),
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
