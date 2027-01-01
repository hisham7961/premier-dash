/// The assistant — المساعد.
///
/// An answer is never a block of model text. It arrives as a short list of blocks from a
/// closed vocabulary and this screen draws each one by type: a paragraph, a list, the period
/// totals, the rows the engine actually measured, a note. Nothing the model wrote is ever
/// interpreted as markup, and every figure on screen was formatted by the server from a
/// measured value, so the phone and the dashboard cannot disagree about a number.
///
/// Sources are the application's own: a chip opens the record it names, and only for a kind
/// that has a screen. A model cannot put a link here.
///
/// Until the owner has configured and switched the assistant on, the composer is disabled
/// and says why — rather than taking a question nothing can answer.
library;

import 'dart:async';
import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../data/open_questions.dart';
import '../../core/api_client.dart';
import '../../core/voice.dart';
import '../../core/formats.dart';
import '../../data/file_source.dart';
import '../../l10n/strings.dart';
import '../../models/ask_about.dart' show AskCapability;
import '../../models/answer_figure.dart';
import '../../models/assistant.dart';
import '../../models/papers.dart' show Urgency, inLanguage, named;
import '../../state/app_state.dart';
import '../kit/kit.dart' hide Figure, Measure;
import '../widgets/choice_menu.dart';
import '../widgets/file_needs.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'assistant_files.dart';
import 'assistant_voice.dart';
import 'customers_screen.dart';
import 'legal/act_sheet.dart' show NoteBox, UnderWay;
import 'legal/answer_offer.dart';
import 'legal/legal_basis.dart';
import 'legal/legal_links.dart';
import 'legal/paper_pieces.dart' show LinkText;
import 'legal/question_streams.dart' show StreamedQuestions;
import 'record_detail_screens.dart';
import 'reports_screen.dart';
import 'suppliers_screen.dart';
import 'workforce/parts/behind_it.dart' show BehindIt;

/// Everything the screen needs to open: whether the assistant may be used, and what has been
/// asked before.
typedef _Opening = ({AssistantStatus status, List<Conversation> conversations});

class AssistantScreen extends StatefulWidget {
  const AssistantScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;

  /// Carried only so a cited record opens the screen it belongs to, which needs the same
  /// period the rest of the app is looking at. The assistant itself asks the server for a
  /// range; it never reads one from here.
  final FiltersController filters;

  @override
  State<AssistantScreen> createState() => _AssistantScreenState();
}

class _AssistantScreenState extends State<AssistantScreen> {
  final _view = GlobalKey<AsyncViewState<_Opening>>();

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: Text(strings('assistant.title'))),
      body: AsyncView<_Opening>(
        key: _view,
        load: () async {
          final status = await widget.auth.assistant.status();
          // A reader who cannot use the assistant yet still sees what was asked before.
          final conversations = await widget.auth.assistant.conversations();
          return (status: status, conversations: conversations);
        },
        builder: _front,
      ),
    );
  }

  /// The questions that can be put at once run down into the way to ask, on black; what was asked last grips into it, or
  /// why nothing can be asked yet. Then what was asked before that.
  Widget _front(BuildContext context, _Opening opening, LoadState state) {
    final strings = Strings.of(context);
    final isReady = opening.status.ready;
    final (last, earlier) = switch (opening.conversations) {
      [final first, ...final rest] when isReady => (first, rest),
      final all => (null, all),
    };
    final work = legalLink(
      context,
      '/strategy/workspace',
      auth: widget.auth,
      filters: widget.filters,
    );
    final below = !isReady
        ? ([Cuts? grip]) => _why(opening.status.blockers, grip)
        : last == null
        ? null
        : ([Cuts? grip]) => _last(last, grip);

    return PageBody(
      pieces: [
        if (below == null)
          _lead(isReady: isReady)
        else if (Gripping.isFor(context))
          Gripping(
            above: (grip) => _lead(isReady: isReady, grip: grip),
            below: below,
            // The way to ask comes before what was asked, in a wide window too.
            isBeside: false,
            share: 0.42,
            deep: 66,
          )
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              _lead(isReady: isReady),
              below(),
            ],
          ),
        if (earlier.isNotEmpty)
          RowPanel(
            title: last == null ? strings('assistant.conversations') : null,
            children: [
              for (final conversation in earlier)
                EntryRow(
                  name: _titleOf(strings, conversation),
                  about: strings.plural('assistant.turns', conversation.messageCount, {
                    'n': '${conversation.messageCount}',
                  }),
                  // Only what may no longer be named has a mark: that the others are conversations, all of them are.
                  lead: conversation.titleWithheld
                      ? SignMark(Signs.lock, hue: (hues) => hues.mute)
                      : null,
                  figure: _when(conversation),
                  goesOn: true,
                  onTap: () => _open(conversation.id),
                ),
            ],
          ),
        if (work case final open?)
          RowPanel(
            children: [
              EntryRow(name: strings('strategy.cso.fromAssistant'), goesOn: true, onTap: open),
            ],
          ),
        Tile(
          rank: Rank.quiet,
          child: ProseText(
            strings('assistant.openerBody'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
        ),
      ],
    );
  }

  Widget _lead({required bool isReady, Cuts? grip}) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            child: Text(
              Strings.of(context)('assistant.openerTitle'),
              style: context.type.headlineMedium,
            ),
          ),
          const SizedBox(height: Space.three),
          StreamedQuestions(
            examplesOf(Strings.of(context)),
            onAsk: isReady
                ? (matter) => _open(
                    null,
                    draft: examplesOf(Strings.of(context))
                        .firstWhere((one) => one.intent == matter)
                        .words,
                  )
                : null,
          ),
          FilledButton.icon(
            style: FilledButton.styleFrom(
              backgroundColor: context.hues.lime.hue,
              foregroundColor: context.hues.lime.on,
              minimumSize: const Size.fromHeight(56),
            ),
            onPressed: isReady ? () => _open(null) : null,
            icon: const Icon(Signs.talkAdd, size: 20),
            label: Text(Strings.of(context)('assistant.new')),
          ),
          if (grip?.bottomEnd case final notch?) SizedBox(height: notch.height),
        ],
      ),
    ),
  );

  Widget _why(List<String> blockers, Cuts? grip) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Text(
                Strings.of(context)('assistant.notReady'),
                style: context.type.titleSmall,
              ),
            ),
          ),
          ProseText(blockers.join(' '), style: context.type.bodyMedium),
        ],
      ),
    ),
  );

  /// The conversation of last, to go on with.
  Widget _last(Conversation last, Cuts? grip) => Semantics(
    button: true,
    child: GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => _open(last.id),
      child: Tile(
        block: (hues) => hues.aqua,
        grip: grip,
        padding: Tile.room.copyWith(top: grip == null ? null : 0),
        child: Builder(
          builder: (context) {
            final strings = Strings.of(context);
            final title = _titleOf(strings, last);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                BesideGrip(
                  grip,
                  child: Text(strings('assistant.conversations'), style: context.type.titleSmall),
                ),
                Row(
                  spacing: Space.three,
                  children: [
                    Expanded(
                      child: Text(
                        title,
                        textDirection: directionOf(title),
                        textAlign: Directionality.of(context) == TextDirection.rtl
                            ? TextAlign.right
                            : TextAlign.left,
                        style: context.type.titleLarge,
                      ),
                    ),
                    const Icon(Signs.onward, size: 24),
                  ],
                ),
                Row(
                  spacing: Space.three,
                  children: [
                    ?_when(last),
                    Flexible(
                      child: Text(
                        strings.plural('assistant.turns', last.messageCount, {
                          'n': '${last.messageCount}',
                        }),
                        style: context.type.bodySmall,
                      ),
                    ),
                  ],
                ),
              ],
            );
          },
        ),
      ),
    ),
  );

  /// Three states, not two. A withheld title is not an absent one: the conversation has a name and this reader may no
  /// longer be told it, and saying "Untitled" would be the application lying about why. The title is the reader's own
  /// first question, which may run the other way from the interface.
  String _titleOf(Strings strings, Conversation one) => one.titleWithheld
      ? strings('assistant.titleWithheld')
      : one.title.isEmpty
      ? strings('assistant.untitled')
      : one.title;

  /// The hour of one that was gone on with today, the day of any other.
  Widget? _when(Conversation one) => one.lastMessageAt == null
      ? null
      : Builder(
          builder: (context) {
            final formats = Formats(Strings.of(context).locale.languageCode);
            final iso = one.lastMessageAt!.toUtc().toIso8601String();
            final now = DateTime.now().toUtc().toIso8601String();

            return Text(
              formats.date(iso) == formats.date(now) ? formats.time(iso) : formats.dayInList(iso),
              style: context.type.bodySmall,
            );
          },
        );

  Future<void> _open(int? id, {String? draft}) async {
    await openPage<void>(
      context,
      ConversationScreen(
        auth: widget.auth,
        filters: widget.filters,
        conversation: id,
        draft: draft,
      ),
    );
    if (!mounted) return;
    _view.currentState?.refresh();
  }
}

/// The questions anybody can begin with, each with what it is about.
List<({String intent, String words})> examplesOf(Strings strings) => [
  for (final (at, matter) in const ['sold', 'goods', 'owed', 'runs'].indexed)
    (intent: matter, words: strings('assistant.example${at + 1}')),
];

/// What a conversation is about where a page of the app opened it, and what that page hears of it. It is
/// one of the reader's own conversations like any other.
class ConversationAbout {
  const ConversationAbout({
    required this.context,
    required this.title,
    required this.opener,
    required this.goneTitle,
    required this.goneBody,
    required this.keep,
    this.mayListen = true,
    this.inView = const {},
    this.body,
    this.placeholder,
    this.closed,
    this.foot,
  });

  /// `{kind, id, range}`, sent with every question. The server holds it against this reader.
  final Map<String, dynamic> context;
  final String title;

  /// What stands there before anything was asked.
  final String opener;

  /// What an answer covers, under that. The assistant's own words without it.
  final String? body;

  /// What stands in the empty box. The assistant's own words without it.
  final String? placeholder;

  /// Said where the conversation the page kept was deleted. The next question begins another.
  final String goneTitle;
  final String goneBody;

  /// Told the conversation an answer belongs to, once, or again where it could not be kept. Whether
  /// the page has kept it.
  final Future<bool> Function(int conversation) keep;

  /// Whether this reader may ask by voice there.
  final bool mayListen;

  /// Whose records are read, `{entities, companies}`, where that is not left to what the reader chose for the app.
  final Map<String, dynamic> inView;

  /// Why nothing can be asked now. What was asked before is read all the same.
  final String? closed;

  /// What stands under the box: what an answer rests on and what is heard of the reader, by whether a question can be
  /// spoken here and answers read out. The assistant's own caution without it.
  final String Function({required bool hears, required bool readsOut})? foot;
}

class ConversationScreen extends StatefulWidget {
  const ConversationScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.conversation,
    this.about,
    this.first,
    this.draft,
    this.microphone,
    this.speaker,
  });

  final AuthController auth;
  final FiltersController filters;
  final int? conversation;

  /// Null for a conversation about whatever the reader asks.
  final ConversationAbout? about;

  /// A question somebody chose on the page this was opened from. It is asked at once.
  final String? first;

  /// A question that stands in the box when the page opens, to be read and changed. It is not asked.
  final String? draft;

  /// The microphone and the voice, injectable so the screen can be tested without a device.
  /// Null means the real ones, built on first use — a recorder is not created until somebody
  /// presses the button, so a reader who never speaks never has one.
  final Microphone? microphone;
  final Speaker? speaker;

  @override
  State<ConversationScreen> createState() => _ConversationScreenState();
}

class _ConversationScreenState extends State<ConversationScreen> {
  late final _question = TextEditingController(text: widget.draft);
  final _box = FocusNode();
  final _scroll = ScrollController();

  List<ChatMessage> _messages = const [];
  int? _id;

  /// The conversation the page this was opened from has kept, and whether that one was deleted since.
  int? _kept;
  bool _isGone = false;
  AskCapability _offers = AskCapability.none;
  int _withheld = 0;
  bool _loading = false;
  bool _sending = false;

  /// Why the conversation could not be opened, and why the last question was not sent.
  ///
  /// Two fields, and both of them the exception rather than its string. A conversation that
  /// cannot be read replaces the thread; a question that was not sent sits beside the
  /// composer, because the thread above it is perfectly readable. Both used to be
  /// `_failed = '$cause'` and both were rendered as one constant sentence — "The question
  /// could not be sent" — so a reader whose conversation had been withheld after a company
  /// grant was withdrawn, and a reader in a lift, were told the same nothing, and a refusal
  /// was presented as a malfunction. One level up, the conversation list already gets this
  /// right for a withheld title; see the comment at the three-state title above.
  ApiException? _loadFailure;
  ApiException? _askFailure;

  /// The files on this conversation, and which of them the next question is about.
  List<Attachment> _files = const [];
  Timer? _askAgain;
  final Set<int> _carried = {};
  AttachmentLimits _limits = AttachmentLimits.none;
  bool _uploading = false;

  /*
   * Voice — الصوت.
   *
   * A spoken question goes to Premier's own gateway, never to the handset's own recogniser,
   * which ships audio to Google: the question names a customer and a figure, and that
   * recogniser is unroutable by construction. The transcript lands in the composer for the
   * reader to read — it is not asked, because a recogniser that hears one customer's name as
   * another would otherwise produce a confident answer about the wrong company.
   *
   * Reading an answer aloud is the other way round: `flutter_tts` reads text already on the
   * screen, so nothing leaves the handset and nothing needs approving.
   */
  VoiceLimits _voice = VoiceLimits.none;
  Microphone? _microphone;
  Speaker? _speaker;
  bool _listening = false;
  bool _transcribing = false;
  bool _canSpeakAloud = false;
  int _recordedSeconds = 0;
  double _level = 0;

  /// Set after any transcript, because the caution — read it before you ask — applies to every
  /// one of them, not only to the ones where the model also heard the wrong language.
  bool _transcribed = false;
  String? _heardAs;
  int? _reading;
  Timer? _clock;

  @override
  void initState() {
    super.initState();
    _id = _kept = widget.conversation;
    _id == null ? _pickUp() : _load();
    _loadLimits();
    if (widget.first case final question? when !_isClosed) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _question.text = question;
        _ask();
      });
    }
  }

  /// What the server will take. Asked once, on open: the answer decides which file types the
  /// picker offers and whether the paperclip appears at all, and a handset that assumed
  /// either would start disagreeing with the server after a deployment.
  Future<void> _loadLimits() async {
    try {
      final capabilities = await widget.auth.assistant.capabilities();
      if (!mounted) return;
      setState(() {
        _limits = capabilities.files;
        _voice = capabilities.voice;
        _offers = capabilities.ask;
      });

      // Whether this handset has a voice for the reader's language. Asked once, and only
      // where the server says reading aloud is on at all.
      if (_voice.output) {
        final speaks = await _voiceOut.speaks(Strings.of(context).locale.languageCode);
        if (mounted) setState(() => _canSpeakAloud = speaks);
      }
    } catch (_) {
      // No limits, no paperclip. A reader cannot usefully be told that the capabilities
      // endpoint is unreachable; they can be shown a screen that does not offer what it
      // cannot deliver.
    }
  }

  @override
  void dispose() {
    /*
     * Leave nothing running. A microphone still live on a screen nobody is looking at keeps
     * the platform's own recording indicator lit, which tells the reader they are being
     * listened to when they are not — and a voice still reading an answer they have navigated
     * away from is the same defect with sound.
     */
    _askAgain?.cancel();
    _clock?.cancel();
    _microphone?.cancel();
    _microphone?.dispose();
    _speaker?.hush();
    _question.dispose();
    _box.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Microphone get _voiceIn => _microphone ??= widget.microphone ?? DeviceMicrophone();

  Speaker get _voiceOut => _speaker ??= widget.speaker ?? DeviceSpeaker();

  /// Nothing can be asked now, and what was asked before is only read.
  bool get _isClosed => widget.about?.closed != null;

  /// Whether the microphone is offered at all.
  ///
  /// Two separate facts the screen must not conflate: the owner's gateway has a model approved
  /// to hear confidential audio, and nothing is already in flight. A button that is always
  /// there and always refuses is worse than no button.
  bool get _hears => !_isClosed && _voice.input && widget.about?.mayListen != false;

  bool get _canListen => _hears && !_sending && !_transcribing && !_uploading;

  /// Start recording, having asked for the microphone.
  Future<void> _listen() async {
    if (!_canListen || _listening) return;

    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    if (!await _voiceIn.allowed()) {
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.speakDenied'))));
      return;
    }

    try {
      await _voiceIn.start(
        onLevel: (level) {
          if (mounted) setState(() => _level = level);
        },
      );
    } catch (_) {
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.speakDenied'))));
      return;
    }

    if (!mounted) return;

    setState(() {
      _listening = true;
      _recordedSeconds = 0;
      _level = 0;
      _transcribed = false;
      _heardAs = null;
    });

    _clock = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() => _recordedSeconds += 1);
      // Stopped at the ceiling rather than refused after the upload: a reader who has spoken
      // for two minutes should get those two minutes, not an error.
      if (_recordedSeconds >= _voice.maxSeconds) _stopListening();
    });
  }

  /// Stop, upload, and put the words in the composer for the reader to check.
  Future<void> _stopListening() async {
    if (!_listening) return;

    _clock?.cancel();
    _clock = null;

    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    setState(() {
      _listening = false;
      _level = 0;
    });

    final recording = await _voiceIn.stop();

    if (recording == null) {
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.speakFailed'))));
      return;
    }
    if (!mounted) return;

    setState(() => _transcribing = true);

    try {
      final transcript = await widget.auth.assistant.transcribe(
        filePath: recording.path,
        filename: recordingName(recording.extension),
        language: strings.locale.languageCode,
        seconds: recording.seconds,
      );

      if (!mounted) return;

      if (transcript.empty) {
        messenger.showSnackBar(SnackBar(content: Text(strings('assistant.speakFailed'))));
        return;
      }

      final heard = transcript.text;
      final typed = _question.text.trim();

      setState(() {
        // Appended rather than replacing: a reader who typed half a question and then spoke
        // the rest should keep both.
        _question.text = typed.isEmpty ? heard : '$typed $heard';
        _question.selection = TextSelection.collapsed(offset: _question.text.length);

        // Said only when the model heard a different language from the one asked for, which
        // is the reader's clearest clue that it misheard the whole thing.
        final reported = (transcript.language ?? '').toLowerCase();
        final wanted = strings.locale.languageCode == 'ar' ? 'ar' : 'en';
        _transcribed = true;
        _heardAs = reported.isNotEmpty && !reported.startsWith(wanted) ? transcript.language : null;
      });
    } on ApiException catch (failure) {
      if (!mounted) return;
      messenger.showSnackBar(
        SnackBar(content: Text(failure.fieldError('recording') ?? failure.message)),
      );
    } catch (_) {
      if (!mounted) return;
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.speakFailed'))));
    } finally {
      // Deleted whatever happened. The recording was never ours to keep: §33 asks for minimal
      // retention, and none is the minimum.
      await _discard(recording.path);
      if (mounted) setState(() => _transcribing = false);
    }
  }

  /// Throw the recording away: nothing is uploaded and the file does not survive.
  Future<void> _cancelListening() async {
    _clock?.cancel();
    _clock = null;

    setState(() {
      _listening = false;
      _level = 0;
      _recordedSeconds = 0;
    });

    await _voiceIn.cancel();
  }

  Future<void> _discard(String path) async {
    try {
      final file = File(path);
      if (file.existsSync()) await file.delete();
    } on FileSystemException {
      // Nothing to report: the reader's question has already been answered or refused.
    }
  }

  /// Read one answer aloud, on this handset. Pressing it again stops.
  Future<void> _readAloud(ChatMessage message) async {
    if (_reading == message.id) {
      await _voiceOut.hush();
      if (mounted) setState(() => _reading = null);
      return;
    }

    final words = spokenText(message.blocks);
    if (words.isEmpty) return;

    final language = Strings.of(context).locale.languageCode;

    setState(() => _reading = message.id);
    await _voiceOut.say(words, language);
  }

  Future<void> _load() async {
    final id = _id;
    if (id == null) return;

    setState(() => _loading = true);
    try {
      final conversation = await widget.auth.assistant.conversation(id);
      if (!mounted) return;
      setState(() {
        _messages = conversation.messages;
        _withheld = conversation.withheld;
        _files = conversation.attachments;
        // Nothing is carried by default on a conversation opened from the list: the files
        // belong to the conversation, not to the question about to be asked, and a question
        // that silently drags in a document the reader forgot about is a question they did
        // not ask.
        _carried.removeWhere((id) => !_files.any((file) => file.id == id && file.readable));
        _loading = false;
        _loadFailure = null;
      });
      _followFiles();
      _pickUp();
    } on ApiException catch (failure) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (widget.about != null && failure.status == 404) {
          _id = _kept = null;
          _isGone = true;
        } else {
          _loadFailure = failure;
        }
      });
    } catch (cause) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadFailure = ApiException(status: 500, code: 'client', message: '$cause');
      });
    }
  }

  /// Which of the shared presentations a failure calls for — the same mapping
  /// `Loadable.failed` makes, so the assistant says what every other screen says.
  LoadState _stateFor(ApiException failure) => switch (failure) {
    _ when failure.isForbidden => LoadState.forbidden,
    _ when failure.isOffline => LoadState.offline,
    _ => LoadState.error,
  };

  /// The sentence for a question that was not sent.
  ///
  /// A refusal, a dead connection and a rate limit send a reader to three different places,
  /// and the words they were typing are still in the box in all three cases.
  String _askSentence(Strings strings, ApiException failure) {
    if (failure.isForbidden) return strings('assistant.askForbidden');
    if (failure.isOffline) return strings('assistant.askOffline');
    if (failure.status == 429) return strings('assistant.askRateLimited');
    return strings('assistant.failed');
  }

  /// Tells the page this was opened from which conversation is its own. It hears of an answer that comes
  /// after the reader has gone back to it too, or the next question would begin another.
  Future<void> _keep(int conversation) async {
    final about = widget.about;
    if (about == null || conversation == _kept) return;
    if (await about.keep(conversation)) _kept = conversation;
  }

  /// Where a conversation about strategy goes on with its company in view. It stays the one it is.
  Future<void> Function()? _strategyAt(BuildContext context) {
    if (widget.about != null || _sending) return null;
    if (!_messages.any((turn) => turn.answeredBy?['agent'] == 'strategy_officer')) return null;
    final company = _messages
        .map((turn) => turn.askedAbout)
        .where((about) => about?.kind == 'strategy_company')
        .lastOrNull
        ?.id;

    return legalLink(
      context,
      '/strategy/workspace?${company == null ? '' : 'entity=$company&'}conversation=$_id',
      auth: widget.auth,
      filters: widget.filters,
    );
  }

  /// The questions the server offers about what this conversation is about.
  List<({String intent, String words})> get _offered => [
    if (widget.about?.context['kind'] case final String kind)
      for (final intent in _offers.intentsFor(kind))
        (intent: intent, words: _offers.labelFor(intent)),
  ];

  /// Sends what is written, or one of the questions the server offers about this subject.
  Future<void> _ask({String? intent}) async {
    final asked = intent == null ? _question.text.trim() : _offers.labelFor(intent);
    if (asked.length < 2 || _sending || _isClosed) return;

    // Shown straight away so the screen answers the tap, and replaced by the server's own
    // record of the turn when it comes back. On failure it is taken away again and the
    // words are handed back to the box, because a question that was never asked must not
    // sit in the thread looking as though it was.
    setState(() {
      // The transcript has been read and asked, so the caution has done its job.
      _transcribed = false;
      _heardAs = null;
      if (intent == null) _question.clear();
    });
    final (assistant, conversation, carried) = (widget.auth.assistant, _id, _carried.toList());
    final context = widget.about?.context;
    final inView = widget.about?.inView ?? const <String, dynamic>{};
    await _follow(
      widget.auth.openQuestions.put(
        _place,
        said: asked,
        typed: intent == null,
        conversation: conversation,
        send: (apart, waitsFor) => assistant.ask(
          question: intent == null ? asked : null,
          intent: intent,
          context: context,
          inView: inView,
          conversation: conversation,
          attachments: carried,
          apart: apart,
          waitsFor: waitsFor,
        ),
      ),
    );
  }

  /// Where what is asked here is kept while nobody is here.
  String get _place => OpenQuestions.placeOf(widget.about?.context, widget.filters.companyIds);

  /// What was asked here before somebody left, if its answer was not seen.
  void _pickUp() {
    final one = widget.auth.openQuestions.leftAt(_place, _id);
    if (one == null) return;
    if (_id != null && one.arrivedIn == _id) return widget.auth.openQuestions.seen(_place, one);
    // The server has the question already, and the answer not yet.
    if (_messages.isNotEmpty && _messages.last.role == 'user') {
      _messages = [..._messages]..removeLast();
    }
    unawaited(_follow(one));
  }

  /// Shows a question that is being answered, and its answer when it comes.
  Future<void> _follow(OpenQuestion one) async {
    final place = _place;
    setState(() {
      _sending = true;
      _askFailure = null;
      _messages = [..._messages, one.pending];
    });
    _toBottom();

    try {
      final answer = await one.answer;
      unawaited(_keep(answer.conversation.id));
      if (!mounted) return;
      widget.auth.openQuestions.seen(place, one);
      if (answer.joined) {
        // It went into a conversation begun before, and what was said in it is not on the screen.
        setState(() {
          _isGone = false;
          _id = answer.conversation.id;
          _carried.clear();
          _sending = false;
        });
        return await _load();
      }
      setState(() {
        _isGone = false;
        _id = answer.conversation.id;
        _messages = answer.conversation.messages.isNotEmpty
            ? answer.conversation.messages
            : [..._messages.where((turn) => !turn.pending), answer.message];
        // A question is about the files it was asked with. The next one starts clean, so a
        // document does not follow the reader down a conversation unnoticed.
        _carried.clear();
        _sending = false;
      });
      _toBottom();
    } on ApiException catch (failure) {
      if (!mounted) return;
      widget.auth.openQuestions.seen(place, one);
      setState(() {
        _messages = _messages.where((turn) => !turn.pending).toList();
        if (one.typed) _question.text = one.said;
        _sending = false;
        _askFailure = failure;
      });
    } catch (cause) {
      if (!mounted) return;
      widget.auth.openQuestions.seen(place, one);
      setState(() {
        _messages = _messages.where((turn) => !turn.pending).toList();
        if (one.typed) _question.text = one.said;
        _sending = false;
        _askFailure = ApiException(status: 500, code: 'client', message: '$cause');
      });
    }
  }

  /// Picks a file and sends it. The picker is limited to what the server said it accepts,
  /// which is the only list that can be right: the server refuses by extension and by the
  /// bytes it finds, and a handset offering more would be offering a refusal.
  /// A file nothing has read yet is asked about until it has been, so that it can be ticked without
  /// leaving the page. The question is asked again only after an answer: one that fails ends it.
  void _followFiles() {
    _askAgain?.cancel();
    if (!_files.any((file) => file.waits)) return;

    _askAgain = Timer(const Duration(seconds: 15), () async {
      final id = _id;
      if (id == null) return;

      try {
        final conversation = await widget.auth.assistant.conversation(id);
        if (!mounted || _id != id) return;
        setState(() => _files = conversation.attachments);
        _followFiles();
      } on ApiException {
        // The list stands as it was, and the next time the page is opened asks again.
      }
    });
  }

  /// From the camera where the words on a photograph can be read here, or among the files. Null when
  /// the reader thinks better of it.
  Future<ChosenFile?> _choose(Strings strings) async {
    final source = FileSource.instance;

    if (_limits.textRecognition && source.hasCamera) {
      final photograph = await showChoiceSheet<bool>(
        context,
        title: strings('assistant.attach'),
        value: null,
        choices: [
          (true, strings('legal.document.upload.camera'), null),
          (false, strings('legal.document.upload.files'), null),
        ],
      );
      if (photograph == null) return null;
      if (photograph) return source.photograph();
    }

    return source.choose(_limits.accepted);
  }

  Future<void> _attach() async {
    if (_uploading || !_limits.usable) return;

    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    if (_files.length >= _limits.perConversation) {
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.filesFull'))));
      return;
    }

    final picked = await _choose(strings);
    if (picked == null || !mounted) return;

    setState(() => _uploading = true);

    try {
      final result = await widget.auth.assistant.attach(
        filePath: picked.path,
        filename: picked.name,
        conversation: _id,
      );
      if (!mounted) return;

      setState(() {
        _id = result.conversation;
        _files = [result.attachment, ..._files.where((f) => f.id != result.attachment.id)];
        // Attached on purpose, so carried on the next question — but only if anything was
        // read out of it. A file nothing was read from is listed and explained instead.
        if (result.attachment.readable) _carried.add(result.attachment.id);
        _uploading = false;
      });
      _followFiles();

      // A file that gave nothing is said out loud, not left to be noticed in the list: the
      // reader is about to ask a question about a document Premier cannot see.
      if (!result.attachment.readable) {
        messenger.showSnackBar(SnackBar(content: Text(result.attachment.detail)));
      }
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _uploading = false);
      // The server's own sentence about this file — which extension, and why not. Falling
      // back to a generic failure would throw away the one thing the reader needs.
      final said = error.errors['file']?.firstOrNull;
      messenger.showSnackBar(
        SnackBar(
          content: Text(said ?? strings('assistant.attachFailed')),
          backgroundColor: PremierColors.of(context).negative,
        ),
      );
    } catch (_) {
      if (!mounted) return;
      setState(() => _uploading = false);
      messenger.showSnackBar(
        SnackBar(
          content: Text(strings('assistant.attachFailed')),
          backgroundColor: PremierColors.of(context).negative,
        ),
      );
    } finally {
      await picked.forget();
    }
  }

  void _carry(Attachment file) {
    if (!file.readable) return;

    final strings = Strings.of(context);

    setState(() {
      if (_carried.contains(file.id)) {
        _carried.remove(file.id);
      } else if (_carried.length >= _limits.perQuestion) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(strings.plural('assistant.tooManyCarried', _limits.perQuestion))),
        );
      } else {
        _carried.add(file.id);
      }
    });
  }

  Future<void> _detach(Attachment file) async {
    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    final agreed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        content: Text(strings('assistant.fileRemoveAsk', {'name': file.name})),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            style: TextButton.styleFrom(foregroundColor: PremierColors.of(context).negative),
            child: Text(strings('app.delete')),
          ),
        ],
      ),
    );

    if (agreed != true || !mounted) return;

    try {
      await widget.auth.assistant.detach(file.id);
      if (!mounted) return;
      setState(() {
        _files = _files.where((f) => f.id != file.id).toList();
        _carried.remove(file.id);
      });
      messenger.showSnackBar(SnackBar(content: Text(strings('assistant.fileRemoved'))));
    } catch (_) {
      if (!mounted) return;
      messenger.showSnackBar(
        SnackBar(
          content: Text(strings('assistant.failed')),
          backgroundColor: PremierColors.of(context).negative,
        ),
      );
    }
  }

  /// Streams the stored file back to the handset and hands it to the share sheet — the same
  /// path an export takes, for the same reason: nothing is held whole in memory.
  Future<void> _share(Attachment file) async {
    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);
    // Read before the first await, for the same reason as the messenger: the failure
    // branches run after it, and by then this context may be gone.
    final failed = PremierColors.of(context).negative;

    try {
      final saved = await widget.auth.downloads.fetch(
        '/ai/conversations/attachments/${file.id}/download',
        filename: file.name,
      );
      if (!mounted) return;

      // iPadOS anchors the share sheet to a rectangle and throws without one.
      final box = context.findRenderObject() as RenderBox?;

      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(saved.path)],
          fileNameOverrides: [file.name],
          sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
        ),
      );
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message), backgroundColor: failed));
    } catch (_) {
      messenger.showSnackBar(
        SnackBar(content: Text(strings('assistant.failed')), backgroundColor: failed),
      );
    }
  }

  Future<void> _manage() async {
    final strings = Strings.of(context);
    await openSheet<void>(
      context,
      title: strings('assistant.filesTitle'),
      about: strings.plural('assistant.filesHint', _limits.perQuestion),
      fits: true,
      builder: (sheet) => StatefulBuilder(
        builder: (_, redraw) => AttachmentSheet(
          files: _files,
          carried: _carried,
          limits: _limits,
          onToggle: (file) {
            _carry(file);
            redraw(() {});
          },
          onRemove: (file) async {
            Navigator.of(sheet).pop();
            await _detach(file);
          },
          // What goes wrong on the way is said on the page, so the sheet does not lie over it.
          onShare: (file) async {
            Navigator.of(sheet).pop();
            await _share(file);
          },
          isFull: _carried.length >= _limits.perQuestion,
        ),
      ),
    );
  }

  Future<void> _remove() async {
    final id = _id;
    if (id == null) return;

    final strings = Strings.of(context);
    final agreed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(strings('assistant.delete')),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            // Which one: what was asked in it first, for the page lies under the window.
            if (_messages.where((one) => one.isUser).firstOrNull?.content case final first?)
              Text(
                first,
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
                textDirection: directionOf(first),
                textAlign: Directionality.of(dialog) == TextDirection.rtl
                    ? TextAlign.right
                    : TextAlign.left,
                style: dialog.type.titleSmall,
              ),
            Text(strings('assistant.deleteAsk')),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            style: TextButton.styleFrom(foregroundColor: PremierColors.of(context).negative),
            child: Text(strings('app.delete')),
          ),
        ],
      ),
    );

    if (agreed != true || !mounted) return;

    try {
      await widget.auth.assistant.remove(id);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(strings('assistant.deleted'))));
      Navigator.of(context).pop();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(strings('assistant.failed')),
          backgroundColor: PremierColors.of(context).negative,
        ),
      );
    }
  }

  void _toBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || !_scroll.hasClients) return;
      _scroll.glideTo(context, _scroll.position.maxScrollExtent, within: Time.base);
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(widget.about?.title ?? strings('assistant.title')),
        actions: [
          // Only once there is something to delete. A conversation is the reader's own
          // record, and deleting it takes the turns with it rather than hiding them behind
          // a flag a later feature could read back.
          if (_id != null)
            IconButton(
              key: const Key('assistant.delete'),
              tooltip: strings('assistant.delete'),
              icon: const Icon(Signs.trash, size: 20),
              onPressed: _sending ? null : _remove,
            ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            Expanded(
              child: _loading
                  ? const _ConversationComing()
                  : _messages.isEmpty && _loadFailure == null && !_isGone && _withheld == 0
                  // At the foot, where the questions run into the box they fill.
                  ? ListView(
                      reverse: true,
                      padding: const EdgeInsets.fromLTRB(12, 12, 12, 0),
                      children: [
                        if (widget.about case final about?)
                          _Beginning(
                            title: about.opener,
                            body: about.body,
                            // What the server offers about this subject is asked as it stands.
                            questions: _isClosed || _sending ? const [] : _offered,
                            onAsk: (intent) => _ask(intent: intent),
                          )
                        else
                          _Beginning(
                            questions: examplesOf(strings),
                            onAsk: (matter) {
                              _question.text = examplesOf(strings)
                                  .firstWhere((one) => one.intent == matter)
                                  .words;
                              _box.requestFocus();
                            },
                          ),
                      ],
                    )
                  : ListView(
                      controller: _scroll,
                      padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
                      children: [
                        if (_withheld > 0)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 12),
                            child: Text(
                              strings.plural('assistant.withheld', _withheld),
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(color: PremierColors.of(context).warning),
                            ),
                          ),
                        // A conversation that could not be opened is not an empty one, and
                        // "ask me anything" over a refusal is the application telling the
                        // reader the wrong thing about why the thread is blank.
                        if (_loadFailure != null && _messages.isEmpty)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 36),
                            child: StateBlock(
                              state: _stateFor(_loadFailure!),
                              body: _loadFailure!.isForbidden
                                  ? strings('assistant.conversationWithheldBody')
                                  : null,
                              // Asking again for a conversation this account may not read
                              // will be refused again.
                              onRetry: _loadFailure!.isForbidden ? null : _load,
                            ),
                          )
                        else if (_messages.isEmpty)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 36),
                            child: StateBlock(
                              state: LoadState.empty,
                              // Messages this reader may not see leave a conversation that can be gone on with,
                              // and not one that is gone.
                              title: _isGone
                                  ? widget.about!.goneTitle
                                  : widget.about?.opener ?? strings('assistant.openerTitle'),
                              body: _isGone
                                  ? widget.about!.goneBody
                                  : widget.about?.body ?? strings('assistant.openerBody'),
                            ),
                          ),
                        for (final message in _messages)
                          AnswerTurn(
                            message: message,
                            auth: widget.auth,
                            filters: widget.filters,
                            // Offered on an answer with words in it, on a handset that has a
                            // voice for this language. An answer that is only a table has
                            // nothing worth hearing, so the control is absent there.
                            onRead:
                                !message.isUser &&
                                    _canSpeakAloud &&
                                    spokenText(message.blocks).isNotEmpty
                                ? () => _readAloud(message)
                                : null,
                            reading: _reading == message.id,
                          ),
                        if (_sending) UnderWay(strings('assistant.thinking')),
                        // Who of the workforce answered last, for whoever may open its page.
                        if (_messages.lastOrNull?.answeredBy?['agent'] case final String agent)
                          BehindIt.of(
                            'specialist',
                            agent,
                            auth: widget.auth,
                            filters: widget.filters,
                            child: const SizedBox.shrink(),
                          ),
                        if (!_sending && !_isClosed && _loadFailure == null && _offered.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: Space.two),
                            child: Wrap(
                              spacing: Space.two,
                              runSpacing: Space.two,
                              children: [
                                for (final one in _offered)
                                  Act(one.words, onPressed: () => _ask(intent: one.intent)),
                              ],
                            ),
                          ),
                        if (_strategyAt(context) case final open?)
                          LinkText(strings('strategy.cso.goOnThere'), onTap: open),
                      ],
                    ),
            ),

            if (_askFailure != null)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Semantics(
                  liveRegion: true,
                  child: NoteBox(
                    tone: _askFailure!.isForbidden ? Urgency.info : Urgency.danger,
                    lines: [_askSentence(strings, _askFailure!)],
                  ),
                ),
              ),

            if (widget.about?.closed case final why?)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
                child: NoteBox(tone: Urgency.warning, lines: [why]),
              ),

            if (!_isClosed)
              AttachmentBar(files: _files, carried: _carried, onToggle: _carry, onManage: _manage),

            // While the microphone is live the screen says so, in words, with a clock and a
            // dot that moves with the reader's own voice.
            if (_listening)
              RecordingBar(
                seconds: _recordedSeconds,
                level: _level,
                onStop: _stopListening,
                onCancel: _cancelListening,
              )
            else if (_transcribing)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: Row(
                  children: [
                    const SizedBox(
                      width: 14,
                      height: 14,
                      child: CircularProgressIndicator.adaptive(strokeWidth: 2),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      strings('assistant.transcribing'),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ],
                ),
              )
            // Said after a transcript arrives, because the words in the box were not typed by
            // the reader and a mis-heard customer name would otherwise be asked about with
            // full confidence.
            else if (_transcribed)
              TranscriptNote(heardAs: _heardAs),

            if (!_isClosed)
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
                // One piece to write on. While a conversation is read it is one line; once somebody writes, the words have
                // its whole width and what goes with them stands under them.
                child: ListenableBuilder(
                  listenable: Listenable.merge([_box, _question]),
                  builder: (context, _) {
                    final writes =
                        _box.hasFocus ||
                        _question.text.isNotEmpty ||
                        (_messages.isEmpty && !_loading);
                    final tools = <Widget>[
                      // Only where the server accepts files at all. A paperclip that leads to a
                      // refusal is worse than no paperclip.
                      if (_limits.usable)
                        IconButton(
                          key: const Key('assistant.attach'),
                          tooltip: strings('assistant.attach'),
                          // Held to a 44pt tap target but no wider: two icons and a button either
                          // side of the box left the box itself too narrow to read a question in.
                          visualDensity: VisualDensity.standard,
                          style: IconButton.styleFrom(
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          ),
                          constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
                          padding: EdgeInsets.zero,
                          onPressed: _sending || _uploading ? null : _attach,
                          icon: _uploading
                              ? const SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator.adaptive(strokeWidth: 2),
                                )
                              : const Icon(Signs.clip, size: 20),
                        ),
                      // Only where the owner's gateway has a model approved to hear confidential
                      // audio. A microphone that is always there and always refuses is worse than
                      // none, so the button is absent rather than disabled.
                      //
                      // It starts a recording and never ends one. While the microphone is live the
                      // strip above owns both ways out, because one recording with two stop
                      // buttons in two places is how a reader ends up pressing neither.
                      if (_hears && !_listening)
                        IconButton(
                          key: const Key('assistant.speak'),
                          tooltip: strings('assistant.speak'),
                          visualDensity: VisualDensity.standard,
                          style: IconButton.styleFrom(
                            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                          ),
                          constraints: const BoxConstraints(minWidth: 44, minHeight: 44),
                          padding: EdgeInsets.zero,
                          onPressed: _canListen ? _listen : null,
                          icon: const Icon(Signs.mic, size: 20),
                        ),
                    ];
                    final send = FilledButton(
                      // The app's filled buttons are full-width by theme (`Size.fromHeight`),
                      // which beside a field means infinite width and no layout at all. Here
                      // the label sizes it and only the tap target is held to a minimum, so a
                      // longer word — or a reader at 1.5× text — still gets a whole button.
                      style: FilledButton.styleFrom(
                        minimumSize: const Size(64, 48),
                        backgroundColor: context.hues.lime.hue,
                        foregroundColor: context.hues.lime.on,
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                      ),
                      onPressed: _sending ? null : _ask,
                      child: _sending
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator.adaptive(strokeWidth: 2),
                            )
                          : Text(strings('assistant.send')),
                    );

                    return Tile(
                      padding: const EdgeInsets.all(Space.two),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Semantics(
                                  label:
                                      widget.about?.placeholder ?? strings('assistant.placeholder'),
                                  child: TextField(
                                    controller: _question,
                                    focusNode: _box,
                                    autofocus: widget.draft != null,
                                    enabled: !_sending,
                                    minLines: 1,
                                    maxLines: 4,
                                    textInputAction: TextInputAction.send,
                                    onSubmitted: (_) => _ask(),
                                    decoration: InputDecoration(
                                      hintText:
                                          widget.about?.placeholder ??
                                          strings(
                                            _messages.isEmpty && !_loading
                                                ? 'assistant.placeholder'
                                                : 'assistant.askOn',
                                          ),
                                      border: InputBorder.none,
                                      enabledBorder: InputBorder.none,
                                      focusedBorder: InputBorder.none,
                                      disabledBorder: InputBorder.none,
                                      filled: false,
                                      isDense: true,
                                      contentPadding: const EdgeInsets.fromLTRB(
                                        10,
                                        Space.three,
                                        10,
                                        Space.two,
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                              if (!writes) ...[...tools, const SizedBox(width: Space.one), send],
                            ],
                          ),
                          if (writes) Row(children: [...tools, const Spacer(), send]),
                        ],
                      ),
                    );
                  },
                ),
              ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
              child: Text(
                widget.about?.foot?.call(hears: _hears, readsOut: _canSpeakAloud) ??
                    strings('assistant.caution'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The shape of a conversation before it is read: what was asked, and the piece that answers it.
class _ConversationComing extends StatelessWidget {
  const _ConversationComing();

  @override
  Widget build(BuildContext context) => ListView(
    padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
    children: [
      const Padding(
        padding: EdgeInsets.fromLTRB(Space.two, Space.three, Space.two, Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [Skeleton(height: 22, width: 300), Skeleton(height: 22, width: 190)],
        ),
      ),
      Shape.rows(4),
    ],
  );
}

/// A conversation in which nothing was asked yet: what an answer is made of, and the questions it can begin with, which
/// run down into the box under them.
class _Beginning extends StatelessWidget {
  const _Beginning({required this.questions, required this.onAsk, this.title, this.body});

  /// The assistant's own words without them.
  final String? title;
  final String? body;
  final List<({String intent, String words})> questions;
  final ValueChanged<String> onAsk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.fromLTRB(Space.two, Space.four, Space.two, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            child: Text(
              title ?? strings('assistant.openerTitle'),
              style: context.type.headlineMedium,
            ),
          ),
          const SizedBox(height: Space.two),
          ProseText(
            body ?? strings('assistant.openerBody'),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
          const SizedBox(height: Space.four),
          if (questions.isNotEmpty) StreamedQuestions(questions, onAsk: onAsk),
        ],
      ),
    );
  }
}

/// One turn of a conversation — the question, or the answer to one.
///
/// Public, because there are two places a conversation is read: the full screen, and the sheet
/// that opens over a record ([showAskSheet]). A second copy of this widget would be a second
/// copy of the block vocabulary, and the next block type added would be drawn in one surface
/// and silently skipped in the other.
class AnswerTurn extends StatelessWidget {
  const AnswerTurn({
    super.key,
    required this.message,
    required this.auth,
    required this.filters,
    this.onRead,
    this.reading = false,
  });

  final ChatMessage message;
  final AuthController auth;
  final FiltersController filters;

  /// Read this answer aloud. Null where the handset has no voice for the reader's language,
  /// or where the answer has nothing sayable in it — a table alone is not read.
  final VoidCallback? onRead;

  final bool reading;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    if (message.isUser) {
      final about = message.askedAbout;
      final isRight = Directionality.of(context) == TextDirection.rtl;

      return Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // What the reader was looking at when they asked, above the question.
            //
            // Quiet, and read as one line: the record's own name, then the period the answer
            // was computed over. Both came off the server — the label from the record, the
            // period from the scope actually used — so this is provenance, not a caption the
            // handset wrote.
            if (about != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Wrap(
                  alignment: WrapAlignment.start,
                  spacing: 8,
                  runSpacing: 2,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    ConstrainedBox(
                      // The width of the question it sits above, so a long record name wraps
                      // where the question wraps. Capped at 240 it was cut after four words
                      // and took the reference with it — and the reference is the half of
                      // this line that is exact.
                      constraints: const BoxConstraints(maxWidth: 320),
                      child: Text.rich(
                        TextSpan(
                          children: [
                            TextSpan(text: about.label),
                            if (about.reference != null) ...[
                              const TextSpan(text: '  '),
                              // Inline, but one object: a reference is a single token and
                              // line-breaking does not know that. Left as text, GLV-NIT-PF-L
                              // broke at its own hyphens and read as two different codes.
                              WidgetSpan(
                                alignment: PlaceholderAlignment.baseline,
                                baseline: TextBaseline.alphabetic,
                                child: Text(
                                  about.reference!,
                                  textDirection: TextDirection.ltr,
                                  style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                                ),
                              ),
                            ],
                          ],
                        ),
                        textAlign: isRight ? TextAlign.right : TextAlign.left,
                        textDirection: directionOf(about.label),
                        style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                      ),
                    ),
                    if (about.periodText(Formats(strings.locale.languageCode)) case final period?)
                      Text(
                        // No forced direction: the range is one isolated run and carries its
                        // own order, and forcing a localised Arabic range left to right is
                        // the defect this replaced.
                        period,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: colors.subtle,
                          fontSize: TypeStep.zero,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    // The currency the answer was computed in, for the same reason as the
                    // period: a figure read in one currency and quoted in another is the
                    // kind of mistake this line exists to prevent.
                    if (about.currency != null)
                      Text(
                        about.currency!,
                        textDirection: TextDirection.ltr,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: colors.subtle,
                          fontSize: TypeStep.zero,
                        ),
                      ),
                  ],
                ),
              ),

            // The reader's own words, which may run the other way from the interface: a question typed in English on an
            // Arabic phone is laid out as English, or its question mark ends up at the head of the line. It stands on
            // the page itself as the heading of what was answered, which stands on a piece.
            Semantics(
              header: true,
              child: Text(
                message.content,
                // A question the server wrote out for a press of one word is five lines at the size of a heading, and
                // its answer begins under the first window: what is long is read as text.
                style:
                    (message.content.length > 90
                            ? context.type.titleSmall
                            : context.type.titleLarge)
                        ?.copyWith(color: message.pending ? context.shades.text2 : null),
                textAlign: isRight ? TextAlign.right : TextAlign.left,
                textDirection: directionOf(message.content),
              ),
            ),

            // The files this question was about, under the question. An answer drawn partly
            // from a document someone sent in is not the same claim as one drawn from the
            // ledger alone, and scrolling back is the only place a reader can check which
            // it was.
            if (message.attachments.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Wrap(
                  alignment: WrapAlignment.start,
                  spacing: 8,
                  runSpacing: 2,
                  children: [
                    for (final file in message.attachments)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Signs.clip, size: 13, color: colors.muted),
                          const SizedBox(width: 2),
                          ConstrainedBox(
                            constraints: const BoxConstraints(maxWidth: 220),
                            child: Text(
                              file.name,
                              textDirection: TextDirection.ltr,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: file.readable
                                    ? colors.muted
                                    : PremierColors.of(context).warning,
                              ),
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
          ],
        ),
      );
    }

    final specialist = inLanguage(
      strings,
      message.answeredBy?['label'],
      message.answeredBy?['label_ar'],
    );
    final facts = [
      if (specialist != null) strings('assistant.answeredBy', {'who': named(specialist)}),
      if (message.toolCalls > 0)
        strings.plural('assistant.lookups', message.toolCalls, {'n': '${message.toolCalls}'}),
      ?message.model,
      if (message.givenAt case final at?)
        strings('assistant.givenAt', {
          'when': isolated(Formats(strings.locale.languageCode).dateTime(at)),
        }),
    ];

    // The first figure answers, so it leads in the colour of what it is about. Whole reports come after all that was
    // said, or the sentence that answers would be read under a page of them.
    final measured = message.blocks.where((one) => one.type == 'figures' && one.figures.isNotEmpty);
    final leads = message.refused ? null : measured.firstOrNull;
    final [first, ...others] = leads?.figures ?? [(label: '', value: '')];
    final blocks = [
      for (final one in message.blocks)
        if (one != leads && one.type != 'report') one,
      for (final one in message.blocks)
        if (one.type == 'report') one,
    ];
    // Beside the figure in the piece under it stands the second one, or how much was looked up.
    final beside = others.firstOrNull;
    final isWhole = leads == null || !Gripping.isFor(context);

    // One more alone is no fold: it would be as high as what it hides.
    final many = message.sources.length > 4;
    final shown = many ? message.sources.take(3) : message.sources;
    final folded = many ? message.sources.skip(3).toList() : const <AnswerSource>[];
    Widget sourceRow(AnswerSource source) => _SourceRow(
      source: source,
      name: citedFrom(strings, message.legal, source.label, source.entityId),
      auth: auth,
      filters: filters,
    );

    Widget said([Cuts? grip]) => Tile(
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (grip != null)
            BesideGrip(
              grip,
              child: beside != null
                  ? _Named(beside)
                  : Text(
                      facts.firstOrNull ?? '',
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
            ),
          if (grip != null) const SizedBox(height: Space.three),
          if (message.refused)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: StatusChip(
                  strings('assistant.refused'),
                  tone: PremierColors.of(context).warning,
                ),
              ),
            ),

          if (grip == null ? others : others.skip(1) case final rest when rest.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.three),
              child: Wrap(
                spacing: Space.five,
                runSpacing: Space.three,
                children: [for (final one in rest) _Named(one)],
              ),
            ),

          for (final (at, block) in blocks.indexed)
            AnswerBlockView(
              block: block,
              auth: auth,
              filters: filters,
              turn: message.id,
              isFirst: at == 0 && leads == null,
            ),

          if (message.legal case final legal?) LegalBasis(legal, auth: auth, filters: filters),

          // What an answer rests on stands open under it. Of many the first are named, and the rest is one press away.
          if (message.sources.isNotEmpty) ...[
            Text(
              strings('assistant.readFrom'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            for (final source in shown) sourceRow(source),
            if (folded.isNotEmpty)
              FoldRow(
                name: strings.plural('legal.governance.more', folded.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final source in folded) sourceRow(source)],
                ),
              ),
          ],

          if (facts.isNotEmpty || onRead != null)
            Row(
              children: [
                Expanded(
                  child: FactsLine(
                    grip != null && beside == null ? facts.skip(1).toList() : facts,
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.subtle),
                  ),
                ),

                // Read aloud, on this handset: no model, no network, no approval. The prose
                // and the figures are read; the table is not, because twelve rows of numbers
                // with no column names, spoken, is worse than silence.
                if (onRead != null)
                  RoundAct(
                    reading ? Signs.stop : Signs.sound,
                    says: reading
                        ? strings('assistant.readAloudStop')
                        : strings('assistant.readAloud'),
                    onPressed: onRead,
                    isChosen: reading,
                  ),
              ],
            ),
        ],
      ),
    );
    Widget figure([Cuts? grip]) =>
        _LeadingFigure(first, matter: matterOf(message.sources), grip: grip);

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.five),
      child: leads == null
          ? said()
          : isWhole
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [figure(), said()],
            )
          : Gripping(above: figure, below: said, share: 0.45, deep: 62),
    );
  }
}

/// The figure that answers, on the colour of what it is about, with how it moved under it.
class _LeadingFigure extends StatelessWidget {
  const _LeadingFigure(this.one, {required this.matter, this.grip});

  final ({String label, String value}) one;
  final AnswerMatter matter;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final said = figureOf(one.value);

    return Tile(
      block: (hues) => switch (matter) {
        AnswerMatter.sold => hues.violet,
        AnswerMatter.owed => hues.coral,
        AnswerMatter.money => hues.azure,
        AnswerMatter.goods => hues.amber,
        AnswerMatter.people => hues.orchid,
        AnswerMatter.other => hues.mute,
      },
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(one.label, textDirection: directionOf(one.label), style: context.type.titleMedium),
            const SizedBox(height: Space.two),
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: _Measured(
                text: said.figure,
                style: FigureSize.lead.style(context),
                isLarge: true,
              ),
            ),
            // The commas of a long figure reach below its line, so the piece beneath keeps off it.
            const SizedBox(height: Space.two),
            AboveGrip(grip, child: said.moved == null ? null : _Moved(said)),
          ],
        ),
      ),
    );
  }
}

/// How it moved: a triangle, the sign, and the server's own words of what it is held against.
class _Moved extends StatelessWidget {
  const _Moved(this.said);

  final AnswerFigure said;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.two,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      Text(
        switch (said.isUp) {
          true => '▲ ${said.moved}',
          false => '▼ ${said.moved}',
          null => said.moved!,
        },
        textDirection: TextDirection.ltr,
        style: context.type.titleSmall,
      ),
      if (said.against case final against? when against.isNotEmpty)
        Text(against, textDirection: directionOf(against), style: context.type.bodySmall),
    ],
  );
}

/// One more figure of an answer under its name.
class _Named extends StatelessWidget {
  const _Named(this.one);

  final ({String label, String value}) one;

  @override
  Widget build(BuildContext context) {
    final said = figureOf(one.value);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          one.label,
          textDirection: directionOf(one.label),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: _Measured(text: said.figure, style: context.type.titleMedium),
        ),
        if (said.moved != null) _Moved(said),
      ],
    );
  }
}

/// One block, drawn by type. A type this build does not know never reaches here: the model
/// layer drops it rather than guessing.
class AnswerBlockView extends StatelessWidget {
  const AnswerBlockView({
    super.key,
    required this.block,
    this.auth,
    this.filters,
    this.turn,
    this.isFirst = false,
  });

  /// Whether it is the first that is said and no figure stands over it: then the words are the answer.
  final bool isFirst;

  final AnswerBlock block;

  /// The answer it is a part of.
  final int? turn;

  /// Only a report and an offer use these: a report opens the Reports screen, and both ask for a
  /// file through the reader's own account, the same way the screens they belong to do.
  final AuthController? auth;
  final FiltersController? filters;

  /// Whether every column after the first is a figure or a mark, and there are few enough of them. Words take the
  /// width they are given, and would leave none for the name of the line.
  bool get _isGrid =>
      block.columns.length <= 4 &&
      block.columns.skip(1).every((one) => const {'metric', 'mark'}.contains(one.kind));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final bars = block.type == 'table' ? barsOf(block) : null;

    switch (block.type) {
      case 'paragraph':
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          // An answer is a record of what was said, in the language it was said in. It
          // is laid out that way even when the reader has since switched languages.
          child: Text(
            block.text,
            // The answer itself, and not what stands beside one.
            style: (isFirst ? context.type.titleMedium : context.type.bodyLarge)?.copyWith(
              color: theme.colorScheme.onSurface,
            ),
            textDirection: directionOf(block.text),
          ),
        );

      case 'list':
        return Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final item in block.items)
                Padding(
                  padding: const EdgeInsetsDirectional.only(start: 10, bottom: 4),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('•  ', style: theme.textTheme.bodyMedium?.copyWith(color: colors.muted)),
                      Expanded(
                        child: Text(
                          item,
                          style: theme.textTheme.bodyMedium?.copyWith(
                            color: theme.colorScheme.onSurface,
                          ),
                          textDirection: directionOf(item),
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
        );

      case 'figures':
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Wrap(
            spacing: 22,
            runSpacing: 10,
            children: [for (final figure in block.figures) _Named(figure)],
          ),
        );

      case 'table':
        return Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (block.title case final title?)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Text(
                    title,
                    style: theme.textTheme.titleSmall,
                    textDirection: directionOf(title),
                  ),
                ),
              // Narrow enough to lay out on a phone, so it is drawn as a table: the first
              // column takes what is left and the measured ones take exactly what they
              // need. A wider answer, and one that says more about a line in words, becomes
              // a list of rows instead — this app does not put a financial figure behind a
              // sideways scroll, where it can be read as belonging to the wrong column or
              // missed altogether.
              if (_isGrid)
                Table(
                  columnWidths: {
                    // The name of a line keeps a third, however long the figures beside it are.
                    0: const MaxColumnWidth(FlexColumnWidth(), FractionColumnWidth(1 / 3)),
                    for (var i = 1; i < block.columns.length; i++) i: const IntrinsicColumnWidth(),
                  },
                  defaultVerticalAlignment: TableCellVerticalAlignment.middle,
                  children: [
                    TableRow(
                      children: [
                        for (final column in block.columns)
                          _HeadCell(
                            label: column.label,
                            metric: column.kind == 'metric',
                            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                          ),
                      ],
                    ),
                    for (final (at, row) in block.rows.indexed)
                      TableRow(
                        children: [
                          for (final (place, column) in block.columns.indexed)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 7, horizontal: 4),
                              child: column.kind == 'metric'
                                  ? Align(
                                      alignment: AlignmentDirectional.centerEnd,
                                      child: _Measured(
                                        text: row[column.key] ?? '',
                                        style: theme.textTheme.bodyMedium,
                                      ),
                                    )
                                  : column.kind == 'mark'
                                  ? _Mark(row[column.key])
                                  : _WithBar(
                                      bar: place == 0 ? bars?.elementAt(at) : null,
                                      child: Text(
                                        _said(strings, block, column.kind, row[column.key]),
                                        style: theme.textTheme.bodyMedium,
                                        // Over its bar, which grows from where the page is read.
                                        textAlign: Directionality.of(context) == TextDirection.rtl
                                            ? TextAlign.right
                                            : TextAlign.left,
                                        // A customer named in Arabic and one named in Latin
                                        // sit in the same column; each reads in its own.
                                        textDirection: directionOf(
                                          _said(strings, block, column.kind, row[column.key]),
                                        ),
                                      ),
                                    ),
                            ),
                        ],
                      ),
                  ],
                )
              else
                for (final (at, row) in block.rows.indexed)
                  _WideRow(block: block, row: row, bar: bars?.elementAt(at)),

              if (block.truncated)
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Text(
                    strings.plural('assistant.tableTruncated', block.totalRows!, {
                      'shown': '${block.rows.length}',
                      'total': '${block.totalRows}',
                    }),
                    style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                  ),
                ),
            ],
          ),
        );

      case 'note':
        final tone = switch (block.tone) {
          'danger' => PremierColors.of(context).negative,
          'warning' => PremierColors.of(context).warning,
          _ => colors.muted,
        };

        return Container(
          margin: const EdgeInsets.symmetric(vertical: 6),
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(
            color: context.shades.up,
            borderRadius: BorderRadius.circular(Corner.mark),
          ),
          child: Text(
            block.text,
            style: theme.textTheme.bodySmall?.copyWith(color: tone),
            textDirection: directionOf(block.text),
          ),
        );

      case 'report':
        final report = block.report;
        final controller = auth;

        if (report == null || controller == null) return const SizedBox.shrink();

        return _ReportCard(report: report, auth: controller, filters: filters);

      case 'offer':
        return switch ((block.offer, auth, filters)) {
          (final offer?, final auth?, final filters?) => AnswerOffer(
            offer,
            auth: auth,
            filters: filters,
            turn: turn,
          ),
          _ => const SizedBox.shrink(),
        };

      default:
        return const SizedBox.shrink();
    }
  }
}

/// A report the Reports Centre ran, with what the reader may do with it.
///
/// A hairline and a change of surface, not a raised card: it belongs to the answer rather than
/// floating above it. The report's name is the one thing set large.
///
/// Both actions are the reader's own. Opening pushes the Reports screen at the same report;
/// exporting posts to the same endpoint the Reports screen posts to, so the `reports.export`
/// permission, the throttle and the audit row all still apply. Nothing here was produced by
/// the assistant, and the formats listed are only the ones the server said this reader may ask
/// for — a button that answers 403 is worse than no button.
class _ReportCard extends StatefulWidget {
  const _ReportCard({required this.report, required this.auth, this.filters});

  final ReportOffer report;
  final AuthController auth;
  final FiltersController? filters;

  @override
  State<_ReportCard> createState() => _ReportCardState();
}

class _ReportCardState extends State<_ReportCard> {
  String? _exporting;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);
    final arabic = Directionality.of(context) == TextDirection.rtl;

    final report = widget.report;
    final name = arabic && report.labelAr.isNotEmpty ? report.labelAr : report.label;
    final how = arabic && report.methodologyAr.isNotEmpty
        ? report.methodologyAr
        : report.methodology;

    // On the piece of the answer itself, set off from its words by one hairline.
    return Container(
      margin: const EdgeInsets.only(bottom: Space.three),
      padding: const EdgeInsets.only(bottom: Space.four),
      decoration: BoxDecoration(
        border: Border(bottom: BorderSide(color: context.shades.line)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            strings('assistant.reportRan'),
            style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
          ),
          const SizedBox(height: 2),
          Text(name, style: theme.textTheme.titleSmall, textDirection: directionOf(name)),

          if (how.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              how,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
              textDirection: directionOf(how),
            ),
          ],

          // A register's rows stay on the server, so the card says where to read them rather
          // than leaving the reader waiting for a table that is not coming.
          if (report.kind == 'records') ...[
            const SizedBox(height: 6),
            Text(
              strings('assistant.reportRegister'),
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
            ),
          ],

          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton(onPressed: _open, child: Text(strings('assistant.reportOpen'))),
              for (final format in report.formats)
                OutlinedButton(
                  onPressed: _exporting == null ? () => _export(format) : null,
                  child: Text(
                    _exporting == format ? strings('reports.exportQueued') : format.toUpperCase(),
                  ),
                ),
            ],
          ),
          FileNeeds(report.fileNeeds),
        ],
      ),
    );
  }

  void _open() {
    final filters = widget.filters;

    // The Reports screen needs the reader's filter controller to run anything. Without one
    // there is nothing to push, so the button is not drawn at all rather than opening a
    // screen that cannot load.
    if (filters == null) return;

    openPage<void>(
      context,
      ReportsScreen(auth: widget.auth, filters: filters, opening: widget.report.key),
    );
  }

  Future<void> _export(String format) async {
    final strings = Strings.of(context);
    setState(() => _exporting = format);

    try {
      // The period the report actually ran under, not whatever the reader's filters say now:
      // the file has to cover the figures the answer describes.
      await widget.auth.exports.run(
        report: widget.report.key,
        format: format,
        range: widget.report.rangePreset,
        from: widget.report.rangeStart,
        to: widget.report.rangeEnd,
      );
      if (!mounted) return;
      _say(strings('reports.exportQueued'));
    } on ApiException catch (cause) {
      if (!mounted) return;
      _say(cause.message, bad: true);
    } finally {
      if (mounted) setState(() => _exporting = null);
    }
  }

  void _say(String message, {bool bad = false}) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: bad ? PremierColors.of(context).negative : null,
      ),
    );
  }
}

/// A figure the server measured and wrote. Left to right whichever way the page runs, with
/// digits of one width, because a currency code at the wrong end of an Arabic line reads as
/// a different convention and a figure that shifts width between turns reads as a different
/// number.
/// A column heading, aligned to the edge its figures are aligned to.
class _HeadCell extends StatelessWidget {
  const _HeadCell({required this.label, required this.metric, this.style});

  final String label;
  final bool metric;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(4, 0, 4, 6),
    child: Align(
      alignment: metric ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
      child: Text(label, style: style),
    ),
  );
}

/// What stands in a cell of words. A period comes as the server counts it, and is written as this reader writes one:
/// the month where the rows go month by month, and otherwise the day it begins.
String _said(Strings strings, AnswerBlock block, String kind, String? value) {
  final begins = kind == 'period' ? DateTime.tryParse(value ?? '') : null;
  if (begins == null) return value ?? '';
  final key = block.columns.firstWhere((one) => one.kind == 'period').key;
  final all = [for (final row in block.rows) DateTime.tryParse(row[key] ?? '')];
  final byMonth =
      all.length > 1 &&
      all.every((one) => one?.day == 1) &&
      all[0]!.difference(all[1]!).inDays.abs() < 32;

  return Formats(strings.locale.languageCode).bucket(value, byMonth ? 'month' : 'day');
}

/// One row of a table too wide for a phone: what it is, then what is said about it and each measured
/// column, named and written under it. Longer than a table and never cropped, which is the trade this app
/// makes everywhere a figure meets a narrow screen.
class _WideRow extends StatelessWidget {
  const _WideRow({required this.block, required this.row, this.bar});

  final ({double share, bool isEstimate})? bar;

  final AnswerBlock block;
  final Map<String, String> row;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    final marks = [
      for (final column in block.columns)
        if (column.kind == 'mark') row[column.key],
    ];
    final named = block.columns.where((column) => !const {'metric', 'mark'}.contains(column.kind));
    final measured = block.columns.where((column) => column.kind == 'metric');
    // A line has one name. Whatever else is said about it stands under it, behind the name of its column.
    final title = named.isEmpty
        ? ''
        : _said(strings, block, named.first.kind, row[named.first.key]);
    final small = theme.textTheme.bodySmall;

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (title.isNotEmpty)
            _WithBar(
              bar: bar,
              child: Text(
                title,
                style: theme.textTheme.titleSmall,
                textDirection: directionOf(title),
              ),
            ),
          for (final mark in marks)
            Padding(padding: const EdgeInsets.only(top: 4), child: _Mark(mark)),
          for (final column in named.skip(1))
            if (_said(strings, block, column.kind, row[column.key]) case final said
                when said.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text.rich(
                  TextSpan(
                    children: [
                      TextSpan(
                        text: '${column.label}: ',
                        style: small?.copyWith(color: colors.muted),
                      ),
                      TextSpan(text: isolated(said)),
                    ],
                  ),
                  style: small?.copyWith(color: colors.text),
                  textDirection: directionOf(column.label),
                ),
              ),
          const SizedBox(height: 4),
          for (final column in measured)
            Padding(
              padding: const EdgeInsets.only(bottom: 3),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Flexible(
                    child: Text(
                      column.label,
                      style: theme.textTheme.bodySmall?.copyWith(color: colors.muted),
                    ),
                  ),
                  const SizedBox(width: 12),
                  _Measured(text: row[column.key] ?? '', style: theme.textTheme.bodyMedium),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// What a line of the strategic center is: a suggestion, a forecast, a draft, a decision that was approved, what was
/// carried out or measured. It stands apart from the name, so that none is taken for another.
class _Mark extends StatelessWidget {
  const _Mark(this.words);

  final String? words;

  @override
  Widget build(BuildContext context) => switch (words) {
    null || '' => const SizedBox.shrink(),
    final mark => Align(alignment: AlignmentDirectional.centerStart, child: StatusChip(mark)),
  };
}

class _Measured extends StatelessWidget {
  const _Measured({required this.text, this.style, this.isLarge = false});

  final String text;
  final TextStyle? style;

  /// Its places and its currency stand as small beside it as those of any figure that leads.
  final bool isLarge;

  @override
  Widget build(BuildContext context) {
    final (whole, rest) = readAs(text);

    return Directionality(
      textDirection: TextDirection.ltr,
      child: Text.rich(
        TextSpan(
          text: whole,
          children: [
            TextSpan(
              text: rest,
              style: isLarge
                  ? context.type.titleMedium?.copyWith(fontWeight: FontWeight.w400)
                  : TextStyle(color: context.shades.text2),
            ),
          ],
        ),
        style: (style ?? const TextStyle()).copyWith(
          fontFeatures: const [FontFeature.tabularFigures()],
        ),
      ),
    );
  }
}

/// The name of a row over a bar as long as what was measured of it, against the longest. An estimate is hatched.
class _WithBar extends StatelessWidget {
  const _WithBar({required this.bar, required this.child});

  final ({double share, bool isEstimate})? bar;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final bar = this.bar;
    if (bar == null) return child;
    final hue = context.hues.violet.hue;
    const round = BorderRadius.all(Radius.circular(3));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      mainAxisSize: MainAxisSize.min,
      spacing: Space.one,
      children: [
        child,
        ExcludeSemantics(
          child: FractionallySizedBox(
            alignment: AlignmentDirectional.centerStart,
            widthFactor: bar.share.clamp(0.02, 1),
            child: SizedBox(
              height: 6,
              child: bar.isEstimate
                  ? Hatched(radius: round, color: hue)
                  : DecoratedBox(
                      decoration: BoxDecoration(color: hue, borderRadius: round),
                    ),
            ),
          ),
        ),
      ],
    );
  }
}

/// A record the application cited. Opens the screen for its kind, or its page in the legal center,
/// and is a plain label for a kind that has none — never a guess at a route.
class _SourceRow extends StatelessWidget {
  const _SourceRow({
    required this.source,
    required this.name,
    required this.auth,
    required this.filters,
  });

  final AnswerSource source;

  /// What it is called here, with whose it is where the answer is about several legal entities.
  final String name;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    // Two readings of the same field, as everywhere else: a product is an Odoo id and is a
    // number; a customer or a supplier is a counterparty identity,
    // `"<connectionId>:<odooId>"`, because two connected Odoo accounts both number their
    // partners from 1.
    final identity = source.recordId ?? '';
    final id = int.tryParse(identity);

    final open = switch (source.kind) {
      'customer' when identity.isNotEmpty && auth.opensPage('customer') => () => _push(
        context,
        CustomerDetailScreen(auth: auth, filters: filters, id: identity, title: source.label),
      ),
      'product' when id != null && auth.opensPage('product') => () => _push(
        context,
        RecordDetailScreen.product(auth: auth, id: id, title: source.label, filters: filters),
      ),
      'supplier' when identity.isNotEmpty && auth.opensPage('supplier') => () => _push(
        context,
        SupplierDetailScreen(auth: auth, filters: filters, id: identity, title: source.label),
      ),
      // A record nobody named by its page is what its address says. A kept answer is read after a right
      // was taken away as well, and its sources are words then.
      'customer' || 'product' || 'supplier' => null,
      _ => legalLink(context, source.href, auth: auth, filters: filters),
    };

    return EntryRow(name: name, goesOn: open != null, onTap: open);
  }

  void _push(BuildContext context, Widget screen) {
    openPage<void>(context, screen);
  }
}

/// The way to the assistant from wherever the reader already is.
///
/// §43 asks for a persistent entry point rather than one more line in a menu. It sits in the
/// app bar of every main tab, so a question about the figures on the screen is one tap from
/// the figures themselves — and it is absent, not disabled, for a reader without `ai.use`,
/// because a control that is always there and always refuses teaches the wrong thing.
class AskButton extends StatelessWidget {
  const AskButton({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    if (!(auth.user?.opens('assistant') ?? false)) return const SizedBox.shrink();
    // The round button beside the places asks from every one of them.
    if (HeadOfPlaces.maybeOf(context)?.hasAsk ?? false) return const SizedBox.shrink();

    final strings = Strings.of(context);

    return IconButton(
      icon: const Icon(Signs.sparkle),
      tooltip: strings('nav.assistant'),
      onPressed: () => openPage<void>(context, AssistantScreen(auth: auth, filters: filters)),
    );
  }
}
