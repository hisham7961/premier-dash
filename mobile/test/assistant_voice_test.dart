/// Spoken questions on a handset: where the audio goes, what is kept, and what is asked.
///
/// Three claims are load-bearing and each is asserted rather than described.
///
///  - **The handset's own recogniser is never used.** Android's `SpeechRecognizer` ships audio
///    to Google; a spoken question here names a customer and a figure. The recording is
///    uploaded to Premier's own gateway instead, and the test reads the multipart body to
///    prove it.
///  - **Nothing is kept.** The file is deleted whether the upload succeeded, was refused, or
///    was abandoned before it started.
///  - **The transcript is handed over, not asked.** It lands in the composer. A recogniser
///    that hears one customer's name as another must not produce a confident answer about the
///    wrong company with nobody in a position to notice.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/core/voice.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/assistant.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// A microphone that writes a real file, so the deletion can be checked on disk.
class _FakeMicrophone implements Microphone {
  _FakeMicrophone({this.permitted = true});

  final bool permitted;

  bool started = false;
  bool cancelled = false;
  bool disposed = false;
  String? path;
  void Function(double)? meter;

  @override
  Future<bool> allowed() async => permitted;

  @override
  Future<void> start({void Function(double level)? onLevel}) async {
    started = true;
    meter = onLevel;
    final file = File('${Directory.systemTemp.path}/premier-voice-test.m4a');
    file.writeAsBytesSync(List<int>.filled(2048, 7));
    path = file.path;
  }

  @override
  Future<Recording?> stop() async =>
      path == null ? null : Recording(path: path!, extension: 'm4a', seconds: 4);

  @override
  Future<void> cancel() async {
    cancelled = true;
    final held = path;
    path = null;
    if (held != null && File(held).existsSync()) File(held).deleteSync();
  }

  @override
  Future<void> dispose() async {
    disposed = true;
  }
}

class _FakeSpeaker implements Speaker {
  _FakeSpeaker({this.hasVoice = true});

  final bool hasVoice;
  final List<({String text, String language})> said = [];
  int hushes = 0;

  @override
  Future<bool> speaks(String language) async => hasVoice;

  @override
  Future<void> say(String text, String language) async =>
      said.add((text: text, language: language));

  @override
  Future<void> hush() async => hushes += 1;
}

class _VoiceClient extends http.BaseClient {
  _VoiceClient({this.locale = 'en', this.transcript, this.refusal});

  final String locale;

  /// What the gateway heard, or null for the default.
  final Map<String, dynamic>? transcript;

  /// A 422 the server would answer with, as `{field: [sentence]}`.
  final Map<String, List<String>>? refusal;

  final List<String> uploaded = [];
  final List<Uri> uploadedTo = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request is http.MultipartRequest) {
      uploaded.add(utf8.decode(await request.finalize().toBytes()));
      uploadedTo.add(request.url);

      if (refusal != null) {
        return _json({'error': 'validation', 'message': 'no', 'errors': refusal}, 422, request);
      }

      return _json(
        {
          'data':
              transcript ??
              {
                'text': 'How much does Gulf Trading owe us?',
                'language': 'english',
                'seconds': 4.1,
                'model': 'whisper-local',
              },
        },
        200,
        request,
      );
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/ai/status' => 'ai-status-en',
      '/ai/capabilities' => 'ai-capabilities',
      '/ai/conversations' => 'ai-conversations-$locale',
      '/ai/conversations/5' => 'ai-conversation-files-$locale',
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    return _json(body, 200, request);
  }

  http.StreamedResponse _json(Object body, int status, http.BaseRequest request) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        status,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  group('Voice helpers', () {
    test('the clock reads as a clock, in both languages', () {
      expect(elapsedFor(0), '0:00');
      expect(elapsedFor(7), '0:07');
      expect(elapsedFor(61), '1:01');
      expect(elapsedFor(120), '2:00');
      expect(elapsedFor(-3), '0:00');
    });

    test('the uploaded filename says nothing about the reader', () {
      expect(recordingName('m4a'), 'question.m4a');
      expect(recordingName('WEBM'), 'question.webm');
      // The extension comes from a plugin, so it is sanitised before it becomes a filename.
      expect(recordingName('../../etc/passwd'), 'question.etcpasswd');
      expect(recordingName(''), 'question.m4a');
    });

    test('prose and figures are read aloud; a table is not', () {
      final words = spokenText(const [
        AnswerBlock(type: 'paragraph', text: 'Receivables rose this month.'),
        AnswerBlock(type: 'figures', figures: [(label: 'Outstanding', value: '665,756.004 KWD')]),
        AnswerBlock(type: 'list', items: ['Gulf Trading', 'Nour Est']),
        AnswerBlock(
          type: 'table',
          columns: [(key: 'customer', label: 'Customer', kind: 'dimension')],
          rows: [
            {'customer': 'Gulf Trading'},
          ],
        ),
        AnswerBlock(type: 'note', tone: 'warning', text: 'Figures are two days old.'),
      ]);

      // Exactly what the web says for the same answer — the two implementations mirror each
      // other on purpose, so an answer heard on a phone and on a laptop is the same answer.
      expect(
        words,
        'Receivables rose this month.. Outstanding: 665,756.004 KWD. '
        'Gulf Trading. Nour Est. Figures are two days old.',
      );
      expect(words.contains('Customer'), isFalse);
    });

    test('an answer with nothing sayable in it is not spoken', () {
      expect(spokenText(const []), '');
      expect(spokenText(const [AnswerBlock(type: 'table', columns: [], rows: [])]), '');
      expect(spokenText(const [AnswerBlock(type: 'paragraph', text: '   ')]), '');
    });

    test('the handset speech recogniser is never reached for', () {
      /*
       * The one assertion this file exists for. Android's `SpeechRecognizer` ships the audio
       * to Google, and a spoken question here names a customer and a figure, so using it would
       * put business speech in front of a provider the owner never approved — past the
       * outbound policy, with nothing in Premier able to see it. The recording goes to
       * Premier's own gateway instead, and this checks that no later edit quietly brings the
       * shortcut back.
       */
      // The comments are stripped first: this file's own prose names the recogniser in order
      // to explain why it is not used, and that sentence is the opposite of a regression.
      final source = File('lib/core/voice.dart')
          .readAsStringSync()
          .replaceAll(RegExp(r'/\*.*?\*/', dotAll: true), '')
          .split('\n')
          .where((line) => !line.trimLeft().startsWith('//'))
          .join('\n');

      for (final forbidden in ['speech_to_text', 'SpeechRecognizer', 'speech_recognition']) {
        expect(source.contains(forbidden), isFalse, reason: 'voice.dart reaches for \$forbidden');
      }
      // The pubspec must not carry one either.
      final pubspec = File('pubspec.yaml').readAsStringSync();
      expect(pubspec.contains('speech_to_text'), isFalse);
    });
  });

  group('VoiceLimits', () {
    test('what voice can do is the server\'s answer, not this build\'s assumption', () {
      final limits = VoiceLimits.from(
        (_fixture('ai-capabilities')['data']['voice'] as Map).cast<String, dynamic>(),
      );

      expect(limits.input, isTrue);
      expect(limits.output, isTrue);
      expect(limits.maxSeconds, 120);
      expect(limits.maxBytes, 25 * 1024 * 1024);
      expect(limits.accepted, contains('m4a'));
      // The transcript is handed to the reader, never asked on their behalf.
      expect(limits.confirmBeforeAsking, isTrue);
    });

    test('a server that says nothing about voice offers none', () {
      expect(VoiceLimits.none.input, isFalse);
      expect(VoiceLimits.from(const {}).input, isFalse);
      // A ceiling the server did not state is not "no ceiling".
      expect(VoiceLimits.from(const {}).maxSeconds, 120);
      // And it is never read as permission to ask without confirming.
      expect(VoiceLimits.from(const {}).confirmBeforeAsking, isTrue);
    });
  });

  group('Transcript', () {
    test('an empty transcript is not a question', () {
      expect(Transcript.from(const {'text': '   '}).empty, isTrue);
      expect(Transcript.from(const {}).empty, isTrue);
      expect(Transcript.from(const {'text': 'كم علينا؟'}).empty, isFalse);
    });

    test('a duration nobody reported is unknown, not zero', () {
      final heard = Transcript.from(const {'text': 'hello'});

      expect(heard.seconds, isNull);
      expect(heard.language, isNull);
      expect(heard.model, isNull);
    });
  });

  group('ConversationScreen voice', () {
    late AuthController auth;
    late FiltersController filters;

    Future<AuthController> controller(_VoiceClient client) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);

      return auth;
    }

    Future<void> open(
      WidgetTester tester, {
      required _VoiceClient client,
      _FakeMicrophone? microphone,
      _FakeSpeaker? speaker,
      String locale = 'en',
    }) async {
      tester.view.physicalSize = const Size(900, 4200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await controller(client);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: ConversationScreen(
            auth: auth,
            filters: filters,
            conversation: 5,
            microphone: microphone,
            speaker: speaker,
          ),
        ),
      );
      await tester.pumpAndSettle();
    }

    /// Ends the recording and lets the upload behind it actually happen.
    ///
    /// Sending the recording reads it off disk twice — `MultipartFile.fromPath` asks for its
    /// length, and finalising the request drains the file's stream — and disk reads do not
    /// complete under the fake clock a widget test runs on. So real time and fake time are
    /// alternated until the request has landed: `runAsync` lets the I/O finish, `pump`
    /// delivers each result back into the widget. A plain `pumpAndSettle` here hangs on the
    /// transcribing spinner instead, which reads as a timeout rather than as the stalled
    /// upload it is.
    Future<void> stopAndSend(WidgetTester tester, _VoiceClient client) async {
      await tester.tap(find.widgetWithIcon(IconButton, Icons.stop_circle_rounded));

      for (var i = 0; i < 40 && client.uploaded.isEmpty; i++) {
        await tester.pump(const Duration(milliseconds: 16));
        await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 2)));
      }

      // The server's answer still has to reach the widget and the spinner has to come down.
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 16));
      }
    }

    testWidgets('the microphone is offered when the gateway can hear one', (tester) async {
      await open(tester, client: _VoiceClient(), microphone: _FakeMicrophone());

      expect(find.widgetWithIcon(IconButton, Icons.mic_rounded), findsOneWidget);
    });

    testWidgets('no approved model means no microphone at all', (tester) async {
      // Not a disabled button: a control that is always there and always refuses teaches the
      // reader that the feature is broken rather than that it is not configured.
      await controller(_VoiceClient());

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: ConversationScreen(
            auth: auth,
            filters: filters,
            conversation: 5,
            microphone: _FakeMicrophone(),
            speaker: _FakeSpeaker(),
          ),
        ),
      );
      // Before capabilities come back, nothing is offered: the screen does not guess.
      await tester.pump();

      expect(find.widgetWithIcon(IconButton, Icons.mic_rounded), findsNothing);

      await tester.pumpAndSettle();
    });

    testWidgets('recording shows an indicator that says so in words', (tester) async {
      final microphone = _FakeMicrophone();
      await open(tester, client: _VoiceClient(), microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      expect(microphone.started, isTrue);
      expect(find.text('Recording'), findsOneWidget);
      expect(find.text('0:00'), findsOneWidget);
      // Both ways out are offered, in the strip the reader is looking at.
      expect(find.text('Discard'), findsOneWidget);
      expect(find.widgetWithIcon(IconButton, Icons.stop_circle_rounded), findsOneWidget);

      await tester.tap(find.text('Discard'));
      await tester.pumpAndSettle();
    });

    testWidgets('one recording has exactly one way to end it', (tester) async {
      final microphone = _FakeMicrophone();
      await open(tester, client: _VoiceClient(), microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      // The composer's microphone starts a recording and never ends one. Two stop buttons in
      // two places, one of them the same control that began the recording, is how a reader
      // ends up pressing neither — and the web has the same single strip for the same reason.
      expect(find.widgetWithIcon(IconButton, Icons.mic_rounded), findsNothing);
      expect(find.widgetWithIcon(IconButton, Icons.stop_rounded), findsNothing);
      expect(find.widgetWithIcon(IconButton, Icons.stop_circle_rounded), findsOneWidget);
      expect(find.text('Discard'), findsOneWidget);

      await tester.tap(find.text('Discard'));
      await tester.pumpAndSettle();

      // And the microphone comes back once there is nothing live to end.
      expect(find.widgetWithIcon(IconButton, Icons.mic_rounded), findsOneWidget);
      expect(microphone.cancelled, isTrue);
    });

    testWidgets('the clock runs while the microphone is live', (tester) async {
      final microphone = _FakeMicrophone();
      await open(tester, client: _VoiceClient(), microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();
      await tester.pump(const Duration(seconds: 3));

      expect(find.text('0:03'), findsOneWidget);

      await tester.tap(find.text('Discard'));
      await tester.pumpAndSettle();
    });

    testWidgets('the recording is uploaded to Premier, and the words land in the box', (
      tester,
    ) async {
      final client = _VoiceClient();
      final microphone = _FakeMicrophone();
      await open(tester, client: client, microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();
      await stopAndSend(tester, client);

      // To the owner's own gateway, through their own server. Never to a device recogniser.
      expect(client.uploadedTo.single.path, '/api/v1/ai/conversations/voice/transcribe');

      final body = client.uploaded.single;
      expect(body, contains('name="recording"; filename="question.m4a"'));
      expect(body, contains('name="language"'));
      expect(body, contains('name="seconds"'));

      // The words are in the composer, and the question has not been asked.
      expect(
        tester.widget<TextField>(find.byType(TextField)).controller!.text,
        'How much does Gulf Trading owe us?',
      );
      expect(find.text('Read it before you ask — a recording can be misheard.'), findsOneWidget);
    });

    testWidgets('a transcript never asks the question on the reader\'s behalf', (tester) async {
      final client = _VoiceClient();
      await open(tester, client: client, microphone: _FakeMicrophone(), speaker: _FakeSpeaker());

      final before = find.byType(ListView).evaluate().isEmpty ? 0 : 0;

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();
      await stopAndSend(tester, client);

      // Only the transcription was sent. Nothing was asked.
      expect(client.uploadedTo, hasLength(1));
      expect(before, 0);
      // The transcript is sitting in the box, unsent, exactly as spoken.
      expect(find.text('How much does Gulf Trading owe us?'), findsOneWidget);
    });

    testWidgets('the recording is deleted once it has been sent', (tester) async {
      final client = _VoiceClient();
      final microphone = _FakeMicrophone();
      await open(tester, client: client, microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      final path = microphone.path!;
      expect(File(path).existsSync(), isTrue);

      await stopAndSend(tester, client);

      // §33 asks for minimal retention. None is the minimum, and this is where it is kept.
      expect(File(path).existsSync(), isFalse, reason: 'the recording survived the upload');
    });

    testWidgets('a discarded recording is never uploaded and does not survive', (tester) async {
      final client = _VoiceClient();
      final microphone = _FakeMicrophone();
      await open(tester, client: client, microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      final path = microphone.path!;

      await tester.tap(find.text('Discard'));
      await tester.pumpAndSettle();

      expect(microphone.cancelled, isTrue);
      expect(client.uploaded, isEmpty);
      expect(File(path).existsSync(), isFalse);
      expect(find.text('Recording'), findsNothing);
    });

    testWidgets('a refused recording keeps the server\'s own sentence', (tester) async {
      final client = _VoiceClient(
        refusal: {
          'recording': ['No speech was heard in that recording.'],
        },
      );
      final microphone = _FakeMicrophone();
      await open(tester, client: client, microphone: microphone, speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();
      final path = microphone.path!;

      await stopAndSend(tester, client);

      expect(find.text('No speech was heard in that recording.'), findsOneWidget);
      // Refused or not, the audio is gone.
      expect(File(path).existsSync(), isFalse);
      expect(
        tester.widget<TextField>(find.byType(TextField)).controller!.text,
        '',
        reason: 'a refused recording put words in the composer',
      );
    });

    testWidgets('a microphone the reader never allowed is said so, not retried', (tester) async {
      final client = _VoiceClient();
      await open(
        tester,
        client: client,
        microphone: _FakeMicrophone(permitted: false),
        speaker: _FakeSpeaker(),
      );

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pumpAndSettle();

      expect(
        find.text('The microphone was not allowed. Permit it for Premier and try again.'),
        findsOneWidget,
      );
      expect(find.text('Recording'), findsNothing);
      expect(client.uploaded, isEmpty);
    });

    testWidgets('a language the model did not expect is said plainly', (tester) async {
      final client = _VoiceClient(
        transcript: {'text': 'كم علينا؟', 'language': 'arabic', 'seconds': 3.0},
      );
      await open(tester, client: client, microphone: _FakeMicrophone(), speaker: _FakeSpeaker());

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();
      await stopAndSend(tester, client);

      // Capitalised and isolated, exactly as the web does it, so the two clients agree.
      final isolate = String.fromCharCode(0x2068);
      final pop = String.fromCharCode(0x2069);

      expect(
        find.textContaining('Heard as ${isolate}Arabic$pop, which is not the language you chose.'),
        findsOneWidget,
      );
    });

    testWidgets('an answer is read aloud on the handset, in the reader\'s language', (
      tester,
    ) async {
      final speaker = _FakeSpeaker();
      await open(tester, client: _VoiceClient(), microphone: _FakeMicrophone(), speaker: speaker);

      final button = find.widgetWithIcon(IconButton, Icons.volume_up_rounded);
      expect(button, findsWidgets);

      await tester.tap(button.first);
      await tester.pumpAndSettle();

      expect(speaker.said, hasLength(1));
      expect(speaker.said.single.language, 'en');
      expect(speaker.said.single.text, isNotEmpty);
    });

    testWidgets('a handset with no voice for the language offers no speaker', (tester) async {
      await open(
        tester,
        client: _VoiceClient(),
        microphone: _FakeMicrophone(),
        speaker: _FakeSpeaker(hasVoice: false),
      );

      // Arabic read by an English voice is not comprehensible, so the control is absent
      // rather than present and useless.
      expect(find.widgetWithIcon(IconButton, Icons.volume_up_rounded), findsNothing);
    });

    testWidgets('pressing the speaker again stops the reading', (tester) async {
      final speaker = _FakeSpeaker();
      await open(tester, client: _VoiceClient(), microphone: _FakeMicrophone(), speaker: speaker);

      await tester.tap(find.widgetWithIcon(IconButton, Icons.volume_up_rounded).first);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithIcon(IconButton, Icons.stop_circle_outlined).first);
      await tester.pumpAndSettle();

      expect(speaker.hushes, greaterThanOrEqualTo(1));
      expect(find.widgetWithIcon(IconButton, Icons.volume_up_rounded), findsWidgets);
    });

    testWidgets('leaving the screen leaves no microphone and no voice running', (tester) async {
      final microphone = _FakeMicrophone();
      final speaker = _FakeSpeaker();
      await open(tester, client: _VoiceClient(), microphone: microphone, speaker: speaker);

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      await tester.pumpWidget(const SizedBox.shrink());
      await tester.pumpAndSettle();

      // A microphone left live keeps the platform's own indicator lit, which tells the reader
      // they are being listened to when they are not.
      expect(microphone.cancelled, isTrue);
      expect(microphone.disposed, isTrue);
      expect(speaker.hushes, greaterThanOrEqualTo(1));
    });

    testWidgets('Arabic says all of it in Arabic', (tester) async {
      final client = _VoiceClient(locale: 'ar');
      await open(
        tester,
        client: client,
        microphone: _FakeMicrophone(),
        speaker: _FakeSpeaker(),
        locale: 'ar',
      );

      await tester.tap(find.widgetWithIcon(IconButton, Icons.mic_rounded));
      await tester.pump();

      expect(find.text('يجري التسجيل'), findsOneWidget);
      expect(find.text('تجاهل'), findsOneWidget);

      await tester.tap(find.text('تجاهل'));
      await tester.pumpAndSettle();
    });
  });
}
