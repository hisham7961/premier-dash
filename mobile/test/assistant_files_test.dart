/// Files on a conversation, as the phone sends them and as it draws them.
///
/// The point of these is that the handset never improves on the server's account of a file.
/// A scan nothing was read from stays a scan nothing was read from — it cannot be carried on
/// a question, and the words saying so are the server's. A file carrying text aimed at the
/// assistant is shown as carrying it, so the reader learns someone tried rather than only
/// the server knowing. And a question is about the files that were ticked for it, no others.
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
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/assistant.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/assistant_files.dart';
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

class _FilesClient extends http.BaseClient {
  _FilesClient({this.locale = 'en', this.capabilities = true, this.refusal});

  final String locale;

  /// Whether the server reports that it takes files at all. With no capabilities the screen
  /// must offer no paperclip rather than a button that leads to a refusal.
  final bool capabilities;

  /// A 422 the server would answer an upload with, as `{field: [sentence]}`.
  final Map<String, List<String>>? refusal;

  final List<String> posted = [];
  final List<String> uploaded = [];
  final List<Uri> deleted = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request is http.Request && request.method == 'POST') posted.add(request.body);
    if (request.method == 'DELETE') deleted.add(request.url);

    if (request is http.MultipartRequest) {
      uploaded.add(utf8.decode(await request.finalize().toBytes()));

      if (refusal != null) {
        return _json({'error': 'validation', 'message': 'no', 'errors': refusal}, 422, request);
      }

      return _json(
        {
          'data': {
            'conversation': {'id': 5},
            'attachment': {
              'id': 9,
              'name': 'sent.csv',
              'extension': 'csv',
              'state': 'extracted',
              'readable': true,
              'bytes': 300,
              'rows': 4,
              'detail': 'This file was read and the assistant can be asked about it.',
              'warnings': <String>[],
            },
          },
        },
        201,
        request,
      );
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/ai/status' => 'ai-status-en',
      '/ai/capabilities' => capabilities ? 'ai-capabilities' : null,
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
  group('Attachment', () {
    test('the server decides what was read, and the handset repeats it', () {
      final files = (_fixture('ai-conversation-files-en')['data']['attachments'] as List)
          .map((node) => Attachment.from((node as Map).cast<String, dynamic>()))
          .toList();

      final scan = files.firstWhere((file) => file.name.endsWith('.pdf'));
      expect(scan.readable, isFalse);
      expect(scan.state, 'no_text_layer');
      expect(scan.detail, contains('no machine-readable text'));
      // Not a zero, not an empty document: nothing was read, and the sentence says so.
      expect(scan.rows, isNull);

      final statement = files.firstWhere((file) => file.name == 'vendor-statement.csv');
      expect(statement.readable, isTrue);
      expect(statement.rows, 5);
      expect(statement.warnings, hasLength(1));
      expect(statement.warnings.single, contains('tries to give the assistant instructions'));
    });

    test('a file whose company the reader lost is listed, not dropped', () {
      final withheld = Attachment.from({
        'id': 4,
        'name': 'old.csv',
        'extension': 'csv',
        'state': 'withheld',
        'readable': false,
        'detail': 'This file belongs to a company you no longer have access to.',
      });

      expect(withheld.withheld, isTrue);
      expect(withheld.readable, isFalse);
      expect(withheld.name, 'old.csv');
    });

    test('limits come from the server, never from this build', () {
      final limits = AttachmentLimits.from(
        (_fixture('ai-capabilities')['data']['attachments'] as Map).cast<String, dynamic>(),
      );

      expect(limits.usable, isTrue);
      expect(limits.accepted, contains('xlsx'));
      expect(limits.accepted, isNot(contains('xlsm')));
      expect(limits.accepted, isNot(contains('png')));
      expect(limits.perQuestion, 4);
      expect(limits.perConversation, 20);
      expect(limits.maxBytes, 10 * 1024 * 1024);
      // The one capability this build must not claim: there is no optical character
      // recognition, so a photographed invoice is refused rather than guessed at.
      expect(limits.textRecognition, isFalse);
    });

    test('the size stays beside the word it belongs to in Arabic', () {
      // Measured, not eyeballed. A line like `CSV، 5 صفوف، 1 KB` is Arabic with two Latin
      // runs in it, and the one defect that matters is a figure drifting away from the word
      // it qualifies. Reading it off a screenshot cannot settle that — a crop of shaped
      // Arabic is not something to judge order from — so the boxes are measured instead.
      final fsi = String.fromCharCode(0x2068);
      final pdi = String.fromCharCode(0x2069);
      final line = '${fsi}CSV$pdi، 5 صفوف، ${fsi}1 KB$pdi';

      double leftOf(String needle) {
        final painter = TextPainter(
          text: TextSpan(text: line, style: const TextStyle(fontSize: 14)),
          textDirection: TextDirection.rtl,
        )..layout(maxWidth: 1000);

        final at = line.indexOf(needle);
        return painter
            .getBoxesForSelection(TextSelection(baseOffset: at, extentOffset: at + needle.length))
            .first
            .left;
      }

      // Right to left: the kind, then the row count, then the size. Each strictly left of
      // the one before it, which is what "after it, reading right to left" means in pixels.
      expect(leftOf('CSV'), greaterThan(leftOf('5')));
      expect(leftOf('5'), greaterThan(leftOf('صفوف')));
      expect(leftOf('صفوف'), greaterThan(leftOf('1 KB')));
    });

    test('an unknown state is not readable', () {
      final odd = Attachment.from({'id': 1, 'name': 'x', 'extension': 'csv'});
      expect(odd.readable, isFalse);
      expect(odd.state, 'failed');
    });
  });

  group('ApiClient.upload', () {
    late Directory folder;

    setUp(() => folder = Directory.systemTemp.createTempSync('premier-upload'));
    tearDown(() => folder.deleteSync(recursive: true));

    test('sends the file as multipart with the conversation it belongs to', () async {
      final client = _FilesClient();
      final api = ApiClient(
        readToken: () async => 'fixture-token',
        baseUrl: 'https://fixtures.test/api/v1',
        inner: client,
      );

      final file = File('${folder.path}/sales.csv')..writeAsStringSync('Customer,Revenue\nA,1');

      final body = await api.upload(
        '/ai/conversations/attachments',
        field: 'file',
        filePath: file.path,
        filename: 'sales.csv',
        fields: {'conversation_id': '5'},
      );

      expect(client.uploaded, hasLength(1));
      expect(client.uploaded.single, contains('name="file"'));
      expect(client.uploaded.single, contains('filename="sales.csv"'));
      expect(client.uploaded.single, contains('name="conversation_id"'));
      expect(client.uploaded.single, contains('Customer,Revenue'));
      expect((body['data'] as Map)['attachment'], isNotNull);
    });

    test("a refusal keeps the server's own sentence about the file", () async {
      final client = _FilesClient(
        refusal: {
          'file': [
            'Macro-enabled files are not accepted, because Premier never runs the code '
                'inside one. Save it as .xlsx or .docx and upload that.',
          ],
        },
      );
      final api = ApiClient(
        readToken: () async => 'fixture-token',
        baseUrl: 'https://fixtures.test/api/v1',
        inner: client,
      );

      final file = File('${folder.path}/book.xlsm')..writeAsStringSync('PK');

      await expectLater(
        api.upload(
          '/ai/conversations/attachments',
          field: 'file',
          filePath: file.path,
          filename: 'book.xlsm',
        ),
        throwsA(
          isA<ApiException>()
              .having((e) => e.status, 'status', 422)
              .having(
                (e) => e.errors['file']?.single,
                'the sentence',
                contains('Macro-enabled files are not accepted'),
              ),
        ),
      );
    });
  });

  group('The conversation screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _FilesClient client;

    Future<void> start({String locale = 'en', bool capabilities = true}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _FilesClient(locale: locale, capabilities: capabilities);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 4200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: ConversationScreen(auth: auth, filters: filters, conversation: 5),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('every file on the conversation gets a chip', (tester) async {
      await start();
      await open(tester);

      expect(find.widgetWithText(FilterChip, 'q4-supplier-quotes.csv'), findsOneWidget);
      expect(find.widgetWithText(FilterChip, 'vendor-statement.csv'), findsOneWidget);
      expect(find.widgetWithText(FilterChip, 'price-list-2026.xlsx'), findsOneWidget);
      expect(find.widgetWithText(FilterChip, 'signed-contract-scan.pdf'), findsOneWidget);
    });

    testWidgets('a file nothing was read from cannot be carried', (tester) async {
      await start();
      await open(tester);

      final scan = tester.widget<FilterChip>(
        find.widgetWithText(FilterChip, 'signed-contract-scan.pdf'),
      );
      expect(scan.onSelected, isNull, reason: 'a scan with no text layer has nothing to carry');

      final readable = tester.widget<FilterChip>(
        find.widgetWithText(FilterChip, 'q4-supplier-quotes.csv'),
      );
      expect(readable.onSelected, isNotNull);
    });

    testWidgets('the band says a file could not be read before a question is asked', (
      tester,
    ) async {
      await start();
      await open(tester);

      // The count first — only two or three chips fit on a handset — then what matters.
      expect(find.text('4 files. Nothing could be read from one of these files.'), findsOneWidget);
    });

    testWidgets('a question is about the files that were ticked for it', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.widgetWithText(FilterChip, 'q4-supplier-quotes.csv'));
      await tester.pump();

      await tester.enterText(find.byType(TextField), 'What do these quotes come to?');
      await tester.tap(find.byType(FilledButton));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final asked = client.posted.map(jsonDecode).whereType<Map>().toList();
      expect(asked, isNotEmpty);
      expect(asked.last['attachment_ids'], [1]);
      // Not every file on the conversation — only the one the reader chose.
      expect(asked.last['attachment_ids'], isNot(contains(4)));
    });

    testWidgets('a question with no file ticked carries none', (tester) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'Revenue last month?');
      await tester.tap(find.byType(FilledButton));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final asked = client.posted.map(jsonDecode).whereType<Map>().toList();
      expect(asked.last.containsKey('attachment_ids'), isFalse);
    });

    testWidgets('a past question shows the files it was about', (tester) async {
      await start();
      await open(tester);

      // Three names under the question, from the server's record of that turn.
      expect(find.text('q4-supplier-quotes.csv'), findsNWidgets(2));
      expect(find.text('price-list-2026.xlsx'), findsNWidgets(2));
    });

    testWidgets('the sheet says what was read and what the file tried', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.byIcon(Signs.more));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('Files on this conversation'), findsOneWidget);
      // What Premier got out of each file, not a sentence saying it went well.
      // The Latin runs are wrapped in isolates so the line cannot come apart in Arabic; the
      // test asserts the characters are there rather than pretending they are not.
      final fsi = String.fromCharCode(0x2068);
      final pdi = String.fromCharCode(0x2069);
      expect(find.text('${fsi}CSV$pdi, ${fsi}5 rows$pdi, ${fsi}1 KB$pdi'), findsOneWidget);
      expect(
        find.text('${fsi}XLSX$pdi, ${fsi}1 sheet$pdi, ${fsi}4 rows$pdi, ${fsi}4 KB$pdi'),
        findsOneWidget,
      );

      // The attempt, in the server's words, where the reader can see it.
      expect(find.textContaining('tries to give the assistant instructions'), findsOneWidget);
      // And the scan, said plainly rather than left to be inferred from a blank.
      expect(find.textContaining('no machine-readable text'), findsOneWidget);
    });

    testWidgets('a question that carries as many files as it may says so in the sheet', (
      tester,
    ) async {
      final files = (_fixture('ai-conversation-files-en')['data']['attachments'] as List)
          .map((node) => Attachment.from((node as Map).cast<String, dynamic>()))
          .toList();
      final taken = files.firstWhere((file) => file.readable);
      final asked = <int>[];

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: Scaffold(
            body: SingleChildScrollView(
              child: AttachmentSheet(
                files: files,
                carried: {taken.id},
                limits: AttachmentLimits.none,
                onToggle: (file) => asked.add(file.id),
                onRemove: (_) async {},
                onShare: (_) async {},
                isFull: true,
              ),
            ),
          ),
        ),
      );

      // The words come a moment after the frame that asks for them.
      await tester.pumpAndSettle();

      expect(find.textContaining('A question can be about'), findsOneWidget);
      // Only the one it carries can be pressed: put back, there is room for another.
      final ticks = tester.widgetList<CheckboxListTile>(find.byType(CheckboxListTile));
      expect(ticks.where((one) => one.onChanged != null).single.value, isTrue);
      await tester.tap(find.text(taken.name));
      expect(asked, [taken.id]);
    });

    testWidgets('no paperclip when the server takes no files', (tester) async {
      await start(capabilities: false);
      await open(tester);

      // The composer's own button. The paperclips beside a past question's file names are
      // a different thing and stay whatever the server accepts today.
      expect(find.widgetWithIcon(IconButton, Signs.clip), findsNothing);
    });

    testWidgets('the paperclip is there when the server takes files', (tester) async {
      await start();
      await open(tester);

      expect(find.widgetWithIcon(IconButton, Signs.clip), findsOneWidget);
    });

    testWidgets('Arabic says all of it in Arabic', (tester) async {
      await start(locale: 'ar');
      await open(tester, locale: 'ar');

      // Strengthened: this asserted the count bare, which held only because the call site
      // passed `{'n': '${files.length}'}` over the grouped, isolated value `Strings.plural`
      // had already rendered. In Arabic the isolate is what keeps the digits from resolving
      // against the sentence around them, so it belongs in the assertion.
      expect(
        find.text('${_isolatedCount('4')} ملفات. لم يُقرأ شيء من أحد هذه الملفات.'),
        findsOneWidget,
      );

      await tester.tap(find.byIcon(Signs.more));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.text('ملفات هذه المحادثة'), findsOneWidget);
      final fsi = String.fromCharCode(0x2068);
      final pdi = String.fromCharCode(0x2069);
      // The row count is isolated too, now that the call site no longer overrides what
      // `Strings.plural` rendered. The order this line is read in is measured separately,
      // above; this only asserts the string the screen builds.
      expect(
        find.text('${fsi}CSV$pdi، ${_isolatedCount('5')} صفوف، ${fsi}1 KB$pdi'),
        findsOneWidget,
      );
      // The server answers in the reader's language, and the warning arrives in it too.
      expect(find.textContaining('يحاول إعطاء المساعد تعليمات'), findsOneWidget);
    });
  });
}

/// A count as `Strings.plural` renders it in Arabic: grouped, and inside a first-strong
/// isolate. Written as escapes because the analyzer rejects a literal U+2068 in source.
String _isolatedCount(String digits) => '\u2068$digits\u2069';
